<?php

namespace Tests\Feature\Certificates;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\ManageTechnicalAuthorization;
use App\Actions\Certificates\CancelCertificateRevision;
use App\Actions\Certificates\CreateCertificateRevision;
use App\Actions\Certificates\ImportCertificatePdf;
use App\Actions\Certificates\ImportExistingCertificate;
use App\Actions\Certificates\PrepareCertificateIdentification;
use App\Actions\Certificates\PublishCertificateRevision;
use App\Actions\Certificates\ReviewCertificate;
use App\Actions\Certificates\SaveCertificateDraft;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Discrepancies\ReconcileDiscrepancy;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Portal\CertificateAccess;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Actions\Portal\SendCertificate;
use App\Actions\ServiceCases\TransitionCases;
use App\Actions\Services\SaveService;
use App\Actions\Services\SaveServiceCategory;
use App\Actions\WorkOrders\CompleteWorkOrder;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Enums\AssetCustodyEventType;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Filament\Pages\Overview;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\CertificateResource\Pages\EditCertificateDraft;
use App\Filament\Resources\CertificateResource\Pages\ListCertificateQueue;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Filament\Resources\CertificateResource\Pages\ListPublishedCertificates;
use App\Filament\Resources\CertificateResource\Pages\ListUnpublishedCertificates;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Jobs\DeliverCertificate;
use App\Jobs\PublishCertificate;
use App\Livewire\ServiceCases\CaseCertificates;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\CertificatePublicationRequest;
use App\Models\CertificateRevision;
use App\Models\CertificateTemplateVersion;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\DocumentDisposition;
use App\Models\DocumentNumber;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\ServiceDueRecord;
use App\Models\ServiceExecutionItem;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Assets\AssetMovement;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\CertificateWorkQueue;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Documents\CertificateSheet;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Documents\QrCode;
use App\Services\Files\PrivateFiles;
use App\Services\Interventions\CurrentDueDateQuery;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Portal\TransitionPortalAccess;
use App\Services\ServiceCases\CaseFlowProgress;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Browsershot\Browsershot;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Feature\Integrations\GuardsBusinessFlows;
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

class CertificateDraftTest extends AuthorizationTestCase
{
    use ChecksApprovalMode;
    use ChecksCalibrationLabel;
    use ChecksCaseEditor;
    use ChecksDraftAssignment;
    use GuardsBusinessFlows;

    private TenantMembership $member;

    private ServiceExecutionItem $item;

