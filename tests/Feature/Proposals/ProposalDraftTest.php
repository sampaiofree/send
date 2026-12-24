<?php

namespace Tests\Feature\Proposals;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Locations\ManageLocationCatalog;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\MoveProposalAsset;
use App\Actions\Proposals\SaveProposalDraft;
use App\Enums\PermissionKey;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ProposalResource\Pages\CreateProposal;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
use App\Filament\Resources\ProposalResource\Pages\ListProposals;
use App\Filament\Resources\ProposalResource\Pages\ViewProposal;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\WorkOrder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ProposalDraftTest extends AuthorizationTestCase
{
    use CreatesProposalFromRequest;

    private TenantMembership $member;

    private Customer $customer;

    private AssetType $type;

    private Service $service;

    private Service $fractional;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage);
        $this->customer = $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício comercial', 'new_locations' => [['name' => 'Instalação demo', 'type' => 'site']]]);
        $this->type = $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $this->service = $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'field', 'commercial_description' => 'Calibração de manômetro']);
        $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '120.00']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->fractional = Service::factory()->create(['default_classification' => 'non_accredited', 'name' => 'Consultoria fictícia', 'active' => true, 'execution_modes' => 'field', 'requires_asset' => false, 'compatibility_mode' => 'all', 'billing_unit' => 'hora']);
        $this->data = [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id, 'model_type' => 'technical',
            'issue_date' => '2026-12-01', 'valid_until' => '2026-12-31', 'customer_location_id' => $customer->locations()->sole()->id,
            'technical_scope' => 'Calibração de 20 instrumentos a identificar', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'supplier_responsibilities' => 'Realizar serviços acordados', 'customer_responsibilities' => 'Disponibilizar instrumentos',
            'items' => [
                ['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '20', 'unit_price' => '100.10', 'discount' => '15.25', 'planned_mode' => 'field'],
                ['service_id' => $this->fractional->id, 'quantity' => '0.125', 'unit_price' => '10.20', 'discount' => '0.03', 'planned_mode' => 'field'],
            ],
        ];
    }

    private function invalid(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail('Invalid proposal accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    public function test_proposal_defaults_are_copied_once_per_company_and_can_be_overridden_or_cleared(): void
    {
        $this->activate(TenantMembership::factory()->create());
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['conditions' => 'Outra empresa']]);
        $this->activate($this->member);
        $this->assertNull(TenantSetting::proposalDefaults()['general_conditions']);

        $settings = TenantSetting::firstOrCreate([]);
        $settings->update(['document_defaults' => ['technical_scope' => 'Preparar bancada', 'conditions' => 'Avisar antes']]);
        unset($this->data['technical_scope']);
        $actor = $this->member->user;
        $first = $this->proposalFromRequest();
        $this->assertSame('Preparar bancada', $first->draftRevision->technical_scope);
        $this->assertSame('Avisar antes', $first->draftRevision->general_conditions);
        $this->assertNull($first->draftRevision->commercial_conditions);

        $settings->update(['document_defaults' => ['technical_scope' => 'Nova técnica', 'conditions' => 'Novo padrão']]);
        $save = app(SaveProposalDraft::class);
        $first = $save->execute($actor, $this->data, $first, $first->fingerprint());
        $this->assertSame('Preparar bancada', $first->draftRevision->technical_scope);
        $this->assertSame('Avisar antes', $first->draftRevision->general_conditions);
        $first = $save->execute($actor, ['technical_scope' => 'Somente aqui', 'general_conditions' => '  '] + $this->data, $first, $first->fingerprint());
        $this->assertSame('Somente aqui', $first->draftRevision->technical_scope);
        $this->assertNull($first->draftRevision->general_conditions);
        $second = $this->proposalFromRequest();
        $this->assertSame('Nova técnica', $second->draftRevision->technical_scope);
        $this->assertSame('Novo padrão', $second->draftRevision->general_conditions);
        $blank = $this->proposalFromRequest(['technical_scope' => null, 'general_conditions' => ''] + $this->data);
        $this->assertNull($blank->draftRevision->technical_scope);
        $this->assertNull($blank->draftRevision->general_conditions);
    }

    public function test_reviewer_is_free_text_and_does_not_change_the_creator_or_follow_the_editor(): void
    {
        $proposal = $this->proposalFromRequest();
        $this->assertSame($this->member->user->name, $proposal->draftRevision->reviewer_name);
        $editor = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($editor);
        $this->roleFor($editor, PermissionKey::ProposalsManage);
        $save = app(SaveProposalDraft::class);
        $previous = $proposal->fingerprint();
        $proposal = $save->execute($editor->user, ['reviewer_name' => 'Ana da Silva'] + $this->data, $proposal, $previous);
        $this->assertSame($this->member->id, $proposal->draftRevision->created_by_membership_id);
        $this->invalid(fn () => $save->execute($editor->user, $this->data, $proposal, $previous), 'revision');
        $proposal = $save->execute($editor->user, $this->data, $proposal, $proposal->fingerprint());
        $this->assertSame('Ana da Silva', $proposal->draftRevision->reviewer_name);
        $this->invalid(fn () => $save->execute($editor->user, ['reviewer_name' => str_repeat('x', 256)] + $this->data, $proposal, $proposal->fingerprint()), 'reviewer_name');
        $this->assertSame('Ana da Silva', $proposal->refresh()->draftRevision->reviewer_name);
    }

    public function test_generic_quantities_exact_prices_and_revision_draft_identity(): void
    {
        $save = app(SaveProposalDraft::class);
        $actor = $this->member->user;
        $this->invalid(fn () => $save->execute($actor, $this->data), 'source');
        $this->assertDenied(fn () => Proposal::query()->create(['customer_id' => $this->customer->id]));
        $proposal = $this->proposalFromRequest();
        $revision = $proposal->draftRevision;
        $this->assertNull($proposal->document_number_id);
        $this->assertNull($proposal->current_revision_id);
        $this->assertSame(0, DocumentNumber::query()->count());
        $this->assertSame(0, WorkOrder::query()->count());
        $this->assertSame(0, Asset::query()->count());
        $this->assertSame('technical', $revision->model_type->value);
        $this->assertSame('2003.28', $revision->subtotal);
        $this->assertSame('15.28', $revision->discount_total);
        $this->assertSame('1988.00', $revision->grand_total);
        $this->assertSame('20.000', $revision->items[0]->quantity);
        $this->assertNull($revision->items[0]->asset_id);
        $this->assertSame('Calibração de manômetro', $revision->items[0]->description);
        $this->assertSame('100.10', $revision->items[0]->unit_price);
        $this->assertSame('1.25', $revision->items[1]->line_total);
        $this->assertSame('converted', $proposal->customerRequests()->sole()->status->value);
        $this->assertSame(1, Proposal::query()->count());

        $fingerprint = $proposal->fingerprint();
        $this->service->classificationPrices()->update(['suggested_price' => '400.00']);
        $this->assertSame('100.10', $proposal->refresh()->draftRevision->items[0]->unit_price);
        $edit = $proposal->draftData();
        $edit['items'][0]['quantity'] = '21';
        $edit['model_type'] = 'commercial';
        unset($edit['supplier_responsibilities'], $edit['customer_responsibilities']);
        $retainedId = $edit['items'][0]['id'];
        $edited = $save->execute($actor, $edit, $proposal, $fingerprint);
        $this->assertSame($revision->id, $edited->draftRevision->id);
        $this->assertSame('technical', $edited->draftRevision->model_type->value);
        $this->assertSame($this->data['supplier_responsibilities'], $edited->draftRevision->supplier_responsibilities);
        $this->assertSame($retainedId, $edited->draftRevision->items[0]->id);
        $this->assertSame('2088.10', $edited->draftRevision->grand_total);
        $this->assertSame('100.10', $edited->draftRevision->items[0]->unit_price);
        $this->invalid(fn () => $save->execute($actor, $edit, $proposal, $fingerprint), 'revision');
        $this->invalid(fn () => $save->execute($actor, $this->data), 'source');
        $this->assertSame(2, DB::table('activity_logs')->where('tenant_id', $proposal->tenant_id)->where('subject_type', 'proposal')->count());
        $this->assertDenied(fn () => $proposal->delete());
        $this->assertDenied(fn () => Proposal::query()->whereKey($proposal->id)->update(['customer_id' => 0]));
    }

    public function test_validation_tenant_isolation_and_permissions(): void
    {
        $save = app(SaveProposalDraft::class);
        $actor = $this->member->user;
        $asset = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $this->customer->id, 'asset_type_id' => $this->type->id, 'status' => 'active', 'tag' => 'DEMO-01']);
        $data = $this->data;
        $data['items'][0]['discount'] = '9999.00';
        $this->invalid(fn () => $this->proposalFromRequest($data), 'items.0.discount');
        $data = $this->data;
        $data['items'][0]['quantity'] = '20.5';
        $this->invalid(fn () => $this->proposalFromRequest($data), 'items.0.quantity');
        $data = $this->data;
        $data['items'][0]['asset_id'] = $asset->id;
        $this->invalid(fn () => $this->proposalFromRequest($data), 'items.0.quantity');
        $data['items'][0]['quantity'] = '1';
        $data['items'][0]['unit_price'] = '120.00';
        $data['items'][0]['discount'] = '0.00';
        $proposal = $this->proposalFromRequest($data);
        $this->assertSame($asset->id, $proposal->draftRevision->items[0]->asset_id);

        $foreignCustomer = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $foreignAsset = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $foreignCustomer->id, 'asset_type_id' => $this->type->id, 'status' => 'active']);
        $edit = $proposal->draftData();
        $edit['items'][0]['asset_id'] = $foreignAsset->id;
        $this->invalid(fn () => $save->execute($actor, $edit, $proposal, $proposal->fingerprint()), 'items.0.asset_id');
        $edit = $proposal->draftData();
        $edit['items'][0]['unit_price'] = '-1';
        $this->invalid(fn () => $save->execute($actor, $edit, $proposal, $proposal->fingerprint()), 'items.0.unit_price');
        $edit['items'][0]['unit_price'] = '1.001';
        $this->invalid(fn () => $save->execute($actor, $edit, $proposal, $proposal->fingerprint()), 'items.0.unit_price');
        $edit = $proposal->draftData();
        $edit['valid_until'] = '2026-11-30';
        $this->invalid(fn () => $save->execute($actor, $edit, $proposal, $proposal->fingerprint()), 'valid_until');
        $this->assertSame('121.25', $proposal->refresh()->draftRevision->grand_total);

        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ProposalsManage);
        $this->assertSame(0, Proposal::count());
        $this->assertDenied(fn () => $save->execute($other->user, $proposal->draftData(), $proposal, $proposal->fingerprint()));
        $this->activate($this->member);
        $technician = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($technician, PermissionKey::ExecutionsRecord, PermissionKey::WorkOrdersManage);
        $this->activate($technician);
        $this->assertFalse($technician->user->can('viewAny', Proposal::class));
        $this->assertFalse($technician->user->can('view', $proposal));
        $this->assertDenied(fn () => $save->execute($technician->user, $this->data));
    }

    public function test_mysql_rejects_cross_customer_and_inconsistent_amounts(): void
    {
        $proposal = $this->proposalFromRequest();
        $item = $proposal->draftRevision->items[0];
        $otherCustomer = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente alheio']);
        foreach ([['customer_id' => $otherCustomer->id], ['line_total' => '0.01']] as $change) {
            try {
                DB::table('proposal_items')->where('id', $item->id)->update($change);
                $this->fail('Database accepted an invalid proposal item.');
            } catch (QueryException $failure) {
                $this->assertContains((int) $failure->errorInfo[1], [1452, 3819]);
            }
        }
        $this->assertSame('1986.75', ProposalItem::findOrFail($item->id)->line_total);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_draft_read_failure_keeps_the_user_on_the_source_page_and_allows_retry(): void
    {
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $proposal = $this->proposalFromRequest();
        $fingerprint = $proposal->fingerprint();
        $url = ProposalResource::getUrl('edit', ['record' => $proposal]);
        $edit = TestAction::make('edit')->table($proposal);
        $list = Livewire::test(ListProposals::class)->searchTable('fictício')->filterTable('status', 'draft');
        $view = Livewire::test(ViewProposal::class, ['record' => $proposal->id]);

        Exceptions::fake();
        $unavailable = true;
        DB::connection()->beforeExecuting(function (string $sql) use (&$unavailable) {
            if ($unavailable && str_contains($sql, 'customer_request_conversions') && str_contains($sql, 'link_type')) {
                throw new QueryException('mysql', $sql, [], new \RuntimeException('SQLSTATE private detail'));
            }
        });

        $title = 'Não foi possível abrir o rascunho';
        $list->callAction($edit)->assertNoRedirect()->assertNotified($title)
            ->assertSet('tableSearch', 'fictício')->assertSet('tableFilters.status.value', 'draft')
            ->assertCanSeeTableRecords([$proposal])->assertDontSee('SQLSTATE');
        $view->callAction('edit')->assertNoRedirect()->assertNotified($title)
            ->assertSee('Proposta em rascunho')->assertDontSee('SQLSTATE');
        Exceptions::assertReported(QueryException::class);
        $this->assertSame($fingerprint, $proposal->fresh()->fingerprint());

        $unavailable = false;
        $list->callAction($edit)->assertRedirect($url);
        $view->callAction('edit')->assertRedirect($url);

        $unavailable = true;
        $this->get($url)->assertRedirect(ProposalResource::getUrl('index'));
        Notification::assertNotified($title);
    }

    public function test_decision_only_user_cannot_start_editing_from_either_page_or_a_direct_link(): void
    {
        $proposal = $this->proposalFromRequest();
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::ProposalsRecordDecision);
        $this->activate($viewer);
        $this->actingAs($viewer->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($viewer->tenant);

        Livewire::test(ListProposals::class)->assertActionHidden(TestAction::make('edit')->table($proposal));
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertActionHidden('edit')
            ->call('mountAction', 'edit')->assertNoRedirect()->assertSet('mountedActions', []);
        $this->get(ProposalResource::getUrl('edit', ['record' => $proposal]))->assertForbidden();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_filament_create_view_edit_and_navigation(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ListProposals::class)->assertDontSee('Nova proposta')->assertActionDoesNotExist('create');
        Livewire::test(CreateProposal::class)->assertForbidden();
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['technical_scope' => 'Texto técnico', 'conditions' => 'Texto geral']]);
        $page = Livewire::withQueryParams(['source_request' => $this->submittedRequest()->id])->test(CreateProposal::class)
            ->assertSee('Condições técnicas para realização dos serviços')->assertSee('Condições gerais')
            ->assertDontSee('/settings/proposal-defaults')->assertDontSee('Inserir padrão no cursor')->assertSee('Restaurar padrão')
            ->set('data.general_conditions', 'Alteração pontual')
            ->callAction(TestAction::make('restore_general_conditions')->schemaComponent('general_conditions'))
            ->assertSet('data.general_conditions', 'Texto geral')
            ->assertSet('data.technical_scope', 'Texto técnico')->assertSet('data.general_conditions', 'Texto geral')
            ->assertSee('Nova proposta')->assertDontSee('Modelo da proposta')->assertSee('Proposta comercial')->assertSee('Solicitante')

            ->set('data.items.0.service_id', $this->service->id)
            ->assertSet('data.items.0.unit_price', '120.00')
            ->set('data.items.0.quantity', '20')
            ->set('data.items.0.unit_price', '100.10')
            ->set('data.items.0.discount', '15.25')
            ->assertSee('R$ 1.986,75')
            ->set('data.model_type', 'commercial')
            ->assertFormFieldIsVisible('supplier_responsibilities')
            ->assertFormFieldIsVisible('customer_responsibilities')
            ->set('data.valid_until', now()->addDays(30)->toDateString())
            ->set('data.technical_scope', 'Calibração fictícia')
            ->set('data.customer_responsibilities', 'Disponibilizar equipamentos')->assertSee('Proposta técnico-comercial');
        $page->set('data.supplier_responsibilities', str_repeat('A', 10001))
            ->call('create')->assertHasFormErrors(['supplier_responsibilities' => 'max'])
            ->assertSet('data.customer_responsibilities', 'Disponibilizar equipamentos')
            ->set('data.supplier_responsibilities', null);
        $page->call('create')->assertHasNoFormErrors()->assertRedirect();
        $proposal = Proposal::sole();
        $this->assertSame('1986.75', $proposal->draftRevision->grand_total);
        Livewire::test(ListProposals::class)->assertSee('Cliente fictício comercial')->assertSee('R$ 1.986,75');
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertSee('Proposta em rascunho')->assertSee('Disponibilizar equipamentos')->assertSee('R$ 1.986,75')
            ->assertSee('Emitir proposta')->mountAction('issue')
            ->assertMountedActionModalSee(['O PDF será gerado', 'Alterações futuras exigirão uma nova revisão.']);
        $edit = Livewire::test(EditProposal::class, ['record' => $proposal->id]);
        $key = array_key_first($edit->get('data.items'));
        $edit->assertDontSee('Modelo da proposta')->assertSee('Proposta técnico-comercial')
            ->set('data.customer_responsibilities', " \t\n")->assertSee('Proposta comercial')
            ->assertSet("data.items.$key.quantity", '20')->set("data.items.$key.discount", '20.00')->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame('1982.00', $proposal->refresh()->draftRevision->grand_total);
        $this->assertSame('commercial', $proposal->draftRevision->model_type->value);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_equipment_location_drawer_updates_repeated_lines_without_saving_the_proposal(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $this->roleFor($this->member, PermissionKey::LocationCatalogManage);
        $site = $this->customer->locations()->sole();
        $sector = app(ManageLocationCatalog::class)->saveSector($actor, $site->customer_location_type_id, null, ['name' => 'Oficina de teste']);
        $asset = app(SaveAsset::class)->execute($actor, null, [
            'customer_id' => $this->customer->id, 'asset_type_id' => $this->type->id, 'status' => 'active',
            'tag' => 'TAG-23', 'serial_number' => 'SER-23', 'manufacturer' => 'Fabricante', 'model' => 'Teste', 'location_detail' => 'Piso antigo',
        ]);
        $before = $asset->only('tag', 'serial_number', 'manufacturer', 'model', 'specifications');
        $line = ['service_id' => $this->service->id, 'planned_mode' => 'field', 'kind' => 'asset', 'asset_id' => $asset->id, 'quantity' => 1, 'unit_price' => '101.50', 'description' => 'Serviço de teste'];
        $action = TestAction::make('moveAsset')->schemaComponent('items.0.equipment_location');
        $page = Livewire::withQueryParams(['source_request' => $this->submittedRequest()->id])->test(CreateProposal::class)->fillForm(['customer_id' => $this->customer->id, 'items' => [$line, $line]])
            ->set('data.technical_scope', 'Preservar texto em edição')
            ->assertSee('Localização não cadastrada')->assertSee('Piso antigo')->assertSee('Cadastrar localização')
            ->assertFormFieldIsVisible('items.0.customer_location_id')
            ->mountAction($action)->assertMountedActionModalSee('Salvar localização no equipamento')
            ->assertMountedActionModalSee('permanecerá mesmo se você descartar a proposta.')
            ->assertMountedActionModalSee('Cadastrar unidade ou instalação')
            ->fillForm(['location_detail' => 'Cancelar'])->mountAction('discardRegistration')->callMountedAction()->assertActionNotMounted();
        $this->assertSame('Piso antigo', $asset->refresh()->location_detail);
        $this->assertSame(0, $asset->locationMovements()->count());
        $page->mountAction($action)->fillForm(['customer_location_id' => $site->id])
            ->fillForm(['sector_catalog_id' => $sector->id, 'location_detail' => 'Painel de teste', 'movement_reason' => 'Transferência'])
            ->callMountedAction()->assertHasNoActionErrors()->assertActionNotMounted()
            ->assertNotified('Localização salva no equipamento')->assertSee('Editar localização do equipamento')
            ->assertSet('data.technical_scope', 'Preservar texto em edição')->assertSet('data.items.1.unit_price', '101.50');
        $this->assertSame(2, substr_count($page->html(), 'Instalação demo · Oficina de teste · Painel de teste'));
        $page->mountAction($action)->callMountedAction()->assertHasNoActionErrors();
        $this->assertEquals($before, $asset->refresh()->only(array_keys($before)));
        $movement = $asset->locationMovements()->sole();
        $this->assertSame($this->member->id, $movement->actor_membership_id);
        $this->assertSame('Transferência', $movement->reason);
        $this->assertNotNull($movement->occurred_at);
        $this->assertNull($movement->previous_location['installation']);
        $this->assertSame($site->id, $movement->new_location['installation']['id']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'asset.location_moved', 'subject_id' => $movement->id]);
        $page->set('data.items.0.kind', 'type')->assertFormFieldIsVisible('items.0.customer_location_id')
            ->callAction(TestAction::make('registerLocation')->schemaComponent('items.0.customer_location_id'), ['name' => 'Novo local da proposta'])
            ->assertHasNoActionErrors()
            ->assertSet('data.items.0.customer_location_id', $this->customer->locations()->where('name', 'Novo local da proposta')->sole()->id)
            ->set('data.items.0.customer_location_id', $site->id)
            ->set('data.customer_location_id', $site->id)->set('data.customer_location_id', null)
            ->assertSet('data.items.0.customer_location_id', $site->id)
            ->set('data.items.0.planned_mode', 'laboratory')->assertFormFieldIsHidden('items.0.customer_location_id')
            ->assertSet('data.items.0.customer_location_id', null);
        unset($page);
        $this->assertSame(0, Proposal::count());
        $this->assertSame('Painel de teste', $asset->refresh()->location_detail);
    }

    public function test_location_change_requires_asset_permission_matching_customer_service_and_unchanged_selection(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $service = $this->service;
        $site = $this->customer->locations()->sole();
        $save = app(SaveAsset::class);
        $asset = $save->execute($actor, null, ['customer_id' => $this->customer->id, 'asset_type_id' => $this->type->id, 'status' => 'active']);
        $line = ['service_id' => $service->id, 'planned_mode' => 'field', 'kind' => 'asset', 'asset_id' => $asset->id];
        $proposal = $this->proposalFromRequest();
        $change = app(MoveProposalAsset::class);
        $move = fn ($user, $item, $data) => $change->execute($user, $proposal, null, $this->customer->id, $item, $asset->locationFingerprint(), $data);
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente', 'new_locations' => [['name' => 'Outro local', 'type' => 'site']]]);
        $another = $save->execute($actor, null, ['customer_id' => $other->id, 'asset_type_id' => $this->type->id, 'status' => 'active']);
        $this->invalid(fn () => $move($actor, $line, ['customer_location_id' => $other->locations()->sole()->id]), 'customer_location_id');
        $this->invalid(fn () => $change->execute($actor, $proposal, null, $other->id, ['asset_id' => $another->id] + $line, $another->locationFingerprint(), []), 'customer_id');
        $this->assertDenied(fn () => $move($actor, ['asset_id' => $another->id] + $line, []));
        $this->invalid(fn () => $move($actor, ['planned_mode' => 'laboratory'] + $line, []), 'customer_location_id');
        $this->invalid(fn () => $move($actor, $line, ['customer_location_id' => $site->id, 'sector_catalog_id' => 99999999]), 'sector_catalog_id');
        $save->move($actor, [$asset->id], ['location_detail' => 'Novo detalhe']);
        $this->invalid(fn () => $move($actor, $line, []), 'customer_location_id');
        $this->assertSame('Novo detalhe', $asset->refresh()->location_detail);

        $commercial = TenantMembership::factory()->for($this->member->tenant)->create();
        $source = $this->submittedRequest();
        $this->roleFor($commercial, PermissionKey::ProposalsManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsConvert);
        $this->activate($commercial);
        $this->actingAs($commercial->user);
        Livewire::withQueryParams(['source_request' => $source->id])->test(CreateProposal::class)->fillForm(['customer_id' => $this->customer->id, 'items' => [$line]])
            ->assertSee('Novo detalhe')->assertDontSee('Cadastrar localização')->assertDontSee('Editar localização do equipamento');
        $this->assertDenied(fn () => $move($commercial->user, $line, ['customer_location_id' => $site->id]));
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ProposalsManage, PermissionKey::AssetsManage);
        $this->assertDenied(fn () => $move($foreign->user, $line, []));
        $this->assertDenied(fn () => $change->execute($foreign->user, null, null, $this->customer->id, $line, $asset->locationFingerprint(), []));
        $this->activate($this->member);
        $this->assertSame(1, $asset->locationMovements()->count());
    }

    public function test_quick_registration_and_request_conversion_keep_permanent_and_requested_locations_separate(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $site = $this->customer->locations()->sole();
        $page = Livewire::withQueryParams(['source_request' => $this->submittedRequest()->id])->test(CreateProposal::class)
            ->set('data.items.0.service_id', $this->service->id)->set('data.items.0.kind', 'asset')
            ->callAction(TestAction::make('registerAsset')->schemaComponent('items.0.asset_id'), [
                'tag' => 'RAPIDO', 'customer_location_id' => $site->id, 'location_detail' => 'Piso único',
            ])->assertHasNoActionErrors()->assertSee('Instalação demo · Piso único');
        $asset = Asset::sole();
        $page->assertSet('data.items.0.asset_id', $asset->id)->call('create')->assertHasNoFormErrors()->assertRedirect();
        $this->assertNull(Proposal::sole()->draftRevision->items->sole()->customer_location_id);

        $this->roleFor($this->member, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsConvert);
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, ['customer_id' => $this->customer->id, 'items' => [[
            'quantity' => 1, 'asset_id' => $asset->id, 'service_id' => $this->service->id, 'notes' => 'Atender no cais', 'customer_location_id' => $site->id,
        ]]]);
        $requests->submit($actor, $request, 1);
        Livewire::withQueryParams(['source_request' => $request->id])->test(CreateProposal::class)
            ->assertSee('Instalação demo · Piso único')->call('create')->assertHasNoFormErrors()->assertRedirect();
        $item = $request->proposals()->sole()->draftRevision->items->sole();
        $this->assertSame($site->id, $item->customer_location_id);
        $this->assertStringContainsString('Atender no cais', $item->technical_instructions);
        $this->assertSame(0, $asset->locationMovements()->count());
    }

    public function test_only_legacy_asset_based_drafts_need_location_review(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $site = $this->customer->locations()->sole();
        $assets = app(SaveAsset::class);
        $asset = $assets->execute($actor, null, ['customer_id' => $this->customer->id, 'asset_type_id' => $this->type->id, 'status' => 'active']);
        $this->data['items'][0] = ['quantity' => 1, 'asset_id' => $asset->id] + $this->data['items'][0];
        $proposal = $this->proposalFromRequest();
        $draft = $proposal->draftRevision;
        $issuer = app(IssueProposalRevision::class);
        $this->assertNull($draft->locationWarning());
        $draft->items[0]->update(['asset_location_hash' => $asset->locationFingerprint(), 'customer_location_id' => $site->id]);
        $draft->refresh();
        $this->invalid(fn () => $issuer->preview($actor, $proposal, $draft->id), 'revision');
        $this->invalid(fn () => $issuer->execute($actor, $proposal, $draft->id, $draft->fingerprint()), 'revision');
        $this->assertSame(0, DocumentNumber::count());
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertSee('O local do serviço agora é independente')->assertActionHidden('preview')->assertActionHidden('issue');
        Livewire::test(EditProposal::class, ['record' => $proposal->id])->assertSee('Confira a localização dos itens')
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertNull($draft->refresh()->locationWarning());
        $page = Livewire::test(EditProposal::class, ['record' => $proposal->id]);
        $assets->move($actor, [$asset->id], ['location_detail' => 'Novo piso']);
        $page->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertNull($draft->refresh()->locationWarning());
        $this->assertSame($site->id, $draft->items[0]->customer_location_id);
        $this->assertNull($asset->refresh()->customer_location_id);
        $this->assertSame(1, $asset->locationMovements()->count());
    }
}
