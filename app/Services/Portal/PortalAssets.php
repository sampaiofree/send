<?php

namespace App\Services\Portal;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Interventions\DueDateFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class PortalAssets
{
    public function __construct(private PortalAccess $access, private PortalInterventions $due) {}

    public function list(User $actor, Tenant $tenant, stdClass $selection, array $filters = []): LengthAwarePaginator
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $query = $this->query($link);
        if (filled($filters['q'] ?? null)) {
            $search = '%'.$filters['q'].'%';
            $query->where(fn ($match) => $match->where('asset.name', 'like', $search)->orWhere('asset.tag', 'like', $search)
                ->orWhere('asset.serial_number', 'like', $search)->orWhere('asset.internal_code', 'like', $search));
        }
        foreach (['tag' => 'asset.tag', 'serial' => 'asset.serial_number'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->where($column, 'like', '%'.$filters[$key].'%');
            }
        }
        if (filled($filters['location'] ?? null)) {
            $search = '%'.$filters['location'].'%';
            $query->where(fn ($match) => $match->where('location.name', 'like', $search)->orWhere('sector.name', 'like', $search)
                ->orWhere('location.address->street', 'like', $search)->orWhere('location.address->city', 'like', $search)
                ->orWhere('asset.location_detail', 'like', $search));
        }

        if (DueDateFilter::active($filters)) {
            $matched = [];
            (clone $query)->select('asset.id')->chunkById(150, function ($chunk) use ($actor, $tenant, $link, $filters, &$matched) {
                $interventions = $this->due->forAssets($actor, $tenant, $link, $chunk->pluck('id')->all());
                foreach ($interventions as $assetId => $services) {
                    if ($services->contains(fn ($row) => DueDateFilter::matches($filters, $row['service'], $row['state'], $row['next_due_date']))) {
                        $matched[] = $assetId;
                    }
                }
            }, 'asset.id', 'id');
            $query->whereIntegerInRaw('asset.id', $matched);
        }

        return $query->orderBy('asset.tag')->orderBy('asset.id')->paginate(15)->withQueryString();
    }

    public function find(User $actor, Tenant $tenant, stdClass $selection, int $assetId): stdClass
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $asset = $this->query($link)->where('asset.id', $assetId)->first();
        abort_unless($asset, 404);

        return $asset;
    }

    private function query(stdClass $link): Builder
    {
        return DB::table('assets as asset')
            ->join('asset_types as type', fn (JoinClause $join) => $join->on('type.tenant_id', '=', 'asset.tenant_id')->on('type.id', '=', 'asset.asset_type_id'))
            ->leftJoin('customer_locations as location', fn (JoinClause $join) => $join->on('location.tenant_id', '=', 'asset.tenant_id')->on('location.customer_id', '=', 'asset.customer_id')->on('location.id', '=', 'asset.customer_location_id'))
            ->leftJoin('customer_location_sectors as location_sector', fn (JoinClause $join) => $join->on('location_sector.tenant_id', '=', 'asset.tenant_id')->on('location_sector.customer_id', '=', 'asset.customer_id')->on('location_sector.customer_location_id', '=', 'asset.customer_location_id')->on('location_sector.id', '=', 'asset.customer_location_sector_id'))
            ->leftJoin('sector_catalog as sector', fn (JoinClause $join) => $join->on('sector.tenant_id', '=', 'location_sector.tenant_id')->on('sector.customer_location_type_id', '=', 'location_sector.customer_location_type_id')->on('sector.id', '=', 'location_sector.sector_catalog_id'))
            ->where('asset.tenant_id', $link->tenant_id)->where('asset.customer_id', $link->customer_id)
            ->select('asset.id', 'asset.internal_code', 'asset.name', 'asset.tag', 'asset.serial_number', 'asset.manufacturer', 'asset.model', 'asset.status', 'asset.location_detail', 'type.name as asset_type', 'location.name as installation', 'sector.name as sector');
    }
}