    private Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $member = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::ServicesManage, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::ExecutionsRecord, PermissionKey::CertificatesDraft, PermissionKey::TechnicalAuthorizationsManage);
        $numbering = TenantMembership::factory()->for($member->tenant)->create();
        $this->roleFor($numbering, PermissionKey::NumberingManage);
        $this->activate($numbering);
        app(ConfigureDocumentNumbering::class)->execute($numbering->user, DocumentType::Certificate, ['default' => array_replace(NumberingDefaults::format(DocumentType::Certificate), ['prefix' => 'DEMO-CERT-'])]);
        $this->activate($member);
        $actor = $member->user;
        $customer = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Laboratório cliente fictício', 'primary_address' => ['street' => 'Rua fictícia'], 'new_locations' => [['name' => 'Navio fictício', 'type' => 'vessel']]]);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => [
            ['label' => 'Faixa de medição', 'type' => 'decimal', 'required' => true],
            ['label' => 'Temperatura de operação', 'type' => 'range', 'unit' => '°C', 'required' => false],
        ]]);
        $this->asset = $asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active', 'tag' => 'MAN-DOC', 'serial_number' => 'SERIE-DEMO',
            'customer_location_id' => $customer->locations()->where('type', 'vessel')->sole()->id, 'location_detail' => 'ROV – Painel 02']);
        $category = app(SaveServiceCategory::class)->execute($actor, null, ['name' => 'Calibração demo', 'active' => true]);
        $service = app(SaveService::class)->execute($actor, null, [
            'name' => 'Calibração fictícia', 'service_category_id' => $category->id, 'execution_modes' => 'laboratory',
            'compatibility_mode' => 'specific', 'asset_type_ids' => [$type->id], 'billing_unit' => 'unidade',
            'requires_asset' => true, 'requires_document' => true, 'requires_technical_approval' => true, 'active' => true,
            'document_kinds' => array_fill_keys(['accredited', 'non_accredited', 'not_applicable'], 'certificate'),
            'native_template' => PressureGaugeTemplate::KEY,
        ]);
        $order = WorkOrderFixture::accepted($actor, [
            'customer_id' => $customer->id, 'direct_reason' => 'Homologação fictícia', 'scope' => 'Calibração de manômetro', 'coordinator_membership_id' => $member->id,
            'items' => [['service_id' => $service->id, 'asset_id' => $asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
        ]);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $this->item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'planned_item_id' => $order->releasedRevision->items()->sole()->id,
            'service_id' => $service->id, 'asset_id' => $asset->id, 'quantity' => '1', 'mode' => 'laboratory',
            'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
            'technical' => ['procedure' => 'Procedimento fictício PT-07', 'results' => 'Valores manuais registrados'],
            'next_intervention' => ['next_due_date' => '2027-02-03', 'source' => 'customer'],
        ]);
    }

    public function test_completing_a_service_never_creates_or_submits_a_document_even_for_a_drafter(): void
    {
        $actor = $this->member->user;
        $item = $this->anotherItem(['status' => 'in_progress', 'started_at' => '2025-01-03 10:00:00']);
        $records = app(RecordExecutionItem::class);
        $input = ['status' => 'in_progress', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
            'started_at' => '2025-01-03 07:00:00', 'technical' => ['procedure' => 'Procedimento fictício']];
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldNotReceive('renderCertificateDraft'));
        $item = $records->update($actor, $item, $records->fingerprint($item->refresh()), $input);
        $this->assertFalse(CertificateDraftEligibility::eligible($item));
        $this->assertFalse($item->certificates()->exists());
        $input['status'] = 'performed';
        $input['ended_at'] = '2025-01-03 08:00:00';
        $item = $records->update($actor, $item, $records->fingerprint($item), $input);
        $this->assertSame('performed', $item->status->value);
        $this->assertFalse($item->certificates()->exists());
        $this->assertTrue(CertificateDraftEligibility::eligible($item));
        $certificate = app(SaveCertificateDraft::class)->create($actor, $item->id);
        $revision = $certificate->workingRevision;
        $this->assertSame('draft', $revision->status);
        $this->assertSame($this->member->id, $revision->drafter_membership_id);
        $this->assertNull($certificate->document_number_id);
        $this->assertSame($item->current_technical_record_id, $revision->technical_record_id);
        $this->assertSame('Procedimento fictício', $revision->technical_snapshot['procedure_description']);
        $this->assertSame(1, $item->certificates()->count());
    }

    private function anotherItem(array $attributes = []): ServiceExecutionItem
    {
        $item = $this->item->replicate(['tenant_id', 'current_technical_record_id']);
        $item->fill($attributes + ['registration_key' => (string) Str::uuid()]);
        $item->save();

        return $item;
    }

    private function assertDraftQueue(int $new, int $draft, int $returned = 0): void
    {
        $expected = ['not_started' => $new, 'draft' => $draft, 'returned' => $returned];
        $this->assertSame($expected, (new CertificateWorkQueue(auth()->user()))->counts());
        foreach ($expected as $state => $count) {
            Livewire::test(ListUnpublishedCertificates::class)->filterTable('state', $state)->assertCountTableRecords($count);
        }
        Livewire::withQueryParams([])->test(ListUnpublishedCertificates::class)->assertCountTableRecords(array_sum($expected));
        Livewire::test(ListCertificateQueue::class)->assertCountTableRecords(array_sum($expected));
    }

    public function test_global_queue_opens_the_case_editor_and_restores_each_filtered_list(): void
    {
        $this->roleFor($this->member, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($this->member->user, ['initial_counter' => 15000, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant->refresh());

        for ($i = 0; $i < 10; $i++) {
            $this->anotherItem();
        }
        $queue = Livewire::test(ListCertificateQueue::class)->searchTable('MAN-DOC')
            ->filterTable('state', 'not_started')->call('gotoPage', 2)
            ->assertCanSeeTableRecords([$this->item])->callTableAction('start', $this->item);
        $certificate = Certificate::sole();
        $params = ['search' => 'MAN-DOC', 'filters' => ['state' => ['value' => 'not_started']], 'page' => 2];
        $origin = ['origem' => 'certificados', 'lista' => 'queue'];
        $queue->assertRedirect(CertificateResource::getUrl('edit', ['record' => $certificate] + $origin + $params));
        Livewire::test(ListCertificateQueue::class)->filterTable('state', 'draft')
            ->assertTableActionHasUrl('continue', CertificateResource::getUrl('edit', ['record' => $certificate] + $origin
                + ['filters' => ['state' => ['value' => 'draft']]]), $this->item);
        Livewire::test(ListCertificates::class)->filterTable('workflow', 'draft')
            ->assertTableActionVisible('openDocument', $certificate)->assertSee('Continuar edição')
            ->assertSee(CertificateResource::getUrl('edit', ['record' => $certificate, 'origem' => 'certificados', 'lista' => 'index',
                'filters' => ['workflow' => ['value' => 'draft']]]));
        Livewire::withQueryParams($params)->test(ListCertificateQueue::class)
            ->assertSet('paginators.page', 1)->assertCountTableRecords(10)->assertCanNotSeeTableRecords([$this->item]);
        $editor = CertificateResource::getUrl('edit', ['record' => $certificate] + $origin + $params);
        $return = CertificateResource::getUrl('queue', $params);
        $this->get($editor)->assertOk()->assertSee('Voltar aos atendimentos')->assertSee('aba=certificados')
            ->assertSeeInOrder(['href="#geral"', 'href="#procedimento"', 'href="#padroes"', 'href="#resultados"', 'href="#pdf"', 'href="#historico"'], false)
            ->assertDontSee('href="#importacao"', false)
            ->assertSee('Voltar à fila')->assertSee($return);

        $this->activate($this->member);
        $drafter = $this->reviewer(PermissionKey::CertificatesDraft);
        $this->actingAs($drafter->user)->get($editor)->assertOk()->assertSee($return)
            ->assertDontSee('Voltar aos atendimentos')->assertDontSee('aba=certificados');
        $this->get($editor.'&lista=https://example.org')->assertOk()->assertDontSee('Voltar à fila')
            ->assertSee('Voltar aos certificados');
    }

    public function test_case_certificates_link_the_execution_to_the_draft_and_preserve_the_global_queue(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::NumberingManage, PermissionKey::CertificatesApprove);
        app(TransitionCases::class)->execute($actor, ['initial_counter' => 15000, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant->refresh());
        $case = ServiceCase::sole();
        $table = fn () => Livewire::test(CaseCertificates::class, ['caseId' => $case->id]);
        $open = $this->anotherItem(['status' => 'in_progress']);
        $exempt = $this->anotherItem(['requires_document' => false]);
        $table()->assertSee('MAN-DOC')->assertSee('A elaborar (1)')->assertSee('Elaborar certificado')
            ->assertDontSee('Prévia PDF')->assertCanNotSeeTableRecords([$open, $exempt])
            ->set('stage', 'pending')->assertCountTableRecords(1)->callTableAction('start', $this->item)->assertRedirect();
        $certificate = Certificate::sole();
        $editor = CertificateResource::getUrl('revision', ['record' => $certificate, 'revision' => 0, 'origem' => 'certificados']);
        $table()->assertSet('stage', 'pending')->assertCountTableRecords(0)->set('stage', 'draft')->assertCountTableRecords(1)
            ->assertSee('Continuar edição')->assertSee('Rascunho')->assertTableActionHidden('start', $this->item)
            ->assertSee('Visualizar')->assertDontSee('Prévia PDF')->assertSeeHtml('href="'.$editor.'"')->assertSeeHtml('href="'.$editor.'#pdf"');
        Livewire::test(ListCertificates::class)->assertCanSeeTableRecords([$certificate]);
        Livewire::withQueryParams(['origem' => 'certificados'])->test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertSee('Voltar ao atendimento')->assertSee('aba=certificados');
        $base = '/app/'.$this->member->tenant->slug.'/certificates/'.$certificate->id;
        $specifications = '/app/'.$this->member->tenant->slug.'/assets/'.$this->asset->id.'/specifications';
        $this->get($specifications.'?atendimento='.$case->id)->assertOk()->assertSee('subaba=recebimento');
        $this->get($specifications.'?execucao='.$this->item->id)->assertOk()->assertSee('itens-execucao/'.$this->item->id);
        $this->get($specifications.'?certificado='.$certificate->id.'&origem=certificados')->assertOk()->assertSee('origem=certificados');
        $this->get($specifications.'?execucao=0')->assertNotFound();
        $this->get($base.'?origem=certificados')->assertOk()->assertSee('Voltar aos atendimentos')->assertSee('aba=certificados');
        if (env('CASE_DOCUMENT_SCREENSHOTS')) {
            $actor->update(['name' => 'Ana de Teste']);
            $context = 'origem=certificados&lista=queue&search=MAN-DOC&filters[state][value]=draft';
            foreach ([
                'documentos-servico' => '/app/'.$this->member->tenant->slug.'/atendimentos/'.$case->id.'?aba=certificados',
                'editor' => $base.'?'.$context,
                'especificacoes' => $specifications.'?certificado='.$certificate->id.'&'.$context,
            ] as $stage => $path) {
                Livewire::flushState();
                $this->activate($this->member);
                $html = $this->get('https://localhost'.$path)->assertOk()->getContent();
                $input = new InputStream;
                $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
                $process = new Process(['node', base_path('tests/Browser/service-cases.cjs'), $stage], base_path(), input: $input);
                $process->setTimeout(90);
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
                        $payload = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                        if (isset($payload['preview'])) {
                            $preview = $this->get('https://localhost'.$payload['preview'])->assertOk();
                            $input->write(json_encode([
                                'body' => $preview->getContent(),
                                'revision' => $preview->headers->get('X-Certificate-Draft'),
                            ], JSON_THROW_ON_ERROR)."\n");

                            continue;
                        }
                        $result = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                        $input->write($result->getContent()."\n");
                    }
                });
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                Livewire::flushState();
                $this->activate($this->member);
            }
        }
        $this->get($base)->assertOk()->assertSee('Voltar aos certificados')->assertDontSee('Voltar ao atendimento');
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::WorkOrdersManage);
        $this->activate($viewer);
        $this->actingAs($viewer->user);
        $table()->assertForbidden();
        $this->roleFor($viewer, PermissionKey::CertificatesReview);
        $editor = CertificateResource::getUrl('revision', ['record' => $certificate, 'revision' => 0, 'origem' => 'certificados']);
        $table()->assertSee('Visualizar certificado')->assertDontSee('Continuar edição')
            ->assertSeeHtml('href="'.$editor.'#pdf"')->assertTableActionHidden('start', $this->item);
    }

    public function test_case_report_actions_identify_the_report_and_wait_for_an_imported_pdf(): void
    {
        $this->item->service->documentDefaults()->where('classification', 'non_accredited')->sole()->update([
            'document_kind' => 'report', 'generation_mode' => 'imported', 'template_key' => null,
        ]);
        $this->roleFor($this->member, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($this->member->user, ['initial_counter' => 15000, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant->refresh());
        $case = ServiceCase::sole();
        $table = fn () => Livewire::test(CaseCertificates::class, ['caseId' => $case->id]);
        $table()->assertSee('Elaborar laudo')->assertDontSee('Elaborar certificado')
            ->callTableAction('start', $this->item)->assertRedirect();
        $table()->assertSee('Laudo')->assertSee('Continuar edição')->assertDontSee('Prévia PDF')->assertDontSee('#pdf');
        $this->get(CertificateResource::getUrl('edit', ['record' => Certificate::sole(), 'origem' => 'certificados']))
            ->assertOk()->assertSee('Elaborar laudo')->assertSeeHtml('href="#importacao"')
            ->assertDontSee('href="#padroes"', false)->assertSee('PDF externo pendente');

        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $viewer = $this->reviewer(PermissionKey::WorkOrdersManage, PermissionKey::CertificatesReview);
        $this->activate($viewer);
        $this->actingAs($viewer->user);
        $table()->assertSee('Visualizar laudo')->assertDontSee('Continuar edição')->assertDontSee('Prévia PDF');
    }

    public function test_case_certificate_keeps_the_published_pdf_during_revision_and_scopes_approval(): void
    {
        Storage::fake('private');
        Queue::fake();
        $member = $this->member;
        $actor = $member->user;
        $this->roleFor($member, PermissionKey::NumberingManage, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish, PermissionKey::CertificatesRevise);
        app(TransitionCases::class)->execute($actor, ['initial_counter' => 15000, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant->refresh());
        $case = ServiceCase::sole();
        $table = fn () => Livewire::test(CaseCertificates::class, ['caseId' => $case->id]);
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        $admin = $this->reviewer(PermissionKey::TechnicalAuthorizationsManage);
        $this->activate($admin);
        app(ManageTechnicalAuthorization::class)->grant($admin->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($member);
        $certificate = $this->completeDraft();
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($actor, $certificate, $certificate->workingRevision->workflowFingerprint());
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $this->activate($member);
        $table()->assertSee('Para aprovar')->assertDontSee('Avaliar para aprovação');
        $this->activate($admin);
        app(ManageTechnicalAuthorization::class)->grant($admin->user, $member, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($member);
        $table()->assertSee('Avaliar para aprovação');
        $this->activate($signer);
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->activate($member);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($actor, $certificate, $revision->workflowFingerprint());
        $publish->process($actor, $request->id, $request->request_key);
        $pdf = fn (int $number) => CertificateResource::getUrl('revision', [
            'record' => $certificate, 'revision' => $number, 'origem' => 'certificados',
        ]).'#pdf';
        $table()->assertSee('Publicado')->assertSee('Visualizar certificado')->assertSee('Visualizar PDF')
            ->assertSee($pdf(0))->assertDontSee('Continuar edição');
        app(CreateCertificateRevision::class)->execute($actor, $certificate, $revision->id, 'Revisão de teste');
        $table()->assertSee('PDF vigente · rev. 00')->assertSee('Continuar edição')
            ->assertSee('Visualizar')->assertDontSee('Prévia PDF')->assertSee($pdf(0))->assertSee($pdf(1));
        Livewire::test(ListPublishedCertificates::class)->assertSee(CertificateResource::getUrl('revision', [
            'record' => $certificate, 'revision' => $revision->revision_no, 'origem' => 'certificados', 'lista' => 'published',
        ]));
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::WorkOrdersManage, PermissionKey::CertificatesDraft);
        $this->actingAs($other->user);
        Filament::setTenant($other->tenant);
        $table()->assertNotFound();
    }

    public function test_draft_queue_counts_items_and_keeps_incomplete_obligations_visible(): void
    {
        Storage::fake('private');
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $certificate = $this->completeDraft();
        $drafts = app(SaveCertificateDraft::class);
        $second = $this->anotherItem();
        $drafts->create($actor, $second->id);
        $imported = $drafts->create($actor, $this->anotherItem(['classification' => 'accredited'])->id);
        $this->assertSame('imported', $imported->workingRevision->generation_mode);
        for ($i = 0; $i < 5; $i++) {
            $this->anotherItem();
        }
        $ready = $this->anotherItem();
        $blocked = $this->anotherItem(['classification' => null]);
        $this->anotherItem(['requires_document' => false]);
        $this->anotherItem(['status' => 'not_performed', 'non_execution_reason' => 'Impedido']);
        $numbers = DocumentNumber::count();
        $this->assertDraftQueue(7, 3);
        $list = Livewire::test(ListCertificateQueue::class)
            ->assertSee('Confirme a classificação da execução.')->assertTableActionDisabled('start', $blocked)
            ->assertTableActionVisible('continue', $this->item)->assertTableActionHidden('start', $this->item)
            ->assertTableActionEnabled('start', $ready)->assertSee('MAN-DOC')
            ->filterTable('state', 'draft')->assertCountTableRecords(3)
            ->filterTable('state', 'not_started')->assertCountTableRecords(7)
            ->searchTable('MAN-DOC')->assertCountTableRecords(7)->searchTable('Inexistente')->assertCountTableRecords(0);
        $this->assertDoesNotMatchRegularExpression('/suggested_price|unit_price|grand_total/', $list->html(false).json_encode($list->snapshot));
        $this->assertSame(3, Certificate::count());
        $this->assertSame($numbers, DocumentNumber::count());
        try {
            $drafts->create($actor, $blocked->id);
            $this->fail('Classificação ausente aceita');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('execution_item_id', $exception->errors());
        }
        Livewire::test(ListCertificateQueue::class)->callTableAction('start', $ready)->assertRedirect();
        $this->assertSame(1, $ready->certificates()->count());
        $this->assertDraftQueue(6, 4);
        app(ReviewCertificate::class)->submit($actor, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
        $this->assertDraftQueue(6, 3);
        $this->anotherItem();
        $this->anotherItem();
        $this->assertDraftQueue(8, 3);
        Livewire::test(ListCertificateQueue::class)->call('gotoPage', 2)->assertCanSeeTableRecords([$second]);
    }

    public function test_returned_items_come_first_and_only_explicit_reopening_moves_them_to_drafts(): void
    {
        Storage::fake('private');
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $review = app(ReviewCertificate::class);
        $second = $this->anotherItem();
        foreach ([$this->item, $second] as $item) {
            $certificate = $this->completeDraft(item: $item);
            $revision = $review->submit($actor, $certificate, $certificate->workingRevision->workflowFingerprint());
            $this->activate($reviewer);
            $revision = $review->returnForCorrection($reviewer->user, $certificate, $revision->workflowFingerprint(), 'Corrigir os padrões do item '.$item->id);
            $this->activate($this->member);
        }
        for ($i = 0; $i < 3; $i++) {
            app(SaveCertificateDraft::class)->create($actor, $this->anotherItem()->id);
        }
        for ($i = 0; $i < 7; $i++) {
            $this->anotherItem();
        }
        $this->assertDraftQueue(7, 3, 2);
        $queue = Livewire::test(ListCertificateQueue::class)
            ->assertTableActionVisible('reopen', $second)->assertTableActionHidden('continue', $second)
            ->assertSee('Corrigir os padrões do item '.$second->id);
        $this->assertSame([$second->id, $this->item->id], $queue->instance()->getTableRecords()->getCollection()->take(2)->modelKeys());
        $queue->filterTable('state', 'returned')->assertCountTableRecords(2)
            ->filterTable('state', 'draft')->assertCountTableRecords(3)
            ->filterTable('state', 'not_started')->assertCountTableRecords(7);
        $queue = Livewire::test(ListUnpublishedCertificates::class)->mountTableAction('reopen', $second)->assertSet('returnFingerprint', $revision->workflowFingerprint());
        $this->assertSame('returned', $revision->refresh()->status);
        $queue->callMountedTableAction()->assertRedirect(CertificateResource::getUrl('edit', [
            'record' => $certificate, 'origem' => 'certificados', 'lista' => 'unpublished',
        ]));
        $this->assertSame('draft', $revision->refresh()->status);
        $this->assertDraftQueue(7, 4, 1);
        $this->assertSame('Corrigir os padrões do item '.$second->id, $revision->latestReturn->reason);
        $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $this->member->tenant_id)->where('action', 'certificate.correction_started')->count());
        $review->submit($actor, $certificate, $revision->workflowFingerprint());
        $this->assertDraftQueue(7, 3, 1);
        $this->assertSame(2, $revision->files()->count());
    }

    public function test_obligation_survives_missing_configuration_and_rechecks_eligibility_on_creation(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $item = $this->anotherItem(['service_id' => Service::factory()->create(['requires_document' => false])->id]);
        $this->assertDraftQueue(2, 0);
        Livewire::test(ListCertificateQueue::class)->assertSee('Configure o documento esperado')->assertTableActionDisabled('start', $item);
        // MySQL prevents persisting a performed item without a date.
        $missingDate = $item->fresh();
        $missingDate->performed_on = null;
        $this->assertSame('Informe a data de execução.', (new CertificateDraftEligibility)->blockingReason($missingDate));
        $this->expectException(ValidationException::class);
        app(SaveCertificateDraft::class)->create($this->member->user, $item->id);
    }

    public function test_draft_queue_respects_final_dispositions_permissions_and_tenant(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $this->roleFor($this->member, PermissionKey::WorkOrdersReconcile);
        $order = $this->item->execution->workOrder;
        $action = app(RecordFinalDisposition::class);
        $data = ['disposition' => 'waived', 'reason' => 'Dispensa fictícia', 'authorized_by_name' => 'Cliente fictício', 'method' => 'email', 'reference' => 'DEMO', 'occurred_at' => '2025-01-04 09:00:00'];
        $action->execute($actor, $order, $order->current_released_revision_id, 'document', $this->item->id, $data);
        $this->assertDraftQueue(0, 0);
        $action->reverse($actor, $order, 'document', DocumentDisposition::sole()->id, 'Correção fictícia');
        $this->assertDraftQueue(1, 0);
        app(SaveCertificateDraft::class)->create($actor, $this->item->id);
        $action->execute($actor, $order, $order->current_released_revision_id, 'document', $this->item->id, $data);
        $this->assertDraftQueue(0, 0);
        $this->anotherItem();
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $this->activate($reviewer);
        $this->actingAs($reviewer->user);
        Livewire::test(Overview::class)->assertDontSee('Certificados não publicados')->assertDontSee('Para conferir');
        $this->assertSame(['to_check' => 'Para conferir'], (new CertificateWorkQueue($reviewer->user))->states);
        Livewire::withQueryParams(['filters' => ['state' => ['value' => 'draft']]])->test(ListUnpublishedCertificates::class)->assertCountTableRecords(0);
        Livewire::withQueryParams(['filters' => ['state' => ['value' => 'draft']]])->test(ListCertificateQueue::class)->assertForbidden();
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesDraft);
        $this->actingAs($other->user);
        Filament::setTenant($other->tenant);
        $this->assertDraftQueue(0, 0);
    }

    public function test_certificate_queues_remain_available_outside_the_overview_and_keep_the_published_revision_visible(): void
    {
        Storage::fake('private');
        Queue::fake();
        $member = $this->member;
        $actor = $member->user;
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision,
            PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish,
            PermissionKey::CertificatesRevise, PermissionKey::CertificatesCancel);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        $admin = $this->reviewer(PermissionKey::TechnicalAuthorizationsManage);
        $this->activate($admin);
        foreach ([$signer, $member] as $technician) {
            app(ManageTechnicalAuthorization::class)->grant($admin->user, $technician, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        }
        $this->activate($member);
        Livewire::test(Overview::class)->assertDontSee('Pendências prioritárias')->assertDontSee('Ver todas as filas')
            ->assertDontSee('Certificados não publicados')->assertDontSee('Certificados publicados')->assertDontSee('Nos últimos 30 dias');
        $check = function (array $counts, int $published = 0, int $recent = 0) {
            $states = ['not_started', 'draft', 'returned', 'to_check', 'my_approval', 'approved'];
            $this->assertSame(array_combine($states, $counts), (new CertificateWorkQueue(auth()->user()))->counts());
            Livewire::test(ListUnpublishedCertificates::class)->assertCountTableRecords(array_sum($counts));
            Livewire::test(ListPublishedCertificates::class)->assertCountTableRecords($published)
                ->filterTable('recent_publications')->assertCountTableRecords($recent);
            foreach (array_combine($states, $counts) as $state => $count) {
                if ($count) {
                    Livewire::test(ListUnpublishedCertificates::class)->filterTable('state', $state)->assertCountTableRecords($count);
                }
            }
            Livewire::withQueryParams([]);
        };
        $check([1, 0, 0, 0, 0, 0]);
        $certificate = $this->completeDraft();
        $check([0, 1, 0, 0, 0, 0]);
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($actor, $certificate, $certificate->workingRevision->workflowFingerprint());
        $check([0, 0, 0, 1, 0, 0]);
        Livewire::test(ListCertificateQueue::class)->assertCountTableRecords(0);
        Livewire::test(ListUnpublishedCertificates::class)->assertTableActionHidden('continue', $this->item)
            ->assertTableActionHidden('start', $this->item)->assertTableActionVisible('open', $this->item);
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $this->activate($member);
        $check([0, 0, 0, 0, 1, 0]);
        $this->activate($signer);
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->activate($member);
        $this->anotherItem();
        $check([1, 0, 0, 0, 0, 1]);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($actor, $certificate, $revision->workflowFingerprint());
        $publish->process($actor, $request->id, $request->request_key);
        $check([1, 0, 0, 0, 0, 0], 1, 1);
        $this->travel(31)->days(fn () => $check([1, 0, 0, 0, 0, 0], 1, 0));
        app(CreateCertificateRevision::class)->execute($actor, $certificate, $revision->id, 'Revisão de teste');
        $check([1, 1, 0, 0, 0, 0], 1, 1);
        Livewire::test(ListPublishedCertificates::class)->searchTable('MAN-DOC')
            ->assertCanSeeTableRecords([$certificate])->assertSee('Publicado')->assertSee('/revisions/'.$revision->revision_no.'/edit');
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesDraft);
        $this->actingAs($other->user);
        Filament::setTenant($other->tenant);
        Livewire::test(ListUnpublishedCertificates::class)->assertCountTableRecords(0);
        Livewire::test(ListPublishedCertificates::class)->assertCountTableRecords(0);
        $this->activate($member);
        $this->actingAs($actor);
        Filament::setTenant($member->tenant);
        app(CancelCertificateRevision::class)->execute($actor, $certificate, $revision->id, 'Cancelamento de teste');
        $check([1, 1, 0, 0, 0, 0]);
    }

    public function test_portal_publication_options_are_applied_only_after_success_and_stale_changes_are_rejected(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $contact = app(ManageCustomers::class)->saveContact($this->member->user, Customer::sole(), null, ['name' => 'Bruno', 'email' => 'bruno@example.test']);
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish, PermissionKey::CustomersManage);
        $this->activate($publisher);
        $this->actingAs($actor = $publisher->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tenant);
        $access = app(CertificateAccess::class);
        $state = $access->state($actor, $certificate);
        $this->assertTrue($state['available']);
        $publication = app(PublishCertificateRevision::class);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])->mountAction('publish')->assertSet('mountedActions.0.data.available', true)->assertSet('mountedActions.0.data.notify', false);
        $form = Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])->mountAction('publish')
            ->set('mountedActions.0.data.authorized', [$contact->id])
            ->callAction(TestAction::make('createOption')->schemaComponent('authorized', 'mountedActionSchema0'), ['name' => 'Carla', 'email' => 'carla@example.test']);
        $carla = CustomerContact::query()->where('email', 'carla@example.test')->sole();
        $state = $access->state($actor, $certificate);
        $form->assertSet('mountedActions.0.data.snapshot', $state['snapshot'])->assertSet('mountedActions.0.data.authorized', fn ($ids) => in_array($contact->id, $ids) && in_array($carla->id, $ids));
        $form->set('mountedActions.0.data.available', false)->callMountedAction()->assertHasNoErrors();
        $request = $revision->publicationRequests()->sole();
        $this->assertDatabaseMissing('portal_certificate_grants', ['certificate_id' => $certificate->id]);
        $this->activate($publisher);
        $publication->process($actor, $request->id, $request->request_key);
        $this->assertSame('completed', $request->refresh()->status, $request->failure_message ?? '');
        $state = $access->state($actor, $certificate->refresh());
        $this->assertFalse($state['available']);
        $this->assertSame([$contact->id, $carla->id], $state['granted']);
        $this->assertDatabaseMissing('portal_certificate_deliveries', ['certificate_id' => $certificate->id]);
        Livewire::test(ListPublishedCertificates::class)->assertSee('Retido')->assertTableActionVisible('portal_replace', $certificate)->mountTableAction('portal_replace', $certificate)->assertSet('mountedActions.0.data.snapshot', $state['snapshot']);
        $snapshot = [$certificate->id => $state['snapshot']];
        $access->change($actor, $snapshot, 'release');
        $this->assertTrue($access->state($actor, $certificate)['available']);
        Livewire::test(ListPublishedCertificates::class)->callTableAction('portal_send', $certificate, ['authorized' => [$contact->id]])->assertHasNoTableActionErrors();
        $delivery = DB::table('portal_certificate_deliveries')->where('certificate_id', $certificate->id);
        $this->assertSame('pending', $delivery->sole()->status);
        $delivery->update(['status' => 'failed']);
        Livewire::test(ListPublishedCertificates::class)->mountTableAction('portal_send', $certificate)->set('mountedActions.0.data.retry', true)->assertSet('mountedActions.0.data.authorized', fn ($ids) => in_array($contact->id, $ids));
        app(ManageCustomers::class)->saveContact($actor, Customer::sole(), $contact, ['name' => 'Bruno', 'email' => 'bruno.novo@example.test']);
        Livewire::test(ListPublishedCertificates::class)->mountTableAction('portal_send', $certificate)
            ->assertMountedActionModalSee(['Bruno · Cadastro alterado desde o envio', 'Confira os endereços atuais.'])
            ->assertMountedActionModalDontSee('E-mail · Bruno · bruno.novo@example.test')
            ->fillForm(['retry' => true])->assertSet('mountedActions.0.data.authorized', fn ($ids) => in_array($contact->id, $ids));
        Livewire::test(ListPublishedCertificates::class)->callTableBulkAction('portal_remove', [$certificate], ['authorized' => [$contact->id]])->assertHasNoTableBulkActionErrors();
        $this->assertSame([$carla->id], $access->state($actor, $certificate)['granted']);
        $this->expectException(ValidationException::class);
        $access->change($actor, $snapshot, 'remove', [$contact->id]);
    }

    public function test_archive_import_never_takes_over_an_internal_number_even_after_cancellation(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $member = $this->reviewer(PermissionKey::CertificatesPublish, PermissionKey::CertificatesCancel, PermissionKey::CertificatesImportExisting);
        $this->activate($member);
        $actor = $member->user;
        $publication = app(PublishCertificateRevision::class);
        $request = $publication->request($actor, $certificate, $revision->workflowFingerprint());
        $publication->process($actor, $request->id, $request->request_key);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Acervo ficticio');
        $bytes = $pdf->Output('S');
        foreach (['published', 'cancelled'] as $status) {
            if ($status === 'cancelled') {
                app(CancelCertificateRevision::class)->execute($actor, $certificate->refresh(), $revision->id, 'Cancelamento de teste');
            }
            try {
                app(ImportExistingCertificate::class)->execute($actor, [
                    'customer_id' => $certificate->customer_id, 'number' => $certificate->number->display_number,
                    'revision' => '03', 'expected_revision_id' => $certificate->refresh()->current_published_revision_id,
                    'classification' => 'non_accredited', 'issue_date' => '2025-01-01',
                    'pdf' => UploadedFile::fake()->createWithContent('acervo.pdf', $bytes),
                ]);
                $this->fail('A importação substituiu uma identidade interna.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey('number', $failure->errors());
            }
            $this->assertSame($status, $certificate->revisions()->sole()->status);
        }
    }

    public function test_equipment_movement_requires_current_publication_and_independent_physical_return(): void
    {
        Storage::fake('private');
        Queue::fake();
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::AssetsViewMovement, PermissionKey::CustodyRecord, PermissionKey::CertificatesCancel);
        $order = WorkOrder::findOrFail($this->item->work_order_id);
        $event = fn (AssetCustodyEventType $type) => app(RecordAssetCustody::class)->execute($actor, $order, (string) Str::uuid(), $type, [
            'asset_ids' => [$this->asset->id], 'occurred_at' => '2025-01-03 09:00:00',
        ]);
        $movement = app(AssetMovement::class);
        $event(AssetCustodyEventType::Received);
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $this->assertSame(1, $movement->counts($actor)['awaiting_certification']);
        $this->assertSame(0, $movement->counts($actor)['certified']);

        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->activate($this->member);
        $this->assertSame(0, $movement->counts($actor)['awaiting_certification']);
        $this->assertSame($this->asset->id, $movement->query($actor, 'certified')->sole()->id);
        $this->assertSame(0, $movement->counts($actor)['awaiting_return']);

        app(CancelCertificateRevision::class)->execute($actor, $certificate->refresh(), $revision->id, 'Revisão de teste');
        $this->assertSame(0, $movement->counts($actor)['certified']);
        $this->assertSame(1, $movement->counts($actor)['awaiting_certification']);
        $event(AssetCustodyEventType::Returned);
        $this->assertSame(0, $movement->counts($actor)['inside']);
        $this->assertSame(0, $movement->counts($actor)['awaiting_certification']);
    }

    public function test_cancelled_current_revision_preserves_history_and_requires_new_publication(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $certificate = $this->approveNumberedCertificate();
        $original = $certificate->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $original->workflowFingerprint());
        $publish->process($publisher->user, $request->id, $request->request_key);
        $original->refresh();
        $certificate->refresh();
        $originalFile = $original->finalPdf;
        $originalBytes = Storage::disk('private')->get($originalFile->storage_key);
        $originalHash = $original->content_hash;
        $numberId = $certificate->document_number_id;
        $cancel = app(CancelCertificateRevision::class);
        $this->assertDenied(fn () => $cancel->execute($publisher->user, $certificate, $original->id, 'Motivo fictício'));
        $this->activate($this->member);
        $this->roleFor($this->member, PermissionKey::CertificatesRevise, PermissionKey::CertificatesCancel);
        $actor = $this->member->user;
        $create = app(CreateCertificateRevision::class);
        $this->assertSame(0, (new CertificateWorkQueue($this->member->user, draftsOnly: true))->query()->count());
        $draft = $create->execute($actor, $certificate, $original->id, 'Correção em elaboração');
        $this->assertSame(['not_started' => 0, 'draft' => 1, 'returned' => 0], (new CertificateWorkQueue($this->member->user, draftsOnly: true))->counts());
        try {
            $cancel->execute($actor, $certificate, $draft->id, 'Não é publicado');
            $this->fail('Draft cancelled as published');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('reason', $failure->errors());
        }
        $number = $certificate->number->display_number;
        $customer = $this->asset->customer;
        $email = 'portal-historico-'.Str::random(8).'@example.test';
        $password = 'SenhaFicticia#2026';
        $contact = $customer->contacts()->create(['name' => 'Cliente fictício', 'email' => $email]);
        DB::table('customer_contacts')->where('id', $contact->id)->update(['portal_full_access' => true]);
        $invite = parse_url(app(ManageCustomerPortal::class)->issue($actor, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        $this->post(route('portal.claim', ['tenant' => $tenant->slug]), ['token' => $invite, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->post(route('portal.authenticate', ['tenant' => $tenant->slug]), ['email' => $email, 'password' => $password])->assertRedirect();
        $this->post(route('portal.batch.prepare', ['tenant' => $tenant->slug]), ['revisions' => [$original->id]])->assertOk();
        $batch = DB::table('portal_download_batches')->sole();
        $batchUrl = route('portal.batch.download', ['tenant' => $tenant->slug, 'identifier' => $batch->identifier]);
        $this->activate($this->member);
        $cancelled = $cancel->execute($actor, $certificate, $original->id, 'Motivo fictício');
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNull($certificate->refresh()->current_published_revision_id);
        $this->get($batchUrl)->assertNotFound()->assertSee('Lote indisponível');
        $this->activate($this->member);
        $this->assertSame('draft', $draft->refresh()->status);
        $this->assertSame($originalHash, $cancelled->content_hash);
        $this->assertSame($originalBytes, Storage::disk('private')->get($originalFile->storage_key));
        $this->assertSame($numberId, $certificate->document_number_id);
        $this->assertSame($cancelled->id, $cancel->execute($actor, $certificate, $original->id, 'Motivo fictício')->id);
        $this->assertSame(1, $cancelled->reviewEvents()->where('event_type', 'cancelled')->count());
        $this->assertNull($this->item->fresh()->confirmedDueRecord());
        $this->assertTrue($actor->can('download', $originalFile));
        $this->get($original->verification_url)->assertOk()->assertSee('Certificado cancelado')->assertDontSee('Motivo fictício')->assertDontSee('Certificado vigente');
        $this->activate($this->member);
        $this->assertSame($draft->id, $create->execute($actor, $certificate, $original->id, 'Correção em elaboração')->id);
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($actor, $certificate, $draft->workflowFingerprint());
        $this->assertNotSame($original->public_token, $revision->public_token);
        $this->get($revision->verification_url)->assertNotFound();
        $this->activate($this->member);
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish);
        app(ManageTechnicalAuthorization::class)->grant($actor, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $request = $publish->request($signer->user, $certificate, $revision->workflowFingerprint());
        $publish->process($signer->user, $request->id, $request->request_key);
        $this->assertSame('published', $revision->refresh()->status);
        $this->assertSame('cancelled', $original->refresh()->status);
        $this->assertSame($revision->id, $certificate->refresh()->current_published_revision_id);
        $this->assertSame($numberId, $certificate->document_number_id);
        $this->assertNull($original->superseded_by_revision_id);
        $this->get($original->verification_url)->assertOk()->assertSee('Certificado cancelado');
        $this->get($revision->verification_url)->assertOk()->assertSee('Certificado vigente');
        $this->activate($this->member);
        $this->assertSame($revision->id, $this->item->fresh()->confirmedDueRecord()->certificate_revision_id);
        $cancel->execute($actor, $certificate, $revision->id, 'Cancelamento independente da revisão nova');
        $this->assertNull($certificate->refresh()->current_published_revision_id);
        $this->assertSame(0, $certificate->revisions()->where('status', 'published')->count());
        $this->assertSame(0, (new CertificateWorkQueue($this->member->user, draftsOnly: true))->query()->count());
        $this->assertSame($certificate->id, app(SaveCertificateDraft::class)->create($actor, $this->item->id)->id);
        $this->assertSame(0, (new CertificateWorkQueue($this->member->user, draftsOnly: true))->query()->count());
        $new = $create->execute($actor, $certificate, $revision->id, 'Nova emissão após cancelamento');
        $this->assertSame(2, $new->revision_no);
        $this->assertSame('draft', $new->status);
        $this->assertSame('cancelled', $original->refresh()->status);
        $this->assertSame('cancelled', $revision->refresh()->status);

        $this->get(route('portal.certificates', ['tenant' => $tenant->slug]))->assertOk()->assertDontSee($number);
        $this->get(route('portal.certificates', ['tenant' => $tenant->slug, 'view' => 'history']))->assertNotFound();
        $this->get(route('portal.certificate-detail', ['tenant' => $tenant->slug, 'revision' => $original->id]))->assertNotFound();
        $this->get(route('portal.certificate-detail', ['tenant' => $tenant->slug, 'revision' => $new->id]))->assertNotFound();
        $this->get(route('portal.download', ['tenant' => $tenant->slug, 'revision' => $original->id]))->assertNotFound();

    }

    public function test_revising_a_published_certificate_preserves_current_version_until_atomic_replacement(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $certificate = $this->approveNumberedCertificate();
        $original = $certificate->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $original->workflowFingerprint());
        $publish->process($publisher->user, $request->id, $request->request_key);
        $original->refresh();
        $certificate->refresh();
        $oldFile = $original->finalPdf;
        $oldBytes = Storage::disk('private')->get($oldFile->storage_key);
        $oldHash = $original->content_hash;
        $numberId = $certificate->document_number_id;
        $oldToken = $original->public_token;
        $create = app(CreateCertificateRevision::class);
        $this->assertDenied(fn () => $create->execute($publisher->user, $certificate, $original->id, 'Correção fictícia'));
        $this->activate($this->member);
        $latestItem = $this->item;
        $actor = $this->member->user;
        $lateOrder = WorkOrderFixture::accepted($actor, ['customer_id' => $this->asset->customer_id, 'direct_reason' => 'Lançamento tardio fictício', 'scope' => 'Serviço anterior', 'coordinator_membership_id' => $this->member->id, 'items' => [['service_id' => $latestItem->service_id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']]]);
        $lateOrder = app(ReleaseWorkOrder::class)->execute($actor, $lateOrder, $lateOrder->fingerprint());
        $this->item = app(RecordExecutionItem::class)->create($actor, $lateOrder, (string) Str::uuid(), ['planned_item_id' => $lateOrder->releasedRevision->items()->sole()->id, 'service_id' => $latestItem->service_id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'mode' => 'laboratory', 'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-02', 'technical' => ['procedure' => 'Procedimento fictício', 'results' => 'Valores anteriores'], 'next_intervention' => ['next_due_date' => '2028-02-03', 'source' => 'customer']]);
        $lateCertificate = $this->approveNumberedCertificate('2028-02-03');
        $lateRevision = $lateCertificate->workingRevision()->sole();
        $this->activate($publisher);
        $lateRequest = $publish->request($publisher->user, $lateCertificate, $lateRevision->workflowFingerprint());
        $publish->process($publisher->user, $lateRequest->id, $lateRequest->request_key);
        $this->assertSame('published', $lateRevision->refresh()->status);
        $this->item = $latestItem;
        $this->activate($this->member);
        $currentDue = app(CurrentDueDateQuery::class)->forAsset($actor, $this->asset)->sole();
        $this->assertSame($latestItem->id, $currentDue['item']->id);
        $this->assertSame('2027-02-03', $currentDue['definition']['next_due_date']);

        $this->roleFor($this->member, PermissionKey::CertificatesRevise);
        $actor = $this->member->user;
        $draft = $create->execute($actor, $certificate, $original->id, 'Correção fictícia');
        $this->assertSame($draft->id, $create->execute($actor, $certificate, $original->id, 'Correção fictícia')->id);
        $this->assertSame('draft', $draft->status);
        $this->assertSame(1, $draft->revision_no);
        $this->assertSame($original->id, $draft->base_revision_id);
        $this->assertSame($original->id, $certificate->refresh()->current_published_revision_id);
        $this->assertSame('published', $original->refresh()->status);
        $this->assertNull($draft->public_token);
        $this->assertSame($original->technical_snapshot, $draft->technical_snapshot);
        $this->get($original->verification_url)->assertOk()->assertSee('Certificado vigente');
        $this->activate($this->member);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tenant);
        $progress = app(CaseFlowProgress::class)->execution(WorkOrder::findOrFail($latestItem->work_order_id));
        $this->assertSame(['total' => 1, 'published' => 1, 'states' => [], 'corrections' => 1], $progress['certificates']);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id, 'revision' => 0])->assertSee('Vigente')->assertActionHidden('createRevision')->assertActionVisible('download');
        $technical = $draft->technical_snapshot;
        $technical['observations'] = 'Correção fictícia de observações';
        $draft = app(SaveCertificateDraft::class)->save($actor, $certificate, $draft->content_hash, ['issue_date' => $draft->issue_date->toDateString(), 'technical' => $technical, 'next_intervention' => ['next_due_date' => '2027-03-03', 'source' => 'customer']]);
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($actor, $certificate, $draft->workflowFingerprint());
        $this->assertNotSame($oldToken, $revision->public_token);
        $this->assertSame($numberId, $certificate->refresh()->document_number_id);
        $this->assertSame($original->id, $certificate->current_published_revision_id);
        $this->get($revision->verification_url)->assertNotFound();
        $this->activate($this->member);
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish);
        app(ManageTechnicalAuthorization::class)->grant($actor, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $candidate = $revision->candidate;
        $bytes = Storage::disk('private')->get($candidate->storage_key);
        $request = $publish->request($signer->user, $certificate, $revision->workflowFingerprint());
        Storage::disk('private')->put($candidate->storage_key, 'invalido');
        $publish->process($signer->user, $request->id, $request->request_key);
        $this->assertSame('failed', $request->refresh()->status);
        $this->assertSame('published', $original->refresh()->status);
        $this->assertSame($original->id, $certificate->refresh()->current_published_revision_id);
        Storage::disk('private')->put($candidate->storage_key, $bytes);
        $retry = $publish->request($signer->user, $certificate, $revision->workflowFingerprint());
        $publish->process($signer->user, $retry->id, $retry->request_key);
        $this->assertSame('published', $revision->refresh()->status);
        $this->assertSame('superseded', $original->refresh()->status);
        $this->assertSame($revision->id, $original->superseded_by_revision_id);
        $this->assertSame($revision->id, $certificate->refresh()->current_published_revision_id);
        $this->assertSame($oldHash, $original->content_hash);
        $this->assertSame($oldBytes, Storage::disk('private')->get($oldFile->storage_key));
        $this->assertSame($bytes, Storage::disk('private')->get($revision->finalPdf->storage_key));
        $this->assertSame(1, $certificate->revisions()->where('status', 'published')->count());
        $this->assertSame(1, $original->reviewEvents()->where('event_type', 'superseded')->count());
        $this->assertTrue($signer->user->can('download', $oldFile));
        $this->get($original->verification_url)->assertOk()->assertSee('Certificado substituído')->assertDontSee('Certificado vigente');
        $this->get($revision->verification_url)->assertOk()->assertSee('Certificado vigente');
        $this->activate($this->member);
        $this->assertSame($revision->id, $this->item->fresh()->confirmedDueRecord()->certificate_revision_id);
        $this->assertSame('2027-03-03', app(CurrentDueDateQuery::class)->forAsset($actor, $this->asset)->sole()['definition']['next_due_date']);
        $this->activate($signer);
        $previousRequest = $original->publicationRequests()->where('status', 'completed')->sole();
        $this->assertSame($previousRequest->id, $publish->request($signer->user, $certificate, $original->workflowFingerprint(), $original->id)->id);
    }

    public function test_imported_pdf_identity_qr_and_exact_bytes_through_review_and_publication(): void
    {
        Storage::fake('private');
        Queue::fake();
        $actor = $this->member->user;
        $service = $this->item->service;
        app(SaveService::class)->execute($actor, $service, array_replace(SaveService::formData($service), ['native_template' => null]));
        $certificate = app(SaveCertificateDraft::class)->create($actor, $this->item->id);
        $draft = $certificate->draft()->sole();
        $this->assertSame('imported', $draft->generation_mode);
        $this->assertNull($draft->template_version_id);
        $metadata = ['issue_date' => '2025-01-04', 'technical' => ['observations' => 'PDF fictício externo']];
        $draft = app(SaveCertificateDraft::class)->save($actor, $certificate, $draft->content_hash, $metadata);
        $draft = $this->completeSpecifications($certificate, $draft);
        $draft = app(PrepareCertificateIdentification::class)->execute($actor, $certificate, $draft->workflowFingerprint());
        $number = $certificate->refresh()->number->display_number;
        $token = $draft->public_token;
        $this->assertTrue(Str::isUuid($token));
        $qr = app(QrCode::class)->encode($draft->verification_url);
        $this->actingAs($actor)->get(route('certificates.draft-qr', ['tenant' => $this->member->tenant->slug, 'certificate' => $certificate->id]))->assertOk()->assertHeader('Content-Type', 'image/png')->assertContent($qr);
        $this->activate($this->member);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, $number.' REV 00 DEMONSTRACAO');
        $qrPath = tempnam(sys_get_temp_dir(), 'send-qr-');
        try {
            file_put_contents($qrPath, $qr);
            $pdf->Image($qrPath, 20, 30, 30, 30, 'PNG');
            $bytes = $pdf->Output('S');
        } finally {
            unlink($qrPath);
        }
        $import = app(ImportCertificatePdf::class);
        $file = fn (string $content) => UploadedFile::fake()->createWithContent('externo-demo.pdf', $content);
        $marked = str_replace('%%EOF', "% /ByteRange [0 1 2 3]\n%%EOF", $bytes);
        $pending = $import->execute($actor, $certificate, $draft->workflowFingerprint(), $file($marked), true);
        $this->assertSame('requires_treatment', $pending->import_status);
        $this->assertSame($marked, Storage::disk('private')->get($pending->sourcePdf->storage_key));
        try {
            app(ReviewCertificate::class)->submit($actor, $certificate, $pending->workflowFingerprint());
            $this->fail('Incompatible PDF accepted for review');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $source = $import->execute($actor, $certificate, $pending->workflowFingerprint(), $file($bytes), true);
        $this->assertSame('ready', $source->import_status);
        $this->assertSame($token, $source->public_token);
        $this->assertSame($source->id, $import->execute($actor, $certificate, $source->workflowFingerprint(), $file($bytes), true)->id);
        $this->assertSame(2, $source->files()->where('purpose', 'source_pdf')->count());
        $metadata['technical']['observations'] = 'Metadados revistos';
        $changed = app(SaveCertificateDraft::class)->save($actor, $certificate, $source->content_hash, $metadata);
        try {
            app(ReviewCertificate::class)->submit($actor, $certificate, $changed->workflowFingerprint());
            $this->fail('Stale imported correspondence accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $source = $import->execute($actor, $certificate, $changed->workflowFingerprint(), $file($bytes), true);
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($actor, $certificate, $source->workflowFingerprint());
        $this->assertSame(hash('sha256', $bytes), $revision->candidate->sha256);
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish);
        app(ManageTechnicalAuthorization::class)->grant($actor, $signer, $service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($signer->user, $certificate, $revision->workflowFingerprint());
        $publish->process($signer->user, $request->id, $request->request_key);
        $revision->refresh();
        $this->assertSame('published', $revision->status);
        $this->assertSame($bytes, Storage::disk('private')->get($revision->finalPdf->storage_key));
        $this->assertSame(hash('sha256', $bytes), $revision->pdf_sha256);
        $this->assertSame(3, $revision->files()->where('purpose', 'source_pdf')->count());
        $sourceFile = $revision->sourcePdf;
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CertificatesDraft);
        $this->assertDenied(fn () => $import->execute($foreign->user, $certificate, $source->workflowFingerprint(), $file($bytes), true));
        $this->assertFalse($foreign->user->can('download', $sourceFile));
        $this->activate($this->member);
        $this->roleFor($this->member, PermissionKey::CertificatesRevise);
        $replacement = app(CreateCertificateRevision::class)->execute($actor, $certificate, $revision->id, 'Substituir PDF externo');
        $this->assertSame('imported', $replacement->generation_mode);
        $this->assertNull($replacement->source_pdf_file_id);
        $this->assertNull($replacement->public_token);
        $this->assertNull($replacement->template_version_id);
        $replacement = app(PrepareCertificateIdentification::class)->execute($actor, $certificate, $replacement->workflowFingerprint());
        $this->assertNotSame($revision->public_token, $replacement->public_token);
        $this->assertSame($revision->id, $certificate->refresh()->current_published_revision_id);
        $this->assertSame($bytes, Storage::disk('private')->get($sourceFile->storage_key));
    }

    public function test_imported_document_editor_prepares_identity_and_uploads_original(): void
    {
        Storage::fake('private');
        $actor = $this->member->user;
        $service = $this->item->service;
        app(SaveService::class)->execute($actor, $service, array_replace(SaveService::formData($service), ['native_template' => null]));
        $certificate = app(SaveCertificateDraft::class)->create($actor, $this->item->id);
        $draft = app(SaveCertificateDraft::class)->save($actor, $certificate, $certificate->draft->content_hash, ['issue_date' => '2025-01-04', 'technical' => ['observations' => 'Demonstração']]);
        $this->completeSpecifications($certificate, $draft);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $page = Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertSee('PDF externo')->assertSee('Preparar número e QR Code')->assertActionVisible('prepareIdentification')->assertActionHidden('importPdf')
            ->callAction('prepareIdentification')->assertHasNoActionErrors()
            ->assertActionVisible('downloadQr')->assertActionVisible('importPdf')->assertActionHidden('submit');
        $draft = $certificate->draft()->sole();
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'PDF FICTICIO');
        $bytes = $pdf->Output('S');
        $page->callAction('importPdf', data: ['pdf' => UploadedFile::fake()->createWithContent('original.pdf', $bytes), 'identity_confirmed' => true])
            ->assertHasNoActionErrors()->assertSee('PDF importado e identidade informada')->assertActionVisible('submit');
        $preview = route('certificates.draft-preview', ['tenant' => $this->member->tenant->slug, 'certificate' => $certificate->id, 'revision' => 0]);
        $this->get($preview)->assertOk()->assertContent($bytes);
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $page->set('data.issue_date', '2025-01-05')->call('save')->assertHasNoFormErrors()
            ->assertActionHidden('submit')->assertSee('Os dados do documento mudaram')->assertSee('Baixar original preservado');
        $this->get($preview)->assertNotFound();
        $this->activate($this->member);
        $this->assertSame($bytes, Storage::disk('private')->get($draft->refresh()->sourcePdf->storage_key));
    }

    public function test_imported_individual_report_without_asset_uses_its_own_number_and_no_equipment_due_record(): void
    {
        Storage::fake('private');
        Queue::fake();
        $actor = $this->member->user;
        $numbering = $this->reviewer(PermissionKey::NumberingManage);
        $this->activate($numbering);
        app(ConfigureDocumentNumbering::class)->execute($numbering->user, DocumentType::Report, ['default' => array_replace(NumberingDefaults::format(DocumentType::Report), ['prefix' => 'DEMO-LAU-'])]);
        $this->activate($this->member);
        $service = app(SaveService::class)->execute($actor, null, [
            'name' => 'Inspeção fictícia sem equipamento', 'service_category_id' => $this->item->service->service_category_id, 'execution_modes' => 'laboratory',
            'compatibility_mode' => 'all', 'requires_asset' => false, 'asset_type_ids' => [], 'billing_unit' => 'unidade',
            'requires_document' => true, 'requires_technical_approval' => true, 'active' => true,
            'document_kinds' => array_fill_keys(['accredited', 'non_accredited', 'not_applicable'], 'report'),
        ]);
        $order = WorkOrderFixture::accepted($actor, [
            'customer_id' => $this->asset->customer_id, 'direct_reason' => 'Laudo fictício', 'scope' => 'Inspeção individual', 'coordinator_membership_id' => $this->member->id,
            'items' => [['service_id' => $service->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
        ]);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'planned_item_id' => $order->releasedRevision->items()->sole()->id, 'service_id' => $service->id,
            'quantity' => '1', 'mode' => 'laboratory', 'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
        ]);
        $certificate = app(SaveCertificateDraft::class)->create($actor, $item->id);
        $draft = app(SaveCertificateDraft::class)->save($actor, $certificate, $certificate->draft->content_hash, ['issue_date' => '2025-01-04', 'technical' => ['observations' => 'Laudo de demonstração']]);
        $draft = app(PrepareCertificateIdentification::class)->execute($actor, $certificate, $draft->workflowFingerprint());
        $this->assertSame('report', $certificate->document_kind);
        $this->assertSame(DocumentType::Report, $certificate->refresh()->number->document_type);
        $this->assertSame([], $draft->asset_snapshot);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, $certificate->number->display_number.' REV 00 LAUDO DE DEMONSTRACAO');
        $qrPath = tempnam(sys_get_temp_dir(), 'send-qr-');
        try {
            file_put_contents($qrPath, app(QrCode::class)->encode($draft->verification_url));
            $pdf->Image($qrPath, 20, 30, 30, 30, 'PNG');
            $bytes = $pdf->Output('S');
        } finally {
            unlink($qrPath);
        }
        $revision = app(ImportCertificatePdf::class)->execute($actor, $certificate, $draft->workflowFingerprint(), UploadedFile::fake()->createWithContent('laudo.pdf', $bytes), true);
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($actor, $certificate, $revision->workflowFingerprint());
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish);
        app(ManageTechnicalAuthorization::class)->grant($actor, $signer, $service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($signer->user, $certificate, $revision->workflowFingerprint());
        $publish->process($signer->user, $request->id, $request->request_key);
        $this->assertSame('published', $revision->refresh()->status);
        $this->assertSame(0, ServiceDueRecord::query()->where('certificate_revision_id', $revision->id)->count());
    }

    public function test_new_gauge_templates_keep_previous_version_pairs_and_reject_checksum_mismatch(): void
    {
        foreach (['accredited' => 1, 'non_accredited' => 5] as $classification => $previousVersion) {
            $current = PressureGaugeTemplate::version($classification);
            $this->assertSame($previousVersion + 8, $current->version_no);
            $this->assertSame(PressureGaugeTemplate::REFERENCE_RENDERER_V5, $current->renderer_key);
            $v4 = CertificateTemplateVersion::query()->where('template_key', $current->template_key)
                ->where('version_no', $previousVersion + 6)->sole();
            $this->assertSame(PressureGaugeTemplate::REFERENCE_RENDERER_V4, $v4->renderer_key);
            $this->assertTrue(PressureGaugeTemplate::forRendering($v4)->is($current));
            $numberedV4 = PressureGaugeTemplate::numberedVersion($v4);
            $this->assertTrue(PressureGaugeTemplate::forRendering($numberedV4)->is($numberedV4));
            $v3 = CertificateTemplateVersion::query()->where('template_key', $current->template_key)
                ->where('version_no', $previousVersion + 4)->sole();
            $this->assertSame(PressureGaugeTemplate::REFERENCE_RENDERER_V3, $v3->renderer_key);
            $this->assertTrue(PressureGaugeTemplate::forRendering($v3)->is($current));
            $numberedV3 = PressureGaugeTemplate::numberedVersion($v3);
            $this->assertTrue(PressureGaugeTemplate::forRendering($numberedV3)->is($numberedV3));
            $this->assertTrue(PressureGaugeTemplate::draftVersion($numberedV3)->is($v3));
            $v2 = CertificateTemplateVersion::query()->where('template_key', $current->template_key)
                ->where('version_no', $previousVersion + 2)->sole();
            $this->assertSame(PressureGaugeTemplate::REFERENCE_RENDERER_V2, $v2->renderer_key);
            $this->assertTrue($v2->is(PressureGaugeTemplate::draftVersion(PressureGaugeTemplate::numberedVersion($v2))));
            PressureGaugeTemplate::assertRenderer($current);

            $previous = CertificateTemplateVersion::query()->where('template_key', $current->template_key)
                ->where('version_no', $previousVersion)->sole();
            $this->assertSame(PressureGaugeTemplate::REFERENCE_RENDERER, $previous->renderer_key);
            PressureGaugeTemplate::assertRenderer($previous);
            $numbered = PressureGaugeTemplate::numberedVersion($previous);
            $this->assertSame($previous->id, PressureGaugeTemplate::draftVersion($numbered)->id);
            $this->assertSame($previous->renderer_checksum, $numbered->renderer_checksum);
        }

        $current->renderer_checksum = $previous->renderer_checksum;
        $this->expectException(ValidationException::class);
        PressureGaugeTemplate::assertRenderer($current);
    }

    public function test_numbered_sheet_keeps_the_qr_clear_of_the_number_and_the_client_address(): void
    {
        Storage::fake('private');
        $revision = $this->approveNumberedCertificate()->workingRevision()->sole();
        $overlaps = <<<'JS'
            (() => {
                const qr = document.querySelector('.qr').getBoundingClientRect();
                return [...document.querySelectorAll('.brand, .logo, h1, .issuer div, .client div')].filter(element => {
                    const range = document.createRange();
                    range.selectNodeContents(element);
                    const boxes = element.matches('img') ? [element.getBoundingClientRect()] : [...range.getClientRects()];
                    return boxes.some(box => box.left < qr.right && box.right > qr.left && box.top < qr.bottom && box.bottom > qr.top);
                }).map(element => element.textContent.trim() || 'logo').join(' | ') || 'none';
            })()
            JS;
        $png = base64_encode(app(QrCode::class)->encode($revision->verification_url));
        foreach (['sem logotipo' => null, 'com logotipo' => $png] as $case => $logo) {
            $html = view($revision->template->renderer_key, ['revision' => $revision, 'qr' => $png, 'logo' => $logo])->render();
            $shot = Browsershot::html($html)->setNodeModulePath(base_path('node_modules'))->windowSize(794, 1123);
            if ($chrome = config('documents.chrome_path')) {
                $shot->setChromePath($chrome);
            }
            $this->assertSame('none', $shot->evaluate($overlaps), $case);
        }
    }

    public function test_calibration_sheet_preserves_long_tables_and_uses_the_frozen_company_logo(): void
    {
        Storage::fake('private');
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CompanyManage);
        $files = app(PrivateFiles::class);
        $logo = $files->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->image('company.png', 120, 40));
        $certificate = app(SaveCertificateDraft::class)->create($actor, $this->item->id);
        $draft = $certificate->draft()->sole();
        $this->assertSame($logo->sha256, $draft->issuer_snapshot['logo']['sha256']);
        $files->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->image('other.png', 80, 40));
        $this->assertSame($logo->id, $draft->refresh()->issuer_snapshot['logo']['id']);
        $draft->technical_snapshot = [
            'indicated_unit' => 'bar', 'reference_unit' => 'kPa', 'si_unit' => 'MPa',
            'rows' => array_map(fn ($i) => ['indicated' => $i.',123', 'cycle_1_up' => '2,00'], range(1, 100)),
            'observations' => 'Fim dos resultados <teste>',
        ];
        $html = view($draft->template->renderer_key, ['revision' => $draft])->render();
        $this->assertStringContainsString('Fim dos resultados &lt;teste&gt;', $html);
        $this->assertStringNotContainsString('SEND LABORATÓRIO', $html);
        $this->assertStringNotContainsString('145,0377', $html);
        $bytes = app(PdfRenderer::class)->renderCertificateDraft($draft);
        $this->assertGreaterThan(1, app(PdfValidator::class)->inspect($bytes)->getPageCount());
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            $text = (new Process([$extractor, '-', '-'], input: $bytes))->mustRun()->getOutput();
            $this->assertGreaterThan(1, substr_count($text, 'PRESSÃO INDICADA'));
            $this->assertStringContainsString('100,123', $text);
            $this->assertStringContainsString('Fim dos resultados', $text);
        }
    }

    public function test_reference_accredited_template_requires_matching_technical_authorization_and_preserves_manual_values(): void
    {
        $this->member->tenant->update(['state_registration' => '001.234.567', 'trade_name' => 'Laboratório de teste']);
        Storage::fake('private');
        $actor = $this->member->user;
        $service = $this->item->service;
        app(SaveService::class)->execute($actor, $service, array_replace(SaveService::formData($service), ['native_accredited_template' => PressureGaugeTemplate::ACCREDITED_KEY]));
        $order = WorkOrderFixture::accepted($actor, [
            'customer_id' => $this->asset->customer_id, 'direct_reason' => 'Homologação acreditada fictícia', 'scope' => 'Calibração de manômetro', 'coordinator_membership_id' => $this->member->id,
            'items' => [['service_id' => $service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
        ]);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'planned_item_id' => $order->releasedRevision->items()->sole()->id,
            'service_id' => $service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'mode' => 'laboratory',
            'status' => 'performed', 'classification' => 'accredited', 'performed_on' => '2025-01-04',
        ]);
        $this->assertTrue(CertificateDraftEligibility::eligible($item));
        $this->assertTrue(CertificateDraftEligibility::query()->whereKey($item->id)->exists());
        $certificate = app(SaveCertificateDraft::class)->create($actor, $item->id);
        $draft = $certificate->draft()->sole();
        $this->assertSame(PressureGaugeTemplate::ACCREDITED_KEY, $draft->template->template_key);
        $this->assertSame('accredited', $draft->classification);
        $draft = app(SaveCertificateDraft::class)->save($actor, $certificate, $draft->content_hash, [
            'issue_date' => '2025-01-04',
            'technical' => [
                'procedure_description' => 'Procedimento fictício acreditado', 'temperature' => '22,50', 'humidity' => '54,5', 'temperature_variation' => '0,1',
                'calibrated_range' => '0 a 10 bar', 'si_unit' => 'MPa', 'indicated_unit' => 'bar', 'reference_unit' => 'bar', 'uncertainty_unit' => '%',
                'standards' => [['instrument' => 'Manômetro digital fictício', 'identifier' => 'PAD-DEMO', 'certificate_number' => 'REF-DEMO', 'laboratory' => 'Laboratório fictício', 'traceability' => 'REF-RASTRO']],
                'rows' => [['indicated_si' => '0,100', 'indicated' => '1,000', 'cycle_1_up' => '1,002', 'expanded_uncertainty' => '0,42', 'coverage_factor' => '2,05', 'effective_dof' => 'Infinito']],
                'hysteresis' => '0,26', 'curve_intercept' => '-0,01234567', 'curve_slope' => '0,99876543',
            ],
        ]);
        $draft = $this->completeSpecifications($certificate, $draft);
        $this->member->tenant->update(['state_registration' => null]);
        $html = view($draft->template->renderer_key, ['revision' => $draft])->render();
        $this->assertStringContainsString('Insc. Estadual: 001.234.567', $html);
        foreach (['Acreditado', 'RASCUNHO — SEM VALIDADE TÉCNICA', 'aguardam homologação técnica', '0,100', '0,42', '-0,01234567', '0,99876543', 'REF-RASTRO', 'Infinito'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsStringIgnoringCase('demonstração', $html);
        $this->assertStringNotContainsString('CAL 0771', $html);
        $this->assertSame('0,100', $draft->technical_snapshot['rows'][0]['indicated_si']);
        $review = app(ReviewCertificate::class);
        $candidate = $review->submit($actor, $certificate, $draft->workflowFingerprint());
        $this->assertSame(10, $candidate->template->version_no);
        $numbered = view($candidate->template->renderer_key, ['revision' => $candidate])->render();
        $this->assertStringContainsString('Insc. Estadual: 001.234.567', $numbered);
        $this->assertStringNotContainsStringIgnoringCase('demonstração', $numbered);
        $this->assertStringContainsString('SEM VALIDADE TÉCNICA', $numbered);
        $this->assertStringNotContainsString('RASCUNHO', $numbered);
        $this->assertSame(PressureGaugeTemplate::ACCREDITED_KEY, $candidate->template->template_key);
        $this->assertSame('accredited', $certificate->refresh()->number->format_snapshot['classification']);
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        app(ManageTechnicalAuthorization::class)->grant($actor, $signer, $service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $candidate = $review->check($signer->user, $certificate, $candidate->workflowFingerprint());
        $this->assertDenied(fn () => $review->approve($signer->user, $certificate, $candidate->workflowFingerprint()));
        $this->actingAs($signer->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $this->assertSame(0, (new CertificateWorkQueue($signer->user))->counts()['my_approval']);
        Livewire::test(ListUnpublishedCertificates::class)->assertCountTableRecords(0);
        $this->activate($this->member);
        $authorization = app(ManageTechnicalAuthorization::class)->grant($actor, $signer, $service, TechnicalClassification::Accredited, '2025-01-01');
        $this->activate($signer);
        $this->assertSame(1, (new CertificateWorkQueue($signer->user))->counts()['my_approval']);
        Livewire::test(ListUnpublishedCertificates::class)->assertCountTableRecords(1)->assertTableActionVisible('open', $item);
        Livewire::test(ListCertificates::class)->filterTable('workflow', 'my_approval')
            ->assertSee('Certificados que posso aprovar')->assertCanSeeTableRecords([$certificate]);
        $approved = $review->approve($signer->user, $certificate, $candidate->workflowFingerprint());
        $this->assertSame($authorization->id, $approved->approvedEvent->technical_authorization_id);
        $this->assertSame($approved->candidate->sha256, $approved->approvedEvent->pdf_sha256);
        $this->assertSame('approved', $approved->status);
        $this->assertAccreditedLabelWithoutDueDate($certificate);
    }

    public function test_legacy_draft_location_keeps_its_original_snapshot_until_the_text_changes(): void
    {
        $actor = $this->member->user;
        $action = app(SaveCertificateDraft::class);
        $certificate = $action->create($actor, $this->item->id);
        $revision = $certificate->draft()->sole();
        $revision->asset_snapshot = array_replace($revision->asset_snapshot, [
            'sector' => ['id' => 41, 'catalog_id' => 52, 'name' => 'ROV'],
            'location_detail' => 'Painel 02',
        ]);
        $revision->content_hash = CertificateContent::hash($revision);
        $revision->save();
        $revision->refresh();
        $input = ['customer_location_id' => $revision->asset_snapshot['installation']['id'], 'reason' => 'Conferência do local'];
        $same = $action->correctLocation($actor, $certificate, $revision->draftFingerprint(), $input + ['location_detail' => 'ROV – Painel 02']);
        $this->assertSame($revision->content_hash, $same->content_hash);
        $this->assertSame($revision->asset_snapshot, $same->asset_snapshot);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'certificate.location_corrected', 'subject_id' => $revision->id]);

        $changed = $action->correctLocation($actor, $certificate, $same->draftFingerprint(), $input + ['location_detail' => 'Painel 03']);
        $this->assertNotSame($revision->content_hash, $changed->content_hash);
        $this->assertNull($changed->asset_snapshot['sector']);
        $this->assertSame('Painel 03', $changed->asset_snapshot['location_detail']);
    }

    public function test_certificate_uses_execution_location_after_movement_and_allows_audited_correction(): void
    {
        $actor = $this->member->user;
        $customer = $this->asset->customer;
        $newLocation = app(ManageCustomers::class)->saveLocation($actor, $customer, null, ['name' => 'Outro navio', 'type' => 'vessel']);
        app(SaveAsset::class)->move($actor, [$this->asset->id], ['customer_location_id' => $newLocation->id]);
        $action = app(SaveCertificateDraft::class);
        $certificate = $action->create($actor, $this->item->id);
        $revision = $certificate->revisions()->sole();
        $this->assertSame('Navio fictício', $revision->asset_snapshot['installation']['name']);
        $this->assertNull($revision->asset_snapshot['sector'] ?? null);
        $this->assertSame('ROV – Painel 02', $revision->asset_snapshot['location_detail']);
        $this->assertSame('Rua fictícia', $revision->customer_snapshot['address']['street']);
        $html = view($revision->template->renderer_key, ['revision' => $revision])->render();
        $this->assertStringContainsString('Navio fictício', $html);
        $this->assertStringContainsString('ROV – Painel 02', $html);
        $this->assertStringNotContainsString('Outro navio', $html);
        $corrected = $action->correctLocation($actor, $certificate, $revision->content_hash, ['reason' => 'Conferência do registro', 'customer_location_id' => $newLocation->id]);
        $this->assertNotSame($revision->content_hash, $corrected->content_hash);
        $this->assertSame('Outro navio', $corrected->asset_snapshot['installation']['name']);
        $this->assertSame('Navio fictício', $this->item->fresh()->asset_snapshot['installation']['name']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'certificate.location_corrected', 'subject_id' => $revision->id]);
        $this->assertStringContainsString('-----', view($corrected->template->renderer_key, ['revision' => $corrected])->render());
    }

    public function test_service_period_reaches_the_certificate_and_survives_partial_edits_until_publication(): void
    {
        $actor = $this->member->user;
        $service = $this->item->service;
        $service->update(['recurrence_value' => 1, 'recurrence_unit' => 'years', 'recurrence_source' => 'procedure']);
        $order = $this->item->execution->workOrder;
        $item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'planned_item_id' => $this->item->planned_item_id, 'difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $this->item->id,
            'service_id' => $service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'mode' => 'laboratory',
            'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-04-10',
        ]);
        $service->update(['recurrence_value' => 2]);
        $action = app(SaveCertificateDraft::class);
        $certificate = $action->create($actor, $item->id);
        $draft = $certificate->draft()->sole();
        $this->assertSame('2026-04-10', $draft->next_due_date->toDateString());
        $this->assertSame('procedure', $draft->due_date_source);
        $saved = $action->save($actor, $certificate, $draft->content_hash, [
            'issue_date' => '2025-04-11', 'technical' => ['observations' => 'Conferência'],
        ]);
        $this->assertSame(1, $saved->recurrence_value);
        $this->assertSame('2026-04-10', $saved->next_due_date->toDateString());
        $this->assertNull($item->confirmedDueRecord());
        $this->assertFalse(app(CurrentDueDateQuery::class)->forAsset($actor, $this->asset)->sole()['confirmed']);
    }

    public function test_draft_identity_snapshots_manual_data_and_idempotency(): void
    {
        $actor = $this->member->user;
        $action = app(SaveCertificateDraft::class);
        $before = DocumentNumber::query()->count();
        $certificate = $action->create($actor, $this->item->id);
        $this->assertSame($certificate->id, $action->create($actor, $this->item->id)->id);
        $revision = $certificate->draft()->sole();
        $this->assertSame('draft', $revision->status);
        $this->assertSame('non_accredited', $revision->classification);
        $this->assertSame(0, $revision->revision_no);
        $this->assertSame(PressureGaugeTemplate::KEY, $revision->template->template_key);
        $this->assertSame('MAN-DOC', $revision->asset_snapshot['tag']);
        $this->assertSame('Valores manuais registrados', $revision->technical_snapshot['results_notes']);
        $this->assertSame('2027-02-03', $revision->next_due_date->toDateString());
        $this->assertNull($certificate->document_number_id);
        $this->assertSame($before, DocumentNumber::query()->count());

        app(SaveAsset::class)->execute($actor, $this->asset, ['customer_id' => $this->asset->customer_id, 'asset_type_id' => $this->asset->asset_type_id, 'tag' => 'MAN-ATUALIZADO']);
        $input = ['issue_date' => '2025-01-04', 'technical' => [
            'results_notes' => 'Valores manuais registrados',
            'indicated_unit' => 'bar',
            'standards' => [['identifier' => 'PAD-FICTÍCIO', 'certificate_number' => 'REF-001']],
            'rows' => [['indicated' => '5,000', 'cycle_1_up' => '5.001'], ['indicated' => '10,000', 'cycle_1_up' => '10.002']],
        ], 'next_intervention' => ['next_due_date' => '2027-02-03', 'source' => 'customer']];
        $initialHash = $revision->content_hash;
        $saved = $action->save($actor, $certificate, $initialHash, $input);
        $this->assertSame('MAN-DOC', $saved->asset_snapshot['tag']);
        $this->assertSame('5,000', $saved->technical_snapshot['rows'][0]['indicated']);
        $this->assertSame('5.001', $saved->technical_snapshot['rows'][0]['cycle_1_up']);
        $this->assertNotSame($initialHash, $saved->content_hash);
        $this->assertSame($saved->content_hash, $action->save($actor, $certificate, $saved->content_hash, $input)->content_hash);
        $input['technical']['rows'] = array_reverse($input['technical']['rows']);
        $reordered = $action->save($actor, $certificate, $saved->content_hash, $input);
        $this->assertNotSame($saved->content_hash, $reordered->content_hash);
        $this->assertSame('Valores manuais registrados', $this->item->currentTechnicalRecord->data['results']);
        $this->assertCount(1, $certificate->revisions);
        $this->assertDenied(fn () => $reordered->update(['status' => 'published']));
        $this->assertDenied(fn () => $certificate->delete());
        $this->assertDenied(fn () => CertificateTemplateVersion::query()->whereKey($saved->template_version_id)->update(['renderer_key' => 'pdf.demo-v1']));
        $this->expectException(ValidationException::class);
        $action->save($actor, $certificate, $initialHash, $input);
    }

    public function test_ineligible_and_cross_tenant_access_is_denied(): void
    {
        $actor = $this->member->user;
        $action = app(SaveCertificateDraft::class);
        $certificate = $action->create($actor, $this->item->id);
        $hash = $certificate->draft->content_hash;
        try {
            $action->save($actor, $certificate, $hash, ['technical' => ['rows' => [['indicated' => 'inválido']]]]);
            $this->fail('Invalid measurement accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('technical.rows.0.indicated', $failure->errors());
        }
        $this->assertSame($hash, $certificate->draft()->sole()->content_hash);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesDraft);
        $this->assertDenied(fn () => $action->create($other->user, $this->item->id));
        $this->assertDenied(fn () => $action->save($other->user, $certificate, $hash, ['technical' => []]));
        $this->assertSame(0, Certificate::query()->count());
        $this->actingAs($other->user);
        $this->get(route('certificates.draft-preview', ['tenant' => $other->tenant->slug, 'certificate' => $certificate->id]))->assertNotFound();
    }

    public function test_draft_editor_and_private_html_preview(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->item->work_order_id, 'item' => $this->item->id])->assertDontSee('Elaborar certificado');
        Livewire::test(ListCertificates::class)->callAction('createDraft', ['execution_item_id' => $this->item->id])->assertHasNoActionErrors()->assertRedirect();
        $certificate = Certificate::sole();
        $this->assertSame(0, $certificate->draft->revision_no);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertSee('MAN-DOC')->assertSee('Padrões e rastreabilidade')
            ->assertSee('Visualizar')->assertSeeHtml('data-certificate-sheets')->assertDontSee('Abrir PDF em nova aba')
            ->fillForm(['technical' => ['observations' => '<em>Registro manual</em>', 'procedure_description' => 'Procedimento fictício', 'rows' => [['indicated' => '1.000', 'cycle_1_up' => '1.002']]], 'next_intervention' => ['next_due_date' => null, 'source' => null]])
            ->call('save')->assertHasNoFormErrors();
        $revision = CertificateRevision::sole();
        $this->assertSame('1.000', $revision->technical_snapshot['rows'][0]['indicated']);
        $this->assertSame('2027-02-03', $revision->next_due_date->toDateString());
        $this->assertSame('Procedimento fictício PT-07', $revision->technical_snapshot['procedure_description']);
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldNotReceive('renderCertificateDraft'));
        $url = route('certificates.draft-preview', ['tenant' => $this->member->tenant->slug, 'certificate' => $certificate->id]);
        $response = $this->get($url.'?revision=0')->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertHeader('X-Certificate-Draft', $revision->workflowFingerprint())
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertHeaderMissing('Content-Disposition')
            ->assertSee('RASCUNHO — SEM VALIDADE TÉCNICA')->assertSee('MAN-DOC')
            ->assertSee('Procedimento fictício PT-07')->assertSee('1.002')->assertSee('<em>Registro manual</em>');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->get($url.'?revision=1')->assertNotFound();
        $this->get($url.'?revision[]=0')->assertNotFound();
        $this->activate($this->member);
        $this->assertNull($certificate->refresh()->document_number_id);
        $this->assertNull($revision->refresh()->public_token);
        $this->assertFalse($revision->files()->exists());
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($viewer, PermissionKey::ExecutionsRecord);
        $this->actingAs($viewer->user)->get($url)->assertForbidden();
        $this->activate($this->member);
        $this->assertSame('draft', $revision->refresh()->status);
    }

    public function test_classification_and_permissions_are_independent_from_execution(): void
    {
        $actor = $this->member->user;
        app(RecordExecutionItem::class)->update($actor, $this->item, app(RecordExecutionItem::class)->fingerprint($this->item), ['status' => 'performed', 'performed_on' => '2025-01-03', 'classification' => 'accredited']);
        $certificate = app(SaveCertificateDraft::class)->create($actor, $this->item->id);
        $this->assertSame('accredited', $certificate->draft->classification);
        $this->assertSame('imported', $certificate->draft->generation_mode);
        $this->assertNull($certificate->draft->template_version_id);
        $this->assertSame(1, Certificate::query()->count());
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::ExecutionsRecord);
        $this->assertDenied(fn () => app(SaveCertificateDraft::class)->create($member->user, $this->item->id));
    }

    private function completeDraft(bool $completeSpecifications = true, string $dueDate = '2027-02-03', ?ServiceExecutionItem $item = null): Certificate
    {
        $drafts = app(SaveCertificateDraft::class);
        $certificate = $drafts->create($this->member->user, ($item ?? $this->item)->id);
        $revision = $drafts->save($this->member->user, $certificate, $certificate->draft->content_hash, [
            'issue_date' => '2025-01-04',
            'next_intervention' => ['next_due_date' => $dueDate, 'source' => 'customer'],
            'technical' => [
                'procedure_description' => 'Procedimento fictício', 'temperature' => '22,50', 'humidity' => '55,00',
                'indicated_unit' => 'bar', 'reference_unit' => 'bar',
                'standards' => [['identifier' => 'PAD-DEMO', 'certificate_number' => 'REF-DEMO', 'laboratory' => 'Laboratório fictício']],
                'rows' => [['indicated' => '1,000', 'cycle_1_up' => '1,002']],
            ],
        ]);
        if ($completeSpecifications) {
            $this->completeSpecifications($certificate, $revision);
        }

        return $certificate->refresh();
    }

    private function completeSpecifications(Certificate $certificate, CertificateRevision $revision): CertificateRevision
    {
        $asset = $this->asset->fresh();
        $key = $asset->schemaVersion->schema['fields'][0]['key'];
        app(SaveAsset::class)->saveSpecifications($this->member->user, $asset, $asset->asset_type_version_id, $asset->specifications, [$key => '10.000']);

        return app(SaveCertificateDraft::class)->refreshSpecifications($this->member->user, $certificate, $revision->content_hash);
    }

    private function reviewer(PermissionKey ...$keys): TenantMembership
    {
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($member, ...$keys);

        return $member;
    }

    public function test_numeric_range_is_formatted_only_for_display_in_the_certificate_sheet(): void
    {
        $asset = $this->asset->fresh();
        [$pressure, $temperature] = array_column($asset->schemaVersion->schema['fields'], 'key');
        app(SaveAsset::class)->saveSpecifications($this->member->user, $asset, $asset->asset_type_version_id, $asset->specifications, [
            $pressure => '10', $temperature => ['from' => '-50,5', 'to' => '300'],
        ]);
        $revision = $this->completeDraft(false)->workingRevision()->sole();
        $snapshot = $revision->asset_snapshot;
        $this->assertEquals(['from' => '-50.5', 'to' => '300'], $snapshot['specifications'][$temperature]);
        $html = CertificateSheet::fromDraft($revision)->html;
        $this->assertStringContainsString('-50,5 a 300 °C', $html);
        $this->assertStringNotContainsString('°C °C', $html);
        $this->assertSame($snapshot, $revision->asset_snapshot);
        $this->assertSame([], app(CertificateReviewReadiness::class)->issues($revision));
    }

    public function test_review_requires_complete_specifications_and_vigente_authorization_and_preserves_the_candidate(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft(false);
        $review = app(ReviewCertificate::class);
        $revision = $certificate->workingRevision()->sole();
        $this->assertStringContainsString('Faixa de medição', implode(' ', app(CertificateReviewReadiness::class)->issues($revision)));
        try {
            $review->submit($this->member->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Incomplete specifications accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $this->assertSame('draft', $revision->refresh()->status);
        $this->assertSame(0, $revision->files()->count());

        $revision = $this->completeSpecifications($certificate, $revision);
        $stale = $revision->workflowFingerprint();
        $revision = $review->submit($this->member->user, $certificate, $stale);
        $this->assertSame('awaiting_approval', $revision->status);
        $candidate = $revision->candidate;
        $this->assertSame(FilePurpose::CertificateCandidate, $candidate->purpose);
        Storage::disk('private')->assertExists($candidate->storage_key);
        $this->assertSame($candidate->sha256, hash('sha256', Storage::disk('private')->get($candidate->storage_key)));
        $submitted = $revision->reviewEvents()->sole();
        $this->assertSame('submitted', $submitted->event_type);
        $this->assertEquals(CertificateContent::snapshot($revision), $submitted->content_snapshot);
        try {
            $review->submit($this->member->user, $certificate, $stale);
            $this->fail('A repeated request changed the submitted revision');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $this->assertSame(1, $revision->files()->count());
        $this->assertDenied(fn () => app(SaveCertificateDraft::class)->save($this->member->user, $certificate, $revision->content_hash, ['technical' => []]));

        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $signer = $this->reviewer(PermissionKey::CertificatesApprove);
        $authorizationAction = app(ManageTechnicalAuthorization::class);
        $wrongScope = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::Accredited, '2025-01-01');
        $this->activate($reviewer);
        $revision = $review->check($reviewer->user, $certificate, $revision->workflowFingerprint());
        $this->assertNotNull($revision->checked_event_id);
        $this->assertSame('checked', $revision->checkedEvent->event_type);

        $this->activate($signer);
        $this->assertDenied(fn () => $review->approve($signer->user, $certificate, $revision->workflowFingerprint()));
        $this->activate($this->member);
        $expired = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01', '2025-01-31');
        $this->activate($signer);
        $this->assertDenied(fn () => $review->approve($signer->user, $certificate, $revision->workflowFingerprint()));
        $this->activate($this->member);
        $approval = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $authorizationAction->revoke($this->member->user, $approval);
        $this->activate($signer);
        $this->assertDenied(fn () => $review->approve($signer->user, $certificate, $revision->workflowFingerprint()));
        $this->activate($this->member);
        $approval = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('approved', $revision->status);
        $this->assertSame($approval->id, $revision->approvedEvent->technical_authorization_id);
        $this->assertSame($signer->id, $revision->approvedEvent->actor_membership_id);
        $this->assertSame($revision->content_hash, $revision->approvedEvent->content_hash);
        $this->assertSame($candidate->sha256, $revision->approvedEvent->pdf_sha256);
        $this->assertNotNull($certificate->refresh()->document_number_id);
        $this->assertNotNull($revision->public_token);
        $this->assertSame(['submitted', 'checked', 'approved'], $revision->reviewEvents()->orderBy('id')->pluck('event_type')->all());

        $this->actingAs($signer->user);
        $response = $this->get(route('certificates.draft-preview', ['tenant' => $signer->tenant->slug, 'certificate' => $certificate->id]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($candidate->sha256, hash('sha256', $response->getContent()));
        $this->activate($signer);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesReview);
        $this->assertDenied(fn () => $review->check($other->user, $certificate, $revision->workflowFingerprint()));
        $this->actingAs($other->user);
        $this->get(route('private-files.download', ['tenant' => $other->tenant->slug, 'identifier' => $candidate->identifier]))->assertNotFound();
    }

    public function test_return_and_reopen_invalidate_prior_approval_without_losing_files(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $review = app(ReviewCertificate::class);
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        app(ManageTechnicalAuthorization::class)->grant($this->member->user, $reviewer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $revision = $review->submit($this->member->user, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
        $firstFile = $revision->candidate;
        $this->activate($reviewer);
        $revision = $review->returnForCorrection($reviewer->user, $certificate, $revision->workflowFingerprint(), 'Revise os resultados registrados.');
        $this->assertSame('returned', $revision->status);
        $this->activate($this->member);
        $this->assertSame(1, (new CertificateWorkQueue($this->member->user, draftsOnly: true))->counts()['returned']);
        $this->assertSame('Revise os resultados registrados.', $revision->reviewEvents()->latest('id')->first()->reason);

        $revision = $review->reopen($this->member->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('draft', $revision->status);
        $this->assertSame(1, (new CertificateWorkQueue($this->member->user, draftsOnly: true))->query()->count());
        $this->assertNull($revision->candidate_file_id);
        $this->assertSame(1, $revision->files()->count());

        $revision = $review->submit($this->member->user, $certificate, $revision->workflowFingerprint());
        $secondFile = $revision->candidate;
        $this->assertNotSame($firstFile->id, $secondFile->id);
        $this->activate($reviewer);
        try {
            $review->approve($reviewer->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Approval without conference was accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $revision = $review->check($reviewer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($reviewer->user, $certificate, $revision->workflowFingerprint());
        $approved = $revision->approvedEvent;
        $this->activate($this->member);
        $revision = $review->reopen($this->member->user, $certificate, $revision->workflowFingerprint(), 'Corrigir a observação técnica.');
        $this->assertSame('draft', $revision->status);
        $this->assertNull($revision->approved_event_id);
        $this->assertNull($revision->checked_event_id);
        $this->assertNull($revision->candidate_file_id);
        $this->assertSame('approval_invalidated', $revision->reviewEvents()->latest('id')->first()->event_type);
        $input = ['technical' => $revision->technical_snapshot + ['observations' => 'Conteúdo alterado']];
        $changed = app(SaveCertificateDraft::class)->save($this->member->user, $certificate, $revision->content_hash, $input);
        $this->assertNotSame($approved->content_hash, $changed->content_hash);
        $this->assertSame(2, $revision->files()->count());
        $this->assertSame($approved->pdf_sha256, $secondFile->sha256);
        $this->assertSame('approved', $approved->refresh()->event_type);
        Storage::disk('private')->assertExists($firstFile->storage_key);
        Storage::disk('private')->assertExists($secondFile->storage_key);
        $this->assertDenied(fn () => $approved->update(['reason' => 'Alteração indevida']));
    }

    public function test_corrupt_candidate_blocks_conference_and_return_allows_new_draft(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($this->member->user, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
        $candidate = $revision->candidate;
        Storage::disk('private')->put($candidate->storage_key, 'arquivo corrompido');
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $this->activate($reviewer);
        try {
            $review->check($reviewer->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Invalid PDF accepted');
        } catch (HttpException $failure) {
            $this->assertSame(409, $failure->getStatusCode());
        }
        $this->assertNull($revision->refresh()->checked_event_id);
        $this->assertSame(1, $revision->reviewEvents()->count());
        $revision = $review->returnForCorrection($reviewer->user, $certificate, $revision->workflowFingerprint(), 'PDF indisponível');
        $this->activate($this->member);
        $revision = $review->reopen($this->member->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('draft', $revision->status);
        $this->assertSame(1, $revision->files()->count());
    }

    public function test_review_interface_submits_and_applies_read_only_state(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertActionVisible('submit')->callAction('submit')->assertHasNoActionErrors()->assertSee('Para conferir')
            ->assertDontSeeHtml('data-certificate-sheets')->assertSee('Visualizar PDF')->assertSee('Abrir PDF em nova aba');
        $this->assertSame('awaiting_approval', $certificate->workingRevision()->sole()->status);
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $this->activate($reviewer);
        $this->actingAs($reviewer->user);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertActionVisible('check')->assertActionHidden('approve')->callAction('check')->assertHasNoActionErrors()->assertSee('Para aprovar');
        $this->assertNotNull($certificate->workingRevision()->sole()->checked_event_id);
    }

    private function approveNumberedCertificate(string $dueDate = '2027-02-03'): Certificate
    {
        $certificate = $this->completeDraft(dueDate: $dueDate);
        $draft = $certificate->workingRevision()->sole();
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($this->member->user, $certificate, $draft->workflowFingerprint());
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        app(ManageTechnicalAuthorization::class)->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->activate($this->member);

        return $certificate->refresh();
    }

    public function test_publication_preserves_exact_approved_bytes_number_and_due_record(): void
    {
        $this->roleFor($this->member, PermissionKey::CompanyManage);
        $this->enableIntegrationsWithoutOutboundCalls();
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $otherAsset = AssetFixture::existing([
            'customer_id' => $this->asset->customer_id, 'asset_type_id' => $this->asset->asset_type_id, 'status' => 'active', 'tag' => 'OUTRO-ITEM',
        ]);
        $otherItem = app(RecordExecutionItem::class)->create($this->member->user, $this->item->execution->workOrder, (string) Str::uuid(), [
            'service_id' => $this->item->service_id, 'asset_id' => $otherAsset->id, 'quantity' => '1', 'mode' => 'laboratory',
            'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
            'difference_reason' => 'Equipamento adicional fictício',
        ]);
        $this->assertNotEmpty($otherItem->discrepancies);
        $revision = $certificate->workingRevision()->sole();
        $number = $certificate->number->display_number;
        $token = $revision->public_token;
        $this->assertStringStartsWith('DEMO-CERT-', $number);
        $this->assertTrue(Str::isUuid($token));
        $this->assertStringContainsString($token, $revision->verification_url);
        $this->assertSame(14, $revision->template->version_no);
        $html = view($revision->template->renderer_key, ['revision' => $revision])->render();
        $this->assertStringNotContainsString('Insc. Estadual', $html);
        $this->assertStringContainsString('Não acreditado', $html);
        $this->assertStringContainsString('SEM VALIDADE TÉCNICA', $html);
        $this->assertStringNotContainsStringIgnoringCase('demonstração', $html);
        $this->assertStringNotContainsString('RASCUNHO', $html);
        $candidate = $revision->candidate;
        $approvedHash = $revision->approvedEvent->pdf_sha256;
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('queued', $request->status);
        $duplicate = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($request->request_key, $duplicate->request_key);
        Queue::assertPushed(PublishCertificate::class, 1);
        $this->assertSame('approved', $revision->refresh()->status);
        $publish->process($publisher->user, $request->id, $request->request_key);
        $revision->refresh();
        $this->assertSame('published', $revision->status);
        $this->assertSame($revision->id, $certificate->refresh()->current_published_revision_id);
        $this->assertSame($approvedHash, $revision->pdf_sha256);
        $this->assertSame($approvedHash, $revision->finalPdf->sha256);
        $this->assertSame(Storage::disk('private')->get($candidate->storage_key), Storage::disk('private')->get($revision->finalPdf->storage_key));
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            $bytes = Storage::disk('private')->get($revision->finalPdf->storage_key);
            $text = (new Process([$extractor, '-', '-'], input: $bytes))->mustRun()->getOutput();
            $this->assertStringContainsString('SEM VALIDADE TÉCNICA', $text);
            $this->assertStringNotContainsStringIgnoringCase('demonstração', $text);
            $this->assertStringNotContainsString('RASCUNHO', $text);
        }
        $this->assertNotSame($candidate->id, $revision->final_pdf_file_id);
        $this->assertSame('completed', $request->refresh()->status);
        $due = ServiceDueRecord::query()->sole();
        $this->assertSame($revision->id, $due->certificate_revision_id);
        $this->assertSame($revision->approvedEvent->actor_membership_id, $due->confirmed_by_membership_id);
        $this->assertSame('2027-02-03', $due->next_due_date?->toDateString());
        $this->assertSame($token, $revision->public_token);
        $this->assertSame($number, $certificate->number->display_number);
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->assertSame($request->id, $publish->request($publisher->user, $certificate, $revision->workflowFingerprint())->id);
        $this->assertSame(1, ServiceDueRecord::query()->count());
        $this->assertSame(1, $revision->reviewEvents()->where('event_type', 'published')->count());
        $this->assertSame(2, $revision->files()->count());
        $this->assertDenied(fn () => app(ReviewCertificate::class)->reopen($publisher->user, $certificate, $revision->workflowFingerprint(), 'Correção'));

        $this->activate($this->member);
        $this->roleFor($this->member, PermissionKey::WorkOrdersRevise);
        $this->activate($this->member);
        $order = $this->item->execution->workOrder;
        $original = $order->releasedRevision;
        $publishedData = $revision->getRawOriginal();
        app(SaveAsset::class)->move($this->member->user, [$this->asset->id], ['location_detail' => 'Em trânsito']);
        $this->assertSame($publishedData, $revision->fresh()->getRawOriginal());
        $this->assertSame($approvedHash, hash('sha256', Storage::disk('private')->get($revision->finalPdf->storage_key)));
        $manage = app(ManageWorkOrderRevisions::class);
        $new = $manage->create($this->member->user, $order, (string) Str::uuid(), 'Incluir equipamento adicional no planejamento');
        $plan = $new->planningData() + ['change_reason' => $new->change_reason];
        $plan['items'][] = ['service_id' => $this->item->service_id, 'asset_id' => $otherAsset->id, 'quantity' => '1', 'planned_mode' => 'laboratory'];
        $new = $manage->save($this->member->user, $order, $new->id, $new->fingerprint(), $plan, []);
        $new = app(ReleaseWorkOrderRevision::class)->execute($this->member->user, $order, $new->id, $new->fingerprint(), ['authorized_by_name' => 'Cliente fictício', 'method' => 'email', 'reference' => 'REV-DEMO', 'occurred_at' => '2025-01-04 10:00:00']);
        $this->assertSame($new->id, $order->refresh()->current_released_revision_id);
        $this->assertSame($original->id, $this->item->refresh()->reference_work_order_revision_id);
        $this->assertSame($publishedData, $revision->refresh()->getRawOriginal());
        $this->assertSame('pending', $otherItem->discrepancies()->sole()->status);
        $this->assertSame($approvedHash, hash('sha256', Storage::disk('private')->get($revision->finalPdf->storage_key)));
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->item->work_order_id])
            ->assertActionVisible('registerExecution')->set('tab', 'executions')->assertActionHidden('registerExecution')
            ->assertSee($number)->assertSee('Publicado');
        $operationalViewer = $this->reviewer(PermissionKey::WorkOrdersManage);
        $this->activate($operationalViewer);
        $this->actingAs($operationalViewer->user);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->item->work_order_id])
            ->set('tab', 'executions')->assertDontSee($number)->assertDontSee('Publicado');
        $this->activate($this->member);
        $confirmed = app(CurrentDueDateQuery::class)->forAsset($this->member->user, $this->asset)->sole();
        $this->assertTrue($confirmed['confirmed']);
        $this->assertSame('2027-02-03', $confirmed['definition']['next_due_date']);
        app(SaveAsset::class)->execute($this->member->user, $this->asset, ['customer_id' => $this->asset->customer_id, 'asset_type_id' => $this->asset->asset_type_id, 'tag' => 'TAG-ALTERADO']);
        $this->actingAs($publisher->user);
        $this->activate($publisher);
        $response = $this->get(route('certificates.draft-preview', ['tenant' => $publisher->tenant->slug, 'certificate' => $certificate->id]));
        $response->assertOk();
        $this->assertSame($approvedHash, hash('sha256', $response->getContent()));
        $this->get($revision->verification_url)->assertOk()->assertSee('Certificado vigente')
            ->assertDontSee('TAG-ALTERADO')->assertDontSee($approvedHash);
    }

    public function test_failed_publication_can_retry_and_does_not_duplicate_identity(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $candidate = $revision->candidate;
        $originalBytes = Storage::disk('private')->get($candidate->storage_key);
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertTrue($request->isProcessing());
        // Recover a request when its worker was interrupted before processing it.
        $this->travel((int) config('queue.connections.redis.retry_after') + 1)->seconds();
        $this->assertFalse($request->isProcessing());
        $interruptedKey = $request->request_key;
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertNotSame($interruptedKey, $request->request_key);
        $publish->process($publisher->user, $request->id, $interruptedKey);
        $this->assertSame('approved', $revision->refresh()->status);
        Storage::disk('private')->put($candidate->storage_key, 'corrompido');
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->assertSame('failed', $request->refresh()->status);
        $this->assertSame('approved', $revision->refresh()->status);
        $this->assertNull($revision->final_pdf_file_id);
        $this->assertSame(0, ServiceDueRecord::query()->count());
        $oldKey = $request->request_key;
        Storage::disk('private')->put($candidate->storage_key, $originalBytes);
        $retry = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($request->id, $retry->id);
        $this->assertNotSame($oldKey, $retry->request_key);
        $publish->process($publisher->user, $request->id, $oldKey);
        $this->assertSame('approved', $revision->refresh()->status);
        $publish->process($publisher->user, $retry->id, $retry->request_key);
        $this->assertSame('published', $revision->refresh()->status);
    }

    public function test_public_verification_exposes_only_the_published_revision(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12)), 'legal_name' => 'Emissora fictícia de demonstração']);
        $this->activate($this->member);
        $certificate = $this->completeDraft();
        $draft = $certificate->workingRevision()->sole();
        $revision = app(PrepareCertificateIdentification::class)->execute($this->member->user, $certificate, $draft->workflowFingerprint());
        $url = $revision->verification_url;
        $unknown = $this->get(route('certificates.public-verification', ['token' => (string) Str::uuid()]))
            ->assertNotFound()->assertSee('Certificado não localizado')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('no-store', $unknown->headers->get('Cache-Control'));
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
        $this->assertSame($unknown->getContent(), $this->get(route('certificates.public-verification', ['token' => 'identificador-invalido']))->assertNotFound()->getContent());

        $this->activate($this->member);
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($this->member->user, $certificate, $revision->workflowFingerprint());
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        app(ManageTechnicalAuthorization::class)->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());

        $this->activate($this->member);
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
        $this->activate($publisher);
        $publish->process($publisher->user, $request->id, $request->request_key);
        $revision->refresh();
        $this->assertSame('published', $revision->status);
        $number = $certificate->refresh()->number->display_number;
        $privateUrl = route('private-files.download', ['tenant' => $tenant->slug, 'identifier' => $revision->finalPdf->identifier]);
        $privateHash = $revision->pdf_sha256;
        $tenant->update(['legal_name' => 'Nome alterado após publicação']);

        // A later date does not change the registered state of the revision.
        $this->travelTo($revision->next_due_date->addDay());
        $response = $this->get($url)->assertOk()->assertSee('Certificado vigente')->assertSee($number)
            ->assertSee('Emissora fictícia de demonstração')->assertSee('04/01/2025')
            ->assertSee('Documento sem validade técnica.')
            ->assertDontSee('Nome alterado após publicação')->assertDontSee('Laboratório cliente fictício')
            ->assertDontSee('MAN-DOC')->assertDontSee('SERIE-DEMO')->assertDontSee('Procedimento fictício')
            ->assertDontSee('PAD-DEMO')->assertDontSee('03/02/2027')->assertDontSee($privateHash)
            ->assertDontSee($privateUrl)->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertHeaderMissing('Set-Cookie');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get($privateUrl)->assertRedirect(route('filament.app.auth.login'));

        $tenant->update(['status' => 'inactive']);
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
    }

    public function test_public_verification_limits_requests_across_tokens(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->get(route('certificates.public-verification', ['token' => (string) Str::uuid()]))->assertNotFound();
        }
        $response = $this->get(route('certificates.public-verification', ['token' => (string) Str::uuid()]))
            ->assertStatus(429)->assertSee('Limite de consultas atingido')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
    }

    public function test_portal_matrix_revalidates_each_read_and_entire_batch(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12)), 'legal_name' => 'Laboratório Exemplo']);
        $this->activate($this->member);
        $customer = $this->asset->customer;
        $manager = app(ManageCustomerPortal::class);
        $password = 'SenhaFicticia#2026';
        foreach (['Ana', 'Bruno', 'Carla'] as $name) {
            $email = strtolower($name).'-'.Str::lower(Str::random(8)).'@example.test';
            $contact = $customer->contacts()->create(compact('name', 'email'))->refresh();
            if ($name === 'Carla') {
                $manager->scope($this->member->user, $customer, $contact, true, $contact->portal_version);
            }
            $contacts[$name] = $contact;
            $tokens[$name] = parse_url($manager->issue($this->member->user, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        }
        foreach (array_reverse($tokens) as $name => $token) {
            $this->post(route('portal.claim', $tenant->slug), ['token' => $token, 'email' => $contacts[$name]->email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        }

        $this->activate($this->member);
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $publish = app(PublishCertificateRevision::class);
        $access = app(CertificateAccess::class);
        foreach ([101 => ['Ana'], 102 => ['Bruno'], 103 => ['Ana', 'Bruno'], 104 => ['Ana']] as $key => $names) {
            $this->activate($this->member);
            if ($key !== 101) {
                $this->asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $this->asset->asset_type_id, 'tag' => "MAN-$key", 'status' => 'active']);
                $actor = $this->member->user;
                $service = $this->item->service;
                $asset = $this->asset;
                $order = WorkOrderFixture::accepted($actor, [
                    'customer_id' => $customer->id, 'direct_reason' => 'Homologação fictícia', 'scope' => 'Calibração de manômetro', 'coordinator_membership_id' => $this->member->id,
                    'items' => [['service_id' => $service->id, 'asset_id' => $asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
                ]);
                $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
                $this->item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                    'planned_item_id' => $order->releasedRevision->items()->sole()->id,
                    'service_id' => $service->id, 'asset_id' => $asset->id, 'quantity' => '1', 'mode' => 'laboratory',
                    'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
                    'technical' => ['procedure' => 'Procedimento fictício PT-07', 'results' => 'Valores manuais registrados'],
                    'next_intervention' => ['next_due_date' => '2027-02-03', 'source' => 'customer'],
                ]);
            }
            $certificate = $this->approveNumberedCertificate();
            $revision = $certificate->workingRevision()->sole();
            $this->activate($publisher);
            $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint(), portalOptions: [
                'snapshot' => $access->state($publisher->user, $certificate)['snapshot'],
                'available' => $key !== 104,
                'authorized' => array_map(fn ($name) => $contacts[$name]->id, $names),
            ]);
            $publish->process($publisher->user, $request->id, $request->request_key);
            $this->assertSame('published', $revision->refresh()->status);
            $certificates[$key] = $certificate->refresh()->load('number');
            $ids[$key] = $revision->id;
        }

        $index = route('portal.certificates', $tenant->slug);
        $prepare = route('portal.batch.prepare', $tenant->slug);
        foreach (['Ana' => [101, 103], 'Bruno' => [102, 103], 'Carla' => [101, 102, 103]] as $name => $visible) {
            $this->post(route('portal.authenticate', $tenant->slug), ['email' => $contacts[$name]->email, 'password' => $password])->assertRedirect();
            $response = $this->get($index)->assertOk()->assertDontSee('Próxima intervenção')->assertDontSee('Histórico');
            if ($name === 'Carla' && getenv('PORTAL_CAPTURE') === '1') {
                (new Process(['node', 'tests/Browser/portal-certificates.cjs'], base_path()))
                    ->setInput(json_encode([
                        'list' => $response->getContent(),
                        'empty' => $this->get($index.'?q=sem-resultado')->assertOk()->getContent(),
                        'invalid' => $this->get($index.'?issued_from=2026-05-12&issued_to=2026-04-02')->assertUnprocessable()->getContent(),
                    ], JSON_THROW_ON_ERROR))->mustRun();
            }
            $this->assertSame(count($visible), $response->viewData('documents')->total());
            foreach ($ids as $key => $id) {
                $allowed = in_array($key, $visible, true);
                $number = $certificates[$key]->number->display_number;
                $response->{$allowed ? 'assertSee' : 'assertDontSee'}($number);
                $this->get($index.'?q='.urlencode($number))->assertOk()->assertViewHas('documents', fn ($rows) => $rows->total() === (int) $allowed);
                foreach (['portal.download', 'portal.certificate-detail'] as $route) {
                    $this->get(route($route, [$tenant->slug, $id]))->assertStatus($allowed ? 200 : 404);
                }
            }
            $this->post($prepare, ['revisions' => [$ids[103], $ids[104]]])->assertNotFound();
            $this->post($prepare, ['revisions' => array_values(array_intersect_key($ids, array_flip($visible)))])->assertOk();
            if ($name === 'Ana') {
                $batch = route('portal.batch.download', [$tenant->slug, DB::table('portal_download_batches')->sole()->identifier]);
                $this->get($batch)->assertOk();
                $this->activate($publisher);
                $doc = $certificates[101];
                $access->change($publisher->user, [$doc->id => $access->state($publisher->user, $doc)['snapshot']], 'remove', [$contacts['Ana']->id]);
                $this->get($batch)->assertNotFound();
                $this->get(route('portal.download', [$tenant->slug, $ids[101]]))->assertNotFound();
            } else {
                $this->get($batch)->assertNotFound();
            }
            $this->post(route('portal.logout', $tenant->slug));
        }
    }

    public function test_portal_transition_preserves_only_existing_documents_and_does_not_restore_revoked_grants(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $customer = Customer::findOrFail($certificate->customer_id);
        $person = User::factory()->create();
        $contact = $customer->contacts()->create(['name' => 'Ana', 'email' => $person->email]);
        $link = DB::table('customer_portal_users')->insertGetId(['tenant_id' => $tenant->id, 'customer_id' => $customer->id,
            'user_id' => $person->id, 'status' => 'active', 'activated_at' => now()]);
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->assertSame('published', $revision->refresh()->status);

        // Shadow only this connection's policy table to reproduce a pre-migration publication.
        DB::statement('CREATE TEMPORARY TABLE portal_certificate_policies AS SELECT tenant_id, customer_id, certificate_id, available, created_at, updated_at FROM portal_certificate_policies AS original WHERE 1=0');
        try {
            $conversion = app(TransitionPortalAccess::class);
            $conversion->convert($tenant->id);
            $this->assertSame($contact->id, DB::table('customer_portal_users')->find($link)->customer_contact_id);
            $this->assertFalse((bool) $contact->refresh()->portal_full_access);
            $this->assertTrue((bool) DB::table('portal_certificate_policies')->where('certificate_id', $certificate->id)->sole()->available);
            $grants = DB::table('portal_certificate_grants')->where('certificate_id', $certificate->id);
            $this->assertSame($contact->id, $grants->sole()->customer_contact_id);
            $grants->update(['revoked_at' => now()]);
            $conversion->convert($tenant->id);
            $this->assertNotNull($grants->sole()->revoked_at);
            $this->assertSame(0, DB::table('portal_certificate_deliveries')->where('tenant_id', $tenant->id)->count());
        } finally {
            DB::statement('DROP TEMPORARY TABLE portal_certificate_policies');
        }
    }

    public function test_portal_delivery_rechecks_the_policy_and_never_replays_an_invitation(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $customer = Customer::findOrFail($certificate->customer_id);
        $new = $customer->contacts()->create(['name' => 'Ana', 'email' => 'ana'.Str::random(8).'@example.test']);
        $active = $customer->contacts()->create(['name' => 'Bruno', 'email' => 'bruno'.Str::random(8).'@example.test']);
        $token = parse_url(app(ManageCustomerPortal::class)->issue($this->member->user, $customer, $active), PHP_URL_FRAGMENT);
        app(ClaimCustomerPortalInvite::class)->execute($tenant, $token, $active->email, 'SenhaFicticia#2026');
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $actor = $publisher->user;
        $publish = app(PublishCertificateRevision::class);
        $access = app(CertificateAccess::class);
        $failed = $customer->contacts()->create(['name' => 'Carla', 'email' => 'carla'.Str::random(8).'@example.test']);
        $ids = [$new->id, $active->id, $failed->id];
        $options = ['available' => true, 'authorized' => $ids, 'notify' => true, 'recipients' => $ids, 'snapshot' => $access->state($actor, $certificate)['snapshot']];
        $request = $publish->request($actor, $certificate, $revision->workflowFingerprint(), portalOptions: $options);
        $rows = DB::table('portal_certificate_deliveries')->where('certificate_id', $certificate->id);
        $this->assertSame(0, $rows->count());
        $publish->process($actor, $request->id, $request->request_key);
        $this->assertSame('published', $revision->refresh()->status);
        app(SendCertificate::class)->execute($actor, $revision, $ids, $request->request_key);
        $this->assertSame(3, $rows->count());
        $mailer = $this->captureCompanyMail(strtolower($failed->email));
        foreach ($rows->get() as $row) {
            $job = new DeliverCertificate($tenant->id, $actor->id, $row->id);
            app()->call([$job, 'handle']);
            app()->call([$job, 'handle']);
        }
        $this->assertSame(['accepted', 'accepted', 'failed'], (clone $rows)->orderBy('customer_contact_id')->pluck('status')->all());
        $this->assertSame('published', $revision->refresh()->status);
        $this->assertCount(2, $mailer->messages());
        foreach ($mailer->messages() as $sent) {
            $mail = $sent->getOriginalMessage();
            $this->assertCount(1, $mail->getTo());
            $this->assertEmpty($mail->getAttachments());
            $this->assertSame($mail->getTo()[0]->getAddress() === strtolower($new->email) ? 'Ativar meu acesso ao portal' : 'Certificado disponível no portal', $mail->getSubject());
        }
        $snapshot = fn () => [$certificate->id => $access->state($actor, $certificate->refresh())['snapshot']];
        $access->change($actor, $snapshot(), 'send', [$active->id], (string) Str::uuid());
        $access->change($actor, $snapshot(), 'hold');
        $access->change($actor, $snapshot(), 'release');
        $last = $rows->latest('id')->first();
        app()->call([new DeliverCertificate($tenant->id, $actor->id, $last->id), 'handle']);
        $this->assertSame('suppressed', $rows->find($last->id)->status);
        $this->assertCount(2, $mailer->messages());
    }

    public function test_portal_invitation_login_and_download_are_bound_to_the_selected_customer(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $publish->process($publisher->user, $request->id, $request->request_key);
        $revision->refresh();
        $this->assertSame('published', $revision->status);
        $approvedHash = $revision->pdf_sha256;
        $number = $certificate->refresh()->number->display_number;
        $internalFile = route('private-files.download', ['tenant' => $tenant->slug, 'identifier' => $revision->finalPdf->identifier]);
        $portalUrl = route('portal.certificates', ['tenant' => $tenant->slug]);
        $download = route('portal.download', ['tenant' => $tenant->slug, 'revision' => $revision->id]);
        $login = route('portal.authenticate', ['tenant' => $tenant->slug]);
        $claim = route('portal.claim', ['tenant' => $tenant->slug]);
        $this->get($download)->assertRedirect(route('portal.login', ['tenant' => $tenant->slug]));

        $this->activate($this->member);
        $customer = Customer::query()->findOrFail($certificate->customer_id);
        $manager = app(ManageCustomerPortal::class);
        $email = 'cliente-'.Str::random(12).'@example.test';
        $password = 'SenhaFicticia#2026';
        $contact = $customer->contacts()->create(['name' => 'Cliente fictício', 'email' => $email]);
        DB::table('customer_contacts')->where('id', $contact->id)->update(['portal_full_access' => true]);
        $token = parse_url($manager->issue($this->member->user, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        $this->assertSame(hash('sha256', $token), $customer->portalInvites()->sole()->token_hash);
        $this->assertFalse(User::query()->where('email', $email)->exists());
        $this->post($claim, ['token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])
            ->assertOk()->assertSee('Seu acesso está ativo');
        $this->post($claim, ['token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $portalUser = User::where('email', $email)->sole();
        $this->assertFalse($portalUser->memberships()->exists());
        $this->assertTrue(Hash::check($password, $portalUser->password));

        $this->activate($this->member);
        $linkA = $customer->portalUsers()->sole();
        $this->post($login, ['email' => $email, 'password' => 'senha incorreta'])->assertStatus(422);
        $this->post($login, ['email' => $email, 'password' => $password])->assertRedirect($portalUrl);
        $this->get($portalUrl)->assertOk()->assertSee($number)->assertSee('MAN-DOC')
            ->assertDontSee('Procedimento fictício')->assertDontSee('id="acting-mode"', false);
        $assetUrl = "/portal/{$tenant->slug}/assets/{$this->asset->id}";
        $detailUrl = route('portal.certificate-detail', ['tenant' => $tenant->slug, 'revision' => $revision->id]);
        $this->get("/portal/{$tenant->slug}/assets")->assertNotFound();
        $this->get($assetUrl)->assertNotFound();
        $preview = $this->get($detailUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $this->assertSame($approvedHash, hash('sha256', $preview->getContent()));
        $this->get(route('portal.account', ['tenant' => $tenant->slug]))->assertOk()->assertSee(Str::lower($email));
        foreach (['q' => 'MAN-DOC', 'service' => $revision->service_snapshot['name'], 'os' => $revision->service_snapshot['work_order_number'], 'issued_from' => '2025-01-04', 'issued_to' => '2025-01-04'] as $filter => $value) {
            $this->get(route('portal.certificates', ['tenant' => $tenant->slug, $filter => $value]))->assertOk()->assertSee($number);
        }
        $this->get(route('portal.certificates', ['tenant' => $tenant->slug, 'q' => 'equipamento-inexistente']))->assertOk()
            ->assertSee('Nenhum certificado encontrado')->assertSee('Limpar filtros')->assertDontSee($number);
        $sameDay = ['issued_from' => '2025-01-04', 'issued_to' => '2025-01-04'];
        $this->get($portalUrl.'?'.http_build_query($sameDay))->assertOk()->assertSee($number)
            ->assertViewHas('documents', fn ($rows) => str_contains($rows->url(2), 'issued_from=2025-01-04')
                && str_contains($rows->url(2), 'issued_to=2025-01-04'));
        $reversed = ['q' => 'MAN-DOC', 'service' => 'Calibração', 'os' => '0', 'issued_from' => '2025-01-05', 'issued_to' => '2025-01-04'];
        $this->get($portalUrl.'?'.http_build_query($reversed))->assertUnprocessable()
            ->assertViewIs('portal.certificates')->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('filters', $reversed)->assertViewHas('errors', fn ($errors) => $errors->has('issued_to'))
            ->assertViewHas('documents', fn ($rows) => $rows->total() === 0)
            ->assertSee('A data final deve ser igual ou posterior à data inicial.')->assertDontSee('Nenhum certificado')->assertDontSee($number);
        $invalid = ['q' => ['texto'], 'issued_from' => '2025-02-30', 'issued_to' => '2025-01-04'];
        $this->get($portalUrl.'?'.http_build_query($invalid))->assertUnprocessable()
            ->assertViewHas('filters', fn ($filters) => ! isset($filters['q']) && $filters['issued_to'] === '2025-01-04')
            ->assertViewHas('errors', fn ($errors) => $errors->has(['q', 'issued_from']) && ! $errors->has('issued_to'))
            ->assertDontSee($number);

        $response = $this->get($download)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($approvedHash, hash('sha256', $response->getContent()));
        $this->get($internalFile)->assertRedirect(route('filament.app.auth.login'));
        $this->assertSame($linkA->id, DB::table('activity_logs')->where('action', 'portal.certificate_downloaded')->where('subject_id', $revision->id)->latest('id')->first()->actor_portal_link_id);
        $prepareZip = route('portal.batch.prepare', ['tenant' => $tenant->slug]);
        $this->post($prepareZip, ['revisions' => [$revision->id, PHP_INT_MAX]])->assertNotFound();
        $this->post($prepareZip, ['revisions' => [$revision->id]])->assertOk()->assertSee('ZIP preparado');
        $batch = DB::table('portal_download_batches')->sole();
        $batchUrl = route('portal.batch.download', ['tenant' => $tenant->slug, 'identifier' => $batch->identifier]);
        $zipResponse = $this->get($batchUrl)->assertOk()->assertHeader('Content-Type', 'application/zip');
        $temporary = tempnam(sys_get_temp_dir(), 'test-zip-');
        file_put_contents($temporary, $zipResponse->getContent());
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($temporary));
            $this->assertSame(1, $zip->numFiles);
            $this->assertSame($approvedHash, hash('sha256', $zip->getFromIndex(0)));
            $zip->close();
        } finally {
            unlink($temporary);
        }
        $this->assertSame($linkA->id, DB::table('activity_logs')->where('action', 'portal.zip_downloaded')->sole()->actor_portal_link_id);

        $key = $revision->finalPdf->storage_key;
        Storage::disk('private')->put($key, 'corrupted fixture');
        $this->get($portalUrl)->assertOk()->assertViewHas('documents', fn ($rows) => $rows->total() === 0);
        $this->get($batchUrl)->assertStatus(409);
        $this->get($download)->assertStatus(409);
        Storage::disk('private')->put($key, $response->getContent());

        // A second client in the same tenant can use the same global identity,
        // but selecting that link grants access only to that client's documents.
        $this->activate($this->member);
        $other = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente fictício']);
        $originalItem = $this->item;
        $originalAsset = $this->asset;
        $actor = $this->member->user;
        $this->asset = AssetFixture::existing(['customer_id' => $other->id, 'asset_type_id' => $originalAsset->asset_type_id, 'tag' => 'OUTRO-CLIENTE-DOC', 'status' => 'active']);
        $otherOrder = WorkOrderFixture::accepted($actor, ['customer_id' => $other->id, 'direct_reason' => 'Homologação fictícia', 'scope' => 'Documento de outro cliente', 'coordinator_membership_id' => $this->member->id, 'items' => [['service_id' => $originalItem->service_id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']]]);
        $otherOrder = app(ReleaseWorkOrder::class)->execute($actor, $otherOrder, $otherOrder->fingerprint());
        $this->item = app(RecordExecutionItem::class)->create($actor, $otherOrder, (string) Str::uuid(), ['planned_item_id' => $otherOrder->releasedRevision->items()->sole()->id, 'service_id' => $originalItem->service_id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'mode' => 'laboratory', 'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03', 'technical' => ['procedure' => 'Procedimento fictício', 'results' => 'Valores manuais registrados']]);
        $foreignCertificate = $this->approveNumberedCertificate();
        $foreignRevision = $foreignCertificate->workingRevision()->sole();
        $this->activate($publisher);
        $foreignRequest = $publish->request($publisher->user, $foreignCertificate, $foreignRevision->workflowFingerprint());
        $publish->process($publisher->user, $foreignRequest->id, $foreignRequest->request_key);
        $this->assertSame('published', $foreignRevision->refresh()->status);
        $access = app(CertificateAccess::class);
        $snapshots = [];
        foreach ([$certificate, $foreignCertificate] as $document) {
            $snapshots[$document->id] = $access->state($publisher->user, $document->refresh())['snapshot'];
        }
        try {
            $access->change($publisher->user, $snapshots, 'hold');
            $this->fail('Uma operação em lote misturou clientes.');
        } catch (ValidationException) {
            $this->assertTrue($access->state($publisher->user, $certificate)['available']);
            $this->assertTrue($access->state($publisher->user, $foreignCertificate)['available']);
        }
        $this->asset = $originalAsset;
        $this->item = $originalItem;
        $this->post($prepareZip, ['revisions' => [$revision->id, $foreignRevision->id]])->assertNotFound();
        $this->assertSame(1, DB::table('portal_download_batches')->count());
        $this->activate($this->member);
        $otherToken = parse_url($manager->issue($this->member->user, $other, $other->contacts()->create(['name' => 'Cliente fictício', 'email' => $email])), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $otherToken, 'email' => $email, 'password' => 'nova senha indevida', 'password_confirmation' => 'nova senha indevida'])->assertStatus(422);
        $this->post($claim, ['token' => $otherToken, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->activate($this->member);
        $linkB = $other->portalUsers()->sole();
        $this->post(route('portal.select-customer', ['tenant' => $tenant->slug]), ['link' => $linkB->id])->assertRedirect($portalUrl);
        $this->get($portalUrl)->assertOk()->assertSee('Outro cliente fictício')->assertDontSee($number);
        $this->get($download.'?customer_id='.$customer->id)->assertNotFound();
        $this->get($batchUrl)->assertNotFound();
        $this->post($prepareZip, ['revisions' => [$revision->id]])->assertNotFound();
        $this->get($assetUrl.'?customer_id='.$customer->id)->assertNotFound();
        $this->get($detailUrl)->assertNotFound();
        $this->get(route('portal.certificates', ['tenant' => $tenant->slug, 'view' => 'history']))->assertNotFound();

        $this->post(route('portal.select-customer', ['tenant' => $tenant->slug]), ['link' => $linkA->id])->assertRedirect($portalUrl);
        $this->get($download)->assertOk();

        $foreign = TenantMembership::factory()->create();
        $foreign->tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->get(route('portal.download', ['tenant' => $foreign->tenant->slug, 'revision' => $revision->id]))->assertNotFound();

        $this->activate($this->member);
        $manager->disable($this->member->user, $customer, $linkA->id, $linkA->access_version);
        $this->get($download)->assertNotFound();
        $this->get($batchUrl)->assertNotFound();
        DB::table('portal_download_batches')->where('id', $batch->id)->update(['expires_at' => now()->subMinute()]);
        $this->artisan('portal:expire-downloads')->assertSuccessful();
        Storage::disk('private')->assertMissing('tenants/'.$tenant->id.'/'.$batch->identifier);
        // Even if this same user is reactivated, the old session selection
        // cannot become valid again without authenticating anew.
        $this->activate($this->member);
        $manager->scope($this->member->user, $customer, $contact->refresh(), false, $contact->portal_version);
        $reactivate = parse_url($manager->issue($this->member->user, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $reactivate, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->get($download)->assertNotFound();
        $this->get($portalUrl)->assertRedirect(route('portal.login', ['tenant' => $tenant->slug]));
        $this->assertFalse(Auth::guard('portal')->check());
        $this->post($login, ['email' => $email, 'password' => $password])->assertRedirect($portalUrl);
        $this->post(route('portal.select-customer', ['tenant' => $tenant->slug]), ['link' => $linkA->id])->assertRedirect($portalUrl);
        $changePassword = route('portal.account.password', ['tenant' => $tenant->slug]);
        $newPassword = 'Nova-Senha-Ficticia#2026';
        $this->post($changePassword, ['current_password' => 'incorreta', 'password' => $newPassword, 'password_confirmation' => $newPassword])->assertStatus(422)->assertSee('Confira sua senha atual')->assertDontSee($newPassword);
        $this->post($changePassword, ['current_password' => $password, 'password' => $newPassword, 'password_confirmation' => $newPassword])->assertRedirect(route('portal.login', ['tenant' => $tenant->slug]));
        $this->get($download)->assertRedirect(route('portal.login', ['tenant' => $tenant->slug]));
        $this->post($login, ['email' => $email, 'password' => $password])->assertStatus(422);
        $this->post($login, ['email' => $email, 'password' => $newPassword])->assertRedirect($portalUrl);
        $this->assertTrue(Hash::check($newPassword, $portalUser->refresh()->password));
        $this->assertStringNotContainsString($newPassword, DB::table('activity_logs')->where('action', 'portal.password_changed')->get()->toJson());
    }

    public function test_portal_invite_expiry_revocation_and_reissue_preserve_the_contact_link(): void
    {
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $customer = Customer::query()->findOrFail($this->item->customer_id);
        $manager = app(ManageCustomerPortal::class);
        $email = 'portal-'.Str::random(12).'@example.test';
        $password = 'SenhaFicticia#2026';
        $claim = route('portal.claim', ['tenant' => $tenant->slug]);
        $contact = $customer->contacts()->create(['name' => 'Conta fictícia', 'email' => $email]);
        $first = parse_url($manager->issue($this->member->user, $customer, $contact), PHP_URL_FRAGMENT);
        $second = parse_url($manager->issue($this->member->user, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $first, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $this->travel(31)->minutes();
        $this->post($claim, ['token' => $second, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $this->activate($this->member);
        $third = parse_url($manager->issue($this->member->user, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        $manager->revokeInvite($this->member->user, $customer, $customer->portalInvites()->latest('id')->firstOrFail()->id);
        $this->post($claim, ['token' => $third, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $this->assertFalse(User::where('email', $email)->exists());
        $this->activate($this->member);
        $fourth = parse_url($manager->issue($this->member->user, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $fourth, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->activate($this->member);
        $link = $customer->portalUsers()->sole();
        $manager->disable($this->member->user, $customer, $link->id, $link->access_version);
        $manager->scope($this->member->user, $customer, $contact->refresh(), false, $contact->portal_version);
        $new = parse_url($manager->issue($this->member->user, $customer, $contact->refresh()), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $new, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->activate($this->member);
        $reactivated = $customer->portalUsers()->sole();
        $this->assertSame($link->id, $reactivated->id);
        $this->assertSame($link->access_version + 2, $reactivated->access_version);
        $this->assertSame('active', $reactivated->status);
    }

    public function test_disabled_signer_loses_access_after_approval_and_history_remains(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $approval = $revision->approvedEvent;
        $signer = TenantMembership::query()->where('tenant_id', $this->member->tenant_id)->findOrFail($approval->actor_membership_id);
        $signer->update(['status' => 'inactive', 'disabled_at' => now()]);
        $this->assertFalse($signer->user->canAccessTenant($this->member->tenant));
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        try {
            app(PublishCertificateRevision::class)->request($publisher->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Publication by inactive signer accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('publication', $failure->errors());
        }
        $this->assertSame($approval->id, $revision->refresh()->approved_event_id);
        $this->assertSame('approved', $revision->status);
        $this->assertSame($signer->id, $revision->approvedEvent->actor_membership_id);
        $this->assertSame(0, CertificatePublicationRequest::query()->count());
    }

    public function test_pending_discrepancy_and_revoked_signer_prevent_publication(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $item = $this->item;
        $item->discrepancies()->create([
            'customer_id' => $item->customer_id, 'work_order_id' => $item->work_order_id,
            'reference_revision_id' => $item->reference_work_order_revision_id, 'planned_item_id' => $item->planned_item_id,
            'kind' => 'other', 'dedupe_key' => hash('sha256', 'test-publication'), 'detected_at' => now(), 'detected_by_membership_id' => $this->member->id,
            'description' => 'Divergência fictícia ainda sem avaliação',
        ]);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        try {
            $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Publication with applicable discrepancy accepted');
        } catch (ValidationException $failure) {
            $this->assertStringContainsString('divergências', $failure->errors()['publication'][0]);
        }
        $this->assertSame(0, CertificatePublicationRequest::query()->count());
        $this->assertSame('approved', $revision->refresh()->status);
        $this->activate($this->member);
        $authorization = TechnicalAuthorization::query()->findOrFail($revision->approvedEvent->technical_authorization_id);
        app(ManageTechnicalAuthorization::class)->revoke($this->member->user, $authorization);
        $this->activate($publisher);
        try {
            $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Publication with revoked authorization accepted');
        } catch (ValidationException $failure) {
            $this->assertStringContainsString('autorização técnica', $failure->errors()['publication'][0]);
        }
        $this->assertSame(0, CertificatePublicationRequest::query()->count());
    }

    public function test_reconciliation_blocks_only_affected_publications_and_revalidates_queued_requests(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificateA = $this->approveNumberedCertificate();
        $itemA = $this->item;
        $order = $itemA->execution->workOrder;
        $this->asset = AssetFixture::existing(['customer_id' => $this->asset->customer_id, 'asset_type_id' => $this->asset->asset_type_id, 'status' => 'active', 'tag' => 'ITEM-B']);
        $this->item = app(RecordExecutionItem::class)->create($this->member->user, $order, (string) Str::uuid(), [
            'service_id' => $itemA->service_id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'mode' => 'laboratory', 'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03', 'difference_reason' => 'Adicional de demonstração',
        ]);
        $difference = $this->item->discrepancies()->sole();
        $certificateB = $this->approveNumberedCertificate();
        $revisionA = $certificateA->workingRevision()->sole();
        $revisionB = $certificateB->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $reconciler = $this->reviewer(PermissionKey::WorkOrdersReconcile);
        $publish = app(PublishCertificateRevision::class);
        $reconcile = app(ReconcileDiscrepancy::class);
        $this->activate($publisher);
        $request = $publish->request($publisher->user, $certificateA, $revisionA->workflowFingerprint());
        $this->assertSame('queued', $request->status);
        try {
            $publish->request($publisher->user, $certificateB, $revisionB->workflowFingerprint());
            $this->fail('Pending additional certificate queued');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('publication', $failure->errors());
        }
        $this->activate($reconciler);
        $assessment = ['decision' => 'assess', 'impact' => 'technical', 'scope' => 'items', 'requires_revision' => false, 'requires_commercial_acceptance' => false, 'reason' => 'Avaliação de impacto documentada.'];
        $related = $reconcile->execute($reconciler->user, $order, $difference->id, 0, ['affected_item_ids' => [$itemA->id]] + $assessment);
        $this->activate($publisher);
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->assertSame('failed', $request->refresh()->status);
        $this->assertSame('approved', $revisionA->refresh()->status);
        $this->activate($reconciler);
        $global = $reconcile->execute($reconciler->user, $order, $difference->id, $related->id, ['scope' => 'whole_order', 'reason' => 'Motivo abrangente fictício.'] + $assessment);
        $this->activate($publisher);
        try {
            $publish->request($publisher->user, $certificateA, $revisionA->workflowFingerprint());
            $this->fail('Whole-order blockage ignored');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('publication', $failure->errors());
        }
        $this->activate($reconciler);
        $resolution = $reconcile->execute($reconciler->user, $order, $difference->id, $global->id, ['decision' => 'not_publish', 'reason' => 'Após análise, impedimento restrito ao adicional.'] + $assessment);
        $this->assertSame('not_publish', $resolution->disposition);
        $this->activate($publisher);
        try {
            $publish->request($publisher->user, $certificateB, $revisionB->workflowFingerprint());
            $this->fail('Resolved not_publish disposition ignored');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('publication', $failure->errors());
        }
        $retry = $publish->request($publisher->user, $certificateA, $revisionA->workflowFingerprint());
        $publish->process($publisher->user, $retry->id, $retry->request_key);
        $this->assertSame('published', $revisionA->refresh()->status);
        $this->assertSame('approved', $revisionB->refresh()->status);
        $this->assertSame('in_progress', $order->refresh()->operational_status->value);
        $this->assertSame(3, $difference->events()->count());

        // CT-25: the independent publication cannot close the order while B
        // remains without a formal document destination.
        $closer = $this->reviewer(PermissionKey::WorkOrdersClose, PermissionKey::WorkOrdersReconcile);
        $this->activate($closer);
        $close = app(CompleteWorkOrder::class);
        $dispose = app(RecordFinalDisposition::class);
        try {
            $close->execute($closer->user, $order, $order->current_released_revision_id, 'Prematuro');
            $this->fail('Required document ignored');
        } catch (ValidationException $failure) {
            $this->assertStringContainsString('documento obrigatório', $failure->errors()['reason'][0]);
        }
        $disposition = ['disposition' => 'not_publish', 'reason' => 'Destinação autorizada do adicional', 'authorized_by_name' => 'Responsável de demonstração', 'method' => 'email', 'reference' => 'DEMO-CT25', 'occurred_at' => '2025-01-04 09:00:00'];
        $dispose->execute($closer->user, $order, $order->current_released_revision_id, 'document', $this->item->id, $disposition);
        $this->assertTrue(DocumentDisposition::query()->active()->exists());
        $closed = $close->execute($closer->user, $order, $order->current_released_revision_id, 'Conferidas publicações e exceções');
        $this->assertSame('completed', $closed->operational_status->value);
        $this->assertSame('published', $revisionA->refresh()->status);
        $this->assertSame('approved', $revisionB->refresh()->status);
        $this->activate($publisher);
        try {
            $publish->request($publisher->user, $certificateB, $revisionB->workflowFingerprint());
            $this->fail('Formal document destination ignored');
        } catch (ValidationException $failure) {
            $this->assertStringContainsString('destinação formal', $failure->errors()['publication'][0]);
        }
    }

    public function test_failed_numbered_candidate_render_preserves_reserved_identity_for_retry(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderCertificateDraft')->once()->andThrow(new \RuntimeException('Falha fictícia de renderização.')));
        try {
            app(ReviewCertificate::class)->submit($this->member->user, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
            $this->fail('Failed renderer accepted');
        } catch (\RuntimeException $failure) {
            $this->assertSame('Falha fictícia de renderização.', $failure->getMessage());
        }
        $revision = $certificate->workingRevision()->sole();
        $numberId = $certificate->refresh()->document_number_id;
        $this->assertNotNull($numberId);
        $this->assertNotNull($revision->public_token);
        $this->assertSame('draft', $revision->status);
        $this->assertSame(1, (new CertificateWorkQueue($this->member->user, draftsOnly: true))->query()->count());
        $this->assertNull($revision->candidate_file_id);
        $this->assertSame(0, $revision->files()->count());
        $token = $revision->public_token;
        $count = DocumentNumber::query()->count();
        app()->forgetInstance(PdfRenderer::class);
        $revision = app(ReviewCertificate::class)->submit($this->member->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('awaiting_approval', $revision->status);
        $this->assertSame($token, $revision->public_token);
        $this->assertSame($numberId, $certificate->refresh()->document_number_id);
        $this->assertSame($count, DocumentNumber::query()->count());
    }
}
