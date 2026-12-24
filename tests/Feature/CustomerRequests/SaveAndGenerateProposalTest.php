<?php

namespace Tests\Feature\CustomerRequests;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Enums\CustomerRequestStatus as Status;
use App\Enums\PermissionKey as Key;
use App\Filament\Resources\CustomerRequestResource\Pages\CreateCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Files\PrivateFiles;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class SaveAndGenerateProposalTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private Service $service;

    private array $input;

    private ManageCustomerRequests $requests;

    private ConvertCustomerRequest $converter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, Key::CustomersManage, Key::CustomerRequestsView, Key::CustomerRequestsManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Oficina fictícia', 'new_locations' => [['name' => 'Oficina', 'type' => 'site']]]);
        $this->service = Service::factory()->create(['active' => true, 'requires_asset' => false, 'execution_modes' => 'laboratory', 'compatibility_mode' => 'all', 'default_classification' => 'non_accredited']);
        $this->service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '1234.56']);
        $this->input = [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->create(['name' => 'João Demo'])->id,
            'customer_location_id' => $customer->locations()->sole()->id, 'desired_date' => '2027-02-16', 'notes' => 'Contato por telefone',
            'items' => [['description' => 'Ajuste', 'service_id' => $this->service->id, 'quantity' => 2, 'notes' => 'Selo azul', 'tag' => 'EX-123']],
        ];
        $this->requests = app(ManageCustomerRequests::class);
        $this->converter = app(ConvertCustomerRequest::class);
    }

    public function test_default_mode_keeps_manual_and_service_specific_choices_during_conversion(): void
    {
        $this->roleFor($this->member, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $both = Service::factory()->create(['active' => true, 'requires_asset' => false, 'execution_modes' => 'both', 'compatibility_mode' => 'all', 'default_classification' => 'non_accredited']);
        $both->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '20.00']);
        $this->input['default_mode'] = 'field';
        $this->input['items'][] = ['service_id' => $both->id, 'quantity' => 1];
        $this->input['items'][] = ['service_id' => $both->id, 'quantity' => 1, 'planned_mode' => 'laboratory'];
        $request = $this->converter->saveAndGenerate($this->member->user, $this->input, null, null, (string) Str::uuid());
        $revision = $request->proposals->sole()->draftRevision;
        $this->assertSame('field', $request->default_mode);
        $this->assertSame('field', $revision->default_mode);
        $this->assertSame(['laboratory', 'field', 'laboratory'], $revision->items->pluck('planned_mode')->all());
        $this->assertSame([null, null, 'laboratory'], $revision->items->pluck('mode_override')->all());
    }

    public function test_request_can_transfer_an_unclassified_negotiated_price_to_the_draft(): void
    {
        $this->roleFor($this->member, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->service->update(['default_classification' => null]);
        $this->input['items'][0]['negotiated_price'] = '90.00';
        $request = $this->converter->saveAndGenerate($this->member->user, $this->input, null, null, (string) Str::uuid());
        $item = $request->proposals->sole()->draftRevision->items->sole();
        $this->assertNull($item->classification_hint);
        $this->assertSame('90.00', $item->unit_price);
    }

    public function test_create_generates_one_editable_draft_preserving_zero_origin_and_details(): void
    {
        $this->roleFor($this->member, Key::CustomerRequestsConvert, Key::ProposalsManage, Key::AssetsManage, Key::AssetTypesManage);
        $actor = $this->member->user;
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Tipo demo', 'active' => true, 'fields' => []]);
        $asset = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $this->input['customer_id'], 'asset_type_id' => $type->id, 'status' => 'active']);
        $calibration = Service::factory()->create(['active' => true, 'requires_asset' => true, 'execution_modes' => 'laboratory', 'compatibility_mode' => 'all', 'default_classification' => 'non_accredited']);
        $calibration->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '1234.56']);
        $this->input['items'][0]['negotiated_price'] = '0';
        $this->input['items'][] = ['service_id' => $calibration->id, 'asset_id' => $asset->id, 'quantity' => 1];
        $page = Livewire::test(CreateCustomerRequest::class)->assertSee('Salvar e gerar proposta')->assertSee('Encaminhar ao comercial')->assertSee('Salvar rascunho');
        $key = $page->get('registrationKey');
        $page->fillForm($this->input)->call('saveAndGenerate')->assertHasNoFormErrors()->assertNotified('Proposta criada em rascunho');
        $request = CustomerRequest::sole();
        $proposal = Proposal::sole();
        $page->assertRedirect(ProposalResource::getUrl('edit', ['record' => $proposal]));
        $this->assertSame(Status::Converted, $request->status);
        $this->assertSame($proposal->id, $request->proposals()->sole()->id);
        $revision = $proposal->draftRevision;
        $this->assertSame('draft', $revision->status);
        $this->assertSame($actor->name, $revision->reviewer_name);
        $this->assertSame('1234.56', $revision->grand_total);
        $this->assertSame('0.00', $revision->items[0]->unit_price);
        $this->assertSame(['manual', 'automatic'], $revision->items->pluck('price_source')->all());
        $this->assertSame(['non_accredited', 'non_accredited'], $revision->items->pluck('classification_hint')->all());
        $this->assertSame(['1234.56', '1234.56'], $revision->items->pluck('suggested_price')->all());
        $this->assertSame('2.000', $revision->items[0]->quantity);
        $this->assertSame($asset->id, $revision->items[1]->asset_id);
        $this->assertSame($request->items->modelKeys(), $revision->items->pluck('source_request_item_id')->all());
        $this->assertSame("TAG: EX-123\nSelo azul", $revision->items[0]->technical_instructions);
        $this->assertSame($this->input['customer_contact_id'], $revision->customer_contact_id);
        $this->assertSame($this->input['customer_location_id'], $revision->customer_location_id);
        $this->assertSame('Contato por telefone', $revision->notes);
        $this->assertStringContainsString('16/02/2027', $revision->delivery_terms);
        $this->assertNull($revision->pdf_file_id);
        $this->assertSame(0, WorkOrder::count() + DocumentNumber::count());
        Livewire::test(EditProposal::class, ['record' => $proposal->id])->assertSee('Editar proposta')->assertCount('data.items', 2);
        try {
            $this->converter->saveAndGenerate($actor, $this->input, null, null, $key);
            $this->fail('Reenvio aceito');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('registration_key', $failure->errors());
        }
        $this->assertSame(1, CustomerRequest::count());
        $this->assertSame(1, Proposal::count());
        $this->assertSame(['customer_request.created', 'customer_request.submitted', 'customer_request.converted'], DB::table('activity_logs')
            ->where('tenant_id', $request->tenant_id)->where('subject_type', 'customer_request')->where('subject_id', $request->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_attendance_can_submit_without_price_or_service_but_cannot_generate(): void
    {
        $this->input['items'] = [['description' => 'Equipamento com defeito', 'quantity' => 1]];
        $this->assertDenied(fn () => $this->converter->saveAndGenerate($this->member->user, $this->input, null, null, (string) Str::uuid()));
        Livewire::test(CreateCustomerRequest::class)->assertDontSee('Salvar e gerar proposta')->assertSee('Salvar rascunho')
            ->assertSee('Encaminhar ao comercial')->assertDontSee('Preço sugerido')->assertDontSee('1234.56')
            ->fillForm($this->input)->call('saveAndSubmit')->assertHasNoFormErrors()->assertRedirect()->assertNotified('Solicitação encaminhada');
        $this->assertSame(Status::AwaitingProposal, CustomerRequest::sole()->status);
        $this->assertSame(0, Proposal::count());
        $draft = $this->requests->save($this->member->user, $this->input);
        Livewire::test(EditCustomerRequest::class, ['record' => $draft->id])->assertDontSee('Salvar e gerar proposta')
            ->set('data.notes', 'Nova nota')->call('saveAndSubmit')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame(Status::AwaitingProposal, $draft->refresh()->status);
        $this->assertSame('Nova nota', $draft->notes);
    }

    public function test_incomplete_conversion_rolls_back_marks_the_row_and_still_allows_saving(): void
    {
        $this->roleFor($this->member, Key::CustomerRequestsConvert, Key::ProposalsManage);
        unset($this->input['items'][0]['service_id']);
        $page = Livewire::test(CreateCustomerRequest::class)->fillForm($this->input);
        $item = array_key_first($page->get('data.items'));
        $page->call('saveAndGenerate')->assertHasFormErrors(["items.$item.service_id"])->assertNoRedirect()
            ->assertSet("data.items.$item.description", 'Ajuste')->assertSee('Selecione o serviço para gerar a proposta.');
        $this->assertSame(0, CustomerRequest::count() + Proposal::count());
        $this->assertSame(0, DB::table('activity_logs')->where('tenant_id', $this->member->tenant_id)->where('subject_type', 'customer_request')->count());
        $page->call('create')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame(Status::Draft, CustomerRequest::sole()->status);
    }

    public function test_edit_keeps_the_preserved_price_and_attachments_and_never_reads_the_current_price(): void
    {
        $this->roleFor($this->member, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $actor = $this->member->user;
        Storage::fake(config('filesystems.private_disk'));
        $request = $this->requests->save($actor, $this->input);
        $file = app(PrivateFiles::class)->attachRequestFile($actor, $request, UploadedFile::fake()->image('teste.png'));
        $this->service->classificationPrices()->update(['suggested_price' => '5.00']);
        DB::enableQueryLog();
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id])->assertSee('R$ 1.234,56')
            ->set('data.notes', 'Editada')->call('saveAndGenerate')->assertHasNoFormErrors();
        $proposal = Proposal::sole();
        $page->assertRedirect(ProposalResource::getUrl('edit', ['record' => $proposal]));
        Livewire::test(EditProposal::class, ['record' => $proposal->id])
            ->assertSee('Sugestão R$ 1.234,56')->assertDontSee('Sugestão R$ 5,00');
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'from `services`') && (str_contains($sql, 'suggested_price') || str_contains($sql, 'select *')));
        DB::disableQueryLog();
        $this->assertSame([], $queries->values()->all());
        $this->assertSame('2469.12', $proposal->draftRevision->grand_total);
        $this->assertSame('Editada', $proposal->draftRevision->notes);
        $this->assertSame($file->id, $request->files()->sole()->id);
        $this->assertDenied(fn () => $this->converter->saveAndGenerate($actor, $this->input, $request, 1, null));
    }

    public function test_awaiting_request_requires_only_actual_draft_fields_and_preserves_original_values_on_failure(): void
    {
        $actor = $this->member->user;
        $this->service->update(['execution_modes' => 'both', 'default_classification' => 'accredited']);
        $request = $this->requests->saveAndSubmit($actor, $this->input, null, null, (string) Str::uuid());
        $sales = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($sales, Key::CustomerRequestsView, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->activate($sales);
        $this->actingAs($sales->user);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id])->assertSee('Salvar e gerar proposta')->assertDontSee('Encaminhar ao comercial');
        $item = array_key_first($page->get('data.items'));
        $page->call('saveAndGenerate')->assertHasFormErrors(["items.$item.negotiated_price"])
            ->set("data.items.$item.negotiated_price", '130,00')->call('saveAndGenerate')->assertHasFormErrors(["items.$item.planned_mode"]);
        $this->assertSame(2, $request->refresh()->version);
        $this->assertNull($request->items->sole()->negotiated_price);
        $this->assertSame(Status::AwaitingProposal, $request->status);
        $page->set("data.items.$item.planned_mode", 'field')->call('saveAndGenerate')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame('260.00', Proposal::sole()->draftRevision->grand_total);
        $this->assertSame('field', Proposal::sole()->draftRevision->items->sole()->planned_mode);
    }

    public function test_sales_can_supply_a_required_equipment_type_for_the_proposal_without_changing_the_submitted_item(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, Key::CustomerRequestsConvert, Key::ProposalsManage, Key::AssetTypesManage);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Tipo demo', 'active' => true, 'fields' => []]);
        $this->service->update(['requires_asset' => true]);
        $request = $this->requests->saveAndSubmit($actor, $this->input, null, null, (string) Str::uuid());
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $key = array_key_first($page->get('data.items'));
        $page->call('saveAndGenerate')->assertHasFormErrors(["items.$key.proposal_asset_type_id"])
            ->assertSeeInOrder(['send-item-fields', 'Tipo de equipamento na proposta', 'Editar item 01'])
            ->assertDontSee('Editar item 01 com erros')
            ->assertDontSee('Detalhes do item')->set("data.items.$key.proposal_asset_type_id", $type->id)
            ->call('saveAndGenerate')->assertHasNoFormErrors()->assertRedirect();
        $this->assertNull($request->refresh()->items->sole()->asset_type_id);
        $this->assertSame($type->id, Proposal::sole()->draftRevision->items->sole()->asset_type_id);
    }

    public function test_cross_tenant_conversion_is_denied_and_invalid_edit_leaves_the_draft_unchanged(): void
    {
        $this->roleFor($this->member, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $request = $this->requests->save($this->member->user, $this->input);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $key = array_key_first($page->get('data.items'));
        $page->set('data.notes', 'Alteração pendente')->set("data.items.$key.service_id", null)
            ->call('saveAndGenerate')->assertHasFormErrors(["items.$key.service_id"])->assertSet('data.notes', 'Alteração pendente');
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->assertDenied(fn () => $this->converter->saveAndGenerate($other->user, $this->input, $request, 1, null));
        $this->activate($this->member);
        $this->assertSame(Status::Draft, $request->refresh()->status);
        $this->assertSame(1, $request->version);
        $this->assertSame($this->service->id, $request->items->sole()->service_id);
        $this->assertSame('Contato por telefone', $request->notes);
        $this->assertSame(0, Proposal::count());
    }
}
