<?php

namespace App\Http\Controllers;

use App\Services\Interventions\DueDateFilter;
use App\Services\Portal\PortalAccess;
use App\Services\Portal\PortalAssets;
use App\Services\Portal\PortalCertificates;
use App\Services\Portal\PortalInterventions;
use Illuminate\Http\Request;

final class PortalAssetController
{
    public function index(Request $request, string $tenant, PortalAccess $access, PortalAssets $assets, PortalInterventions $due)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);
        $filters = $request->validate(['q' => 'nullable|string|max:160', 'tag' => 'nullable|string|max:160', 'serial' => 'nullable|string|max:160', 'location' => 'nullable|string|max:255', 'service' => 'nullable|string|max:160', 'due_state' => 'nullable|in:'.implode(',', array_keys(DueDateFilter::STATES)), 'due_from' => 'nullable|date_format:Y-m-d', 'due_to' => 'nullable|date_format:Y-m-d']);
        $equipment = $assets->list($actor, $company, $link, $filters);
        $interventions = $due->forAssets($actor, $company, $link, $equipment->pluck('id')->all());

        if (DueDateFilter::active($filters)) {
            $interventions = $interventions->map(fn ($services) => $services->filter(fn ($row) => DueDateFilter::matches($filters, $row['service'], $row['state'], $row['next_due_date'])));
        }

        return response()->view('portal.assets', compact('company', 'actor', 'link', 'equipment', 'filters', 'interventions'))->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $tenant, int $asset, PortalAccess $access, PortalAssets $assets, PortalCertificates $certificates, PortalInterventions $due)
    {
        $company = $access->tenant($tenant);
        $actor = $access->actor($request);
        if (! $actor) {
            return redirect()->route('portal.login', ['tenant' => $tenant]);
        }
        $link = $access->selected($request, $company);
        abort_unless($link, 404);
        $equipment = $assets->find($actor, $company, $link, $asset);
        $documents = $certificates->forAsset($actor, $company, $link, $asset);
        $interventions = $due->forAssets($actor, $company, $link, [$asset])->get($asset, collect());

        return response()->view('portal.asset-detail', compact('company', 'actor', 'link', 'equipment', 'documents', 'interventions'))->header('Cache-Control', 'no-store, private');
    }
}
