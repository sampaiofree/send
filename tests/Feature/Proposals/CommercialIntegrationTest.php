<?php

namespace Tests\Feature\Proposals;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\LinkProposalDraft;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\ServiceCases\EditCase;
use App\Actions\ServiceCases\StartCaseReceipt;
use App\Actions\ServiceCases\TransitionCases;
use App\Actions\WorkOrders\ApplyCommercialAcceptance;
use App\Actions\WorkOrders\CompleteWorkOrder;
use App\Actions\WorkOrders\GenerateOrderPdf;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\AssetCustodyEventType;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetCustodyEventResource\Pages\ListAssetCustodyEvents;
use App\Filament\Resources\CustomerRequestResource\Pages\ViewCustomerRequest;
use App\Filament\Resources\ProposalResource\Pages\CreateProposal;
use App\Filament\Resources\ProposalResource\Pages\EditCaseProposal;
use App\Filament\Resources\ProposalResource\Pages\ViewProposal;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\ServiceCaseResource\Pages\ListServiceCases;
use App\Filament\Resources\ServiceCaseResource\Pages\ViewServiceCase;
use App\Filament\Resources\WorkOrderResource\Pages\CreateWorkOrder;
use App\Filament\Resources\WorkOrderResource\Pages\EditWorkOrder;
use App\Filament\Resources\WorkOrderResource\Pages\ListWorkOrders;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Filament\Resources\WorkOrderResource\Pages\WorkOrderRevisionPage;
use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\ProposalDecision;
use App\Models\ProposalRevision;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Documents\PdfRenderer;
use App\Services\Executions\WorkOrderRevisionDiff;
use App\Services\Files\PrivateFiles;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\WorkOrders\CommercialPolicy;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Feature\Integrations\GuardsBusinessFlows;

class CommercialIntegrationTest extends AuthorizationTestCase
{
    use CreatesProposalFromRequest;
    use GuardsBusinessFlows;

    private TenantMembership $member;

    private array $data;

