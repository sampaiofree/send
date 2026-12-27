<?php

namespace Tests\Feature\Assets;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\AssetCustodyEventType as Event;
use App\Enums\PermissionKey as Key;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\AssetResource\Pages\ViewAssetMovement;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;

class AssetMovementPageTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = TenantMembership::factory()->create();
        $this->activate($this->member);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
    }

    public function test_menu_route_and_open_page_require_both_grants_in_the_current_company(): void
    {
        $this->roleFor($this->member, Key::AssetsManage);
        $url = AssetResource::getUrl();
        $panel = AssetResource::getUrl('movement');
        $foreign = TenantMembership::factory()->create();
        $this->get($url)->assertOk()->assertDontSee($panel);
        $this->get($panel)->assertForbidden();

        $this->activate($this->member);
        $role = $this->roleFor($this->member, Key::AssetsViewMovement);
        $this->get($url)->assertOk()->assertSeeInOrder(['Lista de equipamentos', 'Movimentação'])->assertSee($panel);
        $this->get($panel)->assertOk()->assertSee('Movimentação de equipamentos');
        $this->get('/app/'.$foreign->tenant->slug.'/assets/movement')->assertForbidden();

        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewAssetMovement::class)->assertActionHidden('toggleDemonstration')
            ->call('toggleDemonstration')->assertForbidden();
        $page = Livewire::test(ViewAssetMovement::class)->assertOk();
        $role->update(['active' => false]);
        $page->call('selectMetric', 'total')->assertForbidden();
    }

    public function test_only_full_access_can_preview_without_database_writes_or_real_rows(): void
    {
        $context = app(TenantContext::class);
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->member->tenant, $this->member->id, 'Teste de acesso', 'password');
        $this->activate($this->member->refresh());
        $page = Livewire::test(ViewAssetMovement::class)->assertSee('Ver demonstração')
            ->assertSee('Nenhum equipamento cadastrado nesta empresa.');
        DB::enableQueryLog();
        try {
            $page->callAction('toggleDemonstration')->assertSet('demonstrating', true)
                ->assertSee('Dados fictícios')->assertSee('Sair da demonstração')->assertSee('1.280');
            foreach (['inside', 'total', 'received_today', 'returned_today', 'returned', 'awaiting_receipt',
                'awaiting_execution', 'in_progress', 'awaiting_certification', 'certified', 'awaiting_return'] as $metric) {
                $page->call('selectMetric', $metric)->assertSet('metric', $metric)
                    ->assertSeeHtml('data-movement-asset=')->assertDontSeeHtml('data-movement-search');
            }
            $queries = collect(DB::getQueryLog())->pluck('query');
            $this->assertEmpty($queries->filter(fn ($sql) => preg_match('/^\s*(insert|replace|update|delete)\b|from .(assets|asset_custody_events)./i', $sql))->all());
        } finally {
            DB::disableQueryLog();
        }
        $page->callAction('toggleDemonstration')->assertSet('demonstrating', false)->assertSet('metric', 'inside')
            ->assertDontSee('Dados fictícios')->assertSee('Nenhum equipamento cadastrado nesta empresa.');

        $profile = $this->roleWith([Key::AssetsManage, Key::AssetsViewMovement]);
        app(SwitchActingMode::class)->execute($this->member->user, $profile->id, $context->modeStamp());
        Livewire::test(ViewAssetMovement::class)->assertActionHidden('toggleDemonstration')
            ->call('toggleDemonstration')->assertForbidden();
    }

    public function test_owner_in_restricted_mode_cannot_open_the_panel_with_only_the_movement_grant(): void
    {
        $context = app(TenantContext::class);
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->member->tenant, $this->member->id, 'Teste de acesso', 'password');
        $this->activate($this->member->refresh());
        Livewire::test(ViewAssetMovement::class)->assertOk();
        $profile = $this->roleWith([Key::AssetsViewMovement]);
        app(SwitchActingMode::class)->execute($this->member->user, $profile->id, $context->modeStamp());
        Livewire::test(ViewAssetMovement::class)->assertForbidden();
    }

    public function test_oldest_first_search_pagination_and_filters_only_show_the_authorized_summary(): void
    {
        $this->member->tenant->service_case_format = ['initial_counter' => 14756] + NumberingDefaults::SERVICE_CASE;
        $this->member->tenant->save();
        $this->activate($this->member);
        $this->roleFor($this->member, Key::CustomersManage, Key::AssetTypesManage, Key::CustomerRequestsManage, Key::CustomerRequestsView, Key::CustodyRecord);
        $actor = $this->member->user;
        $customer = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Metalúrgica Horizonte']);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $request = app(ManageCustomerRequests::class)->save($actor, ['customer_id' => $customer->id, 'items' => []]);
        $ids = [];
        foreach (range(1, 17) as $index) {
            $asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id, 'tag' => sprintf('MED-%02d', $index), 'serial_number' => 'SN_'.(100 + $index)]);
            $ids[$index] = $asset->id;
        }
        $event = fn (Event $event, array $assets, string $date) => app(RecordAssetCustody::class)->execute($actor, $request, (string) Str::uuid(), $event, [
            'asset_ids' => $assets, 'occurred_at' => $date.' 09:00:00', 'condition_notes' => 'Observação privada da custódia',
        ]);
        $event(Event::Received, [$ids[17]], '2025-01-01');
        $event(Event::Received, array_slice($ids, 0, 16), '2025-01-02');
        $event(Event::Returned, [$ids[1]], '2025-01-03');

        $reader = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($reader);
        $this->actingAs($reader->user);
        $this->roleFor($reader, Key::AssetsManage, Key::AssetsViewMovement);
        Livewire::test(ViewAssetMovement::class)
            ->assertSet('metric', 'inside')
            ->assertSeeInOrder(['MED-17', 'MED-02'])->assertDontSee('MED-01')->assertDontSee('MED-16')
            ->assertDontSee('Observação privada da custódia')->assertDontSee('Atendimento #14756')
            ->call('gotoPage', 2)->assertSee('MED-16')->assertDontSee('MED-17')
            ->set('search', 'Horizonte')->assertSee('MED-17')
            ->set('search', 'SN_102')->assertSee('MED-02')->assertDontSee('MED-17')
            ->set('search', '%')->assertDontSee('MED-02')
            ->set('search', '')->call('selectMetric', 'returned')->assertSee('MED-01')->assertDontSee('MED-17')
            ->call('selectMetric', 'total')->set('search', $asset->internal_code)->assertSee('MED-17')
            ->call('selectMetric', 'unknown')->assertNotFound();
    }
}
