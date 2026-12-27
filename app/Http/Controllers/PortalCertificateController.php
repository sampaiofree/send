<?php

namespace App\Http\Controllers;

use App\Services\Portal\PortalAccess;
use App\Services\Portal\PortalCertificates;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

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

        abort_if($request->query('view') === 'history', 404);
        $rules = [
            'q' => 'bail|nullable|string|max:160',
            'service' => 'bail|nullable|string|max:160',
            'os' => 'bail|nullable|string|max:120',
            'issued_from' => 'nullable|date_format:Y-m-d',
            'issued_to' => 'nullable|date_format:Y-m-d',
        ];
        $filters = $request->only(array_keys($rules));
        $messages = Validator::make($filters, $rules, [
            'string' => 'Informe um texto para este filtro.',
            'q.max' => 'Use até 160 caracteres na busca.',
            'service.max' => 'Use até 160 caracteres para o serviço.',
            'os.max' => 'Use até 120 caracteres para a ordem de serviço.',
            'issued_from.date_format' => 'Informe uma data inicial válida.',
            'issued_to.date_format' => 'Informe uma data final válida.',
        ])->errors();
        if (! $messages->hasAny(['issued_from', 'issued_to']) && filled($filters['issued_from'] ?? null) && filled($filters['issued_to'] ?? null)
            && $filters['issued_to'] < $filters['issued_from']) {
            $messages->add('issued_to', 'A data final deve ser igual ou posterior à data inicial.');
        }

        $hasOtherCustomers = $access->links($actor, $company)->where('link.id', '<>', $link->id)->exists();
        if ($messages->any()) {
            $filters = array_filter($filters, 'is_string');
            $errors = (new ViewErrorBag)->put('default', $messages);
            $documents = new LengthAwarePaginator([], 0, 15);

            return response()->view('portal.certificates', compact('company', 'actor', 'link', 'documents', 'hasOtherCustomers', 'filters', 'errors'), 422)
                ->header('Cache-Control', 'no-store, private');
        }
        $documents = $certificates->list($actor, $company, $link, $filters);

        return response()->view('portal.certificates', compact('company', 'actor', 'link', 'documents', 'hasOtherCustomers', 'filters'))->header('Cache-Control', 'no-store, private');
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
        $filename = Str::slug($number).'-rev-'.(is_string($revisionNo) ? $revisionNo : str_pad((string) $revisionNo, 2, '0', STR_PAD_LEFT)).'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => ($request->routeIs('portal.certificate-detail') ? 'inline' : 'attachment').'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
