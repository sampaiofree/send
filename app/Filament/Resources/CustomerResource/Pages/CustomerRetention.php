<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Resources\CustomerResource;
use App\Filament\Support\HasDemonstration;
use App\Models\Customer;
use App\Services\Customers\CustomerMetrics;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;

class CustomerRetention extends Page
{
    use HasDemonstration;

    protected static string $resource = CustomerResource::class;

    protected static ?string $title = 'Retenção de clientes';

    protected string $view = 'filament.customers.retention';

    public static function canAccess(array $parameters = []): bool
    {
        return Gate::allows('viewMetrics', Customer::class);
    }

    protected function getHeaderActions(): array
    {
        return [$this->demonstrationToggle()];
    }

    protected function getViewData(): array
    {
        $demo = $this->isDemonstrating();
        $counts = $demo ? [
            'total' => 480,
            'awaiting_proposal' => 32,
            'in_service' => 58,
            'served' => 350,
            'never_hired' => 92,
            'inactive_6_12' => 84,
            'inactive_12_24' => 56,
            'inactive_over_24' => 35,
        ] : app(CustomerMetrics::class)->counts(Filament::auth()->user());

        $bands = [
            'inactive_6_12' => '6 a menos de 12 meses',
            'inactive_12_24' => '12 a 24 meses',
            'inactive_over_24' => 'Mais de 24 meses',
        ];
        $cards = [
            'total' => ['heroicon-o-users', 'Ativos e inativos'],
            'awaiting_proposal' => ['heroicon-o-document-text', 'Solicitação encaminhada e ainda sem proposta'],
            'in_service' => ['heroicon-o-clipboard-document-list', 'Com ordem de serviço em aberto'],
            'served' => ['heroicon-o-check-circle', 'Com ao menos um serviço realizado'],
            'never_hired' => ['heroicon-o-user-plus', 'Sem contratação registrada'],
        ];
        $inactive = array_sum(array_intersect_key($counts, $bands));
        $urls = [];
        if (! $demo) {
            foreach ($bands + $cards as $key => $_) {
                $urls[$key] = CustomerResource::getUrl('index', $key === 'total' ? [] : ['filters' => ['segment' => ['value' => $key]]]);
            }
        }

        return compact('demo', 'counts', 'bands', 'cards', 'inactive', 'urls');
    }
}
