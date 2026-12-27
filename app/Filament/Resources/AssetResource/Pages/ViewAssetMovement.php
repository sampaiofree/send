<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Filament\Resources\AssetResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\AssetMovementPreview;
use App\Filament\Support\HasDemonstration;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\Asset;
use App\Services\Assets\AssetMovement;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class ViewAssetMovement extends Page
{
    use HasDemonstration {
        toggleDemonstration as private switchDemonstration;
    }
    use RendersPermissionSnapshot;
    use WithPagination;

    protected static string $resource = AssetResource::class;

    protected static ?string $title = 'Movimentação de equipamentos';

    protected string $view = 'filament.assets.movement';

    #[Locked]
    public string $metric = 'inside';

    public string $search = '';

    public static function canAccess(array $parameters = []): bool
    {
        return Gate::allows('viewMovement', Asset::class);
    }

    protected function getHeaderActions(): array
    {
        return [$this->demonstrationToggle()];
    }

    public function toggleDemonstration(): void
    {
        $this->switchDemonstration();
        $this->search = '';
        $this->selectMetric('inside');
    }

    public function selectMetric(string $metric): void
    {
        $this->metric = $metric;
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
        $this->resetPage();
    }

    protected function getViewData(): array
    {
        $timezone = app(TenantContext::class)->tenant()->timezone;
        $demo = $this->isDemonstrating();
        if ($demo) {
            $counts = AssetMovementPreview::COUNTS;
            abort_unless(isset($counts[$this->metric]), 404);
            $assets = AssetMovementPreview::examples($this->metric, $timezone);

            return compact('counts', 'assets', 'timezone', 'demo') + ['caseLinks' => []];
        }

        $actor = Filament::auth()->user();
        $movement = app(AssetMovement::class);
        $counts = $movement->counts($actor);
        abort_unless(isset($counts[$this->metric]), 404);
        $query = $movement->query($actor, $this->metric);

        $search = trim($this->search);
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '\\%_').'%';
            $query->where(fn (Builder $assets) => $assets
                ->whereAny(['assets.name', 'assets.internal_code', 'assets.tag', 'assets.serial_number'], 'like', $pattern)
                ->orWhereHas('customer', fn (Builder $customer) => $customer->whereAny(['legal_name', 'trade_name'], 'like', $pattern))
                ->orWhereHas('assetType', fn (Builder $type) => $type->whereLike('name', $pattern)));
        }

        match ($this->metric) {
            'returned', 'returned_today' => $query->orderByDesc('returned_at'),
            'received_today' => $query->orderByDesc('received_at'),
            'total', 'awaiting_receipt' => $query->orderBy('assets.internal_code'),
            default => $query->orderBy('received_at'),
        };
        $assets = $query->orderBy('assets.id')->paginate(15, total: $search === '' ? $counts[$this->metric] : null);
        $ids = $assets->getCollection()->pluck('case_id')->filter()->unique();
        $caseLinks = $ids->isNotEmpty() && ServiceCaseResource::canViewAny()
            ? ServiceCaseResource::getEloquentQuery()->whereKey($ids)->pluck('display_number', 'id')
                ->map(fn ($number, $id) => ServiceCaseResource::getUrl('view', ['record' => $id]))
            : [];

        return compact('counts', 'assets', 'timezone', 'caseLinks', 'demo');
    }
}
