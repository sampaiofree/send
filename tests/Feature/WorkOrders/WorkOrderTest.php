<?php

namespace Tests\Feature\WorkOrders;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Registrations\RegisterFormOption;
use App\Actions\WorkOrders\CompleteWorkOrder;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Actions\WorkOrders\ResolvePlanning;
use App\Actions\WorkOrders\UpdateWorkOrderDraft;
use App\Actions\WorkOrders\WorkOrderRegistration;
use App\Enums\AssetCustodyEventType;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\DraftForm;
use App\Filament\Resources\WorkOrderResource\Pages\EditWorkOrder;
use App\Filament\Resources\WorkOrderResource\Pages\ListWorkOrders;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\OperationalAuthorization;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItemDisposition;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use App\Services\Executions\WorkOrderRevisionDiff;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\WorkOrderClosureReadiness;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

class WorkOrderTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private Service $service;

    private array $plan;

    private array $approval;

    private UpdateWorkOrderDraft $save;

    private ReleaseWorkOrder $release;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $m = TenantMembership::factory()->create();
        $this->activate($m);
        $this->roleFor($m, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage);
        $this->save = app(UpdateWorkOrderDraft::class);
        $this->release = app(ReleaseWorkOrder::class);
        $customer = app(ManageCustomers::class)->save($m->user, null, ['person_type' => 'company', 'legal_name' => 'Oficina fictícia', 'new_locations' => [['name' => 'Unidade demo', 'type' => 'site']]]);
        $contact = $customer->contacts()->create(['name' => 'Lia Demo']);
        $type = app(SaveAssetType::class)->execute($m->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id, 'asset_type_version_id' => $type->current_version_id, 'status' => 'active', 'specifications' => []]);
        $this->service = Service::factory()->create(['active' => true, 'execution_modes' => 'field']);
        $this->service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->plan = ['customer_id' => $customer->id, 'customer_contact_id' => $contact->id, 'default_location_id' => $customer->locations()->sole()->id, 'scope' => 'Inspeção fictícia', 'direct_reason' => 'Contrato demo', 'coordinator_membership_id' => $m->id,
            'items' => [['service_id' => $this->service->id, 'asset_type_id' => $type->id, 'quantity' => 20], ['service_id' => $this->service->id, 'asset_id' => $asset->id, 'quantity' => 1]]];
        $this->approval = ['authorized_by_name' => 'Lia Demo', 'method' => 'email', 'reference' => 'REF-DEMO', 'occurred_at' => '2025-01-02 10:30:00'];
    }

    private function invalid(callable $action, string $key): void
    {
        try {
            $action();
            $this->fail('Invalid operation accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_inline_type_registration_depends_on_service_compatibility(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $open = Service::factory()->create(['active' => true, 'compatibility_mode' => 'all', 'requires_asset' => true]);
        $order = WorkOrderFixture::accepted($this->member->user, $this->plan);
        $page = Livewire::test(EditWorkOrder::class, ['record' => $order->id]);
        $key = array_key_first($page->get('data.items'));
        $page
            ->set("data.items.$key.service_id", $this->service->id)
            ->assertDontSee('Cadastrar tipo de equipamento')
            ->set("data.items.$key.service_id", $open->id)
            ->callAction(TestAction::make('registerAssetType')->schemaComponent("items.$key.asset_type_id"), [
                'name' => 'Sensor universal',
                'fields' => [['label' => 'Conector', 'type' => 'string', 'required' => false, 'max_length' => 50]],
            ])
            ->assertHasNoActionErrors();
        $type = AssetType::where('name', 'Sensor universal')->sole();
        $page->assertSet("data.items.$key.asset_type_id", $type->id);
        $this->assertSame(50, $type->currentVersion->schema['fields'][0]['max_length']);
        $this->assertSame(1, $this->service->assetTypeLinks()->count());
    }

    public function test_planning_round_trip_preserves_manual_mode_without_changing_the_document_shape(): void
    {
        $this->service->update(['execution_modes' => 'both']);
        $plan = $this->plan;
        $plan['default_mode'] = 'field';
        $plan['items'][0]['mode_override'] = 'laboratory';
        $plan['items'][0]['location_kind'] = 'own_laboratory';
        $plan['items'][1]['mode_override'] = null;
        $order = WorkOrderFixture::accepted($this->member->user, $plan);
        $revision = $order->initialRevision;
        $this->assertSame('field', $revision->default_mode);
        $this->assertSame(['laboratory', 'field'], $revision->items->pluck('planned_mode')->all());
        $this->assertArrayNotHasKey('default_mode', $revision->planningData());
        $this->assertArrayNotHasKey('mode_override', $revision->planningData()['items'][0]);
        $form = DraftForm::display($revision->planningData(), $revision);
        $this->assertSame(['laboratory', null], array_column($form['items'], 'mode_override'));
    }

    public function test_explicit_laboratory_overrides_customer_location_and_other_locations_in_legacy_planning(): void
    {
        $actor = $this->member->user;
        $this->service->update(['execution_modes' => 'both']);
        $plan = $this->plan;
        $plan['default_location_kind'] = 'customer_location';
        $plan['items'][0]['planned_mode'] = 'laboratory';
        $plan['items'][0]['location_kind'] = 'own_laboratory';
        $plan['items'][1]['planned_mode'] = 'field';
        $plan['items'][1]['location_kind'] = 'other';
        $plan['items'][1]['location_name'] = 'Porto fictício';
        $order = WorkOrderFixture::legacy($actor, $plan);
        $this->invalid(fn () => $this->release->execute($actor, $order, $order->fingerprint()), 'revision');
        $snapshot = app(ResolvePlanning::class)->execute($order->planningData(), true, $order->initialRevision);
        $lines = $snapshot['items'];
        $this->assertSame('own_laboratory', $lines[0]['location']['kind']);
        $this->assertArrayNotHasKey('id', $lines[0]['location']);
        $this->assertSame('Porto fictício', $lines[1]['location']['name']);
        $this->assertSame('customer_location', $snapshot['location']['kind']);
    }

    public function test_closure_requires_final_destinations_and_rechecks_permissions_and_balance(): void
    {
        $actor = $this->member->user;
        $order = WorkOrderFixture::accepted($actor, $this->plan);
        $order = $this->release->execute($actor, $order, $order->fingerprint());
        $revision = $order->releasedRevision;
        $lines = $revision->items()->orderBy('line_no')->get();
        $close = app(CompleteWorkOrder::class);
        $dispose = app(RecordFinalDisposition::class);
        $inspect = app(WorkOrderClosureReadiness::class);
        $this->assertDenied(fn () => $close->execute($actor, $order, $revision->id, 'Sem autorização'));
        $this->roleFor($this->member, PermissionKey::WorkOrdersClose, PermissionKey::WorkOrdersReconcile, PermissionKey::ExecutionsRecord, PermissionKey::WorkOrdersRevise, PermissionKey::CustodyRecord);
        $this->invalid(fn () => $close->execute($actor, $order, $revision->id, 'Prematuro'), 'reason');
        $authorization = $this->approval + ['reason' => 'Cliente dispensou a quantidade', 'disposition' => 'waived'];
        $this->invalid(fn () => $dispose->execute($actor, $order, $revision->id, 'planning', $lines[0]->id, ['quantity' => 21, 'expected_remaining' => 20] + $authorization), 'quantity');
        $dispose->execute($actor, $order, $revision->id, 'planning', $lines[0]->id, ['quantity' => 10, 'expected_remaining' => 20] + $authorization);
        $this->invalid(fn () => $dispose->execute($actor, $order, $revision->id, 'planning', $lines[0]->id, ['quantity' => 10, 'expected_remaining' => 20] + $authorization), 'quantity');
        $event = WorkOrderItemDisposition::query()->sole();
        $this->assertDenied(fn () => $event->update(['reason' => 'Alteração retrospectiva']));
        $this->assertDenied(fn () => $event->delete());
        $dispose->reverse($actor, $order, 'planning', $event->id, 'Corrigir alcance da dispensa');
        $this->assertSame(2, WorkOrderItemDisposition::query()->count());
        $this->assertSame('20.000', $inspect->inspect($order)['planning'][$lines[0]->id]['remaining']);
        $dispose->execute($actor, $order, $revision->id, 'planning', $lines[0]->id, ['quantity' => 20, 'expected_remaining' => 20] + $authorization);
        $dispose->execute($actor, $order, $revision->id, 'planning', $lines[1]->id, ['quantity' => 1, 'expected_remaining' => 1, 'disposition' => 'not_performed'] + $authorization);
        $this->assertSame([], $inspect->inspect($order)['blockers']);
        $manage = app(ManageWorkOrderRevisions::class);
        $revisionRelease = app(ReleaseWorkOrderRevision::class);
        $next = $manage->create($actor, $order, (string) Str::uuid(), 'Atualizar observações do planejamento');
        $this->invalid(fn () => $close->execute($actor, $order, $revision->id, 'Rascunho pendente'), 'reason');
        $next = $revisionRelease->execute($actor, $order, $next->id, $next->fingerprint(), $this->approval);
        $order->refresh();
        $revision = $order->releasedRevision;
        $this->assertSame([], $inspect->inspect($order)['blockers']);
        $this->assertSame(2, collect($inspect->inspect($order)['planning'])->sum(fn ($row) => $row['destinations']->count()));
        $custody = app(RecordAssetCustody::class);
        $custodyData = ['asset_ids' => [$lines[1]->asset_id], 'occurred_at' => '2025-01-03 09:00:00'];
        $custody->execute($actor, $order, (string) Str::uuid(), AssetCustodyEventType::Received, $custodyData);
        $this->assertStringContainsString('devolução física pendente', implode(' ', $inspect->inspect($order)['blockers']));
        $this->invalid(fn () => $close->execute($actor, $order, $revision->id, 'Devolução pendente'), 'reason');
        $custody->execute($actor, $order, (string) Str::uuid(), AssetCustodyEventType::Returned, ['occurred_at' => '2025-01-03 10:00:00'] + $custodyData);
        $this->assertSame([], $inspect->inspect($order)['blockers']);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::WorkOrdersClose, PermissionKey::WorkOrdersReconcile);
        $this->assertDenied(fn () => $close->execute($other->user, $order, $revision->id, 'Outra empresa'));
        $this->activate($this->member);
        $closed = $close->execute($actor, $order, $revision->id, 'Destinações conferidas');
        $this->assertSame(WorkOrderStatus::Completed, $closed->operational_status);
        $this->assertSame($this->member->id, $closed->completed_by_membership_id);
        $this->assertSame('Destinações conferidas', $close->execute($actor, $order, $revision->id, 'Reenvio')->closure_reason);
        $this->assertFalse($actor->can('recordExecution', $closed));
        $this->assertFalse($actor->can('recordCustody', $closed));
        $this->assertFalse($actor->can('revise', $closed));
        $this->assertDenied(fn () => $dispose->reverse($actor, $closed, 'planning', $event->id, 'OS encerrada'));
        $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $order->tenant_id)->where('action', 'work_order.completed')->count());
    }

    public function test_proposal_release_freezes_generic_and_specific_items_and_authorization_once(): void
    {
        $user = $this->member->user;
        $order = WorkOrderFixture::accepted($user, $this->plan);
        $this->assertNull($order->document_number_id);
        $this->assertSame(0, DocumentSequence::count());
        $this->assertFalse($user->can('viewAny', DocumentSequence::class));
        $opened = $this->release->execute($user, $order, $order->fingerprint());
        $again = $this->release->execute($user, $order, $order->fingerprint());
        $this->assertSame($opened->document_number_id, $again->document_number_id);
        $this->assertSame('assigned', DocumentNumber::sole()->state->value);
        $this->assertSame(1, DocumentSequence::sole()->counters()->sole()->last_allocated);
        $this->assertSame(WorkOrderStatus::Open, $opened->operational_status);
        $revision = $opened->initialRevision;
        $this->assertSame($revision->id, $opened->current_released_revision_id);
        $this->assertSame(0, $revision->revision_no);
        $this->assertSame('20.000', $revision->snapshot['items'][0]['quantity']);
        $this->assertNull($revision->snapshot['items'][0]['asset']);
        $this->assertSame($this->plan['items'][1]['asset_id'], $revision->snapshot['items'][1]['asset']['id']);
        $this->assertSame('Lia Demo', $revision->snapshot['contact']['name']);
        $this->assertSame('REF-DEMO', OperationalAuthorization::sole()->reference);
        $this->assertCount(2, app(WorkOrderRevisionDiff::class)->compare(null, $revision->snapshot)['items']);
        $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $order->tenant_id)->where('action', 'work_order.opened')->count());
        $this->service->update(['name' => 'Nome alterado']);
        $this->assertSame('Serviço fictício', $revision->refresh()->snapshot['items'][0]['service']['name']);
        $this->assertDenied(fn () => $this->save->execute($user, $this->plan, $order, $order->fingerprint()));
        $this->assertDenied(fn () => $revision->update(['scope' => 'Mudança']));
        $this->assertDenied(fn () => $revision->items->first()->update(['quantity' => 42]));
        $this->assertDenied(fn () => OperationalAuthorization::sole()->update(['reference' => 'Troca']));
        $this->assertDenied(fn () => $opened->delete());
        $this->assertSame(0, WorkOrderRevision::query()->update(['scope' => 'Alteração']));
        $this->assertSame(0, WorkOrderRevisionItem::query()->delete());
        $this->assertSame(0, WorkOrderRevision::query()->whereKey($revision->id)->orWhere('id', 0)->update(['scope' => 'Alteração']));
        $this->assertDenied(fn () => $revision->items->first()->replicate()->save());
        $this->assertSame(2, $revision->items()->count());
    }

    public function test_draft_can_be_incomplete_and_edited_but_never_release_stale_or_invalid_scope(): void
    {
        $user = $this->member->user;
        $d = WorkOrderFixture::accepted($user, ['customer_id' => $this->plan['customer_id'], 'direct_reason' => 'Demo']);
        $this->invalid(fn () => $this->release->execute($user, $d, $d->fingerprint()), 'items');
        $current = $this->save->execute($user, $this->plan, $d, $d->fingerprint());
        $this->invalid(fn () => $this->release->execute($user, $d, $d->fingerprint()), 'revision');
        $this->invalid(fn () => $this->save->execute($user, $this->plan, $d, $d->fingerprint()), 'revision');
        $edit = $current->planningData();
        $key = $current->initialRevision->items[1]->lineage_key;
        array_shift($edit['items']);
        $new = $this->save->execute($user, $edit, $current, $current->fingerprint());
        $this->assertSame($key, $new->initialRevision->items->sole()->lineage_key);
        $this->invalid(fn () => $this->release->execute($user, $new, $new->fingerprint()), 'revision');
        $valid = WorkOrderFixture::accepted($user, $this->plan);
        $this->service->update(['active' => false]);
        $this->invalid(fn () => $this->release->execute($user, $valid, $valid->fingerprint()), 'items.0.service_id');
        $this->assertSame(0, OperationalAuthorization::count());
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_rejects_incompatible_equipment_wrong_customer_mode_and_quantities(): void
    {
        $user = $this->member->user;
        $other = app(ManageCustomers::class)->save($user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente demo']);
        $otherType = app(SaveAssetType::class)->execute($user, null, ['name' => 'Outro tipo demo', 'active' => true, 'fields' => []]);
        $draft = WorkOrderFixture::accepted($user, $this->plan);
        foreach (['items.0.quantity' => '2.01', 'items.1.quantity' => 2, 'items.0.planned_mode' => 'laboratory', 'items.0.asset_type_id' => $otherType->id, 'customer_contact_id' => $other->contacts()->create(['name' => 'Contato demo'])->id, 'tenant_id' => 999] as $key => $value) {
            $data = $this->plan;
            data_set($data, $key, $value);
            $this->invalid(fn () => $this->save->execute($user, $data, $draft, $draft->fingerprint()), $key);
        }
        $data = ['customer_id' => $other->id, 'customer_contact_id' => null, 'default_location_id' => null] + $this->plan;
        $this->invalid(fn () => $this->save->execute($user, $data, $draft, $draft->fingerprint()), 'items.1.asset_id');

        $this->expectException(QueryException::class);
        DB::table('work_order_revision_items')->where('work_order_revision_id', $draft->initialRevision->id)->update(['customer_id' => $other->id]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_coordinator_options_require_active_access_and_planning_grants_in_this_company(): void
    {
        $m = $this->member;
        $this->actingAs($m->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($m->tenant);
        $order = WorkOrderFixture::accepted($m->user, $this->plan);
        $new = fn () => TenantMembership::factory()->for($m->tenant)->create();
        $planner = $new();
        $this->roleFor($planner, PermissionKey::WorkOrdersManage);
        $this->roleFor($planner, PermissionKey::WorkOrdersManage);
        $other = $new();
        $this->roleFor($other, PermissionKey::WorkOrdersRelease, PermissionKey::WorkOrdersAssign);
        $inactive = $new();
        $this->roleFor($inactive, PermissionKey::WorkOrdersManage)->update(['active' => false]);
        $suspended = $new();
        $this->roleFor($suspended, PermissionKey::WorkOrdersManage);
        $suspended->update(['status' => 'inactive', 'disabled_at' => now()]);
        $disabled = $new();
        $this->roleFor($disabled, PermissionKey::WorkOrdersManage);
        $disabled->user->forceFill(['disabled_at' => now()])->save();
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::WorkOrdersManage);
        $this->activate($m);
        $this->assertSame([$m->id], array_keys(WorkOrderResource::coordinators()));
        $this->roleFor($m, PermissionKey::WorkOrdersAssign);
        $this->assertArrayHasKey($other->id, WorkOrderResource::activeMembers());
        $expected = [$m->id, $planner->id];
        $this->assertEqualsCanonicalizing($expected, array_keys(WorkOrderResource::coordinators()));
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])
            ->assertFormFieldExists('coordinator_membership_id', fn ($field) => collect(array_keys($field->getOptions()))->sort()->values()->all() === $expected)
            ->set('data.coordinator_membership_id', $other->id)->call('save')->assertHasFormErrors(['coordinator_membership_id']);
        foreach ([$inactive, $suspended, $disabled, $foreign, $other] as $invalid) {
            $this->invalid(fn () => $this->save->execute($m->user, ['coordinator_membership_id' => $invalid->id] + $order->planningData(), $order, $order->fingerprint()), 'coordinator_membership_id');
        }
        $this->assertSame($m->id, $order->refresh()->coordinator_membership_id);
        $order = $this->save->execute($m->user, ['coordinator_membership_id' => $planner->id] + $order->planningData(), $order, $order->fingerprint());
        $this->assertSame($planner->id, $order->coordinator_membership_id);
        $this->assertSame($m->id, $order->planning_started_by_membership_id);
    }

    public function test_coordinator_can_be_the_owner_but_restricted_mode_still_limits_assignment(): void
    {
        $member = $this->member;
        $owner = TenantMembership::factory()->for($member->tenant)->create();
        $context = app(TenantContext::class);
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $owner->tenant, $owner->id, 'Empresa de teste', 'password');
        $this->activate($owner->refresh());
        $this->actingAs($owner->user);
        $this->assertEqualsCanonicalizing([$owner->id, $member->id], array_keys(WorkOrderResource::coordinators()));
        $draft = WorkOrderFixture::accepted($owner->user, ['coordinator_membership_id' => $owner->id] + $this->plan);
        $role = $this->roleWith([PermissionKey::WorkOrdersManage]);
        $context->activate($owner->user, $owner->tenant, $role->id);
        $this->assertSame([$owner->id], array_keys(WorkOrderResource::coordinators()));
        $this->assertDenied(fn () => $this->save->execute($owner->user, ['coordinator_membership_id' => $member->id] + $draft->planningData(), $draft, $draft->fingerprint()));
        $this->activate($member);
        $this->actingAs($member->user);
        $this->assertEqualsCanonicalizing([$owner->id, $member->id], array_keys(WorkOrderResource::coordinators($owner->id)));
        $draft = $this->save->execute($member->user, ['coordinator_membership_id' => $member->id] + $draft->planningData(), $draft, $draft->fingerprint());
        $this->assertSame($member->id, $draft->coordinator_membership_id);
        $this->assertSame($owner->id, $draft->planning_started_by_membership_id);
        $this->roleFor($member, PermissionKey::WorkOrdersAssign);
        $this->assertArrayHasKey($owner->id, WorkOrderResource::coordinators());
    }

    public function test_coordinator_grant_is_rechecked_at_release_and_revision_without_rewriting_history(): void
    {
        $m = $this->member;
        $this->roleFor($m, PermissionKey::WorkOrdersAssign, PermissionKey::WorkOrdersRevise);
        $planner = TenantMembership::factory()->for($m->tenant)->create();
        $grant = $this->roleFor($planner, PermissionKey::WorkOrdersManage);
        $order = WorkOrderFixture::accepted($m->user, ['coordinator_membership_id' => $planner->id] + $this->plan);
        $grant->update(['active' => false]);
        $this->invalid(fn () => $this->release->execute($m->user, $order, $order->fingerprint()), 'coordinator_membership_id');
        $this->assertNull($order->refresh()->document_number_id);
        $grant->update(['active' => true]);
        $order = $this->release->execute($m->user, $order, $order->fingerprint());
        $original = $order->releasedRevision->snapshot;
        $revisions = app(ManageWorkOrderRevisions::class);
        $draft = $revisions->create($m->user, $order, (string) Str::uuid(), 'Reprogramar visita');
        $grant->update(['active' => false]);
        $this->invalid(fn () => $revisions->save($m->user, $order, $draft->id, $draft->fingerprint(), ['change_reason' => 'Planejar'] + $draft->planningData(), []), 'coordinator_membership_id');
        $this->invalid(fn () => app(ReleaseWorkOrderRevision::class)->execute($m->user, $order, $draft->id, $draft->fingerprint(), []), 'coordinator_membership_id');
        $this->assertSame($original, $order->refresh()->releasedRevision->snapshot);
        $this->assertSame($planner->id, $order->coordinator_membership_id);
    }

    public function test_permissions_and_tenant_isolation(): void
    {
        $m = $this->member;
        $order = WorkOrderFixture::accepted($m->user, $this->plan);
        $other = TenantMembership::factory()->for($m->tenant)->create();
        $eligible = TenantMembership::factory()->for($m->tenant)->create();
        $this->roleFor($eligible, PermissionKey::WorkOrdersManage);
        $this->assertDenied(fn () => $this->save->execute($m->user, ['coordinator_membership_id' => $eligible->id] + $this->plan, $order, $order->fingerprint()));
        $this->activate($other);
        $this->assertDenied(fn () => $this->save->execute($other->user, $this->plan, $order, $order->fingerprint()));
        $this->roleFor($other, PermissionKey::WorkOrdersManage);
        $this->assertDenied(fn () => $this->release->execute($other->user, $order, $order->fingerprint()));
        $external = TenantMembership::factory()->create();
        $this->activate($external);
        $this->roleFor($external, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease);
        $this->assertNull(WorkOrder::find($order->id));
        $this->assertDenied(fn () => $this->save->execute($external->user, $this->plan, $order, $order->fingerprint()));
        $this->assertDenied(fn () => $this->release->execute($external->user, $order, $order->fingerprint()));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_editing_an_existing_order_never_allows_switching_customers(): void
    {
        $member = $this->member;
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $order = WorkOrderFixture::accepted($member->user, $this->plan);
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])
            ->assertFormFieldIsDisabled('customer_id')->assertDontSee('Cadastrar novo cliente')
            ->assertSet('data.coordinator_membership_id', $member->id)
            ->assertSet('data.customer_contact_id', $this->plan['customer_contact_id'])
            ->assertSet('data.default_location_id', $this->plan['default_location_id']);
        $other = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente demo']);
        $this->invalid(fn () => $this->save->execute($member->user, [
            'customer_id' => $other->id, 'direct_reason' => 'Tentativa',
        ], $order, $order->fingerprint()), 'customer_id');
        $this->assertSame($this->plan['customer_id'], $order->refresh()->customer_id);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_inline_registration_and_multi_selection_preserve_the_draft_and_individual_equipment(): void
    {
        $member = $this->member;
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $asset = Asset::sole();
        $asset->update(['tag' => 'MP-001']);
        $order = WorkOrderFixture::accepted($this->member->user, ['items' => [$this->plan['items'][0]]] + $this->plan);
        $case = WorkOrderFixture::attachCase($order);
        $page = Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'caseItemsOnly' => true]);
        $key = array_key_first($page->get('data.items'));
        $page->call('openItemDetails', $key)
            ->set('data.direct_reason', 'Contrato de demonstração')
            ->set('data.scope', 'Escopo preservado')
            ->set("data.items.$key.service_id", $this->service->id)
            ->assertSet("data.items.$key.kind", 'type')
            ->assertSet("data.items.$key.asset_type_id", $asset->asset_type_id)
            ->set("data.items.$key.kind", 'asset')
            ->set("data.items.$key.asset_ids", [$asset->id]);
        $action = TestAction::make('registerAsset')->schemaComponent("items.$key.asset_ids");
        $page->mountAction($action)->assertActionMounted($action)
            ->assertSchemaStateSet(['customer_id' => $asset->customer_id, 'asset_type_id' => $asset->asset_type_id])
            ->assertDontSee('Cadastrar tipo de equipamento')
            ->fillForm(['tag' => 'MP-001'])->callMountedAction()->assertHasActionErrors(['confirm_duplicates']);
        $this->assertSame(1, Asset::count());
        $page->fillForm(['tag' => 'MP-002'])->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('data.scope', 'Escopo preservado');
        $new = Asset::where('tag', 'MP-002')->sole();
        $this->assertSame($asset->customer_id, $new->customer_id);
        $this->assertDatabaseHas('service_case_assets', ['service_case_id' => $case->id, 'asset_id' => $new->id]);
        $this->assertSame([], $new->specifications);
        $this->assertSame(1, WorkOrder::count());
        $page->assertSet("data.items.$key.asset_ids", [$asset->id, $new->id])
            ->call('saveCaseItem', $key)->assertHasNoErrors()->assertNotified('Item salvo');
        $order = WorkOrder::sole();
        $items = $order->initialRevision->items;
        $this->assertNull($items->sole()->asset_id);
        $this->assertSame('20.000', $items->sole()->quantity);
        $this->assertEqualsCanonicalizing([$asset->id, $new->id], $items->sole()->equipmentLinks()->pluck('asset_id')->all());
        $editor = Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'caseItemsOnly' => true]);
        $key = array_key_first($editor->get('data.items'));
        $editor->call('openItemDetails', $key)->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame($items->pluck('lineage_key')->all(), $order->fresh()->initialRevision->items->pluck('lineage_key')->all());
    }

    public function test_multi_selection_maps_validation_errors_to_original_rows_without_partial_writes(): void
    {
        $this->actingAs($this->member->user);
        $first = Asset::sole();
        $order = WorkOrderFixture::accepted($this->member->user, $this->plan);
        $case = WorkOrderFixture::attachCase($order);
        $second = app(RegisterFormOption::class)->asset($this->member->user, new WorkOrderRegistration($order), $first->customer_id, $this->service->id, [
            'asset_type_id' => $first->asset_type_id, 'customer_id' => 0, 'status' => 'inactive',
        ]);
        $this->assertSame($first->customer_id, $second->customer_id);
        $this->assertDatabaseHas('service_case_assets', ['service_case_id' => $case->id, 'asset_id' => $second->id]);
        $this->assertSame('active', $second->status->value);
        $data = $this->plan;
        $data['items'] = [
            ['kind' => 'asset', 'service_id' => $this->service->id, 'asset_ids' => [$first->id, $second->id]],
            ['kind' => 'type', 'quantity' => '1.25'] + $this->plan['items'][0],
        ];
        $this->invalid(fn () => DraftForm::save($data, $order, $order->fingerprint()), 'items.1.quantity');
        $data['items'][0]['asset_ids'] = [$first->id, $first->id];
        $this->invalid(fn () => DraftForm::save($data, $order, $order->fingerprint()), 'items.0.asset_ids');
        $this->assertSame(1, WorkOrder::count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_inline_customer_contact_and_locations_are_permanent_and_selected_in_the_right_fields(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $contact = TestAction::make('registerContact')->schemaComponent('customer_contact_id');
        $new = app(ManageCustomers::class)->save($this->member->user, null, ['legal_name' => 'Cliente novo demo', 'person_type' => 'company']);
        $location = TestAction::make('registerLocation')->schemaComponent('default_location_id');

        $order = WorkOrderFixture::accepted($this->member->user, [
            'customer_id' => $new->id, 'direct_reason' => 'Contrato fictício',
            'items' => [['quantity' => 8] + $this->plan['items'][0]],
        ]);
        $page = Livewire::test(EditWorkOrder::class, ['record' => $order->id]);
        $key = array_key_first($page->get('data.items'));
        $itemLocation = TestAction::make('registerLocation')->schemaComponent("items.$key.customer_location_id");
        $page->assertSet('data.customer_id', $new->id)
            ->assertSet("data.items.$key.customer_location_id", null)
            ->callAction($contact, ['name' => 'Ana Fictícia', 'position' => 'Gerente', 'email' => 'ana@example.test'])
            ->assertHasNoActionErrors()->assertSet('data.customer_contact_id', $new->contacts()->sole()->id)
            ->mountAction($location)->assertMountedActionModalSee('Salvar e selecionar')->assertMountedActionModalSee('mesmo se você descartar o formulário')
            ->fillForm(['name' => 'Sede demo', 'type_name' => 'Sede', 'address' => ['city' => 'Santos']])->callMountedAction()
            ->assertHasNoActionErrors()->assertNotified('Instalação cadastrada e selecionada');
        $site = $new->locations()->sole();
        $this->assertSame('Santos', $site->address['city']);
        $page->callAction($itemLocation, [
            'type_name' => 'Embarcação',
            'name' => 'Barco demo',
        ])->assertHasNoActionErrors();
        $boat = $new->locations()->where('name', 'Barco demo')->sole();
        $this->assertSame('vessel', $boat->type->value);
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame(4, DB::table('activity_logs')->where('tenant_id', $new->tenant_id)->where('customer_id', $new->id)
            ->whereIn('action', ['customer.created', 'customer_contact.created', 'customer_location.created'])->count());
        $page->assertSet("data.items.$key.customer_location_id", $boat->id)->assertSet('data.default_location_id', $site->id)
            ->assertSet("data.items.$key.quantity", 8)->assertSet('data.direct_reason', 'Contrato fictício')
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $revision = WorkOrder::sole()->initialRevision;
        $this->assertSame($new->id, $revision->customer_id);
        $this->assertSame($new->contacts()->sole()->id, $revision->customer_contact_id);
        $this->assertSame($site->id, $revision->default_location_id);
        $this->assertSame($boat->id, $revision->items->sole()->customer_location_id);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_inline_service_updates_only_its_row_and_reuses_catalog_validation_and_defaults(): void
    {
        $member = $this->member;
        $this->roleFor($member, PermissionKey::ServicesManage);
        $order = WorkOrderFixture::accepted($member->user, $this->plan);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $page = Livewire::test(EditWorkOrder::class, ['record' => $order->id])->assertDontSee('Cadastrar novo cliente')
            ->assertSee('Cadastrar novo contato')->assertSee('Cadastrar unidade ou instalação')->assertSee('Cadastrar novo serviço');
        [$first, $second] = array_keys($page->get('data.items'));
        $action = TestAction::make('registerService')->schemaComponent("items.$first.service_id");
        $typeId = $this->plan['items'][0]['asset_type_id'];
        $page->mountAction($action)->assertActionMounted($action)
            ->fillForm(['name' => 'Ensaio demo', 'service_category_id' => $this->service->service_category_id,
                'default_classification' => 'non_accredited', 'prices' => ['non_accredited' => '10,239'], 'execution_modes' => 'laboratory', 'compatibility_mode' => 'specific',
                'asset_type_ids' => [$typeId]])
            ->callMountedAction()->assertHasActionErrors(['prices.non_accredited'])
            ->assertSet("data.items.$first.service_id", $this->service->id)
            ->fillForm(['prices' => ['non_accredited' => '10,23']])->callMountedAction()->assertHasNoActionErrors();
        $new = Service::where('name', 'Ensaio demo')->sole();
        $this->assertTrue($new->active);
        $this->assertSame('10.23', $new->suggestedPriceFor('non_accredited'));
        $this->assertSame(['certificate', 'certificate', 'certificate'], $new->documentDefaults->pluck('document_kind')->all());
        $this->assertSame([$typeId], $new->assetTypeLinks->pluck('asset_type_id')->all());
        $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $member->tenant_id)->where('action', 'service.created')->count());
        $this->assertSame($this->service->id, $order->fresh()->initialRevision->items->first()->service_id);
        $page->assertSet("data.items.$first.service_id", $new->id)->assertSet("data.items.$first.planned_mode", 'laboratory')
            ->assertSet("data.items.$first.asset_type_id", $typeId)->assertSet("data.items.$first.quantity", '20')
            ->assertSet("data.items.$second.service_id", $this->service->id)
            ->assertSet("data.items.$second.asset_ids", [$this->plan['items'][1]['asset_id']])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame($new->id, $order->fresh()->initialRevision->items->first()->service_id);
    }

    public function test_inline_options_recheck_tenant_draft_customer_and_individual_permissions(): void
    {
        $member = $this->member;
        $order = WorkOrderFixture::accepted($member->user, $this->plan);
        $register = app(RegisterFormOption::class);
        $draft = new WorkOrderRegistration($order);
        $creating = new WorkOrderRegistration(null);
        $contact = ['name' => 'Contato fictício'];
        $address = ['name' => 'Local fictício', 'type' => 'site'];
        $other = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::WorkOrdersManage);
        $this->assertDenied(fn () => $register->customer($other->user, $creating, []));
        $this->assertDenied(fn () => $register->location($other->user, $draft, $order->customer_id, $address));
        $this->assertDenied(fn () => $register->contact($other->user, $creating, $order->customer_id, $contact));
        $this->assertDenied(fn () => $register->service($other->user, $draft, []));
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomersManage);
        $this->assertDenied(fn () => $register->customer($foreign->user, $creating, []));
        $this->roleFor($foreign, PermissionKey::WorkOrdersManage);
        $this->assertDenied(fn () => $register->contact($foreign->user, $creating, $order->customer_id, $contact));
        $this->assertDenied(fn () => $register->location($foreign->user, $draft, $order->customer_id, $address));
        $this->activate($member);
        $extra = app(ManageCustomers::class)->save($member->user, null, ['legal_name' => 'Outro demo', 'person_type' => 'individual']);
        $this->invalid(fn () => $register->customer($member->user, $draft, []), 'customer_id');
        $this->invalid(fn () => $register->location($member->user, $draft, $extra->id, $address), 'customer_id');
        app(ManageCustomers::class)->changeStatus($member->user, $extra, false);
        $this->assertDenied(fn () => $register->contact($member->user, $creating, $order->customer_id, $contact));
        $this->roleFor($member, PermissionKey::ServicesManage);
        $this->release->execute($member->user, $order, $order->fingerprint());
        $this->assertDenied(fn () => $register->contact($member->user, $draft, $order->customer_id, $contact));
        $this->assertDenied(fn () => $register->location($member->user, $draft, $order->customer_id, $address));
        $this->assertDenied(fn () => $register->service($member->user, $draft, []));
        $this->assertSame(1, $order->customer->contacts()->count());
        $this->assertSame(1, $order->customer->locations()->count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_contextual_registration_checks_permissions_customer_and_compatibility(): void
    {
        $member = $this->member;
        $order = WorkOrderFixture::accepted($member->user, $this->plan);
        WorkOrderFixture::attachCase($order);
        $register = app(RegisterFormOption::class);
        $draft = new WorkOrderRegistration($order);
        $data = ['asset_type_id' => $this->plan['items'][0]['asset_type_id']];
        $this->invalid(fn () => $register->assetType($member->user, $draft, null, ['name' => 'Tipo incompatível'], $this->service->id), 'name');
        $this->invalid(fn () => $register->asset($member->user, $draft, $order->customer_id, null, $data), 'asset_type_id');
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Tipo não atendido', 'active' => true, 'fields' => []]);
        $this->invalid(fn () => $register->asset($member->user, $draft, $order->customer_id, $this->service->id, ['asset_type_id' => $type->id]), 'asset_type_id');
        $this->invalid(fn () => $register->asset($member->user, $draft, $order->customer_id + 1, $this->service->id, $data), 'customer_id');
        $other = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::WorkOrdersManage);
        $this->assertDenied(fn () => $register->asset($other->user, $draft, $order->customer_id, $this->service->id, $data));
        $this->actingAs($other->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($other->tenant);
        $editor = Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'caseItemsOnly' => true]);
        $key = array_key_first($editor->get('data.items'));
        $editor->call('openItemDetails', $key)->set("data.items.$key.kind", 'asset')
            ->assertSee('Equipamentos do cliente')->assertDontSee('Cadastrar novo equipamento')
            ->assertDontSee('Cadastrar novo cliente')->assertDontSee('Cadastrar novo contato')
            ->assertDontSee('Cadastrar unidade ou instalação')->assertDontSee('Cadastrar novo serviço');
        $this->activate($member);
        $this->release->execute($member->user, $order, $order->fingerprint());
        $this->assertDenied(fn () => $register->asset($member->user, $draft, $order->customer_id, $this->service->id, $data));
        $this->assertSame(1, Asset::count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_pages_search_edit_and_confirm_only_saved_planning(): void
    {
        $m = $this->member;
        $this->actingAs($m->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($m->tenant);
        $order = WorkOrderFixture::accepted($m->user, $this->plan);
        $this->assertCount(2, $order->initialRevision->items);
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->fillForm(['purchase_order_reference' => 'PED-FICTICIO'])->call('save')->assertHasNoFormErrors()->assertRedirect();
        Livewire::test(ListWorkOrders::class)->searchTable('PED-FICTICIO')->assertCanSeeTableRecords([$order]);
        Livewire::test(ViewWorkOrder::class, ['record' => $order->id])->assertSee('OS em planejamento')->callAction('release')->assertHasNoActionErrors()->assertRedirect();
        $order->refresh();
        $this->service->update(['name' => 'Outro nome']);
        Livewire::test(ViewWorkOrder::class, ['record' => $order->id])->assertSee($order->number->display_number)->assertSee('Serviço fictício')->assertDontSee('Responsabilidades das partes')->assertDontSee('Outro nome')->assertActionHidden('release');
        Livewire::test(ListWorkOrders::class)->filterTable('operational_status', 'draft')->assertCanNotSeeTableRecords([$order]);
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->assertForbidden();
    }

    public function test_failure_after_assignment_rolls_back_number_authorization_and_audit(): void
    {
        $actor = $this->member->user;
        $draft = WorkOrderFixture::accepted($actor, $this->plan);
        $events = DB::table('activity_logs')->where('tenant_id', $draft->tenant_id);
        $initial = $events->count();
        WorkOrderRevision::updating(function (WorkOrderRevision $revision) {
            if ($revision->status === 'released') {
                throw new \RuntimeException('Simulated snapshot failure');
            }
        });
        try {
            $this->release->execute($actor, $draft, $draft->fingerprint());
            $this->fail('Release should have failed.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated snapshot failure', $exception->getMessage());
        }
        $this->assertSame($initial, $events->count());
        $this->assertSame(WorkOrderStatus::Planning, $draft->refresh()->operational_status);
        $this->assertNull($draft->initialRevision->items->first()->planning_snapshot);
        $this->assertSame(0, OperationalAuthorization::count());
        $this->assertSame(0, DocumentNumber::count());
        $this->assertSame(0, DocumentSequence::count());
    }

    public function test_release_only_role_uses_existing_sequence_without_configuration_rights(): void
    {
        $member = $this->member;
        $this->roleFor($member, PermissionKey::NumberingManage, PermissionKey::WorkOrdersAssign);
        $other = TenantMembership::factory()->for($member->tenant)->create();
        $this->roleFor($other, PermissionKey::WorkOrdersRelease);
        $draft = WorkOrderFixture::accepted($member->user, $this->plan);
        $this->invalid(fn () => $this->save->execute($member->user, ['coordinator_membership_id' => $other->id] + $draft->planningData(), $draft, $draft->fingerprint()), 'coordinator_membership_id');
        app(ConfigureDocumentNumbering::class)->execute($member->user, DocumentType::WorkOrder, [
            'default' => ['prefix' => 'FICTICIA-', 'initial_counter' => 77, 'padding' => 3, 'year_format' => 'none', 'reset_annually' => false],
        ]);
        $this->activate($other);
        $this->assertFalse($other->user->can('create', WorkOrder::class));
        $this->assertFalse($other->user->can('viewAny', DocumentSequence::class));
        $this->assertTrue($other->user->can('view', $draft));
        $this->assertDenied(fn () => app(DocumentNumberAllocator::class)->assignToWorkOrder($other->user, $draft));
        $opened = $this->release->execute($other->user, $draft, $draft->fingerprint());
        $this->assertSame('FICTICIA-077', $opened->number->display_number);
        $this->assertSame($other->id, OperationalAuthorization::sole()->recorded_by_membership_id);
    }

    public function test_foreign_work_order_routes_and_relations_are_inaccessible(): void
    {
        $draft = WorkOrderFixture::accepted($this->member->user, $this->plan);
        $external = TenantMembership::factory()->create();
        $this->activate($external);
        $this->roleFor($external, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease);
        $this->actingAs($external->user);
        $this->get("/app/{$external->tenant->slug}/work-orders/{$draft->id}")->assertNotFound();
        $this->get("/app/{$external->tenant->slug}/work-orders/{$draft->id}/edit")->assertNotFound();
        Filament::setTenant($this->member->tenant);
        $this->activate($this->member);
        $this->invalid(fn () => $this->save->execute($this->member->user, ['coordinator_membership_id' => $external->id] + $this->plan, $draft, $draft->fingerprint()), 'coordinator_membership_id');
        $this->assertDenied(fn () => $this->save->execute($external->user, $this->plan, $draft, $draft->fingerprint()));
    }

    public function test_abandoned_request_key_cannot_be_reassigned_to_a_draft(): void
    {
        $member = $this->member;
        $this->roleFor($member, PermissionKey::NumberingManage);
        $draft = WorkOrderFixture::accepted($member->user, $this->plan);
        $allocator = app(DocumentNumberAllocator::class);
        $reservation = $allocator->reserveForIssuance($member->user, DocumentType::WorkOrder, "work-order.{$draft->id}.release.0");
        $allocator->abandon($member->user, $reservation, 'Reserva fictícia abandonada');
        $this->invalid(fn () => $this->release->execute($member->user, $draft, $draft->fingerprint()), 'sequence');
        $this->assertSame('abandoned', DocumentNumber::sole()->state->value);
        $this->assertSame(WorkOrderStatus::Planning, $draft->refresh()->operational_status);
        $this->assertSame(0, OperationalAuthorization::count());
    }

    public function test_invalid_dates_and_foreign_line_identity_do_not_replace_existing_planning(): void
    {
        $actor = $this->member->user;
        $first = WorkOrderFixture::accepted($actor, $this->plan);
        $this->invalid(fn () => $this->save->execute($actor, [
            'expected_start_date' => '2027-04-01', 'expected_delivery_date' => '2027-03-01',
        ] + $this->plan, $first, $first->fingerprint()), 'expected_delivery_date');
        $second = WorkOrderFixture::accepted($actor, $this->plan);
        $before = $first->fingerprint();
        $this->invalid(fn () => $this->save->execute($actor, $second->planningData(), $first, $before), 'items.0.service_id');
        $this->assertSame($before, $first->fresh()->fingerprint());
        $this->assertSame(2, $first->initialRevision->items()->count());
    }
}
