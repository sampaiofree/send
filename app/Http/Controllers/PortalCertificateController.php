<?php

namespace App\Http\Controllers;

use App\Services\Portal\PortalAccess;
use App\Services\Portal\PortalCertificates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class PortalCertificateController
{
    public function index(Request $request, string $tenant, PortalAccess $access, PortalCertificates $certificates)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        if (! $link) {
            $selection = $request->session()->get('portal_selection');
            $links = $access->links($actor, $company)->orderBy('customer.legal_name')->get();
            if (($selection['tenant_id'] ?? null) === $company->id || $links->isEmpty()) {
                Auth::guard('portal')->logout();
                $request->session()->forget('portal_selection');
                $request->session()->regenerate();

                return redirect()->route('portal.login', ['tenant' => $tenant]);
            }

            return response()->view('portal.choose-customer', compact('company', 'actor', 'links'))->header('Cache-Control', 'no-store, private');
        }

        $filters = $request->validate([
            'view' => 'nullable|in:current,history', 'q' => 'nullable|string|max:160', 'tag' => 'nullable|string|max:160', 'serial' => 'nullable|string|max:160',
            'location' => 'nullable|string|max:255', 'os' => 'nullable|string|max:120', 'due_from' => 'nullable|date_format:Y-m-d', 'due_to' => 'nullable|date_format:Y-m-d',
            'due_state' => 'nullable|in:overdue,due_today,upcoming,undefined',
        ]);
        $documents = $certificates->list($actor, $company, $link, $filters);
        $hasOtherCustomers = $access->links($actor, $company)->where('link.id', '<>', $link->id)->exists();

        return response()->view('portal.certificates', compact('company', 'actor', 'link', 'documents', 'hasOtherCustomers', 'filters'))->header('Cache-Control', 'no-store, private');
    }

    public function detail(Request $request, string $tenant, int $revision, PortalAccess $access, PortalCertificates $certificates)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);
        [$document, $history] = $certificates->detail($actor, $company, $link, $revision);

        return response()->view('portal.certificate-detail', compact('company', 'actor', 'link', 'document', 'history'))->header('Cache-Control', 'no-store, private');
    }

    public function account(Request $request, string $tenant, PortalAccess $access)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);

        return response()->view('portal.account', compact('company', 'actor', 'link'))->header('Cache-Control', 'no-store, private');
    }

    public function switchCustomer(Request $request, string $tenant, PortalAccess $access)
    {
        $company = $access->tenant($tenant);
        abort_unless($access->selected($request, $company), 404);
        $request->session()->forget('portal_selection');

        return redirect()->route('portal.certificates', ['tenant' => $company->slug]);
    }

    public function download(Request $request, string $tenant, int $revision, PortalAccess $access, PortalCertificates $certificates)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);
        [$number, $revisionNo, $bytes] = $certificates->download($actor, $company, $link, $revision);
        $filename = Str::slug($number).'-rev-'.str_pad((string) $revisionNo, 2, '0', STR_PAD_LEFT).'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