    private string $bytes;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private']);
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersReconcile, PermissionKey::CustodyRecord, PermissionKey::ExecutionsRecord, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::CompanyManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício CT-03', 'new_locations' => [['name' => 'Local fictício', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício CT-03', 'active' => true, 'fields' => []]);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'commercial_description' => 'Calibração fictícia']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data = [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id, 'model_type' => 'commercial',
            'issue_date' => now($member->tenant->timezone)->toDateString(), 'valid_until' => now($member->tenant->timezone)->addDays(30)->toDateString(),
            'technical_scope' => 'Calibração de manômetros', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'items' => [['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '20', 'unit_price' => '165.50', 'discount' => '100.00', 'planned_mode' => 'laboratory']],
        ];
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'FICTICIO CT03');
        $this->bytes = $pdf->Output('S');
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->andReturn($this->bytes));
    }

    private function captureCase(ServiceCase $case, string $stage): void
    {
        $flag = match (true) {
            str_starts_with($stage, 'proposta') => 'PROPOSAL_SHEET_SCREENSHOTS',
            str_starts_with($stage, 'os-') => 'ORDER_SHEET_SCREENSHOTS',
            default => 'CASE_SCREENSHOTS',
        };
        if (! env($flag)) {
            return;
        }
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $this->member->user->update(['name' => 'Operador de teste']);
        $this->member->tenant->update(['trade_name' => 'Laboratório de demonstração']);
        $path = match ($stage) {
            'lista' => 'atendimentos',
            'itens' => 'atendimentos/'.$case->id.'?aba=itens',
            'os-pendente', 'os-rascunho', 'os-liberada', 'os-longa' => 'atendimentos/'.$case->id.'?aba=os',
            'proposta', 'proposta-longa', 'proposta-textos' => 'atendimentos/'.$case->id.'?aba=proposta',
            'edicao' => 'proposals/'.$case->proposal_id.'/atendimento?aba=itens',
            default => 'atendimentos/'.$case->id,
        };
        $html = $this->get('https://localhost/app/'.$this->member->tenant->slug.'/'.$path)->assertOk()->getContent();
        $input = new InputStream;
        $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
        $process = new Process(['node', base_path('tests/Browser/service-cases.cjs'), $stage], base_path(), input: $input);
        $buffer = '';
        $process->run(function ($type, $chunk) use (&$buffer, $input) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $end);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                $this->activate($this->member);
                $result = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), json_decode($line, true), ['X-Livewire' => 'true'])->assertOk();
                $input->write($result->getContent()."\n");
            }
        });
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        Livewire::flushState();
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
    }

    private function enableCases(bool $apply = true): array
    {
        $this->roleFor($this->member, PermissionKey::NumberingManage);

        return app(TransitionCases::class)->execute($this->member->user, ['initial_counter' => 14757, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], $apply);
    }

    public function test_case_migration_simulates_then_preserves_history_and_identifiers(): void
    {
        $proposal = $this->issue($this->proposalFromRequest());
        $request = $this->submittedRequest();
        $before = $this->enableCases(false);
        $collision = app(TransitionCases::class)->execute($this->member->user, NumberingDefaults::format(DocumentType::Proposal), true);
        $this->assertFalse($collision['applied']);
        $this->assertNotEmpty($collision['exceptions']);
        $this->assertSame(2, $before['groups']);
        $this->assertSame(0, ServiceCase::count());
        $this->assertTrue($this->enableCases()['applied']);
        $this->assertSame($proposal->number->display_number, ServiceCase::whereProposalId($proposal->id)->sole()->display_number);
        $this->assertSame($before['manifest'], $this->enableCases()['manifest']);
        $this->assertSame(2, ServiceCase::count());
    }

    public function test_case_shared_number_and_independent_revisions(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        $valve = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Válvula de teste', 'active' => true, 'fields' => []]);
        $test = Service::factory()->create(['name' => 'Ensaio de válvula', 'active' => true, 'execution_modes' => 'laboratory', 'default_classification' => 'accredited']);
        $test->assetTypeLinks()->create(['asset_type_id' => $valve->id]);
        $this->data['items'][0] = array_replace($this->data['items'][0], ['service_id' => $test->id, 'asset_type_id' => $valve->id, 'description' => 'Ensaio de válvula · RBLE', 'quantity' => '1', 'unit_price' => '120.00', 'discount' => '0.00', 'technical_instructions' => 'Conferir a identificação da válvula na entrada.']);
        $this->data['technical_scope'] = 'Ensaio de válvula de demonstração';
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $this->assertSame('14757', $case->display_number);
        app(PdfRenderer::class)->shouldReceive('renderOrder')->once()->andThrow(new \RuntimeException('Falha simulada'));
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturnUsing(fn ($snapshot) => (new PdfRenderer)->renderOrder($snapshot));
        $this->assertSame(0, DocumentNumber::count() + WorkOrder::count());
        $proposal = $this->issue($proposal);
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $this->assertSame($order->id, $case->refresh()->work_order_id);
        $this->assertNull($order->document_number_id);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $this->assertSame(['14757', '14757'], DocumentNumber::pluck('display_number')->all());
        $this->assertNotSame($order->document_number_id, $proposal->document_number_id);
        $this->assertSame('14757', $order->releasedRevision->snapshot['number']);
        $document = $order->releasedRevision->document;
        $this->assertNull($document->refresh()->stored_file_id);
        app(GenerateOrderPdf::class)->execute($actor, $document->id);
        app(GenerateOrderPdf::class)->execute($actor, $document->id);
        $this->assertSame('accredited', $order->releasedRevision->items->sole()->classification_hint);
        $this->assertStringNotContainsString('R$', view('pdf.work-order-v1', ['snapshot' => $order->releasedRevision->snapshot])->render());
        [$pdf,$bytes] = app(PrivateFiles::class)->read($actor, $document->refresh()->file->identifier);
        $this->assertSame(hash('sha256', $bytes), $pdf->sha256);
        $this->assertSame('14757', $proposal->currentRevision->snapshot['number']);
        $this->assertSame(1, ServiceCase::count());
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        Livewire::test(ListServiceCases::class)->assertCanSeeTableRecords([$case])->searchTable('14757')->assertCanSeeTableRecords([$case]);
        $this->captureCase($case, 'lista');
        $this->captureCase($case, 'liberada');
        $this->captureCase($case, 'itens');
        $this->captureCase($case, 'edicao');
        $page = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertSee('Atendimento #14757')->assertSee('Cliente e solicitante')->assertSee('Condições comerciais')->assertSee('#case-contact')->assertSee('#case-terms')
            ->assertDontSee('Equipamentos e serviços')->assertDontSee('Ensaio de válvula · RBLE');
        $page()->set('tab', 'itens')->assertSee('Equipamentos e serviços')->assertSee('Ensaio de válvula · RBLE')->assertSee('aba=itens#case-items')
            ->assertSee('Conferir a identificação da válvula na entrada.')->assertSee('Valor unitário')->assertSee('R$ 120,00')
            ->assertDontSee('Cliente e solicitante')->assertDontSee('Condições comerciais');
        foreach (['proposta', 'recebimento', 'execucao', 'documentos', 'historico'] as $tab) {
            $page()->set('tab', $tab)->assertStatus(200);
        }
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['default_classification' => null]);
        $form = Livewire::withQueryParams(['aba' => 'itens'])->test(EditCaseProposal::class, ['record' => $proposal->id])
            ->assertStatus(200)->assertSet('caseTab', 'itens')->assertSee('id="case-items"', false)->assertSee('id="case-terms"', false);
        $edit = app(EditCase::class);
        $base = $proposal->currentRevision;
        $data = ['customer_id' => $case->customer_id] + $base->formData();
        $data['items'][0]['unit_price'] = '150.00';
        $version = $case->version;
        $key = array_key_first($form->get('data.items'));
        $form->set('data.items.'.$key.'.unit_price', '150.00')->call('save')->assertHasNoFormErrors()
            ->assertRedirect(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'itens']));
        Livewire::withQueryParams([]);
        $case->refresh();
        $this->assertNotNull($case->commercial_changes);
        $original = ['customer_id' => $case->customer_id] + $base->formData();
        $original['items'][0]['unit_price'] = '120';
        $case = $edit->commercial($actor, $case->id, $case->version, $base->id, $original);
        $this->assertNull($case->commercial_changes);
        $case = $edit->commercial($actor, $case->id, $case->version, $base->id, $data);
        $this->captureCase($case, 'preco');
        $page()->set('tab', 'itens')->assertSee('Total do item')->assertSee('R$ 150,00');
        $page()->set('tab', 'proposta')->assertSee('R$ 150,00')->assertSee('FM-COM-001');
        $page()->assertSee('A proposta precisa de revisão')->assertSee('Total em elaboração · R$ 150,00')->assertSee('Aceite rev. 00 · R$ 120,00');
        $this->invalid(fn () => $edit->commercial($actor, $case->id, $version, $base->id, $data), 'revision');
        $this->invalid(fn () => app(CreateProposalRevision::class)->execute($actor, $proposal, $base->id, 'Obsoleta'), 'reason');
        $this->assertNull($proposal->refresh()->draftRevision);
        $edit->prepare($actor, $case->id, $case->version, true, 'Alteração de preço');
        $proposal = $this->issue($proposal->refresh());
        $this->approve($proposal);
        $this->assertSame('150.00', $proposal->currentRevision->items->sole()->unit_price);
        $this->assertNull($order->refresh()->draftRevision);
        $case->refresh();
        $data = ['customer_id' => $case->customer_id] + $proposal->currentRevision->formData();
        $service = Service::factory()->create(['name' => 'Manutenção fictícia', 'requires_asset' => false, 'active' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'laboratory', 'default_classification' => null]);
        $data['items'][] = ['service_id' => $service->id, 'description' => 'Manutenção da válvula', 'quantity' => 1, 'unit_price' => '80.00', 'discount' => '0.00', 'planned_mode' => 'laboratory'];
        $case = $edit->commercial($actor, $case->id, $case->version, $proposal->current_revision_id, $data);
        $this->captureCase($case, 'escopo');
        $page()->assertSee('A mudança afeta a proposta e a OS');
        $edit->prepare($actor, $case->id, $case->version, true, 'Ampliar escopo');
        $proposal = $this->issue($proposal->refresh());
        $this->approve($proposal);
        $draft = $order->refresh()->draftRevision;
        $this->assertSame(0, $order->releasedRevision->revision_no);
        $released = app(ReleaseWorkOrderRevision::class)->execute($actor, $order, $draft->id, $draft->fingerprint(), []);
        $this->assertSame(1, $released->revision_no);
        $this->assertCount(2, $released->items);
        $this->assertSame('accredited', $released->items->first()->classification_hint);
        $this->assertNull($released->items->last()->classification_hint);
        $this->assertSame(2, $proposal->currentRevision->revision_no);
        $this->captureCase($case, 'revisada');
        $this->assertSame(2, DocumentNumber::count());
        $this->assertSame('120.00', $base->fresh()->items->first()->unit_price);
        $case->refresh();
        $case = $edit->planning($actor, $case->id, $case->version, $released->id, ['notes' => 'Conferir bancada']);
        $page()->assertSee('A OS precisa de revisão')->assertDontSee('A proposta precisa de revisão');
        $edit->prepare($actor, $case->id, $case->version, false, 'Atualizar nota');
        $this->assertSame('Conferir bancada', $order->refresh()->draftRevision->notes);
        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        Filament::setTenant($tech->tenant);
        foreach ([Livewire::test(ListServiceCases::class), $page(), $page()->set('tab', 'itens')->assertSee('Equipamentos e serviços')->assertDontSee('Valor unitário')->assertDontSee('Editar itens'), $page()->set('tab', 'os'), $page()->set('tab', 'documentos'), $page()->set('tab', 'historico')] as $result) {
            $payload = json_encode([$result->html(), $result->snapshot, $result->effects], JSON_THROW_ON_ERROR);
            foreach (['150.00', '150,00', 'unit_price', 'payment_terms', 'grand_total', 'Ver proposta', 'Alteração de preço', 'Conferir bancada', 'Atualizar nota', '/proposals/'] as $token) {
                $this->assertStringNotContainsString($token, $payload);
            }
        }
        $this->assertDenied(fn () => $edit->commercial($tech->user, $case->id, $case->version, $proposal->current_revision_id, $data));
        $this->get('/app/'.$tech->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta')
            ->assertOk()->assertDontSee('aba=proposta')->assertDontSee('FM-COM-001')->assertDontSee('R$ 150,00');
        $this->get('/app/'.$tech->tenant->slug.'/atendimentos/'.$case->id.'?aba=execucao')
            ->assertOk()->assertSee('case-areas')->assertSee('aba=os')->assertDontSee('Ver OS')->assertDontSee('Ver proposta')
            ->assertDontSee('/proposals/')->assertDontSee('Editar atendimento')->assertDontSee('150,00');
    }

    public function test_case_contact_block_shows_saved_changes_without_changing_the_issued_proposal(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $customer = $case->customer;
        $contact = app(ManageCustomers::class)->saveContact($this->member->user, $customer, null, [
            'name' => 'Solicitante de teste', 'email' => 'solicitante@example.test',
        ]);
        $input = ['customer_id' => $customer->id] + $proposal->currentRevision->formData();
        $input['customer_contact_id'] = $contact->id;
        $input['customer_location_id'] = $customer->locations()->sole()->id;
        app(EditCase::class)->commercial($this->member->user, $case->id, $case->version, $proposal->current_revision_id, $input);

        Livewire::test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Solicitante de teste')->assertSee('Local fictício');
        $this->assertNull($proposal->currentRevision->refresh()->customer_contact_id);
        $this->assertNull($proposal->currentRevision->customer_location_id);
    }

    public function test_case_editor_inherits_the_default_except_for_manual_and_fixed_modes(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        $both = Service::factory()->create(['active' => true, 'requires_asset' => false, 'execution_modes' => 'both', 'compatibility_mode' => 'all']);
        $page = Livewire::test(CreateProposal::class)->assertSee('Modalidade padrão')
            ->set('data.customer_id', $this->data['customer_id']);
        $key = array_key_first($page->get('data.items'));
        $path = "data.items.$key";
        $page->call('openItemDetails', (string) $key)
            ->set("$path.service_id", $both->id)->assertSet("$path.planned_mode", 'laboratory')
            ->call('applyItemDetails')->set('data.default_mode', 'field')->assertSet("$path.planned_mode", 'field')
            ->set("$path.mode_override", 'field')->set('data.default_mode', 'laboratory')
            ->assertSet("$path.planned_mode", 'field')->assertSee('Manual')
            ->set("$path.mode_override", null)->assertSet("$path.planned_mode", 'laboratory')
            ->set("$path.service_id", $this->data['items'][0]['service_id'])->set('data.default_mode', 'field')
            ->assertSet("$path.planned_mode", 'laboratory')->assertSee('Fixa do serviço');
    }

    public function test_case_sidebar_uses_authorized_areas_and_restores_the_list(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        $this->submittedRequest();
        $case = ServiceCase::sole();
        $base = '/app/'.$this->member->tenant->slug;
        $url = $base.'/atendimentos/'.$case->id;
        $state = ['search' => '14757', 'page' => 2, 'sort' => 'created_at:desc', 'filters' => ['request' => ['value' => 'pending']]];
        $return = ServiceCaseResource::getUrl('index', $state);
        $this->withSession([ServiceCaseResource::listKey() => $state])->withCookie(config('session.cookie'), session()->getId());

        foreach (['itens' => 'Itens', 'documentos' => 'Documentos', 'execucao' => 'Atendimento', 'invalida' => 'Atendimento'] as $tab => $label) {
            $html = $this->get($url.'?aba='.$tab)->assertOk()
                ->assertSee('Voltar aos atendimentos')->assertDontSee('case-actions')
                ->assertDontSee('Ver OS')->assertDontSee('case-tabs')->assertDontSee('Cadastros')->getContent();
            $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $sidebar = $dom->querySelector('#fi-main-sidebar');
            $this->assertSame($return, $sidebar->querySelector('nav a')->getAttribute('href'));
            $this->assertSame($label, trim($sidebar->querySelector('.case-areas a[aria-current]')->textContent));
            $this->assertNull($sidebar->querySelector('a[href*="aba=execucao"]'));
            $this->assertStringNotContainsString('Preparar proposta', $sidebar->textContent);
            $this->assertSame($label === 'Atendimento' ? 1 : 0, substr_count($dom->body->textContent, 'Preparar proposta'));
        }
        $this->get($url)->assertOk()->assertSee('aba=itens')->assertSee('Cliente e solicitante')->assertDontSee('Solicitação de teste')->assertDontSee('#case-contact');
        $this->get($url.'?aba=itens')->assertOk()->assertSee('Solicitação de teste')->assertDontSee('Cliente e solicitante')->assertDontSee('Valor unitário');
        $this->get($url.'?aba=os')->assertOk()->assertSee('FM-COM-002')->assertSee('Aguardando aprovação da proposta')->assertDontSee('R$');
        $this->get($url.'?aba=proposta')->assertOk()->assertSee('FM-COM-001')->assertSee('Gerar proposta')
            ->assertSee('Solicitação de teste')->assertDontSee('Ver proposta');
        $this->get($base.'/atendimentos')->assertOk()->assertSee('Cadastros')->assertDontSee('Voltar aos atendimentos');
    }

    public function test_case_sidebar_only_replaces_the_company_menu_for_linked_editors(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'],
            'items' => [['description' => 'Inspeção de teste', 'quantity' => 1]],
        ]);
        $case = ServiceCase::sole();
        $base = '/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id;
        $this->get($base)->assertOk()->assertSee('aba=atendimento#case-contact')->assertDontSee('Editar atendimento');
        $this->get($base.'?aba=itens')->assertOk()->assertSee('aba=itens#case-items')->assertDontSee('#case-contact');
        $this->get($base.'?aba=historico')->assertOk()->assertDontSee('Editar itens')->assertDontSee('Editar atendimento');
        $url = '/app/'.$this->member->tenant->slug.'/customer-requests/'.$request->id.'/edit';
        $this->get($url.'?aba=itens')->assertOk()->assertSee('id="case-items"', false)->assertSee('id="case-contact"', false);
        $this->get($url)->assertOk()->assertSee('case-areas')->assertSee('Voltar aos atendimentos')
            ->assertDontSee('case-actions')->assertDontSee('Cadastros');

        config(['ui.service_cases' => false]);
        $this->get($url)->assertOk()->assertDontSee('case-areas')->assertSee('Cadastros')
            ->assertDontSee('Voltar aos atendimentos');
    }

    private function draftRequestWithDeadline(): CustomerRequest
    {
        return app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'desired_date' => '2027-01-15',
            'notes' => 'Conferir o pedido de compra antes do orçamento.',
            'items' => [['description' => 'Inspeção de teste', 'quantity' => 1]],
        ]);
    }

    public function test_case_manages_request_attachments_and_transitions_on_the_same_tab(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $case = ServiceCase::sole();
        $page = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertSee('Nenhum arquivo anexado.')->assertSee('15/01/2027')
            ->assertDontSee('Pedido e anexos')->assertActionVisible('attach')->assertActionVisible('submitRequest')
            ->assertActionVisible('cancelRequest')->set('tab', 'documentos')
            ->assertSee('Nenhum documento disponível.')->assertDontSee('Consultar pedido e anexos privados')->assertDontSee('/customer-requests/'.$request->id);
        $page()->callAction('attach', ['evidence' => UploadedFile::fake()->createWithContent('invalido.pdf', 'texto')])
            ->assertHasActionErrors(['evidence']);
        $this->assertCount(0, $request->files);
        $stale = $page();
        $upload = UploadedFile::fake()->createWithContent('Pedido de compra.pdf', $this->bytes);
        $current = $page()->callAction('attach', ['evidence' => $upload])->assertHasNoActionErrors()
            ->assertNoRedirect()->assertSet('tab', 'atendimento')->assertSee('Pedido de compra.pdf')
            ->assertDontSee('Nenhum arquivo anexado.')->assertSet('requestVersion', $request->refresh()->version);
        $file = $request->files()->sole();
        $download = route('private-files.download', ['tenant' => $this->member->tenant->slug, 'identifier' => $file->identifier]);
        $current->assertSee($download);
        $stale->callAction('submitRequest')->assertNotified('Confira a solicitação');
        $this->assertSame('draft', $request->refresh()->status->value);
        $current->callAction('submitRequest')->assertNoRedirect()->assertSet('tab', 'atendimento')
            ->assertSee('Aguardando proposta')->assertSee('Preparar proposta')->assertSee('Pedido de compra.pdf')
            ->assertDontSee('Anexar arquivo')->assertDontSee('Encaminhar ao comercial');
        $page()->assertActionHidden('attach')->assertActionHidden('submitRequest')
            ->callAction('cancelRequest', ['reason' => ''])->assertHasActionErrors(['reason']);
        $current->callAction('cancelRequest', ['reason' => 'Solicitação duplicada'])->assertNoRedirect()
            ->assertSee('Justificativa do cancelamento')->assertSee('Solicitação duplicada')
            ->assertDontSee('Preparar proposta')->assertSee('Pedido de compra.pdf');
        $page()->assertActionHidden('cancelRequest')->set('tab', 'historico')
            ->assertSee('Anexo registrado')->assertSee('Encaminhado ao comercial')->assertSee('Pedido cancelado');
        $this->get($download)->assertOk()->assertContent($this->bytes);
    }

    public function test_case_attachments_obey_request_view_and_manage_permissions(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $request = $this->draftRequestWithDeadline();
        $file = app(PrivateFiles::class)->attachRequestFile($this->member->user, $request, UploadedFile::fake()->createWithContent('Pedido de compra.pdf', $this->bytes));
        $case = ServiceCase::sole();
        $this->captureCase($case, 'pedido');
        $viewer = TenantMembership::factory()->for($this->member->tenant->refresh())->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->assertSee('Pedido de compra.pdf')
            ->assertActionHidden('attach')->assertActionHidden('submitRequest')->assertActionHidden('cancelRequest');
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $this->actingAs($foreign->user);
        $this->get(route('private-files.download', ['tenant' => $foreign->tenant->slug, 'identifier' => $file->identifier]))->assertNotFound();
    }

    public function test_case_order_sheet_waits_for_acceptance_then_releases_once(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        app(UpdateCompanySettings::class)->execute($actor, [
            'legal_name' => 'LABORATÓRIO DE METROLOGIA E ENSAIOS LTDA', 'timezone' => $this->member->tenant->timezone,
            'phone' => '(27) 0000-0000', 'tax_id' => '00000000000000', 'email' => 'contato@example.test',
            'address' => ['street' => 'Rua de Demonstração', 'number' => '100', 'city' => 'Vitória', 'state' => 'ES', 'postal_code' => '29000-000'],
        ]);
        app(PrivateFiles::class)->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->createWithContent('logo.png', file_get_contents(resource_path('pdf/demo-logo.png'))));
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['name' => 'Calibração', 'default_classification' => 'non_accredited']);
        $this->data['items'][0] = ['quantity' => '2', 'description' => '0 a 10 bar | TAG: MAN-01, MAN-02', 'technical_instructions' => 'Calibração anual'] + $this->data['items'][0];
        $customer = Customer::findOrFail($this->data['customer_id']);
        app(ManageCustomers::class)->save($actor, $customer, [
            'person_type' => 'company', 'legal_name' => $customer->legal_name,
            'primary_address' => ['street' => 'Rua do Cliente', 'number' => '10', 'city' => 'Vitória', 'state' => 'ES'],
        ]);
        $this->data['customer_contact_id'] = app(ManageCustomers::class)->saveContact($actor, $customer, null, [
            'name' => 'Contato de demonstração', 'email' => 'operacional@example.test',
            'phones' => [['country' => 'BR', 'number' => '27999998888']],
        ])->id;
        $this->data['purchase_order_reference'] = 'OC-14757';
        $this->data['notes'] = 'Informação apenas comercial';
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $page = fn () => Livewire::withQueryParams(['aba' => 'os'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $this->captureCase($case, 'os-pendente');
        $page()->assertSee('Aguardando aprovação da proposta')->assertSee('Gerar OS')->assertSee('FM-COM-002')
            ->assertSee('Rua do Cliente')->assertSee('operacional@example.test')->assertSee('ORDEM DE SERVIÇO Nº 14757')->assertSee('MAN-01, MAN-02')->assertSee('Não acreditado')
            ->assertDontSee('Informação apenas comercial')->assertDontSee('R$')->assertActionHidden('release');
        $this->assertSame(0, WorkOrder::count());
        $this->assertSame(1, DocumentNumber::count());
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $page()->assertSee('Completar planejamento')->assertActionDisabled('release');
        $this->assertNull($order->document_number_id);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['expected_delivery_date'] = now()->addDays(14)->toDateString();
        $plan['notes'] = 'Conferir a identificação dos instrumentos no recebimento.';
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $stale = $page();
        $plan['notes'] = 'Conferir a identificação dos instrumentos e as condições de recebimento.';
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $stale->callAction('release')->assertNotified('Não foi possível liberar');
        $this->assertNull($order->refresh()->document_number_id);
        $this->captureCase($case, 'os-rascunho');
        app(PdfRenderer::class)->shouldReceive('renderOrder')->once()->andReturnUsing(fn ($snapshot) => (new PdfRenderer)->renderOrder($snapshot));
        $page()->assertSee('Editar planejamento')->assertSee('aba=os')->assertSee('OC-14757')->assertSee('Cliente fictício')->assertDontSee('Aguardando aprovação da proposta')
            ->assertActionEnabled('release')->callAction('release')->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame('open', $order->refresh()->operational_status->value);
        $document = $order->releasedRevision->document;
        $this->assertNotNull($document->refresh()->stored_file_id);
        $this->captureCase($case, 'os-liberada');
        $page()->assertSee('Revisão 00 · Liberada')->assertDontSee('Editar planejamento')->assertSee('Calibração anual')->assertDontSee('Gerar OS')
            ->assertDontSee('Informação apenas comercial')->assertActionHidden('release');
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame(2, DocumentNumber::count());
    }

    public function test_case_order_sheet_respects_draft_access_and_release_permission(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::ProposalsManage);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        $page = fn () => Livewire::withQueryParams(['aba' => 'os'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertDontSee('aba=os')->assertDontSee('FM-COM-002')->assertActionHidden('release')
            ->assertDontSee('Nenhum arquivo anexado.')->assertDontSee('/private-files/')
            ->assertActionHidden('attach')->assertActionHidden('submitRequest')->assertActionHidden('cancelRequest');
        $this->activate($this->member);
        $this->actingAs($this->member->user);
        $this->approve($proposal);
        $planner = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($planner);
        $this->roleFor($planner, PermissionKey::WorkOrdersManage);
        $this->actingAs($planner->user);
        Filament::setTenant($planner->tenant);
        $page()->assertSee('FM-COM-002')->assertDontSee('Gerar OS')->assertDontSee('R$')->assertActionHidden('release');
        $this->assertNull(WorkOrder::sole()->document_number_id);
    }

    public function test_case_order_sheet_paginates_without_creating_a_work_order(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        $line = $this->data['items'][0];
        Service::findOrFail($line['service_id'])->update(['name' => 'Calibração']);
        $this->data['items'] = array_map(fn ($i) => ['description' => 'Instrumento de teste '.$i] + $line, range(1, 21));
        app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $case = ServiceCase::sole();
        $this->captureCase($case, 'os-longa');
        Livewire::withQueryParams(['aba' => 'os'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Instrumento de teste 21')->assertDontSee('R$')->assertActionHidden('release');
        $this->assertSame(0, WorkOrder::count() + DocumentNumber::count());
    }

    public function test_case_proposal_sheet_shows_saved_terms_and_issues_the_existing_draft(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        app(UpdateCompanySettings::class)->execute($actor, [
            'legal_name' => 'LABORATÓRIO DE METROLOGIA E ENSAIOS LTDA', 'timezone' => $this->member->tenant->timezone,
            'phone' => '(27) 0000-0000', 'tax_id' => '00000000000000', 'email' => 'contato@example.test',
            'address' => ['street' => 'Rua de Demonstração', 'number' => '100', 'city' => 'Vitória', 'state' => 'ES', 'postal_code' => '29000-000'],
            'document_defaults' => ['conditions' => '1) A necessidade de manutenção será comunicada ao cliente antes da execução.
2) Os pontos de calibração devem ser informados na aprovação.'],
        ]);
        app(PrivateFiles::class)->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->createWithContent('logo.png', file_get_contents(resource_path('pdf/demo-logo.png'))));
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['default_classification' => 'non_accredited']);
        $contact = app(ManageCustomers::class)->saveContact($actor, Customer::findOrFail($this->data['customer_id']), null, [
            'name' => 'Contato de demonstração', 'email' => 'comercial@example.test',
            'phones' => [['country' => 'BR', 'number' => '27999998888']],
        ]);
        $this->data['customer_contact_id'] = $contact->id;
        $this->data['items'][0] = [
            'description' => 'Serviço de calibração de manômetro de 0 a 10 bar | TAG: MAN-01, MAN-02',
            'quantity' => '2', 'discount' => '0.00', 'unit_price' => '60.00', 'technical_instructions' => 'CALIBRAÇÃO ANUAL',
        ] + $this->data['items'][0];
        $this->data = [
            'technical_scope' => 'a) A calibração será realizada por comparação, de acordo com o procedimento de cada instrumento.

b) O laboratório emitirá um certificado para cada instrumento identificado.

c) Os pontos de medição serão registrados no certificado.

d) Serviços de ajuste dependem de autorização prévia.

e) Os instrumentos serão identificados pela respectiva TAG.',
            'freight_terms' => 'Frete FOB', 'billing_instructions' => 'FATURAMENTO CONFORME ORDEM DE COMPRA',
            'purchase_order_reference' => 'OC-123', 'notes' => 'SERVIÇOS REALIZADOS NO LABORATÓRIO DE DEMONSTRAÇÃO.',
        ] + $this->data;
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $this->captureCase($case, 'proposta');
        $page = Livewire::withQueryParams(['aba' => 'proposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('PROPOSTA Nº 14757')->assertSee('Editar proposta')->assertSee('Gerar proposta')->assertSee('R$ 120,00')
            ->assertSee('Contato de demonstração')->assertSee('comercial@example.test')
            ->assertSee('Não acreditado')->assertSee('OC-123')->assertSee('Frete FOB')
            ->assertSee('data:image/png;base64,', false)->assertSee('A necessidade de manutenção')
            ->assertDontSee('Prévia PDF')->assertDontSee('Visualizar PDF');
        $this->assertSame(0, DocumentNumber::count());
        $page->callAction('issue')->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame('awaiting_approval', $proposal->refresh()->currentRevision->status);
        $this->assertSame(1, DocumentNumber::count());
        Livewire::withQueryParams(['aba' => 'proposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertDontSee('Gerar proposta')->assertSee('Editar para revisão')->assertSee('R$ 120,00');
    }

    public function test_case_proposal_sheet_paginates_without_generating_a_document(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        $line = $this->data['items'][0];
        $this->data['items'] = array_map(fn ($i) => ['description' => 'Calibração do item '.$i] + $line, range(1, 13));
        app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $case = ServiceCase::sole();
        $this->captureCase($case, 'proposta-longa');
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta')
            ->assertOk()->assertSee('Calibração do item 13')->assertSee('Desconto: R$ 100,00')->assertSee('R$ 41.730,00');
        $this->activate($this->member);
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_case_proposal_sheet_keeps_long_text_and_escapes_user_input(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        $this->data['items'][0]['description'] = str_repeat('Item para conferência da descrição. ', 170).'Fim do item';
        $this->data['technical_scope'] = str_repeat("Verificar cada instrumento.\n", 100).'Fim do escopo';
        $this->data['notes'] = '<b>Texto do cliente</b>';
        app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $case = ServiceCase::sole();
        $this->captureCase($case, 'proposta-textos');
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta')
            ->assertOk()->assertSee('Fim do item')->assertSee('Fim do escopo')->assertSee('<b>Texto do cliente</b>')
            ->assertDontSee('<b>Texto do cliente</b>', false);
    }

    public function test_case_direct_proposal_receipt_and_ui(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        Livewire::test(CreateProposal::class)->assertStatus(200);
        $proposal = app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $case = ServiceCase::sole();
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'recebimento')->assertSee('Iniciar recebimento');
        app(StartCaseReceipt::class)->execute($this->member->user, $case->id);
        $this->assertSame('linked', $case->refresh()->customerRequest->status->value);
        $this->assertSame(1, ServiceCase::count());
        $this->assertSame(0, WorkOrder::count());
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ProposalsManage, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($other->user, ['initial_counter' => 14757, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->assertFalse($other->user->can('view', $case));
        $this->assertNull(ServiceCase::find($case->id));
        $this->actingAs($other->user)->get('/app/'.$other->tenant->slug.'/atendimentos/'.$case->id.'?aba=os')
            ->assertNotFound()->assertDontSee('Voltar aos atendimentos')->assertDontSee('FM-COM-002');
    }

    public function test_case_direct_proposal_replay_and_new_period(): void
    {
        $this->roleFor($this->member, PermissionKey::NumberingManage);
        $actor = $this->member->user;
        app(TransitionCases::class)->execute($actor, ['initial_counter' => 101, 'year_format' => 'yyyy', 'reset_annually' => true, 'padding' => 1], true);
        $this->data['valid_until'] = now()->addYears(2)->toDateString();
        $first = app(SaveProposalDraft::class)->execute($actor, $this->data);
        $this->assertSame($first->id, app(SaveProposalDraft::class)->execute($actor, $this->data)->id);
        $this->assertSame(0, CustomerRequest::count());
        $number = ServiceCase::sole()->display_number;
        $this->travel(1)->years();
        $this->submittedRequest();
        $this->assertSame(2, ServiceCase::count());
        $this->assertNotSame($number, ServiceCase::latest('id')->first()->display_number);
        $this->assertSame($number, $this->issue($first)->number->display_number);
    }

    public function test_case_identified_gauge_keeps_the_accepted_plan_while_price_is_pending(): void
    {
        $this->requireAcceptance();
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($actor, ['initial_counter' => 14756, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $asset = $this->equipment('RBC-TESTE');
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['default_classification' => 'accredited']);
        $this->data['items'][0] = ['quantity' => 1, 'asset_id' => $asset->id, 'description' => 'Calibração RBC', 'technical_instructions' => 'Conferir escala'] + $this->data['items'][0];
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $this->assertDenied(fn () => app(SaveDirectWorkOrder::class)->execute($actor, []));
        $input = ['customer_id' => $case->customer_id] + $proposal->currentRevision->formData();
        $input['items'][0]['unit_price'] = '231.99';
        app(EditCase::class)->commercial($actor, $case->id, $case->version, $proposal->current_revision_id, $input);
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $this->assertSame('231.99', $case->refresh()->commercial_changes['data']['items'][0]['unit_price']);
        $this->assertSame('165.50', $order->latestCommercialAcceptance->proposalRevision->items->sole()->unit_price);
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id)
            ->assertOk()->assertSee('aba=os')->assertDontSee('Ver OS em rascunho')->assertSee('aba=proposta')->assertDontSee('Ver proposta');
        $this->get('/app/'.$this->member->tenant->slug.'/work-orders/'.$order->id.'/edit')
            ->assertOk()->assertSee('Editar atendimento #14756')->assertSee('case-areas')->assertSee('Documentos');
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $html = view('pdf.work-order-v1', ['snapshot' => $order->releasedRevision->snapshot])->render();
        foreach (['14756', 'Calibração RBC', 'Acreditado', 'RBC-TESTE', 'Conferir escala'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertDoesNotMatchRegularExpression('/R\$|165[.,]50|231[.,]99/', $html);
        Livewire::test(ListServiceCases::class)->searchTable('RBC-TESTE')->assertCountTableRecords(1)->assertCanSeeTableRecords([$case]);
    }

    public function test_case_traceable_pair_preserves_individual_custody_and_execution(): void
    {
        $this->requireAcceptance();
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($actor, ['initial_counter' => 14744, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Paquímetro fictício', 'active' => true, 'fields' => []]);
        $service = Service::factory()->create(['name' => 'Calibração rastreável', 'active' => true, 'execution_modes' => 'laboratory', 'default_classification' => 'non_accredited']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data['items'] = [['asset_type_id' => $type->id, 'service_id' => $service->id, 'quantity' => 2, 'unit_price' => '60.00', 'planned_mode' => 'laboratory', 'description' => 'Dois paquímetros']];
        $this->data['technical_scope'] = 'Calibração rastreável';
        $request = $this->submittedRequest();
        $assets = [$this->equipment('PAQ-01'), $this->equipment('PAQ-02')];
        foreach ($assets as $asset) {
            $this->movement($request, $asset);
        }
        $proposal = $this->issue(app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data));
        $this->assertSame('120.00', $proposal->currentRevision->grand_total);
        $this->assertSame('14744', $proposal->number->display_number);
        $this->assertSame(0, WorkOrder::count());
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $this->assertSame(2, $order->custodyEvents()->count());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $line = $order->releasedRevision->items->sole();
        $this->assertSame('non_accredited', $line->classification_hint);
        foreach ($assets as $asset) {
            $item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                'mode' => 'laboratory', 'location_kind' => 'own_laboratory', 'service_id' => $service->id, 'quantity' => '1', 'status' => 'performed',
                'performed_on' => '2026-01-03', 'asset_id' => $asset->id, 'technical' => ['results' => 'Valor fictício'],
            ]);
            $this->assertSame($asset->id, $item->asset_id);
            $this->assertSame($line->id, $item->planned_item_id);
        }
        $this->assertSame(2, $line->executionItems()->count());
        $case = ServiceCase::sole();
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'recebimento')->assertSee('PAQ-01')->assertSee('PAQ-02');
    }

    public function test_case_atlas_demo_excludes_direct_orders_and_keeps_the_history(): void
    {
        config(['ui.preview_enabled' => true]);
        $this->enableCases();
        $this->member->tenant->refresh();
        $actor = $this->member->user;
        $direct = app(SaveDirectWorkOrder::class)->execute($actor, [
            'customer_id' => $this->data['customer_id'], 'registration_key' => (string) Str::uuid(),
            'direct_reason' => 'OS direta de demonstração', 'items' => [],
        ]);
        $legacy = ServiceCase::sole();
        $this->requireAcceptance();
        $this->assertTrue(ServiceCaseResource::getEloquentQuery()->whereKey($legacy)->exists());

        $this->member->tenant->update(['slug' => 'ui-preview-atlas']);
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $proposal = app(SaveProposalDraft::class)->execute($actor, $this->data);
        $this->approve($this->issue($proposal));
        $approved = ServiceCase::whereProposalId($proposal->id)->sole();
        $request = $this->submittedRequest();
        $pending = ServiceCase::whereCustomerRequestId($request->id)->sole();
        Livewire::test(ListServiceCases::class)->assertCanSeeTableRecords([$approved, $pending])
            ->assertCanNotSeeTableRecords([$legacy])->assertCountTableRecords(2)
            ->searchTable($legacy->display_number)->assertCountTableRecords(0);
        $this->assertNull(ServiceCaseResource::forSource($direct));
        $this->assertSame($direct->id, $legacy->fresh()->work_order_id);
        $this->assertSame(2, WorkOrder::count());
        config(['ui.preview_enabled' => false]);
        $this->assertTrue(ServiceCaseResource::getEloquentQuery()->whereKey($legacy)->exists());
    }

    public function test_case_direct_order_replay_and_legacy_menu_return_keep_the_identity(): void
    {
        $this->enableCases();
        $actor = $this->member->user;
        $save = app(SaveDirectWorkOrder::class);
        $input = ['customer_id' => $this->data['customer_id'], 'registration_key' => (string) Str::uuid(), 'items' => []];
        $this->invalid(fn () => $save->execute($actor, $input), 'direct_reason');
        $this->assertSame(0, ServiceCase::count());
        $input['direct_reason'] = 'Atendimento local autorizado';
        $order = $save->execute($actor, $input);
        $this->assertSame($order->id, $save->execute($actor, $input)->id);
        $this->assertSame('14757', ServiceCase::sole()->display_number);
        $this->assertSame(0, CustomerRequest::count() + Proposal::count() + DocumentNumber::count());
        config(['ui.service_cases' => false]);
        $this->assertFalse($actor->can('viewAny', ServiceCase::class));
        $this->assertTrue($actor->can('view', $order));
        $input['registration_key'] = (string) Str::uuid();
        $second = $save->execute($actor, $input);
        $this->assertSame('14758', ServiceCase::whereWorkOrderId($second->id)->sole()->display_number);
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Invalid operation accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    private function decisionData(string $decision = 'approved'): array
    {
        return ['decision' => $decision, 'decided_at' => now($this->member->tenant->timezone)->format('Y-m-d H:i:s'), 'method' => 'email', 'authorized_by_name' => 'Cliente fictício', 'reference' => 'CT03-ACEITE'];
    }

    private function issue(Proposal $proposal): Proposal
    {
        app(IssueProposalRevision::class)->execute($this->member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());

        return $proposal->refresh();
    }

    private function approve(Proposal $proposal, ?array $data = null, ?UploadedFile $evidence = null): ProposalDecision
    {
        $revision = $proposal->currentRevision;

        return app(RecordProposalDecision::class)->execute($this->member->user, $proposal, $revision->id, $revision->content_hash, $data ?? $this->decisionData(), $evidence);
    }

    private function revise(Proposal $proposal, array $changes, array $terms = []): Proposal
    {
        app(CreateProposalRevision::class)->execute($this->member->user, $proposal, $proposal->current_revision_id, 'Alteração fictícia da proposta');
        $proposal->refresh();
        $input = array_replace($proposal->draftData(), $terms);
        $input['items'][0] = array_replace($input['items'][0], $changes);

        return $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, $input, $proposal, $proposal->fingerprint()));
    }

    private function requireAcceptance(): void
    {
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::WorkOrdersClose);
        app(UpdateCompanySettings::class)->execute($this->member->user, ['legal_name' => $this->member->tenant->legal_name, 'timezone' => $this->member->tenant->timezone, 'requires_approved_proposal' => true]);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
    }

    private function equipment(string $tag): Asset
    {
        return app(SaveAsset::class)->execute($this->member->user, null, ['customer_id' => $this->data['customer_id'], 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active', 'tag' => $tag]);
    }

    private function movement(CustomerRequest|WorkOrder $source, Asset $asset, AssetCustodyEventType $event = AssetCustodyEventType::Received): AssetCustodyEvent
    {
        return app(RecordAssetCustody::class)->execute($this->member->user, $source, (string) Str::uuid(), $event, [
            'asset_ids' => [$asset->id], 'occurred_at' => '2026-01-02 15:00:00', 'condition_notes' => 'Condição registrada',
        ])->sole();
    }

    public function test_revision_creation_survives_a_failure_to_open_the_editor(): void
    {
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $proposal = $this->issue($this->proposalFromRequest());

        Exceptions::fake();
        DB::connection()->beforeExecuting(function (string $sql) {
            if (str_contains($sql, 'customer_request_conversions') && str_contains($sql, 'link_type')) {
                throw new \RuntimeException('Simulated read failure');
            }
        });

        Livewire::test(ViewProposal::class, ['record' => $proposal->id])
            ->callAction('newRevision', ['reason' => 'Rever os prazos'])
            ->assertHasNoActionErrors()->assertNoRedirect()
            ->assertNotified(Notification::make()->danger()->persistent()
                ->title('Não foi possível abrir o rascunho')
                ->body('A revisão foi criada. Tente abri-la novamente em Editar rascunho.'))
            ->assertActionHidden('newRevision')->assertActionVisible('edit');
        $this->assertSame('Rever os prazos', $proposal->draftRevision()->sole()->change_reason);
    }

    public function test_receipt_policy_blocks_direct_routes_and_linking_but_keeps_legacy_returns(): void
    {
        $actor = $this->member->user;
        $input = ['customer_id' => $this->data['customer_id'], 'direct_reason' => 'Legado', 'items' => []];
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $input);
        $asset = $this->equipment('ANTIGO');
        $this->movement($order, $asset);
        $this->requireAcceptance();
        $proposal = $this->proposalFromRequest();
        $this->assertDenied(fn () => app(SaveDirectWorkOrder::class)->execute($actor, $input));
        $this->assertDenied(fn () => WorkOrder::create($input + ['created_by_membership_id' => $this->member->id]));
        $this->assertDenied(fn () => app(LinkProposalDraft::class)->execute($actor, $proposal, $order->id));
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []), 'revision');
        Livewire::test(ListWorkOrders::class)->assertDontSee('Nova OS');
        Livewire::test(ListAssetCustodyEvents::class)->assertActionHidden('newOrder')->assertSee('ANTIGO');
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertActionHidden('linkDraft')->call('mountAction', 'linkDraft')->assertSet('mountedActions', []);
        Livewire::test(CreateWorkOrder::class)->assertForbidden();
        $this->get("/app/{$this->member->tenant->slug}/work-orders/create")->assertForbidden();
        $this->activate($this->member);
        $this->movement($order, $asset, AssetCustodyEventType::Returned);
        $this->assertNull($order->refresh()->source_proposal_id);
        $this->assertSame(1, WorkOrder::count());
    }

    public function test_receipt_policy_joins_original_events_on_first_acceptance_and_requires_each_return(): void
    {
        $this->enableIntegrationsWithoutOutboundCalls();
        $this->requireAcceptance();
        $actor = $this->member->user;
        $manager = app(ManageCustomerRequests::class);
        $request = $manager->save($actor, ['customer_id' => $this->data['customer_id'], 'items' => [['description' => 'Lote', 'quantity' => 2]]]);
        $a = $this->equipment('ENTRADA-A');
        $b = $this->equipment('ENTRADA-B');
        $key = (string) Str::uuid();
        $data = ['asset_ids' => [$a->id, $b->id], 'occurred_at' => '2026-01-02 13:00:00'];
        $events = app(RecordAssetCustody::class)->execute($actor, $request, $key, AssetCustodyEventType::Received, $data, UploadedFile::fake()->image('lote.png'));
        $file = $events->first()->evidence;
        $manager->submit($actor, $request, 1);
        $this->data['items'][0]['quantity'] = '2';
        $proposal = $this->issue(app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data));
        $this->assertSame(0, WorkOrder::count() + DocumentNumber::where('document_type', 'work_order')->count());
        $this->assertSame(2, AssetCustodyEvent::count());
        $answer = $this->decisionData();
        $this->assertSame($this->approve($proposal, $answer)->id, $this->approve($proposal, $answer)->id);
        $order = WorkOrder::sole();
        $this->assertSame('draft', $order->operational_status->value);
        $this->assertNull($order->document_number_id);
        $this->assertEqualsCanonicalizing($events->pluck('id')->all(), $order->custodyEvents()->pluck('id')->all());
        $this->assertSame([$file->id], $order->custodyEvents()->pluck('evidence_file_id')->unique()->all());
        $this->assertSame(2, AssetCustodyEvent::whereNull('work_order_id')->count());
        $this->assertSame($file->id, app(PrivateFiles::class)->read($actor, $file->identifier)[0]->id);
        $this->invalid(fn () => $this->movement($order, $a), 'asset_ids');
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $revision = $order->current_released_revision_id;
        app(RecordFinalDisposition::class)->execute($actor, $order, $revision, 'planning', $order->releasedRevision->items()->sole()->id, [
            'disposition' => 'waived', 'expected_remaining' => '2', 'quantity' => '2', 'reason' => 'Dispensa fictícia',
            'authorized_by_name' => 'Cliente', 'occurred_at' => '2026-01-02 14:00:00', 'method' => 'email', 'reference' => 'DEV-017',
        ]);
        $this->movement($order, $a, AssetCustodyEventType::ConditionChecked);
        $this->movement($order, $a, AssetCustodyEventType::Returned);
        $this->invalid(fn () => app(CompleteWorkOrder::class)->execute($actor, $order, $revision, 'Pendente'), 'reason');
        Livewire::withQueryParams(['filters' => ['work_order_id' => ['value' => $order->id]]])->test(ListAssetCustodyEvents::class)
            ->assertCountTableRecords(2)->assertSee('Devolvido')->assertSee('Recebido')->assertSee($order->number->display_number)
            ->callAction(TestAction::make('returned')->table($events->last()), ['occurred_at' => '2026-01-03 10:00:00'])->assertHasNoActionErrors();
        $this->assertSame(2, $request->custodyEvents()->latestPerAssetAndOrder()->where('event_type', 'returned')->count());
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertSee('lote.png')->assertSee('Devolvido')->assertActionHidden('receive');
        $this->assertSame('completed', app(CompleteWorkOrder::class)->execute($actor, $order, $revision, 'Tudo devolvido')->operational_status->value);
    }

    public function test_receipt_policy_legacy_link_stays_intact_and_out_of_scope_assets_remain_returnable(): void
    {
        $this->requireAcceptance();
        $actor = $this->member->user;
        $a = $this->equipment('ANTES');
        $b = $this->equipment('DEPOIS');
        $extra = $this->equipment('EXTRA');
        $additional = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'compatibility_mode' => 'all']);
        $line = array_replace($this->data['items'][0], ['quantity' => '1', 'discount' => '0']);
        $this->data['items'] = [
            ['asset_id' => $a->id] + $line,
            ['asset_id' => $b->id] + $line,
            ['asset_id' => $b->id, 'service_id' => $additional->id] + $line,
        ];
        $proposal = $this->issue($this->proposalFromRequest());
        $original = $proposal->currentRevision->getAttributes();
        // Simulate the legacy relationship on this transaction's fictitious records only.
        $request = CustomerRequest::sole();
        DB::table('customer_requests')->where('id', $request->id)->update(['status' => 'linked']);
        DB::table('customer_request_conversions')->where('customer_request_id', $request->id)->update(['link_type' => 'receipt']);
        $request->refresh();
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertActionDoesNotExist('startReceipt')->assertActionVisible('openRequest');
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertSee('Vinculada à proposta');
        $this->assertFalse($proposal->customerRequests()->exists());
        $this->assertFalse($actor->can('convert', $request));
        $this->assertSame($original, $proposal->refresh()->currentRevision->getAttributes());
        foreach ([$a, $b, $extra] as $asset) {
            $this->movement($request, $asset);
        }
        $this->movement($request, $a, AssetCustodyEventType::Returned);
        $this->assertSame(0, WorkOrder::count());
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $this->assertSame(3, $order->custodyEvents()->latestPerAssetAndOrder()->count());
        $this->assertSame(1, $order->custodyEvents()->latestPerAssetAndOrder()->where('event_type', 'returned')->count());
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $b->id], $order->initialRevision->items()->pluck('asset_id')->all());
        $this->assertSame(0, $order->executionItems()->count());
        $this->movement($order, $extra, AssetCustodyEventType::Returned);
        $this->assertSame(5, $request->custodyEvents()->count());
    }

    public function test_receipt_policy_refusal_and_expiry_keep_open_events_without_order(): void
    {
        $this->requireAcceptance();
        $actor = $this->member->user;
        $asset = $this->equipment('DEVOLVER');
        foreach (['rejected', 'expired'] as $scenario) {
            $request = app(ManageCustomerRequests::class)->save($actor, ['customer_id' => $this->data['customer_id'], 'items' => [['description' => 'Teste', 'quantity' => 1]]]);
            app(ManageCustomerRequests::class)->submit($actor, $request, 1);
            $proposal = $this->issue(app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data));
            $before = $request->refresh()->getAttributes();
            $this->movement($request, $asset);
            if ($scenario === 'expired') {
                $this->travel(31)->days();
            } else {
                $this->approve($proposal, $this->decisionData('rejected'));
            }
            $this->assertFalse($actor->can('receive', $request));
            $this->assertSame($before, $request->refresh()->getAttributes());
            $this->assertSame(AssetCustodyEventType::Received, $request->custodyEvents()->sole()->event_type);
            $this->movement($request, $asset, AssetCustodyEventType::Returned);
            $this->assertSame(AssetCustodyEventType::Returned, $request->custodyEvents()->latestPerAssetAndOrder()->sole()->event_type);
        }
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_only_commercial_acceptance_generates_the_order_for_a_converted_request(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert);
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, [
            'customer_id' => $this->data['customer_id'],
            'items' => [['quantity' => 20, 'description' => 'Lote com indicação instável']],
        ]);
        $requests->submit($actor, $request, 1);
        $proposal = app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data);
        $this->assertNull($proposal->document_number_id);
        $proposal = $this->issue($proposal);
        $this->assertSame(0, WorkOrder::count());
        $data = $this->decisionData();
        $decision = $this->approve($proposal, $data);
        $this->assertSame($decision->id, $this->approve($proposal, $data)->id);
        $order = WorkOrder::sole();
        $this->assertSame($proposal->id, $order->source_proposal_id);
        $this->assertNull($order->customer_request);
        $this->assertNull($order->document_number_id);
        $this->assertSame('Lote com indicação instável', $request->refresh()->items->sole()->description);
    }

    public function test_policy_receipt_before_approval_draft_reuse_price_only_and_operational_revision(): void
    {
        $actor = $this->member->user;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, [
            'customer_id' => $this->data['customer_id'], 'direct_reason' => 'Recebimento antes da autorização', 'customer_request' => 'Solicitação fictícia para calibração',
            'scope' => 'Recebimento preliminar', 'coordinator_membership_id' => $this->member->id, 'items' => [],
        ]);
        $asset = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $order->customer_id, 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active']);
        app(RecordAssetCustody::class)->execute($actor, $order, (string) Str::uuid(), AssetCustodyEventType::Received, ['asset_ids' => [$asset->id], 'occurred_at' => '2025-01-03 09:00:00']);
        $this->assertSame(1, $order->custodyEvents()->count());

        $proposal = $this->issue($this->proposalFromRequest());
        app(LinkProposalDraft::class)->execute($actor, $proposal, $order->id);
        app(UpdateCompanySettings::class)->execute($actor, ['legal_name' => $this->member->tenant->legal_name, 'timezone' => $this->member->tenant->timezone, 'requires_approved_proposal' => true]);
        $this->assertTrue(app(CommercialPolicy::class)->requiresApprovedProposal());

        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order->refresh(), $order->fingerprint(), []), 'revision');
        $data = $this->decisionData();
        $first = $this->approve($proposal, $data);
        $this->assertSame($first->id, $this->approve($proposal, $data)->id);
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame($order->id, $proposal->refresh()->workOrder->id);
        $order->refresh();
        $this->assertSame('proposal', $order->origin);
        $this->assertSame('draft', $order->operational_status->value);
        $this->assertSame($first->proposal_revision_id, $order->source_proposal_revision_id);
        $this->assertSame(1, $order->custodyEvents()->count());
        $this->assertSame('Solicitação fictícia para calibração', $order->customer_request);
        $this->assertSame('20.000', $order->initialRevision->items()->sole()->quantity);
        $this->assertNotNull($order->initialRevision->items()->sole()->source_proposal_item_id);
        $this->assertStringNotContainsString('165.50', json_encode($order->planningData()));
        $open = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $this->assertSame('open', $open->operational_status->value);
        $this->assertSame('proposal_acceptance', $open->releasedRevision->authorizations()->sole()->kind);
        $this->assertNotSame($proposal->number->id, $open->number->id);
        $originalRevision = $open->current_released_revision_id;
        $numberId = $open->document_number_id;
        $source = $open->source_proposal_revision_id;

        $proposal = $this->revise($proposal, ['unit_price' => '170.00']);
        $second = $this->approve($proposal);
        $open->refresh();
        $this->assertSame(1, WorkOrder::count());
        $this->assertNull($open->draftRevision);
        $this->assertSame($originalRevision, $open->latestCommercialAcceptance->latestApplication->work_order_revision_id);
        $this->assertFalse($open->latestCommercialAcceptance->planning_changed);
        $this->assertNotSame($first->id, $second->id);

        $proposal = $this->revise($proposal, ['quantity' => '21']);
        $third = $this->approve($proposal);
        $open->refresh();
        $draft = $open->draftRevision;
        $this->assertNotNull($draft);
        $this->assertSame($originalRevision, $open->current_released_revision_id);
        $this->assertSame('20.000', $open->releasedRevision->items()->sole()->quantity);
        $this->assertSame('21.000', $draft->items()->sole()->quantity);
        $this->assertSame($third->id, $open->latestCommercialAcceptance->proposal_decision_id);
        $released = app(ReleaseWorkOrderRevision::class)->execute($actor, $open, $draft->id, $draft->fingerprint(), []);
        $this->assertSame($released->id, $open->refresh()->current_released_revision_id);
        $this->assertSame($source, $open->source_proposal_revision_id);
        $this->assertSame($numberId, $open->document_number_id);
        $this->assertSame(3, $open->commercialAcceptances()->count());
        $this->assertSame(1, WorkOrder::count());
    }

    public function test_acceptance_creates_one_draft_with_evidence_rejection_has_no_order_and_operators_cannot_read_price(): void
    {
        $proposal = $this->issue($this->proposalFromRequest());
        $data = $this->decisionData();
        unset($data['reference']);
        $this->invalid(fn () => $this->approve($proposal, $data), 'reference');
        $evidence = UploadedFile::fake()->createWithContent('pedido-ficticio.pdf', $this->bytes);
        $decision = $this->approve($proposal, $data, $evidence);
        $this->assertNotNull($decision->evidence_file_id);
        $this->assertSame($decision->id, $this->approve($proposal, $data, $evidence)->id);
        $order = $proposal->refresh()->workOrder;
        $this->assertSame('draft', $order->operational_status->value);
        $this->assertNull($order->document_number_id);
        $this->assertNull($order->coordinator_membership_id);
        $this->assertSame(1, WorkOrder::count());
        $this->invalid(fn () => $this->approve($proposal, $this->decisionData('rejected')), 'decision');

        $rejected = $this->issue($this->proposalFromRequest());
        $this->approve($rejected, $this->decisionData('rejected'));
        $this->assertSame('rejected', $rejected->refresh()->currentRevision->status);
        $this->assertNull($rejected->workOrder);
        $this->assertSame(1, WorkOrder::count());

        $operator = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($operator);
        $this->roleFor($operator, PermissionKey::WorkOrdersManage, PermissionKey::CustodyRecord);
        $this->assertTrue($operator->user->can('view', $order));
        $this->assertFalse($operator->user->can('view', $proposal));
        $this->assertFalse($operator->user->can('download', $decision->evidence));
        $this->assertDenied(fn () => app(RecordProposalDecision::class)->execute($operator->user, $rejected, $rejected->current_revision_id, $rejected->currentRevision->content_hash, $this->decisionData()));

        $acceptanceId = $order->latestCommercialAcceptance->id;
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRevise);
        $this->assertFalse($foreign->user->can('view', $proposal));
        $this->assertFalse($foreign->user->can('download', $decision->evidence));
        $this->assertDenied(fn () => app(RecordProposalDecision::class)->execute($foreign->user, $proposal, $decision->proposal_revision_id, $decision->content_hash, $data));
        $this->assertDenied(fn () => app(LinkProposalDraft::class)->execute($foreign->user, $proposal, $order->id));
        $this->assertDenied(fn () => app(ApplyCommercialAcceptance::class)->execute($foreign->user, $order, $acceptanceId));
    }

    public function test_commercial_acceptance_preserves_pending_planning_for_authorized_coordinator(): void
    {
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($this->member->user, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($this->member->user, $order, $order->fingerprint(), []);
        $proposal = $this->revise($proposal, ['quantity' => '22']);
        $commercial = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($commercial);
        $this->roleFor($commercial, PermissionKey::ProposalsRecordDecision);
        $decision = app(RecordProposalDecision::class)->execute($commercial->user, $proposal, $proposal->current_revision_id, $proposal->currentRevision->content_hash, $this->decisionData());
        $order->refresh();
        $acceptance = $order->latestCommercialAcceptance;
        $this->assertSame($decision->id, $acceptance->proposal_decision_id);
        $this->assertNull($acceptance->latestApplication);
        $this->assertNull($order->draftRevision);
        $this->assertDenied(fn () => app(ApplyCommercialAcceptance::class)->execute($commercial->user, $order, $acceptance->id));
        $this->activate($this->member);
        $draft = app(ApplyCommercialAcceptance::class)->execute($this->member->user, $order, $acceptance->id);
        $this->assertSame('22.000', $draft->items()->sole()->quantity);
        $this->assertSame('20.000', $order->releasedRevision->items()->sole()->quantity);
        $this->assertSame($draft->id, app(ApplyCommercialAcceptance::class)->execute($this->member->user, $order, $acceptance->id)->id);
    }

    public function test_expired_acceptance_remains_unrecorded_and_does_not_create_order(): void
    {
        $this->data['valid_until'] = $this->data['issue_date'];
        $proposal = $this->issue($this->proposalFromRequest());
        $data = $this->decisionData();
        $this->travel(2)->days();
        try {
            $this->invalid(fn () => $this->approve($proposal, $data), 'decided_at');
            $this->assertSame(0, ProposalDecision::count());
            $this->assertSame(0, WorkOrder::count());
            $this->assertSame('expired', $proposal->currentRevision->displayStatus());
        } finally {
            $this->travelBack();
        }
    }

    public function test_equipment_capacity_stays_in_original_line_while_requested_range_reaches_execution(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert);
        $type = AssetType::findOrFail($this->data['items'][0]['asset_type_id']);
        $type = app(SaveAssetType::class)->execute($actor, $type, [
            'active' => true, 'name' => $type->name, 'fields' => [['label' => 'Faixa de medição', 'type' => 'string', 'required' => true, 'show_in_customer_request' => true]],
        ], $type->current_version_id);
        $key = $type->currentVersion->schema['fields'][0]['key'];
        $item = ['service_id' => $this->data['items'][0]['service_id'], 'asset_type_id' => $type->id, 'asset_type_version_id' => $type->current_version_id, 'quantity' => 1];
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, ['customer_id' => $this->data['customer_id'], 'items' => [
            $item + ['equipment_data' => [$key => '0 a 200 bar'], 'notes' => 'Outro item'],
            $item + ['equipment_data' => [$key => '0 a 100 bar'], 'calibration_points' => 'Calibrar de 0 a 50 bar em 0, 25 e 50 bar.'],
        ]]);
        $requests->submit($actor, $request, 1);
        $convert = app(ConvertCustomerRequest::class);
        $lines = $convert->prepare($actor, $request->id)['items'];
        $data = array_replace($this->data, ['items' => [array_replace($lines[1], ['unit_price' => '125.00'])]]);
        $forged = $data;
        $forged['items'][0]['source_request_item_id'] = 999999999;
        $this->invalid(fn () => $convert->execute($actor, $request->id, $forged), 'items.0.service_id');
        $proposal = $this->issue($convert->execute($actor, $request->id, $data));
        $source = $request->items[1];
        $this->assertSame($source->id, $proposal->currentRevision->items->sole()->source_request_item_id);
        $this->assertStringNotContainsString('0 a 100 bar', json_encode($proposal->currentRevision->snapshot));
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $planned = $order->releasedRevision->items->sole();
        $this->assertSame($proposal->currentRevision->items->sole()->id, $planned->source_proposal_item_id);
        $this->assertSame('Pontos de calibração: Calibrar de 0 a 50 bar em 0, 25 e 50 bar.', $planned->technical_instructions);
        $revision = app(CreateProposalRevision::class)->execute($actor, $proposal, $proposal->current_revision_id, 'Rever o preço');
        $this->assertSame($source->id, $revision->items->sole()->source_request_item_id);
        $this->assertSame('0 a 100 bar', $source->fresh()->equipment_data[$key]);
        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tech->tenant);
        $page = Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $planned->id])->assertSee($planned->technical_instructions);
        $this->assertDoesNotMatchRegularExpression('/0 a 100 bar|Outro item|unit_price|equipment_data|125[.,]00/', json_encode([$page->html(), $page->snapshot, $page->effects]));
    }

    public function test_only_the_selected_approved_instructions_reach_the_technician_and_livewire(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert);
        $requests = app(ManageCustomerRequests::class);
        $item = ['service_id' => $this->data['items'][0]['service_id'], 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'quantity' => 1, 'description' => 'Calibração de manômetro'];
        $request = $requests->save($actor, [
            'customer_id' => $this->data['customer_id'],
            'items' => [$item + ['tag' => 'MAN-001', 'measurement_range' => '0 a 100 bar', 'calibration_points' => '20, 40, 60, 80 e 100 bar',
                'execution_location' => 'Embarcação X', 'notes' => 'Realizar calibração antes de qualquer ajuste'], $item + ['tag' => 'MAN-002']],
        ]);
        $requests->submit($actor, $request, 1);
        $converter = app(ConvertCustomerRequest::class);
        $data = $converter->prepare($actor, $request->id);
        $instructions = "Faixa: 0 a 100 bar\nTAG: MAN-001\nPontos de calibração: 20, 40, 60, 80 e 100 bar\nLocal: Embarcação X\nRealizar calibração antes de qualquer ajuste";
        $this->assertSame($instructions, $data['items'][0]['technical_instructions']);
        $this->assertNull($data['items'][0]['notes']);
        $data['items'][0] = array_replace($data['items'][0], ['unit_price' => '350.00', 'discount' => '50.00', 'notes' => 'COMERCIAL-PRIVADO']);
        $data['items'][1]['unit_price'] = '200.00';
        $data['items'][1]['technical_instructions'] .= ' complementar';
        $data = array_replace($this->data, ['items' => $data['items'], 'payment_terms' => 'PAGAMENTO-PRIVADO', 'billing_instructions' => 'FATURA-PRIVADA']);
        $proposal = $this->issue($converter->execute($actor, $request->id, $data));
        $this->assertSame('MAN-002', $request->refresh()->items[1]->tag);
        $this->assertSame($instructions, $proposal->currentRevision->snapshot['items'][0]['technical_instructions']);
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['items'][0]['technical_instructions'] = 'instrução forjada';
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        [$first, $second] = $order->releasedRevision->items;
        $this->assertSame($instructions, $first->planning_snapshot['technical_instructions']);
        $this->assertNull($first->notes);
        $this->assertSame('TAG: MAN-002 complementar', $second->technical_instructions);

        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        $this->assertFalse($tech->user->can('view', $proposal));
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tech->tenant);
        $page = Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $first->id])
            ->assertSee($instructions)->assertDontSee('MAN-002');
        $private = ['unit_price', 'discount', 'suggested_price', '350.00', '350,00', '50.00', '50,00', 'COMERCIAL-PRIVADO', 'PAGAMENTO-PRIVADO', 'FATURA-PRIVADA'];
        foreach ($private as $value) {
            $this->assertStringNotContainsString($value, json_encode([$order->releasedRevision->snapshot, $page->html(), $page->snapshot], JSON_THROW_ON_ERROR));
        }
        $page->set('data.planned_item_id', $second->id)->assertSee('MAN-002 complementar')->assertDontSee('MAN-001');
        foreach ($private as $value) {
            $this->assertStringNotContainsString($value, json_encode([$page->effects, $page->snapshot], JSON_THROW_ON_ERROR));
        }
        $page->set('data.planned_item_id', null)->assertDontSee('MAN-002')->assertDontSee('Instruções técnicas');

        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ExecutionsRecord);
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $first->id])->assertNotFound();
    }

    public function test_proposal_revisions_separate_manual_notes_and_require_release_for_new_instructions(): void
    {
        $actor = $this->member->user;
        $this->data['items'][0]['technical_instructions'] = 'Faixa de 0 a 100 bar';
        $this->data['items'][] = array_replace($this->data['items'][0], ['technical_instructions' => 'Pontos 1 e 2']);
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['items'][0]['notes'] = 'Reservar bancada A';
        $plan['items'][1]['notes'] = 'Reservar bancada B';
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $proposal = $this->revise($proposal, ['technical_instructions' => 'Faixa de 0 a 200 bar']);
        $this->approve($proposal);
        $this->assertSame(['Reservar bancada A', 'Reservar bancada B'], $order->refresh()->initialRevision->items->pluck('notes')->all());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $released = $order->releasedRevision;
        $original = $released->snapshot;
        $this->assertSame('Faixa de 0 a 200 bar', $original['items'][0]['technical_instructions']);
        $hash = $order->latestCommercialAcceptance->planning_hash;
        $proposal = $this->revise($proposal, ['unit_price' => '450.00', 'discount' => '0.00', 'notes' => 'Alteração comercial'], ['payment_terms' => '60 dias']);
        $this->approve($proposal);
        $this->assertSame($hash, $order->refresh()->latestCommercialAcceptance->planning_hash);
        $this->assertNull($order->draftRevision);
        $this->assertTrue(ProposalOperationalPlan::matches($released, $proposal->currentRevision));

        $proposal = $this->revise($proposal, ['technical_instructions' => 'Faixa de 0 a 200 bar. Pontos 50 e 100']);
        $this->approve($proposal);
        $draft = $order->refresh()->draftRevision;
        $this->assertNotSame($hash, $order->latestCommercialAcceptance->planning_hash);
        $this->assertFalse(ProposalOperationalPlan::matches($released, $proposal->currentRevision));
        $this->assertTrue(ProposalOperationalPlan::matches($draft, $proposal->currentRevision));
        $this->assertSame($released->id, $order->current_released_revision_id);
        $this->assertSame($original, $released->refresh()->snapshot);
        $diff = app(WorkOrderRevisionDiff::class)->compare($original, $draft->preview_snapshot);
        $this->assertSame('Instruções técnicas', $diff['items'][0]['changes'][0]['field']);
        $new = app(ReleaseWorkOrderRevision::class)->execute($actor, $order, $draft->id, $draft->fingerprint(), []);
        $this->assertSame(['Reservar bancada A', 'Reservar bancada B'], array_column($new->snapshot['items'], 'notes'));
        $this->assertSame(['Faixa de 0 a 200 bar. Pontos 50 e 100', 'Pontos 1 e 2'], array_column($new->snapshot['items'], 'technical_instructions'));
        $this->assertSame($original, $released->refresh()->snapshot);
    }

    public function test_ambiguous_manual_notes_keep_the_acceptance_pending_until_reviewed(): void
    {
        $actor = $this->member->user;
        $line = $this->data['items'][0];
        $order = app(SaveDirectWorkOrder::class)->execute($actor, [
            'customer_id' => $this->data['customer_id'], 'direct_reason' => 'Recebimento antecipado',
            'coordinator_membership_id' => $this->member->id, 'scope' => 'Calibração',
            'items' => [$line + ['notes' => 'Bancada reservada', 'technical_instructions' => 'Não autorizada']],
        ]);
        $this->assertNull($order->initialRevision->items->sole()->technical_instructions);
        $this->data['items'] = [$line + ['technical_instructions' => 'TAG A'], $line + ['technical_instructions' => 'TAG B']];
        $proposal = $this->issue($this->proposalFromRequest());
        app(LinkProposalDraft::class)->execute($actor, $proposal, $order->id);
        $this->approve($proposal);
        $acceptance = $order->refresh()->latestCommercialAcceptance;
        $this->assertNull($acceptance->latestApplication);
        $this->assertSame('Bancada reservada', $order->initialRevision->items->sole()->notes);
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []), 'revision');
        $this->invalid(fn () => app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id), 'acceptance');
        $plan = $order->planningData();
        $plan['notes'] = $plan['items'][0]['notes'];
        $plan['items'][0]['notes'] = null;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $applied = app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id);
        $this->assertSame('Bancada reservada', $applied->notes);
        $this->assertSame(['TAG A', 'TAG B'], $applied->items->pluck('technical_instructions')->all());
    }

    public function test_initial_release_rechecks_changed_responsibilities_and_manual_revision_inherits_them(): void
    {
        $actor = $this->member->user;
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $stale = $order->fingerprint();
        $terms = ['supplier_responsibilities' => 'Levar 2 cabos'];
        $proposal = $this->revise($proposal, [], $terms);
        $this->approve($proposal);
        $order->refresh();
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $stale, []), 'revision');
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $copy = app(ManageWorkOrderRevisions::class)->create($actor, $order, (string) Str::uuid(), 'Rever o prazo interno');
        $this->assertSame($terms, $copy->preview_snapshot['responsibilities']);
        $this->assertSame($terms, ProposalOperationalPlan::appliedResponsibilities($copy));
    }

    public function test_only_applied_responsibilities_reach_the_technician_and_revision_history(): void
    {
        $actor = $this->member->user;
        $this->data['supplier_responsibilities'] = "Levar bancada 180\nConferir a faixa 0 a 100 bar";
        $this->data['customer_responsibilities'] = 'Liberar portão 21';
        $this->data['payment_terms'] = 'PAGAMENTO-SIGILOSO';
        $this->data['billing_instructions'] = 'FATURAMENTO-SIGILOSO';
        $this->data['notes'] = 'NOTAS-SIGILOSAS';
        $this->data['items'][0]['notes'] = 'COMERCIAL-SIGILOSO';
        $this->data['items'][0]['unit_price'] = '98456.78';
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['responsibilities'] = ['customer_responsibilities' => 'Texto forjado'];
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $first = $order->releasedRevision;
        $original = $first->snapshot;
        $this->assertSame('Liberar portão 21', $original['responsibilities']['customer_responsibilities']);

        $proposal = $this->revise($proposal, ['unit_price' => '99777.01']);
        $this->approve($proposal);
        $this->assertFalse($order->refresh()->latestCommercialAcceptance->planning_changed);
        $this->assertNull($order->draftRevision);

        $proposal = $this->revise($proposal, [], ['supplier_responsibilities' => null, 'customer_responsibilities' => 'Abrir sala 42']);
        $commercial = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($commercial);
        $this->roleFor($commercial, PermissionKey::ProposalsRecordDecision);
        app(RecordProposalDecision::class)->execute($commercial->user, $proposal, $proposal->current_revision_id, $proposal->currentRevision->content_hash, $this->decisionData());
        $acceptance = $order->refresh()->latestCommercialAcceptance;
        $this->assertTrue($acceptance->planning_changed);
        $this->assertNull($acceptance->latestApplication);
        $this->assertFalse(ProposalOperationalPlan::matches($first, $proposal->currentRevision));

        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tech->tenant);
        $view = fn () => Livewire::test(ViewWorkOrder::class, ['record' => $order->id]);
        $history = fn ($id) => Livewire::test(WorkOrderRevisionPage::class, ['record' => $order->id, 'revision' => $id]);
        $private = function ($page) {
            $payload = json_encode([$page->html(), $page->snapshot, $page->effects], JSON_THROW_ON_ERROR);
            foreach (['98456.78', '98.456,78', '99777.01', '99.777,01', 'SIGILOS', 'unit_price', 'discount_total', 'payment_terms', 'grand_total', 'Texto forjado'] as $value) {
                $this->assertStringNotContainsString($value, $payload);
            }
        };
        $page = $view()->assertSee('Responsabilidades das partes')->assertSee('Levar bancada 180')->assertSee('Liberar portão 21')
            ->assertDontSee('Abrir sala 42')->assertDontSee('Consultar proposta');
        $private($page);
        $private($page->set('tab', 'planning')->assertSee('Conferir a faixa 0 a 100 bar')->assertDontSee('Abrir sala 42'));

        $this->activate($this->member);
        $draft = app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id);
        $this->assertSame(['customer_responsibilities' => 'Abrir sala 42'], $draft->preview_snapshot['responsibilities']);
        $this->assertTrue(ProposalOperationalPlan::matches($draft, $proposal->currentRevision));
        $this->activate($tech);
        $view()->assertSee('Liberar portão 21')->assertDontSee('Abrir sala 42');
        $private($history($draft->id)->set('tab', 'comparison')->assertSee('Liberar portão 21')->assertSee('Abrir sala 42'));

        $this->activate($this->member);
        $release = app(ReleaseWorkOrderRevision::class);
        $second = $release->execute($actor, $order, $draft->id, $draft->fingerprint(), []);
        $proposal = $this->revise($proposal, [], ['customer_responsibilities' => " \n\t"]);
        $this->approve($proposal);
        $draft = $order->refresh()->draftRevision;
        $this->assertTrue($order->latestCommercialAcceptance->planning_changed);
        $this->assertArrayNotHasKey('responsibilities', $draft->preview_snapshot);
        $this->activate($tech);
        $view()->assertSee('Abrir sala 42')->assertDontSee('Responsabilidades da empresa');
        $this->activate($this->member);
        $release->execute($actor, $order, $draft->id, $draft->fingerprint(), []);
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame($original, $first->refresh()->snapshot);
        $this->activate($tech);
        $private($view()->assertDontSee('Responsabilidades das partes')->assertDontSee('Abrir sala 42'));
        $private($history($first->id)->assertSee('Levar bancada 180')->assertDontSee('Abrir sala 42'));
        $private($history($second->id)->assertSee('Abrir sala 42')->assertDontSee('Liberar portão 21'));
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ExecutionsRecord);
        $this->actingAs($other->user);
        Filament::setTenant($other->tenant);
        $view()->assertNotFound();
        $history($first->id)->assertNotFound();
    }

    public function test_legacy_commercial_pdf_keeps_hidden_text_out_of_the_order_and_requires_review_on_copy(): void
    {
        $actor = $this->member->user;
        $proposal = $this->proposalFromRequest();
        $draft = $proposal->draftRevision;
        // Reproduce an old commercial document with hidden text before freezing the fixture.
        $draft->update(['supplier_responsibilities' => 'TEXTO-OCULTO']);
        $numbers = app(DocumentNumberAllocator::class);
        $number = $numbers->reserveForProposal($actor, $proposal);
        $snapshot = app(ProposalSnapshot::class)->capture($draft, $number);
        $this->view('pdf.proposal-v2', ['snapshot' => $snapshot, 'logo' => null])->assertDontSee('TEXTO-OCULTO');
        app(PrivateFiles::class)->storeProposalPdf($actor, $draft, $this->bytes, function ($locked, $file) use ($actor, $proposal, $snapshot, $numbers, $number) {
            $assigned = $numbers->assignToProposal($actor, $proposal, $number);
            ProposalRevision::query()->whereKey($locked->id)->formalize($file, $snapshot, ProposalSnapshot::hash($snapshot), $this->member->id);
            Proposal::query()->whereKey($proposal->id)->adoptRevision($locked->refresh(), $assigned, null);
        });
        $decision = $this->approve($proposal->refresh());
        $order = $proposal->refresh()->workOrder;
        $this->assertSame([], ProposalOperationalPlan::appliedResponsibilities($order->initialRevision));
        $this->assertArrayNotHasKey('responsibilities', ProposalOperationalPlan::from($proposal->currentRevision));
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $order->id])->assertDontSee('Responsabilidades das partes')->assertDontSee('TEXTO-OCULTO');
        $copy = app(CreateProposalRevision::class)->execute($actor, $proposal, $draft->id, 'Conferir dados legados');
        $this->assertSame('TEXTO-OCULTO', $copy->supplier_responsibilities);
        $this->assertNotNull($copy->responsibilityWarning());
        $issuer = app(IssueProposalRevision::class);
        $this->invalid(fn () => $issuer->preview($actor, $proposal, $copy->id), 'revision');
        $this->invalid(fn () => $issuer->execute($actor, $proposal, $copy->id, $copy->fingerprint()), 'revision');
        $this->assertSame('commercial', $draft->refresh()->model_type->value);
        $this->assertSame(ProposalSnapshot::hash($snapshot), $draft->content_hash);
        $this->assertSame($decision->id, $draft->decision->id);
        $this->assertSame($decision->pdf_sha256, $draft->pdfFile->sha256);
    }

    public function test_legacy_templates_hashes_and_commercial_notes_are_preserved_without_reclassification(): void
    {
        $this->assertSame('c9eba41621edab17f3b888eadf652c5af117f917bfb7bea408b5f51695623506', ProposalSnapshot::templateChecksum('pdf.proposal-technical-v1'));
        $this->assertSame('6720646d831d8045d357fcefb8656f5438bce84e0f6a08b83e01dfa5cac76463', ProposalSnapshot::templateChecksum('pdf.proposal-commercial-v1'));
        $this->data['items'][0]['notes'] = 'Condição antiga R$ 12,34';
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $legacy = clone $proposal->currentRevision;
        $snapshot = $legacy->snapshot;
        unset($snapshot['items'][0]['technical_instructions']);
        $legacy->snapshot = $snapshot;
        $oldPlan = ProposalOperationalPlan::from($legacy);
        unset($oldPlan['purchase_order_reference'], $oldPlan['items'][0]['source_proposal_item_id'], $oldPlan['items'][0]['classification_hint'], $oldPlan['items'][0]['technical_instructions']);
        $this->assertSame(ProposalSnapshot::hash($oldPlan), ProposalOperationalPlan::hash($legacy));
        $this->assertSame($order->latestCommercialAcceptance->planning_hash, ProposalOperationalPlan::hash($legacy));
        $this->assertTrue(ProposalOperationalPlan::matches($order->initialRevision, $legacy));
        $this->assertNull($order->initialRevision->items->sole()->technical_instructions);
        $this->assertStringNotContainsString('Condição antiga', json_encode($order->planningData(), JSON_UNESCAPED_UNICODE));
    }

    public function test_planned_locations_in_preview_pdf_acceptance_and_released_revisions(): void
    {
        app()->forgetInstance(PdfRenderer::class);
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $customer = Customer::findOrFail($this->data['customer_id']);
        $a = $customer->locations()->sole();
        $b = app(ManageCustomers::class)->saveLocation($actor, $customer, null, ['name' => 'Unidade B', 'type' => 'site']);
        $c = app(ManageCustomers::class)->saveLocation($actor, $customer, null, ['name' => 'Unidade C', 'type' => 'site']);
        $assetData = ['customer_id' => $customer->id, 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active'];
        $located = app(SaveAsset::class)->execute($actor, null, $assetData + ['tag' => 'EQ-B', 'customer_location_id' => $b->id]);
        $blank = app(SaveAsset::class)->execute($actor, null, $assetData + ['tag' => 'EQ-X', 'location_detail' => 'Piso 2']);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'both', 'requires_asset' => false, 'compatibility_mode' => 'all']);
        $line = ['service_id' => $service->id, 'quantity' => '1', 'unit_price' => '109.92', 'planned_mode' => 'field'];
        $this->data['customer_location_id'] = $a->id;
        $this->data['items'] = [
            ['asset_id' => $located->id, 'customer_location_id' => $c->id, 'description' => 'Identificado'] + $line,
            ['asset_id' => $blank->id, 'customer_location_id' => $a->id, 'description' => 'Sem unidade'] + $line,
            ['asset_type_id' => $assetData['asset_type_id'], 'quantity' => '5', 'description' => 'Lote'] + $line,
            ['customer_location_id' => $c->id, 'description' => 'Consultoria'] + $line,
            ['asset_id' => $located->id, 'customer_location_id' => $b->id, 'planned_mode' => 'laboratory', 'description' => 'Bancada'] + $line,
        ];
        $proposal = $this->proposalFromRequest();
        $draft = $proposal->draftRevision;
        $this->assertSame([$b->id, null, null, $c->id, null], $draft->items->pluck('customer_location_id')->all());
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])
            ->assertSeeInOrder(['Identificado', 'EQ-B · Campo · Unidade B', 'Sem unidade', 'EQ-X · Campo', 'Lote', 'Campo · Local fictício', 'Consultoria', 'Campo · Unidade C', 'Bancada', 'EQ-B · Laboratório'])
            ->assertDontSee('EQ-X · Campo · Local fictício')->assertDontSee('Laboratório · Unidade B');
        $preview = app(IssueProposalRevision::class)->preview($actor, $proposal, $draft->id);
        $proposal = $this->issue($proposal);
        $issued = $proposal->currentRevision;
        $expected = [$b->id, null, $a->id, $c->id, null];
        $this->assertSame($expected, collect($issued->snapshot['items'])->pluck('location.id')->all());
        $this->assertSame(['asset', 'asset', 'header', 'item', 'laboratory'], collect($issued->snapshot['items'])->pluck('location_source')->all());
        $extractor = (new ExecutableFinder)->find('pdftotext');
        if ($extractor) {
            foreach ([$preview, Storage::disk('private')->get($issued->pdfFile->storage_key)] as $pdf) {
                $text = Str::squish((new Process([$extractor, '-', '-'], input: $pdf))->mustRun()->getOutput());
                foreach (['EQ-B · Campo · Unidade B', 'EQ-X · Campo', 'Campo · Local fictício', 'Campo · Unidade C', 'EQ-B · Laboratório'] as $label) {
                    $this->assertStringContainsString($label, $text);
                }
                $this->assertStringNotContainsString('EQ-X · Campo ·', $text);
                $this->assertStringNotContainsString('Laboratório · Unidade B', $text);
            }
        }
        $legacy = clone $issued;
        $old = $issued->snapshot;
        unset($old['items'][1]['location_source']);
        $legacy->snapshot = $old;
        $this->assertSame($a->id, ProposalOperationalPlan::from($legacy)['items'][1]['customer_location_id']);

        app(SaveAsset::class)->move($actor, [$located->id], ['customer_location_id' => $c->id]);
        app(ManageCustomers::class)->changeStatus($actor, $customer, false, $b);
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $this->assertSame($expected, $order->initialRevision->items->pluck('customer_location_id')->all());
        $this->assertSame('asset_unlocated', $order->initialRevision->items[1]->location_kind);
        $this->assertSame('own_laboratory', $order->initialRevision->items[4]->location_kind);
        $edit = Livewire::test(EditWorkOrder::class, ['record' => $order->id]);
        $key = array_keys($edit->get('data.items'))[1];
        $edit->assertSet("data.items.$key.location_kind", 'asset_unlocated')
            ->set('data.coordinator_membership_id', $this->member->id)->call('save')->assertHasNoFormErrors()->assertRedirect();
        $order->refresh();
        $this->assertTrue(ProposalOperationalPlan::matches($order->initialRevision, $issued));
        $data = $order->planningData();
        $data['items'][1]['location_kind'] = 'inherit';
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $data, $order, $order->fingerprint());
        $this->assertFalse(ProposalOperationalPlan::matches($order->initialRevision, $issued));
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []), 'revision');
        app(ApplyCommercialAcceptance::class)->execute($actor, $order, $order->latestCommercialAcceptance->id);
        $order->refresh();
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $original = $order->releasedRevision;
        $this->assertSame($a->id, $original->snapshot['location']['id']);
        $this->assertSame($expected, collect($original->snapshot['items'])->pluck('location.id')->all());
        $this->assertNull($original->items[1]->planning_snapshot['location']);
        $this->assertSame('own_laboratory', $original->items[4]->planning_snapshot['location']['kind']);

        $proposal = $this->revise($proposal, []);
        $this->approve($proposal);
        $order->refresh();
        $this->assertTrue($order->latestCommercialAcceptance->planning_changed);
        $next = $order->draftRevision;
        $this->assertSame($c->id, $next->preview_snapshot['items'][0]['location']['id']);
        $diff = app(WorkOrderRevisionDiff::class)->compare($original->snapshot, $next->preview_snapshot);
        $this->assertSame(['Local'], array_column($diff['items'][0]['changes'], 'field'));
        app(ReleaseWorkOrderRevision::class)->execute($actor, $order, $next->id, $next->fingerprint(), []);
        $this->assertSame($b->id, $original->refresh()->snapshot['items'][0]['location']['id']);
        $this->assertSame($issued->content_hash, ProposalSnapshot::hash($issued->refresh()->snapshot));
        $this->assertSame($c->id, $order->refresh()->releasedRevision->items[0]->customer_location_id);
    }
}
