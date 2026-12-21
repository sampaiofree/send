<?php

namespace Tests\Feature\CustomerRequests;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Enums\CustomerRequestStatus as Status;
use App\Enums\PermissionKey as Key;
use App\Filament\Pages\Overview;
use App\Filament\Resources\CustomerRequestResource\Pages\CreateCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\ListCustomerRequests;
use App\Filament\Resources\CustomerRequestResource\Pages\ViewCustomerRequest;
use App\Filament\Resources\ProposalResource\Pages\CreateProposal;
use App\Filament\Resources\ProposalResource\Pages\ListProposals;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Files\PrivateFiles;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Authorization\AuthorizationTestCase;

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
        $this->service = Service::factory()->create(['active' => true, 'requires_asset' => false, 'execution_modes' => 'field', 'compatibility_mode' => 'all', 'suggested_price' => '98765.43', 'commercial_description' => 'Descrição exclusiva do comercial']);
        $this->requests = app(ManageCustomerRequests::class);
        $this->convert = app(ConvertCustomerRequest::class);
        $this->data = ['customer_id' => $customer->id, 'customer_location_id' => $customer->locations()->sole()->id, 'desired_date' => '2027-01-10', 'notes' => 'Cliente aguarda retorno', 'items' => [
            ['description' => 'O aparelho de medir pressão está com defeito', 'quantity' => '1', 'tag' => 'MAN-10', 'calibration_points' => '2 e 4', 'measurement_range' => '0 a 10 bar', 'execution_location' => 'Oficina'],
            ['service_id' => $this->service->id, 'quantity' => '2'],
        ]];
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

    public function test_pending_cards_match_paginated_tabs_and_only_change_after_conversion_commits(): void
    {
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
        $this->assertSame(['Aguardando proposta' => 9, 'Rascunhos' => 3], array_column($card['segments'], 'count', 'label'));
        foreach ($card['segments'] as $tab => $segment) {
            $page->assertSee($segment['url']);
            parse_str(parse_url($segment['url'], PHP_URL_QUERY), $query);
            Livewire::withQueryParams($query)->test(ListCustomerRequests::class)
                ->assertSet('activeTab', $tab)->assertCountTableRecords($segment['count']);
        }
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
        $cards = Livewire::test(Overview::class)->assertDontSee('Aguardando aceite')->instance()->indicators();
        $this->assertSame(['draft'], array_keys($cards[1]['segments']));
        $this->assertSame([12, 0], array_column($cards, 'count'));
        $data['items'][0]['service_id'] = $this->service->id;
        $data['items'][0]['unit_price'] = '12.00';
        $proposal = $this->convert->execute($actor, $source->id, $data);
        $this->invalid(fn () => $this->convert->execute($actor, $source->id, $data), 'source');
        $cards = Livewire::test(Overview::class)->instance()->indicators();
        $this->assertSame([11, 1], array_column($cards, 'count'));
        Livewire::withQueryParams($params)->test(ListCustomerRequests::class)->assertCountTableRecords(11)->assertCanNotSeeTableRecords([$source]);
        parse_str(parse_url($cards[1]['url'], PHP_URL_QUERY), $params);
        Livewire::withQueryParams($params)->test(ListProposals::class)->assertCountTableRecords(1)->assertTableActionVisible('edit', $proposal);
    }

    public function test_text_only_draft_validation_version_submission_and_cancellation(): void
    {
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
        $this->invalid(fn () => $this->requests->cancel($actor, $r, 3, '  '), 'reason');
        $r = $this->requests->cancel($actor, $r, 3, 'Pedido retirado pelo cliente');
        $this->assertSame(Status::Cancelled, $r->status);
        $this->assertDenied(fn () => $this->requests->submit($actor, $r, 4));
        $this->assertSame(4, DB::table('activity_logs')->where('tenant_id', $r->tenant_id)->where('subject_type', 'customer_request')->where('subject_id', $r->id)->count());
        $this->assertSame(0, DocumentNumber::count() + WorkOrder::count() + Proposal::count());
    }

    public function test_equipment_and_type_are_independent_of_service_and_must_match_the_customer(): void
    {
        $this->roleFor($this->staff, Key::AssetTypesManage, Key::AssetsManage);
        $actor = $this->staff->user;
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Pressão (Demo)', 'active' => true, 'fields' => []]);
        $asset = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $this->customer->id, 'asset_type_id' => $type->id, 'status' => 'active']);
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Cliente B']);
        $input = ['customer_id' => $this->customer->id, 'items' => [
            ['description' => 'Conferir instrumento', 'asset_id' => $asset->id, 'quantity' => 1],
            ['description' => 'Avaliar lote', 'asset_type_id' => $type->id, 'quantity' => 3],
        ]];
        $this->invalid(fn () => $this->requests->save($actor, ['customer_id' => $other->id] + $input), 'items.0.asset_id');
        $request = $this->requests->save($actor, $input);
        $this->assertSame($asset->id, $request->items[0]->asset_id);
        $this->assertSame($type->id, $request->items[1]->asset_type_id);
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
                'Detalhes do item 01', '<tr id="item-'.$second->id.'"', 'Detalhes do item 02', '</table>'], false)
            ->assertSee('MAN-10')->assertSee('0 a 10 bar')->assertSee('2 e 4')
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
            ->assertSee($count === 1 ? '1 item' : "$count itens");
        $items = $form->get('data.items');
        $remove = array_keys($items)[intdiv($count, 2)];
        $expected->forget($items[$remove]['id']);
        $form->callAction(TestAction::make('add')->schemaComponent('items'))->assertDispatched('item-added');
        $added = array_key_last($form->get('data.items'));
        $form->set("data.items.$added.description", 'Novo medidor')
            ->call('openItemDetails', $added)->set("data.items.$added.tag", '0')->call('applyItemDetails')
            ->callAction(TestAction::make('delete')->schemaComponent('items')->arguments(['item' => $remove]))
            ->assertSet("data.items.$added.tag", '0')->assertCount('data.items', $count)
            ->call('save')->assertHasNoFormErrors()->assertRedirect();

        $saved = $request->refresh()->items;
        $this->assertCount($count, $saved);
        $this->assertSame('0', $saved->sole('description', 'Novo medidor')->tag);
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
        $this->assertSame('MAN-10', json_decode($entry->before_data, true)['items'][0]['tag']);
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
        $this->roleFor($foreign, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->assertSame(0, CustomerRequest::count());
        $this->assertDenied(fn () => $this->requests->submit($foreign->user, $request, 2));
        $this->assertDenied(fn () => $this->convert->prepare($foreign->user, $request->id));
        $this->assertDenied(fn () => $files->read($foreign->user, $file->identifier));
        $this->invalid(fn () => $this->requests->save($foreign->user, $this->data), 'customer_id');
        $this->expectException(QueryException::class);
        DB::table('customer_request_items')->insert(['tenant_id' => $foreign->tenant_id, 'customer_id' => $request->customer_id, 'customer_request_id' => $request->id, 'quantity' => 1, 'description' => 'Tentativa cruzada']);
    }

    public function test_conversion_requires_both_grants_and_valid_commercial_items_and_preserves_source(): void
    {
        $actor = $this->staff->user;
        $r = $this->requests->save($actor, $this->data);
        $r = $this->requests->submit($actor, $r, 1);
        $before = $r->draftData();
        $this->roleFor($this->staff, Key::CustomerRequestsConvert);
        $this->assertDenied(fn () => $this->convert->prepare($actor, $r->id));
        $this->roleFor($this->staff, Key::ProposalsManage);
        $data = $this->convert->prepare($actor, $r->id) + ['customer_responsibilities' => 'Liberar a sala 7'];
        $this->assertSame('98765.43', $data['items'][1]['unit_price']);
        $this->assertNull($data['items'][0]['notes']);
        $this->assertStringContainsString('MAN-10', $data['items'][0]['technical_instructions']);
        $this->invalid(fn () => $this->convert->execute($actor, $r->id, $data), 'items.0.service_id');
        $this->invalid(fn () => $this->convert->execute($actor, $r->id, ['customer_id' => 99999] + $data), 'customer_id');
        $this->assertSame(Status::AwaitingProposal, $r->refresh()->status);
        $this->assertSame(0, Proposal::count());
        $data['items'][0]['service_id'] = $this->service->id;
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

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_request_and_proposal_save_and_select_the_same_customer_location_fields(): void
    {
        $this->actingAs($this->staff->user);
        $this->roleFor($this->staff, Key::ProposalsManage);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->staff->tenant);

        foreach ([CreateCustomerRequest::class => 'Unidade Beta', CreateProposal::class => 'Unidade Gama'] as $page => $name) {
            $form = Livewire::test($page)->set('data.customer_id', $this->customer->id)
                ->assertSee('Cadastrar unidade ou instalação')
                ->mountAction(TestAction::make('registerLocation')->schemaComponent('customer_location_id'))
                ->assertMountedActionModalSee(['mesmo se você descartar o formulário', 'Salvar e selecionar', 'Cancelar'])
                ->assertMountedActionModalSee('Nome da unidade ou instalação')->assertMountedActionModalDontSee('Número IMO da embarcação')
                ->fillForm(['name' => $name])->callMountedAction()->assertHasNoActionErrors();
            $form->assertSet('data.customer_location_id', $this->customer->locations()->where('name', $name)->sole()->id);
        }
        $this->assertSame(0, CustomerRequest::count() + Proposal::count());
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
        $form = Livewire::test(CreateCustomerRequest::class)->assertSee('Nova solicitação')->assertSee('Data desejada pelo cliente')->assertSee('Local solicitado para o serviço')->assertDontSee('Faixa de medição')->fillForm($input);
        $assertNoPrices = function () use ($form) {
            $this->assertDoesNotMatchRegularExpression('/98765|98\.765|suggested_price|unit_price|Descrição exclusiva do comercial|Preço sugerido|registerService/', $form->html(false).json_encode([$form->snapshot, $form->effects], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        };
        $assertNoPrices();
        $form->call('openItemDetails', array_key_last($form->get('data.items')));
        $assertNoPrices();
        $form->call('cancelItemDetails')->assertSet('originalItem', null);
        $assertNoPrices();
        $form->call('create')->assertHasNoFormErrors()->assertRedirect();
        $r = CustomerRequest::sole();
        Livewire::test(EditCustomerRequest::class, ['record' => $r->id])->assertSee('Editar solicitação')->set('data.notes', 'Revisado')->call('save')->assertHasNoFormErrors()->assertRedirect();
        Livewire::test(ListCustomerRequests::class)->assertCanSeeTableRecords([$r])->assertSee('Pendentes')->assertDontSee('98765')
            ->filterTable('status', 'awaiting_proposal')->assertCanNotSeeTableRecords([$r])
            ->removeTableFilter('status')->searchTable('Indústria')->assertCanSeeTableRecords([$r]);
        Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertSee('Revisado')->assertSee('Registrado por')->assertSee('TAG do equipamento')->assertSee('MAN-10')->assertDontSee('98765')->callAction('submitRequest')->assertRedirect();
        $this->assertSame(Status::AwaitingProposal, $r->refresh()->status);
        Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertActionHidden('convert');
        $this->roleFor($this->staff, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $viewer = Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertActionVisible('convert');
        $this->assertDoesNotMatchRegularExpression('/98765|98\.765|suggested_price|unit_price|Descrição exclusiva do comercial|Preço sugerido/', $viewer->html(false).json_encode([$viewer->snapshot, $viewer->effects], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $proposal = Livewire::withQueryParams(['source_request' => $r->id])->test(CreateProposal::class)->assertSet('sourceRequestId', $r->id)->assertSet('data.notes', 'Revisado');
        $first = array_key_first($proposal->get('data.items'));
        $proposal->set("data.items.$first.service_id", $this->service->id)->assertSet("data.items.$first.unit_price", '98765.43')->call('create')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame(Status::Converted, $r->refresh()->status);
        $this->assertSame(2, Proposal::sole()->draftRevision->items()->count());
    }
}
