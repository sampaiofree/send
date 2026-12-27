<?php

namespace Tests\Feature\CustomerRequests;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\CustomerRequests\RequestRegistration;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Registrations\RegisterFormOption;
use App\Enums\CustomerRequestStatus as Status;
use App\Enums\PermissionKey as Key;
use App\Filament\Pages\Overview;
use App\Filament\Resources\CustomerRequestResource\EquipmentOptions;
use App\Filament\Resources\CustomerRequestResource\Pages\CreateCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\ListCustomerRequests;
use App\Filament\Resources\CustomerRequestResource\Pages\ViewCustomerRequest;
use App\Filament\Resources\ProposalResource\Pages\CreateProposal;
use App\Filament\Resources\ProposalResource\Pages\ListProposals;
use App\Filament\Resources\ServiceCaseResource;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\ServiceCategory;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Files\PrivateFiles;
use App\Services\ServiceCases\CaseAccess;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;

class CustomerRequestTest extends AuthorizationTestCase
{
    private TenantMembership $staff;

    private Customer $customer;

    private Service $service;

    private ManageCustomerRequests $requests;

    private ConvertCustomerRequest $convert;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustomersManage);
        $this->customer = $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Indústria fictícia', 'new_locations' => [['name' => 'Unidade Alfa', 'type' => 'site']]]);
        $this->service = Service::factory()->create(['active' => true, 'requires_asset' => false, 'execution_modes' => 'field', 'compatibility_mode' => 'all', 'default_classification' => 'non_accredited', 'commercial_description' => 'Descrição exclusiva do comercial']);
        $this->service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '98765.43']);
        $this->requests = app(ManageCustomerRequests::class);
        $this->convert = app(ConvertCustomerRequest::class);
        $this->data = ['customer_id' => $customer->id, 'customer_location_id' => $customer->locations()->sole()->id, 'desired_date' => '2027-01-10', 'notes' => 'Cliente aguarda retorno', 'items' => [
            ['description' => 'O aparelho de medir pressão está com defeito', 'quantity' => '1', 'calibration_points' => '2 e 4', 'measurement_range' => '0 a 10 bar'],
            ['service_id' => $this->service->id, 'quantity' => '2'],
        ]];
    }

    public function test_item_location_inherits_until_an_explicit_choice_and_never_enters_instructions(): void
    {
        $actor = $this->staff->user;
        $this->roleFor($this->staff, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $one = $this->data['customer_location_id'];
        $two = app(ManageCustomers::class)->saveLocation($actor, $this->customer, null, ['name' => 'Navio II', 'type' => 'site'])->id;
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'both', 'requires_asset' => false]);
        $line = ['quantity' => 1, 'service_id' => $service->id, 'notes' => 'Convés'];
        $data = ['default_mode' => 'field', 'items' => [
            $line, ['customer_location_id' => $one] + $line, ['planned_mode' => 'laboratory', 'customer_location_id' => $two] + $line,
            ['service_id' => $this->service->id, 'customer_location_id' => $two] + $line,
        ]] + $this->data;
        $request = $this->requests->save($actor, $data);
        $this->assertSame([null, $one, null, $two], $request->items->pluck('customer_location_id')->all());
        $request = $this->requests->save($actor, ['customer_location_id' => $two] + $request->draftData(), $request, $request->version);
        $this->assertSame([null, $one, null, $two], $request->items->pluck('customer_location_id')->all());
        $request = $this->requests->submit($actor, $request, $request->version);
        $draft = $this->convert->prepare($actor, $request->id);
        $this->assertSame($two, $draft['customer_location_id']);
        $this->assertSame([null, $one, null, $two], array_column($draft['items'], 'customer_location_id'));
        $this->assertSame(['Convés', 'Convés', 'Convés', 'Convés'], array_column($draft['items'], 'technical_instructions'));
    }

    public function test_item_locations_validate_customer_and_tenant_in_action_and_database(): void
    {
        $actor = $this->staff->user;
        $customers = app(ManageCustomers::class);
        $input = ['person_type' => 'company', 'legal_name' => 'Outro cliente', 'new_locations' => [['name' => 'Base', 'type' => 'site']]];
        $other = $customers->save($actor, null, $input)->locations()->sole();
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, Key::CustomersManage);
        $foreign = $customers->save($member->user, null, $input)->locations()->sole();
        $this->activate($this->staff);
        $data = ['default_mode' => 'field'] + $this->data;
        foreach ([$other, $foreign] as $invalid) {
            $data['items'][0]['customer_location_id'] = $invalid->id;
            $this->invalid(fn () => $this->requests->save($actor, $data), 'items.0.customer_location_id');
        }
        $data['default_mode'] = null;
        $request = $this->requests->save($actor, $data);
        $this->assertNull($request->items[0]->customer_location_id);
        $this->expectException(QueryException::class);
        DB::table('customer_request_items')->where('id', $request->items[0]->id)->update(['customer_location_id' => $other->id]);
    }

    private function invalid(callable $call, string $key): void
    {
        try {
            $call();
            $this->fail('Operação inválida aceita');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($key, $error->errors());
        }
    }

    public function test_status_help_preserves_the_list_and_explains_only_available_statuses(): void
    {
        $actor = $this->staff->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $draft = $this->requests->save($actor, $this->data);

        Livewire::test(ListCustomerRequests::class)
            ->assertSee('Entenda os status')->assertDontSee(Status::Draft->getDescription())
            ->set('activeTab', 'pending')->searchTable('Indústria')
            ->mountAction('statusHelp')->assertActionMounted('statusHelp')
            ->assertMountedActionModalSee(['O que significa cada status?', 'A aba', 'Pendentes', 'Fechar',
                Status::Draft->getDescription(), Status::AwaitingProposal->getDescription(),
                Status::Converted->getDescription(), Status::Cancelled->getDescription(),
            ])->assertMountedActionModalDontSee(Status::Linked->getLabel())
            ->unmountAction()->assertSet('activeTab', 'pending')->assertSet('tableSearch', 'Indústria')
            ->assertCanSeeTableRecords([$draft]);

        // Simulate a historical record that can no longer be created by the application.
        DB::table('customer_requests')->where('tenant_id', $draft->tenant_id)->where('id', $draft->id)->update(['status' => 'linked']);
        Livewire::test(ListCustomerRequests::class)->mountAction('statusHelp')
            ->assertMountedActionModalSee([Status::Linked->getLabel(), Status::Linked->getDescription()]);

        $viewer = TenantMembership::factory()->create();
        $this->activate($viewer);
        $this->roleFor($viewer, Key::CustomerRequestsView);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        Livewire::test(ListCustomerRequests::class)->assertDontSee('Nova solicitação')
            ->mountAction('statusHelp')->assertMountedActionModalSee(Status::Draft->getDescription())
            ->assertMountedActionModalDontSee(Status::Linked->getLabel());
    }

    public function test_pending_cards_match_paginated_tabs_and_only_change_after_conversion_commits(): void
    {
        $this->roleFor($this->staff, Key::CustomerRequestsCancel);
        $actor = $this->staff->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        for ($i = 0; $i < 9; $i++) {
            $source = $this->requests->submit($actor, $this->requests->save($actor, $this->data), 1);
        }
        for ($i = 0; $i < 3; $i++) {
            $draft = $this->requests->save($actor, $this->data);
        }
        $this->requests->cancel($actor, $this->requests->save($actor, $this->data), 1, 'Retirada pelo cliente');
        $page = Livewire::test(Overview::class)->assertDontSee('Em elaboração');
        $card = $page->instance()->indicators()[0];
        $this->assertSame('Solicitações', $card['label']);
        $this->assertSame(12, $card['count']);
        $this->assertIsString($card['metrics']['longest']);
        $page->assertSee($card['url'])->assertDontSee('Pendências prioritárias')->assertDontSee('Ver todas as filas');
        parse_str(parse_url($card['url'], PHP_URL_QUERY), $params);
        $list = Livewire::withQueryParams($params)->test(ListCustomerRequests::class)
            ->assertSet('activeTab', 'pending')->assertCountTableRecords(12)
            ->assertTableActionHidden('convert', $source)->assertTableActionVisible('edit', $draft)
            ->assertSee('Aguardando proposta')->assertSee('Rascunho');
        $this->assertDoesNotMatchRegularExpression('/98765|98\.765|suggested_price|unit_price|Descrição exclusiva do comercial/', $list->html(false).json_encode($list->snapshot, JSON_UNESCAPED_UNICODE));
        $list->call('gotoPage', 2)->assertCountTableRecords(12)
            ->set('activeTab', 'draft')->assertCountTableRecords(3)
            ->set('activeTab', 'awaiting_proposal')->assertCountTableRecords(9);
        $this->roleFor($this->staff, Key::ProposalsManage, Key::CustomerRequestsConvert);
        Livewire::withQueryParams($params)->test(ListCustomerRequests::class)
            ->assertTableActionVisible('convert', $source)->assertTableActionHidden('convert', $draft);
        Livewire::withQueryParams(['source_request' => $source->id])->test(CreateProposal::class)->assertSet('sourceRequestId', $source->id)->assertDontSee('Modelo da proposta')->assertSee('Responsabilidades das partes');
        $data = $this->convert->prepare($actor, $source->id) + ['model_type' => 'commercial'];
        $this->invalid(fn () => $this->convert->execute($actor, $source->id, $data), 'items.0.service_id');
        $cards = Livewire::test(Overview::class)->assertDontSee('Aguardando aprovação')->instance()->indicators();
        $this->assertSame(['Solicitações', 'Pendentes de ação', 'Canceladas'], array_column($cards, 'label'));
        $this->assertStringContainsString('action_required', $cards[1]['url']);
        $this->assertSame([12, 0, 0], array_column($cards, 'count'));
        $data['items'][0]['service_id'] = $this->service->id;
        $data['items'][0]['classification_hint'] = 'non_accredited';
        $data['items'][0]['unit_price'] = '12.00';
        $proposal = $this->convert->execute($actor, $source->id, $data);
        $this->invalid(fn () => $this->convert->execute($actor, $source->id, $data), 'source');
        $cards = Livewire::test(Overview::class)->instance()->indicators();
        $this->assertSame([11, 1, 0], array_column($cards, 'count'));
        Livewire::withQueryParams($params)->test(ListCustomerRequests::class)->assertCountTableRecords(11)->assertCanNotSeeTableRecords([$source]);
        parse_str(parse_url($cards[1]['url'], PHP_URL_QUERY), $params);
        Livewire::withQueryParams($params)->test(ListProposals::class)->assertCountTableRecords(1)->assertTableActionVisible('edit', $proposal);
    }

    public function test_standalone_cancellation_requires_view_and_a_current_explicit_grant(): void
    {
        $actor = $this->staff->user;
        $request = $this->requests->save($actor, $this->data);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $page = fn () => Livewire::test(ViewCustomerRequest::class, ['record' => $request->id]);
        $cancel = fn () => $this->requests->cancel($actor, $request, $request->version, 'Desistência');
        $page()->assertActionHidden('cancelRequest');
        $this->assertDenied($cancel);
        $role = $this->roleFor($this->staff, Key::CustomerRequestsCancel);
        $page()->assertActionVisible('cancelRequest');
        $role->update(['active' => false]);
        $this->assertDenied($cancel);
        $this->assertSame(Status::Draft, $request->refresh()->status);

        $delegate = TenantMembership::factory()->for($this->staff->tenant)->create();
        $this->activate($delegate);
        $this->roleFor($delegate, Key::CustomerRequestsCancel);
        $this->assertDenied(fn () => $this->requests->cancel($delegate->user, $request, $request->version, 'Sem consulta'));
        $this->roleFor($delegate, Key::CustomerRequestsView);
        $this->assertFalse($delegate->user->can('update', $request));
        $this->requests->cancel($delegate->user, $request, $request->version, 'Desistência');
        $this->assertSame(Status::Cancelled, $request->refresh()->status);
    }

    public function test_text_only_draft_validation_version_submission_and_cancellation(): void
    {
        $this->roleFor($this->staff, Key::CustomerRequestsCancel);
        $actor = $this->staff->user;
        $save = fn ($items) => $this->requests->save($actor, ['customer_id' => $this->customer->id, 'items' => $items]);
        $this->invalid(fn () => $save([['quantity' => 1, 'description' => '  ']]), 'items.0.description');
        $this->invalid(fn () => $save([['quantity' => 0, 'description' => 'Algo']]), 'items.0.quantity');
        $this->invalid(fn () => $save([['quantity' => 1, 'description' => 'Algo', 'unit_price' => 5]]), 'items.0');
        $r = $save([]);
        $this->invalid(fn () => $this->requests->submit($actor, $r, 1), 'items');
        $r = $this->requests->save($actor, ['customer_id' => $this->customer->id, 'items' => [['quantity' => 1, 'description' => 'Aparelho com defeito']]], $r, 1);
        $this->invalid(fn () => $this->requests->save($actor, $this->data, $r, 1), 'version');
        $this->assertSame($this->staff->id, $r->created_by_membership_id);
        $r = $this->requests->submit($actor, $r, 2);
        $this->assertSame(Status::AwaitingProposal, $r->status);
        $this->assertDenied(fn () => $this->requests->save($actor, $this->data, $r, 3));
        $this->assertDenied(fn () => $this->convert->prepare($actor, $r->id));
        $this->assertDenied(fn () => $this->requests->cancel($actor, $r, 3, 'Já encaminhada'));
        $this->assertSame(3, DB::table('activity_logs')->where('tenant_id', $r->tenant_id)->where('subject_type', 'customer_request')->where('subject_id', $r->id)->count());
        $r = $save([]);
        $this->invalid(fn () => $this->requests->cancel($actor, $r, 1, '  '), 'reason');
        $r = $this->requests->cancel($actor, $r, 1, 'Pedido retirado pelo cliente');
        $this->assertSame(Status::Cancelled, $r->status);
        $this->assertDenied(fn () => $this->requests->submit($actor, $r, 2));
        $this->assertSame(2, DB::table('activity_logs')->where('tenant_id', $r->tenant_id)->where('subject_type', 'customer_request')->where('subject_id', $r->id)->count());
        $this->assertSame(0, DocumentNumber::count() + WorkOrder::count() + Proposal::count());
    }

    public function test_equipment_and_type_are_independent_of_service_and_must_match_the_customer(): void
    {
        $this->roleFor($this->staff, Key::AssetTypesManage, Key::AssetsManage);
        $actor = $this->staff->user;
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Pressão · Demo', 'active' => true, 'fields' => []]);
        $asset = AssetFixture::existing(['customer_id' => $this->customer->id, 'asset_type_id' => $type->id, 'status' => 'active']);
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Cliente B']);
        $input = ['customer_id' => $this->customer->id, 'items' => [
            ['description' => 'Conferir instrumento', 'asset_id' => $asset->id, 'quantity' => 1],
            ['description' => 'Avaliar lote', 'asset_type_id' => $type->id, 'quantity' => 3],
        ]];
        $this->invalid(fn () => $this->requests->save($actor, ['customer_id' => $other->id] + $input), 'items.0.asset_id');
        $restricted = Service::factory()->create(['active' => true, 'requires_asset' => false, 'compatibility_mode' => 'specific']);
        $otherType = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Balança', 'active' => true, 'fields' => []]);
        $restricted->assetTypeLinks()->create(['asset_type_id' => $otherType->id]);
        foreach (['asset_id', 'asset_type_id'] as $index => $field) {
            $conflict = $input;
            $conflict['items'][$index]['service_id'] = $restricted->id;
            $this->invalid(fn () => $this->requests->save($actor, $conflict), "items.$index.$field");
            $input['items'][$index]['service_id'] = $this->service->id;
        }
        $request = $this->requests->save($actor, $input);
        $this->assertSame($asset->id, $request->items[0]->asset_id);
        $this->assertSame($type->id, $request->items[1]->asset_type_id);
        $this->assertSame(['Pressão · Demo', $asset->internal_code], $request->items[0]->equipmentLabels());
        $this->assertSame(['Pressão · Demo', null], $request->items[1]->equipmentLabels());
        $this->requests->submit($actor, $request, 1);
        $this->assertSame(0, $request->items()->update(['quantity' => 2]));
        $this->assertSame(0, $request->items()->delete());
        $this->assertDenied(fn () => $request->items()->create(['customer_id' => $request->customer_id, 'quantity' => 1, 'description' => 'Item posterior']));
        $this->assertSame(2, $request->items()->count());
    }

    public function test_request_view_has_one_read_only_row_per_item_with_its_original_link_and_details(): void
    {
        $this->actingAs($this->staff->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);

        $request = $this->requests->save($this->staff->user, $this->data);
        [$first, $second] = $request->items;
        $view = Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])
            ->assertSee('Itens solicitados (2)')
            ->assertSeeInOrder(['<table aria-label="Itens solicitados"', '<tr id="item-'.$first->id.'"',
                '0 a 10 bar', '<tr id="item-'.$second->id.'"', '</table>'], false)
            ->assertSee('Tipo de equipamento')->assertSee('A identificar')->assertDontSee('Detalhes do item')
            ->assertDontSee('TAG do equipamento')->assertSee('0 a 10 bar')->assertSee('2 e 4')
            ->assertDontSee('Adicionar item')->assertDontSee('98765');
        $this->assertSame(2, substr_count($view->html(false), '<tr id="item-'));

        $empty = $this->requests->save($this->staff->user, ['customer_id' => $this->customer->id, 'items' => []]);
        Livewire::test(ViewCustomerRequest::class, ['record' => $empty->id])
            ->assertSee('Edite o rascunho para incluir itens antes de encaminhar.')
            ->assertDontSee('<table aria-label="Itens solicitados"', false);
    }

    #[TestWith([1])]
    #[TestWith([10])]
    #[TestWith([50])]
    public function test_item_table_preserves_other_rows_and_their_ids_after_saving(int $count): void
    {
        $this->actingAs($this->staff->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $request = $this->requests->save($this->staff->user, [
            'customer_id' => $this->customer->id,
            'items' => array_map(fn ($n) => ['description' => "Medidor $n", 'quantity' => $n, 'notes' => "Nota $n"], range(1, $count)),
        ]);
        $expected = $request->items->mapWithKeys(fn ($item) => [$item->id => $item->only('description', 'quantity', 'notes')]);
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id])
            ->assertSee($count === 1 ? '1 item' : "$count itens")
            ->assertSee('Ações do item 01')->assertSee('Editar item 01');
        $items = $form->get('data.items');
        $remove = array_keys($items)[intdiv($count, 2)];
        $expected->forget($items[$remove]['id']);
        $form->callAction(TestAction::make('add')->schemaComponent('items'))->assertDispatched('open-modal');
        $added = array_key_last($form->get('data.items'));
        $form->set("data.items.$added.description", 'Novo medidor')
            ->set("data.items.$added.notes", '0')->call('applyItemDetails')
            ->mountAction(TestAction::make('delete')->schemaComponent('items')->arguments(['item' => $remove]))
            ->assertMountedActionModalSee('Excluir item?')->assertCount('data.items', $count + 1)
            ->callMountedAction()
            ->assertSet("data.items.$added.notes", '0')->assertCount('data.items', $count)
            ->call('save')->assertHasNoFormErrors()->assertRedirect();

        $saved = $request->refresh()->items;
        $this->assertCount($count, $saved);
        $this->assertSame('0', $saved->sole('description', 'Novo medidor')->notes);
        $this->assertSame($expected->all(), $saved->whereIn('id', $expected->keys())
            ->mapWithKeys(fn ($item) => [$item->id => $item->only('description', 'quantity', 'notes')])->all());
    }

    public function test_editing_draft_preserves_history_and_removes_only_its_own_omitted_rows(): void
    {
        $actor = $this->staff->user;
        $first = $this->requests->save($actor, $this->data);
        $second = $this->requests->save($actor, $this->data);
        $this->requests->save($actor, ['items' => [$this->data['items'][1]]] + $this->data, $first, 1);
        $this->assertNull($first->refresh()->items->sole()->description);
        $this->assertSame(2, $second->refresh()->items->count());
        $entry = DB::table('activity_logs')->where('tenant_id', $first->tenant_id)->where('subject_id', $first->id)->where('action', 'customer_request.updated')->sole();
        $this->assertSame('2 e 4', json_decode($entry->before_data, true)['items'][0]['calibration_points']);
        $this->assertCount(1, json_decode($entry->after_data, true)['items']);
    }

    public function test_customer_tenant_and_attachment_boundaries(): void
    {
        Storage::fake(config('filesystems.private_disk'));
        $actor = $this->staff->user;
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outra empresa']);
        $this->invalid(fn () => $this->requests->save($actor, ['customer_id' => $other->id] + $this->data), 'customer_location_id');
        $this->invalid(fn () => $this->requests->save($actor, ['tenant_id' => 999] + $this->data), 'tenant_id');
        $request = $this->requests->save($actor, $this->data);
        $files = app(PrivateFiles::class);
        $this->invalid(fn () => $files->attachRequestFile($actor, $request, UploadedFile::fake()->createWithContent('fraude.pdf', 'texto')), 'evidence');
        $upload = UploadedFile::fake()->image('foto.png', 60, 40);
        $file = $files->attachRequestFile($actor, $request, $upload);
        $this->assertSame($file->id, $files->attachRequestFile($actor, $request, $upload)->id);
        $this->assertSame($upload->get(), $files->read($actor, $file->identifier)[1]);
        $this->assertSame(1, $request->files()->count());
        $otherStaff = TenantMembership::factory()->for($this->staff->tenant)->create();
        $this->activate($otherStaff);
        $this->assertDenied(fn () => $files->read($otherStaff->user, $file->identifier));
        $this->assertDenied(fn () => $this->requests->save($otherStaff->user, $this->data));
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustomerRequestsCancel, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->assertSame(0, CustomerRequest::count());
        $this->assertDenied(fn () => $this->requests->cancel($foreign->user, $request, $request->version, 'Outra empresa'));
        $this->assertDenied(fn () => $this->requests->submit($foreign->user, $request, 2));
        $this->assertDenied(fn () => $this->convert->prepare($foreign->user, $request->id));
        $this->assertDenied(fn () => $files->read($foreign->user, $file->identifier));
        $this->invalid(fn () => $this->requests->save($foreign->user, $this->data), 'customer_id');
        $this->expectException(QueryException::class);
        DB::table('customer_request_items')->insert(['tenant_id' => $foreign->tenant_id, 'customer_id' => $request->customer_id, 'customer_request_id' => $request->id, 'quantity' => 1, 'description' => 'Tentativa cruzada']);
    }

    public function test_conversion_requires_both_grants_and_valid_commercial_items_and_preserves_source(): void
    {
        $this->roleFor($this->staff, Key::CustomerRequestsCancel);
        $actor = $this->staff->user;
        $r = $this->requests->save($actor, $this->data);
        DB::table('customer_request_items')->where(['tenant_id' => $r->tenant_id, 'id' => $r->items->first()->id])->update(['tag' => 'TAG-ANTIGA']);
        $r = $this->requests->submit($actor, $r, 1);
        $before = $r->draftData();
        $this->roleFor($this->staff, Key::CustomerRequestsConvert);
        $this->assertDenied(fn () => $this->convert->prepare($actor, $r->id));
        $this->roleFor($this->staff, Key::ProposalsManage);
        $data = $this->convert->prepare($actor, $r->id) + ['customer_responsibilities' => 'Liberar a sala 7'];
        $this->assertSame('TAG-ANTIGA', $r->refresh()->items->first()->tag);
        $this->assertSame('98765.43', $data['items'][1]['unit_price']);
        $this->assertNull($data['items'][0]['notes']);
        $this->assertSame("Faixa: 0 a 10 bar\nPontos de calibração: 2 e 4", $data['items'][0]['technical_instructions']);
        $this->invalid(fn () => $this->convert->execute($actor, $r->id, $data), 'items.0.service_id');
        $this->invalid(fn () => $this->convert->execute($actor, $r->id, ['customer_id' => 99999] + $data), 'customer_id');
        $this->assertSame(Status::AwaitingProposal, $r->refresh()->status);
        $this->assertSame(0, Proposal::count());
        $data['items'][0]['service_id'] = $this->service->id;
        $data['items'][0]['classification_hint'] = 'non_accredited';
        $data['items'][0]['unit_price'] = '12.00';
        $data['items'][0]['description'] = 'Identificação comercial';
        $proposal = $this->convert->execute($actor, $r->id, $data);
        $this->assertSame($r->id, $proposal->customerRequests()->sole()->id);
        $this->assertSame(Status::Converted, $r->refresh()->status);
        $this->assertSame(0, CustomerRequest::query()->whereKey($r->id)->update(['notes' => 'sobrescrever']));
        $this->assertSame(0, $r->items()->update(['notes' => 'sobrescrever']));
        $this->assertSame($before, $r->refresh()->draftData());
        $this->assertSame('197542.86', $proposal->draftRevision->grand_total);
        $this->assertSame('technical', $proposal->draftRevision->model_type->value);
        $this->invalid(fn () => $this->convert->execute($actor, $r->id, $data), 'source');
        $this->assertDenied(fn () => $this->requests->cancel($actor, $r, 3, 'Não permitido'));
        $this->assertSame(0, DocumentNumber::count() + WorkOrder::count());
        $this->expectException(QueryException::class);
        $r->proposals()->attach($proposal->id, $r->only('customer_id', 'tenant_id'));
    }

    public function test_quick_customer_registration_ignores_nested_contacts(): void
    {
        $customer = app(RegisterFormOption::class)->customer($this->staff->user, new RequestRegistration(null), [
            'person_type' => 'company', 'legal_name' => 'Empresa demo',
            'phones' => [['country' => 'BR', 'number' => '2133334444']],
            'new_contacts' => [['name' => 'Ana Demo', 'phones' => [['country' => 'BR', 'number' => '11912345678']]]],
        ]);

        $this->assertSame('552133334444', $customer->phones[0]['number']);
        $this->assertFalse($customer->contacts()->exists());
    }

    private function enableCaseCreation(): void
    {
        $this->staff->tenant->service_case_format = ['initial_counter' => 100, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1];
        $this->staff->tenant->save();
        $this->activate($this->staff);
        $this->roleFor($this->staff, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $this->actingAs($this->staff->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
    }

    public function test_service_item_uses_only_the_selected_customer_equipment_tag(): void
    {
        $this->enableCaseCreation();
        $actor = $this->staff->user;
        $this->roleFor($this->staff, Key::AssetTypesManage);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $base = ['customer_id' => $this->customer->id, 'asset_type_id' => $type->id, 'status' => 'active'];
        $first = AssetFixture::existing(['tag' => 'MAN-123'] + $base);
        $second = AssetFixture::existing(['tag' => '0'] + $base);
        $blank = AssetFixture::existing(['tag' => null] + $base);
        $request = $this->requests->save($actor, $this->data);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $editor->get('originalItem.key');
        $path = "data.items.$key";
        $editor->set("$path.service_id", $this->service->id)
            ->assertFormFieldDoesNotExist("items.$key.tag")->assertDontSee('TAG do equipamento')
            ->set("$path.kind", 'type')->set("$path.asset_type_id", $type->id)
            ->assertFormFieldDoesNotExist("items.$key.tag")->assertDontSee('MAN-123')
            ->set("$path.kind", 'asset')->set("$path.asset_id", $first->id)
            ->assertFormFieldDoesNotExist("items.$key.tag")
            ->assertFormFieldExists("items.$key.asset_id", fn ($field) => str_contains($field->getOptionLabel(), 'TAG MAN-123'))
            ->set("$path.asset_id", $blank->id)
            ->assertFormFieldExists("items.$key.asset_id", fn ($field) => ! str_contains($field->getOptionLabel(), 'TAG'))
            ->set("$path.asset_id", $second->id)
            ->assertFormFieldExists("items.$key.asset_id", fn ($field) => str_contains($field->getOptionLabel(), 'TAG 0'))
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $item = $request->refresh()->items->last();
        $this->assertSame($second->id, $item->asset_id);
        $this->assertNull($item->tag);
        $this->assertSame('MAN-123', $first->refresh()->tag);
    }

    public function test_manual_tag_is_rejected_and_legacy_tag_is_audited_but_never_reused(): void
    {
        $this->enableCaseCreation();
        $actor = $this->staff->user;
        $this->roleFor($this->staff, Key::AssetTypesManage);
        $forged = $this->data;
        $forged['items'][0]['tag'] = 'FORJADA';
        $this->invalid(fn () => $this->requests->save($actor, $forged), 'items.0');
        $this->assertSame(0, CustomerRequest::count());

        $request = $this->requests->save($actor, $this->data);
        $id = $request->items->first()->id;
        // Only historical rows can have this column populated.
        DB::table('customer_request_items')->where(['tenant_id' => $request->tenant_id, 'id' => $id])->update(['tag' => 'ANTIGA']);
        $draft = $request->refresh()->draftData();
        $this->assertArrayNotHasKey('tag', $draft['items'][0]);
        $search = new CaseAccess($actor);
        $this->assertFalse($search->search(ServiceCase::query(), 'ANTIGA')->exists());
        $draft['items'][0]['notes'] = 'Manter instruções';
        $request = $this->requests->save($actor, $draft, $request, 1);
        $this->assertSame('ANTIGA', $request->items->first()->tag);
        $entry = DB::table('activity_logs')->where(['tenant_id' => $request->tenant_id, 'subject_id' => $request->id, 'action' => 'customer_request.updated'])->sole();
        $this->assertSame('ANTIGA', json_decode($entry->before_data, true)['items'][0]['tag']);
        $this->assertSame('ANTIGA', json_decode($entry->after_data, true)['items'][0]['tag']);

        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Sensor', 'active' => true, 'fields' => []]);
        $asset = AssetFixture::existing(['tag' => 'NOVA', 'customer_id' => $this->customer->id, 'asset_type_id' => $type->id, 'status' => 'active']);
        $draft['items'][0]['asset_id'] = $asset->id;
        $request = $this->requests->save($actor, $draft, $request, 2);
        $this->assertNull($request->items->first()->tag);
        $this->assertStringContainsString('NOVA', $request->items->first()->equipment_label);
        $this->assertSame('NOVA', $asset->refresh()->tag);
        $this->assertSame($request->id, $search->search(ServiceCase::query(), 'NOVA')->sole()->customer_request_id);
    }

    public function test_reuse_and_search_exclude_inactive_and_foreign_entries_and_respect_the_saved_customer(): void
    {
        $this->enableCaseCreation();
        $this->roleFor($this->staff, Key::CustomerRequestsCancel);
        $actor = $this->staff->user;
        $request = $this->requests->save($actor, $this->data);
        $register = app(RegisterFormOption::class);
        $reuse = fn ($id) => $register->existing($actor, new RequestRegistration($request), Service::class, $id, null, null);
        $this->assertDenied(fn () => $reuse($this->service->id));
        $this->roleFor($this->staff, Key::ServicesManage, Key::AssetTypesManage, Key::AssetsManage);
        $inactive = Service::factory()->create(['active' => false, 'name' => 'Ensaios antigos']);
        $this->assertNull($reuse($inactive->id));
        $this->activate(TenantMembership::factory()->create());
        $foreign = Service::factory()->create(['active' => true, 'name' => 'Ensaios externos']);
        $this->activate($this->staff);
        $this->assertNull($reuse($foreign->id));
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Segundo cliente']);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Pressão', 'active' => true, 'fields' => []]);
        $asset = AssetFixture::existing(['customer_id' => $other->id, 'asset_type_id' => $type->id, 'tag' => 'MAN-001', 'status' => 'active']);
        $this->assertNull($register->existing($actor, new RequestRegistration($request), Asset::class, $asset->id, $this->customer->id, null));
        $search = new EquipmentOptions($request);
        $this->assertSame([], $search->search($other->id, 'man001'));
        $own = AssetFixture::existing(['customer_id' => $this->customer->id, 'asset_type_id' => $type->id, 'tag' => 'MAN-001', 'status' => 'active']);
        $this->assertSame([$own->id], array_keys($search->search($other->id, 'man001')));
        $this->requests->cancel($actor, $request, $request->version, 'Cancelado');
        $this->assertDenied(fn () => $reuse($this->service->id));
    }

    public function test_similar_catalog_entries_can_be_selected_without_creating_records_or_saving_the_item(): void
    {
        $this->enableCaseCreation();
        $this->roleFor($this->staff, Key::ServicesManage, Key::AssetTypesManage, Key::AssetsManage);
        $actor = $this->staff->user;
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $asset = AssetFixture::existing(['customer_id' => $this->customer->id, 'asset_type_id' => $type->id, 'status' => 'active', 'tag' => 'MAN-001']);
        $service = Service::factory()->create(['name' => 'Calibração de manômetro', 'active' => true, 'execution_modes' => 'field']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $request = $this->requests->save($actor, $this->data);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $editor->get('originalItem.key');
        $path = "data.items.$key";
        $action = TestAction::make('registerService')->schemaComponent("items.$key.service_id");
        $editor->set("$path.kind", 'type')->set("$path.asset_type_id", $type->id)
            ->assertFormFieldExists("items.$key.service_id", fn ($field) => isset($field->getSearchResults('manomentro calibracao')[$service->id]))
            ->assertFormFieldExists("items.$key.asset_type_id", fn ($field) => isset($field->getSearchResults('manomentro')[$type->id]))
            ->set("$path.notes", 'Convés')->mountAction($action)
            ->fillForm(['name' => 'Calibracao Manometro']);
        $html = $editor->instance()->mountedActionSchema0->toHtml();
        $this->assertStringContainsString('Possível cadastro duplicado', $html);
        $this->assertStringContainsString('Usar este serviço', $html);
        $editor->call('mountAction', 'reuseRegistration', ['id' => $service->id])
            ->assertSet('mountedActions', [])->assertSet("$path.service_id", $service->id)
            ->assertSet("$path.notes", 'Convés')
            ->mountAction(TestAction::make('registerAssetType')->schemaComponent("items.$key.asset_type_id"))
            ->fillForm(['name' => 'Manômentro']);
        $html = $editor->instance()->mountedActionSchema0->toHtml();
        $this->assertStringContainsString('Usar este tipo', $html);
        $this->assertStringNotContainsString('Conferi os registros e quero salvar mesmo assim.', $html);
        $editor->call('mountAction', 'reuseRegistration', ['id' => $type->id])
            ->assertSet("$path.asset_type_id", $type->id)
            ->set("$path.kind", 'asset')
            ->mountAction(TestAction::make('registerAsset')->schemaComponent("items.$key.asset_id"))
            ->fillForm(['tag' => 'man001']);
        $this->assertStringContainsString('Usar este equipamento', $editor->instance()->mountedActionSchema0->toHtml());
        $editor->call('mountAction', 'reuseRegistration', ['id' => $asset->id])
            ->assertSet("$path.asset_id", $asset->id)->assertSet("$path.notes", 'Convés');
        $this->assertSame(2, Service::count());
        $this->assertSame(1, AssetType::count());
        $this->assertSame(1, Asset::count());
        $this->assertCount(2, $request->items);
    }

    public function test_request_item_registers_a_service_and_category_for_the_selected_equipment_only(): void
    {
        $this->enableCaseCreation();
        $this->roleFor($this->staff, Key::ServicesManage, Key::AssetTypesManage, Key::AssetsManage);
        $actor = $this->staff->user;
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $asset = AssetFixture::existing(['customer_id' => $this->customer->id, 'asset_type_id' => $type->id, 'status' => 'active']);
        $request = $this->requests->save($actor, ['default_mode' => 'laboratory'] + $this->data);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'))->assertSee('Cadastrar novo serviço');
        $key = $editor->get('originalItem.key');
        $path = "data.items.$key";
        $action = TestAction::make('registerService')->schemaComponent("items.$key.service_id");
        $editor->set("$path.kind", 'asset')->set("$path.asset_id", $asset->id)->assertSee('Cadastrar novo serviço')
            ->assertSet("$path.service_id", $this->service->id)->set("$path.description", 'Calibrar no cais')->set("$path.notes", 'Convés')
            ->assertSet("$path.asset_type_id", null)
            ->mountAction($action)->assertActionMounted($action)
            ->assertSet('mountedActions.0.data.compatibility_mode', 'specific')
            ->assertSet('mountedActions.0.data.asset_type_ids', [$type->id])
            ->fillForm(['name' => 'Calibração em campo', 'execution_modes' => 'field', 'billing_unit' => 'hora', 'prices' => ['non_accredited' => '125,333'], 'default_classification' => 'non_accredited'])
            ->assertFormFieldExists('billing_unit', fn ($field) => array_keys($field->getOptions()) === ['unidade', 'hora', 'diária', 'km'])
            ->callAction(TestAction::make('registerServiceCategory')->schemaComponent('service_category_id', 'mountedActionSchema0'), ['name' => 'Pressão'])
            ->assertHasNoActionErrors()->assertSet('mountedActions.0.data.name', 'Calibração em campo')
            ->callMountedAction()->assertHasActionErrors(['prices.non_accredited'])->assertSet("$path.service_id", $this->service->id)
            ->fillForm(['prices' => ['non_accredited' => '125,33']])->callMountedAction()->assertHasNoActionErrors()
            ->assertNotified('Serviço cadastrado e selecionado')->assertSee('Calibração em campo')
            ->assertSee('Classificação prevista · Não acreditado')
            ->assertSee('Este serviço está cadastrado para execução exclusiva em local externo.')
            ->assertFormFieldIsDisabled("items.$key.planned_mode")->assertSee('Local solicitado para o serviço')->assertSee('R$ 125,33');
        $service = Service::whereName('Calibração em campo')->sole();
        $this->assertSame('hora', $service->billing_unit);
        $this->assertSame(ServiceCategory::whereName('Pressão')->sole()->id, $service->service_category_id);
        $this->assertSame([$type->id], $service->assetTypeLinks->pluck('asset_type_id')->all());
        $this->assertTrue($service->active);
        $this->assertCount(2, $request->items()->get());
        $editor->assertSet("$path.service_id", $service->id)->assertSet("$path.asset_id", $asset->id)
            ->assertSet("$path.description", 'Calibrar no cais')->assertSet("$path.notes", 'Convés')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame([null, $this->service->id, $service->id], $request->refresh()->items->pluck('service_id')->all());
        $this->assertSame('125.33', $request->items->last()->suggested_price);
        $this->assertSame('non_accredited', $request->items->last()->classification_hint);
    }

    public function test_first_type_registered_in_a_service_updates_the_request_item_only_on_save(): void
    {
        $this->enableCaseCreation();
        $this->roleFor($this->staff, Key::ServicesManage, Key::AssetTypesManage);
        $request = $this->requests->save($this->staff->user, $this->data);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $editor->get('originalItem.key');
        $path = "data.items.$key";
        $editor->set("$path.kind", 'none')->set("$path.notes", 'No cais')
            ->mountAction(TestAction::make('registerService')->schemaComponent("items.$key.service_id"))
            ->assertSet('mountedActions.0.data.compatibility_mode', 'all')
            ->fillForm(['name' => 'Inspeção inicial', 'service_category_id' => $this->service->service_category_id])
            ->assertFormFieldExists('compatibility_mode', fn ($field) => array_keys($field->getEnabledOptions()) === ['all', 'specific'])
            ->set('mountedActions.0.data.compatibility_mode', 'specific')
            ->callMountedAction()->assertHasActionErrors(['asset_type_ids'])
            ->callAction(TestAction::make('registerAssetType')->schemaComponent('asset_type_ids', 'mountedActionSchema0'), [
                'name' => 'Termômetro',
                'fields' => [['label' => 'Sensor', 'type' => 'select', 'options' => [['option' => 'PT100'], ['option' => 'Tipo K']], 'required' => false]],
            ])
            ->assertHasNoActionErrors()->assertSet("$path.kind", 'none');
        $type = AssetType::sole();
        $sensor = $type->currentVersion->schema['fields'][0];
        $this->assertSame(['PT100', 'Tipo K'], $sensor['options']);
        $editor->assertSet('mountedActions.0.data.asset_type_ids', [$type->id])
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSet("$path.service_id", Service::whereName('Inspeção inicial')->sole()->id)
            ->assertSet("$path.kind", 'type')->assertSet("$path.asset_type_id", $type->id)
            ->assertSet("$path.asset_type_version_id", $type->current_version_id)
            ->assertFormFieldIsVisible("items.$key.equipment_data.{$sensor['key']}")
            ->assertSet("$path.notes", 'No cais')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame($type->id, $request->refresh()->items->last()->asset_type_id);
    }

    public function test_request_service_suggestion_is_editable_and_the_catalog_survives_discard(): void
    {
        $this->enableCaseCreation();
        $this->roleFor($this->staff, Key::ServicesManage, Key::AssetTypesManage);
        $type = app(SaveAssetType::class)->execute($this->staff->user, null, ['name' => 'Sensor', 'active' => true, 'fields' => []]);
        $request = $this->requests->save($this->staff->user, $this->data);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true]);
        $key = array_keys($page->get('data.items'))[1];
        $action = TestAction::make('registerService')->schemaComponent("items.$key.service_id");
        $page->call('openItemDetails', $key)->set("data.items.$key.kind", 'type')->set("data.items.$key.asset_type_id", $type->id)
            ->mountAction($action)->assertSet('mountedActions.0.data.asset_type_ids', [$type->id])
            ->fillForm(['name' => 'Descartar este serviço'])->mountAction('discardRegistration')->callMountedAction()
            ->assertSet("data.items.$key.service_id", $this->service->id)->assertSet("data.items.$key.quantity", '2')
            ->mountAction($action)->fillForm(['name' => 'Inspeção visual', 'service_category_id' => $this->service->service_category_id])
            ->set('mountedActions.0.data.compatibility_mode', 'all')->callMountedAction()->assertHasNoActionErrors()
            ->call('cancelItemDetails')->callMountedAction()->assertSet("data.items.$key.service_id", $this->service->id);
        $this->assertFalse(Service::whereName('Descartar este serviço')->exists());
        $this->assertTrue(Service::whereName('Inspeção visual')->sole()->assetTypeLinks->isEmpty());
        $this->assertSame($this->service->id, $request->items()->get()->last()->service_id);
    }

    public function test_registering_a_service_does_not_grant_access_to_request_prices(): void
    {
        $this->roleFor($this->staff, Key::ServicesManage);
        $this->actingAs($this->staff->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $request = $this->requests->save($this->staff->user, $this->data);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $key = array_key_first($page->get('data.items'));
        $page->call('openItemDetails', $key)
            ->mountAction(TestAction::make('registerService')->schemaComponent("items.$key.service_id"))
            ->assertSet('mountedActions.0.data.compatibility_mode', 'all')
            ->fillForm(['name' => 'Ensaio', 'service_category_id' => $this->service->service_category_id, 'default_classification' => 'accredited', 'prices' => ['accredited' => '321,45']])
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSet("data.items.$key.service_id", Service::whereName('Ensaio')->sole()->id)
            ->assertDontSee('Valor negociado')->assertDontSee('R$ 321,45')->assertDontSee('R$ 98.765,43');
    }

    public function test_request_service_creation_checks_both_permissions_tenant_and_current_status(): void
    {
        $this->enableCaseCreation();
        $request = $this->requests->save($this->staff->user, $this->data);
        $register = fn ($actor) => app(RegisterFormOption::class)->service($actor, new RequestRegistration($request), []);
        $this->assertDenied(fn () => $register($this->staff->user));
        $manager = TenantMembership::factory()->for($this->staff->tenant)->create();
        $this->activate($manager);
        $this->roleFor($manager, Key::ServicesManage);
        $this->assertDenied(fn () => $register($manager->user));
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, Key::ServicesManage, Key::CustomerRequestsView, Key::CustomerRequestsManage);
        $this->assertDenied(fn () => $register($foreign->user));
        $this->activate($this->staff);
        $this->roleFor($this->staff, Key::ServicesManage, Key::CustomerRequestsCancel);
        $this->requests->cancel($this->staff->user, $request, $request->version, 'Pedido cancelado');
        $this->assertDenied(fn () => $register($this->staff->user));
        $this->assertSame(1, Service::count());
    }

    public function test_case_item_registers_and_selects_an_active_type_without_losing_the_item(): void
    {
        $this->enableCaseCreation();
        $this->roleFor($this->staff, Key::AssetTypesManage);
        $request = $this->requests->save($this->staff->user, $this->data);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $editor->set('data.items.'.$editor->get('originalItem.key').'.kind', 'type')
            ->assertSeeInOrder(['Tipo de equipamento', 'Cadastrar tipo de equipamento'])
            ->assertDontSee('Cadastrar equipamento do cliente');
        $key = $editor->get('originalItem.key');
        $path = "data.items.$key";
        $action = TestAction::make('registerAssetType')->schemaComponent("items.$key.asset_type_id");
        $editor->set("$path.description", 'Verificar o sensor')->set("$path.quantity", '3')
            ->set("$path.calibration_points", '10 e 20 °C')
            ->callAction($action, ['name' => ''])->assertHasActionErrors(['name' => 'required'])
            ->assertSet("$path.description", 'Verificar o sensor');
        $this->assertSame(0, AssetType::count());
        $editor->fillForm(['name' => 'Sensor de temperatura', 'description' => 'Sonda de teste'])
            ->callMountedAction()->assertHasNoActionErrors()->assertSee('Sensor de temperatura');
        $type = AssetType::sole();
        $this->assertTrue($type->active);
        $this->assertSame('Sonda de teste', $type->description);
        $this->assertSame(1, $type->currentVersion->version_no);
        $this->assertSame([], $type->currentVersion->schema['fields']);
        $editor->assertSet("$path.asset_type_id", $type->id)
            ->assertSet("$path.asset_type_version_id", $type->current_version_id)
            ->assertFormFieldIsVisible("items.$key.equipment_data.manufacturer")
            ->assertFormFieldIsVisible("items.$key.equipment_data.model")
            ->set("$path.equipment_data.manufacturer", 'Fábrica A')->set("$path.equipment_data.model", 'S-15')
            ->assertSet("$path.quantity", '3')->assertSet("$path.calibration_points", '10 e 20 °C')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $item = $request->items()->where('asset_type_id', $type->id)->sole();
        $this->assertSame($type->current_version_id, $item->asset_type_version_id);
        $this->assertSame('Verificar o sensor', $item->description);
        $this->assertSame([['Fabricante', 'Fábrica A'], ['Modelo', 'S-15']], $item->reportedFields());
        $this->assertSame(2, $request->items()->whereNull('asset_type_id')->count());
    }

    public function test_quick_asset_type_validates_fields_and_shows_them_all_as_optional_on_the_current_item(): void
    {
        $this->enableCaseCreation();
        $this->roleFor($this->staff, Key::AssetTypesManage);
        $request = $this->requests->save($this->staff->user, $this->data);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $editor->get('originalItem.key');
        $path = "data.items.$key";
        $editor->set("$path.kind", 'type')->set("$path.description", 'Verificar na bancada')
            ->mountAction(TestAction::make('registerAssetType')->schemaComponent("items.$key.asset_type_id"))
            ->fillForm(['name' => 'Manômetro', 'fields' => [
                ['label' => 'Limite superior', 'type' => 'decimal', 'min' => '0', 'max' => '-1', 'unit' => 'bar', 'required' => true],
                ['label' => 'Lacre interno', 'type' => 'string', 'required' => false],
            ]]);
        $field = array_key_first($editor->get('mountedActions.0.data.fields'));
        $editor->callMountedAction()->assertHasActionErrors(["fields.$field.max"])
            ->assertSet("$path.description", 'Verificar na bancada')
            ->assertSet("mountedActions.0.data.fields.$field.label", 'Limite superior');
        $this->assertSame(0, AssetType::count());
        $editor->set("mountedActions.0.data.fields.$field.max", '100')
            ->callMountedAction()->assertHasNoActionErrors();
        $type = AssetType::sole();
        [$limit, $seal] = array_column($type->currentVersion->schema['fields'], 'key');
        $editor->assertSet("$path.asset_type_id", $type->id)
            ->assertSet("$path.asset_type_version_id", $type->current_version_id)
            ->assertFormFieldIsVisible("items.$key.equipment_data.$limit")
            ->assertFormFieldIsVisible("items.$key.equipment_data.$seal")
            ->assertFormFieldExists("items.$key.equipment_data.$limit", fn ($field) => ! $field->isRequired())
            ->set("$path.equipment_data.$limit", '12,5')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $item = $request->items()->where('asset_type_id', $type->id)->sole();
        $this->assertSame([['Limite superior', '12,5 bar']], $item->reportedFields());
        $this->assertSame('Verificar na bancada', $item->description);
        $this->assertSame(1, $type->versions()->count());
    }

    public function test_quick_asset_type_requires_catalog_and_request_access_and_checks_the_customer(): void
    {
        $this->enableCaseCreation();
        $request = $this->requests->save($this->staff->user, $this->data);
        $register = fn ($actor, $customer) => app(RegisterFormOption::class)->assetType(
            $actor, new RequestRegistration($request), $customer, ['name' => 'Tipo indevido']
        );
        $this->assertDenied(fn () => $register($this->staff->user, $this->customer->id));
        $this->roleFor($this->staff, Key::AssetTypesManage);
        $this->assertDenied(fn () => $register($this->staff->user, $this->customer->id + 1));
        $manager = TenantMembership::factory()->for($this->staff->tenant)->create();
        $this->activate($manager);
        $this->roleFor($manager, Key::AssetTypesManage);
        $this->assertDenied(fn () => $register($manager->user, $this->customer->id));
        $this->assertSame(0, AssetType::count());

        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, Key::AssetTypesManage, Key::CustomerRequestsView, Key::CustomerRequestsManage);
        $this->assertDenied(fn () => $register($foreign->user, $this->customer->id));
        $this->assertSame(0, AssetType::count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_new_case_requires_an_active_requester_and_rechecks_it_when_switching_customers(): void
    {
        $this->enableCaseCreation();
        $actor = $this->staff->user;
        $customers = app(ManageCustomers::class);
        $inactive = $this->customer->contacts()->create(['name' => 'Inativo']);
        $customers->changeStatus($actor, $this->customer, false, $inactive);
        $other = $customers->save($actor, null, ['legal_name' => 'Oficina Demo', 'person_type' => 'company',
            'new_contacts' => [['name' => 'Ana'], ['name' => 'Bia']],
        ]);
        $this->invalid(fn () => $this->requests->startCase($actor, ['customer_id' => $other->id], (string) Str::uuid()), 'customer_contact_id');

        $page = Livewire::test(CreateCustomerRequest::class)
            ->set('data.customer_id', $this->customer->id)->assertSet('data.customer_contact_id', null)
            ->assertSee('Nenhum contato ativo')->call('create')->assertHasFormErrors(['customer_contact_id' => 'required'])
            ->callAction(TestAction::make('registerContact')->schemaComponent('customer_contact_id'), ['name' => 'Rui'])
            ->assertHasNoActionErrors();
        $sole = $this->customer->contacts()->where('active', true)->sole();
        $page->assertSet('data.customer_contact_id', $sole->id)
            ->set('data.customer_id', $other->id)->assertActionMounted('replaceEquipment')->unmountAction()
            ->assertSet('data.customer_id', $this->customer->id)->assertSet('data.customer_contact_id', $sole->id)
            ->set('data.customer_id', $other->id)->callMountedAction()
            ->assertSet('data.customer_contact_id', null)->call('create')->assertHasFormErrors(['customer_contact_id' => 'required'])
            ->set('data.customer_contact_id', $sole->id)->call('create')->assertHasFormErrors(['customer_contact_id']);
        $this->assertSame(0, ServiceCase::count());

        $selected = $other->contacts()->where('name', 'Bia')->sole();
        $page->set('data.customer_contact_id', $selected->id)->set('data.notes', 'Escolha manual')
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame($selected->id, CustomerRequest::sole()->customer_contact_id);

        Livewire::test(CreateCustomerRequest::class)->set('data.customer_id', $other->id)
            ->set('data.customer_contact_id', $selected->id)->set('data.customer_id', $this->customer->id)
            ->callMountedAction()->assertSet('data.customer_contact_id', $sole->id)
            ->set('data.customer_contact_id', $inactive->id)->call('create')->assertHasFormErrors(['customer_contact_id']);
        $this->assertSame(1, ServiceCase::count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_new_case_registers_the_customer_and_requester_separately(): void
    {
        $this->enableCaseCreation();
        $page = Livewire::test(CreateCustomerRequest::class)
            ->mountAction(TestAction::make('registerCustomer')->schemaComponent('customer_id'))
            ->assertMountedActionModalDontSee(['Pessoa de contato', 'Nome do contato', 'Telefone do contato com DDD'])
            ->assertMountedActionModalSee(['Telefones do cliente', 'Adicionar telefone'])
            ->fillForm(['legal_name' => 'Oficina Central', 'phones' => [['country' => 'BR', 'number' => '2133334444']]])
            ->callMountedAction()->assertHasNoActionErrors()->assertActionNotMounted();
        $customer = Customer::where('legal_name', 'Oficina Central')->sole();
        $this->assertFalse($customer->contacts()->exists());

        $page->assertSet('data.customer_id', $customer->id)->assertSet('data.customer_contact_id', null)
            ->assertSee('Cadastrar novo contato')->call('create')->assertHasFormErrors(['customer_contact_id' => 'required'])
            ->callAction(TestAction::make('registerContact')->schemaComponent('customer_contact_id'), [
                'name' => 'Ana Demo', 'phones' => [['country' => 'BR', 'number' => '11912345678']],
            ])->assertHasNoActionErrors();
        $contact = $customer->contacts()->sole();
        $this->assertSame($this->staff->tenant_id, $contact->tenant_id);
        $this->assertSame('5511912345678', $contact->phones[0]['number']);
        $this->assertSame('552133334444', $customer->refresh()->phones[0]['number']);
        $page->assertSet('data.customer_contact_id', $contact->id)->call('create')->assertHasNoFormErrors();
        $this->assertSame($contact->id, CustomerRequest::sole()->customer_contact_id);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_new_case_rejects_a_catalog_only_mode_and_saves_the_external_choice(): void
    {
        $this->enableCaseCreation();
        $contact = $this->customer->contacts()->create(['name' => 'Ana Demo']);
        $page = Livewire::test(CreateCustomerRequest::class)
            ->assertSeeInOrder(['Modalidade de atendimento', 'Externo', 'Nas instalações do cliente', 'Laboratório', 'Nas instalações permanentes'])
            ->set('data.customer_id', $this->customer->id)
            ->assertFormFieldExists('default_mode', fn ($field) => $field instanceof ToggleButtons
                && array_keys($field->getOptions()) === ['field', 'laboratory'])
            ->assertSet('data.default_mode', 'laboratory')
            ->set('data.default_mode', 'both')->call('create')->assertHasFormErrors(['default_mode'])
            ->assertSet('data.customer_contact_id', $contact->id);
        $this->assertFalse(CustomerRequest::query()->exists());
        $this->assertFalse(ServiceCase::query()->exists());

        $page->set('data.default_mode', 'field')->call('create')->assertHasNoFormErrors();
        $this->assertSame('field', CustomerRequest::sole()->default_mode);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_new_case_saves_the_header_and_opens_the_items_tab_without_submitting(): void
    {
        $this->enableCaseCreation();
        $contact = $this->customer->contacts()->create(['name' => 'Ana Demo']);
        $page = Livewire::test(CreateCustomerRequest::class)
            ->assertSeeInOrder(['Dados do cliente', 'Solicitante', 'Unidade ou instalação', 'Informações do atendimento', 'Modalidade de atendimento', 'Observações internas do atendimento'])
            ->assertFormFieldDoesNotExist('desired_date')
            ->assertDontSee('Contato, local, prazo e observações')->assertFormFieldDoesNotExist('items')
            ->assertDontSee('Encaminhar ao comercial')->assertDontSee('Salvar e gerar proposta')
            ->assertSee('Salvar e ir para Equipamentos e serviços')->call('create')->assertHasFormErrors(['customer_id']);
        $this->assertSame(0, ServiceCase::count());
        foreach (['saveAndSubmit', 'saveAndGenerate'] as $method) {
            Livewire::test(CreateCustomerRequest::class)->call($method)->assertForbidden();
        }

        $input = $this->data;
        unset($input['items'], $input['desired_date']);
        $page->set('data.customer_id', $this->customer->id)->assertSet('data.customer_contact_id', $contact->id)
            ->assertDontSee('Data desejada pelo cliente')->set('data.desired_date', '2027-01-10')
            ->fillForm($input)->set('data.items', [['quantity' => 1, 'description' => 'Fora da aba']])
            ->call('create')->assertHasNoFormErrors();
        $request = CustomerRequest::sole();
        $case = ServiceCase::sole();
        $this->assertSame($request->id, $case->customer_request_id);
        $this->assertSame($contact->id, $request->customer_contact_id);
        $this->assertSame('laboratory', $request->default_mode);
        $page->assertRedirect(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'itens']));
        $this->assertSame(Status::Draft, $request->status);
        $this->assertSame($input['notes'], $request->notes);
        $this->assertNull($this->customer->refresh()->notes);
        $this->assertNull($request->desired_date);
        $this->assertSame($input['customer_location_id'], $request->customer_location_id);
        $this->assertCount(0, $request->items);
        $this->invalid(fn () => $this->requests->submit($this->staff->user, $request, $request->version), 'items');

        $this->service->update(['execution_modes' => 'both']);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->assertSee('Ainda não há itens identificados.')->callAction(TestAction::make('add')->schemaComponent('items'))
            ->assertDontSee('Cadastrar equipamento do cliente')->assertDontSee('Cadastrar tipo de equipamento')
            ->assertDontSee('Local solicitado para o serviço')
            ->assertDontSee('Instruções do serviço');
        $key = $editor->get('originalItem.key');
        $editor->set("data.items.$key.kind", 'none')->set("data.items.$key.service_id", $this->service->id)
            ->set("data.items.$key.planned_mode", 'field')
            ->assertSee('Local solicitado para o serviço')->assertSee('Unidade Alfa (padrão)')
            ->set("data.items.$key.customer_location_id", $input['customer_location_id'])
            ->assertSee('Definido neste item.')
            ->set("data.items.$key.planned_mode", 'laboratory')
            ->assertDontSee('Local solicitado para o serviço')->assertSet("data.items.$key.customer_location_id", null)
            ->set("data.items.$key.description", 'Calibrar o manômetro')->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame('Calibrar o manômetro', $request->refresh()->items->sole()->description);
        $this->assertSame($input['notes'], $request->notes);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_request_and_proposal_save_and_select_the_same_customer_location_fields(): void
    {
        $this->actingAs($this->staff->user);
        $this->roleFor($this->staff, Key::ProposalsManage);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);

        $this->roleFor($this->staff, Key::CustomerRequestsConvert);
        $source = $this->requests->submit($this->staff->user, $this->requests->save($this->staff->user, $this->data), 1);
        foreach ([CreateCustomerRequest::class => 'Unidade Beta', CreateProposal::class => 'Unidade Gama'] as $page => $name) {
            $form = $page === CreateProposal::class
                ? Livewire::withQueryParams(['source_request' => $source->id])->test($page)
                : Livewire::test($page)->set('data.customer_id', $this->customer->id);
            $form
                ->assertSee('Cadastrar unidade ou instalação')
                ->mountAction(TestAction::make('registerLocation')->schemaComponent('customer_location_id'))
                ->assertMountedActionModalSee(['mesmo se você descartar o formulário', 'Salvar e selecionar', 'Cancelar'])
                ->assertMountedActionModalSee(['Tipo de instalação', 'Endereço da instalação (opcional)', 'Rua, avenida ou outro logradouro'])
                ->assertMountedActionModalDontSee('Número IMO da embarcação');
            $schema = $form->instance()->mountedActionSchema0;
            $address = $schema->getComponentByStatePath('address');
            $this->assertFalse($address->isCollapsed());
            $this->assertFalse($address->isCollapsible());
            $suggestions = $schema->getComponentByStatePath('type_name')->getDatalistOptions();
            $this->assertContains('Embarcação', $suggestions);
            if ($page === CreateCustomerRequest::class) {
                $this->assertNotContains('Base operacional', $suggestions);
            } else {
                $this->assertContains('Base operacional', $suggestions);
            }

            $form->fillForm(['type_name' => 'Base operacional', 'name' => $name])->callMountedAction()->assertHasNoActionErrors();
            $location = $this->customer->locations()->where('name', $name)->sole();
            $this->assertSame('Base operacional', $location->type_name);
            $this->assertNull($location->address);
            $form->assertSet('data.customer_location_id', $location->id);
        }
        $this->assertSame(1, CustomerRequest::count());
        $this->assertSame(0, Proposal::count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_filament_request_without_prices_and_commercial_form_conversion(): void
    {
        $this->actingAs($this->staff->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $input = $this->data;
        unset($input['items'][0]['measurement_range']);
        $form = Livewire::test(CreateCustomerRequest::class)->assertSee('Nova solicitação')->assertSee('Data desejada pelo cliente')->assertDontSee('Local solicitado para o serviço')->assertDontSee('Faixa de medição');
        $form->assertSeeInOrder(['Modalidade de atendimento', 'Equipamento e serviço', 'data-column="asset_id"', 'Tipo de equipamento', 'data-column="service_id"', 'data-column="description"', 'send-mode', 'data-column="quantity"', 'Editar item'], false)
            ->assertFormFieldExists('default_mode', fn ($field) => $field instanceof ToggleButtons)
            ->assertSee('openItemDetails')->fillForm($input);
        $this->assertDoesNotMatchRegularExpression('/98765|98\.765|suggested_price|unit_price|Descrição exclusiva do comercial|Preço sugerido|registerService/', $form->html(false).json_encode([$form->snapshot, $form->effects], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $form->set('data.default_mode', null)->call('create')->assertHasNoFormErrors()->assertRedirect();
        $r = CustomerRequest::sole();
        $this->assertNull($r->default_mode);
        Livewire::test(EditCustomerRequest::class, ['record' => $r->id])->assertSee('Editar solicitação')->set('data.notes', 'Revisado')->call('save')->assertHasNoFormErrors()->assertRedirect();
        Livewire::test(ListCustomerRequests::class)->assertCanSeeTableRecords([$r])->assertSee('Pendentes')->assertDontSee('98765')
            ->filterTable('status', 'awaiting_proposal')->assertCanNotSeeTableRecords([$r])
            ->removeTableFilter('status')->searchTable('Indústria')->assertCanSeeTableRecords([$r]);
        Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertSee('Revisado')->assertSee('Registrado por')->assertDontSee('TAG do equipamento')->assertDontSee('98765')->callAction('submitRequest')->assertRedirect();
        $this->assertSame(Status::AwaitingProposal, $r->refresh()->status);
        Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertActionHidden('convert');
        $this->roleFor($this->staff, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $viewer = Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertActionVisible('convert');
        $viewer->assertSee('Preço sugerido')->assertSee('R$ 98.765,43')->assertSee('R$ 197.530,86');
        $proposal = Livewire::withQueryParams(['source_request' => $r->id])->test(CreateProposal::class)->assertSet('sourceRequestId', $r->id)
            ->assertSee('Observações internas do atendimento')->assertSee('Revisado')
            ->assertSee('Observações da proposta')->assertSet('data.notes', null);
        $first = array_key_first($proposal->get('data.items'));
        $proposal->set("data.items.$first.service_id", $this->service->id)->assertSet("data.items.$first.unit_price", '98765.43')->call('create')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame(Status::Converted, $r->refresh()->status);
        $this->assertSame(2, Proposal::sole()->draftRevision->items()->count());
    }

    public function test_drawer_cancel_removes_an_unused_new_row_and_restores_an_edited_one(): void
    {
        $this->actingAs($this->staff->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $form = Livewire::test(CreateCustomerRequest::class)->set('data.customer_id', $this->customer->id);
        $first = array_key_first($form->get('data.items'));
        $form->set("data.items.$first.description", 'Original')
            ->callAction(TestAction::make('add')->schemaComponent('items'))->assertCount('data.items', 2)
            ->call('cancelItemDetails')->assertCount('data.items', 1)
            ->call('openItemDetails', (string) $first)->set("data.items.$first.description", 'Alterado')
            ->call('cancelItemDetails')->assertActionMounted('discardItemDetails')
            ->callMountedAction()->assertSet("data.items.$first.description", 'Original')->assertSet('originalItem', null);
    }

    public function test_commercial_table_uses_decimal_prices_and_resets_the_negotiation_on_service_change(): void
    {
        $actor = $this->staff->user;
        $this->roleFor($this->staff, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $second = Service::factory()->create(['active' => true, 'requires_asset' => false, 'execution_modes' => 'field', 'compatibility_mode' => 'all', 'default_classification' => 'accredited']);
        $second->classificationPrices()->create(['classification' => 'accredited', 'suggested_price' => '150.00']);
        $form = Livewire::test(CreateCustomerRequest::class)
            ->assertSeeInOrder(['Equipamento e serviço', 'Modalidade', 'Qtd.', 'Valor negociado', 'Valor total', 'O que o cliente pediu?', 'Editar item', 'Preço sugerido', 'Observação'])
            ->assertDontSee('Observações técnicas do item')->set('data.customer_id', $this->customer->id);
        $path = 'data.items.'.array_key_first($form->get('data.items'));
        $form->set("$path.service_id", $this->service->id)->assertSee('R$ 98.765,43')
            ->set("$path.negotiated_price", '0')->assertSee('R$ 0,00')
            ->set("$path.service_id", $second->id)->assertSet("$path.negotiated_price", null)
            ->set("$path.quantity", '2')->assertSee('R$ 300,00')
            ->set("$path.negotiated_price", '130,00')->assertSee('R$ 260,00')
            ->set("$path.notes", 'Urgente')->call('create')->assertHasNoFormErrors()->assertRedirect();
        $request = CustomerRequest::sole();
        $item = $request->items->sole();
        $this->assertSame(['150.00', '130.00', 'Urgente'], [$item->suggested_price, $item->negotiated_price, $item->notes]);
        $this->assertSame('accredited', $item->classification_hint);
        $this->assertSame('150.00', $second->refresh()->suggestedPriceFor('accredited'));
        $second->classificationPrices()->update(['suggested_price' => '199.99']);
        $second->update(['default_classification' => 'non_accredited']);
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertSee('R$ 260,00')->assertSee('Urgente')->assertSee('Classificação prevista · Acreditado');
        $this->requests->submit($actor, $request, 1);
        $data = $this->convert->prepare($actor, $request->id);
        $this->assertSame('130.00', $data['items'][0]['unit_price']);
        $this->assertSame('accredited', $data['items'][0]['classification_hint']);
        $this->assertSame('Urgente', $data['items'][0]['technical_instructions']);
        $proposal = $this->convert->execute($actor, $request->id, $data);
        $this->assertSame('260.00', $proposal->draftRevision->grand_total);
        $this->assertSame(['accredited', '150.00', 'manual'], array_values($proposal->draftRevision->items->sole()->only('classification_hint', 'suggested_price', 'price_source')));
        $this->assertDenied(fn () => $this->requests->price($actor, $request, 3, []));
    }

    public function test_commercial_can_price_submitted_items_without_permission_to_edit_the_original_request(): void
    {
        $actor = $this->staff->user;
        $request = $this->requests->submit($actor, $this->requests->save($actor, $this->data), 1);
        $this->assertDenied(fn () => $this->requests->price($actor, $request, 2, []));
        $this->assertDenied(fn () => CustomerRequest::query()->whereKey($request->id)->update(['status' => Status::Linked]));
        $sales = TenantMembership::factory()->for($this->staff->tenant)->create();
        $this->roleFor($sales, Key::CustomerRequestsView, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->activate($sales);
        $this->actingAs($sales->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($sales->tenant);
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertActionVisible('edit')
            ->assertSee('Editar serviços e valores')->assertActionHidden('submitRequest')->assertActionHidden('attach');
        $stale = $this->convert->prepare($sales->user, $request->id);
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id])->assertDontSee('Adicionar item')
            ->assertSee('Editar item 01')->assertDontSee('Ações do item 01')->assertDontSee('Excluir item');
        [$a,$b] = array_keys($form->get('data.items'));
        $form->assertFormFieldIsDisabled("items.$a.description")->assertFormFieldIsDisabled("items.$a.quantity")
            ->assertFormFieldIsDisabled("items.$a.asset_type_id")
            ->set("data.items.$a.service_id", $this->service->id)->set("data.items.$a.negotiated_price", '0')
            ->set("data.items.$b.negotiated_price", '1,555')->call('save')->assertHasFormErrors(["items.$b.negotiated_price"])
            ->set("data.items.$b.negotiated_price", '1,55')->assertSee('R$ 3,10')
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame(3, $request->refresh()->version);
        $this->invalid(fn () => $this->convert->execute($sales->user, $request->id, $stale), 'source');
        $this->assertSame(Status::AwaitingProposal, $request->status);
        $this->assertSame('2 e 4', $request->items[0]->calibration_points);
        $this->assertSame(['0.00', '1.55'], array_column($this->convert->prepare($sales->user, $request->id)['items'], 'unit_price'));
        $this->invalid(fn () => $this->requests->price($sales->user, $request, 2, []), 'version');
        $this->assertDenied(fn () => $this->requests->save($sales->user, $this->data, $request, 3));
        $this->roleFor($sales, Key::ServicesManage);
        $pricing = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $key = array_key_first($pricing->get('data.items'));
        $pricing->call('openItemDetails', $key)->assertFormFieldIsDisabled("items.$key.description")
            ->callAction(TestAction::make('registerService')->schemaComponent("items.$key.service_id"), [
                'name' => 'Reparo', 'service_category_id' => $this->service->service_category_id,
            ])->assertHasNoActionErrors()->assertSet("data.items.$key.service_id", Service::whereName('Reparo')->sole()->id);
        $this->assertSame(3, $request->refresh()->version);
        $this->activate($this->staff);
        $this->actingAs($actor);
        $view = Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertActionHidden('edit');
        $this->assertDoesNotMatchRegularExpression('/98765|98\.765|1,55|negotiated_price|suggested_price|Preço sugerido|Valor negociado/', $view->html(false).json_encode($view->snapshot));
    }

    public function test_price_validation_rounding_fallback_and_hidden_values_on_attendance_edits(): void
    {
        $actor = $this->staff->user;
        $line = ['service_id' => $this->service->id, 'quantity' => '0.125'];
        $save = fn ($extra) => $this->requests->save($actor, ['items' => [$extra + $line]] + $this->data);
        $this->invalid(fn () => $save(['negotiated_price' => '10']), 'items.0');
        $sales = TenantMembership::factory()->for($this->staff->tenant)->create();
        $this->activate($sales);
        $this->roleFor($sales, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $actor = $sales->user;
        $save = fn ($extra) => $this->requests->save($actor, ['items' => [$extra + $line]] + $this->data);
        foreach (['-1', '1.001', '1e2', '1000000000000', []] as $bad) {
            $this->invalid(fn () => $save(['negotiated_price' => $bad]), 'items.0.negotiated_price');
        }
        $this->invalid(fn () => $save(['suggested_price' => 1]), 'items.0');
        $this->invalid(fn () => $save(['classification_hint' => 'accredited']), 'items.0');
        $this->invalid(fn () => $save(['line_total' => 1]), 'items.0');
        $this->invalid(fn () => $save(['quantity' => 2, 'negotiated_price' => '999999999999.99']), 'items.0.quantity');
        $this->invalid(fn () => $save(['service_id' => null, 'description' => 'Teste', 'negotiated_price' => '1']), 'items.0.negotiated_price');
        $request = $this->requests->save($actor, ['items' => [['negotiated_price' => '10.20'] + $line, ['negotiated_price' => '', 'quantity' => 1] + $line]] + $this->data);
        $this->service->classificationPrices()->update(['suggested_price' => '200.00']);
        $this->service->update(['default_classification' => 'accredited']);
        $this->activate($this->staff);
        $this->actingAs($this->staff->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id])->assertSee('Classificação prevista · Não acreditado');
        $this->assertDoesNotMatchRegularExpression('/98765|98\.765|10,20|negotiated_price|suggested_price|Preço sugerido|Valor negociado/', $form->html(false).json_encode($form->snapshot));
        $form->set('data.notes', 'Preservar')->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->requests->submit($this->staff->user, $request, 2);
        $this->activate($sales);
        $data = $this->convert->prepare($actor, $request->id);
        $this->assertSame(['10.20', '98765.43'], array_column($data['items'], 'unit_price'));
        $this->assertSame(['non_accredited', 'non_accredited'], array_column($data['items'], 'classification_hint'));
        $proposal = $this->convert->execute($actor, $request->id, $data);
        $this->assertSame('1.28', $proposal->draftRevision->items[0]->line_total);
    }

    public function test_pricing_rejects_foreign_services_and_clears_previous_values_when_the_service_is_replaced(): void
    {
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $other = Service::factory()->create(['active' => true, 'default_classification' => 'non_accredited']);
        $other->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '81.30']);
        $this->activate($this->staff);
        $actor = $this->staff->user;
        $this->roleFor($this->staff, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $request = $this->requests->save($actor, ['items' => [[
            'description' => 'Calibrar', 'quantity' => 3, 'service_id' => $this->service->id, 'negotiated_price' => '12.20',
        ]]] + $this->data);
        $request = $this->requests->submit($actor, $request, 1);
        $item = $request->items->sole();
        $price = fn (array $values) => $this->requests->price($actor, $request, 2, [$values + ['id' => $item->id]]);
        $this->invalid(fn () => $price(['service_id' => $other->id]), 'items.0.service_id');
        $this->invalid(fn () => $price(['id' => $item->id + 1]), 'items.0.service_id');
        $this->invalid(fn () => $price(['quantity' => 12]), 'items.0');
        $this->assertSame('12.20', $item->refresh()->negotiated_price);
        $replacement = Service::factory()->create(['active' => true, 'default_classification' => 'accredited']);
        $replacement->classificationPrices()->create(['classification' => 'accredited', 'suggested_price' => '15.00']);
        $changed = $price(['service_id' => $replacement->id])->items->sole();
        $this->assertNull($changed->negotiated_price);
        $this->assertSame('accredited', $changed->classification_hint);
        $this->assertSame('15.00', $changed->suggested_price);
        $this->assertSame('15.00', $this->convert->prepare($actor, $request->id)['items'][0]['unit_price']);
    }

    public function test_conversion_uses_only_the_recorded_classification_when_a_missing_price_becomes_available(): void
    {
        $actor = $this->staff->user;
        $this->roleFor($this->staff, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $this->service->update(['default_classification' => 'accredited']);
        $pending = Service::factory()->create(['active' => true, 'default_classification' => null]);
        $pending->classificationPrices()->create(['classification' => 'not_applicable', 'suggested_price' => '74.00']);
        $this->data['items'][] = ['service_id' => $pending->id, 'quantity' => 1];
        $this->data['items'][] = $this->data['items'][1];
        $request = $this->requests->save($actor, $this->data);
        $this->assertSame([null, 'accredited', null, 'accredited'], $request->items->pluck('classification_hint')->all());
        $this->assertSame([null, null, null, null], $request->items->pluck('suggested_price')->all());

        $pending->update(['default_classification' => 'not_applicable']);
        $this->service->update(['default_classification' => 'non_accredited']);
        $this->service->classificationPrices()->create(['classification' => 'accredited', 'suggested_price' => '0.00']);
        $request = $this->requests->save($actor, $request->draftData(), $request, $request->version);
        $request = $this->requests->submit($actor, $request, $request->version);
        DB::enableQueryLog();
        $lines = $this->convert->prepare($actor, $request->id)['items'];
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'from `service_classification_prices`'));
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
        $this->assertSame([null, 'accredited', null, 'accredited'], array_column($lines, 'classification_hint'));
        $this->assertSame([null, '0.00', null, '0.00'], array_column($lines, 'unit_price'));
        $this->assertSame([null, null, null, null], $request->refresh()->items->pluck('suggested_price')->all());
    }

    #[TestWith([0, 'accredited'])]
    #[TestWith([1, 'unknown'])]
    public function test_mysql_rejects_a_classification_without_a_service_or_outside_the_catalog(int $index, string $classification): void
    {
        $request = $this->requests->save($this->staff->user, $this->data);
        $this->expectException(QueryException::class);
        $request->items()->whereKey($request->items[$index]->id)->update(['classification_hint' => $classification]);
    }

    public function test_mysql_rejects_prices_on_an_unidentified_service(): void
    {
        $request = $this->requests->save($this->staff->user, $this->data);
        $this->expectException(QueryException::class);
        $request->items()->whereKey($request->items[0]->id)->update(['negotiated_price' => '1.00']);
    }
}
