<?php

namespace App\Http\Controllers;

use App\Services\Portal\PortalAccess;
use App\Services\Portal\PortalDownloadBatches;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class PortalBatchController
{
    public function prepare(Request $request, string $tenant, PortalAccess $access, PortalDownloadBatches $batches)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);
        $data = $request->validate(['revisions' => 'required|array|min:1|max:'.PortalDownloadBatches::MAX_ITEMS, 'revisions.*' => 'required|integer|min:1|distinct']);
        try {
            $identifier = $batches->prepare($actor, $company, $link, array_map('intval', $data['revisions']));
        } catch (HttpExceptionInterface $failure) {
            return response()->view('portal.batch', compact('company', 'actor', 'link') + ['failed' => true], $failure->getStatusCode())->header('Cache-Control', 'private, no-store');
        } catch (Throwable $failure) {
            report($failure);

            return response()->view('portal.batch', compact('company', 'actor', 'link') + ['failed' => true], 503)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('portal.batch', compact('company', 'actor', 'link', 'identifier'))->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, string $tenant, string $identifier, PortalAccess $access, PortalDownloadBatches $batches)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);
        try {
            $bytes = $batches->download($actor, $company, $link, $identifier);
        } catch (HttpExceptionInterface $failure) {
            return response()->view('portal.batch', compact('company', 'actor', 'link') + ['failed' => true], $failure->getStatusCode())->header('Cache-Control', 'private, no-store');
        } catch (Throwable $failure) {
            report($failure);

            return response()->view('portal.batch', compact('company', 'actor', 'link') + ['failed' => true], 503)->header('Cache-Control', 'private, no-store');
        }

        return response($bytes, 200, ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="certificados.zip"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
