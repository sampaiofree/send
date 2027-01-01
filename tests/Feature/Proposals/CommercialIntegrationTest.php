<?php

namespace Tests\Feature\Proposals;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Company\UpdateProposalDefaults;
use App\Actions\Custody\IssueCustodyReceipt;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Executions\RecordServiceExecution;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Proposals\CancelProposal;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\Proposals\ShareProposal;
use App\Actions\ServiceCases\AddCaseEquipment;
use App\Actions\ServiceCases\EditCase;
use App\Actions\ServiceCases\IdentifyCaseEquipment;
use App\Actions\ServiceCases\ItemEquipment;
use App\Actions\ServiceCases\ReorderCaseItems;
use App\Actions\ServiceCases\StartCaseReceipt;
use App\Actions\ServiceCases\TransitionCases;
use App\Actions\Services\SaveService;
use App\Actions\WorkOrders\ApplyCommercialAcceptance;
use App\Actions\WorkOrders\CancelWorkOrder;
use App\Actions\WorkOrders\CompleteWorkOrder;
use App\Actions\WorkOrders\GenerateOrderPdf;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Actions\WorkOrders\StartWorkOrderPlanning;
use App\Actions\WorkOrders\UpdateWorkOrderDraft;
use App\Enums\AssetCustodyEventType;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\Overview;
use App\Filament\Resources\AssetCustodyEventResource\Pages\ListAssetCustodyEvents;
use App\Filament\Resources\AssetCustodyEventResource\ReceiptServices;
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\ViewCustomerRequest;
use App\Filament\Resources\ProposalResource\Pages\CreateProposal;
use App\Filament\Resources\ProposalResource\Pages\EditCaseProposal;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
use App\Filament\Resources\ProposalResource\Pages\ListProposals;
use App\Filament\Resources\ProposalResource\Pages\ViewProposal;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\ServiceCaseResource\Pages\ListServiceCases;
use App\Filament\Resources\ServiceCaseResource\Pages\ViewServiceCase;
use App\Filament\Resources\WorkOrderResource\Pages\EditWorkOrder;
use App\Filament\Resources\WorkOrderResource\Pages\ListWorkOrders;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Filament\Resources\WorkOrderResource\Pages\WorkOrderRevisionPage;
use App\Filament\Support\CaseWorkOrderSheet;
use App\Livewire\ServiceCases\CaseCustody;
use App\Livewire\ServiceCases\CaseCustodyReceipts;
use App\Livewire\ServiceCases\CaseProposalDecision;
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
use App\Models\ServiceCaseAsset;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Assets\AssetMovement;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Executions\WorkOrderRevisionDiff;
use App\Services\Files\PrivateFiles;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\ServiceCases\CaseImpact;
use App\Services\ServiceCases\RevisionConfirmation;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\CommercialReleaseGuard;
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
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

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
            'technical_scope' => 'Calibração de manômetros', 'general_conditions' => 'Agendar a entrega.', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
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
            str_starts_with($stage, 'execucao-') => 'CASE_EXECUTION_SCREENSHOTS',
            in_array($stage, ['itens-precos', 'itens-classificacao'], true) => 'CASE_PRICING_SCREENSHOTS',
            $stage === 'resumo-execucao' => 'CASE_SUMMARY_SCREENSHOTS',
            $stage === 'resumo-servicos' => 'CASE_SUMMARY_SERVICES_SCREENSHOTS',
            $stage === 'modalidade-equipamentos' => 'CASE_EQUIPMENT_MODE_SCREENSHOTS',
            in_array($stage, ['solicitacao', 'execucoes'], true) => 'CASE_NAVIGATION_SCREENSHOTS',
            $stage === 'anexos' => 'CASE_ATTACHMENTS_SCREENSHOTS',
            $stage === 'cliente' => 'CASE_CUSTOMER_SCREENSHOTS',
            $stage === 'lista-etapas' => 'CASE_LIST_SCREENSHOTS',
            $stage === 'iniciar-proposta' => 'CASE_START_SCREENSHOTS',
            in_array($stage, ['resposta', 'resposta-revisao'], true) => 'CASE_RESPONSE_SCREENSHOTS',
            $stage === 'proposta-retorno' => 'CASE_RETURN_SCREENSHOTS',
            in_array($stage, ['recibos-emissao', 'recibos-lista'], true) => 'CASE_RECEIPT_SCREENSHOTS',
            $stage === 'proposta-observacoes' => 'CASE_NOTES_SCREENSHOTS',
            $stage === 'proposta-padroes' => 'CASE_CONDITIONS_SCREENSHOTS',
            str_contains($stage, '-vinculos-') => 'CASE_LINK_SCREENSHOTS',
            in_array($stage, ['itens-vazio', 'itens-parcial'], true) => 'CASE_IDENTIFY_SCREENSHOTS',
            in_array($stage, ['itens-servicos', 'itens-vincular'], true) => 'CASE_EQUIPMENT_SCREENSHOTS',
            in_array($stage, ['itens-preco-revisao', 'proposta-revisao-preco'], true) => 'CASE_REVISION_SCREENSHOTS',
            $stage === 'itens-inclusao' => 'CASE_ADD_SCREENSHOTS',
            $stage === 'itens-ordem' => 'CASE_REORDER_SCREENSHOTS',
            $stage === 'itens-tipo' => 'CASE_TYPE_SCREENSHOTS',
            $stage === 'itens-cadastro-tecnico' => 'CASE_ASSET_FIELDS_SCREENSHOTS',
            $stage === 'editar-equipamento' => 'CASE_ASSET_EDIT_SCREENSHOTS',
            $stage === 'itens-avanco' => 'CASE_ADVANCE_SCREENSHOTS',
            $stage === 'equipamentos' => 'CASE_CUSTODY_SCREENSHOTS',
            $stage === 'receber-servico' => 'CASE_RECEIVE_SERVICE_SCREENSHOTS',
            $stage === 'adicionar-equipamento' => 'CASE_ADD_EQUIPMENT_SCREENSHOTS',
            $stage === 'vinculo-sem-entrada' => 'CASE_ASSIGNMENT_SCREENSHOTS',
            in_array($stage, ['recebimento', 'certificados'], true) => 'CASE_OPERATIONS_SCREENSHOTS',
            str_starts_with($stage, 'fluxo') => 'CASE_FLOW_SCREENSHOTS',
            $stage === 'itens-equipamentos', str_starts_with($stage, 'proposta') => 'PROPOSAL_SHEET_SCREENSHOTS',
            str_starts_with($stage, 'os-') => 'ORDER_SHEET_SCREENSHOTS',
            default => 'CASE_SCREENSHOTS',
        };
        $summaryCapture = env('CASE_SUMMARY_SCREENSHOTS') && in_array($stage, ['pedido', 'liberada', 'concluido'], true);
        $statusCapture = env('CASE_STATUS_SCREENSHOTS') && in_array($stage, ['lista', 'pedido', 'liberada', 'concluido', 'os-cancelar'], true);
        if (! $summaryCapture && ! $statusCapture && ! env($flag) && ! (in_array($stage, ['itens', 'itens-pedido'], true) && env('CASE_ITEM_SCREENSHOTS'))) {
            return;
        }
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $this->member->user->update(['name' => 'Operador de teste']);
        $this->member->tenant->update(['trade_name' => 'Laboratório de demonstração']);
        $path = match ($stage) {
            'execucao-tabela' => 'atendimentos/'.$case->id.'?aba=execucao',
            'execucao-ficha' => 'work-orders/'.$case->work_order_id.'/itens-execucao/'.$case->workOrder->executionItems()->sole()->id,
            'resposta', 'resposta-revisao' => 'atendimentos/'.$case->id.'?aba=proposta&subaba=resposta',
            'solicitacao' => 'atendimentos/'.$case->id.'?aba=documentos&subaba=solicitacao',
            'execucoes' => 'work-orders/'.$case->work_order_id.'?tab=executions',
            'anexos' => 'atendimentos/'.$case->id.'?aba=documentos',
            'cliente' => 'atendimentos/'.$case->id.'?aba=cliente',
            'lista', 'lista-etapas' => 'atendimentos',
            'equipamentos', 'modalidade-equipamentos', 'recebimento', 'editar-equipamento', 'receber-servico', 'adicionar-equipamento', 'vinculo-sem-entrada' => 'atendimentos/'.$case->id.'?aba=itens&subaba=recebimento',
            'recibos-emissao' => 'atendimentos/'.$case->id.'?aba=itens&subaba=recebimento&custodia=emitir',
            'recibos-lista' => 'atendimentos/'.$case->id.'?aba=itens&subaba=recebimento&custodia=recibos',
            'itens-vazio', 'itens-parcial' => 'atendimentos/'.$case->id.'?aba=itens&subaba=recebimento',
            'itens-servicos', 'itens-vincular', 'itens-ordem' => 'atendimentos/'.$case->id.'?aba=itens&subaba=servicos',
            'certificados' => 'atendimentos/'.$case->id.'?aba=certificados',
            'fluxo-proposta', 'fluxo-aprovacao', 'fluxo-execucao' => 'atendimentos/'.$case->id.'?aba=fluxo',
            'itens-preco-revisao', 'itens', 'itens-pedido', 'itens-avanco', 'itens-inclusao', 'itens-tipo', 'itens-cadastro-tecnico', 'itens-precos', 'itens-classificacao', 'itens-equipamentos' => 'atendimentos/'.$case->id.'?aba=itens',
            'os-revisao', 'os-cancelar', 'os-pendente', 'os-abertura', 'os-rascunho', 'os-liberada', 'os-longa', 'os-vinculos-antes', 'os-vinculos-depois' => 'atendimentos/'.$case->id.'?aba=os&subaba=visualizar',
            'os-locais-itens' => 'atendimentos/'.$case->id.'?aba=itens',
            'os-informacoes' => 'atendimentos/'.$case->id.'?aba=os&subaba=informacoes',
            'os-locais' => 'atendimentos/'.$case->id.'?aba=os&subaba=informacoes',
            'iniciar-proposta', 'proposta-observacoes' => 'atendimentos/'.$case->id.'?aba=proposta&subaba=informacoes',
            'proposta-informacoes', 'proposta-retorno', 'proposta-padroes' => 'atendimentos/'.$case->id.'?aba=proposta',
            'proposta-revisao-preco', 'proposta', 'proposta-cancelar', 'proposta-cancelada', 'proposta-compacta', 'proposta-longa', 'proposta-textos', 'proposta-vinculos-antes', 'proposta-vinculos-depois' => 'atendimentos/'.$case->id.'?aba=proposta&subaba=visualizar',
            default => 'atendimentos/'.$case->id.'?aba=atendimento',
        };
        $route = '/app/'.$this->member->tenant->slug.'/'.$path;
        $captureMember = str_starts_with($stage, 'execucao-') ? app(TenantContext::class)->membership() : $this->member;
        $rendersNavigation = in_array($stage, ['proposta-retorno', 'recibos-emissao', 'editar-equipamento'], true);
        $html = $rendersNavigation ? $route : $this->get('https://localhost'.$route)->assertOk()->getContent();
        $input = new InputStream;
        $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
        $process = new Process(['node', base_path('tests/Browser/service-cases.cjs'), $stage], base_path(), input: $input);
        $process->setTimeout(100);
        $buffer = '';
        $process->run(function ($type, $chunk) use (&$buffer, $input, $rendersNavigation, $captureMember) {
            if ($type !== Process::OUT) {

                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $end);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                $this->activate($captureMember);
                $payload = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                if ($rendersNavigation && isset($payload['navigate'])) {
                    $this->assertStringStartsWith('/app/'.$this->member->tenant->slug.'/', $payload['navigate']);
                    $result = $this->get('https://localhost'.$payload['navigate'])->assertOk();
                    $input->write(json_encode($result->getContent(), JSON_THROW_ON_ERROR)."\n");

                    continue;
                }
                $result = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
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
        $save = fn (?string $confirmation) => app(EditCase::class)->commercial($this->member->user, $case->id, $case->version, $case->proposal->current_revision_id, $data, $confirmation, reason: 'Ajuste comercial');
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
        $this->assertCount($dom->querySelector('[data-case-summary]') ? 0 : 1, $dom->querySelectorAll('h1.fi-header-heading .fi-badge'));
        $this->assertSame('Cliente: Cliente fictício CT-03', trim($dom->querySelector('.fi-header-subheading')->textContent));
        $this->assertSame($stage, trim($bars[0]->querySelector('h2')->textContent));
        $this->assertSame(['info' => 'current', 'success' => 'done'][$color] ?? $color, $bars[0]->getAttribute('data-tone'));
        $this->assertLessThanOrEqual(1, $bars[0]->querySelectorAll('.fi-btn')->length);
        if ($current = $dom->querySelector('#etapa-atual h3')) {
            $this->assertSame(trim($current->textContent), $stage);
            $count = $dom->querySelectorAll('.flow-step')->length;
            $this->assertCount(min(3, $count), $dom->querySelectorAll('.flow-step:not([data-outside-preview])'));
            $this->assertNotNull($dom->querySelector('#etapa-atual:not([data-outside-preview])'));
            $this->assertSame($count > 3, $dom->querySelector('.flow-toggle [aria-controls="case-flow-steps"]') !== null);
            $this->assertNull($dom->querySelector('.case-flow a[href="#etapa-atual"], .case-flow a[href*="aba=historico"]'));
        }
    }

    private function overviewMetrics(string $stage): array
    {
        $cards = Livewire::withQueryParams([])->test(Overview::class)->instance()->indicators();

        return collect($cards)->firstWhere('stage', $stage)['metrics'];
    }

    public function test_overview_uses_completed_visits_and_current_longest_wait_independently(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->freezeSecond();
        $actor = $this->member->user;
        $first = $this->submittedRequest();
        $this->submittedRequest();
        $this->travel(3)->hours();
        $requests = $this->overviewMetrics('requests');
        $this->assertNull($requests['average']);
        $this->assertSame('3h', $requests['longest']);
        $proposal = app(ConvertCustomerRequest::class)->execute($actor, $first->id, $this->data);
        $this->travel(1)->hour();
        $this->assertSame('3h', $this->overviewMetrics('requests')['average']);
        $this->assertSame('4h', $this->overviewMetrics('requests')['longest']);
        $proposal = $this->issue($proposal);
        $this->travel(1)->day();
        $reply = $this->decisionData('rejected');
        $this->travel(1)->day();
        $this->approve($proposal, $reply);
        $this->assertSame(['average' => '2 dias', 'longest' => null], $this->overviewMetrics('awaiting_approval'));
        $this->travel(2)->hours();
        app(CreateProposalRevision::class)->execute($actor, $proposal, $proposal->current_revision_id, 'Rever os itens');
        $this->travel(1)->hour();
        $pending = $this->overviewMetrics('action_required');
        $this->assertSame('1h', $pending['average']);
        $this->assertSame('3h', $pending['longest']);
        $proposal = $this->issue($proposal->refresh());
        $this->travel(6)->days();
        $approval = $this->overviewMetrics('awaiting_approval');
        $this->assertSame('2 dias', $approval['average']);
        $this->assertSame('6 dias', $approval['longest']);
        $this->assertSame(['average' => '2h', 'longest' => null], $this->overviewMetrics('action_required'));
        $this->approve($proposal);
        $this->assertSame(['average' => '4 dias', 'longest' => null], $this->overviewMetrics('awaiting_approval'));
    }

    public function test_overview_ignores_unanswered_approval_intervals_and_uses_local_expiry(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $zone = $this->member->tenant->timezone;
        $today = now($zone)->startOfDay();
        $this->travelTo($today->copy()->addHours(9)->utc());
        $expired = $this->issue($this->proposalFromRequest(array_replace($this->data, ['valid_until' => $today->toDateString()])));
        $cancelled = $this->issue($this->proposalFromRequest());
        $revised = $this->issue($this->proposalFromRequest());
        $this->travel(2)->hours();
        app(CancelProposal::class)->execute($this->member->user, $cancelled, 'Sem resposta');
        app(CreateProposalRevision::class)->execute($this->member->user, $revised, $revised->current_revision_id, 'Novo escopo');
        $this->travelTo($today->copy()->addDay()->addMinutes(45)->utc());
        $this->assertSame(['average' => null, 'longest' => null], $this->overviewMetrics('awaiting_approval'));
        $this->assertSame('13h e 45min', $this->overviewMetrics('action_required')['longest']);
        app(CancelProposal::class)->execute($this->member->user, $revised, 'Sem negociação');
        $this->assertSame('45min', $this->overviewMetrics('action_required')['longest']);
        $this->approve($expired, $this->decisionData('rejected'));
        $this->assertNull($this->overviewMetrics('awaiting_approval')['average']);
        $this->assertSame('45min', $this->overviewMetrics('action_required')['longest']);
    }

    public function test_overview_tracks_continuous_order_wait_until_execution_then_measures_execution_separately(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->freezeSecond();
        $actor = $this->member->user;
        $this->approve($this->issue($this->proposalFromRequest()));
        $this->travel(2)->days();
        $order = app(StartWorkOrderPlanning::class)->execute($actor, WorkOrder::sole());
        $this->travel(1)->day();
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $this->travel(2)->hours();
        $this->assertSame('3 dias e 2h', $this->overviewMetrics('awaiting_execution')['longest']);
        app(RecordServiceExecution::class)->create($actor, $order, (string) Str::uuid(), [
            'mode' => 'laboratory', 'responsible_membership_id' => $this->member->id,
            'started_at' => now($this->member->tenant->timezone)->subHour()->format('Y-m-d H:i:s'),
        ]);
        $this->travel(90)->minutes();
        $this->assertSame(['average' => '3 dias e 2h', 'longest' => null], $this->overviewMetrics('awaiting_execution'));
        $this->assertSame('1h e 30min', $this->overviewMetrics('in_progress')['longest']);
        $this->roleFor($this->member, PermissionKey::WorkOrdersCancel);
        $case = ServiceCase::sole();
        app(CancelWorkOrder::class)->execute($actor, $case->id, $case->version, $order->current_released_revision_id, 'Interrupção');
        $this->assertSame(['average' => '1h e 30min', 'longest' => null], $this->overviewMetrics('in_progress'));
        $this->assertSame('3 dias e 2h', $this->overviewMetrics('awaiting_execution')['average']);
        $terminal = collect(Livewire::test(Overview::class)->instance()->indicators())->whereNull('stage');
        $this->assertSame(['Concluídas', 'Atendimentos cancelados'], $terminal->pluck('label')->all());
        foreach ($terminal as $card) {
            $this->assertArrayNotHasKey('metrics', $card);
        }
    }

    public function test_overview_proposal_groups_open_exactly_the_matching_cases(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $draft = $this->proposalFromRequest();
        $rejected = $this->issue($this->proposalFromRequest());
        $this->approve($rejected, $this->decisionData('rejected'));
        $expired = $this->issue($this->proposalFromRequest(array_replace($this->data, ['valid_until' => $this->data['issue_date']])));
        $waiting = $this->issue($this->proposalFromRequest());
        $cancelled = $this->issue($this->proposalFromRequest());
        app(CancelProposal::class)->execute($this->member->user, $cancelled, 'Encerrada pelo cliente');
        $this->approve($this->issue($this->proposalFromRequest()));
        $this->travel(1)->day();

        $page = Livewire::test(Overview::class);
        $cards = collect($page->instance()->indicators())->keyBy('label');
        $this->assertSame(['Pendentes de ação' => 3, 'Aguardando aprovação' => 1], $cards->where('group', 'Propostas')->pluck('count', 'label')->all());
        foreach ([
            'Pendentes de ação' => [$draft, $rejected, $expired],
            'Aguardando aprovação' => [$waiting],
            'Atendimentos cancelados' => [$cancelled],
        ] as $label => $proposals) {
            $url = $cards[$label]['url'];
            $page->assertSee($url);
            $this->assertStringStartsWith(ServiceCaseResource::getUrl('index').'?', $url);
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            Livewire::withQueryParams($params)->test(ListServiceCases::class)
                ->assertCountTableRecords(count($proposals))
                ->assertCanSeeTableRecords(collect($proposals)->pluck('serviceCase'));
        }

        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision);
        $this->actingAs($other->user);
        Filament::setTenant($other->tenant);
        $cards = Livewire::withQueryParams([])->test(Overview::class)->instance()->indicators();
        $this->assertSame([0, 0, 0], array_column($cards, 'count'));
        $this->assertSame(array_fill(0, 2, ['average' => null, 'longest' => null]), array_column($cards, 'metrics'));
    }

    public function test_overview_groups_waiting_orders_and_only_links_visible_cancellations(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $create = function () {
            $proposal = $this->issue($this->proposalFromRequest());
            $this->approve($proposal);

            return $proposal->refresh()->serviceCase;
        };
        $waiting = $create();
        $planning = $create();
        app(StartWorkOrderPlanning::class)->execute($actor, $planning->workOrder);
        $released = $create();
        $order = app(StartWorkOrderPlanning::class)->execute($actor, $released->workOrder);
        app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $this->travelTo(now()->addSecond()->setMicrosecond(500000));
        $cancelled = $create();
        $this->roleFor($this->member, PermissionKey::WorkOrdersCancel, PermissionKey::CustomerRequestsCancel);
        app(CancelWorkOrder::class)->execute($actor, $cancelled->id, $cancelled->version, null, 'Desistência');
        $proposal = $this->proposalFromRequest();
        app(CancelProposal::class)->execute($actor, $proposal, 'Proposta retirada');
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, ['customer_id' => $this->data['customer_id'], 'items' => []]);
        $requests->cancel($actor, $request, $request->version, 'Pedido duplicado');
        $requestCase = ServiceCase::whereCustomerRequestId($request->id)->sole();

        $check = function (array $expected, bool $manager) {
            $page = Livewire::withQueryParams([])->test(Overview::class);
            $cards = collect($page->instance()->indicators())->filter(fn ($card) => ($card['group'] ?? null) === 'Ordens de serviço' || ($card['cancelled'] ?? false));
            $this->assertSame(array_keys($expected), $cards->pluck('label')->all());
            foreach ($cards as $card) {
                $cases = $expected[$card['label']];
                $page->assertSee($card['url']);
                $this->assertSame(count($cases), $card['count']);
                if ($card['stage'] === 'awaiting_execution') {
                    $this->assertSame($manager ? 'Menos de 1 min' : null, $card['metrics']['average']);
                }
                parse_str(parse_url($card['url'], PHP_URL_QUERY), $params);
                Livewire::withQueryParams($params)->test(ListServiceCases::class)
                    ->assertCountTableRecords(count($cases))->assertCanSeeTableRecords($cases);
            }
        };
        $check(['Aguardando execução' => [$waiting, $planning, $released], 'Em execução' => [], 'Concluídas' => [],
            'Atendimentos cancelados' => [$cancelled, $proposal->serviceCase, $requestCase]], true);
        $technician = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($technician);
        $this->roleFor($technician, PermissionKey::ExecutionsRecord, PermissionKey::CustomerRequestsView);
        $this->actingAs($technician->user);
        $check(['Aguardando execução' => [$released], 'Em execução' => [], 'Concluídas' => [], 'Atendimentos cancelados' => [$requestCase]], false);
        Livewire::withQueryParams(['filters' => ['operation' => ['value' => 'cancelled']]])
            ->test(ListServiceCases::class)->assertCountTableRecords(0);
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
            if ($area === 'atendimento') {
                $this->assertSame(1, substr_count($dom->body->textContent, 'Solicitação em rascunho'));
                $page->assertSeeInOrder(['Inspeção de manômetro', 'Calibração de paquímetro', 'Quantidade total de serviços', '3'])->assertDontSee('Anexos da solicitação');
                $page->assertSeeInOrder(['Aberto em', $case->created_at->timezone($this->member->tenant->timezone)->format('d/m/Y H:i'), 'Aberto por', $this->member->user->name]);
            } else {
                $this->assertSame('Solicitação em rascunho', trim($dom->querySelector('h1 .fi-badge')->textContent));
                $page->assertDontSee('Aberto por')->assertDontSee('Aberto em');
            }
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
        $this->assertCaseStage($flow()->assertSee('Proposta aprovada')->assertSee('OS gerada')->html(), 'Aguardando abertura da OS');
        app(SwitchActingMode::class)->execute($member->user, $profile->id, app(TenantContext::class)->modeStamp());
        $restricted = $flow()->assertDontSee('Liberar OS')->assertDontSee('Proposta aprovada')->assertDontSee('OS gerada')
            ->assertDontSee('OS em rascunho')->assertDontSee('Aguardando abertura da OS')->assertDontSee('Equipamentos recebidos');
        $restrictedDom = HTMLDocument::createFromString($restricted->html(), LIBXML_NOERROR, 'UTF-8');
        $this->assertNull($restrictedDom->querySelector('.flow-toggle, .flow-overview'));
        $this->assertSame('Solicitação concluída', trim($restrictedDom->querySelector('h1 .fi-badge.fi-color-success')->textContent));
        $this->assertCaseStage($restricted->assertDontSee('data-advance-description')->html(), 'Solicitação concluída', 'success');
        $this->assertSame(1, substr_count($restricted->html(), '<h3>Solicitação concluída</h3>'));
        $this->assertCaseStage($restricted->set('tab', 'itens')->assertDontSee('Adicionar serviço')->html(), 'Solicitação concluída', 'success');
        $restricted->set('subTab', 'recebimento')->assertDontSee('Adicionar equipamento')->assertDontSee('id="case-custody"', false)
            ->assertDontSee('subaba=recebimento');
        $this->caseServicesPage($case)->assertDontSee('Vincular equipamentos')->assertDontSee('Vincular serviço')->assertDontSee('Adicionar equipamento')
            ->assertDontSee('Ações do item 01')->assertDontSee('Excluir item')
            ->assertSee('data-case-items-quantity', false)->assertDontSee('Total estimado')->assertDontSee('Total da proposta')
            ->assertDontSee('Valor unitário')->assertDontSee('R$');
    }

    private function caseServicesPage(ServiceCase $case)
    {
        return Livewire::withQueryParams(['aba' => 'itens', 'subaba' => 'servicos'])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
    }

    public function test_fifty_instruments_preserve_the_two_document_lines_before_and_after_linking(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $assets = collect(range(1, 50))->map(fn ($number) => $this->equipment('VINCULO-'.$number));
        $maintenance = Service::factory()->create([
            'name' => 'Manutenção', 'active' => true, 'requires_asset' => true, 'compatibility_mode' => 'all',
            'execution_modes' => 'laboratory', 'default_classification' => 'non_accredited',
        ]);
        $this->data['items'][0]['quantity'] = 50;
        $this->data['items'][0]['description'] = 'Calibração de instrumentos';
        $this->data['items'][] = ['service_id' => $maintenance->id, 'description' => 'Manutenção preventiva', 'quantity' => 20, 'unit_price' => '100.00', 'planned_mode' => 'laboratory'];
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $this->captureCase($case, 'proposta-vinculos-antes');
        $page = $this->caseServicesPage($case);
        $page->callAction('linkEquipment', ['asset_ids' => $assets->take(20)->pluck('id')->all()], [
            'document' => $proposal->draftRevision->getTable(), 'line' => $proposal->draftRevision->items->first()->id,
        ])->assertHasNoActionErrors();
        $this->captureCase($case, 'proposta-vinculos-depois');
        $this->approve($this->issue($proposal));
        $order = app(StartWorkOrderPlanning::class)->execute($actor, WorkOrder::sole());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $this->captureCase($case->refresh(), 'os-vinculos-antes');
        $revision = $order->releasedRevision;
        $page = $this->caseServicesPage($case);
        foreach ($revision->items as $line) {
            $ids = $assets->take((int) $line->quantity)->pluck('id')->diff($line->equipmentLinks->pluck('asset_id'))->values()->all();
            $page->callAction('linkEquipment', ['asset_ids' => $ids], ['document' => $revision->getTable(), 'line' => $line->id])->assertHasNoActionErrors();
            $this->assertSame((int) $line->quantity, $line->equipmentLinks()->count());
        }
        $this->captureCase($case, 'os-vinculos-depois');
        Livewire::test(CaseCustody::class, ['caseId' => $case->id])->assertCountTableRecords(50)
            ->filterTable('event_type', 'not_received')->assertCountTableRecords(50);
        $renderer = new PdfRenderer;
        $commercial = $proposal->fresh()->currentRevision->snapshot;
        $plan = $revision->fresh()->snapshot;
        $this->assertCount(2, $commercial['items']);
        $this->assertCount(2, $plan['items']);
        $this->assertSame($revision->snapshot, $plan);
        foreach ([$renderer->renderProposal($commercial, false), $renderer->renderOrder($plan)] as $index => $pdf) {
            $this->assertStringStartsWith('%PDF-', $pdf);
            if ($tool = (new ExecutableFinder)->find('pdftotext')) {
                $text = (new Process([$tool, '-', '-'], input: $pdf))->mustRun()->getOutput();
                $this->assertStringNotContainsString('VINCULO-', $text);
                $this->assertStringContainsString('Manutenção', $text);
                if ($index === 1) {
                    $this->assertStringNotContainsString('R$', $text);
                }
            }
        }
    }

    private function assertServiceTotals(string $html, string $quantity, ?string $label, ?string $total, ?string $discount = null, ?string $subtotal = null): void
    {
        $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $footer = $dom->querySelector('[data-case-items-totals]');
        $this->assertNotNull($footer);
        $this->assertNull($dom->querySelector('.case-items-scroll [data-case-items-totals]'));
        $this->assertSame($quantity, trim($footer->querySelector('[data-case-items-quantity]')->textContent));
        if ($label === null) {
            $this->assertNull($footer->querySelector('[data-case-items-total]'));
            $this->assertStringNotContainsString('R$', $footer->textContent);

            return;
        }

        $this->assertStringContainsString($label, $footer->textContent);
        $this->assertSame($total, trim($footer->querySelector('[data-case-items-total]')->textContent));
        if ($discount === null) {
            $this->assertStringNotContainsString('Desconto', $footer->textContent);
            $this->assertStringNotContainsString('Subtotal', $footer->textContent);
        } else {
            $this->assertStringContainsString($discount, $footer->textContent);
            $this->assertStringContainsString($subtotal, $footer->textContent);
        }
    }

    public function test_ten_assets_and_twelve_services_preserve_two_lines_and_negotiated_total(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $assets = collect(range(1, 10))->map(fn ($index) => $this->equipment('LOTE-'.$index));
        $services = collect(['Calibração', 'Manutenção'])->map(fn ($name) => Service::factory()->create([
            'name' => $name, 'active' => true, 'requires_asset' => true, 'compatibility_mode' => 'all',
            'execution_modes' => 'laboratory', 'default_classification' => 'non_accredited',
        ]));
        $this->data['items'] = $services->map(fn ($service, $index) => [
            'service_id' => $service->id, 'quantity' => $index ? 2 : 10, 'unit_price' => $index ? '100.00' : '150.00',
            'planned_mode' => 'laboratory', 'description' => $service->name,
        ])->all();
        $proposal = $this->issue($this->proposalFromRequest());
        $commercial = $proposal->currentRevision;
        $this->assertSame('1700.00', $commercial->grand_total);
        $this->assertCount(2, $commercial->snapshot['items']);
        $this->assertNull($commercial->items->first()->asset_type_id);
        $this->approve($proposal);
        $order = WorkOrder::sole();
        $lines = $order->initialRevision->items;
        $links = [];
        foreach ($lines as $line) {
            $links['WorkOrderRevisionItem-'.$line->id] = $assets->take((int) $line->quantity)->pluck('id')->all();
        }
        app(RecordAssetCustody::class)->execute($actor, $order, (string) Str::uuid(), AssetCustodyEventType::Received, [
            'asset_ids' => $assets->pluck('id')->all(), 'occurred_at' => '2026-01-02 10:00:00', 'links' => $links,
        ]);
        $this->assertCount(10, $order->custodyEvents);
        $this->assertSame(12, $lines->sum(fn ($line) => $line->equipmentLinks()->count()));
        $order = app(StartWorkOrderPlanning::class)->execute($actor, $order);
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $snapshot = $order->releasedRevision->snapshot;
        $this->assertCount(2, $snapshot['items']);
        foreach ($order->releasedRevision->items as $line) {
            foreach ($line->equipmentLinks as $link) {
                app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                    'mode' => 'laboratory', 'location_kind' => 'own_laboratory', 'planned_item_id' => $line->id, 'service_id' => $line->service_id,
                    'quantity' => '1', 'status' => 'performed', 'performed_on' => now($this->member->tenant->timezone)->toDateString(),
                    'asset_id' => $link->asset_id, 'technical' => ['results' => 'Valor fictício'],
                ]);
            }
        }
        $this->assertCount(12, $order->executionItems);
        $this->assertCount(10, $order->executionItems->pluck('asset_id')->unique());
        $this->assertSame($snapshot, $order->releasedRevision->fresh()->snapshot);
        $this->assertSame($commercial->content_hash, $commercial->fresh()->content_hash);
        $case = ServiceCase::sole();
        $this->captureCase($case, 'itens-servicos');
        Livewire::test(CaseCustody::class, ['caseId' => $case->id])->assertCountTableRecords(10)
            ->assertSee('2 serviços')->assertSee('1 serviço')->assertSee('LOTE-1')->assertDontSee('1.700,00');
        $panel = $this->caseServicesPage($case)->mountAction('viewEquipment', ['line' => $lines->last()->id, 'document' => 'work_order_revisions'])
            ->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('LOTE-1', $panel);
        $this->assertStringContainsString('LOTE-2', $panel);
        $this->assertStringNotContainsString('LOTE-10', $panel);
        $base = '/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=';
        foreach (['execucao', 'itens', 'itens&subaba=recebimento', 'recebimento'] as $area) {
            $response = $this->get($base.$area)->assertOk()->assertDontSee('data-equipment-links', false);
            if (str_contains($area, 'recebimento')) {
                $response->assertSee('id="case-custody"', false)->assertDontSee('case-items-table');
            } elseif ($area === 'itens') {
                $response->assertSee('case-items-table')->assertDontSee('subaba=vinculos')->assertSee('data-equipment-counter', false);
                $this->assertServiceTotals($response->getContent(), '12', 'Total da proposta', 'R$ 1.700,00');
            }
        }
        $this->get($base.'itens&subaba=vinculos&linha='.$lines->last()->id.'&documento=work_order_revisions')
            ->assertOk()->assertSee('Manutenção')->assertSee('case-items-table')->assertDontSee('data-equipment-links', false);

    }

    public function test_identification_lists_only_case_assets_without_receipt_or_automatic_link(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $request = app(ManageCustomerRequests::class)->save($actor, [
            'customer_id' => $this->data['customer_id'],
            'items' => [['service_id' => $this->data['items'][0]['service_id'], 'quantity' => 3, 'planned_mode' => 'laboratory']],
        ]);
        $case = ServiceCase::sole();
        $line = $request->items->sole();
        $first = $this->equipment('CAMPO-01');
        $second = $this->equipment('CAMPO-02');
        $this->equipment('FORA-DO-ATENDIMENTO');
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $foreign = AssetFixture::existing(['customer_id' => $other->id, 'status' => 'active', 'asset_type_id' => $line->asset_type_id, 'tag' => 'OUTRO']);
        $this->captureCase($case, 'itens-vazio');
        $equipment = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $page = $equipment()->assertSee('Nenhum equipamento encontrado')->assertSee('Adicionar equipamento')
            ->assertDontSee('Apenas adicionar')->assertTableActionDoesNotExist('receive')->assertDontSee('CAMPO-01');
        $this->invalid(fn () => app(IdentifyCaseEquipment::class)->execute($actor, $case, [$first->id, $foreign->id]), 'asset_ids');
        $this->assertSame(0, ServiceCaseAsset::count());
        $page->callTableAction('addEquipment', null, ['asset_id' => $foreign->id])->assertHasActionErrors(['asset_id'])
            ->unmountAction();
        $this->assertSame(0, ServiceCaseAsset::count());
        $page->callTableAction('addEquipment', null, ['asset_id' => $first->id])->assertHasNoActionErrors()
            ->callTableAction('addEquipment', null, ['asset_id' => $second->id])->assertHasNoActionErrors()
            ->assertSee('CAMPO-01')->assertSee('CAMPO-02')->assertSee('0 serviços')->assertSee('Vincular serviço')
            ->assertDontSee('FORA-DO-ATENDIMENTO');
        $this->assertSame(0, $line->equipmentLinks()->count());
        app(IdentifyCaseEquipment::class)->execute($actor, $case, [$first->id]);
        $this->assertSame(2, ServiceCaseAsset::count());
        $this->caseServicesPage($case)->assertSee('0/3')
            ->assertSeeInOrder(['Ações do item 01', 'Editar item 01', 'Vincular equipamentos', 'Excluir']);
        Livewire::withQueryParams(['aba' => 'itens', 'subaba' => 'recebimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->callAction('linkContractedService', ['line' => $line->id], ['equipment' => $first->id, 'document' => $request->getTable()])
            ->assertHasNoActionErrors()->assertDispatched('case-equipment-changed');
        $equipment()->assertSee('1 serviço')->assertSee('data-equipment-actions', false);
        $this->caseServicesPage($case)->assertSee('1/3')->assertSee('Gerenciar vínculos');
        $this->assertSame($first->id, $line->equipmentLinks()->sole()->asset_id);
        $this->assertSame(0, $request->custodyEvents()->count());
        // Both browser scenarios save the second link. Start each with the same partial allocation.
        foreach (['itens-parcial', 'itens-vincular'] as $stage) {
            DB::beginTransaction();
            try {
                $this->captureCase($case, $stage);
            } finally {
                DB::rollBack();
            }
        }
        $args = ['line' => $line->id, 'document' => $request->getTable()];
        $edit = $this->caseServicesPage($case)->mountAction('linkEquipment', $args);
        $panel = $edit->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('CAMPO-01', $panel);
        $this->assertStringContainsString('Saldo disponível 2', $panel);
        $edit->set('mountedActions.0.data.remove', [$first->id])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(0, $line->equipmentLinks()->count());
        $equipment()->assertCountTableRecords(2)->assertSee('0 serviços');
        $editor = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($editor, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $this->activate($editor);
        $this->actingAs($editor->user);
        $equipment()->assertSee('Adicionar equipamento')->assertDontSee('Adicionar e receber')->assertDontSee('Não recebido')
            ->assertTableColumnHidden('receipt_status')
            ->assertTableActionDoesNotExist('receive')->assertTableActionDoesNotExist('receiveAsset')
            ->assertSee('Vincular serviço')->assertTableActionVisible('addEquipment')
            ->mountTableAction('addEquipment')->set('mountedActions.0.data.asset_id', $second->id)
            ->assertMountedActionModalDontSee('Registrar recebimento agora');
        $this->assertSame(0, $request->custodyEvents()->count());
        $this->activate($this->member);
        $this->actingAs($actor);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->activate($viewer);
        $this->assertDenied(fn () => app(IdentifyCaseEquipment::class)->execute($viewer->user, $case, [$second->id]));
        $outside = TenantMembership::factory()->create();
        $this->activate($outside);
        $this->assertDenied(fn () => app(IdentifyCaseEquipment::class)->execute($outside->user, $case, [$first->id]));
    }

    public function test_case_equipment_registration_suggests_permanent_values_without_overwriting_them_from_the_request(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $type = app(SaveAssetType::class)->execute($this->member->user, null, [
            'name' => 'Transmissor de pressão', 'active' => true, 'fields' => [
                ['label' => 'Limite superior', 'type' => 'decimal', 'unit' => 'bar', 'min' => '0', 'max' => '100', 'required' => false],
                ['label' => 'Digital', 'type' => 'boolean', 'required' => false],
                ['label' => 'Conexão', 'type' => 'select', 'options' => ['Axial', 'Radial'], 'required' => true],
                ['label' => 'Faixa de medição', 'type' => 'range', 'unit' => '°C', 'required' => false],
            ],
        ]);
        [$limit, $digital, $connection, $range] = array_column($type->currentVersion->schema['fields'], 'key');
        $case = ServiceCase::sole();
        $this->captureCase($case, 'itens-cadastro-tecnico');
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $path = "data.items.$key";
        $page->set("$path.kind", 'asset')->set("$path.description", 'Inspeção na bancada')
            ->mountAction(TestAction::make('registerAsset')->schemaComponent("items.$key.asset_id"))
            ->assertMountedActionModalDontSee('Especificações técnicas')
            ->set('mountedActions.0.data.asset_type_id', $type->id)
            ->assertSet('mountedActions.0.data.asset_type_version_id', $type->current_version_id)
            ->assertMountedActionModalSee(['Especificações técnicas', 'Limite superior', 'bar', 'Digital', 'Conexão'])
            ->set('mountedActions.0.data.tag', 'PRESS-23')
            ->set("mountedActions.0.data.specifications.$digital", '0')
            ->set('mountedActions.0.data.asset_type_id', $this->data['items'][0]['asset_type_id'])
            ->callMountedAction()->assertHasActionErrors(['discard_specifications'])
            ->set('mountedActions.0.data.asset_type_id', $type->id)
            ->assertSet("mountedActions.0.data.specifications.$digital", '0')
            ->set("mountedActions.0.data.specifications.$limit", '120')
            ->callMountedAction()->assertHasActionErrors(["specifications.$limit"])
            ->assertSet("mountedActions.0.data.specifications.$digital", '0')
            ->assertSet('mountedActions.0.data.tag', 'PRESS-23');
        $this->assertFalse(Asset::whereTag('PRESS-23')->exists());
        $page->set("mountedActions.0.data.specifications.$limit", '75,5')
            ->set("mountedActions.0.data.specifications.$range.from", '-50')
            ->callMountedAction()->assertHasActionErrors(["specifications.$range.to"])
            ->set("mountedActions.0.data.specifications.$range.to", '300')
            ->callMountedAction()->assertHasNoActionErrors();
        $asset = Asset::whereTag('PRESS-23')->sole();
        $this->assertSame($type->current_version_id, $asset->asset_type_version_id);
        $this->assertSame('75.5', $asset->specifications[$limit]);
        $this->assertEquals(['from' => '-50', 'to' => '300'], $asset->specifications[$range]);
        $this->assertFalse($asset->specifications[$digital]);
        $this->assertArrayNotHasKey($connection, $asset->specifications);
        $this->assertTrue(ServiceCaseAsset::where('service_case_id', $case->id)->where('asset_id', $asset->id)->exists());
        $page->assertSet("$path.asset_id", $asset->id)->assertSet("$path.description", 'Inspeção na bancada')
            ->assertSet("$path.equipment_data.$limit", '75.5')->assertSet("$path.equipment_data.$digital", '0')
            ->assertSet("$path.equipment_data.$range.from", '-50')->assertSet("$path.equipment_data.$range.to", '300')
            ->set("$path.equipment_data.$range.to", '250,5')
            ->assertSee('Sugestão do cadastro')
            ->set("$path.equipment_data.$limit", '50,2')->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame('50.2', $request->items()->where('asset_id', $asset->id)->sole()->equipment_data[$limit]);
        $this->assertSame('75.5', $asset->refresh()->specifications[$limit]);
        $this->assertSame('300', $asset->specifications[$range]['to']);
        $this->assertSame('250.5', $request->items()->where('asset_id', $asset->id)->sole()->equipment_data[$range]['to']);
        $this->assertSame(0, $request->custodyEvents()->count());
        $this->captureCase($case, 'editar-equipamento');
    }

    public function test_service_link_drawer_registers_equipment_without_receipt(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'],
            'items' => [['service_id' => $this->data['items'][0]['service_id'], 'quantity' => 3, 'planned_mode' => 'laboratory']],
        ]);
        $case = ServiceCase::sole();
        $line = $request->items->sole();
        $args = ['line' => $line->id, 'document' => $request->getTable()];
        $existing = $this->equipment('VINCULO-EXISTENTE');
        $registrar = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($registrar);
        $this->roleFor($registrar, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::AssetsManage);
        $this->actingAs($registrar->user);
        $this->assertFalse($registrar->user->can('receive', $request));
        $page = $this->caseServicesPage($case)->mountAction('linkEquipment', $args)
            ->assertMountedActionModalSee('Cadastrar novo equipamento')
            ->set('mountedActions.0.data.asset_ids', [$existing->id])
            ->mountAction(TestAction::make('registerAsset')->schemaComponent('asset_ids', 'mountedActionSchema0'))
            ->assertSet('mountedActions.1.data.asset_type_id', $line->asset_type_id)
            ->fillForm(['tag' => 'VINCULO-NOVO', 'manufacturer' => 'Fabricante fictício', 'model' => 'M-25'])
            ->callMountedAction()->assertHasNoActionErrors();

        $created = Asset::where('tag', 'VINCULO-NOVO')->sole();
        $this->assertSame('Fabricante fictício', $created->manufacturer);
        $this->assertSame('M-25', $created->model);
        $ids = [$existing->id, $created->id];
        $page->assertSet('mountedActions.0.data.asset_ids', $ids);
        $this->assertSame($request->customer_id, $created->customer_id);
        $this->assertSame($created->id, ServiceCaseAsset::where('service_case_id', $case->id)->sole()->asset_id);
        $this->assertSame(0, $line->equipmentLinks()->count());
        $this->assertSame(0, $request->custodyEvents()->count());

        $page->callMountedAction()->assertHasNoActionErrors()->assertDispatched('case-equipment-changed');
        $this->assertEqualsCanonicalizing($ids, $line->equipmentLinks()->pluck('asset_id')->all());
        $this->assertSame(0, $request->custodyEvents()->count());

        $editor = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($editor);
        $this->roleFor($editor, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustodyRecord);
        $this->actingAs($editor->user);
        $this->caseServicesPage($case)->mountAction('linkEquipment', $args)
            ->assertMountedActionModalSee('Equipamentos do cliente')->assertMountedActionModalDontSee('Cadastrar novo equipamento');
    }

    public function test_request_equipment_follows_conversion_and_blocks_overbooking_or_foreign_assets(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        Filament::setTenant($this->member->tenant->refresh());
        $customer = Customer::findOrFail($this->data['customer_id']);
        $requests = app(ManageCustomerRequests::class);
        $draft = $requests->save($actor, [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->create(['name' => 'Contato fictício'])->id,
            'items' => [['service_id' => $this->data['items'][0]['service_id'], 'quantity' => 3, 'planned_mode' => 'laboratory']],
        ]);
        $line = $draft->items->sole();
        $this->assertSame($this->data['items'][0]['asset_type_id'], $line->asset_type_id);
        $assets = collect(range(1, 4))->map(fn ($number) => $this->equipment('ORIGEM-'.$number));
        $ids = $assets->take(3)->pluck('id')->all();
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $foreign = AssetFixture::existing(['customer_id' => $other->id, 'status' => 'active', 'asset_type_id' => $line->asset_type_id, 'tag' => 'OUTRO']);
        $this->invalid(fn () => ItemEquipment::add($line, [$foreign->id]), 'items');
        $args = ['line' => $line->id, 'document' => $draft->getTable()];
        $page = $this->caseServicesPage(ServiceCase::sole());
        $page->callAction('linkEquipment', ['asset_ids' => array_slice($ids, 0, 2)], $args)->assertHasNoActionErrors()->assertDispatched('case-equipment-changed');
        $this->caseServicesPage(ServiceCase::sole())->assertSee('2/3');
        $page->callAction('linkEquipment', ['asset_ids' => [$ids[2]]], $args)->assertHasNoActionErrors()->assertDispatched('case-equipment-changed');
        $this->caseServicesPage(ServiceCase::sole())->assertSee('3/3');
        $this->invalid(fn () => ItemEquipment::add($line, [$assets->last()->id]), 'items');
        $input = $draft->draftData();
        $input['items'][0]['quantity'] = 2;
        $this->invalid(fn () => $requests->save($actor, $input, $draft, $draft->version), 'items');
        $this->assertSame('3.000', $line->fresh()->quantity);
        $requests->submit($actor, $draft, $draft->version);
        $proposal = app(ConvertCustomerRequest::class)->start($actor, ServiceCase::sole());
        $converted = $proposal->draftRevision->items->sole();
        $this->assertSame($line->id, $converted->source_request_item_id);
        $this->assertEqualsCanonicalizing($ids, $converted->equipmentLinks->pluck('asset_id')->all());
    }

    public function test_case_service_order_survives_conversion_issue_and_acceptance_with_original_links(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $customer = Customer::findOrFail($this->data['customer_id']);
        $requests = app(ManageCustomerRequests::class);
        $items = [];
        foreach (['Pressão', 'Temperatura', 'Dimensional'] as $index => $name) {
            $service = Service::factory()->create(['name' => $name, 'default_classification' => 'non_accredited',
                'active' => true, 'execution_modes' => 'laboratory', 'compatibility_mode' => 'all']);
            $items[] = ['service_id' => $service->id, 'description' => $name, 'asset_type_id' => $this->data['items'][0]['asset_type_id'],
                'quantity' => 1, 'negotiated_price' => (string) (10 + $index)];
        }
        $request = $requests->save($actor, [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->create(['name' => 'Solicitante'])->id,
            'items' => $items,
        ]);
        $case = ServiceCase::sole();
        [$a, $b, $c] = $request->items->modelKeys();
        $asset = $this->equipment('ORDEM-01');
        ItemEquipment::add($request->items->first(), [$asset->id]);
        if (env('CASE_REORDER_SCREENSHOTS')) {
            DB::beginTransaction();
            try {
                $this->captureCase($case, 'itens-ordem');
            } finally {
                DB::rollBack();
            }
        }

        $reorder = app(ReorderCaseItems::class);
        $version = $request->version;
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->assertSee('data-reorder-handle', false)->assertSee('Mover para cima')->assertSee('Mover para baixo')
            ->call('reorderCaseItem', $c, 0)->assertHasNoErrors()->assertDispatched('case-items-saved');
        $this->assertSame([$c, $a, $b], $request->refresh()->items->modelKeys());
        $this->invalid(fn () => $reorder->execute($actor, $request, $a, 0, $version), 'revision');
        $page->call('moveCaseItem', $a, 'down')->assertHasNoErrors();
        $this->assertSame([$c, $b, $a], $request->refresh()->items->modelKeys());
        $summary = Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Editar serviços')->assertSee('subaba=servicos')->assertSee('Modalidade')
            ->assertSeeInOrder(['Dimensional', 'Temperatura', 'Pressão', '1/1'])
            ->assertActionHidden('linkEquipment', ['document' => $request->getTable(), 'line' => $a])
            ->assertActionHidden('linkContractedService', ['document' => $request->getTable(), 'equipment' => $asset->id])
            ->assertDontSee('Adicionar serviço')->assertDontSee('data-item-actions', false)
            ->assertDontSee('data-reorder-handle', false)->assertDontSee('Gerenciar vínculos')->assertDontSee('Vincular equipamentos');
        $dom = HTMLDocument::createFromString($summary->html(), LIBXML_NOERROR, 'UTF-8');
        $this->assertCount(3, $dom->querySelectorAll('[data-case-summary] .case-items-table tbody tr [data-item-details]'));
        $this->assertServiceTotals($summary->html(), '3', 'Total estimado', 'R$ 33,00');
        $this->captureCase($case, 'resumo-servicos');
        $this->assertSame($asset->id, $request->items->last()->equipmentLinks->sole()->asset_id);
        $this->assertSame('10.00', $request->items->last()->negotiated_price);
        $request = $requests->submit($actor, $request, $request->version);
        $this->assertDenied(fn () => $reorder->execute($actor, $request, $a, 0, $request->version));

        $convert = app(ConvertCustomerRequest::class);
        $data = array_replace($convert->prepare($actor, $request->id), array_diff_key($this->data, ['items' => null]));
        $proposal = $convert->execute($actor, $request->id, $data);
        $draft = $proposal->draftRevision;
        $this->assertSame([$c, $b, $a], $draft->items->pluck('source_request_item_id')->all());
        [$third, $second, $first] = $draft->items->modelKeys();
        $fingerprint = $proposal->fingerprint();
        Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true])
            ->call('moveCaseItem', $first, 'up')->assertHasNoErrors()->assertDispatched('case-items-saved');
        $this->invalid(fn () => $reorder->execute($actor, $proposal, $first, 0, $fingerprint), 'revision');
        $this->assertSame([$third, $first, $second], $proposal->refresh()->draftRevision->items->modelKeys());
        $this->assertSame('33.00', $proposal->draftRevision->grand_total);
        $proposal = $this->issue($proposal);
        $snapshot = $proposal->currentRevision->snapshot;
        $this->assertSame([$third, $first, $second], array_column($snapshot['items'], 'id'));
        $this->assertDenied(fn () => $reorder->execute($actor, $proposal, $first, 0, $fingerprint));
        $this->approve($proposal);
        $planned = WorkOrder::sole()->initialRevision->items;
        $this->assertSame([$third, $first, $second], $planned->pluck('source_proposal_item_id')->all());
        $this->assertSame($asset->id, $planned[1]->equipmentLinks->sole()->asset_id);
        $this->assertSame($snapshot, $proposal->refresh()->currentRevision->snapshot);
        $this->caseServicesPage($case->refresh())->assertDontSee('data-reorder-handle', false);
        $copy = app(CreateProposalRevision::class)->execute($actor, $proposal, $proposal->current_revision_id, 'Revisar a ordem');
        $this->assertSame([$c, $a, $b], $copy->items->pluck('source_request_item_id')->all());
        $reorder->execute($actor, $proposal, $copy->items->last()->id, 0, $copy->fingerprint());
        $this->assertSame([$b, $c, $a], $copy->refresh()->items->pluck('source_request_item_id')->all());
        $this->assertSame($snapshot, $proposal->refresh()->currentRevision->snapshot);
        $this->assertSame($planned->modelKeys(), WorkOrder::sole()->initialRevision->items->modelKeys());
    }

    public function test_case_service_order_rejects_foreign_items_invalid_positions_and_read_only_access(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $draft = fn () => app(ManageCustomerRequests::class)->save($actor, [
            'customer_id' => $this->data['customer_id'], 'items' => [
                ['description' => 'Primeiro', 'quantity' => 1], ['description' => 'Segundo', 'quantity' => 1],
            ],
        ]);
        $request = $draft();
        $foreign = $draft()->items->first()->id;
        $ids = $request->items->modelKeys();
        $reorder = app(ReorderCaseItems::class);
        foreach ([[$foreign, 0], [$ids[0], -1], [$ids[1], 2]] as [$id, $position]) {
            $this->invalid(fn () => $reorder->execute($actor, $request, $id, $position, $request->version), 'items');
        }
        $reorder->execute($actor, $request, $ids[1], 0, $request->version);
        $input = $request->refresh()->draftData();
        $input['items'][] = ['description' => 'Novo', 'quantity' => 1];
        $request = app(ManageCustomerRequests::class)->save($actor, $input, $request, $request->version);
        $this->assertSame(['Segundo', 'Primeiro', 'Novo'], $request->items->pluck('description')->all());
        $ids = $request->items->modelKeys();
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true]);
        $page->call('openItemDetails', array_key_first($page->get('data.items')))
            ->call('reorderCaseItem', $ids[0], 1)->assertForbidden();
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user);
        $this->assertDenied(fn () => $reorder->execute($viewer->user, $request, $ids[0], 1, $request->version));
        $this->assertSame($ids, $request->refresh()->items->modelKeys());
        $outside = TenantMembership::factory()->create();
        $this->activate($outside);
        $this->assertDenied(fn () => $reorder->execute($outside->user, $request, $ids[0], 1, $request->version));
    }

    public function test_partial_equipment_links_follow_one_commercial_line_into_the_order(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['items'][0]['quantity'] = '3';
        $proposal = $this->proposalFromRequest();
        $line = $proposal->draftRevision->items->sole();
        $ids = [$this->equipment('A1')->id, $this->equipment('A2')->id];
        $case = ServiceCase::sole();
        $args = ['line' => $line->id, 'document' => $proposal->draftRevision->getTable()];
        $page = $this->caseServicesPage($case);
        $page->callAction('linkEquipment', ['asset_ids' => $ids], $args)->assertHasNoActionErrors();
        $this->assertEqualsCanonicalizing($ids, $line->equipmentLinks()->pluck('asset_id')->all());
        $page->callAction('linkEquipment', ['asset_ids' => [$ids[0]]], $args)->assertHasActionErrors();
        $this->approve($this->issue($proposal));
        $planned = WorkOrder::sole()->initialRevision->items->sole();
        $this->assertSame('3.000', $planned->quantity);
        $this->assertEqualsCanonicalizing($ids, $planned->equipmentLinks()->pluck('asset_id')->all());
        $this->assertSame(0, WorkOrder::sole()->custodyEvents()->count());
    }

    public function test_add_equipment_links_without_receiving_and_resets_between_entries(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->update(['name' => 'Calibração de manômetro']);
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'],
            'items' => [['service_id' => $service->id, 'quantity' => 3, 'planned_mode' => 'laboratory']],
        ]);
        $case = ServiceCase::sole();
        $first = $this->equipment('MAN-001');
        $first->update(['name' => 'Manômetro digital']);
        $second = $this->equipment('MAN-002');
        $second->update(['name' => 'Manômetro analógico']);
        $line = $request->items->sole();
        $selection = ['CustomerRequestItem-'.$line->id];
        DB::beginTransaction();
        try {
            $this->captureCase($case, 'adicionar-equipamento');
        } finally {
            DB::rollBack();
        }
        $path = 'mountedActions.0.data';
        $page = Livewire::test(CaseCustody::class, ['caseId' => $case->id])
            ->mountTableAction('addEquipment')->assertSet("$path.receive_now", false)
            ->assertMountedActionModalDontSee('Entregue por')
            ->set("$path.asset_id", $first->id)->assertMountedActionModalSee('Serviço para MAN-001')
            ->set("$path.service_lines", $selection)
            ->set("$path.asset_id", $second->id);
        $this->assertEmpty($page->get("$path.service_lines"));
        $page->set("$path.asset_id", $first->id)
            ->set("$path.service_lines", $selection)
            ->set("$path.receive_now", true)->assertMountedActionModalSee('Entregue por')
            ->set("$path.external_person_name", 'Pessoa fictícia')
            ->set("$path.receive_now", false)->assertSet("$path.service_lines", $selection)
            ->callMountedAction(['another' => true])->assertHasNoActionErrors()
            ->assertSet("$path.asset_id", null)->assertSet("$path.receive_now", false);
        $this->assertEmpty($page->get("$path.service_lines"));
        $this->assertEmpty($page->get("$path.external_person_name"));
        $this->assertSame(0, $request->custodyEvents()->count());
        $this->assertSame($first->id, $line->equipmentLinks()->sole()->asset_id);
        $page->set("$path.asset_id", $second->id)->callMountedAction()->assertHasNoActionErrors()
            ->assertCountTableRecords(2)->assertTableActionVisible('receiveAsset', $first)
            ->assertTableActionVisible('linkService', $second);
        $this->assertSame(0, $request->custodyEvents()->count());
        $this->assertSame(1, $line->equipmentLinks()->count());
    }

    public function test_add_equipment_links_to_issued_services_before_receipt_without_changing_the_offer(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['name' => 'Calibração de manômetro']);
        $service = Service::factory()->create(['name' => 'Inspeção em campo', 'execution_modes' => 'field',
            'active' => true, 'compatibility_mode' => 'all', 'default_classification' => 'non_accredited']);
        $this->data['items'][] = ['service_id' => $service->id, 'asset_type_id' => $this->data['items'][0]['asset_type_id'],
            'planned_mode' => 'field', 'quantity' => 1, 'unit_price' => '120.00', 'description' => 'Inspeção externa'];
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $issued = $proposal->currentRevision;
        $before = $issued->getRawOriginal();
        [$lab, $field] = $issued->items;
        $bench = $this->equipment('MAN-001');
        $outside = $this->equipment('CAMPO-02');
        $this->assertFalse($this->member->user->can('update', $proposal));
        $this->captureCase($case, 'vinculo-sem-entrada');
        $path = 'mountedActions.0.data';
        $table = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $selected = ['ProposalItem-'.$lab->id];
        $table()->mountTableAction('addEquipment')->set("$path.asset_id", $bench->id)
            ->assertSet("$path.receive_now", false)->assertMountedActionModalSee('Serviço para MAN-001')
            ->set("$path.service_lines", $selected)->set("$path.receive_now", true)->assertSet("$path.service_lines", $selected)
            ->set("$path.receive_now", false)->assertSet("$path.service_lines", $selected)
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('case-items-saved');
        $this->assertSame($bench->id, $lab->equipmentLinks()->sole()->asset_id);
        $this->assertSame('assignment', $lab->equipmentLinks()->sole()->origin);

        $receiver = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($receiver, PermissionKey::CustomerRequestsView, PermissionKey::CustodyRecord);
        $this->activate($receiver);
        $this->actingAs($receiver->user);
        $this->assertFalse($receiver->user->can('view', $proposal));
        $table()->mountTableAction('addEquipment')->set("$path.asset_id", $outside->id)
            ->assertMountedActionModalSee('Serviço para CAMPO-02')->assertMountedActionModalDontSeeHtml(['165,50', '165.50', 'Inspeção externa'])
            ->set("$path.service_lines", ['ProposalItem-'.$field->id])->assertMountedActionModalDontSee('Registrar recebimento agora')
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame($outside->id, $field->equipmentLinks()->sole()->asset_id);
        $table()->assertTableActionHidden('receiveAsset', $outside)->assertTableActionVisible('receiveAsset', $bench);
        $this->activate($this->member);
        $this->actingAs($this->member->user);
        $this->assertSame(0, $case->customerRequest->custodyEvents()->count());
        $this->assertSame(1, $proposal->revisions()->count());
        $this->assertSame($before, $issued->fresh()->getRawOriginal());
        $this->assertSame($lab->getRawOriginal(), $lab->fresh()->getRawOriginal());
        $this->approve($proposal->refresh());
        $order = WorkOrder::sole();
        $this->assertEqualsCanonicalizing([$bench->id, $outside->id], $order->initialRevision->items->flatMap->equipmentLinks->pluck('asset_id')->all());
        $this->assertSame(0, $order->custodyEvents()->count());
        $this->invalid(fn () => app(AddCaseEquipment::class)->identify($case, $this->equipment('OBSOLETO')->id, $selected), 'service_lines');
        $this->assertSame(2, ServiceCaseAsset::count());
    }

    public function test_add_equipment_links_on_direct_issued_proposal_without_custody_permission_or_request(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, $this->data));
        $case = ServiceCase::sole();
        $asset = $this->equipment('DIRETA-02');
        $line = $proposal->currentRevision->items->sole();
        $commercial = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($commercial, PermissionKey::ProposalsManage);
        $this->activate($commercial);
        $this->actingAs($commercial->user);
        $this->assertFalse($commercial->user->can('update', $proposal));
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'recebimento')->assertSee('Adicionar equipamento');
        Livewire::test(CaseCustody::class, ['caseId' => $case->id])->mountTableAction('addEquipment')
            ->set('mountedActions.0.data.asset_id', $asset->id)->assertMountedActionModalDontSee('Registrar recebimento agora')
            ->set('mountedActions.0.data.service_lines', ['ProposalItem-'.$line->id])->callMountedAction()->assertHasNoActionErrors()
            ->assertTableActionDoesNotExist('receiveAsset')->assertTableActionDoesNotExist('removeEquipment');
        $this->assertSame($asset->id, $line->equipmentLinks()->sole()->asset_id);
        $this->assertNull($case->fresh()->customer_request_id);
        $other = $this->equipment('DIRETA-03');
        $attempt = fn () => app(AddCaseEquipment::class)->identify($case, $other->id, ['ProposalItem-'.$line->id]);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::ProposalsRecordDecision);
        $this->activate($viewer);
        $this->actingAs($viewer->user);
        $this->assertFalse($viewer->user->can('assignEquipment', $proposal));
        $this->assertDenied($attempt);
        Livewire::test(CaseCustody::class, ['caseId' => $case->id])->assertForbidden();
        $this->activate($this->member);
        $this->actingAs($this->member->user);
        $this->travel(31)->days();
        $this->assertFalse($this->member->user->can('assignEquipment', $proposal));
        $this->assertNull(AddCaseEquipment::assignmentDocument($case->fresh()));
        $this->assertDenied($attempt);
        $this->assertSame(1, ServiceCaseAsset::count());
    }

    public function test_receipt_selects_services_for_the_row_and_adding_one_asset_checks_its_services(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $first = $this->equipment('MAN-001');
        $second = $this->equipment('MAN-002');
        $first->update(['name' => 'Manômetro digital']);
        $otherType = app(SaveAssetType::class)->execute($this->member->user, null, ['name' => 'Termômetro', 'active' => true, 'fields' => []]);
        $calibration = Service::findOrFail($this->data['items'][0]['service_id']);
        $calibration->update(['name' => 'Calibração de Manômetro']);
        $maintenance = Service::factory()->create([
            'name' => 'Manutenção de Manômetro', 'active' => true, 'requires_asset' => true,
            'compatibility_mode' => 'all', 'execution_modes' => 'laboratory', 'default_classification' => 'non_accredited',
        ]);
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'],
            'items' => [
                ['service_id' => $calibration->id, 'quantity' => 2, 'planned_mode' => 'laboratory'],
                ['service_id' => $maintenance->id, 'quantity' => 1, 'planned_mode' => 'laboratory'],
                ['service_id' => $maintenance->id, 'asset_type_id' => $otherType->id, 'quantity' => 1, 'planned_mode' => 'laboratory'],
            ],
        ]);
        $case = ServiceCase::sole();
        app(IdentifyCaseEquipment::class)->execute($this->member->user, $case, [$first->id]);
        $this->captureCase($case, 'receber-servico');
        [$one, $two] = $request->items;
        $both = ['CustomerRequestItem-'.$one->id, 'CustomerRequestItem-'.$two->id];
        $this->invalid(fn () => ReceiptServices::links($request, [$first->id, $second->id], [
            $first->id => $both, $second->id => [$both[1]],
        ]), "services_by_asset.$second->id");
        $fields = 'mountedActions.0.data.services_by_asset';
        $page = Livewire::test(CaseCustody::class, ['caseId' => $case->id])
            ->mountTableAction('receiveAsset', $first)
            ->assertMountedActionModalSee('Serviço para MAN-001')
            ->assertMountedActionModalDontSeeHtml('CustomerRequestItem-'.$request->items->last()->id)
            ->assertMountedActionModalDontSee('Vincular ao serviço ·')
            ->set("$fields.$first->id", $both)
            ->set('mountedActions.0.data.asset_ids', [$second->id])
            ->assertMountedActionModalDontSee('Serviço para MAN-002')
            ->callMountedAction()->assertHasActionErrors(['asset_ids.0']);
        $this->assertSame(0, $request->custodyEvents()->count());
        $page->set('mountedActions.0.data.asset_ids', [$first->id])
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('case-custody-saved');
        $this->assertSame($first->id, $request->custodyEvents()->sole()->asset_id);
        $page->mountTableAction('addEquipment')
            ->set('mountedActions.0.data.asset_id', $second->id)
            ->assertMountedActionModalSee('Serviço para MAN-002')
            ->assertMountedActionModalDontSeeHtml($both[1])
            ->set('mountedActions.0.data.receive_now', true)
            ->set('mountedActions.0.data.service_lines', $both)
            ->callMountedAction()->assertHasActionErrors();
        $this->assertSame(1, $request->custodyEvents()->count());
        $page->set('mountedActions.0.data.service_lines', [$both[0]])
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('case-custody-saved');
        $this->assertSame(2, $request->custodyEvents()->count());
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $one->equipmentLinks()->pluck('asset_id')->all());
        $this->assertSame($first->id, $two->equipmentLinks()->sole()->asset_id);
    }

    public function test_receipt_uses_only_the_selected_order_line_and_allows_an_unlinked_asset(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $first = $this->equipment('OS-001');
        $second = $this->equipment('OS-002');
        $this->approve($this->issue($this->proposalFromRequest()));
        $order = WorkOrder::sole();
        $line = $order->initialRevision->items->sole();
        $field = 'service_lines';
        $page = Livewire::test(CaseCustody::class, ['caseId' => ServiceCase::sole()->id])
            ->mountTableAction('addEquipment')->set('mountedActions.0.data.asset_id', $first->id)
            ->set('mountedActions.0.data.receive_now', true)
            ->set("mountedActions.0.data.$field", ['ProposalItem-'.$line->source_proposal_item_id])
            ->callMountedAction()->assertHasActionErrors();
        $this->assertSame(0, $order->custodyEvents()->count());
        $page->set("mountedActions.0.data.$field", ['WorkOrderRevisionItem-'.$line->id])
            ->callMountedAction()->assertHasNoActionErrors();
        $page->mountTableAction('addEquipment')->set('mountedActions.0.data.asset_id', $second->id)
            ->set('mountedActions.0.data.receive_now', true)
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(2, $order->custodyEvents()->count());
        $this->assertSame($first->id, $line->equipmentLinks()->sole()->asset_id);
    }

    public function test_case_equipment_combines_links_identification_and_physical_receipts(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $actor = $this->member->user;
        $this->data['items'][0]['quantity'] = '3';
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $request = $case->customerRequest;
        $linked = $this->equipment('VINCULADO-01');
        $identified = $this->equipment('IDENTIFICADO-02');
        $received = $this->equipment('RECEBIDO-03');
        $received->update(['name' => 'Manômetro digital', 'serial_number' => 'MD-1234']);
        $unrelated = $this->equipment('FORA-04');
        $line = $proposal->draftRevision->items->sole();
        $this->caseServicesPage($case)->callAction('linkEquipment', ['asset_ids' => [$linked->id]], [
            'line' => $line->id, 'document' => $proposal->draftRevision->getTable(),
        ])->assertHasNoActionErrors();
        app(IdentifyCaseEquipment::class)->execute($actor, $case, [$identified->id]);
        $entry = $this->movement($request, $received);
        $table = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $page = $table()->assertCountTableRecords(3)->assertSee('Adicionar equipamento')->assertDontSee('Apenas adicionar')->assertSee('Não recebido')
            ->assertTableColumnVisible('receipt_status')->assertSee('Não emitido')
            ->assertSee('Manômetro digital')->assertSee($received->internal_code)->assertSee('Série MD-1234')
            ->assertSee('VINCULADO-01')->assertSee('IDENTIFICADO-02')->assertSee('RECEBIDO-03')->assertDontSee('FORA-04')
            ->assertTableActionVisible('receiveAsset', $linked)->assertTableActionVisible('receiveAsset', $identified)
            ->assertTableActionHidden('receiveAsset', $received)->assertTableActionHidden('history', $linked)
            ->assertTableActionHidden('returned', $linked);
        $this->assertNull($page->instance()->getTableRecord((string) $unrelated->id));
        $date = $page->instance()->getTable()->getColumn('movement.occurred_at');
        $this->assertTrue($date->isToggleable() && $date->isToggledHidden());
        $this->assertNull($page->instance()->getTableRecord((string) $identified->id)->receipt_status);
        $page->filterTable('event_type', 'not_received')->assertCountTableRecords(2)
            ->searchTable('VINCULADO-01')->assertCountTableRecords(1);
        $table()->filterTable('event_type', 'received')->assertCountTableRecords(1)->assertSee('RECEBIDO-03');
        $this->assertSame([$entry->id], app(IssueCustodyReceipt::class)->pendingEntries($actor, $case)->pluck('id')->all());
        $other = $this->equipment('SEM-RECIBO-05');
        $other->update(['name' => 'Manômetro de referência']);
        $this->movement($request, $other);
        $receipts = app(IssueCustodyReceipt::class);
        $receipt = $receipts->prepare($actor, $case->id, (string) Str::uuid(), [$entry->id]);
        $table()->assertDontSee('Emitido')->assertSee('Não emitido');
        app(PdfRenderer::class)->shouldReceive('renderCustodyReceipt')->once()->andReturn($this->bytes);
        $receipts->generate($actor, $case->id, $receipt->id);
        $table()->searchTable('RECEBIDO-03')->assertSee('Emitido')->assertDontSee('Não emitido');
        $table()->searchTable('SEM-RECIBO-05')->assertSee('Não emitido')->assertDontSee('Emitido');
        $this->captureCase($case, 'equipamentos');
        $receiver = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($receiver, PermissionKey::CustomerRequestsView, PermissionKey::CustodyRecord);
        $this->activate($receiver);
        $this->actingAs($receiver->user);
        $this->assertFalse($receiver->user->can('view', $proposal));
        $table()->assertCountTableRecords(4)->assertSee('VINCULADO-01')->assertDontSee('165,50')
            ->assertTableActionVisible('receiveAsset', $linked);
        $table()->mountTableAction('receiveAsset', $identified)
            ->assertMountedActionModalSee('Serviço para IDENTIFICADO-02')
            ->assertMountedActionModalSeeHtml('ProposalItem-'.$line->id)
            ->assertMountedActionModalDontSeeHtml(['165,50', '165.50']);
        $table()->mountTableAction('addEquipment')->set('mountedActions.0.data.asset_id', $identified->id)
            ->assertMountedActionModalSee('Serviço para IDENTIFICADO-02')
            ->assertMountedActionModalDontSeeHtml(['165,50', '165.50'])
            ->set('mountedActions.0.data.receive_now', true)
            ->assertMountedActionModalSee('Serviço para IDENTIFICADO-02')
            ->assertMountedActionModalDontSeeHtml(['165,50', '165.50'])
            ->set('mountedActions.0.data.service_lines', ['ProposalItem-'.$line->id])
            ->set('mountedActions.0.data.receive_now', false)
            ->assertSet('mountedActions.0.data.service_lines', ['ProposalItem-'.$line->id])
            ->assertMountedActionModalSee('Serviço para IDENTIFICADO-02');
        $this->activate($this->member);
        $this->actingAs($actor);
        $table()->mountTableAction('receiveAsset', $linked)->assertTableActionDataSet(['asset_ids' => [$linked->id]])
            ->assertMountedActionModalDontSee('Serviço para VINCULADO-01')
            ->set('mountedActions.0.data.occurred_at', '2026-01-05 11:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('case-custody-saved')
            ->assertCountTableRecords(4)->assertTableActionHidden('receiveAsset', $linked);
        $this->assertEqualsCanonicalizing([$received->id, $linked->id, $other->id], $request->custodyEvents()->pluck('asset_id')->all());
        $this->assertSame(1, $line->equipmentLinks()->count());
        $this->approve($this->issue($proposal));
        $table()->assertCountTableRecords(4)->assertTableActionVisible('receiveAsset', $identified)
            ->assertTableActionVisible('history', $linked)->assertTableActionVisible('returned', $linked);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::WorkOrdersManage);
        $this->activate($viewer);
        $this->actingAs($viewer->user);
        $table()->assertCountTableRecords(4)->assertSee('Não recebido')->assertSee('Emitido')->assertTableActionDoesNotExist('receiveAsset')
            ->assertTableActionDoesNotExist('receive')->assertTableActionHidden('returned', $linked);
        $this->activate($this->member);
        $this->actingAs($actor);
        $order = $case->refresh()->workOrder;
        $this->movement($order, $received, AssetCustodyEventType::ConditionChecked, '2026-01-06 10:00:00');
        $table()->searchTable('RECEBIDO-03')->assertSee('Conferido')->assertSee('Emitido');
        $this->movement($order, $received, AssetCustodyEventType::Returned, '2026-01-07 10:00:00');
        $table()->searchTable('RECEBIDO-03')->assertSee('Devolvido')->assertSee('Emitido');
        $this->movement($order, $received, AssetCustodyEventType::Received, '2026-01-08 10:00:00');
        $table()->searchTable('RECEBIDO-03')->assertSee('Não emitido')->assertDontSee('Emitido');
    }

    public function test_equipment_movement_keeps_the_original_entry_on_acceptance_and_tracks_the_order_return(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->roleFor($this->member, PermissionKey::AssetsViewMovement);
        $actor = $this->member->user;
        $request = $this->submittedRequest();
        $asset = $this->equipment('ENTRADA-ANTECIPADA');
        $entry = $this->movement($request, $asset);
        $movement = app(AssetMovement::class);
        $this->assertSame(1, $movement->counts($actor)['inside']);
        $this->approve($this->issue(app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data)));
        $order = WorkOrder::sole();
        $row = $movement->query($actor)->sole();
        $this->assertSame($order->id, $row->order_id);
        $this->assertTrue($entry->occurred_at->equalTo($row->received_at));
        $this->assertSame('Aguardando abertura da OS', $row->movement_reason);
        $this->movement($order, $asset, AssetCustodyEventType::Returned);
        $this->assertSame(0, $movement->counts($actor)['inside']);
        $this->assertSame($asset->id, $movement->query($actor, 'returned')->sole()->id);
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
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertRedirect(ServiceCaseResource::requestUrl($case));
        $table = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $page = $table()->assertCountTableRecords(0)->assertDontSee('OUTRO-ATENDIMENTO');
        $this->assertNull($page->instance()->getTableRecord((string) $otherEvent->asset_id));
        $page->mountTableAction('addEquipment')->assertMountedActionModalDontSee('Vincular recebimento a')
            ->set('mountedActions.0.data.customer_request_id', $other->id)
            ->set('mountedActions.0.data.asset_id', $asset->id)
            ->set('mountedActions.0.data.receive_now', true)
            ->set('mountedActions.0.data.occurred_at', '2026-01-03 09:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('case-custody-saved')->assertSee('ENTRADA-LOCAL');
        $event = $request->custodyEvents()->sole();
        $this->assertSame($asset->id, $event->asset_id);
        $this->assertSame(1, $other->custodyEvents()->count());
        $this->approve($this->issue(app(ConvertCustomerRequest::class)->execute($this->member->user, $request->id, $this->data)));
        $order = WorkOrder::sole();
        $table()->assertCountTableRecords(1)->callTableAction('returned', $asset, ['occurred_at' => '2026-01-04 10:00:00'])
            ->assertHasNoActionErrors()->assertDispatched('case-custody-saved')->assertSee('Devolvido');
        $this->assertSame(AssetCustodyEventType::Returned, $order->custodyEvents()->latest('id')->first()->event_type);
        $table()->mountTableAction('addEquipment')->set('mountedActions.0.data.asset_id', $asset->id)
            ->set('mountedActions.0.data.receive_now', true)
            ->set('mountedActions.0.data.occurred_at', '2026-01-05 11:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertCountTableRecords(1);
        $this->assertSame($order->id, $order->custodyEvents()->latest('id')->first()->work_order_id);
        $issueReceipt = app(IssueCustodyReceipt::class);
        $receiptEntries = $issueReceipt->pendingEntries($this->member->user, $case->refresh())->orderBy('id')->pluck('id')->all();
        $this->assertSame([$event->id, $order->custodyEvents()->latest('id')->first()->id], $receiptEntries);
        $this->captureCase($case, 'recibos-emissao');
        app(PdfRenderer::class)->shouldReceive('renderCustodyReceipt')->once()->andReturn($this->bytes);
        $receipt = app(IssueCustodyReceipt::class)->prepare($this->member->user, $case->id, (string) Str::uuid(), $receiptEntries);
        app(IssueCustodyReceipt::class)->generate($this->member->user, $case->id, $receipt->id);
        $file = $receipt->refresh()->file;
        $this->captureCase($case, 'recibos-lista');

        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::WorkOrdersManage);
        $this->activate($viewer);
        $this->actingAs($viewer->user);
        $table()->assertTableActionDoesNotExist('receive')->assertTableActionHidden('returned', $asset)
            ->assertSee('ENTRADA-LOCAL');
        Livewire::test(CaseCustodyReceipts::class, ['caseId' => $case->id])
            ->assertSee('Visualizar PDF')->assertSee('2 equipamentos')->assertDontSee('Emitir recibo');
        $this->get(route('private-files.download', ['tenant' => $this->member->tenant->slug, 'identifier' => $file->identifier]))
            ->assertOk()->assertContent($this->bytes);
        $base = '/app/'.$this->member->tenant->slug;
        $this->get($base.'/atendimentos')->assertOk()->assertDontSee('equipment-receipts');
        $this->get($base.'/equipment-receipts')->assertForbidden();
    }

    public function test_equipment_mode_controls_links_receipt_and_case_filters(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $actor = $this->member->user;
        $items = [];
        foreach (['Inspeção' => 'field', 'Ajuste' => 'both', 'Calibração' => 'laboratory'] as $name => $mode) {
            $service = Service::factory()->create(['name' => $name, 'active' => true, 'requires_asset' => true,
                'compatibility_mode' => 'all', 'execution_modes' => $mode, 'default_classification' => 'non_accredited']);
            $items[] = ['service_id' => $service->id, 'quantity' => 5];
        }
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, ['customer_id' => $this->data['customer_id'], 'default_mode' => 'field', 'items' => $items]);
        $case = ServiceCase::sole();
        [$field, $inherited, $lab] = $request->items;
        $external = $this->equipment('CAMPO-01');
        $bench = $this->equipment('LAB-02');
        $free = $this->equipment('LIVRE-03');
        $add = app(AddCaseEquipment::class);
        $fieldKey = 'CustomerRequestItem-'.$field->id;
        $labKey = 'CustomerRequestItem-'.$lab->id;
        $add->identify($case, $external->id, [$fieldKey, 'CustomerRequestItem-'.$inherited->id]);
        $add->identify($case, $bench->id, [$labKey]);
        $add->identify($case, $free->id, []);
        $table = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $table()->assertTableColumnVisible('planned_mode')->assertSee('Modalidade')
            ->assertTableActionHidden('receiveAsset', $external)->assertTableActionVisible('receiveAsset', $bench)
            ->assertTableActionVisible('receiveAsset', $free)->assertSee('A definir')
            ->filterTable('event_type', 'not_applicable')->assertCountTableRecords(1)->assertSee('CAMPO-01')->assertSee('Externo')->assertSee('Não se aplica');
        $table()->filterTable('event_type', 'not_received')->assertCountTableRecords(2)->assertSee('LAB-02')->assertSee('Laboratório')->assertSee('LIVRE-03');
        $this->captureCase($case, 'modalidade-equipamentos');
        $path = 'mountedActions.0.data';
        $table()->mountTableAction('addEquipment')->set("$path.asset_id", $external->id)
            ->assertMountedActionModalDontSee('Registrar recebimento agora')
            ->set("$path.asset_id", $free->id)->assertMountedActionModalSee('Registrar recebimento agora')
            ->set("$path.service_lines", [$fieldKey])->assertMountedActionModalDontSee('Registrar recebimento agora')
            ->set("$path.service_lines", [])->set("$path.receive_now", true)
            ->assertMountedActionModalSee('Serviço para LIVRE-03');
        $this->assertSame([$labKey], array_keys(ReceiptServices::forAsset($case, $free->id, true)['options']));
        $this->assertArrayNotHasKey($fieldKey, ReceiptServices::forAsset($case, $bench->id, false)['options']);
        $this->assertArrayNotHasKey($labKey, ReceiptServices::forAsset($case, $external->id, false)['options']);
        $this->invalid(fn () => $add->identify($case, $free->id, [$fieldKey, $labKey]), 'service_lines');
        $this->invalid(fn () => ItemEquipment::add($lab, [$external->id]), 'items');
        $this->invalid(fn () => ItemEquipment::add($field, [$bench->id]), 'items');
        $this->assertSame([$external->id], $field->equipmentLinks()->pluck('asset_id')->all());
        $this->invalid(fn () => $this->movement($request, $external), 'asset_ids');
        $this->invalid(fn () => app(RecordAssetCustody::class)->execute($actor, $request, (string) Str::uuid(), AssetCustodyEventType::Received, [
            'asset_ids' => [$free->id], 'occurred_at' => '2026-01-02 15:00:00', 'links' => [$fieldKey => [$free->id]],
        ]), 'asset_ids');
        $this->assertSame(0, $request->custodyEvents()->count());
        $this->movement($request, $free);
        $this->invalid(fn () => ItemEquipment::add($field, [$free->id]), 'items');
        $this->assertArrayNotHasKey($fieldKey, ReceiptServices::forAsset($case, $free->id, false)['options']);
        $this->movement($request, $free, AssetCustodyEventType::Returned);
        ItemEquipment::add($field, [$free->id]);
        $table()->searchTable('LIVRE-03')->assertSee('Devolvido')->assertSee('Externo')->assertTableActionVisible('history', $free);
        $data = $request->draftData();
        $data['default_mode'] = 'laboratory';
        $this->invalid(fn () => $requests->save($actor, $data, $request, $request->version), 'default_mode');
        $this->assertSame('field', $request->refresh()->default_mode);
        $data = $request->draftData();
        $data['items'][1]['planned_mode'] = 'laboratory';
        $this->invalid(fn () => $requests->save($actor, $data, $request, $request->version), 'items.1.planned_mode');
        ItemEquipment::remove($field, [$external->id]);
        ItemEquipment::remove($inherited, [$external->id]);
        $table()->searchTable('CAMPO-01')->assertSee('A definir')->assertTableActionVisible('receiveAsset', $external);
        $this->movement($request, $external);
        ItemEquipment::add($lab, [$external->id]);
        $this->assertSame(3, $request->custodyEvents()->count());
    }

    public function test_equipment_mode_checks_catalog_changes_on_open_requests(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::ServicesManage);
        $asset = $this->equipment('CAT-01');
        $service = Service::factory()->create(['name' => 'Inspeção no cliente', 'execution_modes' => 'laboratory',
            'requires_document' => false, 'requires_technical_approval' => false, 'active' => true, 'compatibility_mode' => 'all'])->refresh();
        $request = app(ManageCustomerRequests::class)->save($actor, ['customer_id' => $asset->customer_id, 'items' => [
            ['service_id' => $service->id, 'quantity' => 1, 'asset_id' => $asset->id],
            ['service_id' => $this->data['items'][0]['service_id'], 'quantity' => 1],
        ]]);
        $other = $request->items->last();
        ItemEquipment::add($other, [$asset->id]);
        $change = fn () => app(SaveService::class)->execute($actor, $service, ['execution_modes' => 'field'] + SaveService::formData($service));
        $this->invalid($change, 'execution_modes');
        ItemEquipment::remove($other, [$asset->id]);
        $this->movement($request, $asset);
        $this->invalid($change, 'execution_modes');
        $this->movement($request, $asset, AssetCustodyEventType::Returned);
        $this->assertSame('field', $change()->execution_modes->value);
    }

    public function test_equipment_mode_rejects_mixed_direct_lines_and_preserves_legacy_returns(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $asset = $this->equipment('LEGADO-01');
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'both', 'compatibility_mode' => 'all', 'default_classification' => 'non_accredited']);
        $direct = ['asset_id' => $asset->id, 'quantity' => 1, 'service_id' => $service->id];
        $lab = ['planned_mode' => 'laboratory'] + $direct;
        $field = ['planned_mode' => 'field'] + $direct;
        $save = fn ($items) => app(ManageCustomerRequests::class)->save($actor, ['customer_id' => $asset->customer_id, 'items' => $items]);
        $this->invalid(fn () => $save([$lab, $field]), 'items.1.planned_mode');
        $this->assertSame(0, ServiceCase::count());
        $request = $save([$lab, $lab]);
        $case = ServiceCase::sole();
        $other = $save([$field]);
        $this->invalid(fn () => $this->movement($other, $asset), 'asset_ids');
        $entry = $this->movement($request, $asset);
        $this->invalid(fn () => $save([$field]), 'items.0.planned_mode');
        // Model a historical mixed plan and an existing receipt from before the rule.
        $request->items->first()->update(['planned_mode' => 'field']);
        $table = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $table()->assertSee('Mista')->assertSee('Recebido')->assertTableActionVisible('returned', $asset);
        $request->items->last()->update(['planned_mode' => 'field']);
        $table()->assertSee('Externo')->assertSee('Recebido')->assertTableActionVisible('returned', $asset);
        $this->movement($request, $asset, AssetCustodyEventType::Returned);
        $this->invalid(fn () => $this->movement($request, $asset), 'asset_ids');
        $this->assertSame($entry->id, $request->custodyEvents()->oldest('id')->firstOrFail()->id);
        $this->assertSame(2, $request->custodyEvents()->count());
    }

    public function test_equipment_mode_follows_proposal_and_order_and_checks_changes_to_linked_lines(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $asset = $this->equipment('CAMPO-OS');
        $data = $this->data;
        $data['items'] = [];
        foreach (['field', 'field', 'laboratory'] as $mode) {
            $service = Service::factory()->create(['active' => true, 'execution_modes' => 'both', 'compatibility_mode' => 'all',
                'default_classification' => 'non_accredited', 'requires_asset' => true]);
            $data['items'][] = ['service_id' => $service->id, 'asset_type_id' => $asset->asset_type_id, 'planned_mode' => $mode,
                'quantity' => 1, 'unit_price' => '120.00', 'description' => $service->name];
        }
        $proposal = $this->proposalFromRequest($data);
        [$first, $second, $third] = $proposal->draftRevision->items;
        ItemEquipment::add($first, [$asset->id]);
        ItemEquipment::add($second, [$asset->id]);
        $this->invalid(fn () => ItemEquipment::add($third, [$asset->id]), 'items');
        $draft = $proposal->draftData();
        $draft['items'][1]['planned_mode'] = $draft['items'][1]['mode_override'] = 'laboratory';
        $this->invalid(fn () => app(SaveProposalDraft::class)->execute($actor, $draft, $proposal, $proposal->fingerprint()), 'items.1.planned_mode');
        $this->assertSame('field', $second->fresh()->planned_mode);
        $this->invalid(fn () => $this->movement(ServiceCase::sole()->customerRequest, $asset), 'asset_ids');
        $this->approve($this->issue($proposal));
        $order = WorkOrder::sole();
        $this->invalid(fn () => $this->movement($order, $asset), 'asset_ids');
        $this->invalid(fn () => ItemEquipment::add($order->initialRevision->items->last(), [$asset->id]), 'items');
        $this->assertSame(0, $order->custodyEvents()->count());
        Livewire::test(CaseCustody::class, ['caseId' => ServiceCase::sole()->id])
            ->assertSee('Externo')->assertSee('Não se aplica')->assertTableActionHidden('receiveAsset', $asset);
    }

    public function test_case_flow_hides_custody_in_the_field_until_an_actual_receipt_and_handles_reentry(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $asset = $this->equipment('CAMPO');
        $extra = $this->equipment('FORA-DO-ESCOPO');
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'field', 'compatibility_mode' => 'all']);
        $this->data['items'] = [['asset_id' => $asset->id, 'service_id' => $service->id, 'quantity' => 1, 'unit_price' => '100.00', 'planned_mode' => 'field']];
        $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo');
        $flow()->assertDontSee('Equipamentos recebidos')->assertDontSee('Ver equipamentos');
        $this->invalid(fn () => $this->movement($case->customerRequest, $asset), 'asset_ids');
        $this->movement($case->customerRequest, $extra);
        $flow()->assertSee('Recebimento iniciado')->assertSee('Equipamentos a devolver · 1');
        $this->movement($case->customerRequest, $extra, AssetCustodyEventType::Returned);
        $flow()->assertSee('Equipamentos devolvidos')->assertDontSee('Equipamentos a devolver');
        $this->movement($case->customerRequest, $extra);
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
            ->assertSee('Registrar resposta')->assertSee('subaba=resposta')->assertDontSee('action=decision');
        $proposal->refresh();
        $this->approve($proposal, $this->decisionData('rejected'));
        $this->assertCaseStage($flow()->assertSee('Proposta recusada')->assertSee('Preparar nova revisão')->assertDontSee('action=newRevision')->html(), 'Avaliar nova proposta', 'warning');
        $this->revise($proposal, ['unit_price' => '156.00']);
        $this->assertMatchesRegularExpression('/Atendimento iniciado.*Proposta recusada.*Revisão da proposta.*Rev. 01.*Aguardando aprovação do cliente/s', $flow()->html());
        $this->travel(2)->hours();
        $this->captureCase($case, 'fluxo-aprovacao');
        $this->travelBack();
        $this->assertSame(0, WorkOrder::count());
        $this->assertSame(2, ProposalRevision::count());
        $this->travel(32)->days();
        $flow()->assertSee('Proposta vencida')->assertSee('Preparar nova revisão')->assertDontSee('action=decision')->assertDontSee('Aguardando aprovação do cliente');
        $this->travelBack();
        $this->approve($proposal->refresh());
        $flow()->assertSee('Proposta aprovada')->assertSee('OS gerada')->assertSee('Aguardando abertura da OS')->assertDontSee('Aguardando execução');
        $this->assertSame(1, WorkOrder::count());
        $this->revise($proposal->refresh(), ['unit_price' => '167.00']);
        $this->revise($proposal->refresh(), ['unit_price' => '172.00']);
        $history = $flow()->assertSee('etapas anteriores')->assertSee('Proposta recusada')->assertSee('Aguardar decisão do cliente sobre a revisão 03')
            ->assertSee('Aguardando abertura da OS')->html();
        $dom = HTMLDocument::createFromString($history, LIBXML_NOERROR, 'UTF-8');
        $steps = $dom->querySelectorAll('.flow-step, .flow-step details li')->length;
        $this->assertStringContainsString("Ver todas as etapas ($steps)", $dom->querySelector('.flow-toggle')->textContent);
        $this->assertNotNull($dom->querySelector('#etapa-atual:not([data-outside-preview])'));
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
        $page()->assertDontSee('Cancelar atendimento')->assertActionHidden('cancelRequest')->assertSee('Proposta comercial')->assertSee('Rascunho · Rev. 00');
        $this->assertNull($case->legacy_status);
        DB::table('service_cases')->where('id', $case->id)->update(['legacy_status' => 'cancelled', 'closed_at' => now(), 'closure_reason' => 'Pedido duplicado']);
        $page()->assertSee('Encerramento anterior');
        $this->assertNotNull($proposal->refresh()->draftRevision);
        foreach (['update', 'issue', 'revise', 'recordDecision', 'share'] as $ability) {
            $this->assertFalse($actor->can($ability, $proposal));
        }
        $page()->set('tab', 'itens')->assertDontSee('Adicionar serviço')->set('tab', 'proposta')->assertDontSee('Gerar proposta');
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
        $this->assertNotNull($this->overviewMetrics('awaiting_execution')['average']);
        $this->assertNull($this->overviewMetrics('in_progress')['average']);
        $completedCard = collect(Livewire::test(Overview::class)->instance()->indicators())->firstWhere('label', 'Concluídas');
        $this->assertSame(1, $completedCard['count']);
        parse_str(parse_url($completedCard['url'], PHP_URL_QUERY), $params);
        Livewire::withQueryParams($params)->test(ListServiceCases::class)->assertCanSeeTableRecords([$case]);
        $this->assertTrue($case->refresh()->allowsChanges());
        $page()->assertSee('OS concluída')->assertDontSee('Concluir atendimento')->assertDontSee('Cancelar atendimento');
        $completed = $page()->set('tab', 'fluxo')->assertSee('OS concluída')->assertSee('Saldo com destinação registrada')
            ->assertDontSee('Serviços concluídos')->assertDontSee('Conclusão do atendimento')->html();
        $this->assertNotNull(HTMLDocument::createFromString($completed, LIBXML_NOERROR, 'UTF-8')
            ->querySelector('.flow-steps > #etapa-atual:last-child:not([data-outside-preview])'));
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

    public function test_case_rechecks_coordinator_at_confirmation_and_keeps_internal_assignment_separate(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->roleFor($this->member, PermissionKey::WorkOrdersAssign);
        $actor = $this->member->user;
        $this->approve($this->issue($this->proposalFromRequest()));
        $order = app(StartWorkOrderPlanning::class)->execute($actor, WorkOrder::sole());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $case = ServiceCase::sole();
        $other = TenantMembership::factory()->for($this->member->tenant)->create();
        $edit = app(EditCase::class);
        $edit->followUp($actor, $case->id, $case->version, ['internal_assignee_id' => $other->id]);
        $this->assertSame($other->id, $case->refresh()->internal_assignee_id);
        $save = fn (?string $token) => $edit->planning($actor, $case->id, $case->version, $order->current_released_revision_id,
            ['coordinator_membership_id' => $other->id], $token);
        $this->invalid(fn () => $save(null), 'coordinator_membership_id');
        $role = $this->roleFor($other, PermissionKey::WorkOrdersManage);
        try {
            $save(null);
            $this->fail('A mudança de coordenador exige confirmação.');
        } catch (RevisionConfirmation $notice) {
            $role->update(['active' => false]);
            $this->invalid(fn () => $save($notice->signature), 'coordinator_membership_id');
        }
        $this->assertNull($case->refresh()->planning_changes);
        $this->assertSame($this->member->id, $order->refresh()->coordinator_membership_id);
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $this->assertSame($order->id, $case->refresh()->work_order_id);
        $this->assertNull($order->document_number_id);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $this->assertSame(['14757', '14757'], DocumentNumber::pluck('display_number')->all());
        $this->assertNotSame($order->document_number_id, $proposal->document_number_id);
        $this->assertSame('14757', $order->releasedRevision->snapshot['number']);
        $document = $order->releasedRevision->document;
        $this->assertNull($document->refresh()->stored_file_id);
        app(GenerateOrderPdf::class)->execute($actor, $document->id);
        app(GenerateOrderPdf::class)->execute($actor, $document->id);
        $this->assertSame('accredited', $order->releasedRevision->items->sole()->classification_hint);
        $this->assertStringNotContainsString('R$', view(PdfRenderer::ORDER_TEMPLATE, ['snapshot' => $order->releasedRevision->snapshot])->render());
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
        $page()->assertSee('Atendimento #14757')->assertSee('Informações do atendimento')->assertSee('Proposta comercial')->assertSee('#case-contact')->assertSee('subaba=visualizar')
            ->assertSee('Serviços executados')->assertSee('Responsável pela OS')->assertDontSee('Condições comerciais')->assertDontSee('Análise crítica')->assertDontSee('Aprovação do cliente')
            ->assertSee('case-items-table')->assertSee('Ensaio de válvula · RBLE')->assertSee('Valor unitário')
            ->assertSee('R$ 120,00')->assertSee('Total da proposta')->assertDontSee('data-item-actions', false);
        $page()->set('tab', 'itens')->assertSee('Serviços')->assertSee('Ensaio de válvula · RBLE')->assertSee('case-items-table')->assertDontSee('Editar itens')
            ->assertSee('Conferir a identificação da válvula na entrada.')->assertSee('Valor unitário')->assertSee('R$ 120,00')
            ->assertDontSee('Solicitante e local')->assertDontSee('Condições comerciais');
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
        $form->call('openItemDetails', $key)->set('data.items.'.$key.'.unit_price', '150.00')->call('saveCaseItem', $key)->assertHasNoErrors()
            ->assertActionMounted('confirmRevision')->assertMountedActionModalSee('Esta alteração exige uma nova revisão da proposta')
            ->assertSet('revisionNotice.order', false);
        $this->assertNull($case->fresh()->commercial_changes);
        $form->fillForm(['reason' => 'Alteração de preço'])->callMountedAction()->assertHasNoErrors()->assertNoRedirect()->assertNotified('Item salvo');
        Livewire::withQueryParams([]);
        $this->assertNull($case->refresh()->commercial_changes);
        $draft = $proposal->refresh()->draftRevision;
        $this->assertSame('Alteração de preço', $draft->change_reason);
        $this->assertSame('150.00', $draft->items->sole()->unit_price);
        $form = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        foreach (['152,00', '150,00'] as $price) {
            $key = array_key_first($form->get('data.items'));
            $form->call('openItemDetails', $key)->set("data.items.$key.unit_price", $price)->call('saveCaseItem', $key)
                ->assertHasNoErrors()->assertNotified('Item salvo');
            $this->assertSame(str_replace(',', '.', $price), $draft->refresh()->items->sole()->unit_price);
            $this->assertSame($draft->id, $proposal->refresh()->draftRevision->id);
        }
        $this->captureCase($case, 'preco');
        $page()->set('tab', 'itens')->assertSee('Total')->assertSee('R$ 150,00');
        $page()->set('tab', 'proposta')->assertSee('Salvar rascunho')->assertSee('data-proposal-items')->assertDontSee('case-items-table')
            ->set('subTab', 'visualizar')->assertSee('R$ 150,00')->assertSee('FM-COM-001');
        $page()->assertDontSee('A proposta precisa de revisão')->assertSee('Ver alterações')->assertSeeInOrder(['Total em elaboração', 'R$ 150,00', 'Último aceite · Rev. 00', 'R$ 120,00']);
        $this->invalid(fn () => $edit->commercial($actor, $case->id, $version, $base->id, $data), 'revision');
        $this->invalid(fn () => app(CreateProposalRevision::class)->execute($actor, $proposal, $base->id, 'Obsoleta'), 'reason');
        $this->assertSame($draft->id, $proposal->refresh()->draftRevision->id);
        $this->assertSame($order->current_released_revision_id, $order->fresh()->current_released_revision_id);
        $proposal = $this->issue($proposal->refresh());
        $this->approve($proposal);
        $this->assertSame('150.00', $proposal->currentRevision->items->sole()->unit_price);
        $this->assertNull($order->refresh()->draftRevision);
        $case->refresh();
        $data = ['customer_id' => $case->customer_id] + $proposal->currentRevision->formData();
        $service = Service::factory()->create(['name' => 'Manutenção fictícia', 'requires_asset' => false, 'active' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'laboratory', 'default_classification' => null, 'requires_document' => false]);
        $data['reviewer_name'] = 'Revisora da ampliação';
        $data['items'][] = ['classification_hint' => 'not_applicable', 'service_id' => $service->id, 'description' => 'Manutenção da válvula', 'quantity' => 1, 'unit_price' => '80.00', 'discount' => '0.00', 'planned_mode' => 'laboratory'];
        $case = $this->confirmCommercial($case, $data, true);
        $this->captureCase($case, 'escopo');
        $page()->assertSee('A mudança afeta a proposta e a OS');
        $this->assertNull($case->commercial_changes);
        $proposal = $this->issue($proposal->refresh());
        $this->approve($proposal);
        $draft = $order->refresh()->draftRevision;
        $this->assertSame(0, $order->releasedRevision->revision_no);
        $released = app(ReleaseWorkOrderRevision::class)->execute($actor, $order, $draft->id, $draft->fingerprint(), []);
        $this->assertSame(1, $released->revision_no);
        $this->assertCount(2, $released->items);
        $this->assertSame('Revisora da ampliação', $released->snapshot['reviewer_name']);
        $this->assertNotSame('Revisora da ampliação', $order->initialRevision->snapshot['reviewer_name'] ?? null);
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
        $page()->set('tab', 'os')->set('subTab', 'informacoes')->assertSee('Acompanhamento interno')->callAction('followUp', data: ['internal_assignee_id' => $this->member->id, 'internal_delivery_date' => '2027-02-03'])->assertHasNoErrors();
        $this->assertSame($this->member->id, $case->fresh()->internal_assignee_id);
        $case->refresh();
        $this->assertSame('2027-02-03', $case->internal_delivery_date);
        $this->assertNull($case->planning_changes);
        $planner = $page()->set('tab', 'os')->set('subTab', 'informacoes')->assertSee('Revisar planejamento')->mountAction('planning')->fillForm(['notes' => 'Conferir bancada'])->callMountedAction()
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
        foreach ([Livewire::test(ListServiceCases::class), $page(), $page()->set('tab', 'fluxo')->assertSee('Aguardando execução')->assertDontSee('Proposta emitida')->assertDontSee('Revisão da OS em elaboração')->assertDontSee('Certificados publicados'), $page()->set('tab', 'itens')->assertSee('Serviços')->assertDontSee('Valor unitário')->assertDontSee('Editar itens'), $page()->set('tab', 'os'), $page()->set('tab', 'documentos'), $page()->set('tab', 'historico')] as $result) {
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
        Livewire::test(EditCaseProposal::class, ['record' => $proposal->id])
            ->assertRedirect(ServiceCaseResource::proposalUrl($case, 'informacoes'));
        $header = fn () => Livewire::test(EditCaseProposal::class, ['record' => $proposal->id, 'proposalCaseId' => $case->id]);
        $header()->set('data.payment_terms', 'À vista')->call('save')
            ->assertActionMounted('confirmRevision')->assertMountedActionModalSee('Pagamento')
            ->call('unmountAction')->assertSet('data.payment_terms', 'À vista');
        $this->assertNull($case->refresh()->commercial_changes);
        $header()->set('data.payment_terms', 'À vista')->call('save')
            ->assertActionMounted('confirmRevision')->fillForm(['reason' => 'Ajustar o pagamento'])->callMountedAction()
            ->assertHasNoErrors()->assertRedirect();
        $this->assertSame('À vista', $proposal->refresh()->draftRevision->payment_terms);
        $this->assertNull($case->refresh()->commercial_changes);
        $this->assertNotSame('À vista', $proposal->currentRevision->payment_terms);
        $this->issue($proposal);
        $table = Livewire::test(EditCaseProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($table->get('data.items'));
        $table->callAction('removeCaseItem', arguments: ['key' => $key])->assertActionMounted('confirmRevision')
            ->assertMountedActionModalSee('Excluir este item?')->assertMountedActionModalSee('Item excluído');
        $this->assertNull($proposal->refresh()->draftRevision);
        $table->fillForm(['reason' => 'Retirar o segundo serviço'])->callMountedAction()->assertHasNoErrors()->assertNotified('Item excluído');
        $this->assertCount(1, $proposal->refresh()->draftRevision->items);
        $this->assertSame('À vista', $proposal->draftRevision->payment_terms);
        $this->assertCount(2, $proposal->currentRevision->items);
        $this->assertSame(2, $proposal->draftRevision->revision_no);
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
        $snapshot = $proposal->currentRevision->snapshot;
        Livewire::withQueryParams(['aba' => 'cliente'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Solicitante deste atendimento')->assertSee('Local deste atendimento')
            ->callAction('manageContact', ['name' => 'Contato atualizado'], ['id' => $contact->id])->assertHasNoActionErrors();
        $this->assertSame($snapshot, $proposal->currentRevision->refresh()->snapshot);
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
            ->assertSee('Identificar depois')->assertDontSee('Tipo de equipamento')->assertDontSee('Equipamento do cliente')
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

        foreach (['' => 'Fluxo', 'fluxo' => 'Fluxo', 'atendimento' => 'Resumo', 'cliente' => 'Cliente', 'itens' => 'Serviços', 'documentos' => 'Documentos', 'execucao' => 'Fluxo', 'invalida' => 'Fluxo'] as $tab => $label) {
            $html = $this->get($tab === '' ? $url : $url.'?aba='.$tab)->assertOk()
                ->assertSee('Voltar aos atendimentos')->assertDontSee('case-actions')
                ->assertDontSee('Ver OS')->assertDontSee('case-tabs')->assertDontSee('Cadastros')->getContent();
            $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $this->assertCaseStage($html, 'Aguardando proposta');
            $sidebar = $dom->querySelector('#fi-main-sidebar');
            $this->assertSame($return, $sidebar->querySelector('nav a')->getAttribute('href'));
            $links = $sidebar->querySelectorAll('.case-areas a');
            $expanded = in_array($tab, ['atendimento', 'cliente'], true);
            $expected = ['Fluxo', 'Atendimento', ...($expanded ? ['Resumo', 'Cliente'] : []), 'Equipamentos e serviços'];
            $this->assertSame($expected, array_map(fn ($i) => trim($links[$i]->textContent), array_keys($expected)));
            $this->assertStringEndsWith('?aba=atendimento', $links[1]->getAttribute('href'));
            if ($expanded) {
                $this->assertSame($links[1]->getAttribute('href'), $links[2]->getAttribute('href'));
                $this->assertCount(2, $sidebar->querySelectorAll('.case-areas .fi-sidebar-sub-group-items a'));
            }
            $this->assertSame($label, trim($sidebar->querySelector('.case-areas a[aria-current]')->textContent));
            $this->assertSame($label === 'Fluxo', $dom->querySelector('.case-flow') !== null);
            $this->assertNull($sidebar->querySelector('a[href*="aba=execucao"]'));
            $this->assertStringNotContainsString('Iniciar proposta', $sidebar->textContent);
            $this->assertSame(1, substr_count($dom->body->textContent, 'Iniciar proposta'));
        }
        $this->get($url.'?aba=atendimento')->assertOk()->assertSee('aba=itens')->assertSee('Informações do atendimento')->assertSee('Ver detalhes')->assertSee('Solicitação de teste')->assertSee('case-items-table')->assertDontSee('data-request-editor')->assertDontSee('#case-contact');
        $this->get($url.'?aba=itens')->assertOk()->assertSee('Solicitação de teste')->assertDontSee('Solicitante e local')->assertDontSee('Valor unitário');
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

    public function test_case_legacy_pages_open_the_original_request_and_draft_in_the_authorized_case(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $base = '/app/'.$this->member->tenant->slug;
        $old = $base.'/proposals/'.$proposal->id;
        $documents = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'documentos']);
        $origin = ServiceCaseResource::requestUrl($case);
        $preview = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'visualizar']);
        $edit = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'informacoes']);
        $this->get($documents)->assertOk()->assertSee($origin)->assertSee($preview);
        $this->get($base.'/customer-requests/'.$case->customer_request_id)->assertRedirect($origin);
        $this->get($origin)->assertOk()->assertSee('Voltar aos documentos')->assertSee('Solicitação de teste')
            ->assertSee('Itens solicitados (1)')->assertSee('case-areas')->assertDontSee('Adicionar serviço');
        $this->get($old)->assertRedirect($preview);
        $this->get($old.'?revision='.$proposal->draftRevision->id)->assertRedirect($preview);
        $this->get($old.'/edit')->assertRedirect($edit);
        $this->get($old.'?revision=999999999')->assertNotFound();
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
        $this->get($url)->assertRedirect($base.'?aba=atendimento');
        $this->get(dirname($url))->assertRedirect($base.'?aba=atendimento');
    }

    public function test_case_item_without_equipment_keeps_the_active_catalog_and_accepts_a_report(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $service = Service::factory()->create(['name' => 'Parecer técnico', 'active' => true, 'requires_asset' => false, 'compatibility_mode' => 'all', 'execution_modes' => 'both', 'default_classification' => 'not_applicable']);
        Service::factory()->create(['default_classification' => 'non_accredited', 'active' => false, 'requires_asset' => false]);
        $this->equipment('MAN-025');
        $this->captureCase(ServiceCase::sole(), 'itens-inclusao');
        $this->captureCase(ServiceCase::sole(), 'itens-tipo');
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $path = "data.items.$key";
        $page->assertSet("$path.kind", 'none')->assertFormFieldIsVisible("items.$key.service_id")
            ->assertDontSee('Classificação prevista')
            ->assertDontSee('Apenas um serviço compatível')
            ->assertSet("$path.service_id", null)
            ->assertFormFieldExists("items.$key.service_id", fn ($field) => count($field->getOptions()) === 2
                && isset($field->getOptions()[$service->id], $field->getOptions()[$this->data['items'][0]['service_id']]))
            ->set("$path.service_id", $service->id)
            ->set("$path.kind", 'type')->assertSet("$path.service_id", $service->id)
            ->set("$path.kind", 'none')->assertSet("$path.service_id", $service->id)
            ->assertSee('Opcional se você informar a descrição.')
            ->assertSee('Classificação prevista · Não aplicável')
            ->assertSee('O que o cliente pediu?')->assertSee('Pontos de calibração')->assertDontSee('TAG do equipamento')
            ->set("$path.service_id", null)->assertDontSee('Pontos de calibração')
            ->assertDontSee('Classificação prevista')
            ->set("$path.description", 'Avaliar o procedimento')->call('saveCaseItem', $key)->assertHasNoErrors();
        $item = $request->refresh()->items->last();
        $this->assertNull($item->service_id);
        $this->assertNull($item->asset_id);
        $this->assertSame('Avaliar o procedimento', $item->description);
        $this->assertSame('1.000', $item->quantity);
    }

    public function test_service_requiring_identification_at_execution_can_be_requested_without_equipment(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->update(['compatibility_mode' => 'all', 'requires_asset' => true]);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $page->assertSet("data.items.$key.service_id", null)
            ->set("data.items.$key.service_id", $service->id)
            ->assertSet("data.items.$key.kind", 'none')->call('saveCaseItem', $key)->assertHasNoErrors();
        $item = $request->refresh()->items->last();
        $this->assertSame($service->id, $item->service_id);
        $this->assertNull($item->asset_id);
        $this->assertNull($item->asset_type_id);
    }

    public function test_imported_type_and_single_service_hint_follow_the_equipment_choice_in_a_draft(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $customer = Customer::findOrFail($this->data['customer_id']);
        $type = $this->data['items'][0]['asset_type_id'];
        $other = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Balança', 'active' => true, 'fields' => []]);
        $consulting = Service::factory()->create([
            'name' => 'Consultoria', 'active' => true, 'requires_asset' => false, 'compatibility_mode' => 'all',
            'execution_modes' => 'field', 'default_classification' => 'not_applicable',
        ]);
        $inspection = Service::factory()->create(['name' => 'Inspeção de pressão', 'active' => true, 'requires_asset' => true, 'compatibility_mode' => 'specific']);
        $inspection->assetTypeLinks()->create(['asset_type_id' => $type]);
        $consulting->classificationPrices()->create(['classification' => 'not_applicable', 'suggested_price' => '350.00']);
        $requests = app(ManageCustomerRequests::class);
        $draft = $requests->save($actor, [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->create(['name' => 'Ana'])->id,
            'default_mode' => 'field',
            'items' => [['asset_type_id' => $type, 'description' => 'Calibrar três manômetros', 'quantity' => '3']],
        ]);
        $request = $requests->submit($actor, $draft, $draft->version);
        $proposal = app(ConvertCustomerRequest::class)->start($actor, ServiceCase::sole());
        $line = $proposal->draftRevision->items->sole();
        $this->assertSame($type, $line->asset_type_id);
        $this->assertNull($line->service_id);

        $editor = Livewire::withQueryParams(['aba' => 'itens', 'retorno' => 'proposta'])
            ->test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($editor->get('data.items'));
        $path = "data.items.$key";
        $editor->call('openItemDetails', $key)
            ->assertSet("$path.kind", 'type')->assertSet("$path.asset_type_id", $type)
            ->assertDontSee('Apenas um serviço compatível')
            ->assertSet("$path.service_id", null)
            ->set("$path.kind", 'none')->assertSet("$path.asset_type_id", null)
            ->assertSet("$path.service_id", null)->assertDontSee('Apenas um serviço compatível')
            ->set("$path.service_id", $consulting->id)->assertSet("$path.unit_price", '350.00')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertNull($line->refresh()->asset_type_id);
        $this->assertSame($consulting->id, $line->service_id);
        $this->assertSame('Calibrar três manômetros', $line->description);
        $this->assertSame($type, $request->refresh()->items->sole()->asset_type_id);

        $key = array_key_first($editor->get('data.items'));
        $path = "data.items.$key";
        $editor->call('openItemDetails', $key)->assertDontSee('Apenas um serviço compatível')
            ->set("$path.kind", 'type')->assertDontSee('Apenas um serviço compatível')
            ->set("$path.asset_type_id", $type)->assertDontSee('Apenas um serviço compatível')
            ->assertFormFieldExists("items.$key.service_id", fn ($field) => count($field->getOptions()) === 3)
            ->assertSet("$path.service_id", $consulting->id)
            ->set("$path.service_id", $this->data['items'][0]['service_id'])->assertSet("$path.asset_type_id", $type)
            ->set("$path.service_id", $inspection->id)->assertSet("$path.asset_type_id", $type)
            ->set("$path.asset_type_id", $other->id)->assertSet("$path.service_id", $consulting->id)
            ->assertSee('Apenas um serviço compatível com a seleção atual.')
            ->assertSee('Para consultar outros serviços, altere o equipamento ou escolha Identificar depois.');
    }

    public function test_incompatible_draft_lines_can_be_corrected_one_at_a_time_before_issuance(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['items'][] = $this->data['items'][0];
        $proposal = $this->proposalFromRequest();
        $original = Service::findOrFail($this->data['items'][0]['service_id']);
        $other = app(SaveAssetType::class)->execute($this->member->user, null, ['name' => 'Balança', 'active' => true, 'fields' => []]);
        $original->update(['name' => 'Consultoria', 'requires_asset' => false, 'compatibility_mode' => 'specific']);
        $original->assetTypeLinks()->sole()->update(['asset_type_id' => $other->id]);
        $replacement = Service::factory()->create([
            'name' => 'Calibração', 'active' => true, 'requires_asset' => true, 'compatibility_mode' => 'all',
            'execution_modes' => 'laboratory', 'default_classification' => 'non_accredited',
        ]);
        $replacement->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '165.50']);
        $editor = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        foreach ([0, 1] as $index) {
            $key = array_keys($editor->get('data.items'))[$index];
            $editor->call('openItemDetails', $key)->assertSee('O serviço escolhido é incompatível com o equipamento.')
                ->set("data.items.$key.service_id", $replacement->id)
                ->assertDontSee('O serviço escolhido é incompatível com o equipamento.')
                ->assertSet("data.items.$key.service_id", $replacement->id)
                ->call('saveCaseItem', $key)->assertHasNoErrors()->assertNotified('Item salvo');
            $revision = $proposal->refresh()->draftRevision;
            $this->assertSame($replacement->id, $revision->items[$index]->service_id);
            if ($index === 0) {
                $this->assertSame($original->id, $revision->items[1]->service_id);
                $this->invalid(fn () => app(IssueProposalRevision::class)->execute($this->member->user, $proposal, $revision->id, $revision->fingerprint()), 'items.1.asset_type_id');
            }
        }
        $this->assertFalse($revision->items[1]->needs_completion);
    }

    public function test_quick_service_registration_in_a_proposal_uses_the_equipment_selection(): void
    {
        $this->requireAcceptance();
        $this->roleFor($this->member, PermissionKey::ServicesManage);
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $type = $this->data['items'][0]['asset_type_id'];
        $category = Service::findOrFail($this->data['items'][0]['service_id'])->service_category_id;
        $page = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $path = 'items.'.$page->get('originalItem.key');
        $action = TestAction::make('registerService')->schemaComponent("$path.service_id");
        $page->set("data.$path.kind", 'type')->set("data.$path.asset_type_id", $type)
            ->mountAction($action)->assertActionMounted($action)
            ->assertSet('mountedActions.0.data.compatibility_mode', 'specific')
            ->assertSet('mountedActions.0.data.asset_type_ids', [$type])
            ->fillForm(['name' => 'Verificação especial', 'service_category_id' => $category])
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSet("data.$path.service_id", Service::whereName('Verificação especial')->sole()->id)
            ->set("data.$path.kind", 'none')->assertSet("data.$path.service_id", Service::whereName('Verificação especial')->sole()->id)
            ->mountAction($action)->assertSet('mountedActions.0.data.compatibility_mode', 'all')
            ->fillForm(['name' => 'Assessoria', 'requires_asset' => false, 'service_category_id' => $category])
            ->callMountedAction()->assertHasNoActionErrors();
        $service = Service::whereName('Assessoria')->sole();
        $page->assertSet("data.$path.service_id", $service->id);
        $this->assertFalse($service->requires_asset);

        $page->mountAction($action)->assertSet('mountedActions.0.data.compatibility_mode', 'all')
            ->fillForm(['name' => 'Manutenção geral', 'service_category_id' => $category, 'compatibility_mode' => 'all'])
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSet("data.$path.service_id", Service::whereName('Manutenção geral')->sole()->id)
            ->assertSet("data.$path.kind", 'none')->assertSet("data.$path.asset_type_id", null);
    }

    public function test_proposal_quick_type_keeps_technical_fields_in_the_catalog_without_saving_the_item(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $page = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $path = 'items.'.$page->get('originalItem.key');
        $page->set("data.$path.kind", 'type')
            ->callAction(TestAction::make('registerAssetType')->schemaComponent("$path.asset_type_id"), [
                'name' => 'Balança',
                'fields' => [['label' => 'Capacidade', 'type' => 'integer', 'unit' => 'kg', 'required' => false]],
            ])->assertHasNoActionErrors();
        $type = AssetType::whereName('Balança')->sole();
        $page->assertSet("data.$path.asset_type_id", $type->id);
        $this->assertSame('kg', $type->currentVersion->schema['fields'][0]['unit']);
        $this->assertCount(1, $proposal->refresh()->draftRevision->items);
    }

    public function test_case_item_proposal_can_register_equipment_first_for_the_proposal_customer_only(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $other = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente de teste']);
        $line = $this->data['items'][0];
        $page = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $path = "data.items.$key";
        $page->set("$path.kind", 'asset')->assertFormFieldIsVisible("items.$key.service_id")
            ->callAction(TestAction::make('registerAsset')->schemaComponent("items.$key.asset_id"), [
                'asset_type_id' => $line['asset_type_id'], 'tag' => 'MAN-44',
            ])->assertHasNoActionErrors()->assertSet("$path.service_id", $line['service_id'])
            ->assertSet("$path.quantity", '1')->assertFormFieldIsDisabled("items.$key.quantity");
        $asset = Asset::where('tag', 'MAN-44')->sole();
        $this->assertDatabaseHas('service_case_assets', ['service_case_id' => ServiceCase::where('proposal_id', $proposal->id)->sole()->id, 'asset_id' => $asset->id]);
        $this->assertSame($proposal->customer_id, $asset->customer_id);
        $page->assertSet("$path.asset_id", $asset->id);
        $foreign = AssetFixture::existing([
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
        $inspection = Service::factory()->create(['name' => 'Inspeção', 'active' => true, 'requires_asset' => true, 'compatibility_mode' => 'specific', 'execution_modes' => 'field', 'default_classification' => 'non_accredited']);
        $inspection->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '45.00']);
        $inspection->assetTypeLinks()->create(['asset_type_id' => $other->id]);
        $page = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $path = "data.items.$key";
        $page->assertSet("$path.kind", 'none')->assertFormFieldIsVisible("items.$key.service_id")
            ->set("$path.kind", 'type')->assertFormFieldIsVisible("items.$key.asset_type_id")
            ->assertFormFieldIsVisible("items.$key.service_id")->assertDontSee('Desconto do item')
            ->set("$path.asset_type_id", $line['asset_type_id'])->assertSet("$path.service_id", $line['service_id'])
            ->assertSet("$path.planned_mode", 'laboratory')->assertSet("$path.unit_price", '27.50')
            ->assertFormFieldIsDisabled("items.$key.mode_override")
            ->assertSee('Este serviço está cadastrado para execução exclusiva em laboratório.')
            ->assertSet("$path.classification_hint", 'accredited')
            ->assertSee('Desconto do item')->set("$path.description", 'Texto digitado')
            ->set("$path.asset_type_id", $other->id)->assertSet("$path.service_id", $inspection->id)
            ->assertSet("$path.classification_hint", 'non_accredited')
            ->assertSet("$path.description", 'Texto digitado')->assertSet("$path.unit_price", '45.00')
            ->assertSet("$path.planned_mode", 'field')
            ->assertFormFieldIsDisabled("items.$key.mode_override")
            ->assertSee('Este serviço está cadastrado para execução exclusiva em local externo.')
            ->assertDontSee('execução exclusiva em laboratório')
            ->set("$path.kind", 'none')->assertSet("$path.asset_type_id", null)
            ->assertSet("$path.service_id", $inspection->id)->assertDontSee('Nenhum serviço compatível com esta escolha.')
            ->set("$path.service_id", null)->call('saveCaseItem', $key)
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
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Gerenciar serviços')->assertSee('Ainda não há itens identificados.')->assertDontSee('data-case-items-totals', false)
            ->assertSee('Editar observações internas do atendimento')->assertSee('Nenhuma observação registrada.');
        $items = Livewire::withQueryParams(['aba' => 'itens'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertStatus(200)->assertSee('Ainda não há itens identificados.')->assertSee('Adicionar serviço');
        $this->assertCaseStage($items->html(), 'Solicitação em rascunho');
        $items->assertActionDisabled('submitRequest')->assertSee('Inclua pelo menos um item em Equipamentos e serviços');
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'))
            ->assertDispatched('open-modal', id: 'case-item-drawer')->assertSet('originalItem.new', true)
            ->assertSeeInOrder(['Identificar depois', 'Por tipo', 'Equipamento do cliente'])
            ->assertSee('O que o cliente pediu?')->assertDontSee('Pontos de calibração')
            ->assertDontSee('Cadastrar equipamento do cliente')->assertDontSee('Preço sugerido');
        $this->assertStringContainsString('case-item-drawer', $page->effects['html'] ?? '');
        $key = $page->get('originalItem.key');
        $page->set("data.items.$key.kind", 'asset')->assertSee('Cadastrar equipamento do cliente')
            ->assertFormFieldIsVisible("items.$key.service_id")
            ->mountAction(TestAction::make('registerAsset')->schemaComponent("items.$key.asset_id"))
            ->fillForm(['tag' => 'MAN-01'])
            ->callAction(TestAction::make('registerAssetType')->schemaComponent('asset_type_id', 'mountedActionSchema0'), [
                'name' => 'Manômetro do atendimento',
                'fields' => [
                    ['label' => 'Diâmetro', 'type' => 'integer', 'unit' => 'mm', 'required' => false],
                    ['label' => 'Faixa de medição', 'type' => 'range', 'unit' => 'bar', 'required' => false],
                ],
            ])
            ->assertHasNoActionErrors()->assertSet('mountedActions.0.data.tag', 'MAN-01');
        $type = AssetType::where('name', 'Manômetro do atendimento')->sole();
        [$diameter, $range] = array_column($type->currentVersion->schema['fields'], 'key');
        $page->assertSet('mountedActions.0.data.asset_type_id', $type->id)
            ->assertSet('mountedActions.0.data.asset_type_version_id', $type->current_version_id)
            ->assertMountedActionModalSee('Diâmetro')
            ->set("mountedActions.0.data.specifications.$diameter", '63')
            ->set("mountedActions.0.data.specifications.$range.from", '0')
            ->set("mountedActions.0.data.specifications.$range.to", '100')
            ->callMountedAction()->assertHasNoActionErrors()->assertSet("data.items.$key.asset_id", $customer->assets()->sole()->id)
            ->assertSet("data.items.$key.equipment_data.$diameter", '63')
            ->assertSet("data.items.$key.equipment_data.$range.from", '0')
            ->assertSet("data.items.$key.equipment_data.$range.to", '100')
            ->assertDontSee('Cadastrar tipo de equipamento')->assertSee('O que o cliente pediu?')
            ->assertSeeHtmlInOrder(['Preço sugerido', 'Valor total', 'Observação'])
            ->assertSee('Externo (padrão)')->assertDontSee('Instruções do serviço')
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
            ->callAction(TestAction::make('registerLocation')->schemaComponent("items.$key.customer_location_id"), ['name' => 'Navio Atlântica II', 'type_name' => 'Embarcação'])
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
        $both = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'requires_asset' => true, 'execution_modes' => 'both', 'compatibility_mode' => 'all']);
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'default_mode' => 'field', 'items' => [],
        ]);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])
            ->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $page->get('originalItem.key');
        $page->set("data.items.$key.kind", 'type')
            ->assertDontSee('Pontos de calibração')
            ->set("data.items.$key.asset_type_id", $this->data['items'][0]['asset_type_id'])
            ->assertSet("data.items.$key.service_id", null)->assertSee('Pontos de calibração')
            ->assertFormFieldIsVisible("items.$key.planned_mode")
            ->set("data.items.$key.service_id", $this->data['items'][0]['service_id'])
            ->assertSee('Este serviço está cadastrado para execução exclusiva em laboratório.')->assertFormFieldIsDisabled("items.$key.planned_mode")
            ->set("data.items.$key.service_id", $both->id)->assertFormFieldIsEnabled("items.$key.planned_mode")
            ->assertDontSee('execução exclusiva')
            ->assertSee('Externo (padrão)')->set("data.items.$key.planned_mode", 'laboratory')
            ->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame('laboratory', $request->items()->sole()->planned_mode);
        $this->assertSame('field', $request->refresh()->default_mode);
        $mode = fn () => trim(HTMLDocument::createFromString($page->html(), LIBXML_NOERROR, 'UTF-8')
            ->querySelector('.case-items-table td.ci-mode')->textContent);
        $this->assertSame('Laboratório', $mode());
        $key = array_key_first($page->get('data.items'));
        $page->call('openItemDetails', $key)->assertSee('Definida neste item.')
            ->set("data.items.$key.planned_mode", null)->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertNull($request->items()->sole()->planned_mode);
        $this->assertSame('Externo', $mode());
    }

    public function test_case_services_show_fixed_and_undefined_modes_without_a_default(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'default_mode' => null,
            'items' => [
                ['service_id' => $this->data['items'][0]['service_id'], 'quantity' => 1],
                ['description' => 'Inspeção a especificar', 'quantity' => 1],
            ],
        ]);
        $page = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true]);
        $columns = HTMLDocument::createFromString($page->html(), LIBXML_NOERROR, 'UTF-8')->querySelectorAll('.case-items-table td.ci-mode');
        $this->assertSame(['Laboratório', 'A definir'], collect($columns)->map(fn ($cell) => trim($cell->textContent))->all());
    }

    public function test_case_items_only_change_in_the_drawer_and_preserve_saved_values_on_discard(): void
    {
        $this->requireAcceptance();
        $this->roleFor($this->member, PermissionKey::ServicesManage);
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $service = Service::factory()->create([
            'default_classification' => 'non_accredited', 'name' => 'Inspeção de teste', 'execution_modes' => 'both',
            'active' => true, 'requires_asset' => false, 'compatibility_mode' => 'all',
        ])->id;
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'notes' => 'Dados da solicitação',
            'default_mode' => 'field', 'customer_location_id' => Customer::findOrFail($this->data['customer_id'])->locations()->sole()->id,
            'items' => [
                ['description' => 'Primeiro', 'service_id' => $service, 'quantity' => 1, 'negotiated_price' => '10.00'],
                ['description' => 'Segundo', 'quantity' => 2],
            ],
        ]);
        $page = fn () => Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true]);
        // The mobile scenario saves a new price. Keep the original fixture for the Livewire assertions.
        DB::beginTransaction();
        try {
            $this->captureCase(ServiceCase::sole(), 'itens-pedido');
        } finally {
            DB::rollBack();
        }
        $stale = $page();
        $form = $page()->assertSee('Valor negociado')->assertDontSee('Contato, local, prazo e observações')
            ->assertDontSee('O que o cliente pediu?')->assertSee('R$ 10,00')->assertSee('Segundo');
        $this->assertServiceTotals($form->html(), '3', 'Total estimado', 'A definir');
        [$one, $two] = array_keys($form->get('data.items'));
        $table = HTMLDocument::createFromString($form->html(), LIBXML_NOERROR, 'UTF-8')->querySelector('.case-items-table');
        $this->assertNull($table->querySelector('input, textarea, select, [contenteditable]'));
        $this->assertSame('Modalidade', trim($table->querySelector('th.ci-mode')->textContent));
        $this->assertSame('Externo', trim($table->querySelector('td.ci-mode')->textContent));
        $this->assertSame('1', trim($table->querySelector('td.ci-qty')->textContent));
        $this->assertSame('R$ 10,00', trim($table->querySelector('td.ci-price')->textContent));
        $form->assertDontSee('saveCaseItem(', false)->call('openItemDetails', $one)
            ->set("data.items.$one.quantity", '0')->call('saveCaseItem', $one)
            ->assertHasErrors(["data.items.$one.quantity"])->assertSet("data.items.$one.quantity", '0')
            ->assertSet('originalItem.key', $one);
        $form->set("data.items.$two.quantity", '6')->set("data.items.$one.quantity", '3')
            ->set("data.items.$one.negotiated_price", '12,50')->assertSee('R$ 37,50')
            ->call('saveCaseItem', $one)->assertHasNoErrors()->assertNotified('Item salvo')->assertNoRedirect();
        $this->assertSame(['3.000', '2.000'], $request->refresh()->items->pluck('quantity')->all());
        $this->assertSame('12.50', $request->items[0]->negotiated_price);
        $this->assertServiceTotals($form->html(), '5', 'Total estimado', 'A definir');
        $this->assertSame('Dados da solicitação', $request->notes);
        [$one, $two] = array_keys($form->get('data.items'));
        $form->assertSee('R$ 12,50')->assertSee('R$ 37,50')
            ->call('openItemDetails', $two)->assertSee('O que o cliente pediu?')
            ->set("data.items.$two.description", 'Nova descrição')->call('cancelItemDetails')->callMountedAction()
            ->assertSet("data.items.$two.description", 'Segundo')
            ->call('openItemDetails', $two)->set("data.items.$two.quantity", '6')->set("data.items.$two.description", 'Revisado')
            ->call('saveCaseItem', $two)->assertHasNoErrors()->assertSet('originalItem', null);
        $this->assertSame('Revisado', $request->refresh()->items[1]->description);
        $this->assertSame('6.000', $request->items[1]->quantity);
        $key = array_key_first($stale->get('data.items'));
        $stale->call('openItemDetails', $key)->set("data.items.$key.quantity", '4')->call('saveCaseItem', $key)->assertNotified('Rascunho desatualizado');
        $this->assertSame('3.000', $request->refresh()->items[0]->quantity);
        $form->callAction(TestAction::make('add')->schemaComponent('items'))->assertDispatched('open-modal');
        $new = $form->get('originalItem.key');
        $form->set("data.items.$new.kind", 'none')->set("data.items.$new.service_id", null)->assertSee('O que o cliente pediu?')
            ->call('saveCaseItem', $new)->assertHasErrors(["data.items.$new.description"])
            ->assertNotified('Não foi possível salvar o item')->assertSet('originalItem.key', $new)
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
        $form->set("data.items.$key.quantity", '9')->call('saveCaseItem', $key)->assertForbidden();
        $form = $page();
        $key = array_key_first($form->get('data.items'));
        $form->call('openItemDetails', $key)->set("data.items.$key.id", null)->call('saveCaseItem', $key)->assertForbidden();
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
        $form->assertSet("data.items.$key.unit_price", '165,50')->assertSee('R$ 165,50')->assertDontSee('saveCaseItem(', false)
            ->call('openItemDetails', $key)->set('data.payment_terms', 'Ignorar esta alteração')
            ->set("data.items.$key.unit_price", '123,45')->call('saveCaseItem', $key)
            ->assertHasNoErrors()->assertNotified('Item salvo');
        $this->assertSame('30 dias', $proposal->refresh()->draftRevision->payment_terms);
        Livewire::test(EditProposal::class, ['record' => $proposal->id, 'proposalCaseId' => ServiceCase::sole()->id])
            ->assertDontSee('Adicionar serviço')->assertDontSee('case-items-table')
            ->set('data.payment_terms', '15 dias')->call('save')->assertHasNoErrors();
        $this->assertSame('15 dias', $proposal->refresh()->draftRevision->payment_terms);
        $this->assertSame('123.45', $proposal->draftRevision->items->sole()->unit_price);
    }

    public function test_pricing_drawer_confirms_manual_amount_and_switches_to_the_exact_suggestion(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->classificationPrices()->createMany([
            ['classification' => 'non_accredited', 'suggested_price' => '150.00'],
            ['classification' => 'accredited', 'suggested_price' => '250.00'],
        ]);
        $this->data['items'][0]['unit_price'] = '140.00';
        $proposal = $this->proposalFromRequest();
        $this->captureCase(ServiceCase::sole(), 'itens-precos');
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
            ->call('saveCaseItem', $key, true)->assertHasErrors(["$path.unit_price"])->assertNoRedirect()
            ->assertNotified('Não foi possível salvar o item')->assertSet('originalItem.key', $key)
            ->assertSet("$path.unit_price", '140,00')->assertSet("$path.classification_hint", 'accredited')
            ->set("$path.price_resolution", 'keep')->call('saveCaseItem', $key)->assertHasNoErrors()
            ->assertDispatched('close-notification', id: 'item-validation-'.$form->instance()->getId())
            ->assertNotified('Item salvo');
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
        $form->call('openItemDetails', $key)->set("data.items.$key.unit_price", '140,00')->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertSame('manual', $proposal->refresh()->draftRevision->items->sole()->price_source);
    }

    public function test_pricing_new_item_requires_a_choice_when_service_has_no_default(): void
    {
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['default_classification' => null]);
        $this->invalid(fn () => $this->proposalFromRequest(), 'items.0.classification_hint');
        $this->assertSame(0, Proposal::count());

        $this->data['items'][0]['classification_hint'] = 'non_accredited';
        $proposal = $this->proposalFromRequest();
        $this->assertSame('non_accredited', $proposal->draftRevision->items->sole()->classification_hint);
    }

    public function test_pricing_direct_proposal_requires_classification_to_apply_but_allows_discard(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $service = Service::findOrFail($this->data['items'][0]['service_id']);
        $service->update(['default_classification' => null]);
        $form = Livewire::test(CreateProposal::class)->set('data.customer_id', $this->data['customer_id']);
        $key = (string) array_key_first($form->get('data.items'));
        $path = "data.items.$key";
        $form->set("$path.service_id", $service->id)->call('openItemDetails', $key)
            ->call('applyItemDetails')->assertHasErrors(["$path.classification_hint" => 'required'])
            ->assertSet('originalItem.key', $key)
            ->call('cancelItemDetails')->assertSet('originalItem', null)
            ->call('openItemDetails', $key)->set("$path.classification_hint", 'non_accredited')
            ->call('applyItemDetails')->assertHasNoErrors()->assertSet('originalItem', null);
    }

    private function importUnclassifiedItems(): Proposal
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $line = $this->data['items'][0];
        Service::findOrFail($line['service_id'])->update(['default_classification' => null]);
        $item = [
            'service_id' => $line['service_id'], 'asset_type_id' => $line['asset_type_id'],
            'quantity' => 1, 'negotiated_price' => '165.50',
        ];
        $actor = $this->member->user;
        $requests = app(ManageCustomerRequests::class);
        $customer = Customer::findOrFail($this->data['customer_id']);
        $request = $requests->save($actor, [
            'customer_id' => $customer->id,
            'customer_contact_id' => $customer->contacts()->create(['name' => 'Solicitante de teste'])->id,
            'items' => [$item, $item],
        ]);
        $requests->submit($actor, $request, $request->version);

        return app(ConvertCustomerRequest::class)->start($actor, ServiceCase::sole());
    }

    public function test_pricing_requires_classification_in_the_drawer_only_for_the_edited_item(): void
    {
        $proposal = $this->importUnclassifiedItems();
        $this->captureCase(ServiceCase::sole(), 'itens-classificacao');
        $data = $proposal->draftData();
        $data['items'][0]['quantity'] = '2';
        $this->invalid(fn () => app(SaveProposalDraft::class)->execute(
            $this->member->user, $data, $proposal, $proposal->fingerprint(), preserveImports: true,
        ), 'items.0.classification_hint');

        $form = Livewire::withQueryParams(['aba' => 'itens', 'retorno' => 'proposta'])
            ->test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($form->get('data.items'));
        $path = "data.items.$key";
        $form->call('openItemDetails', $key)->set("$path.quantity", '2')->call('saveCaseItem', $key)
            ->assertHasErrors(["$path.classification_hint" => 'required'])->assertSet('originalItem.key', $key)
            ->assertSee('Selecione a classificação prevista para salvar o item.')
            ->assertNotified('Não foi possível salvar o item')
            ->call('saveCaseItem', $key, true)->assertHasErrors(["$path.classification_hint"])->assertNoRedirect()
            ->assertSet("$path.quantity", '2');
        $this->assertSame('1.000', $proposal->refresh()->draftRevision->items->first()->quantity);
        $form->set("$path.classification_hint", 'accredited')->set("$path.price_resolution", 'keep')
            ->call('saveCaseItem', $key)->assertHasNoErrors()->assertNotified('Item salvo');
        $items = $proposal->refresh()->draftRevision->items;
        $this->assertSame('2.000', $items->first()->quantity);
        $this->assertSame(['accredited', null], $items->pluck('classification_hint')->all());
        $this->assertStringContainsString('Itens a confirmar: 2', $proposal->draftRevision->reviewWarning());
    }

    public function test_pricing_unclassified_line_blocks_the_bar_sheet_and_direct_issue(): void
    {
        $proposal = $this->importUnclassifiedItems();
        $case = ServiceCase::sole();
        foreach (['itens', 'proposta'] as $tab) {
            Livewire::withQueryParams(['aba' => $tab, 'subaba' => 'visualizar'])
                ->test(ViewServiceCase::class, ['record' => $case->id])
                ->assertSee('Itens a confirmar: 1, 2')->assertActionHidden('issue');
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
        $proposal = $this->proposalFromRequest();
        $original = $proposal->fingerprint();
        $data = $proposal->draftData();
        $save = fn (array $changes) => app(SaveProposalDraft::class)->execute($this->member->user, array_replace_recursive($data, ['items' => [$changes]]), $proposal, $original);
        $this->invalid(fn () => $save(['classification_hint' => null, 'price_choice' => 'keep']), 'items.0.classification_hint');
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

    public function test_pricing_new_line_keeps_its_confirmed_reference_when_editing_the_same_draft(): void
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
        $this->assertNull($case->commercial_changes);
        $data = $proposal->refresh()->draftData();
        $data['delivery_terms'] = '90 dias';
        app(SaveProposalDraft::class)->execute($actor, $data, $proposal, $proposal->fingerprint());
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $base = $proposal->refresh()->currentRevision;
        $data = ['customer_id' => $proposal->customer_id] + $base->formData();
        $data['items'][0]['classification_hint'] = 'accredited';
        $data['items'][0]['price_choice'] = 'keep';
        $case = $this->confirmCommercial(ServiceCase::sole(), $data, true);
        $this->assertNull($case->commercial_changes);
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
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
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $order = WorkOrderFixture::legacy($this->member->user, [
            'customer_id' => $this->data['customer_id'], 'registration_key' => (string) Str::uuid(),
            'direct_reason' => 'Atendimento local autorizado', 'items' => [],
        ]);
        $form = Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'caseItemsOnly' => true])
            ->assertDontSee('data-case-items-totals', false)->assertSee('Adicionar serviço')->callAction(TestAction::make('add')->schemaComponent('items'));
        $key = $form->get('originalItem.key');
        $form->set("data.items.$key.service_id", $this->data['items'][0]['service_id'])
            ->assertSee('Classificação prevista · Não acreditado')
            ->assertSee('Este serviço está cadastrado para execução exclusiva em laboratório.')
            ->set("data.items.$key.asset_type_id", $this->data['items'][0]['asset_type_id'])
            ->set("data.items.$key.location_kind", 'own_laboratory')
            ->call('saveCaseItem', $key)->assertHasNoErrors()->assertNotified('Item salvo')
            ->assertSee('Manômetro fictício CT-03')->assertDontSee('Valor negociado')->assertDontSee('Valor unitário');
        $key = array_key_first($form->get('data.items'));
        $form->call('openItemDetails', $key)->set("data.items.$key.quantity", '3')->call('saveCaseItem', $key)->assertHasNoErrors();
        $this->assertEquals(3, $order->refresh()->initialRevision->items->sole()->quantity);
        $this->assertServiceTotals($form->html(), '3', null, null);
        $summary = Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => ServiceCase::sole()->id])
            ->assertSee('Manômetro fictício CT-03')->assertDontSee('Valor unitário')->assertDontSee('data-item-actions', false);
        $this->assertServiceTotals($summary->html(), '3', null, null);
    }

    public function test_case_items_are_read_only_after_submission_even_for_managers(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->submittedRequest();
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])->assertForbidden();
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => ServiceCase::sole()->id])
            ->assertSee('Ver serviços')->assertDontSee('Editar serviços')->assertDontSee('Editar observações internas do atendimento')
            ->assertActionHidden('editRequest')->call('editProposalContact')->assertForbidden();
        Livewire::withQueryParams(['aba' => 'itens'])->test(ViewServiceCase::class, ['record' => ServiceCase::sole()->id])
            ->assertSee('Solicitação de teste')->assertDontSee('Adicionar serviço')->assertSee('Iniciar proposta');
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

    public function test_case_customer_tab_edits_the_linked_registry_without_changing_the_request(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $case = ServiceCase::sole();
        $customer = $request->customer;
        $location = $customer->locations()->sole();
        $before = $request->getAttributes();
        $page = Livewire::withQueryParams(['aba' => 'cliente'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page->assertSee('Solicitante deste atendimento')->assertDontSee('Conferir o pedido de compra')
            ->callAction('editCustomer', ['legal_name' => 'Oficina Naval', 'email' => 'naval@example.test', 'primary_address.street' => 'Rua da Praia'])
            ->assertHasNoActionErrors()->assertSee('Oficina Naval')->assertSee('Rua da Praia')
            ->callAction('manageContact', ['name' => 'Novo contato'])->assertHasNoActionErrors()->assertSee('Novo contato')
            ->callAction('manageContact', ['name' => 'Ana Silva'], ['id' => $request->customer_contact_id])->assertHasNoActionErrors()
            ->assertSee('Ana Silva')->assertSee('Solicitante deste atendimento')
            ->callAction('manageLocation', ['name' => 'Unidade Norte', 'type_name' => 'Base logística'])
            ->assertHasNoActionErrors()->assertSee('Unidade Norte')
            ->callAction('manageLocation', ['name' => 'Unidade Sul'], ['id' => $location->id])->assertHasNoActionErrors()
            ->assertSee('Unidade Sul')->assertSet('tab', 'cliente');
        $this->assertSame('Oficina Naval', $customer->refresh()->legal_name);
        $this->assertSame('Rua da Praia', $customer->primaryLocation->address['street']);
        $this->assertSame('Ana Silva', $request->contact->name);
        $this->assertSame('Unidade Sul', $location->refresh()->name);
        $this->assertSame($before, $request->refresh()->getAttributes());
        $page->set('tab', 'atendimento')->assertSee('Ana Silva')->assertDontSee('Novo contato')->assertDontSee('naval@example.test');
    }

    public function test_case_customer_tab_refuses_foreign_records_and_unauthorized_access(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        $case = ServiceCase::sole();
        $other = app(ManageCustomers::class)->save($this->member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Outro cliente',
            'new_contacts' => [['name' => 'Contato alheio']], 'new_locations' => [['name' => 'Unidade alheia', 'type' => 'site']],
        ]);
        $page = fn () => Livewire::withQueryParams(['aba' => 'cliente'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertDontSee('Contato alheio')->mountAction('manageContact', ['id' => $other->contacts()->sole()->id])->assertNotFound();
        $page()->assertDontSee('Unidade alheia')->mountAction('manageLocation', ['id' => $other->locations()->sole()->id])->assertNotFound();
        $page()->mountAction('viewContact', ['id' => $other->contacts()->sole()->id])->assertNotFound();
        $page()->mountAction('viewLocation', ['id' => $other->locations()->sole()->id])->assertNotFound();
        $page()->mountAction('viewContact', ['id' => (string) $request->customer_contact_id])->assertNotFound();
        $page()->mountAction('viewLocation')->assertNotFound();
        $page()->callAction('editCustomer', ['legal_name' => 'Teste', 'tax_id' => '00000000000000'])->assertHasActionErrors(['tax_id'])
            ->assertActionMounted('editCustomer');
        $this->assertNotSame('Teste', $request->customer->fresh()->legal_name);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        $url = ServiceCaseResource::getUrl('view', ['record' => $case]);
        $this->get($url.'?aba=atendimento')->assertOk()->assertDontSee('aba=cliente');
        $this->get($url.'?aba=cliente')->assertForbidden();

        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomersManage, PermissionKey::CustomerRequestsView);
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        $this->get('/app/'.$foreign->tenant->slug.'/atendimentos/'.$case->id.'?aba=cliente')
            ->assertNotFound()->assertDontSee('Solicitante de teste');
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
        $page()->assertDontSee('data-request-editor')->assertSee('Solicitante de teste')->assertDontSee('contato@example.test')
            ->assertSee('Editar observações internas do atendimento')->assertSee('Editar serviços')
            ->callAction('editRequest')->assertSee('data-request-editor')->assertSee('case-request-drawer');
        $page()->callAction('editRequest', arguments: ['focusNotes' => true])
            ->assertSet('focusNotes', true)->assertSee('case-request-drawer');
        $page()->set('tab', 'cliente')->assertSee(['Telefones', '+55 11 99999-8888', 'contato@example.test'])
            ->assertDontSee('externo@example.test')->assertActionVisible('editCustomer');
        $editor = Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true]);
        app(SwitchActingMode::class)->execute($member->user, $profile->id, app(TenantContext::class)->modeStamp());
        $restricted = $page()->assertActionHidden('editCustomer')->assertActionHidden('manageContact')->assertActionHidden('manageLocation')->assertActionHidden('editRequest')
            ->assertDontSee('Editar observações internas do atendimento')->assertDontSee('Editar serviços')->assertDontSee('data-request-editor')->assertDontSee('Data desejada pelo cliente')->assertDontSee('15/01/2027')
            ->assertSee('Ver serviços')->assertSee('Inspeção de teste')->assertDontSee('Valor negociado')->assertDontSee('Total estimado');
        $this->assertServiceTotals($restricted->html(), '1', null, null);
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
            ->assertDontSee('Encaminhar ao comercial')->assertSee('Cancelar')->assertSee('case-request-drawer')->assertDontSee('Inspeção de teste')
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
        $page = fn () => Livewire::withQueryParams(['aba' => 'documentos'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertSee('Nenhum arquivo anexado.')->assertDontSee('Data desejada pelo cliente')->assertDontSee('2027-01-15')
            ->assertDontSee('Pedido e anexos')->assertActionVisible('attach')->assertActionVisible('submitRequest')
            ->assertActionVisible('cancelRequest')
            ->assertSee('Anexos da solicitação')->assertDontSee('Nenhum documento disponível.')->assertDontSee('Consultar pedido e anexos privados')->assertDontSee('/customer-requests/'.$request->id);
        $page()->callAction('attach', ['evidence' => UploadedFile::fake()->createWithContent('invalido.pdf', 'texto')])
            ->assertHasActionErrors(['evidence']);
        $this->assertCount(0, $request->files);
        $stale = $page();
        $upload = UploadedFile::fake()->createWithContent('Pedido de compra.pdf', $this->bytes);
        $current = $page()->callAction('attach', ['evidence' => $upload])->assertHasNoActionErrors()
            ->assertNoRedirect()->assertSet('tab', 'documentos')->assertSee('Pedido de compra.pdf')
            ->assertDontSee('Nenhum arquivo anexado.')->assertSet('requestVersion', $request->refresh()->version);
        $file = $request->files()->sole();
        $download = route('private-files.download', ['tenant' => $this->member->tenant->slug, 'identifier' => $file->identifier]);
        $current->assertSee($download);
        $stale->callAction('submitRequest')->assertNotified('Confira a solicitação');
        $this->assertSame('draft', $request->refresh()->status->value);
        $this->assertCaseStage($current->html(), 'Solicitação em rascunho');
        $current->callAction('submitRequest')->assertNoRedirect()->assertSet('tab', 'documentos')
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
            'phones' => [['country' => 'BR', 'number' => '11999998888'], ['country' => 'BR', 'number' => '1133336666']],
            'notes' => 'Disponível pela manhã.',
        ]);
        $customers->saveContact($actor, $customer, null, [
            'name' => 'Carlos Silva', 'position' => 'Gerente', 'email' => 'carlos@example.test',
            'phones' => [['country' => 'BR', 'number' => '1133337777']],
        ]);
        $port = $customers->saveLocation($actor, $customer, $customer->locations()->whereKeyNot($customer->primary_location_id)->sole(), [
            'name' => 'Unidade Portuária', 'type_name' => 'Terminal',
            'address' => ['street' => 'Avenida do Porto', 'number' => '15', 'city' => 'Santos', 'state' => 'SP'],
            'responsible_name' => 'Rafael Lopes', 'external_code' => 'UN-02', 'phone' => '(11) 3333-5555',
            'email' => 'porto@example.test', 'notes' => 'Acesso pela portaria 2.',
        ]);
        $ship = $customers->saveLocation($actor, $customer, null, [
            'name' => 'Veleiro Aurora', 'type_name' => 'Embarcação', 'vessel_type' => 'Veleiro', 'imo_number' => '1234567',
        ]);
        $this->captureCase($case, 'pedido');
        $this->captureCase($case, 'anexos');
        $this->captureCase($case, 'solicitacao');
        $this->captureCase($case, 'cliente');
        Filament::setTenant($this->member->tenant->refresh());
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertDontSee('compras@example.test')->set('tab', 'cliente')
            ->assertSee(['Solicitante deste atendimento', 'Brisa Naval', 'Pessoa jurídica', '12.345.678/0001-95', 'compras@example.test',
                'Rua das Marés, 120', 'Enviar as propostas ao setor de compras.', 'ana@example.test', 'Carlos Silva',
                'Unidade Portuária', 'Veleiro Aurora', 'Embarcação'])
            ->assertDontSee(['Disponível pela manhã.', 'Rafael Lopes', 'porto@example.test', 'Acesso pela portaria 2.'])
            ->mountAction('viewContact', ['id' => $request->customer_contact_id])
            ->assertMountedActionModalSee(['Ana Martins', 'Compras', 'ana@example.test', 'Disponível pela manhã.', '+55 11 3333-6666'])
            ->assertMountedActionModalDontSee(['Carlos Silva', 'Salvar contato'])->unmountAction()
            ->mountAction('viewLocation', ['id' => $port->id])
            ->assertMountedActionModalSee(['Unidade Portuária', 'UN-02', 'Avenida do Porto', 'Rafael Lopes', 'porto@example.test', 'Acesso pela portaria 2.'])
            ->assertMountedActionModalDontSee(['Veleiro Aurora', 'Salvar instalação'])->unmountAction()
            ->mountAction('viewLocation', ['id' => $ship->id])
            ->assertMountedActionModalSee(['Veleiro Aurora', 'Número IMO', '1234567'])->unmountAction()
            ->assertSet('tab', 'cliente')->mountAction('viewLocation', ['id' => $customer->primary_location_id])->assertNotFound();
        $viewer = TenantMembership::factory()->for($this->member->tenant->refresh())->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])->assertDontSee('Pedido de compra.pdf')->assertDontSee('data-request-editor')
            ->set('tab', 'documentos')->assertSee('Pedido de compra.pdf')
            ->assertActionHidden('viewContact')->assertActionHidden('viewLocation')
            ->assertActionHidden('editCustomer')->assertActionHidden('manageContact')->assertActionHidden('manageLocation')->assertDontSee('compras@example.test')
            ->assertActionHidden('attach')->assertActionHidden('submitRequest')->assertActionHidden('cancelRequest')
            ->set('tab', 'itens')->assertSee('Inspeção de teste')->assertDontSee('Editar item 01')
            ->assertDontSee('Valor negociado')->assertDontSee('Adicionar serviço')->assertDontSee('Encaminhar ao comercial');
        Livewire::withQueryParams(['aba' => 'documentos', 'subaba' => 'solicitacao'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Pedido de compra.pdf')->assertSee('Inspeção de teste')->assertDontSee('Valor negociado')
            ->assertDontSee('Preço sugerido')->assertDontSee('compras@example.test')->assertDontSee('Adicionar serviço');
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseItemsOnly' => true])->assertForbidden();
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true])->assertForbidden();
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        Livewire::withQueryParams(['aba' => 'documentos', 'subaba' => 'solicitacao'])->test(ViewServiceCase::class, ['record' => $case->id])->assertNotFound();
        Livewire::test(EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true])->assertNotFound();
        $this->get(route('private-files.download', ['tenant' => $foreign->tenant->slug, 'identifier' => $file->identifier]))->assertNotFound();
    }

    public function test_case_order_sheet_waits_for_acceptance_then_releases_once(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        app(UpdateCompanySettings::class)->execute($actor, [
            'legal_name' => 'LABORATÓRIO DE METROLOGIA E ENSAIOS LTDA', 'state_registration' => '001.234.567', 'timezone' => $this->member->tenant->timezone,
            'phone' => '(27) 3333-4444', 'tax_id' => '12345678000195', 'email' => 'contato@example.test',
            'address' => ['street' => 'Rua de Demonstração', 'number' => '100', 'city' => 'Vitória', 'state' => 'ES', 'postal_code' => '29000-000'],
        ]);
        app(PrivateFiles::class)->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->createWithContent('logo.png', file_get_contents(base_path('tests/Fixtures/documents/logo.png'))));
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
        $this->data['reviewer_name'] = 'Ana Farias';
        $this->data['supplier_responsibilities'] = 'Levar bancada de referência';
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
        $this->captureCase($case, 'os-abertura');
        $page()->assertSee('Aguardando abertura da OS')->assertActionEnabled('startPlanning')
            ->assertActionHidden('release')->assertDontSee('Salvar planejamento');
        $this->assertNull($order->refresh()->planning_started_at);
        $this->assertNull($order->coordinator_membership_id);
        $this->assertDenied(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint()));
        $this->assertDenied(fn () => app(UpdateWorkOrderDraft::class)->execute($actor, $order->planningData(), $order, $order->fingerprint()));
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->assertSee('Abrir OS')
            ->callAction('startPlanning')->assertHasNoActionErrors()->assertRedirect(ServiceCaseResource::orderUrl($case, 'informacoes'));
        $this->assertSame('draft', $order->refresh()->operational_status->value);
        $this->assertSame($this->member->id, $order->planning_started_by_membership_id);
        $this->assertSame($this->member->id, $order->coordinator_membership_id);
        $this->assertSame($this->member->id, $order->initialRevision->coordinator_membership_id);
        $this->assertNotNull($order->planning_started_at);
        $this->assertNull($order->opened_at);
        $this->assertNull($order->document_number_id);
        $this->invalid(fn () => app(StartWorkOrderPlanning::class)->execute($actor, $order), 'order');
        Livewire::withQueryParams(['aba' => 'fluxo'])->test(ViewServiceCase::class, ['record' => $case->id])->assertSee('OS em planejamento')->assertSee('OS aberta')->assertActionHidden('startPlanning');
        $this->captureCase($case, 'os-informacoes');
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'informacoes'])->test(ViewServiceCase::class, ['record' => $case->id])->assertSee('Planejamento operacional')->assertDontSee('Local de execução')->assertSee('Salvar planejamento')
            ->assertDontSee('Solicitante')->assertDontSee('Escopo do serviço')->assertDontSee('Responsabilidades das partes')
            ->assertDontSee('Levar bancada de referência')->assertDontSee('Calibração de manômetros')
            ->assertDontSee('Informe o coordenador')->assertDontSee('FM-COM-002')->assertActionHidden('release')
            ->assertDontSee('R$')->assertDontSee('Informação apenas comercial');
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'visualizar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Insc. Estadual: 001.234.567')->assertDontSee('Completar planejamento')->assertDontSee('Imprimir OS')->assertDontSee('Informe o coordenador')->assertActionEnabled('release')
            ->assertSee('FM-COM-002')->assertSee('Rua do Cliente')->assertSee('operacional@example.test')
            ->assertSee('ORDEM DE SERVIÇO Nº 14757')->assertSee('Ana Farias')->assertSee('MAN-01, MAN-02')->assertSee('Não acreditado')
            ->assertDontSee('Ordem de serviço ainda não criada');
        $this->assertNull($order->document_number_id);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['expected_delivery_date'] = now()->addDays(14)->toDateString();
        $plan['notes'] = 'Conferir a identificação dos instrumentos no recebimento.';
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $stale = $page();
        $plan['notes'] = 'Conferir a identificação dos instrumentos e as condições de recebimento.';
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $stale->callAction('release')->assertNotified('Não foi possível liberar');
        $this->assertNull($order->refresh()->document_number_id);
        $this->captureCase($case, 'os-rascunho');
        app(PdfRenderer::class)->shouldReceive('renderOrder')->once()->andReturnUsing(fn ($snapshot) => (new PdfRenderer)->renderOrder($snapshot));
        $page()->assertDontSee('Editar planejamento')->assertDontSee('Detalhes da OS')->assertSee('data-order-view="visualizar"', false)->assertSee('OC-14757')->assertSee('Cliente fictício')->assertDontSee('Aguardando aprovação da proposta')
            ->assertActionEnabled('release')->callAction('release')->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame('open', $order->refresh()->operational_status->value);
        $document = $order->releasedRevision->document;
        $this->assertNotNull($document->refresh()->stored_file_id);
        $this->assertSame('pdf.work-order-v5', $document->template);
        Livewire::withQueryParams(['tab' => 'executions'])->test(ViewWorkOrder::class, ['record' => $order->id])
            ->assertSee('Resumo do atendimento')->assertSee('Planejamento da OS')->assertSee('Quantidades planejadas')
            ->assertDontSee('Consultar execuções')->set('tab', 'planning')->assertSee('Itens planejados');
        $this->assertSame('Ana Farias', $order->releasedRevision->snapshot['reviewer_name']);
        $this->assertSame('Levar bancada de referência', $order->releasedRevision->snapshot['responsibilities']['supplier_responsibilities']);
        $legacy = clone $order->releasedRevision;
        $legacy->snapshot = array_diff_key($legacy->snapshot, ['reviewer_name' => true]);
        $this->assertNull(CaseWorkOrderSheet::data($case, $order, $legacy, 'Ana Farias')['reviewer']);
        $this->assertContains('pdf.work-order-v2', PdfRenderer::ORDER_TEMPLATES);
        $this->view('pdf.work-order-v2', ['snapshot' => $order->releasedRevision->snapshot])->assertDontSee('Ana Farias');
        $this->view($document->template, ['snapshot' => $order->releasedRevision->snapshot])
            ->assertSee('Análise crítica por: Ana Farias')->assertSee('Levar bancada de referência')->assertSee('Calibração de manômetros');
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            [, $bytes] = app(PrivateFiles::class)->read($actor, $document->file->identifier);
            $text = (new Process([$extractor, '-', '-'], input: $bytes))->mustRun()->getOutput();
            $this->assertStringContainsString('Análise crítica por: Ana Farias', $text);
        }
        $this->assertSame('001.234.567', $order->releasedRevision->snapshot['tenant']['state_registration']);
        $this->member->tenant->update(['state_registration' => '987654321']);
        $this->view($document->template, ['snapshot' => $order->releasedRevision->snapshot])->assertSee('Insc. Estadual: 001.234.567');
        $page()->assertSee('Insc. Estadual: 001.234.567')->assertDontSee('987654321');
        Livewire::withQueryParams(['aba' => 'documentos'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Baixar PDF da OS')->assertSee($document->file->identifier)->assertDontSee('Prévia PDF');
        $this->captureCase($case->refresh(), 'execucoes');
        $this->captureCase($case, 'os-liberada');
        $page()->assertSee('Revisão 00 · Liberada')->assertSee('Imprimir OS')->assertDontSee('Editar planejamento')->assertSee('Calibração anual')->assertDontSee('Gerar OS')
            ->assertDontSee('Informação apenas comercial')->assertActionHidden('release');
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'informacoes'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Planejamento operacional')->assertDontSee('Local de execução')->assertSee('OC-14757')->assertDontSee('Salvar planejamento')->assertActionHidden('release')
            ->assertDontSee('Solicitante')->assertDontSee('Escopo do serviço')->assertDontSee('Responsabilidades das partes')
            ->assertDontSee('Levar bancada de referência')->assertDontSee('Calibração de manômetros');
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame(2, DocumentNumber::count());
    }

    public function test_case_order_editor_preserves_planned_items_and_returns_to_the_sheet(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['customer_contact_id'] = Customer::findOrFail($this->data['customer_id'])->contacts()->create(['name' => 'Contato da proposta'])->id;
        $this->approve($this->issue($this->proposalFromRequest()));
        $case = ServiceCase::sole();
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $contact = $order->initialRevision->customer_contact_id;
        $this->assertSame($this->data['customer_contact_id'], $contact);
        $editor = fn () => Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'orderCaseId' => $case->id]);
        $sheet = ServiceCaseResource::orderUrl($case, 'visualizar');
        $info = ServiceCaseResource::orderUrl($case, 'informacoes');
        $items = $order->planningData()['items'];
        Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'orderCaseId' => $case->id + 1])->assertForbidden();
        $stale = $editor();
        $editor()->assertFormFieldDoesNotExist('customer_contact_id')->assertFormFieldDoesNotExist('scope')
            ->assertDontSee('Cadastrar novo contato')->assertSee('Cancelar')->assertSee($sheet)->assertDontSee('Homologação com dados fictícios')
            ->set('data.expected_start_date', '2027-01-10')->set('data.expected_delivery_date', '2027-01-05')
            ->call('save')->assertHasErrors('data.expected_delivery_date')->assertNoRedirect()
            ->set('data.expected_delivery_date', '2027-01-15')->set('data.coordinator_membership_id', $this->member->id)
            ->set('data.notes', 'Planejamento conferido')->set('data.items', [])
            ->set('data.scope', 'Escopo forjado')->set('data.customer_contact_id', null)->set('data.reviewer_name', 'Nome forjado')
            ->call('save')->assertHasNoErrors()->assertRedirect($sheet);
        $this->assertSame($items, $order->refresh()->planningData()['items']);
        $this->assertSame('Planejamento conferido', $order->initialRevision->notes);
        $stale->set('data.notes', 'Conflito')->call('save')->assertNotified('Planejamento desatualizado')->assertNoRedirect();
        $this->assertNull($order->refresh()->document_number_id);
        $this->assertSame($contact, $order->initialRevision->customer_contact_id);
        $this->assertSame($this->data['technical_scope'], $order->initialRevision->scope);
        $this->assertNull(app(CommercialReleaseGuard::class)->initialBlocker($order));
        // Simulate a divergence already saved by the legacy editor.
        $plan = $order->planningData();
        $plan['scope'] = 'Escopo diferente do aprovado';
        app(UpdateWorkOrderDraft::class)->execute($this->member->user, $plan, $order, $order->fingerprint());
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'visualizar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertActionDisabled('release')->assertActionEnabled('applyCommercial')
            ->callAction('applyCommercial', ['acceptance_id' => $order->latestCommercialAcceptance->id])->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame($order->sourceProposal->currentRevision->technical_scope, $order->refresh()->initialRevision->scope);
        $base = '/app/'.$this->member->tenant->slug.'/work-orders/'.$order->id;
        $this->get($base)->assertRedirect($sheet);
        $this->get($base.'/edit?aba=os')->assertRedirect($info);
        $this->get($base.'/edit')->assertRedirect($info);
        $this->get($info)->assertOk()->assertSee('case-areas')->assertSee('subaba=informacoes')->assertSee('subaba=visualizar')
            ->assertSee('Planejamento operacional')->assertDontSee('Detalhes da OS');
    }

    public function test_execution_service_drawer_and_queue(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        $this->data['items'][0]['quantity'] = 3;
        $this->data['items'][0]['description'] = 'Calibração de pressão';
        $asset = AssetFixture::existing(['customer_id' => $this->data['customer_id'], 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active', 'tag' => 'M01']);
        $this->approve($this->issue(app(SaveProposalDraft::class)->execute($actor, $this->data)));
        $case = ServiceCase::sole();
        $order = app(StartWorkOrderPlanning::class)->execute($actor, WorkOrder::sole());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $another = AssetFixture::existing(['customer_id' => $case->customer_id, 'asset_type_id' => $asset->asset_type_id, 'status' => 'active', 'tag' => 'M02']);
        $third = AssetFixture::existing(['customer_id' => $case->customer_id, 'asset_type_id' => $asset->asset_type_id, 'status' => 'active', 'tag' => 'M03']);
        app(IdentifyCaseEquipment::class)->execute($actor, $case, [$asset->id, $another->id, $third->id]);
        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        Filament::setTenant($tech->tenant);
        $board = fn () => Livewire::withQueryParams(['aba' => 'execucao'])->test(ViewServiceCase::class, ['record' => $case->id]);
        $line = $order->releasedRevision->items->sole();
        $empty = $board()->assertDontSee('Sem serviço vinculado')->assertDontSee('Por equipamento')
            ->assertDontSee('Por serviço')->assertDontSee('M03')->assertDontSee('165,50');
        $this->assertSame(3, substr_count($empty->html(), 'data-execution-status="pending"'));
        $empty->mountAction('linkExecutionAsset', ['line' => $line->id])
            ->fillForm(['asset_id' => $another->id])->callMountedAction()->assertHasNoErrors()->assertSee('M02');
        $this->assertSame(0, $order->executionItems()->count());
        $this->assertTrue($line->equipmentLinks()->where('asset_id', $another->id)->exists());
        $board()->mountAction('linkExecutionAsset', ['line' => $line->id])
            ->fillForm(['asset_id' => $another->id])->callMountedAction()->assertHasFormErrors(['asset_id']);
        $board()->mountAction('startService', ['line' => $line->id, 'asset' => $another->id])
            ->assertSet('mountedActions.0.data.asset_id', $another->id)->assertSet('mountedActions.0.data.planned_item_id', $line->id);
        $board()->mountAction('startService', ['line' => $line->id])
            ->assertMountedActionModalSee('Iniciar serviço')->fillForm(['asset_id' => $asset->id])->callMountedAction()->assertHasNoErrors()->assertRedirect();
        $item = $order->executionItems()->sole();
        $this->assertSame($tech->id, $item->responsible_membership_id);
        $active = $board()->assertSee('M01')->assertSee('M02')->assertDontSee('M03')->assertSee('Continuar');
        $this->assertSame(2, substr_count($active->html(), 'data-execution-status="pending"'));
        $active->set('executionFilter', 'mine')->assertSee('M01')->assertDontSee('M02')
            ->set('executionFilter', 'all')->set('executionResponsible', (string) $tech->id)
            ->assertSee('M01')->assertDontSee('M02')->assertSee('responsavelExecucao='.$tech->id)
            ->set('executionResponsible', '0')->assertSee('M02')->assertDontSee('M01')
            ->set('executionResponsible', '')->set('executionPage', 2)->set('executionSearch', 'M02')
            ->assertSet('executionPage', 1)->assertSee('M02')->assertDontSee('M01');
        $page = fn () => Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'item' => $item->id]);
        $page()->assertSee('Salvar rascunho')->set('data.technical.results', 'Resultado de campo')->call('showPreview')->assertHasNoErrors()->assertSee('Resumo técnico')->assertSee('Resultado de campo');
        $page()->callAction('release')->assertHasNoErrors()->assertRedirect();
        $board()->set('executionFilter', 'queue')->assertSee('M01')->assertSee('Assumir');
        $page()->assertDontSee('Salvar rascunho')->callAction('claim')->assertHasNoErrors()->assertRedirect();
        $this->assertFalse($item->refresh()->queued);
        $this->assertSame('Resultado de campo', $item->currentTechnicalRecord->data['results']);
        if (env('CASE_EXECUTION_SCREENSHOTS')) {
            $tech->user->update(['name' => 'João de Teste']);
            foreach (['execucao-tabela', 'execucao-ficha'] as $stage) {
                $this->activate($tech);
                $this->actingAs($tech->user);
                Filament::setTenant($tech->tenant);
                $this->captureCase($case, $stage);
            }
        }
        $this->activate($this->member);
        $this->actingAs($actor);
        Filament::setTenant($this->member->tenant);
        $board()->mountAction('startService', ['line' => $line->id, 'asset' => $another->id, 'quantity' => '1.000'])
            ->callMountedAction()->assertHasNoErrors()->assertRedirect();
        $this->assertSame($this->member->id, $order->executionItems()->where('asset_id', $another->id)->sole()->responsible_membership_id);
        $this->assertSame($tech->id, $item->refresh()->responsible_membership_id);
        $assigned = $board()->assertSee('M01')->assertSee('M02')->assertSee('Visualizar')->assertSee('Continuar');
        $this->assertSame(1, substr_count($assigned->html(), 'data-execution-status="pending"'));
        $assigned->set('executionFilter', 'mine')->assertDontSee('M01')->assertSee('M02');
    }

    public function test_case_order_sheet_prints_for_a_technician_even_when_the_pdf_fails(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        $tenant = $this->member->tenant->refresh();
        $line = $this->data['items'][0];
        $this->data['reviewer_name'] = 'Clara <Teste>';
        $this->data['items'] = array_map(fn ($i) => ['description' => 'Manômetro '.$i] + $line, range(1, 21));
        $this->approve($this->issue(app(SaveProposalDraft::class)->execute($actor, $this->data)));
        $case = ServiceCase::sole();
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $url = route('work-orders.print', ['tenant' => $tenant->slug, 'case' => $case, 'revision' => $order->draftRevision]);
        $this->get($url)->assertConflict();
        $this->activate($this->member);
        app(PdfRenderer::class)->shouldReceive('renderOrder')->once()->andThrow(new \RuntimeException('Falha simulada'));
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'informacoes'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Planejamento operacional')->assertDontSee('data-order-editor')->assertDontSee('R$')->assertActionHidden('release');
        $this->get('/app/'.$tenant->slug.'/work-orders/'.$order->id.'?tab=executions')
            ->assertOk()->assertSee('case-areas')->assertSee('aba=execucao')->assertSee('Voltar ao atendimento');
        $response = $this->get($url)->assertOk()->assertSee('Via operacional · Revisão 00')
            ->assertSee('FM-COM-002')->assertSee('Clara <Teste>')->assertDontSee('Clara <Teste>', false)->assertSee('Manômetro 21')->assertDontSee('R$')->assertDontSee('165.50');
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
        $reviewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($reviewer);
        $this->roleFor($reviewer, PermissionKey::WorkOrdersRelease);
        $this->actingAs($reviewer->user);
        Filament::setTenant($reviewer->tenant);
        $page()->assertActionHidden('startPlanning')->assertActionHidden('release');
        $this->assertDenied(fn () => app(StartWorkOrderPlanning::class)->execute($reviewer->user, WorkOrder::sole()));
        $this->activate($planner);
        $this->roleFor($planner, PermissionKey::WorkOrdersManage);
        $this->actingAs($planner->user);
        Filament::setTenant($planner->tenant);
        $page()->assertActionEnabled('startPlanning')->assertActionHidden('release')->callAction('startPlanning')->assertRedirect();
        $this->assertSame($planner->id, WorkOrder::sole()->coordinator_membership_id);
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'informacoes'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Planejamento operacional')->assertSee('Salvar planejamento')->assertDontSee('R$')->assertActionHidden('release');
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'visualizar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('FM-COM-002')->assertDontSee('Gerar OS')->assertDontSee('R$')->assertActionHidden('release');
        $order = WorkOrder::sole();
        $this->assertNull($order->document_number_id);
        $this->activate($reviewer);
        $this->actingAs($reviewer->user);
        Filament::setTenant($reviewer->tenant);
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'informacoes'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Planejamento operacional')->assertDontSee('Salvar planejamento')->assertActionHidden('release');
        Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'orderCaseId' => $case->id])->assertForbidden();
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
        Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'visualizar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Instrumento de teste 21')->assertDontSee('R$')->assertActionHidden('release')->assertActionEnabled('startPlanning');
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame(1, DocumentNumber::count());
    }

    public function test_case_response_registers_the_issued_revision_and_returns_to_read_only_details(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Filament::bootCurrentPanel();
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $page = fn () => Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'resposta'])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertDontSee('data-proposal-response')->assertDontSee('data-decision-editor');
        $this->issue($proposal);
        $revision = $proposal->currentRevision;
        $url = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'resposta']);
        Livewire::withQueryParams(['revision' => $revision->id])->test(ViewProposal::class, ['record' => $proposal->id])
            ->assertActionHasUrl('caseDecision', $url)->assertActionHasUrl('openRequest', ServiceCaseResource::requestUrl($case));
        $this->get('/app/'.$this->member->tenant->slug.'/proposals/'.$proposal->id.'?revision='.$revision->id)
            ->assertOk()->assertSee('case-areas')->assertSee('Baixar PDF');
        $this->get($url)->assertOk()->assertSee('data-proposal-response')->assertSee('data-decision-editor')
            ->assertSee('data-issued-proposal')->assertSee('Proposta emitida')->assertDontSee('Proposta enviada')
            ->assertSee('R$ 3.210,00')->assertSee('Baixar PDF')
            ->assertSee('case-decision-choices')->assertSee('case-decision-methods')
            ->assertSee('Visualizar proposta')->assertDontSee('data-proposal-editor')->assertDontSee('case-advance-bar');
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        Livewire::flushState();
        $this->captureCase($case, 'resposta');
        $url = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'resposta']);
        $this->travel(1)->minutes();
        $form = Livewire::test(CaseProposalDecision::class, ['caseId' => $case->id, 'revisionId' => $revision->id]);
        $form->fillForm([...$this->decisionData(), 'reference' => null])->call('save')->assertHasErrors(['data.reference'])
            ->assertSet('data.authorized_by_name', 'Cliente fictício')->assertNoRedirect();
        $this->assertSame(0, WorkOrder::count());
        $form->set('data.reference', 'ACEITE-123')->set('data.notes', 'Autorização de teste')
            ->call('save')->assertHasNoErrors()->assertRedirect($url);
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame($revision->id, WorkOrder::sole()->source_proposal_revision_id);
        $page()->assertSee('data-registered-decision')->assertSee('ACEITE-123')->assertSee('Autorização de teste')->assertSee('Ir para ordem de serviço')
            ->assertDontSee('data-decision-editor');
    }

    public function test_case_response_rejects_expired_acceptance_and_can_prepare_a_revision_after_refusal(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $this->travel(32)->days();
        $form = Livewire::test(CaseProposalDecision::class, ['caseId' => $case->id, 'revisionId' => $proposal->current_revision_id]);
        $form->assertSee('Recusada')->assertDontSee('Aprovada')->fillForm($this->decisionData())->call('save')
            ->assertHasErrors(['data.decision'])->assertNoRedirect();
        $form->set('data.decision', 'rejected')->call('save')->assertHasNoErrors()->assertRedirect();
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'resposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('data-registered-decision')->assertSee('Recusada')->assertSee('Preparar nova revisão')->assertDontSee('data-decision-editor')
            ->callAction('newRevision', ['reason' => 'Atualizar o prazo'])->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame('rejected', $proposal->refresh()->currentRevision->status);
        $this->assertNotNull($proposal->draftRevision);
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_legacy_proposal_cancellation_preserves_the_pdf_and_removes_actions(): void
    {
        $this->requireAcceptance();
        $proposal = $this->issue($this->proposalFromRequest());
        $page = fn () => Livewire::test(ViewProposal::class, ['record' => $proposal->id]);
        $page()->assertActionVisible('cancelProposal')->callAction('cancelProposal', [
            'reason' => 'Cliente encerrou o pedido.',
        ])->assertHasNoActionErrors()->assertRedirect();
        $page()->assertSee('Cliente encerrou o pedido.')->assertActionVisible('download')
            ->assertActionHidden('cancelProposal')->assertActionHidden('decision')->assertActionHidden('newRevision');
        Livewire::test(ListProposals::class)->filterTable('status', 'cancelled')
            ->assertCanSeeTableRecords([$proposal])->assertSee('Cancelada')
            ->filterTable('status', 'awaiting_approval')->assertCountTableRecords(0);
    }

    public function test_case_proposal_cancellation_keeps_refusal_and_removes_the_new_draft_from_pending_work(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $this->approve($proposal, $this->decisionData('rejected'));
        $page = fn (string $tab = 'visualizar') => Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => $tab])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $page('resposta')->assertSee('Proposta recusada')->assertSee('Preparar nova revisão')
            ->callAction('newRevision', ['reason' => 'Renegociar as condições'])->assertHasNoActionErrors()->assertRedirect();
        $list = fn () => Livewire::test(ListServiceCases::class);
        $list()->assertSee('Proposta · Rascunho')->filterTable('commercial', 'draft')->assertCanSeeTableRecords([$case])
            ->filterTable('review')->assertCountTableRecords(1);
        $this->captureCase($case, 'proposta-cancelar');
        $page()->assertSee('Proposta em rascunho')->assertActionVisible('cancelProposal')
            ->callAction('cancelProposal', ['reason' => ' '])->assertHasActionErrors(['reason'])->assertNoRedirect();
        $this->assertFalse($proposal->refresh()->isCancelled());
        $reason = 'Cliente desistiu da negociação após a revisão de preços.';
        $page()->callAction('cancelProposal', ['reason' => $reason])->assertHasNoActionErrors()
            ->assertRedirect(ServiceCaseResource::proposalUrl($case, 'visualizar'));
        $this->assertSame('cancelled', $proposal->refresh()->displayStatus());
        $this->assertSame('rejected', $proposal->currentRevision->decision->decision);
        $this->assertSame(1, $proposal->draftRevision->revision_no);
        $this->assertNull($case->refresh()->closed_at);
        $this->assertSame(0, WorkOrder::count());
        $this->captureCase($case, 'proposta-cancelada');
        $page()->assertSee('Proposta cancelada')->assertSee('data-proposal-cancellation')->assertSee($reason)
            ->assertSee($this->member->user->name)->assertDontSee('data-cancel-proposal')->assertDontSee('data-proposal-information');
        $page('resposta')->assertSee('Recusada')->assertDontSee('Continuar revisão')->assertDontSee('data-decision-editor');
        $list()->filterTable('commercial', 'cancelled')->assertCanSeeTableRecords([$case])->assertSee('Proposta · Cancelada')
            ->assertDontSee('Conferir proposta')->filterTable('commercial', 'pending')->assertCountTableRecords(0);
        $list()->filterTable('review')->assertCountTableRecords(0);
        $list()->filterTable('commercial', 'draft')->assertCountTableRecords(0);
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo')
            ->assertSee('Proposta cancelada')->assertSee('Proposta recusada')->assertDontSee('Finalizar a proposta');
    }

    public function test_case_proposal_cancellation_allows_history_but_blocks_a_pending_decision_and_new_delivery(): void
    {
        $this->requireAcceptance();
        $this->roleFor($this->member, PermissionKey::ProposalsShare, PermissionKey::ProposalsDeliveryHistory);
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $page = fn (string $tab) => Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => $tab])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $page('visualizar')->callAction('cancelProposal', ['reason' => 'Sem retorno'])->assertHasNoActionErrors()->assertRedirect();
        $page('enviar')->assertSee('Histórico de envios')->assertSee('Sem retorno')
            ->assertDontSee('Conferir envio')->assertDontSee('Copiar link público');
        $page('resposta')->assertDontSee('data-decision-editor')->assertSee('Nenhuma resposta registrada');
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'historico')
            ->assertSee('Proposta cancelada')->assertDontSee('Gerar proposta');
        $this->travel(32)->days();
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo')
            ->assertSee('Proposta cancelada')->assertDontSee('Proposta vencida')->assertDontSee('Preparar nova revisão');
    }

    public function test_case_proposal_cancellation_keeps_the_return_of_equipment_available(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $asset = $this->equipment('RETORNO-01');
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $this->movement($case->customerRequest, $asset);
        app(CancelProposal::class)->execute($this->member->user, $proposal, 'Negociação encerrada sem resposta.');
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo');
        $flow()->assertSee('Proposta cancelada')->assertSee('Registrar devolução')->assertSee('Equipamentos a devolver · 1');
        $this->assertFalse($this->member->user->can('receive', $case->customerRequest));
        $this->movement($case->customerRequest, $asset, AssetCustodyEventType::Returned);
        $flow()->assertSee('Proposta cancelada')->assertSee('Equipamentos devolvidos')->assertDontSee('Registrar devolução');
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_case_order_revision_badge_keeps_the_released_sheet_and_execution_available(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = app(StartWorkOrderPlanning::class)->execute($actor, WorkOrder::sole());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $case = ServiceCase::sole();
        $released = $order->releasedRevision;
        app(CreateProposalRevision::class)->execute($actor, $proposal, $proposal->current_revision_id, 'Rever preço');
        $page = fn () => Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'visualizar'])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $page()->assertSee('OS liberada')->assertSee('Iniciar execução')->assertDontSee('data-order-draft');

        app(ManageWorkOrderRevisions::class)->create($actor, $order, (string) Str::uuid(), 'Rever previsão de entrega');
        $this->captureCase($case, 'os-revisao');
        $page()->assertSee('Revisão 01 · Rascunho')->assertSee('Revisão 00 · Liberada')->assertSee('Iniciar execução');
        $this->assertSame($released->id, $order->refresh()->current_released_revision_id);
        $this->assertTrue($actor->can('recordExecution', $order));

        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        Filament::setTenant($tech->tenant);
        $page()->assertDontSee('data-order-draft')->assertSee('OS liberada');
    }

    public function test_case_response_legacy_action_explains_the_draft_before_acceptance(): void
    {
        $this->requireAcceptance();
        $proposal = $this->issue($this->proposalFromRequest());
        $issued = $proposal->currentRevision;
        app(CreateProposalRevision::class)->execute($this->member->user, $proposal, $issued->id, 'Rever o prazo');
        Livewire::withQueryParams(['revision' => $issued->id])->test(ViewProposal::class, ['record' => $proposal->id])
            ->mountAction('decision')->assertMountedActionModalSee('A revisão 01 está em rascunho');
    }

    public function test_case_response_accepts_only_refusal_while_a_new_draft_is_pending(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $issued = $proposal->currentRevision;
        app(CreateProposalRevision::class)->execute($this->member->user, $proposal, $issued->id, 'Rever o prazo');
        $this->captureCase($case, 'resposta-revisao');
        Livewire::test(CaseProposalDecision::class, ['caseId' => $case->id, 'revisionId' => $issued->id])
            ->assertSet('refusalOnly', true)
            ->fillForm($this->decisionData('rejected'))->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('rejected', $issued->refresh()->status);
        $this->assertSame('draft', $proposal->refresh()->draftRevision->status);
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_case_response_uses_the_issued_pdf_and_refuses_a_stale_form(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $issued = $proposal->currentRevision;
        $form = Livewire::test(CaseProposalDecision::class, ['caseId' => $case->id, 'revisionId' => $issued->id]);
        app(CreateProposalRevision::class)->execute($this->member->user, $proposal, $issued->id, 'Alterar preço');
        $input = $proposal->refresh()->draftData();
        $input['items'][0]['unit_price'] = '200.00';
        $proposal = app(SaveProposalDraft::class)->execute($this->member->user, $input, $proposal, $proposal->fingerprint());
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'resposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('A revisão 01 está em rascunho')->assertSee('A revisão 00 só pode receber uma recusa')
            ->assertDontSee('Aprovada')->assertSee('R$ 3.210,00')->assertDontSee('R$ 3.900,00')
            ->assertSee($issued->pdfFile->identifier)->assertSee('data-decision-editor');
        Livewire::withQueryParams(['revision' => $issued->id])->test(ViewProposal::class, ['record' => $proposal->id])
            ->assertNoRedirect()->assertSet('viewRevisionId', $issued->id)->assertSee($issued->pdfFile->identifier);
        Livewire::withQueryParams(['revision' => $proposal->draftRevision->id])->test(ViewProposal::class, ['record' => $proposal->id])
            ->assertRedirect(ServiceCaseResource::proposalUrl($case, 'visualizar'));
        $form->fillForm($this->decisionData())->call('save')->assertHasErrors(['data.decision'])->assertNoRedirect();
        $this->assertSame(0, ProposalDecision::count());
        $this->assertSame(0, WorkOrder::count());

        $this->issue($proposal);
        $this->travel(1)->minutes();
        $form->call('save')->assertHasErrors(['data.decision'])->assertNoRedirect();
        $this->assertSame(0, ProposalDecision::count());
        $this->assertSame(0, WorkOrder::count());

        $this->approve($proposal->refresh());
        $this->assertSame($proposal->current_revision_id, WorkOrder::sole()->source_proposal_revision_id);
    }

    public function test_case_response_limits_registration_and_consultation_by_profile_and_company(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $params = ['caseId' => $case->id, 'revisionId' => $proposal->current_revision_id];
        $page = fn () => Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'resposta'])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $as = function ($tenant, PermissionKey $permission) {
            $member = TenantMembership::factory()->for($tenant)->create();
            $this->activate($member);
            $this->roleFor($member, $permission);
            $this->actingAs($member->user);
            Filament::setTenant($member->tenant);

            return $member;
        };
        $as($this->member->tenant, PermissionKey::CustomerRequestsView);
        $page()->assertDontSee('data-proposal-response')->assertDontSee('data-issued-proposal')->assertDontSee('R$ 3.210,00');
        Livewire::test(CaseProposalDecision::class, $params)->assertForbidden();
        $as($this->member->tenant, PermissionKey::ProposalsManage);
        $page()->assertSee('Proposta emitida')->assertDontSee('data-decision-editor');
        Livewire::test(CaseProposalDecision::class, $params)->assertForbidden();
        $as($this->member->tenant, PermissionKey::ProposalsRecordDecision);
        $page()->assertSee('data-decision-editor')->assertDontSee('data-proposal-information');
        $this->travel(1)->minutes();
        Livewire::test(CaseProposalDecision::class, $params)
            ->fillForm([...$this->decisionData(), 'reference' => null, 'evidence' => UploadedFile::fake()->createWithContent('pedido.pdf', $this->bytes)])
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $page()->assertSee('Baixar comprovante')->assertDontSee('Ir para ordem de serviço')->assertDontSee('data-decision-editor');
        $this->assertNotNull(ProposalDecision::sole()->evidence_file_id);
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ProposalsRecordDecision, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($foreign->user, ['initial_counter' => 14757, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->activate($foreign->refresh());
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        Livewire::test(CaseProposalDecision::class, $params)->assertNotFound();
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
        $this->get(ServiceCaseResource::requestUrl($case))->assertNotFound();
        $this->get('/app/'.$reader->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta&subaba=informacoes')
            ->assertOk()->assertSee('FM-COM-001')->assertDontSee('data-proposal-editor')
            ->assertSee('data-proposal-preview')->assertDontSee('data-proposal-information')
            ->assertDontSee('Salvar rascunho')->assertDontSee('Gerar proposta');
        $this->activate($reader);
        Filament::setTenant($reader->tenant);
        Livewire::withQueryParams(['aba' => 'atendimento', 'retorno' => 'proposta'])
            ->test(EditProposal::class, ['record' => $case->proposal_id])->assertForbidden();
        Livewire::test(EditProposal::class, ['record' => $case->proposal_id, 'caseItemsOnly' => true])->assertForbidden();
    }

    public function test_case_legacy_pending_price_has_priority_over_delivery_and_preserves_the_saved_amount(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->roleFor($this->member, PermissionKey::ProposalsShare);
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $pending = CaseImpact::commercial($proposal->currentRevision);
        $pending['items'][0]['unit_price'] = '219.00';
        $case->commercial_changes = ['base' => $proposal->current_revision_id, 'data' => $pending];
        $case->save();
        $this->invalid(fn () => $this->approve($proposal), 'decision');
        $this->invalid(fn () => app(ShareProposal::class)->copy($this->member->user, $proposal->id, $proposal->current_revision_id), 'document');
        Livewire::withQueryParams(['aba' => 'itens'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Alterações comerciais pendentes')->assertSee('Preparar revisão da proposta')
            ->callAction('prepareProposal', ['reason' => 'Ajuste de preço'])->assertHasNoActionErrors();
        $this->assertNull($case->refresh()->commercial_changes);
        $this->assertSame('219.00', $proposal->refresh()->draftRevision->items->sole()->unit_price);
        $this->assertSame('165.50', $proposal->currentRevision->items->sole()->unit_price);
    }

    public function test_case_revision_confirmation_keeps_the_return_destination_and_the_issued_price(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $table = Livewire::withQueryParams(['aba' => 'itens', 'retorno' => 'proposta'])
            ->test(EditCaseProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($table->get('data.items'));
        $table->call('openItemDetails', $key)->set("data.items.$key.unit_price", '200,00')->call('saveCaseItem', $key, true)
            ->assertActionMounted('confirmRevision')->assertNoRedirect();
        $this->assertNull($case->refresh()->commercial_changes);
        $table->callMountedAction()->assertHasFormErrors(['reason' => 'required']);
        $this->assertNull($proposal->refresh()->draftRevision);
        $table->fillForm(['reason' => 'Reajuste de preço'])->callMountedAction()->assertHasNoErrors()->assertRedirect(ServiceCaseResource::getUrl('view', [
            'record' => $case, 'aba' => 'proposta', 'subaba' => 'informacoes',
        ]));
        $this->assertNull($case->refresh()->commercial_changes);
        $this->assertSame('200.00', $proposal->refresh()->draftRevision->items->sole()->unit_price);
        $this->assertSame('Reajuste de preço', $proposal->draftRevision->change_reason);
        $this->assertServiceTotals($this->caseServicesPage($case)->html(), '20', 'Total em elaboração', 'R$ 3.900,00', 'R$ 100,00', 'R$ 4.000,00');
        $this->assertSame('165.50', $proposal->refresh()->currentRevision->items->sole()->unit_price);
        $this->assertSame(1, $proposal->draftRevision->revision_no);
        $this->captureCase($case, 'proposta-revisao-preco');
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'visualizar'])
            ->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Proposta em rascunho')->assertSee('Gerar proposta')->assertSee('Ver alterações')
            ->assertDontSee('A proposta precisa de revisão')->assertDontSee('Conferir rascunho');
        $this->invalid(fn () => $this->approve($proposal), 'decision');
        $this->assertSame(0, WorkOrder::count());
        $this->approve($this->issue($proposal));
        $this->assertSame('200.00', WorkOrder::sole()->latestCommercialAcceptance->proposalRevision->items->sole()->unit_price);
    }

    public function test_case_price_revision_in_the_browser_reuses_one_draft(): void
    {
        if (! env('CASE_REVISION_SCREENSHOTS')) {
            $this->markTestSkipped('Habilite as capturas para conferir o formulário no Chrome.');
        }
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $this->captureCase(ServiceCase::sole(), 'itens-preco-revisao');
        $this->assertSame(2, $proposal->revisions()->count());
        $this->assertSame('201.00', $proposal->refresh()->draftRevision->items->sole()->unit_price);
        $this->assertSame('Ajuste comercial', $proposal->draftRevision->change_reason);
        $this->assertSame('165.50', $proposal->currentRevision->items->sole()->unit_price);
    }

    public function test_contact_drawer_requires_revision_before_changing_an_issued_proposal(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->issue($this->proposalFromRequest());
        $case = ServiceCase::sole();
        $contact = $case->customer->contacts()->create(['name' => 'Contato da revisão']);
        $snapshot = $proposal->currentRevision->snapshot;

        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->call('editProposalContact')->assertSee('case-request-drawer')->assertSee('Proposta emitida')
            ->assertDontSee('Editar observações internas do atendimento');
        Livewire::test(EditCaseProposal::class, ['record' => $proposal->id, 'contactDrawer' => true])
            ->assertFormFieldDoesNotExist('notes')->assertFormFieldDoesNotExist('items')
            ->set('data.customer_contact_id', $contact->id)->call('save')
            ->assertActionMounted('confirmRevision')->assertNoRedirect();
        $this->assertNull($case->refresh()->commercial_changes);
        $this->assertSame($snapshot, $proposal->currentRevision->refresh()->snapshot);
    }

    public function test_case_contact_editor_cannot_change_other_blocks_or_reopen_the_request(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $request = CustomerRequest::sole();
        $originalContact = $request->customer_contact_id;
        $customer = $case->customer;
        $contact = $customer->contacts()->create(['name' => 'Novo contato comercial']);
        $return = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'informacoes']);
        $editor = Livewire::withQueryParams(['aba' => 'atendimento', 'retorno' => 'proposta'])
            ->test(EditProposal::class, ['record' => $proposal->id])
            ->assertSee('Salvar e voltar à proposta')->assertDontSee('Válida até')->assertDontSee('Condições de pagamento');
        $editor->set('data.customer_contact_id', $contact->id)
            ->set('data.customer_location_id', $customer->locations()->sole()->id)
            ->set('data.payment_terms', 'Inválido')->set('data.items', [])
            ->call('save')->assertHasNoErrors()->assertRedirect($return);
        $draft = $proposal->refresh()->draftRevision;
        $this->assertSame($contact->id, $draft->customer_contact_id);
        $this->assertSame('30 dias', $draft->payment_terms);
        $this->assertCount(1, $draft->items);
        $this->assertSame($originalContact, $request->refresh()->customer_contact_id);
        Livewire::test(EditProposal::class, ['record' => $proposal->id, 'proposalCaseId' => $case->id])
            ->set('data.customer_contact_id', null)->set('data.items', [])->set('data.payment_terms', '10 dias')
            ->call('save')->assertHasNoErrors();
        $draft = $proposal->refresh()->draftRevision;
        $this->assertSame($contact->id, $draft->customer_contact_id);
        $this->assertSame('10 dias', $draft->payment_terms);
        $this->assertCount(1, $draft->items);
        $this->get($return)->assertOk()->assertDontSee('Novo contato comercial')->assertDontSee('Local fictício');
        $this->get(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'atendimento']))
            ->assertOk()->assertSee('Novo contato comercial')->assertSee('Local fictício');
    }

    public function test_case_imported_rows_can_be_completed_individually_and_return_from_the_drawer(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $requests = app(ManageCustomerRequests::class);
        $customer = Customer::findOrFail($this->data['customer_id']);
        $request = $requests->save($actor, [
            'customer_id' => $customer->id,
            'customer_contact_id' => $customer->contacts()->create(['name' => 'Solicitante de teste'])->id,
            'items' => [['description' => 'Primeiro', 'quantity' => 1], ['description' => 'Segundo', 'quantity' => 1]],
        ]);
        $requests->submit($actor, $request, $request->version);
        $case = ServiceCase::sole();
        $proposal = app(ConvertCustomerRequest::class)->start($actor, $case);
        $table = Livewire::withQueryParams(['aba' => 'itens', 'retorno' => 'proposta'])
            ->test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $first = array_key_first($table->get('data.items'));
        $complete = function ($key, $quantity, $return) use ($table) {
            return $table->call('openItemDetails', $key)
                ->set("data.items.$key.quantity", $quantity)
                ->set("data.items.$key.kind", 'type')
                ->set("data.items.$key.asset_type_id", $this->data['items'][0]['asset_type_id'])
                ->set("data.items.$key.unit_price", '50.00')->call('saveCaseItem', $key, $return)
                ->assertHasNoErrors();
        };
        $complete($first, '1', false)->assertNoRedirect();
        $draft = $proposal->refresh()->draftRevision;
        $this->assertFalse($draft->items->first()->needs_completion);
        $this->assertTrue($draft->items->last()->needs_completion);
        $this->assertSame('1.000', $draft->items->last()->quantity);
        $this->invalid(fn () => $this->issue($proposal), 'revision');
        $second = array_key_last($table->get('data.items'));
        $complete($second, '3', true)->assertRedirect(ServiceCaseResource::getUrl('view', [
            'record' => $case, 'aba' => 'proposta', 'subaba' => 'informacoes',
        ]));
        $draft = $proposal->refresh()->draftRevision;
        $this->assertFalse($draft->hasIncompleteItems());
        $this->assertSame('200.00', $draft->grand_total);
        $this->assertSame('1.000', $request->refresh()->items->last()->quantity);
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_case_proposal_has_links_to_each_authorized_editor(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['customer_contact_id'] = Customer::findOrFail($this->data['customer_id'])->contacts()->create(['name' => 'Ricardo de teste'])->id;
        $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $response = $this->get(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta']))
            ->assertOk()->assertSee('data-proposal-information')->assertSee('data-proposal-preview')->assertSee('data-proposal-view="informacoes"', false)
            ->assertSee('aba=itens&amp;retorno=proposta', false)
            ->assertSee('aba=atendimento&amp;retorno=proposta', false)
            ->assertDontSee('Editar atendimento')->assertDontSee('Dados do atendimento')->assertDontSee('Ricardo de teste');
        $dom = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame('Proposta em rascunho', trim($dom->querySelector('h1 .fi-badge.fi-color-warning')->textContent));
        $this->assertSame('Cliente: Cliente fictício CT-03', trim($dom->querySelector('.fi-header-subheading')->textContent));
        $this->assertNotNull($dom->querySelector('.case-areas [data-proposal-destination="atendimento"] a'));
        $this->assertNull($dom->querySelector('[data-proposal-editor] [data-proposal-destination="atendimento"]'));
        $this->get(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'atendimento', 'retorno' => 'proposta']))
            ->assertOk()->assertSee('Informações do atendimento')->assertSee('Ricardo de teste')->assertSee('aba=atendimento&amp;retorno=proposta#case-contact', false);
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant->refresh());
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertOk()->assertSee('#case-contact')->assertDontSee('Editar observações internas do atendimento')
            ->call('editProposalContact')
            ->assertOk()->assertSet('editingRequest', true)
            ->assertSee('case-request-drawer')->assertSee('Salvar alterações');
        $this->captureCase($case, 'proposta-retorno');
    }

    public function test_case_proposal_shows_read_only_details_and_saves_terms_before_leaving(): void
    {
        unset($this->data['general_conditions']);
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        Service::findOrFail($this->data['items'][0]['service_id'])->update(['default_classification' => 'accredited']);
        $this->data['items'][] = $this->data['items'][0];
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['conditions' => 'Texto geral inicial']]);
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $reviewer = $this->member->user->name;
        $this->captureCase($case, 'itens-equipamentos');
        $params = ['record' => $proposal->id, 'proposalCaseId' => $case->id];
        $form = Livewire::test(EditProposal::class, $params)
            ->assertDontSee('Dados do atendimento')->assertDontSeeHtml('>Cliente fictício CT-03<')
            ->assertSee('Dados da proposta')->assertSee('Data da proposta')->assertSee('Válida até')
            ->assertDontSee('Editar dados do atendimento')->assertSee('Editar serviços')->assertSee('data-proposal-items aria-label="Serviços da proposta"', false)
            ->assertDontSee('Referência do pedido ou solicitação')
            ->assertSee('Como preencher as instruções de faturamento')
            ->assertSee('Como preencher outras condições comerciais')
            ->assertSeeInOrder(['id="case-proposal-data"', 'Data da proposta', 'Válida até', 'Analisado criticamente por', 'id="case-terms"', 'Prazo de entrega', 'Condições de pagamento', 'data-proposal-items', 'data-case-items-totals', 'id="case-scope"', 'id="case-general"', 'Responsabilidades das partes', 'Condições comerciais adicionais', 'Ordem de compra do cliente', 'Transporte/frete', 'Instruções de faturamento', 'Outras condições comerciais', 'id="case-notes"'], false)
            ->assertSee('data-proposal-readiness')->assertDontSee('case-items-table')
            ->assertDontSee('Condições adicionais')
            ->assertSeeInOrder(['Condições técnicas para realização dos serviços', 'Condições gerais'])
            ->assertSee('Analisado criticamente por')->assertSet('data.reviewer_name', $reviewer)
            ->assertSet('data.general_conditions', 'Texto geral inicial')
            ->assertSee('R$ 6.420,00')
            ->assertDontSee('Adicionar serviço')->assertDontSee('Editar item 01')->assertDontSee('saveCaseItem(')
            ->assertDontSee('id="case-item-drawer"', false);
        $items = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'itens', 'retorno' => 'proposta']);
        $form->set('data.reviewer_name', 'Lúcia <Exemplo>')
            ->set('data.purchase_order_reference', 'OC-2026-15')
            ->set('data.delivery_terms', 'Até quatro dias úteis')
            ->set('data.freight_terms', 'Retirada agendada')
            ->set('data.billing_instructions', 'Emitir nota por unidade')
            ->set('data.commercial_conditions', 'Desconto no pagamento antecipado')
            ->set('data.general_conditions', 'Somente neste atendimento')
            ->set('data.payment_terms', 'À vista')->call('saveAndContinue', 'itens')
            ->assertHasNoErrors()->assertRedirect($items);
        $this->assertSame('À vista', $proposal->refresh()->draftRevision->payment_terms);
        $this->assertSame('Somente neste atendimento', $proposal->draftRevision->general_conditions);
        $this->assertSame('Texto geral inicial', TenantSetting::proposalDefaults()['general_conditions']);
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'visualizar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Somente neste atendimento')->assertDontSee('Texto geral inicial')
            ->assertDontSee('Este texto será exibido na proposta enviada ao cliente.')
            ->assertSeeInOrder(['OC-2026-15', 'Condições comerciais', 'Até quatro dias úteis', 'Retirada agendada', 'À vista', 'Emitir nota por unidade', 'Desconto no pagamento antecipado'])
            ->assertSee('Lúcia <Exemplo>')->assertDontSee('Lúcia <Exemplo>', false);
        Livewire::test(EditProposal::class, $params)->assertSet('data.reviewer_name', 'Lúcia <Exemplo>')
            ->set('data.reviewer_name', '')->call('save')->assertHasNoErrors();
        Livewire::test(EditProposal::class, $params)->assertSet('data.reviewer_name', null);
        $this->assertCount(2, $proposal->draftRevision->items);
        $this->assertSame('6420.00', $proposal->draftRevision->grand_total);
        Livewire::test(EditProposal::class, $params)->call('saveAndContinue', 'https://example.test')->assertForbidden();
        Livewire::test(EditProposal::class, $params)->set('data.payment_terms', str_repeat('x', 10001))
            ->call('saveAndContinue', 'atendimento')->assertHasErrors(['data.payment_terms'])->assertNoRedirect();
        $this->assertSame('À vista', $proposal->refresh()->draftRevision->payment_terms);
        Livewire::test(EditProposal::class, $params)->set('data.payment_terms', '15 dias')
            ->call('saveAndContinue', 'atendimento')->assertHasNoErrors()
            ->assertRedirect(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'atendimento', 'retorno' => 'proposta']));
    }

    public function test_case_proposal_item_changes_are_saved_in_the_equipment_tab_only(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['items'][] = $this->data['items'][0];
        $proposal = $this->proposalFromRequest();
        $form = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $one = array_key_first($form->get('data.items'));
        $form->call('openItemDetails', $one)->assertDispatched('open-modal', id: 'case-item-drawer')
            ->assertSeeInOrder(['Por tipo', 'Equipamento do cliente', 'Tipo de equipamento'])
            ->assertSee('Salvar item')->assertSee('Desconto do item')
            ->set("data.items.$one.notes", 'Descartar alteração')
            ->call('cancelItemDetails')->assertActionMounted('discardItemDetails')->callMountedAction()
            ->call('openItemDetails', $one)->assertSet("data.items.$one.notes", null)
            ->set("data.items.$one.quantity", '2')->set("data.items.$one.unit_price", '125,50')
            ->set("data.items.$one.technical_instructions", 'Conferir a escala')
            ->set("data.items.$one.notes", 'Entrega combinada')
            ->set("data.items.$one.discount", '1,50')->call('saveCaseItem', $one)
            ->assertHasNoErrors()->assertSet('originalItem', null)->assertSee('R$ 249,50');
        $this->assertSame('3459.50', $proposal->refresh()->draftRevision->grand_total);
        $this->assertServiceTotals($form->html(), '22', 'Total em elaboração', 'R$ 3.459,50', 'R$ 101,50', 'R$ 3.561,00');
        $two = array_key_last($form->get('data.items'));
        $form->callAction('removeCaseItem', arguments: ['key' => $two])->assertHasNoErrors();
        $draft = $proposal->refresh()->draftRevision;
        $this->assertSame('30 dias', $draft->payment_terms);
        $this->assertSame('249.50', $draft->grand_total);
        $this->assertServiceTotals($form->html(), '2', 'Total em elaboração', 'R$ 249,50', 'R$ 1,50', 'R$ 251,00');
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
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['technical_scope' => 'Preparar a bancada', 'conditions' => 'Agendar o serviço']]);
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
                'quantity' => '2', 'notes' => 'Faixa especial',
            ]],
        ]);
        $case = ServiceCase::sole();
        $this->assertDenied(fn () => app(ConvertCustomerRequest::class)->start($actor, $case));
        $request = $manage->submit($actor, $draft, $draft->version);
        $this->assertServiceTotals($this->caseServicesPage($case)->assertSee('Sugerido')->html(), '2', 'Total estimado', 'R$ 151,00');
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
        $this->assertNull($revision->notes);
        $this->assertSame('Preparar a bancada', $revision->technical_scope);
        $this->assertSame('Agendar o serviço', $revision->general_conditions);
        $this->assertSame($actor->name, $revision->reviewer_name);
        $this->assertSame($line['service_id'], $item->service_id);
        $this->assertSame($line['asset_type_id'], $item->asset_type_id);
        $this->assertSame('laboratory', $item->planned_mode);
        $this->assertSame('Faixa especial', $item->technical_instructions);
        $this->assertSame('75.50', $item->unit_price);
        $this->assertSame('151.00', $revision->grand_total);
        $this->assertFalse($item->needs_completion);
        $this->assertSame($original, $request->refresh()->draftData(true));
        $this->assertSame('completed', $request->status->value);
        $this->assertSame(0, DocumentNumber::count());
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->assertActionHidden('startProposal')
            ->assertSee('Proposta em elaboração')->assertDontSee('Aguardando proposta');
    }

    public function test_case_proposal_keeps_internal_request_notes_out_of_the_editor_state_preview_and_pdf(): void
    {
        app()->forgetInstance(PdfRenderer::class);
        $this->requireAcceptance();
        $this->enableCases();
        $member = $this->member;
        Filament::setTenant($member->tenant->refresh());
        $request = $this->draftRequestWithDeadline();
        app(ManageCustomerRequests::class)->submit($member->user, $request, $request->version);
        $proposal = app(ConvertCustomerRequest::class)->execute($member->user, $request->id, $this->data);
        $case = ServiceCase::sole();
        // Simulate the copy made by the original conversion before reopening the draft.
        $proposal->draftRevision->update(['notes' => $request->notes]);
        $params = ['record' => $proposal->id, 'proposalCaseId' => $case->id];
        $preview = fn () => Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'visualizar'])
            ->test(ViewServiceCase::class, ['record' => $case->id])->assertSee('FM-COM-001')->assertDontSee($request->notes);
        $preview();
        $this->captureCase($case, 'proposta-observacoes');
        $editor = Livewire::test(EditProposal::class, $params)
            ->assertSee('Observações internas do atendimento')->assertSee($request->notes)
            ->assertSee('Observações da proposta')->assertSet('data.notes', null);
        $this->assertStringNotContainsString($request->notes, json_encode($editor->snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $editor->set('data.notes', $request->notes)->call('saveAndPreview')->assertHasErrors(['data.notes'])
            ->assertNoRedirect()->assertSet('data.notes', $request->notes);
        $public = 'Agende a entrega com antecedência.';
        $editor->set('data.notes', $public)->call('saveAndPreview')->assertHasNoErrors()->assertRedirect();
        $this->assertSame($request->notes, $request->fresh()->notes);
        $preview()->assertSee($public);

        $context = app(TenantContext::class);
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Empresa de teste', 'password');
        $this->activate($member->refresh());
        Filament::setTenant($member->tenant);
        Livewire::test(EditProposal::class, $params)->assertSee($request->notes)->assertSet('data.notes', $public);
        $profile = $this->roleWith([PermissionKey::ProposalsManage]);
        app(SwitchActingMode::class)->execute($member->user, $profile->id, $context->modeStamp());
        Livewire::test(EditProposal::class, $params)->assertDontSee('Observações internas do atendimento')
            ->assertDontSee($request->notes)->assertSet('data.notes', $public);
        $issued = $this->issue($proposal->refresh())->currentRevision;
        $this->assertSame($public, $issued->snapshot['terms']['notes']);
        Livewire::test(EditCaseProposal::class, $params)->assertDontSee($request->notes)->assertSet('data.notes', $public);
        app(SwitchActingMode::class)->execute($member->user, null, $context->modeStamp());
        Livewire::test(EditCaseProposal::class, $params)->assertSee($request->notes)->assertSet('data.notes', $public);
        if ($tool = (new ExecutableFinder)->find('pdftotext')) {
            $pdf = Storage::disk('private')->get($issued->pdfFile->storage_key);
            $text = Str::squish((new Process([$tool, '-', '-'], input: $pdf))->mustRun()->getOutput());
            $this->assertStringContainsString($public, $text);
            $this->assertStringNotContainsString($request->notes, $text);
        }
    }

    public function test_case_start_proposal_uses_the_salespersons_name_even_when_another_user_took_the_request(): void
    {
        $this->enableCases();
        $request = $this->submittedRequest();
        $sales = TenantMembership::factory()->for($this->member->tenant->refresh())->create();
        $this->activate($sales);
        $this->roleFor($sales, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage);
        $proposal = app(ConvertCustomerRequest::class)->start($sales->user, ServiceCase::sole());
        $this->assertSame($this->member->id, $request->created_by_membership_id);
        $this->assertSame($sales->user->name, $proposal->draftRevision->reviewer_name);
        $this->assertSame($sales->id, $proposal->draftRevision->created_by_membership_id);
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
        $this->assertServiceTotals($this->caseServicesPage($case)->html(), '1', 'Total em elaboração', 'A definir');
        $this->invalid(fn () => $this->issue($proposal), 'revision');
        $this->invalid(fn () => app(IssueProposalRevision::class)->preview($this->member->user, $proposal, $draft->id), 'revision');
        $this->assertSame(0, DocumentNumber::count());
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertRedirect($preview);
        Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Total em elaboração</dt><dd>A definir', false)->assertDontSee('Total em elaboração</dt><dd>R$ 0,00', false);
        $this->get($editor)->assertOk()->assertSee('Proposta em elaboração')->assertSee('data-proposal-editor')->assertSee('Salvar rascunho');
        $this->get($preview)->assertOk()->assertSee('Solicitação de teste')->assertSee('Complete os itens importados')->assertDontSee('Prévia PDF');
        $this->get(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'documentos']))
            ->assertOk()->assertDontSee('Prévia PDF');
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
        $this->assertServiceTotals($form->html(), '1 serviço', 'Total em elaboração', 'A definir');
        $form->assertSee('Solicitação de teste')->set('data.payment_terms', 'Pagamento na entrega')
            ->call('saveAndContinue', 'itens')->assertHasNoErrors()->assertRedirect();
        $this->assertTrue($proposal->refresh()->draftRevision->items->sole()->needs_completion);
        $this->assertSame('Pagamento na entrega', $proposal->draftRevision->payment_terms);
        $this->invalid(fn () => $this->issue($proposal), 'revision');
        $table = Livewire::withQueryParams(['aba' => 'itens', 'retorno' => 'proposta'])
            ->test(EditProposal::class, ['record' => $proposal->id, 'caseItemsOnly' => true]);
        $key = array_key_first($table->get('data.items'));
        $table->call('openItemDetails', $key)->assertSee('Salvar e voltar à proposta')
            ->assertDontSee('Consultar item da solicitação')
            ->assertSet("data.items.$key.source_request_item_id", $request->items->sole()->id)
            ->assertSet("data.items.$key.kind", 'none')
            ->set("data.items.$key.kind", 'type')
            ->set("data.items.$key.asset_type_id", $this->data['items'][0]['asset_type_id'])
            ->assertSet("data.items.$key.service_id", $this->data['items'][0]['service_id'])
            ->set("data.items.$key.unit_price", '50.00')->call('saveCaseItem', $key, true)
            ->assertHasNoErrors()->assertRedirect(ServiceCaseResource::getUrl('view', [
                'record' => $case, 'aba' => 'proposta', 'subaba' => 'informacoes',
            ]));
        $form = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'proposalCaseId' => $case->id])
            ->assertSee('R$ 50,00')->assertSet('data.payment_terms', 'Pagamento na entrega');
        $form->set('data.valid_until', $this->data['valid_until'])
            ->set('data.delivery_terms', 'Cinco dias')
            ->set('data.technical_scope', 'Calibração')->set('data.general_conditions', 'Agendar a entrega.')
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
        Livewire::test(EditCaseProposal::class, $params)->set('data.reviewer_name', 'Ana Martins')->set('data.payment_terms', '45 dias')
            ->call('saveAndPreview')->assertActionMounted('confirmRevision')->fillForm(['reason' => 'Ajuste comercial'])->callMountedAction()
            ->assertHasNoErrors()->assertRedirect($preview);
        $this->assertSame('30 dias', $revision->refresh()->payment_terms);
        $this->assertNull($case->refresh()->commercial_changes);
        $this->assertSame('45 dias', $proposal->refresh()->draftRevision->payment_terms);
        $this->assertSame('Ana Martins', $proposal->refresh()->draftRevision->reviewer_name);
        $this->assertNotSame('Ana Martins', $revision->refresh()->snapshot['terms']['reviewer_name']);
    }

    public function test_case_conditions_are_required_for_issue_and_restored_from_the_active_company_without_saving(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $params = ['record' => $proposal->id, 'proposalCaseId' => $case->id];
        $preview = ['aba' => 'proposta', 'subaba' => 'visualizar'];
        Livewire::test(EditProposal::class, $params)
            ->assertSee('/settings/proposal-defaults')->assertDontSee('Inserir padrão no cursor')->assertSee('Restaurar padrão')
            ->set('data.technical_scope', " \n ")->set('data.general_conditions', '')
            ->call('saveAndPreview')->assertHasNoErrors()->assertRedirect();
        $proposal->refresh();
        $this->invalid(fn () => $this->issue($proposal), 'technical_scope');
        $this->invalid(fn () => $this->issue($proposal), 'general_conditions');
        $this->assertSame(0, DocumentNumber::count());
        Livewire::withQueryParams($preview)->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('FM-COM-001')->assertSee('“Condições técnicas para realização dos serviços” e “Condições gerais”')
            ->assertActionDisabled('issue');

        $technical = TestAction::make('restore_technical_scope')->schemaComponent('technical_scope');
        $restore = TestAction::make('restore_general_conditions')->schemaComponent('general_conditions');
        Livewire::test(EditProposal::class, $params)
            ->set('data.technical_scope', 'Texto em edição')
            ->set('data.general_conditions', 'Manter este texto')
            ->mountAction($restore)->assertNotified('Texto padrão não cadastrado')
            ->assertSet('data.general_conditions', 'Manter este texto')
            ->mountAction($technical)->assertNotified('Texto padrão não cadastrado')
            ->assertSet('data.technical_scope', 'Texto em edição');
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['technical_scope' => 'Técnica atual', 'conditions' => 'Geral atual']]);
        $this->captureCase($case, 'proposta-padroes');
        $form = Livewire::test(EditProposal::class, $params)
            ->set('data.technical_scope', 'Texto em edição')->set('data.general_conditions', 'Condição individual')
            ->callAction($technical)->assertSet('data.technical_scope', 'Técnica atual')
            ->mountAction($restore)->assertMountedActionModalSee(['substituirá todo o conteúdo', 'Substituir texto'])
            ->assertSet('data.general_conditions', 'Condição individual')->callMountedAction()
            ->assertSet('data.general_conditions', 'Geral atual')->assertSet('data.technical_scope', 'Técnica atual');
        $this->assertNull($proposal->refresh()->draftRevision->general_conditions);
        $form->call('saveAndPreview')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('Geral atual', $proposal->refresh()->draftRevision->general_conditions);
        Livewire::withQueryParams($preview)->test(ViewServiceCase::class, ['record' => $case->id])->assertActionEnabled('issue');
    }

    public function test_case_proposal_summary_limits_visible_rows_and_points_to_invalid_terms(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $today = now($this->member->tenant->timezone);
        $this->data['items'] = array_fill(0, 5, $this->data['items'][0]);
        $this->data['payment_terms'] = null;
        $this->data['delivery_terms'] = null;
        $this->data['issue_date'] = $today->copy()->subDays(2)->toDateString();
        $this->data['valid_until'] = $today->copy()->subDay()->toDateString();
        $proposal = app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $case = ServiceCase::sole();
        $editor = Livewire::test(EditProposal::class, ['record' => $proposal->id, 'proposalCaseId' => $case->id])
            ->assertSee('Ver todos os 5 itens')->assertSee('R$ 16.050,00');
        $dom = HTMLDocument::createFromString($editor->html(), LIBXML_NOERROR, 'UTF-8');
        $this->assertCount(3, $dom->querySelectorAll('[data-proposal-items] tbody tr'));
        $this->assertServiceTotals($editor->html(), '100 serviços', 'Total em elaboração', 'R$ 16.050,00', 'R$ 500,00', 'R$ 16.550,00');
        $this->assertNull($dom->querySelector('.send-proposal-totals'));
        $this->assertCount(1, $dom->querySelectorAll('[data-proposal-readiness] button[type="submit"]'));
        $this->assertSame('Conferir proposta', trim($dom->querySelector('[data-proposal-readiness] a[data-proposal-preview]')->textContent));
        $preview = fn () => Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'visualizar'])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $preview()->assertActionDisabled('issue')->assertSee('#form.payment_terms')->assertSee('#form.delivery_terms')
            ->assertSee('#form.valid_until')->assertDontSee('#form.issue_date');
        $editor->set('data.issue_date', $today->copy()->addDay()->toDateString())
            ->set('data.valid_until', $today->copy()->addDays(2)->toDateString())
            ->set('data.payment_terms', 'À vista')->set('data.delivery_terms', 'Imediata')
            ->call('saveAndPreview')->assertHasNoErrors();
        $preview()->assertActionDisabled('issue')->assertSee('#form.issue_date')
            ->assertDontSee('#form.valid_until')->assertDontSee('#form.payment_terms')->assertDontSee('#form.delivery_terms');
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_case_proposal_requires_valid_until_only_for_issuance(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $proposal = $this->proposalFromRequest();
        $case = ServiceCase::sole();
        $params = ['record' => $proposal->id, 'proposalCaseId' => $case->id];
        $preview = ['aba' => 'proposta', 'subaba' => 'visualizar'];
        $warning = 'preencha “Válida até” em Proposta → Informações';

        Livewire::test(EditProposal::class, $params)->assertSee('Obrigatória para gerar a proposta.')
            ->set('data.valid_until', null)->call('saveAndPreview')->assertHasNoErrors()
            ->assertRedirect(ServiceCaseResource::getUrl('view', ['record' => $case] + $preview));
        $draft = $proposal->refresh()->draftRevision;
        $this->assertNull($draft->valid_until);
        Livewire::withQueryParams(['aba' => 'fluxo'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee($warning)->assertDontSee('data-proposal-preview');
        Livewire::withQueryParams($preview)->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('FM-COM-001')->assertSee($warning)->assertActionDisabled('issue');
        Livewire::withQueryParams(['aba' => 'documentos'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Prévia PDF')->assertSee(route('proposals.document', [
                'tenant' => $this->member->tenant->slug, 'proposal' => $proposal->id, 'revision' => $draft->id,
            ]));
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])
            ->assertRedirect(ServiceCaseResource::getUrl('view', ['record' => $case] + $preview));
        $this->assertSame($this->bytes, app(IssueProposalRevision::class)->preview($this->member->user, $proposal, $draft->id));
        $this->invalid(fn () => $this->issue($proposal), 'valid_until');
        $this->assertSame(0, DocumentNumber::count());

        Livewire::test(EditProposal::class, $params)->set('data.valid_until', $this->data['valid_until'])
            ->call('saveAndPreview')->assertHasNoErrors();
        Livewire::withQueryParams($preview)->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertDontSee($warning)->assertActionEnabled('issue')->callAction('issue')->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame('awaiting_approval', $proposal->refresh()->currentRevision->status);
    }

    public function test_case_proposal_sheet_shows_saved_terms_and_issues_the_existing_draft(): void
    {
        unset($this->data['general_conditions']);
        $this->requireAcceptance();
        $this->enableCases();
        $actor = $this->member->user;
        app(UpdateCompanySettings::class)->execute($actor, [
            'legal_name' => 'LABORATÓRIO DE METROLOGIA E ENSAIOS LTDA', 'state_registration' => '001.234.567', 'timezone' => $this->member->tenant->timezone,
            'phone' => '(27) 3333-4444', 'tax_id' => '12345678000195', 'email' => 'contato@example.test',
            'address' => ['street' => 'Rua de Demonstração', 'number' => '100', 'city' => 'Vitória', 'state' => 'ES', 'postal_code' => '29000-000'],
        ]);
        app(UpdateProposalDefaults::class)->execute($actor, [
            'technical_scope' => null, 'general_conditions' => '1) A necessidade de manutenção será comunicada ao cliente antes da execução.
2) Os pontos de calibração devem ser informados na aprovação.',
        ]);
        app(PrivateFiles::class)->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->createWithContent('logo.png', file_get_contents(base_path('tests/Fixtures/documents/logo.png'))));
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
        $editor = Livewire::withQueryParams(['aba' => 'proposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Salvar rascunho')->assertSee('data-proposal-items')->assertDontSee('case-items-table')->assertDontSee('FM-COM-001')
            ->assertSee('Conferir proposta')->assertSee('subaba=visualizar')->assertActionHidden('issue');
        $this->assertServiceTotals($editor->html(), '2 serviços', 'Total em elaboração', 'R$ 120,00');
        $page = Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'visualizar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('PROPOSTA Nº 14757')->assertSee('data-proposal-view="visualizar"', false)->assertDontSee('Ampliar')->assertSee('Gerar proposta')->assertSee('R$ 120,00')
            ->assertSee('Insc. Estadual: 001.234.567')->assertSee('Contato de demonstração')->assertSee('comercial@example.test')
            ->assertSee('Não acreditado')->assertSee('OC-123')->assertSee('Frete FOB')
            ->assertSee('data:image/png;base64,', false)->assertSee('A necessidade de manutenção')
            ->assertDontSee('Prévia PDF')->assertDontSee('Visualizar PDF');
        $this->assertSame(0, DocumentNumber::count());
        $page->callAction('issue')->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame('awaiting_approval', $proposal->refresh()->currentRevision->status);
        $this->assertSame(1, DocumentNumber::count());
        Livewire::withQueryParams(['aba' => 'proposta'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertDontSee('Gerar proposta')->assertSee('data-proposal-view="visualizar"', false)->assertSee('R$ 120,00')->assertSee('FM-COM-001');
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'informacoes'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee('Salvar alterações')->assertSee('data-proposal-items')->assertDontSee('case-items-table')->assertDontSee('FM-COM-001');
    }

    public function test_case_proposal_sheet_removes_spare_rows_before_moving_authorization(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $this->data['items'][] = $this->data['items'][0];
        $this->data['technical_scope'] = str_repeat("Condição técnica.\n", 16).'Fim do escopo';
        app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $case = ServiceCase::sole();
        $this->captureCase($case, 'proposta-compacta');
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta&subaba=visualizar')
            ->assertOk()->assertSee('Fim do escopo')->assertSee('Autorização do cliente para execução do serviço');
        $this->activate($this->member);
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_case_proposal_sheet_paginates_without_generating_a_document(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        $line = $this->data['items'][0];
        $this->data['items'] = array_map(fn ($i) => ['description' => 'Calibração do item '.$i] + $line, range(1, 30));
        app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $case = ServiceCase::sole();
        $this->captureCase($case, 'proposta-longa');
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=proposta&subaba=visualizar')
            ->assertOk()->assertDontSee('Insc. Estadual')->assertSee('Calibração do item 30')->assertSee('Desconto: R$ 100,00')->assertSee('R$ 96.300,00');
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
        $this->data['reviewer_name'] = str_repeat('A', 255);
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
        unset($this->data['general_conditions']);
        $this->requireAcceptance();
        $this->enableCases();
        $this->member->tenant->refresh();
        Filament::setTenant($this->member->tenant);
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['technical_scope' => 'Bancada', 'conditions' => 'Agendamento']]);
        Livewire::test(CreateProposal::class)->assertStatus(200)
            ->assertSet('data.reviewer_name', $this->member->user->name)
            ->assertSet('data.technical_scope', 'Bancada')->assertSet('data.general_conditions', 'Agendamento');
        $proposal = app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
        $this->assertSame($this->data['technical_scope'], $proposal->draftRevision->technical_scope);
        $this->assertSame('Agendamento', $proposal->draftRevision->general_conditions);
        $case = ServiceCase::sole();
        $equipment = $this->equipment('DIRETA-01');
        app(IdentifyCaseEquipment::class)->execute($this->member->user, $case, [$equipment->id]);
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'recebimento')
            ->assertSee('Iniciar recebimento')->assertSee('DIRETA-01')->assertSee('Não recebido');
        Livewire::test(CaseCustody::class, ['caseId' => $case->id])->assertTableActionDoesNotExist('receiveAsset');
        $this->assertNull($case->fresh()->customer_request_id);
        app(StartCaseReceipt::class)->execute($this->member->user, $case->id);
        Livewire::test(CaseCustody::class, ['caseId' => $case->id])->assertTableActionVisible('receiveAsset', $equipment);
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
        $this->assertFalse($actor->can('create', WorkOrder::class));
        Filament::setTenant($this->member->tenant->refresh());
        Livewire::test(CaseCustody::class, ['caseId' => $case->id])->assertCountTableRecords(1)
            ->assertSee('RBC-TESTE')->assertSee('Não recebido')->assertTableActionVisible('receiveAsset', $asset);
        $input = ['customer_id' => $case->customer_id] + $proposal->currentRevision->formData();
        $input['items'][0]['unit_price'] = '231.99';
        $this->approve($proposal);
        $this->confirmCommercial($case->refresh(), $input);
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $this->assertSame('231.99', $proposal->refresh()->draftRevision->items->sole()->unit_price);
        $this->assertSame('165.50', $order->latestCommercialAcceptance->proposalRevision->items->sole()->unit_price);
        $this->get('/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id)
            ->assertOk()->assertSee('aba=os')->assertDontSee('Ver OS em rascunho')->assertSee('aba=proposta')->assertDontSee('Ver proposta');
        $this->get('/app/'.$this->member->tenant->slug.'/work-orders/'.$order->id.'/edit')
            ->assertRedirect(ServiceCaseResource::orderUrl($case, 'informacoes'));
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $html = view(PdfRenderer::ORDER_TEMPLATE, ['snapshot' => $order->releasedRevision->snapshot])->render();
        $this->assertStringNotContainsString('Insc. Estadual', $html);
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
        $service->documentDefaults()->create(['classification' => 'non_accredited', 'document_kind' => 'certificate', 'generation_mode' => 'imported']);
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $this->assertSame(2, $order->custodyEvents()->count());
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        app(PdfRenderer::class)->shouldReceive('renderOrder')->andReturn($this->bytes);
        $this->travel(5)->minutes();
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $line = $order->releasedRevision->items->sole();
        $this->assertSame('non_accredited', $line->classification_hint);
        $case = ServiceCase::sole();
        Filament::bootCurrentPanel();
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'fluxo');
        $flow()->assertSee('Aguardando execução')->assertSee('Iniciar execução')->assertSee('Movimentações (2)')->assertDontSee('Certificados publicados');
        $this->travel(30)->minutes();
        foreach ($assets as $index => $asset) {
            $item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                'mode' => 'laboratory', 'location_kind' => 'own_laboratory', 'service_id' => $service->id, 'quantity' => '1', 'status' => 'performed', 'classification' => 'non_accredited',
                'performed_on' => now($this->member->tenant->timezone)->toDateString(), 'asset_id' => $asset->id, 'technical' => ['results' => 'Valor fictício'],
            ]);
            $this->assertSame($asset->id, $item->asset_id);
            $this->assertSame($line->id, $item->planned_item_id);
            if ($index === 0) {
                $flow()->assertSee('Em execução')->assertSee('Continuar execução')->assertSee('aba=execucao')->assertSee('Não iniciado')->assertSee('Certificados publicados')->assertDontSee('Serviços concluídos');
                $this->travel(20)->minutes();
                $this->captureCase($case, 'fluxo-execucao');
                Livewire::withQueryParams(['aba' => 'atendimento'])->test(ViewServiceCase::class, ['record' => $case->id])
                    ->assertSeeInOrder(['Quantidade total de serviços', '2', 'Serviços executados', '1 de 2', 'Certificados publicados', '0 de 1', 'Equipamentos a devolver', '2'])
                    ->assertDontSee('Movimentações (2)')->assertDontSee('Anexos da solicitação');
                $this->captureCase($case, 'resumo-execucao');
            }
        }
        $this->assertSame(2, $line->executionItems()->count());
        $this->captureCase($case, 'recebimento');
        $this->captureCase($case, 'certificados');
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'certificados')
            ->assertSee('PAQ-01')->assertSee('PAQ-02')->assertSee('A elaborar (2)');
        $flow()->assertSee('Serviços concluídos')->assertSee('Documentação pendente')->assertSee('Regularizar documentação')->assertSee('Ver certificados')->assertSee('Equipamentos a devolver · 2');
        $this->movement($order, $assets[0], AssetCustodyEventType::Returned, now($this->member->tenant->timezone)->format('Y-m-d H:i:s'));
        $flow()->assertSee('Equipamentos a devolver · 1')->assertSee('Movimentações (3)');
        Livewire::test(ViewServiceCase::class, ['record' => $case->id])->set('tab', 'recebimento')->assertSee('PAQ-01')->assertSee('PAQ-02');
    }

    public function test_case_list_shows_the_visible_stages_and_pending_tasks_and_keeps_filters(): void
    {
        $this->requireAcceptance();
        $this->enableCases();
        Filament::setTenant($this->member->tenant->refresh());
        $actor = $this->member->user;
        $customer = fn (string $name) => app(ManageCustomers::class)->save($actor, null, [
            'person_type' => 'company', 'legal_name' => $name,
        ])->id;
        $proposal = fn (string $name) => $this->proposalFromRequest(array_replace($this->data, [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer($name),
        ]));
        $this->draftRequestWithDeadline();
        $this->approve($this->issue($proposal('Maré Alta Transportes')));
        $order = app(StartWorkOrderPlanning::class)->execute($actor, WorkOrder::sole());
        app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $this->submittedRequest($customer('Porto Claro Logística'));
        $this->issue($proposal('Estaleiro Costa Sul'));
        $draft = $proposal('Brisa Naval Engenharia e Manutenção Industrial Ltda.');
        $case = ServiceCase::whereProposalId($draft->id)->sole();
        $this->captureCase($case, 'lista-etapas');

        Livewire::test(ListServiceCases::class)->assertCountTableRecords(5)
            ->assertSee(['OS · Liberada', 'Solicitação · Rascunho', 'Proposta · Aguardando aprovação',
                'Aguardando proposta', 'Proposta · Rascunho', 'Conferir proposta'])
            ->assertDontSee('R$')->sortTable('display_number', 'desc')
            ->assertCanSeeTableRecords(ServiceCase::orderByDesc('display_number')->get(), inOrder: true)
            ->filterTable('commercial', 'draft')->assertCountTableRecords(1)->assertCanSeeTableRecords([$case])
            ->assertSeeHtml('data-count="1"')
            ->searchTable('Estaleiro')->assertCountTableRecords(0)
            ->resetTableFilters()->assertCountTableRecords(1)->assertSee('Estaleiro Costa Sul')->assertSeeHtml('data-count="0"');

        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user);
        Filament::setTenant($viewer->tenant);
        Livewire::test(ListServiceCases::class)->assertCountTableRecords(5)->assertSee('Solicitação · Concluída')
            ->assertDontSee(['Conferir proposta', 'Proposta ·', 'OS ·', 'Aguardando aprovação', 'Situação comercial']);
    }

    public function test_case_list_keeps_direct_orders_with_their_history(): void
    {
        $this->enableCases();
        $this->member->tenant->refresh();
        $actor = $this->member->user;
        $direct = WorkOrderFixture::legacy($actor, [
            'customer_id' => $this->data['customer_id'], 'registration_key' => (string) Str::uuid(),
            'direct_reason' => 'OS direta de demonstração', 'items' => [],
        ]);
        $legacy = ServiceCase::sole();
        $this->requireAcceptance();
        $this->assertTrue(ServiceCaseResource::getEloquentQuery()->whereKey($legacy)->exists());

        $this->member->tenant->update(['slug' => 'empresa-atlas']);
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $proposal = app(SaveProposalDraft::class)->execute($actor, $this->data);
        $this->approve($this->issue($proposal));
        $approved = ServiceCase::whereProposalId($proposal->id)->sole();
        $request = $this->submittedRequest();
        $pending = ServiceCase::whereCustomerRequestId($request->id)->sole();
        Livewire::test(ListServiceCases::class)->assertCanSeeTableRecords([$approved, $pending])
            ->assertCanSeeTableRecords([$legacy])->assertCountTableRecords(3)
            ->searchTable($legacy->display_number)->assertCountTableRecords(1);
        $this->assertSame(ServiceCaseResource::getUrl('view', ['record' => $legacy, 'aba' => 'certificados']),
            ServiceCaseResource::forSource($direct, 'certificados'));
        Livewire::test(ViewServiceCase::class, ['record' => $legacy->id])->assertOk()->assertSee($legacy->display_number);
        $this->assertSame($direct->id, $legacy->fresh()->work_order_id);
        $this->assertSame(2, WorkOrder::count());
        $this->assertTrue(ServiceCaseResource::getEloquentQuery()->whereKey($legacy)->exists());
    }

    public function test_legacy_direct_order_keeps_its_identity_across_menus(): void
    {
        $this->enableCases();
        $actor = $this->member->user;
        $this->assertFalse($actor->can('create', WorkOrder::class));
        $input = ['customer_id' => $this->data['customer_id'], 'registration_key' => (string) Str::uuid(), 'items' => []];
        $this->assertSame(0, ServiceCase::count());
        $input['direct_reason'] = 'Atendimento local autorizado';
        $order = WorkOrderFixture::legacy($actor, $input);
        $this->assertSame('14757', ServiceCase::sole()->display_number);
        $this->assertSame(0, CustomerRequest::count() + Proposal::count() + DocumentNumber::count());
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant->refresh());
        Livewire::test(ViewServiceCase::class, ['record' => ServiceCase::sole()->id])->set('tab', 'fluxo')
            ->assertSee('OS gerada')->assertDontSee('Emissão da proposta')->assertDontSee('Encaminhado ao comercial')->assertDontSee('Solicitação concluída')
            ->set('tab', 'atendimento')->assertSee('Responsável pela OS')->assertDontSee('Proposta comercial')
            ->assertDontSee('Quantidade solicitada')->assertDontSee('Anexos da solicitação');
        Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'orderCaseId' => ServiceCase::sole()->id])
            ->assertFormFieldDoesNotExist('customer_contact_id')->assertFormFieldExists('scope')
            ->assertFormFieldDoesNotExist('default_location_kind')->assertFormFieldDoesNotExist('default_mode')
            ->set('data.scope', 'Escopo da OS direta')->call('save')->assertHasNoErrors();
        $this->assertSame('Escopo da OS direta', $order->refresh()->initialRevision->scope);
        $this->assertTrue($actor->can('viewAny', ServiceCase::class));
        $this->assertTrue($actor->can('view', $order));
        $input['registration_key'] = (string) Str::uuid();
        $second = WorkOrderFixture::legacy($actor, $input);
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
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
    }

    private function equipment(string $tag): Asset
    {
        return AssetFixture::existing(['customer_id' => $this->data['customer_id'], 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active', 'tag' => $tag]);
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

    private function legacyReceipt(WorkOrder $order, Asset $asset): void
    {
        AssetCustodyEvent::create([
            'work_order_id' => $order->id, 'customer_id' => $order->customer_id, 'asset_id' => $asset->id,
            'event_type' => AssetCustodyEventType::Received, 'occurred_at' => '2025-01-03 09:00:00',
            'recorded_by_membership_id' => $this->member->id, 'registration_key' => (string) Str::uuid(),
            'asset_snapshot' => $asset->only('id', 'internal_code', 'name', 'tag', 'serial_number', 'manufacturer', 'model'),
        ]);
    }

    public function test_approval_cannot_be_disabled_even_by_the_owner_or_by_a_legacy_setting(): void
    {
        $member = $this->member;
        $this->requireAcceptance();
        $this->enableCases();
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Empresa de teste', 'password');
        $this->activate($member->refresh());
        Filament::setTenant($member->tenant);
        Livewire::test(CompanySettings::class)->assertDontSee('Política comercial')->assertFormFieldDoesNotExist('requires_approved_proposal');
        $data = $member->tenant->only('legal_name', 'timezone');
        $settings = app(UpdateCompanySettings::class)->execute($member->user, $data);
        DB::table('tenant_settings')->where('tenant_id', $member->tenant_id)->update(['requires_approved_proposal' => true]);
        app(UpdateCompanySettings::class)->execute($member->user, $data + ['requires_approved_proposal' => false]);
        $this->assertSame(1, $settings->refresh()->requires_approved_proposal);
        DB::table('tenant_settings')->where('tenant_id', $member->tenant_id)->update(['requires_approved_proposal' => false]);
        $this->assertFalse($member->user->can('create', WorkOrder::class));
        Livewire::test(ListServiceCases::class)->assertActionDoesNotExist('order')->assertDontSee('OS direta');
        $this->assertDenied(fn () => WorkOrder::create(['customer_id' => $this->data['customer_id'], 'direct_reason' => 'Tentativa', 'created_by_membership_id' => $member->id]));
        $proposal = $this->issue($this->proposalFromRequest());
        $forged = new WorkOrder(['customer_id' => $proposal->customer_id, 'direct_reason' => 'Tentativa', 'created_by_membership_id' => $member->id]);
        $forged->origin = 'proposal';
        $forged->source_proposal_id = $proposal->id;
        $forged->source_proposal_revision_id = $proposal->current_revision_id;
        $this->assertDenied(fn () => $forged->save());
        $this->assertSame(0, WorkOrder::count());
        $this->approve($proposal);
        $this->assertSame($proposal->current_revision_id, WorkOrder::sole()->source_proposal_revision_id);
    }

    public function test_receipt_policy_blocks_direct_routes_and_linking_but_keeps_legacy_returns(): void
    {
        $actor = $this->member->user;
        $input = ['customer_id' => $this->data['customer_id'], 'direct_reason' => 'Legado', 'items' => []];
        $order = WorkOrderFixture::legacy($actor, $input);
        $asset = $this->equipment('ANTIGO');
        $this->legacyReceipt($order, $asset);
        $this->invalid(fn () => $this->movement($order, $asset), 'asset_ids');
        $this->requireAcceptance();
        $proposal = $this->proposalFromRequest();
        $this->assertFalse($actor->can('create', WorkOrder::class));
        $this->assertDenied(fn () => WorkOrder::create($input + ['created_by_membership_id' => $this->member->id]));
        $this->assertDenied(fn () => WorkOrder::whereKey($order)->update(['source_proposal_id' => $proposal->id]));
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint()), 'revision');
        Livewire::test(ListWorkOrders::class)->assertDontSee('Nova OS');
        Livewire::test(ListAssetCustodyEvents::class)->assertActionDoesNotExist('newOrder')->assertSee('ANTIGO');
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertActionDoesNotExist('linkDraft')->call('mountAction', 'linkDraft')->assertSet('mountedActions', []);
        $this->get("/app/{$this->member->tenant->slug}/work-orders/create")->assertNotFound();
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
        $this->assertSame('awaiting_opening', $order->operational_status->value);
        $this->assertNull($order->document_number_id);
        $this->assertEqualsCanonicalizing($events->pluck('id')->all(), $order->custodyEvents()->pluck('id')->all());
        $this->assertSame([$file->id], $order->custodyEvents()->pluck('evidence_file_id')->unique()->all());
        $this->assertSame(2, AssetCustodyEvent::whereNull('work_order_id')->count());
        $this->assertSame($file->id, app(PrivateFiles::class)->read($actor, $file->identifier)[0]->id);
        $this->invalid(fn () => $this->movement($order, $a), 'asset_ids');
        $plan = $order->planningData();
        $order = app(StartWorkOrderPlanning::class)->execute($actor, $order);
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
        $order = WorkOrderFixture::legacy($actor, [
            'customer_id' => $this->data['customer_id'], 'direct_reason' => 'Recebimento antes da autorização', 'customer_request' => 'Solicitação fictícia para calibração',
            'scope' => 'Recebimento preliminar', 'coordinator_membership_id' => $this->member->id, 'items' => [],
        ]);
        $asset = AssetFixture::existing(['customer_id' => $order->customer_id, 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active']);
        $this->legacyReceipt($order, $asset);
        $this->assertSame(1, $order->custodyEvents()->count());

        $proposal = $this->issue($this->proposalFromRequest());
        DB::table('work_orders')->where('tenant_id', $order->tenant_id)->where('id', $order->id)->update(['source_proposal_id' => $proposal->id]);

        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order->refresh(), $order->fingerprint()), 'revision');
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
        $open = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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

    public function test_acceptance_queues_one_order_with_evidence_rejection_has_no_order_and_operators_cannot_read_price(): void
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
        $this->assertSame('awaiting_opening', $order->operational_status->value);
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

        $this->actingAs($operator->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($operator->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $order->id])
            ->assertSee('Aguardando abertura')->assertActionHidden('edit')->assertActionHidden('release')
            ->assertActionEnabled('startPlanning')->callAction('startPlanning')->assertHasNoActionErrors()->assertRedirect();
        $this->assertSame($operator->id, $order->refresh()->planning_started_by_membership_id);
        $this->assertDenied(fn () => WorkOrder::whereKey($order->id)->update(['planning_started_at' => null]));
        $this->assertDenied(fn () => WorkOrder::whereKey($order->id)->update(['planning_started_by_membership_id' => null]));
        $acceptanceId = $order->latestCommercialAcceptance->id;
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRevise);
        $this->assertFalse($foreign->user->can('view', $proposal));
        $this->assertFalse($foreign->user->can('download', $decision->evidence));
        $this->assertDenied(fn () => app(RecordProposalDecision::class)->execute($foreign->user, $proposal, $decision->proposal_revision_id, $decision->content_hash, $data));
        $this->assertDenied(fn () => app(StartWorkOrderPlanning::class)->execute($foreign->user, $order));
        $this->assertFalse($foreign->user->can('linkDraft', $proposal));
        $this->assertDenied(fn () => app(ApplyCommercialAcceptance::class)->execute($foreign->user, $order, $acceptanceId));
    }

    public function test_commercial_acceptance_preserves_pending_planning_for_authorized_coordinator(): void
    {
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, $proposal->refresh()->workOrder);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($this->member->user, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($this->member->user, $order, $order->fingerprint());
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
            'active' => true, 'name' => $type->name, 'fields' => [['label' => 'Faixa de medição', 'type' => 'string', 'required' => true]],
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, $proposal->refresh()->workOrder);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
            'items' => [$item + ['measurement_range' => '0 a 100 bar', 'calibration_points' => '20, 40, 60, 80 e 100 bar',
                'notes' => 'Realizar calibração antes de qualquer ajuste'], $item + ['notes' => 'Ensaio de pressão']],
        ]);
        $requests->submit($actor, $request, 1);
        $converter = app(ConvertCustomerRequest::class);
        $data = $converter->prepare($actor, $request->id);
        $instructions = "Faixa: 0 a 100 bar\nPontos de calibração: 20, 40, 60, 80 e 100 bar\nRealizar calibração antes de qualquer ajuste";
        $this->assertSame($instructions, $data['items'][0]['technical_instructions']);
        $this->assertNull($data['items'][0]['notes']);
        $data['items'][0] = array_replace($data['items'][0], ['unit_price' => '350.00', 'discount' => '50.00', 'notes' => 'COMERCIAL-PRIVADO']);
        $data['items'][1]['unit_price'] = '200.00';
        $data['items'][1]['technical_instructions'] .= ' complementar';
        $data = array_replace($this->data, ['items' => $data['items'], 'payment_terms' => 'PAGAMENTO-PRIVADO', 'billing_instructions' => 'FATURA-PRIVADA']);
        $proposal = $this->issue($converter->execute($actor, $request->id, $data));
        $this->assertSame('Ensaio de pressão', $request->refresh()->items[1]->notes);
        $this->assertSame($instructions, $proposal->currentRevision->snapshot['items'][0]['technical_instructions']);
        $this->approve($proposal);
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, $proposal->refresh()->workOrder);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['items'][0]['technical_instructions'] = 'instrução forjada';
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        [$first, $second] = $order->releasedRevision->items;
        $this->assertSame($instructions, $first->planning_snapshot['technical_instructions']);
        $this->assertNull($first->notes);
        $this->assertSame('Ensaio de pressão complementar', $second->technical_instructions);

        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        $this->assertFalse($tech->user->can('view', $proposal));
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tech->tenant);
        $page = Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $first->id])
            ->assertSee($instructions)->assertDontSee('Ensaio de pressão');
        $private = ['unit_price', 'discount', 'suggested_price', '350.00', '350,00', '50.00', '50,00', 'COMERCIAL-PRIVADO', 'PAGAMENTO-PRIVADO', 'FATURA-PRIVADA'];
        foreach ($private as $value) {
            $this->assertStringNotContainsString($value, json_encode([$order->releasedRevision->snapshot, $page->html(), $page->snapshot], JSON_THROW_ON_ERROR));
        }
        $page->set('data.planned_item_id', $second->id)->assertSee('Ensaio de pressão complementar')->assertDontSee('0 a 100 bar');
        foreach ($private as $value) {
            $this->assertStringNotContainsString($value, json_encode([$page->effects, $page->snapshot], JSON_THROW_ON_ERROR));
        }
        $page->set('data.planned_item_id', null)->assertDontSee('Ensaio de pressão')->assertDontSee('Instruções técnicas');

        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ExecutionsRecord);
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $first->id])->assertNotFound();
    }

    public function test_updated_acceptance_keeps_the_queue_and_preserves_conflicting_manual_planning(): void
    {
        $actor = $this->member->user;
        $proposal = $this->issue($this->proposalFromRequest());
        $first = $this->approve($proposal);
        $order = WorkOrder::sole();
        $proposal = $this->revise($proposal, ['technical_instructions' => 'Faixa de 0 a 200 bar']);
        $this->approve($proposal);
        $this->assertSame($order->id, WorkOrder::sole()->id);
        $this->assertSame('awaiting_opening', $order->refresh()->operational_status->value);
        $this->assertNull($order->planning_started_at);
        $this->assertSame('Faixa de 0 a 200 bar', $order->initialRevision->items->sole()->technical_instructions);
        $this->assertSame($first->id, $order->commercialAcceptances()->oldest('id')->first()->proposal_decision_id);
        $order = app(StartWorkOrderPlanning::class)->execute($actor, $order);
        $opened = $order->planning_started_at;
        $plan = $order->planningData();
        $plan['scope'] = 'Escopo conferido pelo laboratório';
        $plan['notes'] = 'Reservar bancada';
        app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $proposal = $this->revise($proposal, ['technical_instructions' => 'Faixa de 0 a 300 bar']);
        $this->approve($proposal);
        $acceptance = $order->refresh()->latestCommercialAcceptance;
        $this->assertNull($acceptance->latestApplication);
        $this->assertSame($plan['scope'], $order->initialRevision->scope);
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint()), 'revision');
        app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id);
        $this->assertSame('Reservar bancada', $order->refresh()->initialRevision->notes);
        $this->assertSame('Faixa de 0 a 300 bar', $order->initialRevision->items->sole()->technical_instructions);
        $this->assertTrue($opened->equalTo($order->planning_started_at));
        $this->assertSame(3, $order->commercialAcceptances()->count());
        $this->assertSame(1, $order->revisions()->count());
    }

    public function test_proposal_revisions_separate_manual_notes_and_require_release_for_new_instructions(): void
    {
        $actor = $this->member->user;
        $this->data['items'][0]['technical_instructions'] = 'Faixa de 0 a 100 bar';
        $this->data['items'][] = array_replace($this->data['items'][0], ['technical_instructions' => 'Pontos 1 e 2']);
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, $proposal->refresh()->workOrder);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['items'][0]['notes'] = 'Reservar bancada A';
        $plan['items'][1]['notes'] = 'Reservar bancada B';
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $proposal = $this->revise($proposal, ['technical_instructions' => 'Faixa de 0 a 200 bar']);
        $this->approve($proposal);
        $this->assertSame(['Reservar bancada A', 'Reservar bancada B'], $order->refresh()->initialRevision->items->pluck('notes')->all());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
        $order = WorkOrderFixture::legacy($actor, [
            'customer_id' => $this->data['customer_id'], 'direct_reason' => 'Recebimento antecipado',
            'coordinator_membership_id' => $this->member->id, 'scope' => 'Calibração',
            'items' => [$line + ['notes' => 'Bancada reservada', 'technical_instructions' => 'Não autorizada']],
        ]);
        $this->assertNull($order->initialRevision->items->sole()->technical_instructions);
        $this->data['items'] = [$line + ['technical_instructions' => 'TAG A'], $line + ['technical_instructions' => 'TAG B']];
        $proposal = $this->issue($this->proposalFromRequest());
        DB::table('work_orders')->where('tenant_id', $order->tenant_id)->where('id', $order->id)->update(['source_proposal_id' => $proposal->id]);
        $this->approve($proposal);
        $acceptance = $order->refresh()->latestCommercialAcceptance;
        $this->assertNull($acceptance->latestApplication);
        $this->assertSame('Bancada reservada', $order->initialRevision->items->sole()->notes);
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint()), 'revision');
        $this->invalid(fn () => app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id), 'acceptance');
        $plan = $order->planningData();
        $plan['notes'] = $plan['items'][0]['notes'];
        $plan['items'][0]['notes'] = null;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $applied = app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id);
        $this->assertSame('Bancada reservada', $applied->notes);
        $this->assertSame(['TAG A', 'TAG B'], $applied->items->pluck('technical_instructions')->all());
    }

    public function test_initial_release_rechecks_changed_responsibilities_and_manual_revision_inherits_them(): void
    {
        $actor = $this->member->user;
        $proposal = $this->issue($this->proposalFromRequest());
        $this->approve($proposal);
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, $proposal->refresh()->workOrder);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $stale = $order->fingerprint();
        $terms = ['supplier_responsibilities' => 'Levar 2 cabos'];
        $proposal = $this->revise($proposal, [], $terms);
        $this->approve($proposal);
        $order->refresh();
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $stale), 'revision');
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $copy = app(ManageWorkOrderRevisions::class)->create($actor, $order, (string) Str::uuid(), 'Rever o prazo interno');
        $this->assertSame($proposal->currentRevision->snapshot['terms']['reviewer_name'], $copy->preview_snapshot['reviewer_name']);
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, $proposal->refresh()->workOrder);
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['responsibilities'] = ['customer_responsibilities' => 'Texto forjado'];
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
        $asset = AssetFixture::existing([
            'customer_id' => $customer->id, 'customer_location_id' => $permanent->id,
            'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active', 'tag' => 'MAN-1013', 'serial_number' => 'SÉRIE-1013',
        ]);
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'both', 'compatibility_mode' => 'all']);
        $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '120.00']);
        $line = ['service_id' => $service->id, 'quantity' => 1, 'asset_id' => $asset->id];
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->create(['name' => 'Solicitante'])->id, 'default_mode' => 'field',
            'items' => [$line, ['customer_location_id' => $two->id, 'notes' => 'Convés'] + $line,
                ['customer_location_id' => $two->id, 'asset_id' => $this->equipment('LAB-1014')->id] + $line],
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
        $draft['technical_scope'] = $this->data['technical_scope'];
        $draft['general_conditions'] = $this->data['general_conditions'];
        $proposal = $convert->execute($actor, $request->id, $draft);
        $this->assertSame([null, 'Convés', null], $proposal->draftRevision->items->pluck('technical_instructions')->all());
        $case = ServiceCase::sole();
        $sheet = fn (string $tab) => Livewire::withQueryParams(['aba' => $tab, 'subaba' => 'visualizar'])
            ->test(ViewServiceCase::class, ['record' => $case->id]);
        $sheet('atendimento')->assertSee('Navio I')->assertSee('Convés')->assertSee('Ver detalhes do item 03')
            ->assertSeeInOrder(['Quantidade total de serviços', '3', 'Total em elaboração']);
        $sheet('proposta')->assertSee('Externo · Navio I')->assertSee('Externo · Navio II')->assertDontSee('Externo · Local fictício');
        $proposal = $this->issue($proposal);
        $sheet('proposta')->assertSee('Externo · Navio I')->assertDontSee('Campo · Navio I');
        $sheet('os')->assertSee('Ordem de serviço ainda não criada');
        $this->approve($proposal);
        $sheet('os')->assertSee('Navio I')->assertSee('Navio II')->assertSee('Instalações permanentes')->assertDontSee('Local fictício');
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
        $this->captureCase($case, 'os-locais');
        $this->captureCase($case, 'os-locais-itens');
        $info = fn () => Livewire::withQueryParams(['aba' => 'os', 'subaba' => 'informacoes'])
            ->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertDontSee('Local de execução')->assertDontSee('Modalidade padrão')->assertDontSee('Local previsto para os serviços')
            ->assertSeeInOrder(['Externo · Navio I', 'Externo · Navio II', 'Laboratório'])->assertDontSee('Externo · Local fictício');
        $info()->assertSee('Salvar planejamento')->assertSee('MAN-1013')->assertSee('Ver detalhes do item 02')
            ->assertSee('SÉRIE-1013')->assertSee('Convés')->assertDontSee('Valor unitário');
        $sheet('itens')->assertSeeInOrder(['Modalidade', 'Navio I', 'Externo', 'Navio II', 'Laboratório'])
            ->assertSee('Ver detalhes do item 02')->assertSee('Convés')->assertDontSee('Externo · Local fictício');
        $before = $order->planningData();
        $modes = $order->initialRevision->modeSettings();
        $editor = Livewire::test(EditWorkOrder::class, ['record' => $order->id, 'orderCaseId' => $case->id]);
        foreach (['default_mode', 'default_location_id', 'default_location_kind', 'default_location_name'] as $field) {
            $editor->assertFormFieldDoesNotExist($field);
            $this->assertArrayNotHasKey($field, $editor->get('data'));
        }
        $editor->set('data.coordinator_membership_id', $this->member->id)
            ->set('data.default_mode', 'laboratory')->set('data.default_location_kind', 'other')
            ->set('data.default_location_id', $permanent->id)->set('data.default_location_name', 'Local indevido')
            ->set('data.items', [array_merge($before['items'][0], ['customer_location_id' => $permanent->id])])
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $order->refresh();
        $this->assertSame($before['items'], $order->planningData()['items']);
        $this->assertSame($modes, $order->initialRevision->modeSettings());
        $this->assertSame($one->id, $order->initialRevision->default_location_id);
        $this->assertTrue(ProposalOperationalPlan::matches($order->initialRevision, $proposal->currentRevision));
        app(PdfRenderer::class)->shouldReceive('renderOrder')->once()->andReturn($this->bytes);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $info()->assertDontSee('Salvar rascunho');
        $plan = $order->releasedRevision->items;
        $snapshot = $order->releasedRevision->snapshot;
        $this->assertSame(['field', 'field', 'laboratory'], array_column($snapshot['items'], 'planned_mode'));
        $this->view(PdfRenderer::ORDER_TEMPLATE, compact('snapshot'))->assertSee('Externo · Navio I')
            ->assertSee('Externo · Navio II')->assertSee('Laboratório ·')->assertDontSee('Campo ·');
        $dated = array_replace($snapshot, ['released_at' => '2027-01-01T01:11:35+00:00', 'expected_start_date' => '2027-01-02', 'expected_delivery_date' => null]);
        $dated['tenant']['timezone'] = 'America/Sao_Paulo';
        $dated['items'][0]['quantity'] = '1.000';
        $dated['items'][1]['quantity'] = '2.500';
        $this->view(PdfRenderer::ORDER_TEMPLATE, ['snapshot' => $dated])
            ->assertSee('31/12/2026 22:11')->assertSee('Início previsto · 02/01/2027 · Entrega prevista · —')
            ->assertSee('· 1 unidade')->assertSee('· 2,5 unidade')->assertDontSee('1.000')->assertDontSee('T01:11');
        $this->assertContains('pdf.work-order-v4', PdfRenderer::ORDER_TEMPLATES);
        $this->assertContains('pdf.work-order-v3', PdfRenderer::ORDER_TEMPLATES);
        $this->view('pdf.work-order-v3', compact('snapshot'))->assertSee('Campo · Navio I');
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            $pdf = (new PdfRenderer)->renderOrder($snapshot);
            $text = Str::squish((new Process([$extractor, '-', '-'], input: $pdf))->mustRun()->getOutput());
            $this->assertStringContainsString('Externo · Navio I', $text);
            $this->assertStringContainsString('Laboratório ·', $text);
            $this->assertStringNotContainsString('Campo ·', $text);
        }
        $this->assertSame([$one->id, $two->id, null], $plan->pluck('customer_location_id')->all());
        $this->assertSame('own_laboratory', $plan[2]->location_kind);
        $this->assertSame($permanent->id, $asset->refresh()->customer_location_id);
        $this->assertSame(0, $asset->locationMovements()->count());

        $customers->saveLocation($actor, $customer, $two, ['name' => 'Nova identificação', 'type' => 'site']);
        $technician = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($technician);
        $this->roleFor($technician, PermissionKey::ExecutionsRecord);
        $this->actingAs($technician->user);
        Filament::setTenant($this->member->tenant);
        $info()->assertSee('Ver detalhes do item 02')->assertSee('SÉRIE-1013')
            ->assertDontSee('Nova identificação')->assertDontSee('Salvar rascunho');
        $sheet('itens')->assertSeeInOrder(['Modalidade', 'Navio I', 'Externo', 'Navio II', 'Laboratório'])
            ->assertSee('Ver detalhes do item 02')->assertSee('SÉRIE-1013')
            ->assertDontSee('Nova identificação')->assertDontSee('Valor unitário')->assertDontSee('Adicionar serviço');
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
        $located = AssetFixture::existing($assetData + ['tag' => 'EQ-B', 'customer_location_id' => $b->id]);
        $blank = AssetFixture::existing($assetData + ['tag' => 'EQ-X', 'location_detail' => 'Piso 2']);
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'both', 'requires_asset' => true, 'compatibility_mode' => 'all']);
        $consulting = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'both', 'requires_asset' => false, 'compatibility_mode' => 'all']);
        $line = ['service_id' => $service->id, 'quantity' => '1', 'unit_price' => '109.92', 'planned_mode' => 'field'];
        $this->data['customer_location_id'] = $a->id;
        $this->data['items'] = [
            ['asset_id' => $located->id, 'customer_location_id' => $c->id, 'description' => 'Identificado'] + $line,
            ['asset_id' => $blank->id, 'description' => 'Sem unidade'] + $line,
            ['asset_type_id' => $assetData['asset_type_id'], 'quantity' => '5', 'description' => 'Lote'] + $line,
            ['service_id' => $consulting->id, 'customer_location_id' => $c->id, 'description' => 'Consultoria'] + $line,
            ['asset_id' => $this->equipment('EQ-LAB')->id, 'customer_location_id' => $b->id, 'planned_mode' => 'laboratory', 'description' => 'Bancada'] + $line,
        ];
        $proposal = $this->proposalFromRequest();
        $draft = $proposal->draftRevision;
        $this->assertSame([$c->id, null, null, $c->id, null], $draft->items->pluck('customer_location_id')->all());
        Livewire::test(ViewProposal::class, ['record' => $proposal->id])
            ->assertSeeInOrder(['Identificado', 'EQ-B · Externo · Unidade C', 'Sem unidade', 'EQ-X · Externo · Local fictício', 'Lote', 'Externo · Local fictício', 'Consultoria', 'Externo · Unidade C', 'Bancada', 'EQ-LAB · Laboratório'])
            ->assertDontSee('EQ-B · Externo · Unidade B')->assertDontSee('Laboratório · Unidade B');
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
                foreach (['EQ-B · Externo · Unidade C', 'EQ-X · Externo · Local fictício', 'Externo · Local fictício', 'Externo · Unidade C', 'EQ-LAB · Laboratório'] as $label) {
                    $this->assertStringContainsString($label, $text);
                }
                $this->assertStringNotContainsString('EQ-B · Externo · Unidade B', $text);
                $this->assertStringNotContainsString('Laboratório · Unidade B', $text);
            }
        }
        $legacy = clone $issued;
        $old = $issued->snapshot;
        unset($old['mode_labels']);
        $this->view($old['template'], ['snapshot' => $old, 'logo' => null])
            ->assertSee('EQ-B · Campo · Unidade C')->assertDontSee('EQ-B · Externo · Unidade C');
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
        $order = app(StartWorkOrderPlanning::class)->execute($this->member->user, WorkOrder::sole());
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
        $order = app(UpdateWorkOrderDraft::class)->execute($actor, $data, $order, $order->fingerprint());
        $this->assertFalse(ProposalOperationalPlan::matches($order->initialRevision, $issued));
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint()), 'revision');
        app(ApplyCommercialAcceptance::class)->execute($actor, $order, $order->latestCommercialAcceptance->id);
        $order->refresh();
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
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
