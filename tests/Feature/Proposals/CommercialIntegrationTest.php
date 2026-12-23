<?php

namespace Tests\Feature\Proposals;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\LinkProposalDraft;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\ServiceCases\EditCase;
use App\Actions\ServiceCases\StartCaseReceipt;
use App\Actions\ServiceCases\TransitionCases;
use App\Actions\WorkOrders\ApplyCommercialAcceptance;
use App\Actions\WorkOrders\CancelWorkOrder;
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
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\ViewCustomerRequest;
use App\Filament\Resources\ProposalResource\Pages\CreateProposal;
use App\Filament\Resources\ProposalResource\Pages\EditCaseProposal;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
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
use App\Livewire\ServiceCases\CaseCustody;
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
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Executions\WorkOrderRevisionDiff;
use App\Services\Files\PrivateFiles;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\ServiceCases\RevisionConfirmation;
use App\Services\Tenancy\TenantContext;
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
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'laboratory', 'commercial_description' => 'Calibração fictícia']);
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
            in_array($stage, ['itens-precos', 'proposta-precos'], true) => 'CASE_PRICING_SCREENSHOTS',
            $stage === 'iniciar-proposta' => 'CASE_START_SCREENSHOTS',
            $stage === 'itens-inclusao' => 'CASE_ADD_SCREENSHOTS',
            $stage === 'itens-avanco' => 'CASE_ADVANCE_SCREENSHOTS',
            in_array($stage, ['recebimento', 'certificados'], true) => 'CASE_OPERATIONS_SCREENSHOTS',
            str_starts_with($stage, 'fluxo') => 'CASE_FLOW_SCREENSHOTS',
            str_starts_with($stage, 'proposta') => 'PROPOSAL_SHEET_SCREENSHOTS',
            str_starts_with($stage, 'os-') => 'ORDER_SHEET_SCREENSHOTS',
            default => 'CASE_SCREENSHOTS',
        };
        $statusCapture = env('CASE_STATUS_SCREENSHOTS') && in_array($stage, ['lista', 'pedido', 'liberada', 'concluido', 'os-cancelar'], true);
        if (! $statusCapture && ! env($flag) && ! (in_array($stage, ['itens', 'itens-pedido'], true) && env('CASE_ITEM_SCREENSHOTS'))) {
            return;
        }
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $this->member->user->update(['name' => 'Operador de teste']);
        $this->member->tenant->update(['trade_name' => 'Laboratório de demonstração']);
        $path = match ($stage) {
            'lista' => 'atendimentos',
            'recebimento', 'certificados' => 'atendimentos/'.$case->id.'?aba='.$stage,
            'fluxo-proposta', 'fluxo-aprovacao', 'fluxo-execucao' => 'atendimentos/'.$case->id.'?aba=fluxo',
            'itens', 'itens-pedido', 'itens-avanco', 'itens-inclusao', 'itens-precos' => 'atendimentos/'.$case->id.'?aba=itens',
            'os-cancelar', 'os-pendente', 'os-rascunho', 'os-liberada', 'os-longa' => 'atendimentos/'.$case->id.'?aba=os',
            'iniciar-proposta' => 'atendimentos/'.$case->id.'?aba=proposta&subaba=informacoes',
            'proposta-informacoes', 'proposta-equipamentos', 'proposta-precos' => 'atendimentos/'.$case->id.'?aba=proposta',
            'proposta', 'proposta-longa', 'proposta-textos' => 'atendimentos/'.$case->id.'?aba=proposta&subaba=visualizar',
            default => 'atendimentos/'.$case->id.'?aba=atendimento',
        };
        $html = $this->get('https://localhost/app/'.$this->member->tenant->slug.'/'.$path)->assertOk()->getContent();
        $input = new InputStream;
        $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
        $process = new Process(['node', base_path('tests/Browser/service-cases.cjs'), $stage], base_path(), input: $input);
        $process->setTimeout(100);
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

    private function confirmCommercial(ServiceCase $case, array $data, bool $affectsOrder = false): ServiceCase
    {
        $save = fn (?string $confirmation) => app(EditCase::class)->commercial($this->member->user, $case->id, $case->version, $case->proposal->current_revision_id, $data, $confirmation);
        try {
            $save(null);
            $this->fail('A alteração deveria exigir confirmação.');
        } catch (RevisionConfirmation $notice) {
            $this->assertSame($affectsOrder, $notice->order);
            $this->assertSame($case->version, $case->fresh()->version);

            return $save($notice->signature);
        }
    }

    private function enableCases(bool $apply = true): array
    {
        $this->roleFor($this->member, PermissionKey::NumberingManage);

        return app(TransitionCases::class)->execute($this->member->user, ['initial_counter' => 14757, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], $apply);
    }

    private function assertCaseStage(string $html, string $stage, string $color = 'info'): void
    {
        $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $bars = $dom->querySelectorAll('.case-advance');
        $this->assertCount(1, $bars);
        $this->assertNull($dom->querySelector('h1.fi-header-heading .fi-badge'));
        $this->assertSame($stage, trim($bars[0]->querySelector('h2')->textContent));
        $this->assertSame(['info' => 'current', 'success' => 'done'][$color] ?? $color, $bars[0]->getAttribute('data-tone'));
        $this->assertLessThanOrEqual(1, $bars[0]->querySelectorAll('.fi-btn')->length);
        if ($current = $dom->querySelector('#etapa-atual h3')) {
            $this->assertSame(trim($current->textContent), $stage);
            $this->assertNull($dom->querySelector('.case-flow a[href="#etapa-atual"], .case-flow a[href*="aba=historico"]'));
        }
    }

    public function test_case_advance_uses_the_same_action_on_each_tab_and_never_submits_on_navigation(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'customer_contact_id' => Customer::findOrFail($this->data['customer_id'])->contacts()->create(['name' => 'Solicitante'])->id, 'default_mode' => 'field',
            'items' => [
                ['description' => 'Inspeção de manômetro', 'quantity' => 1],
                ['description' => 'Calibração de paquímetro', 'quantity' => 2],
            ],
        ]);
        $case = ServiceCase::sole();
        Filament::bootCurrentPanel();
        foreach (['atendimento', 'itens', 'proposta', 'os', 'fluxo', 'recebimento', 'documentos', 'historico'] as $area) {
            $page = Livewire::withQueryParams(['aba' => $area])->test(ViewServiceCase::class, ['record' => $case->id]);
            if ($area === 'proposta') {
                $page->assertSee('Primeiro, encaminhe a solicitação ao comercial.')->assertDontSee('FM-COM-001');
            }
            $html = $page->assertActionEnabled('submitRequest')->html();
            $this->assertCaseStage($html, 'Solicitação em rascunho');
            $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $this->assertSame('Encaminhar ao comercial', trim($dom->querySelector('.case-advance .fi-btn')->textContent));
            $this->assertSame(1, substr_count($dom->body->textContent, 'Encaminhar ao comercial'));
        }
        $this->assertSame('draft', $request->refresh()->status->value);
        $this->assertSame(0, Proposal::count());
        $this->assertSame(0, WorkOrder::count());
        $this->captureCase($case, 'itens-avanco');
        if (env('CASE_ADVANCE_SCREENSHOTS')) {
            $this->assertSame('completed', $request->refresh()->status->value);

            return;
        }
        $page->set('tab', 'fluxo')->callAction('submitRequest')->assertHasNoActionErrors()
            ->assertSee('Iniciar proposta')->assertActionEnabled('startProposal')->assertActionHidden('submitRequest');
        $this->assertSame('completed', $request->refresh()->status->value);
        $this->assertSame(0, Proposal::count());
    }

    public function test_case_flow_respects_the_owners_active_profile(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->approve($this->issue($this->proposalFromRequest()));
        $case = ServiceCase::sole();
        $member = $this->member;
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Empresa de teste', 'password');
        $this->activate($member->refresh());
        Filament::setTenant($member->tenant);
        $profile = $this->roleWith([PermissionKey::CustomerRequestsView]);
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id])->assertSet('tab', 'fluxo');
        $this->assertCaseStage($flow()->assertSee('Proposta aprovada')->assertSee('OS gerada')->html(), 'Aguardando liberação da OS');
        app(SwitchActingMode::class)->execute($member->user, $profile->id, app(TenantContext::class)->modeStamp());
        $restricted = $flow()->assertDontSee('Liberar OS')->assertDontSee('Proposta aprovada')->assertDontSee('OS gerada')
            ->assertDontSee('Aguardando liberação da OS')->assertDontSee('Equipamentos recebidos');
        $this->assertCaseStage($restricted->assertDontSee('data-advance-description')->html(), 'Solicitação concluída', 'success');
        $this->assertSame(1, substr_count($restricted->html(), '<h3>Solicitação concluída</h3>'));
        $this->assertCaseStage($restricted->set('tab', 'itens')->assertDontSee('Adicionar item')->html(), 'Solicitação concluída', 'success');
    }

    public function test_case_custody_scopes_receipts_and_returns_before_and_after_acceptance(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->submittedRequest();
        $case = ServiceCase::sole();
        $other = $this->submittedRequest();
        $otherEvent = $this->movement($other, $this->equipment('OUTRO-ATENDIMENTO'));
        $asset = $this->equipment('ENTRADA-LOCAL');
        Livewire::test(ListAssetCustodyEvents::class)->assertForbidden();
        Livewire::test(ListServiceCases::class)->assertDontSee('equipment-receipts');
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertActionDoesNotExist('receive');
        $table = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $page = $table()->assertCountTableRecords(0)->assertDontSee('OUTRO-ATENDIMENTO');
        $this->assertNull($page->instance()->getTableRecord((string) $otherEvent->id));
        $page->mountTableAction('receive')->assertDontSee('Vincular recebimento a')
            ->set('mountedActions.0.data.customer_request_id', $other->id)
            ->set('mountedActions.0.data.asset_ids', [$asset->id])
            ->set('mountedActions.0.data.occurred_at', '2026-01-03 09:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('case-custody-saved')->assertSee('ENTRADA-LOCAL');
        $event = $request->custodyEvents()->sole();
        $this->assertSame($asset->id, $event->asset_id);
        $this->assertSame(1, $other->custodyEvents()->count());
        $this->approve($this->issue(app(ConvertCustomerRequest::class)->execute($this->member->user, $request->id, $this->data)));
        $order = WorkOrder::sole();
        $table()->assertCountTableRecords(1)->callTableAction('returned', $event, ['occurred_at' => '2026-01-04 10:00:00'])
            ->assertHasNoActionErrors()->assertDispatched('case-custody-saved')->assertSee('Devolvido');
        $this->assertSame(AssetCustodyEventType::Returned, $order->custodyEvents()->latest('id')->first()->event_type);
        $table()->mountTableAction('receive')->set('mountedActions.0.data.asset_ids', [$asset->id])
            ->set('mountedActions.0.data.occurred_at', '2026-01-05 11:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertCountTableRecords(1);
        $this->assertSame($order->id, $order->custodyEvents()->latest('id')->first()->work_order_id);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::WorkOrdersManage);
        $this->activate($viewer);
        $this->actingAs($viewer->user);
        $table()->assertTableActionHidden('receive')->assertTableActionHidden('returned', $order->custodyEvents()->latest('id')->first())
            ->assertSee('ENTRADA-LOCAL');
        $base = '/app/'.$this->member->tenant->slug;
        $this->get($base.'/atendimentos')->assertOk()->assertDontSee('equipment-receipts');
        $this->get($base.'/equipment-receipts')->assertForbidden();
    }

    public function test_case_flow_hides_custody_in_the_field_until_an_actual_receipt_and_handles_reentry(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $asset = $this->equipment('CAMPO');
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'field', 'compatibility_mode' => 'all']);
        $this->data['items'] = [['asset_id' => $asset->id, 'service_id' => $service->id, 'quantity' => 1, 'unit_price' => '100.00', 'planned_mode' => 'field']];
        $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo');
        $flow()->assertDontSee('Equipamentos recebidos')->assertDontSee('Ver recebimento e devoluções');
        $this->movement($case->customerRequest, $asset);
        $flow()->assertSee('Recebimento iniciado')->assertSee('Equipamentos a devolver · 1');
        $this->movement($case->customerRequest, $asset, AssetCustodyEventType::Returned);
        $flow()->assertSee('Equipamentos devolvidos')->assertDontSee('Equipamentos a devolver');
        $this->movement($case->customerRequest, $asset);
        $flow()->assertSee('Movimentações (3)')->assertSee('Equipamentos a devolver · 1')->assertDontSee('Equipamentos a devolver · 2');
    }

    public function test_case_flow_tracks_revisions_without_creating_orders_or_rewriting_history(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->submittedRequest();
        $case = ServiceCase::sole();
        // Load SEND colors before the first Livewire render caches Filament's default palette.
        Filament::bootCurrentPanel();
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo');
        $this->captureCase($case, 'fluxo-proposta');
        $html = $flow()->assertSee('você cria um rascunho')->assertSee('Iniciar proposta')
            ->assertDontSee('Proposta emitida')->html();
        $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $cards = $dom->querySelectorAll('.flow-step h3');
        $this->assertSame('Atendimento iniciado', $cards[0]->textContent);
        $this->assertSame('Solicitação concluída', $cards[1]->textContent);
        $this->assertSame('done', $dom->querySelectorAll('.flow-step')[1]->getAttribute('data-tone'));
        $this->assertSame('Aguardando proposta', $dom->querySelector('#etapa-atual h3')->textContent);
        $this->assertSame(0, Proposal::count());
        $proposal = app(ConvertCustomerRequest::class)->execute($this->member->user, $request->id, $this->data);
        $flow()->assertSee('Solicitação concluída')->assertSee('Proposta em elaboração')->assertSee('Gerar proposta')
            ->assertSee('Abra a prévia')->assertSee('subaba=visualizar')->assertDontSee('Proposta emitida');
        $this->issue($proposal);
        $flow()->assertSee('Aguardando aprovação do cliente')->assertSee('Proposta emitida')
            ->assertSee('Registrar resposta')->assertSee('action=decision')->assertSee('revision='.$proposal->refresh()->current_revision_id);
        Livewire::withQueryParams(['revision' => $proposal->current_revision_id, 'action' => 'decision'])
            ->test(ViewProposal::class, ['record' => $proposal->id])->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'decision')->assertSet('mountedActions.0.context.mountedFromUrl', true);
        $this->approve($proposal, $this->decisionData('rejected'));
        $this->assertCaseStage($flow()->assertSee('Proposta recusada')->assertSee('Preparar revisão')->assertSee('action=newRevision')->html(), 'Avaliar nova proposta', 'warning');
        $this->revise($proposal, ['unit_price' => '156.00']);
        $this->assertMatchesRegularExpression('/Atendimento iniciado.*Proposta recusada.*Revisão da proposta.*Rev. 01.*Aguardando aprovação do cliente/s', $flow()->html());
        $this->travel(2)->hours();
        $this->captureCase($case, 'fluxo-aprovacao');
        $this->travelBack();
        $this->assertSame(0, WorkOrder::count());
        $this->assertSame(2, ProposalRevision::count());
        $this->travel(32)->days();
        $flow()->assertSee('Proposta vencida')->assertSee('Preparar revisão')->assertDontSee('action=decision')->assertDontSee('Aguardando aprovação do cliente');
        $this->travelBack();
        $this->approve($proposal->refresh());
        $flow()->assertSee('Proposta aprovada')->assertSee('OS gerada')->assertSee('Aguardando liberação da OS')->assertDontSee('Aguardando execução');
        $this->assertSame(1, WorkOrder::count());
        $this->revise($proposal->refresh(), ['unit_price' => '167.00']);
        $this->revise($proposal->refresh(), ['unit_price' => '172.00']);
        $flow()->assertSee('etapas anteriores')->assertSee('Proposta recusada')->assertSee('Aguardar decisão do cliente sobre a revisão 03')
            ->assertSee('Aguardando liberação da OS');
    }

    public function test_case_lifecycle_requires_cancellation_permission_and_last_return(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $case = ServiceCase::sole();
        $a = $this->equipment('A');
        $b = $this->equipment('B');
        $this->movement($request, $a);
        $this->movement($request, $b);
        $this->movement($request, $a, AssetCustodyEventType::Returned);
        $this->movement($request, $b, AssetCustodyEventType::Released);
        $page = fn () => Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertActionHidden('cancelRequest')->assertDontSee('Mais opções do atendimento');
        $this->assertDenied(fn () => app(ManageCustomerRequests::class)->cancel($this->member->user, $request, $request->version, 'Sem autorização'));
        $this->roleFor($this->member, PermissionKey::CustomerRequestsCancel);
        $page()->assertActionDisabled('cancelRequest')->assertSee('Devolva o equipamento pendente');
        $this->invalid(fn () => app(ManageCustomerRequests::class)->cancel($this->member->user, $request, $request->version, 'Teste'), 'reason');
        $this->assertTrue($case->refresh()->allowsChanges());
        $this->assertSame('draft', $request->refresh()->status->value);
        $this->movement($request, $b, AssetCustodyEventType::Returned);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        $page()->assertActionHidden('cancelRequest')->assertDontSee('Mais opções do atendimento');
        $this->assertDenied(fn () => app(ManageCustomerRequests::class)->cancel($viewer->user, $request, $request->version, 'Sem autorização'));
        $this->roleFor($viewer, PermissionKey::CustomerRequestsCancel);
        $this->assertFalse($viewer->user->can('update', $request));
        $page()->assertActionEnabled('cancelRequest')->callAction('cancelRequest', ['reason' => 'Desistência'])
            ->assertHasNoActionErrors()->assertSee('Solicitação cancelada')->assertSee('Desistência')->assertDontSee('Mais opções do atendimento');
        $page()->assertActionHidden('cancelRequest');
        $this->assertNull($case->refresh()->closed_at);
        $this->assertSame('cancelled', $request->refresh()->status->value);
        Livewire::test(ListServiceCases::class)->filterTable('request', 'cancelled')->assertCanSeeTableRecords([$case])
            ->filterTable('request', 'draft')->assertCanNotSeeTableRecords([$case]);
    }

    public function test_case_cancellation_respects_the_owners_acting_profile(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $request = $this->draftRequestWithDeadline();
        $member = $this->member;
        $context = app(TenantContext::class);
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Empresa de teste', 'password');
        $this->activate($member->refresh());
        $profile = $this->roleWith([PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage]);
        $this->assertTrue($member->user->can('cancel', $request));
        app(SwitchActingMode::class)->execute($member->user, $profile->id, $context->modeStamp());
        $this->assertDenied(fn () => app(ManageCustomerRequests::class)->cancel($member->user, $request, $request->version, 'Sem autorização'));
        $this->assertSame('draft', $request->refresh()->status->value);
    }

    public function test_case_lifecycle_protects_draft_proposals_and_blocks_stale_edits_after_cancellation(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $actor = $this->member->user;
        $page = fn () => Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertDontSee('Cancelar atendimento')->assertActionHidden('cancelRequest')->assertSee('Proposta ·');
        $this->assertNull($case->legacy_status);
        DB::table('service_cases')->where('id', $case->id)->update(['legacy_status' => 'cancelled', 'closed_at' => now(), 'closure_reason' => 'Pedido duplicado']);
        $page()->assertSee('Encerramento anterior');
        $this->assertNotNull($proposal->refresh()->draftRevision);
        foreach (['update', 'issue', 'revise', 'recordDecision', 'share'] as $ability) {
            $this->assertFalse($actor->can($ability, $proposal));
        }
        $page()->set('tab', 'itens')->assertDontSee('Adicionar item')->set('tab', 'proposta')->assertDontSee('Gerar proposta');
    }

    public function test_case_lifecycle_order_cancellation_stops_execution_but_allows_returns(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $asset = $this->equipment('ANTES');
        $this->movement($case->customerRequest, $asset);
        $this->approve($proposal);
        $case->refresh();
        $order = $case->workOrder;
        $page = fn () => Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $this->roleFor($this->member);
        $page()->assertDontSee('Cancelar atendimento')->assertActionHidden('cancelOrder');
        $this->assertDenied(fn () => app(CancelWorkOrder::class)->execute($actor, $case->id, $case->version, null, 'Sem autorização'));
        $this->roleFor($this->member, PermissionKey::WorkOrdersCancel);
        $this->captureCase($case, 'os-cancelar');
        $page()->set('tab', 'os')->assertActionEnabled('cancelOrder')
            ->callAction('cancelOrder', ['reason' => 'Serviço suspenso pelo cliente'])->assertHasNoActionErrors()->assertSee('OS cancelada');
        $this->assertCaseStage($page()->html(), 'Aguardando devolução');
        $page()->set('tab', 'fluxo')->assertSee('OS cancelada')->assertSee('Registrar devolução')->assertSee('Aguardando devolução')->assertDontSee('Liberação da OS');
        $this->assertSame('cancelled', $order->refresh()->operational_status->value);
        $this->assertTrue($case->refresh()->allowsChanges());
        $this->assertSame('approved', $proposal->refresh()->currentRevision->status);
        foreach (['recordExecution', 'release', 'receive', 'update', 'revise', 'cancel'] as $ability) {
            $this->assertFalse($actor->can($ability, $order));
        }
        $custody = $page()->set('tab', 'recebimento')->assertSee('Registrar devolução');
        $this->movement($order, $asset, AssetCustodyEventType::Returned);
        $this->assertCaseStage($custody->dispatch('case-custody-saved')->html(), 'OS cancelada', 'danger');
        $page()->set('tab', 'fluxo')->assertSee('OS cancelada')->assertDontSee('Equipamentos a devolver')->assertDontSee('Conclusão da OS');
        $page()->set('tab', 'historico')->assertDontSee('Atendimento cancelado')->assertSee('OS cancelada');
    }

    public function test_case_lifecycle_cancels_released_order_without_changing_the_original_or_allowing_cross_company_access(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $this->approve($this->issue($this->proposalFromRequest()));
        $order = WorkOrder::sole();
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $case = ServiceCase::sole();
        $revision = $order->releasedRevision;
        $this->roleFor($this->member, PermissionKey::WorkOrdersCancel);
        $cancel = app(CancelWorkOrder::class);
        $this->invalid(fn () => $cancel->execute($actor, $case->id, $case->version, null, 'Desatualizada'), 'status');
        $cancel->execute($actor, $case->id, $case->version, $revision->id, 'Desistência');
        $this->assertSame('cancelled', $order->refresh()->operational_status->value);
        $this->assertSame($revision->id, $order->current_released_revision_id);
        $this->assertSame($revision->snapshot, $order->releasedRevision->snapshot);
        $this->assertFalse($actor->can('recordExecution', $order));
        $this->assertTrue($case->refresh()->allowsChanges());
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::WorkOrdersCancel, PermissionKey::ProposalsManage);
        $this->assertFalse($foreign->user->can('view', $case));
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        $this->get('/app/'.$foreign->tenant->slug.'/atendimentos/'.$case->id.'?aba=fluxo')->assertStatus(404)->assertDontSee('OS cancelada');
        $this->assertDenied(fn () => $cancel->execute($foreign->user, $case->id, $case->version, $revision->id, 'Outra empresa'));
    }

    public function test_case_lifecycle_reflects_completed_order_without_an_extra_transition(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $case = ServiceCase::sole();
        $page = fn () => Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $this->roleFor($this->member);
        $page()->assertDontSee('Cancelar atendimento');
        $revision = $order->current_released_revision_id;
        app(RecordFinalDisposition::class)->execute($actor, $order, $revision, 'planning', $order->releasedRevision->items()->sole()->id, [
            'disposition' => 'waived', 'expected_remaining' => '20', 'quantity' => '20', 'reason' => 'Dispensa fictícia',
            'authorized_by_name' => 'Cliente', 'occurred_at' => '2026-01-02 14:00:00', 'method' => 'email', 'reference' => 'DEV-ATD',
        ]);
        $page()->assertSee('Concluir OS')->assertSee('tab=closure')->assertDontSee('Concluir atendimento');
        app(CompleteWorkOrder::class)->execute($actor, $order, $revision, 'Serviços encerrados');
        $this->assertTrue($case->refresh()->allowsChanges());
        $page()->assertSee('OS · Concluída')->assertDontSee('Concluir atendimento')->assertDontSee('Cancelar atendimento');
        $page()->set('tab', 'fluxo')->assertSee('OS concluída')->assertSee('Saldo com destinação registrada')
            ->assertDontSee('Serviços concluídos')->assertDontSee('Conclusão do atendimento');
        $this->assertCaseStage($page()->html(), 'OS concluída', 'success');
        $this->assertNull($case->closed_at);
        $this->captureCase($case, 'concluido');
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
        $legacy = $request->refresh()->getAttributes();
        $actor = $this->member->user;
        $this->assertSame('Concluída', $request->status->forCase()->getLabel());
        $this->assertDenied(fn () => app(ManageCustomerRequests::class)->cancel($actor, $request, $request->version, 'Legado'));
        $this->assertDenied(fn () => app(ManageCustomerRequests::class)->price($actor, $request, $request->version, []));
        app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data);
        $this->assertSame($legacy, $request->refresh()->getAttributes());
        $this->assertFalse($actor->can('convert', $request));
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
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            $text = (new Process([$extractor, '-', '-'], input: $bytes))->mustRun()->getOutput();
            $this->assertStringContainsString('Ordem de serviço 14757', $text);
            $this->assertStringContainsString('Página 1', $text);
            $this->assertStringNotContainsString('ORDEM DE SERVIÇO • DEMONSTRAÇÃO', $text);
            $this->assertStringNotContainsString('Demonstração | Página', $text);
        }
        $this->assertSame('14757', $proposal->currentRevision->snapshot['number']);
        $this->assertSame(1, ServiceCase::count());
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        Livewire::test(ListServiceCases::class)->assertCanSeeTableRecords([$case])->searchTable('14757')->assertCanSeeTableRecords([$case]);
        $this->captureCase($case, 'lista');
        $this->captureCase($case, 'liberada');
        $this->captureCase($case, 'itens');
        $page = fn () => Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertSee('Atendimento #14757')->assertSee('Cliente e solicitante')->assertSee('Condições comerciais')->assertSee('#case-contact')->assertSee('#case-terms')
            ->assertDontSee('Equipamentos e serviços')->assertDontSee('Ensaio de válvula · RBLE');
        $page()->set('tab', 'itens')->assertSee('Equipamentos e serviços')->assertSee('Ensaio de válvula · RBLE')->assertSee('case-items-table')->assertDontSee('Editar itens')
            ->assertSee('Conferir a identificação da válvula na entrada.')->assertSee('Valor unitário')->assertSee('R$ 120,00')
            ->assertDontSee('Cliente e solicitante')->assertDontSee('Condições comerciais');
        foreach (['proposta', 'recebimento', 'execucao', 'documentos', 'historico'] as $tab) {
            $page()->set('tab', $tab)->assertStatus(200);
        }
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['default_classification' => null]);
        $form = Livewire::test(EditCaseProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true])
            ->assertStatus(200)->assertSet('caseTab', 'itens')->assertSee('case-items-table')->assertDontSee('id="case-terms"', false);
        $edit = app(EditCase::class);
        $base = $proposal->currentRevision;
        $data = ['customer_id' => $case->customer_id] + $base->formData();
        $data['items'][0]['unit_price'] = '150.00';
        $version = $case->version;
        $key = array_key_first($form->get('data.items'));
        $form->set('data.items.'.$key.'.unit_price', '150.00')->call('saveCaseItem', $key)->assertHasNoErrors()
            ->assertActionMounted('confirmRevision')->assertMountedActionModalSee('A proposta precisará de revisão')
            ->assertSet('revisionNotice.order', false);
        $this->assertNull($case->fresh()->commercial_changes);
        $form->callMountedAction()->assertHasNoErrors()->assertNoRedirect()->assertNotified('Item salvo');
        Livewire::withQueryParams([]);
        $case->refresh();
        $this->assertNotNull($case->commercial_changes);
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.$key.unit_price", '152,00')->call('saveCaseItem', $key)
            ->assertHasNoErrors()->assertNotified('Item salvo');
        $this->assertSame('152.00', $case->refresh()->commercial_changes['data']['items'][0]['unit_price']);
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.$key.quantity", '2')->call('saveCaseItem', $key)
            ->assertActionMounted('confirmRevision')->assertSet('revisionNotice.order', true)
            ->assertMountedActionModalSee('A alteração afeta a proposta e a OS')
            ->call('unmountAction')->assertSet("data.items.$key.quantity", '2');
        $this->assertSame('1.000', $case->refresh()->commercial_changes['data']['items'][0]['quantity']);
        $original = ['customer_id' => $case->customer_id] + $base->formData();
        $original['items'][0]['unit_price'] = '120';
        $case = $edit->commercial($actor, $case->id, $case->version, $base->id, $original);
        $this->assertNull($case->commercial_changes);
        $case = $this->confirmCommercial($case, $data);
        $this->captureCase($case, 'preco');
        $page()->set('tab', 'itens')->assertSee('Total')->assertSee('R$ 150,00');
        $page()->set('tab', 'proposta')->assertSee('Salvar alterações')->assertSee('case-items-table')->assertDontSee('send-items-table')
            ->set('proposalTab', 'visualizar')->assertSee('R$ 150,00')->assertSee('FM-COM-001');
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
        $service = Service::factory()->create(['name' => 'Manutenção fictícia', 'requires_asset' => false, 'active' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'laboratory', 'default_classification' => null, 'requires_document' => false]);
        $data['items'][] = ['classification_hint' => 'not_applicable', 'service_id' => $service->id, 'description' => 'Manutenção da válvula', 'quantity' => 1, 'unit_price' => '80.00', 'discount' => '0.00', 'planned_mode' => 'laboratory'];
        $case = $this->confirmCommercial($case, $data, true);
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
        $this->assertSame('not_applicable', $released->items->last()->classification_hint);
        $this->assertSame(2, $proposal->currentRevision->revision_no);
        $this->captureCase($case, 'revisada');
        $this->assertSame(2, DocumentNumber::count());
        $this->assertSame('120.00', $base->fresh()->items->first()->unit_price);
        $case->refresh();
        $this->assertDenied(fn () => $edit->followUp($actor, $case->id, $case->version, ['internal_assignee_id' => $this->member->id]));
        $this->roleFor($this->member, PermissionKey::WorkOrdersAssign);
        $foreign = TenantMembership::factory()->create();
        $this->invalid(fn () => $edit->followUp($actor, $case->id, $case->version, ['internal_assignee_id' => $foreign->id]), 'internal_assignee_id');
        $page()->callAction('followUp', data: ['internal_assignee_id' => $this->member->id, 'internal_delivery_date' => '2027-02-03'])->assertHasNoErrors();
        $this->assertSame($this->member->id, $case->fresh()->internal_assignee_id);
        $case->refresh();
        $this->assertSame('2027-02-03', $case->internal_delivery_date);
        $this->assertNull($case->planning_changes);
        $planner = $page()->mountAction('planning')->fillForm(['notes' => 'Conferir bancada'])->callMountedAction()
            ->assertHasNoErrors()->assertMountedActionModalSee('A OS precisará de revisão');
        $this->assertNull($case->fresh()->planning_changes);
        $planner->callMountedAction()->assertHasNoErrors();
        $case->refresh();
        $page()->assertSee('A OS precisa de revisão')->assertDontSee('A proposta precisa de revisão');
        $edit->prepare($actor, $case->id, $case->version, false, 'Atualizar nota');
        $this->assertSame('Conferir bancada', $order->refresh()->draftRevision->notes);
        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        Filament::setTenant($tech->tenant);
        foreach ([Livewire::test(ListServiceCases::class), $page(), $page()->set('tab', 'fluxo')->assertSee('Aguardando execução')->assertDontSee('Proposta emitida')->assertDontSee('Revisão da OS em elaboração')->assertDontSee('Certificados publicados'), $page()->set('tab', 'itens')->assertSee('Equipamentos e serviços')->assertDontSee('Valor unitário')->assertDontSee('Editar itens'), $page()->set('tab', 'os'), $page()->set('tab', 'documentos'), $page()->set('tab', 'historico')] as $result) {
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

    public function test_case_changes_confirm_header_and_item_deletion_once_and_preserve_the_official_version(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['items'][] = $this->data['items'][0];
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $header = fn () => Livewire::test(EditCaseProposal::class, ['record' => $proposal->id]);
        $header()->set('data.payment_terms', 'À vista')->call('save')
            ->assertActionMounted('confirmRevision')->assertMountedActionModalSee('Pagamento')
            ->call('unmountAction')->assertSet('data.payment_terms', 'À vista');
        $this->assertNull($case->refresh()->commercial_changes);
        $header()->set('data.payment_terms', 'À vista')->call('save')
            ->assertActionMounted('confirmRevision')->callMountedAction()->assertHasNoErrors()->assertRedirect();
        $this->assertSame('À vista', $case->refresh()->commercial_changes['data']['payment_terms']);
        $header()->set('data.payment_terms', $proposal->currentRevision->payment_terms)->call('save')->assertHasNoErrors();
        $this->assertNull($case->refresh()->commercial_changes);
        $table = Livewire::test(EditCaseProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($table->get('data.items'));
        $table->callAction('removeCaseItem', arguments: ['key' => $key])->assertActionMounted('confirmRevision')
            ->assertMountedActionModalSee('Excluir este item?')->assertMountedActionModalSee('Item excluído');
        $this->assertNull($case->refresh()->commercial_changes);
        $table->callMountedAction()->assertHasNoErrors()->assertNotified('Item excluído');
        $this->assertCount(1, $case->refresh()->commercial_changes['data']['items']);
        $header()->set('data.payment_terms', 'À vista')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('À vista', $case->refresh()->commercial_changes['data']['payment_terms']);
        $this->assertCount(2, $proposal->refresh()->currentRevision->items);
        $this->assertNull($proposal->draftRevision);
    }

    public function test_case_completed_request_cannot_be_amended_cancelled_repriced_or_converted_twice(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $manage = app(ManageCustomerRequests::class);
        $draft = $this->draftRequestWithDeadline();
        $request = $manage->submit($actor, $draft, $draft->version);
        $before = $request->refresh()->getAttributes();
        $items = $request->draftData(true);
        $this->assertSame('completed', $request->status->value);
        $this->assertDenied(fn () => $manage->save($actor, $items, $draft, $draft->version));
        $this->assertDenied(fn () => $manage->price($actor, $request, $request->version, []));
        $this->assertDenied(fn () => $manage->cancel($actor, $request, $request->version, 'Desistência'));
        $this->assertSame(0, CustomerRequest::whereKey($request->id)->update(['status' => 'draft']));
        $case = ServiceCase::sole();
        Livewire::test(ListServiceCases::class)->filterTable('queue', 'awaiting_proposal')->assertCanSeeTableRecords([$case]);
        $convert = app(ConvertCustomerRequest::class);
        $proposal = $convert->execute($actor, $request->id, $this->data);
        $this->assertTrue($actor->can('update', $proposal));
        $this->invalid(fn () => $convert->execute($actor, $request->id, $this->data), 'source');
        $this->assertSame($before, $request->refresh()->getAttributes());
        $this->assertSame($items, $request->draftData(true));
        Livewire::test(ListServiceCases::class)->filterTable('request', 'completed')->assertCanSeeTableRecords([$case])
            ->filterTable('queue', 'awaiting_proposal')->assertCanNotSeeTableRecords([$case]);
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
        $this->confirmCommercial($case, $input);

        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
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
        $both = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'requires_asset' => false, 'execution_modes' => 'both', 'compatibility_mode' => 'all']);
        $page = Livewire::test(CreateProposal::class)->assertSee('Modalidade padrão')
            ->set('data.customer_id', $this->data['customer_id']);
        $key = array_key_first($page->get('data.items'));
        $path = "data.items.$key";
        $page->call('openItemDetails', (string) $key)
            ->set("$path.service_id", $both->id)->assertSet("$path.planned_mode", 'laboratory')
            ->assertSee('Sem equipamento')->assertDontSee('Tipo de equipamento')->assertDontSee('Equipamento do cliente')
            ->call('applyItemDetails')->set('data.default_mode', 'field')->assertSet("$path.planned_mode", 'field')
            ->set("$path.mode_override", 'field')->set('data.default_mode', 'laboratory')
            ->assertSet("$path.planned_mode", 'field')->assertSee('Manual')
            ->set("$path.mode_override", null)->assertSet("$path.planned_mode", 'laboratory')
            ->set("$path.service_id", $this->data['items'][0]['service_id'])->set('data.default_mode', 'field')
            ->assertSet("$path.planned_mode", 'laboratory')->assertSee('Fixa do serviço')
            ->assertDontSee('Por tipo e quantidade')
            ->call('openItemDetails', (string) $key)
            ->assertSeeInOrder(['Por tipo e quantidade', 'Selecionar equipamento', 'Tipo de equipamento'])
            ->set("$path.kind", 'asset')->assertDontSee('Tipo de equipamento')
            ->assertSeeInOrder(['Selecionar equipamento', 'Equipamento do cliente']);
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
        $state = ['search' => '14757', 'page' => 2, 'sort' => 'created_at:desc', 'filters' => ['queue' => ['value' => 'pending']]];
        $return = ServiceCaseResource::getUrl('index', $state);
        $this->withSession([ServiceCaseResource::listKey() => $state])->withCookie(config('session.cookie'), session()->getId());

        foreach (['' => 'Fluxo', 'fluxo' => 'Fluxo', 'atendimento' => 'Atendimento', 'itens' => 'Itens', 'documentos' => 'Documentos', 'execucao' => 'Fluxo', 'invalida' => 'Fluxo'] as $tab => $label) {
            $html = $this->get($tab === '' ? $url : $url.'?aba='.$tab)->assertOk()
                ->assertSee('Voltar aos atendimentos')->assertDontSee('case-actions')
                ->assertDontSee('Ver OS')->assertDontSee('case-tabs')->assertDontSee('Cadastros')->getContent();
            $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $this->assertCaseStage($html, 'Aguardando proposta');
            $sidebar = $dom->querySelector('#fi-main-sidebar');
            $this->assertSame($return, $sidebar->querySelector('nav a')->getAttribute('href'));
            $links = $sidebar->querySelectorAll('.case-areas a');
            $this->assertSame(['Fluxo', 'Atendimento', 'Itens'], array_map(fn ($i) => trim($links[$i]->textContent), [0, 1, 2]));
            $this->assertSame($label, trim($sidebar->querySelector('.case-areas a[aria-current]')->textContent));
            $this->assertSame($label === 'Fluxo', $dom->querySelector('.case-flow') !== null);
            $this->assertNull($sidebar->querySelector('a[href*="aba=execucao"]'));
            $this->assertStringNotContainsString('Iniciar proposta', $sidebar->textContent);
            $this->assertSame(1, substr_count($dom->body->textContent, 'Iniciar proposta'));
        }
        $this->get($url.'?aba=atendimento')->assertOk()->assertSee('aba=itens')->assertSee('Cliente e solicitante')->assertDontSee('Solicitação de teste')->assertDontSee('data-request-editor')->assertDontSee('#case-contact');
        $this->get($url.'?aba=itens')->assertOk()->assertSee('Solicitação de teste')->assertDontSee('Cliente e solicitante')->assertDontSee('Valor unitário');
        $this->get($url.'?aba=os')->assertOk()->assertSee('Ordem de serviço ainda não criada')
            ->assertDontSee('FM-COM-002')->assertDontSee('data-sheet-zoom')->assertDontSee('Gerar OS')->assertDontSee('R$');
        $this->get($url)->assertOk()->assertDontSee('proposals/create?source_request');
        foreach (['', '&subaba=informacoes', '&subaba=visualizar'] as $subtab) {
            $this->get($url.'?aba=proposta'.$subtab)->assertOk()->assertDontSee('data-proposal-editor')
                ->assertSee('Proposta ainda não criada')->assertSee('Iniciar proposta')
                ->assertDontSee('Salvar rascunho')->assertDontSee('FM-COM-001')->assertDontSee('Solicitação de teste')
                ->assertDontSee('data-proposal-preview')->assertDontSee('Ver proposta');
        }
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
        $this->get($base)->assertOk()->assertSee('Fluxo do atendimento')->assertDontSee('data-request-editor');
        $this->get($base.'?aba=atendimento')->assertOk()->assertDontSee('data-request-editor')->assertDontSee('#case-contact')->assertDontSee('Editar atendimento');
        $this->get($base.'?aba=itens')->assertOk()->assertSee('case-items-table')->assertDontSee('Editar itens')->assertDontSee('#case-contact');
        $this->get($base.'?aba=historico')->assertOk()->assertDontSee('Editar itens')->assertDontSee('Editar atendimento');
        $url = '/app/'.$this->member->tenant->slug.'/customer-requests/'.$request->id.'/edit';
        $this->get($url.'?aba=itens')->assertRedirect($base.'?aba=itens');
        $editor = $this->get($url)->assertOk()->assertDontSee('send-items-table')->assertSee('id="case-contact"', false);
        $dom = HTMLDocument::createFromString($editor->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame('Solicitação em rascunho', trim($dom->querySelector('h1.fi-header-heading .fi-badge')->textContent));
        $this->assertNull($dom->querySelector('.case-advance'));
        $this->get($url)->assertOk()->assertSee('case-areas')->assertSee('Voltar aos atendimentos')
            ->assertDontSee('case-actions')->assertDontSee('Cadastros');

        config(['ui.service_cases' => false]);
        $this->get($url)->assertOk()->assertDontSee('case-areas')->assertSee('Cadastros')
            ->assertDontSee('Voltar aos atendimentos');
    }

    public function test_case_item_without_equipment_accepts_a_report_and_filters_the_catalog(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $service = Service::factory()->create(['name' => 'Parecer técnico', 'active' => true, 'requires_asset' => false, 'execution_modes' => 'both', 'default_classification' => 'not_applicable']);
        Service::factory()->create(['default_classification' => 'non_accredited', 'active' => false, 'requires_asset' => false]);
        $this->captureCase(ServiceCase::sole(), 'itens-inclusao');
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $path = "data.items.$key";
        $page->assertSet("$path.kind", null)->assertFormFieldIsHidden("items.$key.service_id")
            ->assertDontSee('Classificação prevista')
            ->set("$path.kind", 'none')->assertSet("$path.service_id", $service->id)
            ->assertSee('Classificação prevista · Não aplicável')
            ->assertFormFieldExists("items.$key.service_id", fn ($field) => array_keys($field->getOptions()) === [$service->id])
            ->assertSee('O que o cliente pediu?')->assertSee('Pontos de calibração')->assertDontSee('TAG do equipamento')
            ->set("$path.service_id", $this->data['items'][0]['service_id'])
            ->call('saveCaseItem', $key)->assertHasErrors(["$path.service_id"])
            ->set("$path.service_id", null)->assertDontSee('Pontos de calibração')
            ->assertDontSee('Classificação prevista')
            ->set("$path.description", 'Avaliar o procedimento')->call('saveCaseItem', $key)->assertHasNoErrors();
        $item = $request->refresh()->items->last();
        $this->assertNull($item->service_id);
        $this->assertNull($item->asset_id);
        $this->assertSame('Avaliar o procedimento', $item->description);
        $this->assertSame('1.000', $item->quantity);
    }

    public function test_case_item_proposal_can_register_equipment_first_for_the_proposal_customer_only(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $other = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente de teste']);
        $line = $this->data['items'][0];
        $page = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'proposalCaseId' => ServiceCase::sole()->id])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $path = "data.items.$key";
        $page->set("$path.kind", 'asset')->assertFormFieldIsHidden("items.$key.service_id")
            ->callAction(TestAction::make('registerAsset')->schemaComponent("items.$key.asset_id"), [
                'asset_type_id' => $line['asset_type_id'], 'tag' => 'MAN-44',
            ])->assertHasNoActionErrors()->assertSet("$path.service_id", $line['service_id'])
            ->assertSet("$path.quantity", '1')->assertFormFieldIsDisabled("items.$key.quantity");
        $asset = Asset::where('tag', 'MAN-44')->sole();
        $this->assertSame($proposal->customer_id, $asset->customer_id);
        $page->assertSet("$path.asset_id", $asset->id);
        $foreign = app(SaveAsset::class)->execute($this->member->user, null, [
            'customer_id' => $other->id, 'asset_type_id' => $line['asset_type_id'], 'status' => 'active',
        ]);
        $page->set("$path.asset_id", $foreign->id)->assertSet("$path.service_id", null)
            ->assertFormFieldExists("items.$key.asset_id", fn ($field) => ! isset($field->getOptions()[$foreign->id]));
        $this->assertCount(1, $proposal->refresh()->draftRevision->items);
    }

    public function test_case_item_proposal_follows_equipment_and_updates_service_without_replacing_user_text(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $line = $this->data['items'][0];
        Service::findOrFail($line['service_id'])->update(['compatibility_mode' => 'specific', 'default_classification' => 'accredited']);
        Service::findOrFail($line['service_id'])->classificationPrices()->create(['classification' => 'accredited', 'suggested_price' => '27.50']);
        $proposal = $this->proposalFromRequest();
        $other = app(SaveAssetType::class)->execute($this->member->user, null, ['name' => 'Válvula', 'active' => true, 'fields' => []]);
        $inspection = Service::factory()->create(['name' => 'Inspeção', 'active' => true, 'requires_asset' => false, 'compatibility_mode' => 'specific', 'execution_modes' => 'field', 'default_classification' => 'non_accredited']);
        $inspection->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '45.00']);
        $inspection->assetTypeLinks()->create(['asset_type_id' => $other->id]);
        $page = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'proposalCaseId' => ServiceCase::sole()->id])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $path = "data.items.$key";
        $page->assertSet("$path.kind", null)->assertFormFieldIsHidden("items.$key.service_id")
            ->set("$path.kind", 'type')->assertFormFieldIsVisible("items.$key.asset_type_id")
            ->assertFormFieldIsHidden("items.$key.service_id")->assertDontSee('Desconto do item')
            ->set("$path.asset_type_id", $line['asset_type_id'])->assertSet("$path.service_id", $line['service_id'])
            ->assertSet("$path.planned_mode", 'laboratory')->assertSet("$path.unit_price", '27.50')
            ->assertSet("$path.classification_hint", 'accredited')
            ->assertSee('Desconto do item')->set("$path.description", 'Texto digitado')
            ->set("$path.asset_type_id", $other->id)->assertSet("$path.service_id", $inspection->id)
            ->assertSet("$path.classification_hint", 'non_accredited')
            ->assertSet("$path.description", 'Texto digitado')->assertSet("$path.unit_price", '45.00')
            ->assertSet("$path.planned_mode", 'field')
            ->set("$path.kind", 'none')->assertSet("$path.asset_type_id", null)
            ->assertSet("$path.service_id", $inspection->id)->assertSee('Descrição comercial')
            ->set("$path.service_id", null)->call('applyItemDetails')->call('save')
            ->assertHasErrors(["$path.service_id"]);
        $this->assertCount(1, $proposal->refresh()->draftRevision->items);
    }

    public function test_case_items_accept_the_first_item_after_opening_a_case(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $customer = Customer::findOrFail($this->data['customer_id']);
        $contact = app(ManageCustomers::class)->saveContact($this->member->user, $customer, null, ['name' => 'Solicitante de teste']);
        $request = app(ManageCustomerRequests::class)->startCase($this->member->user, [
            'customer_id' => $customer->id, 'customer_contact_id' => $contact->id, 'default_mode' => 'field',
        ], (string) Str::uuid());
        $case = ServiceCase::sole();
        $items = Livewire::withQueryParams(['aba' => 'itens'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertStatus(200)->assertSee('Ainda não há itens identificados.')->assertSee('Adicionar item');
        $this->assertCaseStage($items->html(), 'Solicitação em rascunho');
        $items->assertActionDisabled('submitRequest')->assertSee('Inclua pelo menos um item em Itens');
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'))
            ->assertDispatched('open-modal', id: 'case-item-drawer')->assertSet('originalItem.new', true)
            ->assertSeeInOrder(['Por tipo', 'Equipamento do cliente', 'Sem equipamento'])
            ->assertDontSee('O que o cliente pediu?')->assertDontSee('Pontos de calibração')
            ->assertDontSee('Cadastrar equipamento do cliente')->assertDontSee('Preço sugerido');
        $this->assertStringContainsString('case-item-drawer', $page->effects['html'] ?? '');
        $key = $page->get('originalItem.key');
        $page->set("data.items.$key.kind", 'asset')->assertSee('Cadastrar equipamento do cliente')
            ->assertFormFieldIsHidden("items.$key.service_id")
            ->mountAction(TestAction::make('registerAsset')->schemaComponent("items.$key.asset_id"))
            ->fillForm(['tag' => 'MAN-01'])
            ->callAction(TestAction::make('registerAssetType')->schemaComponent('asset_type_id', 'mountedActionSchema0'), ['name' => 'Manômetro do atendimento'])
            ->assertHasNoActionErrors()->assertSet('mountedActions.0.data.tag', 'MAN-01');
        $type = AssetType::where('name', 'Manômetro do atendimento')->sole();
        $page->assertSet('mountedActions.0.data.asset_type_id', $type->id)
            ->callMountedAction()->assertHasNoActionErrors()->assertSet("data.items.$key.asset_id", $customer->assets()->sole()->id)
            ->assertDontSee('Cadastrar tipo de equipamento')->assertSee('O que o cliente pediu?')
            ->assertSeeHtmlInOrder(['Preço sugerido', 'Valor total', 'Observação'])
            ->assertSee('Campo (padrão)')->assertDontSee('Instruções do serviço')
            ->assertSee('Local solicitado para o serviço')->assertSee('Pontos de calibração')
            ->assertDontSee('Faixa informada na solicitação original');
        $row = $page->instance()->form->getComponentByStatePath('items')->getItems()[$key];
        $prices = $row->getComponentByStatePath('suggested_price')->getContainer();
        $this->assertSame($prices, $row->getComponentByStatePath('line_total')->getContainer());
        $this->assertSame(2, $prices->getColumns('default'));
        $notes = $row->getComponentByStatePath('notes');
        $this->assertSame('full', $notes->getColumnSpan('default'));
        $this->assertSame(2, $notes->getRows());
        $page->set("data.items.$key.description", 'Inspeção do primeiro equipamento')
            ->set("data.items.$key.notes", 'Conferir antes de iniciar.')
            ->callAction(TestAction::make('registerLocation')->schemaComponent("items.$key.customer_location_id"), ['name' => 'Navio Atlântica II'])
            ->assertHasNoActionErrors()->assertSee('Definido neste item.')
            ->set("data.items.$key.calibration_points", '1 e 2 bar')
            ->call('saveCaseItem', $key)->assertHasNoErrors()->assertNotified('Item salvo');
        $item = $request->items()->sole();
        $this->assertSame($type->id, $customer->assets()->sole()->asset_type_id);
        $this->assertSame('Inspeção do primeiro equipamento', $item->description);
        $this->assertSame('Conferir antes de iniciar.', $item->notes);
        $this->assertSame($customer->assets()->sole()->id, $item->asset_id);
        $this->assertSame('Navio Atlântica II', $item->location->name);
        $this->assertNull($item->asset->customer_location_id);
        $this->assertSame(0, $item->asset->locationMovements()->count());
        $this->assertSame('1 e 2 bar', $item->calibration_points);
        $this->assertNull($item->planned_mode);
        $items->dispatch('case-items-saved')->assertActionEnabled('submitRequest')
            ->callAction('submitRequest')->assertHasNoActionErrors()->assertSet('tab', 'itens')
            ->assertSee('Aguardando proposta')->assertSee('Iniciar proposta')->assertDontSee('Encaminhar ao comercial');
        $this->assertSame('completed', $request->refresh()->status->value);
    }

    public function test_case_item_type_registration_follows_the_owners_active_profile(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $request = $this->draftRequestWithDeadline();
        $member = $this->member;
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Empresa de teste', 'password');
        $this->activate($member->refresh());
        Filament::setTenant($member->tenant);
        $profile = $this->roleWith([PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::AssetsManage]);
        $editor = fn () => Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['execution_modes' => 'both']);
        $owner = $editor();
        $path = 'data.items.'.$owner->get('originalItem.key');
        $owner->set("$path.kind", 'type')->assertSee('Cadastrar tipo de equipamento')
            ->set("$path.asset_type_id", $this->data['items'][0]['asset_type_id'])->assertSee('Cadastrar novo serviço');
        $owner->set('data.items.'.$owner->get('originalItem.key').'.planned_mode', 'field')->assertSee('Cadastrar unidade ou instalação');
        app(SwitchActingMode::class)->execute($member->user, $profile->id, app(TenantContext::class)->modeStamp());
        $restricted = $editor();
        $path = 'data.items.'.$restricted->get('originalItem.key');
        $restricted->set("$path.kind", 'asset')->assertSee('Cadastrar equipamento do cliente')
            ->set("$path.kind", 'type')->assertDontSee('Cadastrar tipo de equipamento')
            ->set("$path.asset_type_id", $this->data['items'][0]['asset_type_id'])->assertDontSee('Cadastrar novo serviço');
        $restricted->set('data.items.'.$restricted->get('originalItem.key').'.planned_mode', 'field')
            ->assertSee('Local solicitado para o serviço')->assertDontSee('Cadastrar unidade ou instalação');
    }

    public function test_case_request_item_mode_can_follow_the_default_or_override_it_unless_the_service_is_fixed(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $both = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'requires_asset' => false, 'execution_modes' => 'both', 'compatibility_mode' => 'all']);
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'default_mode' => 'field', 'items' => [],
        ]);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $page->set("data.items.$key.kind", 'type')
            ->set("data.items.$key.asset_type_id", $this->data['items'][0]['asset_type_id'])
            ->assertSet("data.items.$key.service_id", null)->assertDontSee('Pontos de calibração')
            ->set("data.items.$key.service_id", $this->data['items'][0]['service_id'])
            ->assertSee('Modalidade definida pelo serviço.')->assertFormFieldIsDisabled("items.$key.planned_mode")
            ->set("data.items.$key.service_id", $both->id)->assertFormFieldIsEnabled("items.$key.planned_mode")
            ->assertSee('Campo (padrão)')->set("data.items.$key.planned_mode", 'laboratory')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame('laboratory', $request->items()->sole()->planned_mode);
        $this->assertSame('field', $request->refresh()->default_mode);
        $key = array_key_first($page->get('data.items'));
        $page->call('openItemDetails', $key)->assertSee('Definida neste item.')
            ->set("data.items.$key.planned_mode", null)->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertNull($request->items()->sole()->planned_mode);
    }

    public function test_case_items_quick_changes_are_isolated_and_drawer_saves_and_discards(): void
    {
        $this->requireAcceptance();
        $this->roleFor($this->member, PermissionKey::ServicesManage);
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'name' => 'Inspeção de teste', 'execution_modes' => 'both', 'active' => true])->id;
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'notes' => 'Dados da solicitação',
            'default_mode' => 'field', 'customer_location_id' => Customer::findOrFail($this->data['customer_id'])->locations()->sole()->id,
            'items' => [
                ['description' => 'Primeiro', 'service_id' => $service, 'quantity' => 1, 'negotiated_price' => '10.00'],
                ['description' => 'Segundo', 'quantity' => 2],
            ],
        ]);
        $page = fn () => Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true]);
        $this->captureCase(ServiceCase::sole(), 'itens-pedido');
        $stale = $page();
        $form = $page()->assertSee('Valor negociado')->assertDontSee('Contato, local, prazo e observações')
            ->assertDontSee('O que o cliente pediu?')->assertSee('R$ 10,00')->assertSee('Segundo');
        [$one, $two] = array_keys($form->get('data.items'));
        $form->set("data.items.$one.quantity", '0')->call('saveCaseItem', $one)
            ->assertHasErrors(["data.items.$one.quantity"])->assertSet("data.items.$one.quantity", '0')
            ->assertSet('originalItem', null);
        $form->set("data.items.$two.quantity", '6')->set("data.items.$one.quantity", '3')
            ->set("data.items.$one.negotiated_price", '12,50')->assertSee('R$ 37,50')
            ->call('saveCaseItem', $one)->assertHasNoErrors()->assertNotified('Item salvo')->assertNoRedirect();
        $this->assertSame(['3.000', '2.000'], $request->refresh()->items->pluck('quantity')->all());
        $this->assertSame('12.50', $request->items[0]->negotiated_price);
        $this->assertSame('Dados da solicitação', $request->notes);
        [$one, $two] = array_keys($form->get('data.items'));
        $form->assertSet("data.items.$two.quantity", '6')->call('openItemDetails', $two)->assertSee('O que o cliente pediu?')
            ->set("data.items.$two.description", 'Nova descrição')->call('cancelItemDetails')->callMountedAction()
            ->assertSet("data.items.$two.description", 'Segundo')->assertSet("data.items.$two.quantity", '6')
            ->call('openItemDetails', $two)->set("data.items.$two.description", 'Revisado')
            ->call('saveCaseItem', $two)->assertHasNoErrors()->assertSet('originalItem', null);
        $this->assertSame('Revisado', $request->refresh()->items[1]->description);
        $this->assertSame('6.000', $request->items[1]->quantity);
        $key = array_key_first($stale->get('data.items'));
        $stale->set("data.items.$key.quantity", '4')->call('saveCaseItem', $key)->assertNotified('Rascunho desatualizado');
        $this->assertSame('3.000', $request->refresh()->items[0]->quantity);
        $form->callAction(TestAction::make('add')->schemaComponent('items'))->assertDispatched('open-modal');
        $new = $form->get('originalItem.key');
        $form->set("data.items.$new.kind", 'none')->assertSee('O que o cliente pediu?')
            ->call('saveCaseItem', $new)->assertHasErrors(["data.items.$new.description"])
            ->set("data.items.$new.description", 'Terceiro')->call('saveCaseItem', $new)->assertHasNoErrors();
        $this->assertSame('Terceiro', $request->refresh()->items[2]->description);
        $form->callAction('removeCaseItem', arguments: ['key' => array_key_last($form->get('data.items'))])->assertHasNoErrors();
        $this->assertCount(2, $request->refresh()->items);
    }

    public function test_case_items_reject_full_form_saves_and_replaced_ids(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $page = fn () => Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true]);
        $page()->set('data.notes', 'Alteração indevida')->call('save')->assertForbidden();
        $form = $page();
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.$key.id", null)->call('saveCaseItem', $key)->assertForbidden();
        $this->assertSame(1, $request->refresh()->version);
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        $page()->assertNotFound();
    }

    public function test_case_items_draft_proposal_preserves_other_fields_and_header_edit_keeps_items(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $form = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($form->get('data.items'));
        $form->assertSet("data.items.$key.unit_price", '165,50')->set('data.payment_terms', 'Ignorar esta alteração')
            ->set("data.items.$key.unit_price", '123,45')->call('saveCaseItem', $key)
            ->assertHasNoErrors()->assertNotified('Item salvo');
        $this->assertSame('30 dias', $proposal->refresh()->draftRevision->payment_terms);
        Livewire::test(EditProposal::class, ['record' => $proposal->id])
            ->assertDontSee('Adicionar item')->assertDontSee('case-items-table')
            ->set('data.payment_terms', '15 dias')->call('save')->assertHasNoErrors();
        $this->assertSame('15 dias', $proposal->refresh()->draftRevision->payment_terms);
        $this->assertSame('123.45', $proposal->draftRevision->items->sole()->unit_price);
    }

    public function test_pricing_drawer_confirms_manual_amount_and_switches_to_the_exact_suggestion(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->classificationPrices()->createMany([
            ['classification' => 'non_accredited', 'suggested_price' => '150.00'],
            ['classification' => 'accredited', 'suggested_price' => '250.00'],
        ]);
        $this->data['items'][0]['unit_price'] = '140.00';
        $proposal = $this->proposalFromRequest();
        $this->captureCase(ServiceCase::sole(), 'itens-precos');
        $this->captureCase(ServiceCase::sole(), 'proposta-precos');
        $form = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($form->get('data.items'));
        $path = "data.items.$key";
        $form->call('openItemDetails', $key)
            ->assertSet("$path.price_source", 'manual')->assertSet("$path.suggested_price", '150.00')
            ->set("$path.classification_hint", 'accredited')
            ->assertSet("$path.unit_price", '140,00')->assertSet("$path.suggested_price", '250.00')
            ->assertSee('Manter valor negociado')->assertSee('Usar preço sugerido')
            ->call('cancelItemDetails')->assertActionMounted('discardItemDetails')->callMountedAction()
            ->assertSet("$path.classification_hint", 'non_accredited')->assertSet("$path.suggested_price", '150.00')
            ->assertSet("$path.unit_price", '140,00')->assertSet("$path.price_source", 'manual')
            ->call('openItemDetails', $key)->set("$path.classification_hint", 'accredited')
            ->call('saveCaseItem', $key)->assertHasErrors(["$path.unit_price"])
            ->set("$path.price_resolution", 'keep')->call('saveCaseItem', $key)->assertHasNoErrors();
        $line = $proposal->refresh()->draftRevision->items->sole();
        $this->assertSame(['accredited', '140.00', '250.00', 'manual'], [$line->classification_hint, $line->unit_price, $line->suggested_price, $line->price_source]);
        $key = array_key_first($form->get('data.items'));
        $path = "data.items.$key";
        $form->call('openItemDetails', $key)->set("$path.price_resolution", 'automatic')
            ->assertSet("$path.unit_price", '250.00')
            ->set("$path.classification_hint", 'not_applicable')->assertSet("$path.unit_price", null)
            ->set("$path.classification_hint", 'non_accredited')->assertSet("$path.unit_price", '150.00')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $line = $proposal->refresh()->draftRevision->items->sole();
        $this->assertSame(['non_accredited', '150.00', 'automatic'], [$line->classification_hint, $line->unit_price, $line->price_source]);
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.$key.unit_price", '140,00')->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame('manual', $proposal->refresh()->draftRevision->items->sole()->price_source);
    }

    public function test_pricing_unclassified_line_blocks_the_bar_sheet_and_direct_issue(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['items'][] = ['classification_hint' => null] + $this->data['items'][0];
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        foreach (['itens', 'proposta'] as $tab) {
            Livewire::withQueryParams(['aba' => $tab, 'subaba' => 'visualizar'])
                ->test(ViewServiceCase::class, ['record' => $case->id])
                ->assertSee('Itens a confirmar: 2')->assertActionHidden('issue');
        }
        $this->invalid(fn () => $this->issue($proposal), 'revision');
        $this->assertNull($proposal->refresh()->document_number_id);
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_pricing_validates_reference_and_requires_classification_before_number_reservation(): void
    {
        $this->requireAcceptance();
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->update(['requires_document' => true]);
        $service->classificationPrices()->create(['classification' => 'accredited', 'suggested_price' => '250.00']);
        $this->data['items'][0]['classification_hint'] = null;
        $proposal = $this->proposalFromRequest();
        $original = $proposal->fingerprint();
        $data = $proposal->draftData();
        $save = fn (array $changes) => app(SaveProposalDraft::class)->execute($this->member->user, array_replace_recursive($data, ['items' => [$changes]]), $proposal, $original);
        $this->assertStringContainsString('Itens a confirmar: 1', $proposal->draftRevision->reviewWarning());
        $this->invalid(fn () => $this->issue($proposal), 'revision');
        $this->invalid(fn () => $save(['classification_hint' => 'invalid']), 'items.0.classification_hint');
        $this->invalid(fn () => $save(['classification_hint' => 'accredited']), 'items.0.unit_price');
        $this->invalid(fn () => $save(['classification_hint' => 'accredited', 'price_choice' => 'automatic', 'suggested_price' => '165.50']), 'items.0.unit_price');
        $proposal = $save(['classification_hint' => 'not_applicable', 'price_choice' => 'keep', 'price_source' => 'automatic', 'suggested_price' => '4.00']);
        $this->assertSame('manual', $proposal->draftRevision->items->sole()->price_source);
        $this->assertNull($proposal->draftRevision->items->sole()->suggested_price);
        $this->invalid(fn () => $this->issue($proposal), 'revision');
        $this->invalid(fn () => $save(['classification_hint' => 'accredited', 'price_choice' => 'keep']), 'revision');
        $this->assertSame(0, DocumentNumber::count());
        $service->documentDefaults()->create(['classification' => 'not_applicable', 'document_kind' => 'report', 'generation_mode' => 'imported']);
        $this->assertNull($proposal->draftRevision->reviewWarning());
    }

    public function test_pricing_preserves_both_lines_when_catalog_changes_and_rejects_a_stale_only_classification_edit(): void
    {
        $this->requireAcceptance();
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->classificationPrices()->createMany([
            ['classification' => 'non_accredited', 'suggested_price' => '150.00'],
            ['classification' => 'accredited', 'suggested_price' => '250.00'],
        ]);
        $line = $this->data['items'][0];
        $this->data['items'] = [
            ['classification_hint' => 'accredited', 'quantity' => '2', 'unit_price' => '250', 'discount' => '20'] + $line,
            ['quantity' => '1', 'unit_price' => '150', 'discount' => '0', 'price_choice' => 'manual'] + $line,
        ];
        $proposal = $this->proposalFromRequest();
        $this->assertSame('630.00', $proposal->draftRevision->grand_total);
        $service->update(['default_classification' => null]);
        $service->classificationPrices()->update(['suggested_price' => '0.00']);
        $save = app(SaveProposalDraft::class);
        $proposal = $save->execute($this->member->user, $proposal->draftData(), $proposal, $proposal->fingerprint());
        $items = $proposal->draftRevision->items;
        $this->assertSame(['250.00', '150.00'], $items->pluck('suggested_price')->all());
        $this->assertSame(['automatic', 'manual'], $items->pluck('price_source')->all());
        $this->assertSame(['480.00', '150.00'], $items->pluck('line_total')->all());
        $prior = $proposal->fingerprint();
        $data = $proposal->draftData();
        $data['items'][1]['classification_hint'] = 'accredited';
        $data['items'][1]['price_choice'] = 'keep';
        $proposal = $save->execute($this->member->user, $data, $proposal, $prior);
        $this->assertSame('0.00', $proposal->draftRevision->items->last()->suggested_price);
        $this->invalid(fn () => app(IssueProposalRevision::class)->execute($this->member->user, $proposal, $proposal->draftRevision->id, $prior), 'revision');
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_pricing_new_pending_line_keeps_its_confirmed_reference_before_revision_creation(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $price = $service->classificationPrices()->create(['classification' => 'accredited', 'suggested_price' => '250.00']);
        $proposal = $this->issue($this->proposalFromRequest());
        $data = ['customer_id' => $proposal->customer_id] + $proposal->currentRevision->formData();
        $data['items'][] = ['classification_hint' => 'accredited', 'unit_price' => '250.00'] + $this->data['items'][0];
        $case = $this->confirmCommercial(ServiceCase::sole(), $data);
        $price->update(['suggested_price' => '320.00']);
        $data = ['customer_id' => $proposal->customer_id] + $case->commercial_changes['data'];
        $data['delivery_terms'] = '90 dias';
        $edit = app(EditCase::class);
        $case = $edit->commercial($actor, $case->id, $case->version, $proposal->current_revision_id, $data);
        $edit->prepare($actor, $case->id, $case->version, true, 'Incluir novo item');
        $item = $proposal->refresh()->draftRevision->items->last();
        $this->assertSame(['accredited', '250.00', '250.00', 'automatic'], [$item->classification_hint, $item->suggested_price, $item->unit_price, $item->price_source]);
    }

    public function test_pricing_classification_alone_requires_a_new_accepted_plan_and_preserves_the_previous_revision(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $base = $proposal->refresh()->currentRevision;
        $data = ['customer_id' => $proposal->customer_id] + $base->formData();
        $data['items'][0]['classification_hint'] = 'accredited';
        $data['items'][0]['price_choice'] = 'keep';
        $case = $this->confirmCommercial(ServiceCase::sole(), $data, true);
        app(EditCase::class)->prepare($actor, $case->id, $case->version, true, 'Rever classificação');
        $proposal = $this->issue($proposal->refresh());
        $this->assertSame($base->grand_total, $proposal->currentRevision->grand_total);
        $this->assertSame('non_accredited', $base->fresh()->items->sole()->classification_hint);
        $this->assertSame('accredited', $proposal->currentRevision->items->sole()->classification_hint);
        $this->assertNull($order->refresh()->draftRevision);
        $this->approve($proposal);
        $this->assertSame('non_accredited', $order->refresh()->releasedRevision->items->sole()->classification_hint);
        $draft = $order->draftRevision;
        $this->assertSame('accredited', $draft->items->sole()->classification_hint);
        $released = app(ReleaseWorkOrderRevision::class)->execute($actor, $order, $draft->id, $draft->fingerprint(), []);
        $this->assertSame('accredited', $released->items->sole()->classification_hint);
        $this->assertSame(1, WorkOrder::count());
    }

    public function test_case_item_preserves_the_accepted_classification_when_the_catalog_changes(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->update(['default_classification' => 'accredited']);
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $service->update(['default_classification' => 'non_accredited']);

        $commercial = Livewire::test(EditCaseProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true])->assertOk();
        $commercial->call('openItemDetails', array_key_first($commercial->get('data.items')))
            ->assertSet('data.items.'.array_key_first($commercial->get('data.items')).'.classification_hint', 'accredited')->assertSee('Padrão do serviço: Não acreditado');
        Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'caseItemsOnly' => true])->assertForbidden();

        $planner = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($planner);
        $this->roleFor($planner, PermissionKey::WorkOrdersManage);
        $this->actingAs($planner->user);
        Filament::setTenant($planner->tenant);
        $editor = Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'caseItemsOnly' => true])->assertOk();
        $editor->call('openItemDetails', array_key_first($editor->get('data.items')))
            ->assertSee('Classificação prevista · Acreditado')->assertDontSee('Classificação prevista · Não acreditado')
            ->assertDontSee('Valor unitário');
    }

    public function test_case_items_draft_order_uses_the_plan_without_prices(): void
    {
        $this->enableCases();
        $this->actingAs($this->member->user);
        Filament::setTenant($this->member->tenant->refresh());
        $order = app(SaveDirectWorkOrder::class)->execute($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'registration_key' => (string) Str::uuid(),
            'direct_reason' => 'Atendimento local autorizado', 'items' => [],
        ]);
        $form = Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'caseItemsOnly' => true])
            ->assertSee('Adicionar item')->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $form->get('originalItem.key');
        $form->set("data.items.$key.service_id", $this->data['items'][0]['service_id'])
            ->assertSee('Classificação prevista · Não acreditado')
            ->set("data.items.$key.asset_type_id", $this->data['items'][0]['asset_type_id'])
            ->set("data.items.$key.location_kind", 'own_laboratory')
            ->call('saveCaseItem', $key)->assertHasNoErrors()->assertNotified('Item salvo')
            ->assertSee('Manômetro fictício CT-03')->assertDontSee('Valor negociado')->assertDontSee('Valor unitário');
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.$key.quantity", '3')->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertEquals(3, $order->refresh()->initialRevision->items->sole()->quantity);
    }

    public function test_case_items_are_read_only_after_submission_even_for_managers(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->submittedRequest();
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])->assertForbidden();
        Livewire::withQueryParams(['aba' => 'itens'])->test(ViewServiceCase::class, ['record' => ServiceCase::sole()->id])
            ->assertSee('Solicitação de teste')->assertDontSee('Adicionar item')->assertSee('Iniciar proposta');
    }

    private function draftRequestWithDeadline(): CustomerRequest
    {
        $customer = Customer::findOrFail($this->data['customer_id']);
        $contact = $customer->contacts()->create(['name' => 'Solicitante de teste']);

        return app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $customer->id, 'customer_contact_id' => $contact->id, 'desired_date' => '2027-01-15',
            'notes' => 'Conferir o pedido de compra antes do orçamento.',
            'items' => [['description' => 'Inspeção de teste', 'quantity' => 1]],
        ]);
    }

    public function test_case_request_details_respect_the_owners_active_profile(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $request = $this->draftRequestWithDeadline();
        $case = ServiceCase::sole();
        $member = $this->member;
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Empresa de teste', 'password');
        $this->activate($member->refresh());
        Filament::setTenant($member->tenant);
        $profile = $this->roleWith([PermissionKey::CustomerRequestsView]);
        $page = fn () => Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $other = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $other->contacts()->create(['name' => 'Contato externo', 'email' => 'externo@example.test']);
        $request->customer->contacts()->create(['name' => 'Financeiro', 'email' => 'contato@example.test', 'phones' => [['country' => 'BR', 'number' => '5511999998888']]]);
        $page()->assertDontSee('data-request-editor')->assertSee('Solicitante de teste')->assertSee('Ver dados do cliente')
            ->mountAction('customerDetails')->assertMountedActionModalSee(['Telefones', '+55 11 99999-8888', 'contato@example.test'])
            ->assertMountedActionModalDontSee('externo@example.test')->unmountAction()
            ->callAction('editRequest')->assertSee('data-request-editor')->assertDontSee('Ver dados do cliente');
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true]);
        app(SwitchActingMode::class)->execute($member->user, $profile->id, app(TenantContext::class)->modeStamp());
        $page()->assertActionHidden('customerDetails')->assertActionHidden('editRequest')->assertDontSee('data-request-editor')->assertDontSee('Data desejada pelo cliente')->assertDontSee('15/01/2027');
        $editor->call('save')->assertStatus(409);
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true])->assertForbidden();
        $this->assertSame($request->version, $request->fresh()->version);
    }

    public function test_case_details_require_an_active_requester_from_the_same_customer_even_on_older_requests(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $request = app(ManageCustomerRequests::class)->save($actor, [
            'customer_id' => $this->data['customer_id'], 'items' => [['description' => 'Teste', 'quantity' => 1]],
        ]);
        Livewire::test(ViewServiceCase::class, ['record' => ServiceCase::sole()->id])->assertActionDisabled('submitRequest')->assertSee('Selecione um solicitante ativo');
        $this->invalid(fn () => app(ManageCustomerRequests::class)->submit($actor, $request, $request->version), 'customer_contact_id');
        $customers = app(ManageCustomers::class);
        $other = $customers->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $foreign = $other->contacts()->create(['name' => 'Outro solicitante']);
        $inactive = $request->customer->contacts()->create(['name' => 'Contato desativado']);
        $customers->changeStatus($actor, $request->customer, false, $inactive);
        $manage = app(ManageCustomerRequests::class);
        $save = fn (array $data) => $manage->saveCaseDetails($actor, $request, $request->version, $data);
        foreach ([[], ['customer_contact_id' => null], ['customer_contact_id' => $foreign->id], ['customer_contact_id' => $inactive->id]] as $data) {
            $this->invalid(fn () => $save($data), 'customer_contact_id');
        }
        $this->assertSame($request->version, $request->fresh()->version);
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true])
            ->assertSee('Nenhum contato ativo')->call('save')->assertHasFormErrors(['customer_contact_id' => 'required']);
        $editor->callAction(TestAction::make('registerContact')->schemaComponent('customer_contact_id'), ['name' => 'Novo contato'])
            ->assertHasNoActionErrors()->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame('Novo contato', $request->refresh()->contact->name);
        $this->assertSame('draft', $request->status->value);
        $customers->changeStatus($actor, $request->customer, false, $request->contact);
        $this->invalid(fn () => $manage->submit($actor, $request, $request->version), 'customer_contact_id');
        $customers->changeStatus($actor, $request->customer, true, $request->contact->refresh());
        $manage->submit($actor, $request, $request->version);
        $this->assertSame('completed', $request->refresh()->status->value);
    }

    public function test_case_request_details_save_without_transition_or_item_edits(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $item = $request->items->sole();
        $editor = fn () => Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true]);
        $stale = $editor();
        $page = $editor()->assertSee('Salvar')->assertDontSee('Salvar rascunho')->assertDontSee('Salvar e gerar proposta')
            ->assertDontSee('Encaminhar ao comercial')->assertDontSee('Cancelar')->assertDontSee('Inspeção de teste')
            ->assertFormFieldIsDisabled('customer_id')->assertFormFieldIsEnabled('customer_contact_id')
            ->assertFormFieldIsEnabled('customer_location_id')->assertFormFieldIsEnabled('default_mode')
            ->assertFormFieldDoesNotExist('desired_date')->assertDontSee('2027-01-15');
        $page->set('data.notes', 'Conferir no cais')->set('data.customer_contact_id', 99999999)
            ->call('save')->assertHasErrors(['data.customer_contact_id'])->assertSet('data.notes', 'Conferir no cais');
        $this->assertSame($request->version, $request->fresh()->version);
        $page->set('data.customer_contact_id', null)->call('save')->assertHasFormErrors(['customer_contact_id' => 'required'])
            ->assertSee('Selecione um solicitante para salvar o atendimento.')->assertSet('data.notes', 'Conferir no cais');
        $this->assertSame($request->version, $request->fresh()->version);
        $page->set('data.customer_contact_id', $request->customer_contact_id)->set('data.default_mode', 'field')
            ->set('data.desired_date', '2029-11-11')->set('data.items', [['quantity' => 200]])->call('save')->assertHasNoErrors()
            ->assertRedirect(ServiceCaseResource::forSource($request));
        $this->assertSame('draft', $request->refresh()->status->value);
        $this->assertSame('field', $request->default_mode);
        $this->assertSame('2027-01-15', $request->desired_date->toDateString());
        $this->assertSame('Conferir no cais', $request->notes);
        $this->assertSame($item->id, $request->items->sole()->id);
        $this->assertSame($item->quantity, $request->items->sole()->quantity);
        $stale->set('data.notes', 'Versão antiga')->call('save')->assertNoRedirect()->assertNotified('Rascunho desatualizado');
        $editor()->call('saveAndSubmit')->assertForbidden();
        $editor()->call('saveAndGenerate')->assertForbidden();
        $this->assertSame('Conferir no cais', $request->refresh()->notes);
        app(ManageCustomerRequests::class)->submit($this->member->user, $request, $request->version);
        $editor()->assertForbidden();
        $this->assertSame('Conferir no cais', $request->refresh()->notes);
        $this->assertSame('completed', $request->status->value);
        $this->assertSame(0, Proposal::count());
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_case_manages_request_attachments_and_transitions_on_the_same_tab(): void
    {
        $this->requireAcceptance();
        $this->roleFor($this->member, PermissionKey::CustomerRequestsCancel);
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $case = ServiceCase::sole();
        $page = fn () => Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertSee('Nenhum arquivo anexado.')->assertDontSee('Data desejada pelo cliente')->assertDontSee('2027-01-15')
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
        $this->assertCaseStage($current->html(), 'Solicitação em rascunho');
        $current->callAction('submitRequest')->assertNoRedirect()->assertSet('tab', 'atendimento')
            ->assertSee('Aguardando proposta')->assertSee('Iniciar proposta')->assertSee('Pedido de compra.pdf')
            ->assertDontSee('Anexar arquivo')->assertDontSee('Encaminhar ao comercial');
        $this->assertCaseStage($current->html(), 'Aguardando proposta');
        $page()->assertActionHidden('attach')->assertActionHidden('submitRequest')->assertActionHidden('cancelRequest')
            ->assertActionHidden('editRequest')->set('tab', 'historico')
            ->assertSee('Anexo registrado')->assertSee('Encaminhado ao comercial')->assertDontSee('Pedido cancelado');
        $this->get($download)->assertOk()->assertContent($this->bytes);
    }

    public function test_case_attachments_obey_request_view_and_manage_permissions(): void
    {
        $this->requireAcceptance();
        $this->roleFor($this->member, PermissionKey::CustomerRequestsCancel);
        $this->enableCases();
        $request = $this->draftRequestWithDeadline();
        $file = app(PrivateFiles::class)->attachRequestFile($this->member->user, $request, UploadedFile::fake()->createWithContent('Pedido de compra.pdf', $this->bytes));
        $case = ServiceCase::sole();
        $customers = app(ManageCustomers::class);
        $actor = $this->member->user;
        $customer = $customers->save($actor, $request->customer, [
            'person_type' => 'company', 'legal_name' => 'Brisa Naval Engenharia Ltda.', 'trade_name' => 'Brisa Naval',
            'tax_id' => '12.345.678/0001-95', 'email' => 'compras@example.test',
            'phones' => [['country' => 'BR', 'number' => '1133334444']],
            'primary_address' => ['street' => 'Rua das Marés', 'number' => '120', 'city' => 'Santos', 'state' => 'SP', 'postal_code' => '11000-000'],
            'notes' => 'Enviar as propostas ao setor de compras.',
        ]);
        $customers->saveContact($actor, $customer, $request->contact, [
            'name' => 'Ana Martins', 'position' => 'Compras', 'email' => 'ana@example.test',
            'phones' => [['country' => 'BR', 'number' => '11999998888']], 'notes' => 'Disponível pela manhã.',
        ]);
        $customers->saveLocation($actor, $customer, $customer->locations()->whereKeyNot($customer->primary_location_id)->sole(), [
            'name' => 'Unidade Portuária', 'type' => 'site', 'address' => ['street' => 'Avenida do Porto', 'number' => '15'],
            'responsible_name' => 'Rafael Lopes', 'external_code' => 'UN-02', 'phone' => '(11) 3333-5555',
            'email' => 'porto@example.test', 'notes' => 'Acesso pela portaria 2.',
        ]);
        $this->captureCase($case, 'pedido');
        Filament::setTenant($this->member->tenant->refresh());
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertDontSee('compras@example.test')->mountAction('customerDetails')
            ->assertMountedActionModalSee(['Brisa Naval', 'Pessoa jurídica', '12.345.678/0001-95', 'compras@example.test',
                'Rua das Marés, 120', 'Enviar as propostas ao setor de compras.', 'Disponível pela manhã.', 'ana@example.test',
                'Unidade Portuária', 'UN-02', 'Rafael Lopes', 'porto@example.test', 'Acesso pela portaria 2.']);
        $viewer = TenantMembership::factory()->for($this->member->tenant->refresh())->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])->assertSee('Pedido de compra.pdf')->assertDontSee('data-request-editor')
            ->assertActionHidden('customerDetails')->assertDontSee('compras@example.test')
            ->assertActionHidden('attach')->assertActionHidden('submitRequest')->assertActionHidden('cancelRequest')
            ->set('tab', 'itens')->assertSee('Inspeção de teste')->assertDontSee('Editar item 01')
            ->assertDontSee('Valor negociado')->assertDontSee('Adicionar item')->assertDontSee('Encaminhar ao comercial');
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])->assertForbidden();
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true])->assertForbidden();
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true])->assertNotFound();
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
        $page()->assertSee('Ordem de serviço ainda não criada')->assertSee('aceite do cliente')
            ->assertDontSee('Gerar OS')->assertDontSee('FM-COM-002')->assertDontSee('data-sheet-zoom')
            ->assertDontSee('operacional@example.test')->assertDontSee('ORDEM DE SERVIÇO Nº')->assertDontSee('MAN-01, MAN-02')
            ->assertDontSee('Informação apenas comercial')->assertDontSee('R$')->assertActionHidden('release');
        $this->assertSame(0, WorkOrder::count());
        $this->assertSame(1, DocumentNumber::count());
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $page()->assertSee('Completar planejamento')->assertDontSee('Imprimir OS')->assertSee('Complete o responsável e o escopo')->assertActionDisabled('release')
            ->assertSee('FM-COM-002')->assertSee('Rua do Cliente')->assertSee('operacional@example.test')
            ->assertSee('ORDEM DE SERVIÇO Nº 14757')->assertSee('MAN-01, MAN-02')->assertSee('Não acreditado')
            ->assertDontSee('Ordem de serviço ainda não criada');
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
        $page()->assertSee('Revisão 00 · Liberada')->assertSee('Imprimir OS')->assertDontSee('Editar planejamento')->assertSee('Calibração anual')->assertDontSee('Gerar OS')
            ->assertDontSee('Informação apenas comercial')->assertActionHidden('release');
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame(2, DocumentNumber::count());
    }

    public function test_case_order_sheet_prints_for_a_technician_even_when_the_pdf_fails(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        $tenant = $this->member->tenant->refresh();
        $line = $this->data['items'][0];
        $this->data['items'] = array_map(fn ($i) => ['description' => 'Manômetro '.$i] + $line, range(1, 21));
        $this->approve($this->issue(app(SaveProposalDraft::class)->execute($actor, $this->data)));
        $case = ServiceCase::sole();
        $order = WorkOrder::sole();
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $url = route('work-orders.print', ['tenant' => $tenant->slug, 'case' => $case, 'revision' => $order->draftRevision]);
        $this->get($url)->assertConflict();
        $this->activate($this->member);
        app(PdfRenderer::class)->shouldReceive('renderOrder')->once()->andThrow(new \RuntimeException('Falha simulada'));
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $document = $order->releasedRevision->document;
        $this->assertNull($document->refresh()->stored_file_id);
        $technician = TenantMembership::factory()->for($tenant)->create();
        $this->activate($technician);
        $this->roleFor($technician, PermissionKey::ExecutionsRecord);
        $this->actingAs($technician->user);
        Filament::setTenant($tenant);
        $this->assertTrue($technician->user->can('recordExecution', $order));
        Livewire::withQueryParams(['aba' => 'os'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Imprimir OS')->assertSee($url)->assertSee('Manômetro 21')->assertDontSee('R$');
        $response = $this->get($url)->assertOk()->assertSee('Via operacional · Revisão 00')
            ->assertSee('FM-COM-002')->assertSee('Manômetro 21')->assertDontSee('R$')->assertDontSee('165.50');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $browser = new Process(['node', base_path('tests/Browser/work-order-print.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null,
            $response->getContent(), 45);
        $bytes = $browser->mustRun()->getOutput();
        $this->assertSame(2, app(PdfValidator::class)->inspect($bytes)->getPageCount());
        $this->get(route('work-orders.print', [$tenant->slug, $case->id, $order->current_released_revision_id + 1]))->assertConflict();

        $reader = TenantMembership::factory()->for($tenant)->create();
        $this->activate($reader);
        $this->roleFor($reader, PermissionKey::ProposalsManage);
        $this->actingAs($reader->user)->get($url)->assertForbidden();
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ExecutionsRecord);
        $this->actingAs($foreign->user)->get(route('work-orders.print', [$foreign->tenant->slug, $case->id, $order->current_released_revision_id]))->assertNotFound();
        $this->activate($this->member);
        $this->assertNull($document->refresh()->stored_file_id);
        $this->roleFor($this->member, PermissionKey::WorkOrdersCancel);
        app(CancelWorkOrder::class)->execute($actor, $case->id, $case->refresh()->version, $order->current_released_revision_id, 'Desistência');
        $this->actingAs($actor)->get($url)->assertConflict();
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

    public function test_case_order_sheet_paginates_an_existing_order_without_creating_another(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        $line = $this->data['items'][0];
        Service::findOrFail($line['service_id'])->update(['name' => 'Calibração']);
        $this->data['items'] = array_map(fn ($i) => ['description' => 'Instrumento de teste '.$i] + $line, range(1, 21));
        $proposal = app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $this->approve($this->issue($proposal));
        $case = ServiceCase::sole();
        $this->captureCase($case, 'os-longa');
        Livewire::withQueryParams(['aba' => 'os'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Instrumento de teste 21')->assertDontSee('R$')->assertActionDisabled('release');
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame(1, DocumentNumber::count());
    }

    public function test_case_proposal_read_only_access_cannot_open_the_form_even_by_url(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $reader = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($reader);
        $this->roleFor($reader, PermissionKey::ProposalsRecordDecision);
        $this->actingAs($reader->user);
        Filament::setTenant($reader->tenant);
        $this->get('/app/'.$reader->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta&subaba=informacoes')
            ->assertOk()->assertSee('FM-COM-001')->assertDontSee('data-proposal-editor')
            ->assertDontSee('Salvar rascunho')->assertDontSee('Gerar proposta');
    }

    public function test_case_proposal_card_applies_changes_locally_until_the_form_is_saved(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['default_classification' => 'accredited']);
        $this->data['items'][] = $this->data['items'][0];
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $this->captureCase($case, 'proposta-equipamentos');
        $params = ['record' => $proposal->id, 'proposalCaseId' => $case->id];
        $form = Livewire::test(EditProposal::class, $params)->assertSee('case-items-table')
            ->assertDontSee('send-items-table')->assertDontSee('saveCaseItem(')->assertSee('Valor unitário');
        [$one, $two] = array_keys($form->get('data.items'));
        $form->set('data.payment_terms', 'À vista')
            ->set("data.items.$one.quantity", '2')->set("data.items.$one.unit_price", '125,50')
            ->call('openItemDetails', $one)->assertDispatched('open-modal', id: 'case-item-drawer')
            ->assertSeeInOrder(['Por tipo', 'Equipamento do cliente', 'Tipo de equipamento'])
            ->assertSee('Aplicar')->assertSee('Desconto do item')->assertDontSee('Salvar item')
            ->set("data.items.$one.technical_instructions", 'Conferir a escala')
            ->set("data.items.$one.notes", 'Entrega combinada')
            ->set("data.items.$one.discount", '1,50')->call('applyItemDetails')
            ->assertSet('originalItem', null)->assertSee('R$ 249,50')->assertSee('R$ 3.459,50')
            ->call('openItemDetails', $one)->set("data.items.$one.kind", 'asset')
            ->assertSeeInOrder(['Por tipo', 'Sem equipamento', 'Equipamento do cliente'])
            ->set("data.items.$one.discount", '3,00')
            ->set("data.items.$one.notes", 'Descartar alteração')
            ->call('cancelItemDetails')->assertActionMounted('discardItemDetails')->callMountedAction()
            ->assertSet("data.items.$one.kind", 'type')
            ->assertSet("data.items.$one.discount", '1,50')->assertSet("data.items.$one.notes", 'Entrega combinada')
            ->callAction(TestAction::make('add')->schemaComponent('items'))->assertSet('originalItem.new', true)
            ->assertSee('Aplicar')->assertDontSee('Desconto do item')
            ->assertDontSee('Instruções técnicas')->assertDontSee('Observações comerciais')
            ->call('cancelItemDetails')->assertCount('data.items', 2)
            ->callAction(TestAction::make('delete')->schemaComponent('items')->arguments(['item' => $two]))
            ->assertCount('data.items', 1)->assertSet('data.payment_terms', 'À vista')->assertHasNoErrors();
        $this->assertCount(2, $proposal->refresh()->draftRevision->items);
        $this->assertSame('30 dias', $proposal->draftRevision->payment_terms);
        $this->assertSame('165.50', $proposal->draftRevision->items->first()->unit_price);

        $form->call('save')->assertHasNoErrors()->assertRedirect();
        $draft = $proposal->refresh()->draftRevision;
        $this->assertSame('À vista', $draft->payment_terms);
        $this->assertSame('249.50', $draft->grand_total);
        $this->assertSame('Conferir a escala', $draft->items->sole()->technical_instructions);
        $this->assertSame('Entrega combinada', $draft->items->sole()->notes);
        $this->assertSame('1.50', $draft->items->sole()->discount);
        $this->assertSame('125.50', $draft->items->sole()->unit_price);
        $this->assertSame('2.000', $draft->items->sole()->quantity);
    }

    public function test_case_start_proposal_copies_the_confirmed_request_once_without_issuing_it(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $customer = Customer::findOrFail($this->data['customer_id']);
        $line = $this->data['items'][0];
        Service::findOrFail($line['service_id'])->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '75.50']);
        $manage = app(ManageCustomerRequests::class);
        $draft = $manage->save($actor, [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->create(['name' => 'Ana'])->id,
            'customer_location_id' => $customer->locations()->firstOrFail()->id, 'default_mode' => 'laboratory',
            'notes' => 'Conferir prazo', 'items' => [[
                'service_id' => $line['service_id'], 'asset_type_id' => $line['asset_type_id'],
                'quantity' => '2', 'tag' => 'TAG-01', 'notes' => 'Faixa especial',
            ]],
        ]);
        $case = ServiceCase::sole();
        $this->assertDenied(fn () => app(ConvertCustomerRequest::class)->start($actor, $case));
        $request = $manage->submit($actor, $draft, $draft->version);
        $original = $request->draftData(true);
        $convert = app(ConvertCustomerRequest::class);
        $this->captureCase($case, 'iniciar-proposta');
        if (! env('CASE_START_SCREENSHOTS')) {
            Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'informacoes'])
                ->test(ViewServiceCase::class, ['record' => $case->id])->assertDontSee('data-proposal-editor')
                ->callAction('startProposal')->assertNotified('Proposta criada em rascunho')->assertRedirect();
        }
        $this->invalid(fn () => $convert->start($actor, $case), 'source');
        $proposal = Proposal::sole();
        $this->assertSame($proposal->id, $case->refresh()->proposal_id);
        $revision = $proposal->draftRevision;
        $item = $revision->items->sole();
        $this->assertSame($request->customer_id, $proposal->customer_id);
        $this->assertSame($request->customer_contact_id, $revision->customer_contact_id);
        $this->assertSame($request->customer_location_id, $revision->customer_location_id);
        $this->assertSame('Conferir prazo', $revision->notes);
        $this->assertSame($line['service_id'], $item->service_id);
        $this->assertSame($line['asset_type_id'], $item->asset_type_id);
        $this->assertSame('laboratory', $item->planned_mode);
        $this->assertStringContainsString('TAG-01', $item->technical_instructions);
        $this->assertSame('75.50', $item->unit_price);
        $this->assertSame('151.00', $revision->grand_total);
        $this->assertFalse($item->needs_completion);
        $this->assertSame($original, $request->refresh()->draftData(true));
        $this->assertSame('completed', $request->status->value);
        $this->assertSame(0, DocumentNumber::count());
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->assertActionHidden('startProposal')
            ->assertSee('Proposta em elaboração')->assertDontSee('Aguardando proposta');
    }

    public function test_case_start_proposal_requires_conversion_and_cannot_cross_companies(): void
    {
        $this->enableCases();
        $this->submittedRequest();
        $case = ServiceCase::sole();
        $reader = TenantMembership::factory()->for($this->member->tenant->refresh())->create();
        $this->activate($reader);
        $this->roleFor($reader, PermissionKey::CustomerRequestsView, PermissionKey::ProposalsManage);
        $this->actingAs($reader->user);
        Filament::setTenant($reader->tenant);
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->assertActionHidden('startProposal')
            ->assertDontSee('Iniciar proposta');
        $this->assertDenied(fn () => app(ConvertCustomerRequest::class)->start($reader->user, $case));
        $this->assertSame(0, Proposal::count());
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage);
        $this->assertDenied(fn () => app(ConvertCustomerRequest::class)->start($foreign->user, $case));
    }

    public function test_case_start_proposal_blocks_early_edits_and_creates_an_incomplete_draft_from_text(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->submittedRequest();
        $case = ServiceCase::sole();
        $preview = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'visualizar']);
        $editor = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'informacoes']);
        Livewire::test(CreateProposal::class, ['proposalCaseId' => $case->id])->assertForbidden();
        Livewire::withQueryParams(['source_request' => $request->id])->test(CreateProposal::class)->assertForbidden();
        $this->assertSame(0, Proposal::count());
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->assertActionEnabled('startProposal')
            ->callAction('startProposal')->assertHasNoActionErrors()->assertRedirect($editor);
        $proposal = $case->refresh()->proposal;
        $draft = $proposal->draftRevision;
        $this->assertSame('draft', $draft->status);
        $this->assertSame($request->customer_contact_id, $draft->customer_contact_id);
        $this->assertSame($request->items->sole()->id, $draft->items->sole()->source_request_item_id);
        $this->assertTrue($draft->items->sole()->needs_completion);
        $this->assertNull($draft->items->sole()->unit_price);
        $this->assertNull($draft->items->sole()->service_id);
        $this->invalid(fn () => $this->issue($proposal), 'revision');
        $this->invalid(fn () => app(IssueProposalRevision::class)->preview($this->member->user, $proposal, $draft->id), 'revision');
        $this->assertSame(0, DocumentNumber::count());
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertSee('Complete os itens importados')
            ->assertActionHidden('preview')->assertActionHidden('issue');
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Total a definir')->assertDontSee('Total em elaboração · R$ 0,00');
        $this->get($editor)->assertOk()->assertSee('Proposta em elaboração')->assertSee('data-proposal-editor')->assertSee('Salvar rascunho');
        $this->get($preview)->assertOk()->assertSee('Solicitação de teste')->assertSee('Complete os itens importados');
    }

    public function test_case_proposal_form_completes_imported_items_before_emission(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->submittedRequest();
        $case = ServiceCase::sole();
        $proposal = app(ConvertCustomerRequest::class)->start($this->member->user, $case);
        $this->captureCase($case, 'proposta-informacoes');
        $preview = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'visualizar']);
        $form = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'proposalCaseId' => $case->id]);
        $key = array_key_first($form->get('data.items'));
        $form->assertSet('data.items.'.$key.'.description', 'Solicitação de teste')->set('data.payment_terms', 'Pagamento na entrega')->call('saveAndPreview')
            ->assertHasErrors()->assertNoRedirect()->assertSet('data.payment_terms', 'Pagamento na entrega');
        $this->assertTrue($proposal->refresh()->draftRevision->items->sole()->needs_completion);
        $form->call('openItemDetails', $key)->assertSee('Aplicar')
            ->assertDontSee('Consultar item da solicitação')
            ->assertSet("data.items.$key.source_request_item_id", $request->items->sole()->id)
            ->assertSet('data.items.'.$key.'.kind', 'none')
            ->set('data.items.'.$key.'.kind', 'type')
            ->set('data.items.'.$key.'.asset_type_id', $this->data['items'][0]['asset_type_id'])
            ->assertSet('data.items.'.$key.'.service_id', $this->data['items'][0]['service_id'])
            ->set('data.items.'.$key.'.unit_price', '50.00')->call('applyItemDetails')
            ->assertSee('R$ 50,00')->assertSet('originalItem', null);
        $this->assertTrue($proposal->refresh()->draftRevision->items->sole()->needs_completion);
        $form->set('data.valid_until', $this->data['valid_until'])
            ->set('data.delivery_terms', 'Cinco dias')
            ->set('data.technical_scope', 'Calibração')
            ->call('saveAndPreview')->assertHasNoErrors()->assertRedirect($preview);
        $proposal = $case->refresh()->proposal;
        $this->assertSame($request->id, $case->customer_request_id);
        $this->assertFalse($proposal->draftRevision->items->sole()->needs_completion);
        $this->assertSame($request->items->sole()->id, $proposal->draftRevision->items->sole()->source_request_item_id);
        $this->assertSame('Pagamento na entrega', $proposal->draftRevision->payment_terms);
        $params = ['record' => $proposal->id, 'proposalCaseId' => $case->id];
        Livewire::test(EditProposal::class, $params)->set('data.payment_terms', '30 dias')
            ->call('saveAndPreview')->assertHasNoErrors()->assertRedirect($preview);
        $this->assertSame('30 dias', $proposal->refresh()->draftRevision->payment_terms);
        $this->assertSame(0, DocumentNumber::count());
        $this->issue($proposal);
        $revision = $proposal->refresh()->currentRevision;
        Livewire::test(EditCaseProposal::class, $params)->set('data.payment_terms', '45 dias')
            ->call('saveAndPreview')->assertActionMounted('confirmRevision')->callMountedAction()
            ->assertHasNoErrors()->assertRedirect($preview);
        $this->assertSame('30 dias', $revision->refresh()->payment_terms);
        $this->assertSame('45 dias', $case->refresh()->commercial_changes['data']['payment_terms']);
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
        Livewire::withQueryParams(['aba' => 'proposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Salvar rascunho')->assertSee('case-items-table')->assertDontSee('send-items-table')->assertDontSee('FM-COM-001')
            ->assertSee('Gerar proposta')->assertSee('subaba=visualizar')->assertActionHidden('issue');
        $page = Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'visualizar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('PROPOSTA Nº 14757')->assertSee('Informações')->assertDontSee('Ampliar')->assertSee('Gerar proposta')->assertSee('R$ 120,00')
            ->assertSee('Contato de demonstração')->assertSee('comercial@example.test')
            ->assertSee('Não acreditado')->assertSee('OC-123')->assertSee('Frete FOB')
            ->assertSee('data:image/png;base64,', false)->assertSee('A necessidade de manutenção')
            ->assertDontSee('Prévia PDF')->assertDontSee('Visualizar PDF');
        $this->assertSame(0, DocumentNumber::count());
        $page->callAction('issue')->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame('awaiting_approval', $proposal->refresh()->currentRevision->status);
        $this->assertSame(1, DocumentNumber::count());
        Livewire::withQueryParams(['aba' => 'proposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertDontSee('Gerar proposta')->assertSee('Informações')->assertSee('R$ 120,00')->assertSee('FM-COM-001');
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'informacoes'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Salvar alterações')->assertSee('case-items-table')->assertDontSee('send-items-table')->assertDontSee('FM-COM-001');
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
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta&subaba=visualizar')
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
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta&subaba=visualizar')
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
        $this->assertSame('completed', $case->refresh()->customerRequest->status->value);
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
        $this->confirmCommercial($case, $input);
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
        Filament::setTenant($this->member->tenant->refresh());
        $this->roleFor($this->member, PermissionKey::CertificatesDraft);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Paquímetro fictício', 'active' => true, 'fields' => []]);
        $service = Service::factory()->create(['name' => 'Calibração rastreável', 'requires_document' => true, 'active' => true, 'execution_modes' => 'laboratory', 'default_classification' => 'non_accredited']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data['items'] = [['asset_type_id' => $type->id, 'service_id' => $service->id, 'quantity' => 2, 'unit_price' => '60.00', 'planned_mode' => 'laboratory', 'description' => 'Dois paquímetros']];
        $this->data['technical_scope'] = 'Calibração rastreável';
        $request = $this->submittedRequest();
        $this->travel(5)->minutes();
        $assets = [$this->equipment('PAQ-01'), $this->equipment('PAQ-02')];
        foreach ($assets as $asset) {
            $this->movement($request, $asset, occurredAt: now($this->member->tenant->timezone)->format('Y-m-d H:i:s'));
        }
        $this->travel(15)->minutes();
        $proposal = $this->issue(app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data));
        $this->assertSame('120.00', $proposal->currentRevision->grand_total);
        $this->assertSame('14744', $proposal->number->display_number);
        $this->assertSame(0, WorkOrder::count());
        $this->travel(10)->minutes();
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $this->assertSame(2, $order->custodyEvents()->count());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $this->travel(5)->minutes();
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $line = $order->releasedRevision->items->sole();
        $this->assertSame('non_accredited', $line->classification_hint);
        $case = ServiceCase::sole();
        Filament::bootCurrentPanel();
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo');
        $flow()->assertSee('Aguardando execução')->assertSee('Iniciar execução')->assertSee('Movimentações (2)')->assertDontSee('Certificados publicados');
        $this->travel(30)->minutes();
        foreach ($assets as $index => $asset) {
            $item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                'mode' => 'laboratory', 'location_kind' => 'own_laboratory', 'service_id' => $service->id, 'quantity' => '1', 'status' => 'performed',
                'performed_on' => now($this->member->tenant->timezone)->toDateString(), 'asset_id' => $asset->id, 'technical' => ['results' => 'Valor fictício'],
            ]);
            $this->assertSame($asset->id, $item->asset_id);
            $this->assertSame($line->id, $item->planned_item_id);
            if ($index === 0) {
                $flow()->assertSee('Em execução')->assertSee('Continuar execução')->assertSee('tab=executions')->assertSee('Não iniciado')->assertSee('Certificados publicados')->assertDontSee('Serviços concluídos');
                $this->travel(20)->minutes();
                $this->captureCase($case, 'fluxo-execucao');
            }
        }
        $this->assertSame(2, $line->executionItems()->count());
        $this->captureCase($case, 'recebimento');
        $this->captureCase($case, 'certificados');
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'certificados')
            ->assertSee('PAQ-01')->assertSee('PAQ-02')->assertSee('Não iniciado');
        $flow()->assertSee('Serviços concluídos')->assertSee('Documentação pendente')->assertSee('Regularizar documentação')->assertSee('Ver certificados')->assertSee('Equipamentos a devolver · 2');
        $this->movement($order, $assets[0], AssetCustodyEventType::Returned, now($this->member->tenant->timezone)->format('Y-m-d H:i:s'));
        $flow()->assertSee('Equipamentos a devolver · 1')->assertSee('Movimentações (3)');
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
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant->refresh());
        Livewire::test(ViewServiceCase::class, ['record' => ServiceCase::sole()->id])->set('tab', 'fluxo')
            ->assertSee('OS gerada')->assertDontSee('Emissão da proposta')->assertDontSee('Encaminhado ao comercial')->assertDontSee('Solicitação concluída');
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

    private function movement(CustomerRequest|WorkOrder $source, Asset $asset, AssetCustodyEventType $event = AssetCustodyEventType::Received, string $occurredAt = '2026-01-02 15:00:00'): AssetCustodyEvent
    {
        return app(RecordAssetCustody::class)->execute($this->member->user, $source, (string) Str::uuid(), $event, [
            'asset_ids' => [$asset->id], 'occurred_at' => $occurredAt, 'condition_notes' => 'Condição registrada',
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
        $additional = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'laboratory', 'compatibility_mode' => 'all']);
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
        $this->assertSame('awaiting_approval', $proposal->currentRevision->displayStatus());
        $this->travel(1)->day();
        try {
            $this->invalid(fn () => $this->approve($proposal, $data), 'decided_at');
            $this->assertSame(0, ProposalDecision::count());
            $this->assertSame(0, WorkOrder::count());
            $this->assertSame('expired', $proposal->currentRevision->displayStatus());
            $this->assertSame('awaiting_approval', $proposal->currentRevision->refresh()->status);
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
                'notes' => 'Realizar calibração antes de qualquer ajuste'], $item + ['tag' => 'MAN-002']],
        ]);
        $requests->submit($actor, $request, 1);
        $converter = app(ConvertCustomerRequest::class);
        $data = $converter->prepare($actor, $request->id);
        $instructions = "Faixa: 0 a 100 bar\nTAG: MAN-001\nPontos de calibração: 20, 40, 60, 80 e 100 bar\nRealizar calibração antes de qualquer ajuste";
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
        $snapshot['template'] = 'pdf.proposal-v2';
        unset($snapshot['items'][0]['technical_instructions']);
        $legacy->snapshot = $snapshot;
        $oldPlan = ProposalOperationalPlan::from($legacy);
        unset($oldPlan['purchase_order_reference'], $oldPlan['items'][0]['source_proposal_item_id'], $oldPlan['items'][0]['classification_hint'], $oldPlan['items'][0]['technical_instructions']);
        $this->assertSame(ProposalSnapshot::hash($oldPlan), ProposalOperationalPlan::hash($legacy));
        $this->assertSame($order->latestCommercialAcceptance->planning_hash, ProposalOperationalPlan::hash($proposal->currentRevision));
        $this->assertNotSame($order->latestCommercialAcceptance->planning_hash, ProposalOperationalPlan::hash($legacy));
        $this->assertTrue(ProposalOperationalPlan::matches($order->initialRevision, $legacy));
        $this->assertNull($order->initialRevision->items->sole()->technical_instructions);
        $this->assertStringNotContainsString('Condição antiga', json_encode($order->planningData(), JSON_UNESCAPED_UNICODE));
    }

    public function test_case_request_locations_reach_the_accepted_plan_without_moving_the_asset(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $customer = Customer::findOrFail($this->data['customer_id']);
        $permanent = $customer->locations()->sole();
        $customers = app(ManageCustomers::class);
        $one = $customers->saveLocation($actor, $customer, null, ['name' => 'Navio I', 'type' => 'site']);
        $two = $customers->saveLocation($actor, $customer, null, ['name' => 'Navio II', 'type' => 'site']);
        $asset = app(SaveAsset::class)->execute($actor, null, [
            'customer_id' => $customer->id, 'customer_location_id' => $permanent->id,
            'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active', 'tag' => 'MAN-1013',
        ]);
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'both', 'compatibility_mode' => 'all']);
        $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '120.00']);
        $line = ['service_id' => $service->id, 'quantity' => 1, 'asset_id' => $asset->id];
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->create(['name' => 'Solicitante'])->id, 'default_mode' => 'field',
            'items' => [$line, ['customer_location_id' => $two->id, 'notes' => 'Convés'] + $line,
                ['customer_location_id' => $two->id] + $line],
        ]);
        $data = $request->draftData();
        $data['customer_location_id'] = $one->id;
        $data['items'][2]['planned_mode'] = 'laboratory';
        $request = $requests->save($actor, $data, $request, $request->version);
        $this->assertSame([null, $two->id, null], $request->items->pluck('customer_location_id')->all());
        $request = $requests->submit($actor, $request, $request->version);
        $convert = app(ConvertCustomerRequest::class);
        $draft = $convert->prepare($actor, $request->id) + $this->data;
        $draft['delivery_terms'] = '5 dias úteis';
        $proposal = $convert->execute($actor, $request->id, $draft);
        $this->assertSame([null, 'Convés', null], $proposal->draftRevision->items->pluck('technical_instructions')->all());
        $case = ServiceCase::sole();
        $sheet = fn (string $tab) => Livewire::withQueryParams(['aba' => $tab, 'subaba' => 'visualizar'])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $sheet('proposta')->assertSee('Campo · Navio I')->assertSee('Campo · Navio II')->assertDontSee('Campo · Local fictício');
        $proposal = $this->issue($proposal);
        $sheet('os')->assertSee('Ordem de serviço ainda não criada');
        $this->approve($proposal);
        $sheet('os')->assertSee('Navio I')->assertSee('Navio II')->assertSee('Instalações permanentes')->assertDontSee('Local fictício');
        $plan = WorkOrder::sole()->initialRevision->items;
        $this->assertSame([$one->id, $two->id, null], $plan->pluck('customer_location_id')->all());
        $this->assertSame('own_laboratory', $plan[2]->location_kind);
        $this->assertSame($permanent->id, $asset->refresh()->customer_location_id);
        $this->assertSame(0, $asset->locationMovements()->count());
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
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'both', 'requires_asset' => false, 'compatibility_mode' => 'all']);
        $line = ['service_id' => $service->id, 'quantity' => '1', 'unit_price' => '109.92', 'planned_mode' => 'field'];
        $this->data['customer_location_id'] = $a->id;
        $this->data['items'] = [
            ['asset_id' => $located->id, 'customer_location_id' => $c->id, 'description' => 'Identificado'] + $line,
            ['asset_id' => $blank->id, 'description' => 'Sem unidade'] + $line,
            ['asset_type_id' => $assetData['asset_type_id'], 'quantity' => '5', 'description' => 'Lote'] + $line,
            ['customer_location_id' => $c->id, 'description' => 'Consultoria'] + $line,
            ['asset_id' => $located->id, 'customer_location_id' => $b->id, 'planned_mode' => 'laboratory', 'description' => 'Bancada'] + $line,
        ];
        $proposal = $this->proposalFromRequest();
        $draft = $proposal->draftRevision;
        $this->assertSame([$c->id, null, null, $c->id, null], $draft->items->pluck('customer_location_id')->all());
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])
            ->assertSeeInOrder(['Identificado', 'EQ-B · Campo · Unidade C', 'Sem unidade', 'EQ-X · Campo · Local fictício', 'Lote', 'Campo · Local fictício', 'Consultoria', 'Campo · Unidade C', 'Bancada', 'EQ-B · Laboratório'])
            ->assertDontSee('EQ-B · Campo · Unidade B')->assertDontSee('Laboratório · Unidade B');
        $preview = app(IssueProposalRevision::class)->preview($actor, $proposal, $draft->id);
        $proposal = $this->issue($proposal);
        $issued = $proposal->currentRevision;
        $expected = [$c->id, $a->id, $a->id, $c->id, null];
        $this->assertSame($expected, collect($issued->snapshot['items'])->pluck('location.id')->all());
        $this->assertSame(['item', 'header', 'header', 'item', 'laboratory'], collect($issued->snapshot['items'])->pluck('location_source')->all());
        $extractor = (new ExecutableFinder)->find('pdftotext');
        if ($extractor) {
            foreach ([$preview, Storage::disk('private')->get($issued->pdfFile->storage_key)] as $pdf) {
                $text = Str::squish((new Process([$extractor, '-', '-'], input: $pdf))->mustRun()->getOutput());
                foreach (['EQ-B · Campo · Unidade C', 'EQ-X · Campo · Local fictício', 'Campo · Local fictício', 'Campo · Unidade C', 'EQ-B · Laboratório'] as $label) {
                    $this->assertStringContainsString($label, $text);
                }
                $this->assertStringNotContainsString('EQ-B · Campo · Unidade B', $text);
                $this->assertStringNotContainsString('Laboratório · Unidade B', $text);
            }
        }
        $legacy = clone $issued;
        $old = $issued->snapshot;
        $old['items'][1]['location_source'] = 'asset';
        $old['items'][1]['location'] = null;
        $legacy->snapshot = $old;
        $this->assertSame('asset_unlocated', ProposalOperationalPlan::from($legacy)['items'][1]['location_kind']);
        unset($old['items'][1]['location_source']);
        $legacy->snapshot = $old;
        $this->assertSame($a->id, ProposalOperationalPlan::from($legacy)['items'][1]['customer_location_id']);

        $this->assertSame($b->id, $located->refresh()->customer_location_id);
        $this->assertSame(0, $located->locationMovements()->count());
        app(SaveAsset::class)->move($actor, [$located->id], ['customer_location_id' => $a->id]);
        app(ManageCustomers::class)->changeStatus($actor, $customer, false, $b);
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $this->assertSame($expected, $order->initialRevision->items->pluck('customer_location_id')->all());
        $this->assertSame('customer_location', $order->initialRevision->items[1]->location_kind);
        $this->assertSame('own_laboratory', $order->initialRevision->items[4]->location_kind);
        $edit = Livewire::test(EditWorkOrder::class, ['record' => $order->id]);
        $key = array_keys($edit->get('data.items'))[1];
        $edit->assertSet("data.items.$key.location_kind", 'customer_location')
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
        $this->assertSame($a->id, $original->items[1]->planning_snapshot['location']['id']);
        $this->assertSame('own_laboratory', $original->items[4]->planning_snapshot['location']['kind']);

        $proposal = $this->revise($proposal, ['customer_location_id' => null]);
        $this->approve($proposal);
        $order->refresh();
        $this->assertTrue($order->latestCommercialAcceptance->planning_changed);
        $next = $order->draftRevision;
        $this->assertSame($a->id, $next->preview_snapshot['items'][0]['location']['id']);
        $diff = app(WorkOrderRevisionDiff::class)->compare($original->snapshot, $next->preview_snapshot);
        $this->assertSame(['Local'], array_column($diff['items'][0]['changes'], 'field'));
        app(ReleaseWorkOrderRevision::class)->execute($actor, $order, $next->id, $next->fingerprint(), []);
        $this->assertSame($c->id, $original->refresh()->snapshot['items'][0]['location']['id']);
        $this->assertSame($issued->content_hash, ProposalSnapshot::hash($issued->refresh()->snapshot));
        $this->assertSame($a->id, $order->refresh()->releasedRevision->items[0]->customer_location_id);
    }
}
