<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Services\Locations\PostalCodeLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PostalCodeController
{
    public function __invoke(Request $request, PostalCodeLookup $lookup): JsonResponse
    {
        $permission = match ($request->route('scope')) {
            'company' => PermissionKey::CompanyManage,
            'customers' => PermissionKey::CustomersManage,
        };
        Gate::authorize($permission->value);

        $code = $request->input('postal_code');
        $result = $lookup->lookup(is_string($code) ? $code : null);
        $status = match ($result['status']) {
            'found' => 200,
            'not_found' => 404,
            'skipped' => 422,
            'limited' => 429,
            'unavailable' => 503,
        };

        return response()->json($result['address'], $status, ['Cache-Control' => 'private, no-store']);
    }
}
