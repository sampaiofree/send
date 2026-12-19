<?php

namespace Tests\Feature\Proposals;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Proposals\SaveProposalDraft;
use App\Enums\PermissionKey;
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
use App\Models\WorkOrder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ProposalDraftTest extends AuthorizationTestCase
{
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
        $this->roleFor($member, PermissionKey::ProposalsManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage);
        $this->customer = $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício comercial', 'new_locations' => [['name' => 'Instalação demo', 'type' => 'site']]]);
        $this->type = $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $this->service = $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'suggested_price' => '120.00', 'commercial_description' => 'Calibração de manômetro']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->fractional = Service::factory()->create(['name' => 'Consultoria fictícia', 'active' => true, 'execution_modes' => 'field', 'requires_asset' => false, 'compatibility_mode' => 'all', 'billing_unit' => 'hora']);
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

    public function test_generic_quantities_exact_prices_and_revision_draft_identity(): void
    {
        $save = app(SaveProposalDraft::class);
        $actor = $this->member->user;
        $proposal = $save->execute($actor, $this->data);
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
        $this->assertSame($proposal->id, $save->execute($actor, $this->data)->id);
        $this->assertSame(1, Proposal::query()->count());

        $fingerprint = $proposal->fingerprint();
        $this->service->update(['suggested_price' => '400.00']);
        $this->assertSame('100.10', $proposal->refresh()->draftRevision->items[0]->unit_price);
        $edit = $proposal->draftData();
        $edit['items'][0]['quantity'] = '21';
        $edit['model_type'] = 'commercial';
        $retainedId = $edit['items'][0]['id'];
        $edited = $save->execute($actor, $edit, $proposal, $fingerprint);
        $this->assertSame($revision->id, $edited->draftRevision->id);
        $this->assertSame($retainedId, $edited->draftRevision->items[0]->id);
        $this->assertSame('2088.10', $edited->draftRevision->grand_total);
        $this->assertSame('100.10', $edited->draftRevision->items[0]->unit_price);
        $this->invalid(fn () => $save->execute($actor, $edit, $proposal, $fingerprint), 'revision');
        $this->invalid(fn () => $save->execute($actor, $this->data), 'registration_key');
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
        $this->invalid(fn () => $save->execute($actor, $data), 'items.0.discount');
        $data = $this->data;
        $data['items'][0]['quantity'] = '20.5';
        $this->invalid(fn () => $save->execute($actor, $data), 'items.0.quantity');
        $data = $this->data;
        $data['items'][0]['asset_id'] = $asset->id;
        $this->invalid(fn () => $save->execute($actor, $data), 'items.0.quantity');
        $data['items'][0]['quantity'] = '1';
        $data['items'][0]['unit_price'] = '120.00';
        $data['items'][0]['discount'] = '0.00';
        $proposal = $save->execute($actor, $data);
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
        $proposal = app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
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
    public function test_filament_create_view_edit_and_navigation(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $page = Livewire::test(CreateProposal::class)
            ->assertSee('Nova proposta')
            ->fillForm(['customer_id' => $this->customer->id, 'items' => [[]]])
            ->set('data.items.0.service_id', $this->service->id)
            ->assertSet('data.items.0.unit_price', '120.00')
            ->set('data.items.0.quantity', '20')
            ->set('data.items.0.unit_price', '100.10')
            ->set('data.items.0.discount', '15.25')
            ->assertSee('R$ 1.986,75')
            ->set('data.model_type', 'technical')
            ->assertFormFieldIsVisible('supplier_responsibilities')
            ->assertFormFieldIsVisible('customer_responsibilities')
            ->set('data.technical_scope', 'Calibração fictícia')
            ->set('data.customer_responsibilities', 'Disponibilizar equipamentos');
        $page->call('create')->assertHasNoFormErrors()->assertRedirect();
        $proposal = Proposal::sole();
        $this->assertSame('1986.75', $proposal->draftRevision->grand_total);
        Livewire::test(ListProposals::class)->assertSee('Cliente fictício comercial')->assertSee('R$ 1.986,75');
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertSee('Proposta em rascunho')->assertSee('Disponibilizar equipamentos')->assertSee('R$ 1.986,75');
        $edit = Livewire::test(EditProposal::class, ['record' => $proposal->id]);
        $key = array_key_first($edit->get('data.items'));
        $edit->assertSet("data.items.$key.quantity", '20')->set("data.items.$key.discount", '20.00')->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame('1982.00', $proposal->refresh()->draftRevision->grand_total);
    }
}
