<?php

namespace Tests\Unit;

use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource\Pages\ListServiceCases;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;

class ServiceCaseEntryTest extends TestCase
{
    public static function profiles(): array
    {
        return [
            'pedido e proposta' => [[CustomerRequest::class, Proposal::class], CustomerRequestResource::class],
            'somente pedido' => [[CustomerRequest::class], CustomerRequestResource::class],
            'somente proposta' => [[Proposal::class], ProposalResource::class],
            'consulta' => [[], null],
        ];
    }

    #[DataProvider('profiles')]
    public function test_one_entry_routes_to_an_authorized_form(array $allowed, ?string $target): void
    {
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant(new Tenant(['slug' => 'ui-preview-atlas']), isQuiet: true);
        $this->actingAs(new User);
        Gate::before(fn ($user, $ability, $arguments) => $ability === 'create'
            ? in_array($arguments[0], $allowed, true) : null);

        $page = new class extends ListServiceCases
        {
            public function actionsForTest(): array
            {
                return $this->getHeaderActions();
            }
        };
        $visible = collect($page->actionsForTest())->filter->isVisible();
        $this->assertSame($target ? ['start'] : [], $visible->map->getName()->values()->all());
        if ($target) {
            $this->assertSame('Novo atendimento', $visible->sole()->getLabel());
            $this->assertSame($target::getUrl('create'), $visible->sole()->getUrl());
        }
    }
}
