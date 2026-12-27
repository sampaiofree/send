<?php

namespace Tests\Feature\Proposals;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\ServiceCases\EditCase;
use App\Actions\ServiceCases\TransitionCases;
use App\Enums\DocumentNumberState;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Pages\Overview;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
use App\Filament\Resources\ProposalResource\Pages\ListProposals;
use App\Filament\Resources\ProposalResource\Pages\ViewProposal;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\ProposalDecision;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\StoredFile;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\WorkOrder;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Files\PrivateFiles;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\ServiceCases\CaseImpact;
use App\Services\ServiceCases\RevisionConfirmation;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ProposalIssuanceTest extends AuthorizationTestCase
{
    use CreatesProposalFromRequest;

    private TenantMembership $member;

    private Customer $customer;

    private Service $service;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private']);
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage);
        $this->customer = $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício DEV-030', 'new_locations' => [['name' => 'Instalação fictícia', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $this->service = $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'default_classification' => 'non_accredited', 'commercial_description' => 'Calibração fictícia']);
        $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '200.00']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data = [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id, 'model_type' => 'technical',
            'issue_date' => now($member->tenant->timezone)->toDateString(), 'valid_until' => now($member->tenant->timezone)->addDays(30)->toDateString(),
            'technical_scope' => 'Calibração de 20 manômetros', 'general_conditions' => 'Agendar a entrega.', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'customer_responsibilities' => 'Disponibilizar equipamentos', 'supplier_responsibilities' => 'Executar o serviço',
            'items' => [['service_id' => $service->id, 'classification_hint' => 'non_accredited', 'asset_type_id' => $type->id, 'quantity' => '20', 'unit_price' => '110.25', 'discount' => '5.00', 'planned_mode' => 'field']],
        ];
    }

    private function save(): Proposal
    {
        return $this->proposalFromRequest();
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Invalid proposal operation was accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    private function issuedCase(): ServiceCase
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($actor, ['initial_counter' => 1, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->once()->andReturn($pdf->Output('S')));
        $proposal = $this->save();
        app(IssueProposalRevision::class)->execute($actor, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());

        return ServiceCase::sole();
    }

    public function test_case_commercial_revision_needs_confirmation_and_reason_and_cannot_replace_a_concurrent_draft(): void
    {
        $case = $this->issuedCase();
        $base = $case->proposal->currentRevision;
        $original = $base->only('content_hash', 'pdf_file_id', 'grand_total', 'status');
        $edit = fn (array $input, ?string $signature = null, ?string $reason = null) => app(EditCase::class)
            ->commercial($this->member->user, $case->id, $case->version, $base->id, $input, $signature, reason: $reason);
        $input = ['customer_id' => $case->customer_id] + $base->formData();
        $this->assertSame($case->version, $edit($input)->version);
        $input['items'][0]['unit_price'] = '130.00';
        try {
            $edit($input);
            $this->fail('A edição da proposta emitida exige confirmação.');
        } catch (RevisionConfirmation $notice) {
            $this->assertTrue($notice->proposal);
            $this->assertFalse($notice->order);
        }
        $this->invalid(fn () => $edit($input, $notice->signature, '   '), 'reason');
        $changed = $input;
        $changed['items'][0]['unit_price'] = '140.00';
        try {
            $edit($changed, $notice->signature, 'Ajustar preço');
            $this->fail('A confirmação de outro valor foi aceita.');
        } catch (RevisionConfirmation $second) {
            $this->assertNotSame($notice->signature, $second->signature);
        }
        $this->assertSame($case->version, $case->fresh()->version);
        $this->assertNull($case->fresh()->commercial_changes);
        $this->assertNull($case->proposal->fresh()->draftRevision);

        $saved = $edit($input, $notice->signature, 'Ajustar preço');
        $this->assertSame($case->version + 1, $saved->version);
        $this->assertNull($saved->commercial_changes);
        $this->assertSame('draft', $saved->proposal->displayStatus());
        $draft = $saved->proposal->draftRevision;
        $this->assertSame([$base->id, '01', 'Ajustar preço'], [$draft->base_revision_id, $draft->displayNumber(), $draft->change_reason]);
        $this->assertSame('130.00', $draft->items->sole()->unit_price);
        $this->assertSame($original, $base->refresh()->only(array_keys($original)));
        $this->assertSame('110.25', $base->items->sole()->unit_price);
        $this->invalid(fn () => $edit($input, $notice->signature, 'Ajustar preço'), 'revision');
        $this->assertSame(2, $case->proposal->revisions()->count());
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_case_commercial_revision_preserves_legacy_pending_edits_when_draft_validation_fails(): void
    {
        $case = $this->issuedCase();
        $base = $case->proposal->currentRevision;
        $input = CaseImpact::commercial($base);
        $input['items'][0]['unit_price'] = '170.00';
        $case->commercial_changes = ['base' => $base->id, 'data' => $input];
        $case->save();
        $prepare = fn () => app(EditCase::class)->prepare($this->member->user, $case->id, $case->version, true, 'Ajustar preço');
        $this->service->update(['active' => false]);
        $this->invalid($prepare, 'items.0.service_id');
        $this->assertSame($case->version, $case->fresh()->version);
        $this->assertSame('170.00', $case->fresh()->commercial_changes['data']['items'][0]['unit_price']);
        $this->assertNull($case->proposal->fresh()->draftRevision);
        $this->service->update(['active' => true]);
        $prepare();
        $this->assertNull($case->refresh()->commercial_changes);
        $this->assertSame('170.00', $case->proposal->draftRevision->items->sole()->unit_price);
    }

    public function test_new_draft_blocks_approval_of_the_previous_revision_only_before_the_first_work_order(): void
    {
        $this->roleFor($this->member, PermissionKey::ProposalsRecordDecision);
        $actor = $this->member->user;
        $pdf = new \FPDF;
        $pdf->AddPage();
        $bytes = $pdf->Output('S');
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->andReturn($bytes));
        $proposal = $this->save();
        $issue = function () use ($actor, $proposal) {
            $proposal->refresh();
            app(IssueProposalRevision::class)->execute($actor, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
            $proposal->refresh();
        };
        $decide = fn (string $choice, ?UploadedFile $proof = null) => app(RecordProposalDecision::class)->execute($actor, $proposal, $proposal->current_revision_id, $proposal->currentRevision->content_hash, [
            'decision' => $choice, 'decided_at' => now($this->member->tenant->timezone)->format('Y-m-d H:i:s'),
            'method' => 'email', 'authorized_by_name' => 'Cliente fictício', 'reference' => 'Resposta registrada',
        ], $proof);

        $issue();
        $first = $proposal->currentRevision;
        $this->assertFalse($proposal->draftBlocksApproval());
        $proposal->load('draftRevision');
        app(CreateProposalRevision::class)->execute($actor, $proposal, $first->id, 'Ajustar o preço');
        $this->assertTrue($proposal->draftBlocksApproval());
        $before = Storage::disk('private')->allFiles();
        foreach ([null, UploadedFile::fake()->createWithContent('resposta.pdf', $bytes)] as $proof) {
            try {
                $decide('approved', $proof);
                $this->fail('A revisão anterior foi aprovada apesar do novo rascunho.');
            } catch (ValidationException $error) {
                $this->assertSame([Proposal::DRAFT_APPROVAL_BLOCKER], $error->errors()['decision']);
            }
        }
        $this->assertSame($before, Storage::disk('private')->allFiles());
        $this->assertSame(0, ProposalDecision::count());
        $this->assertSame(0, WorkOrder::count());
        $this->assertSame('awaiting_approval', $first->refresh()->status);

        $decide('rejected');
        $issue();
        $this->assertFalse($proposal->draftBlocksApproval());
        $decide('approved');
        $order = WorkOrder::sole();
        $this->assertSame($proposal->current_revision_id, $order->source_proposal_revision_id);

        app(CreateProposalRevision::class)->execute($actor, $proposal, $proposal->current_revision_id, 'Alterar condições');
        $issue();
        app(CreateProposalRevision::class)->execute($actor, $proposal, $proposal->current_revision_id, 'Novo ajuste');
        $this->assertFalse($proposal->draftBlocksApproval());
        $decide('approved');
        $this->assertSame($order->id, WorkOrder::sole()->id);
        $this->assertSame(2, $order->commercialAcceptances()->count());
    }

    public static function responsibilityCases(): array
    {
        return [
            'absent' => [null, null, 'commercial'],
            'whitespace' => [" \t\r\n", "\n ", 'commercial'],
            'supplier' => ["Bancada 12\nTurno 2", null, 'technical'],
            'customer' => ["\t", 'Acesso 45', 'technical'],
            'both' => ["Bancada 12\nTurno 2", 'Acesso 45', 'technical'],
        ];
    }

    #[DataProvider('responsibilityCases')]
    public function test_automatic_title_and_only_printed_parties_in_both_pdfs(?string $supplier, ?string $customer, string $type): void
    {
        $actor = $this->member->user;
        unset($this->data['model_type']);
        $this->data['supplier_responsibilities'] = $supplier;
        $this->data['customer_responsibilities'] = $customer;
        $this->data['items'][0]['technical_instructions'] = 'Pontos 45 e 90';
        $proposal = $this->save();
        $this->assertSame($type, $proposal->draftRevision->model_type->value);
        $this->data['model_type'] = ['forged'];
        $edited = app(SaveProposalDraft::class)->execute($actor, $this->data, $proposal, $proposal->fingerprint());
        $this->assertSame($proposal->id, $edited->id);
        $this->assertSame($type, $edited->draftRevision->model_type->value);
        $proposal = $edited;

        $issuer = app(IssueProposalRevision::class);
        $preview = $issuer->preview($actor, $proposal, $proposal->draftRevision->id);
        $issued = $issuer->execute($actor, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
        $this->assertSame($type, $issued->snapshot['terms']['model_type']);
        $this->assertSame(filled($supplier) ? $supplier : null, $issued->snapshot['terms']['supplier_responsibilities']);
        $this->assertSame(filled($customer) ? $customer : null, $issued->snapshot['terms']['customer_responsibilities']);
        $title = $type === 'technical' ? 'Proposta técnico-comercial' : 'Proposta comercial';
        $html = view('pdf.proposal-v8', ['snapshot' => $issued->snapshot, 'logo' => null])->render();
        $this->assertStringContainsString("<h1>$title</h1>", $html);
        $this->assertSame($type === 'technical', str_contains($html, 'Responsabilidades das partes'));
        $this->assertSame(filled($supplier), str_contains($html, '<p class="term-title">Empresa prestadora</p>'));
        $this->assertSame(filled($customer), str_contains($html, '<p class="term-title">Cliente</p>'));

        $extractor = (new ExecutableFinder)->find('pdftotext');
        foreach ([$preview, Storage::disk('private')->get($issued->pdfFile->storage_key)] as $index => $pdf) {
            $this->assertGreaterThan(0, app(PdfValidator::class)->inspect($pdf)->getPageCount());
            if ($extractor) {
                $text = (new Process([$extractor, '-', '-'], input: $pdf))->mustRun()->getOutput();
                $this->assertStringContainsString($title, $text);
                $this->assertStringNotContainsString('DEMONSTRAÇÃO', mb_strtoupper($text));
                $this->assertSame($index === 0, str_contains($text, 'RASCUNHO'));
                $this->assertStringContainsString('Calibração de 20 manômetros', $text);
                $this->assertStringContainsString('Pontos 45 e 90', $text);
                $this->assertSame($type === 'technical', str_contains($text, 'Responsabilidades das partes'));
                $this->assertSame(filled($supplier), str_contains($text, "Bancada 12\nTurno 2"));
                $this->assertSame(filled($customer), str_contains($text, 'Acesso 45'));
            }
        }
    }

    public static function proposalNotes(): array
    {
        return [
            'legacy copy' => [null],
            'commercial text' => ["Entrega agendada\nPortaria 2"],
        ];
    }

    #[DataProvider('proposalNotes')]
    public function test_request_notes_stay_private_in_drafts_previews_and_new_revisions(?string $public): void
    {
        $actor = $this->member->user;
        $requests = app(ManageCustomerRequests::class);
        $internal = "INTERNO-030\r\nConferir equipamentos.";
        $request = $requests->save($actor, [
            'customer_id' => $this->customer->id, 'notes' => $internal,
            'items' => [['description' => 'Solicitação de teste', 'quantity' => 1]],
        ]);
        $request = $requests->submit($actor, $request, $request->version);
        $convert = app(ConvertCustomerRequest::class);
        $this->assertNull($convert->prepare($actor, $request->id)['notes']);
        $proposal = $convert->execute($actor, $request->id, $this->data);
        $draft = $proposal->draftRevision;
        $legacy = " INTERNO-030\nConferir equipamentos. ";
        $draft->update(['notes' => $legacy]);
        $this->assertNull($proposal->draftData()['notes']);
        $this->assertNull(CaseImpact::commercial($draft, ['notes' => $internal])['notes']);
        $this->invalid(fn () => app(SaveProposalDraft::class)->execute($actor, ['notes' => $internal] + $proposal->draftData(), $proposal, $proposal->fingerprint()), 'notes');
        $this->assertSame($legacy, $draft->refresh()->notes);
        if ($public !== null) {
            $proposal = app(SaveProposalDraft::class)->execute($actor, ['notes' => $public] + $proposal->draftData(), $proposal, $proposal->fingerprint());
        }

        $issuer = app(IssueProposalRevision::class);
        $fingerprint = $proposal->fingerprint();
        $preview = $issuer->preview($actor, $proposal, $draft->id);
        $issued = $issuer->execute($actor, $proposal, $draft->id, $fingerprint);
        $this->assertSame($public, $issued->notes);
        $this->assertSame($public, $issued->snapshot['terms']['notes']);
        $this->assertSame($fingerprint, $issued->fingerprint());
        $this->assertStringNotContainsString('INTERNO-030', json_encode($issued->snapshot, JSON_THROW_ON_ERROR));
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            foreach ([$preview, Storage::disk('private')->get($issued->pdfFile->storage_key)] as $pdf) {
                $text = (new Process([$extractor, '-', '-'], input: $pdf))->mustRun()->getOutput();
                $this->assertStringNotContainsString('INTERNO-030', $text);
                $this->assertSame($public !== null, str_contains($text, 'Entrega agendada'));
            }
        }

        $next = app(CreateProposalRevision::class)->execute($actor, $proposal, $issued->id, 'Ajuste de prazo');
        $this->assertSame($public, $next->notes);
        $this->assertSame($internal, $request->refresh()->notes);
    }

    public function test_legacy_drafts_require_review_before_preview_or_number_reservation(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $issuer = app(IssueProposalRevision::class);
        foreach (['commercial', 'technical'] as $oldType) {
            $this->data['registration_key'] = (string) Str::uuid();
            if ($oldType === 'technical') {
                unset($this->data['supplier_responsibilities'], $this->data['customer_responsibilities']);
            }
            $proposal = $this->save();
            $draft = $proposal->draftRevision;
            $expected = $draft->model_type;
            $draft->update(['model_type' => $oldType]);
            $this->invalid(fn () => $issuer->preview($actor, $proposal, $draft->id), 'revision');
            $this->invalid(fn () => $issuer->execute($actor, $proposal, $draft->id, $draft->fingerprint()), 'revision');
            $this->assertSame(0, DocumentNumber::count());
            $this->get(route('proposals.document', ['tenant' => $this->member->tenant->slug, 'proposal' => $proposal->id, 'revision' => $draft->id]))
                ->assertStatus(409)->assertSee('Confira as responsabilidades');
            $this->activate($this->member);
            Livewire::test(ViewProposal::class, ['record' => $proposal->id])->assertSee('Confira as responsabilidades')
                ->assertActionHidden('preview')->assertActionHidden('issue');
            Livewire::test(EditProposal::class, ['record' => $proposal->id])->assertSee('Confira as responsabilidades')
                ->assertSet('data.supplier_responsibilities', $draft->supplier_responsibilities)
                ->call('save')->assertHasNoFormErrors()->assertRedirect();
            $this->assertSame($expected, $draft->refresh()->model_type);
            $this->assertNull($draft->responsibilityWarning());
            $this->assertNotEmpty($issuer->preview($actor, $proposal, $draft->id));
        }
    }

    public function test_latest_revision_moves_between_exclusive_queues_in_company_timezone(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $this->roleFor($this->member, PermissionKey::ProposalsRecordDecision);
        $proposal = $this->save();
        $check = function (int $drafts, int $awaiting, int $expired = 0) {
            $page = Livewire::withQueryParams([])->test(Overview::class);
            $cards = $page->instance()->indicators();
            $this->assertSame(['Solicitações', 'Pendentes de ação', 'Aguardando aprovação', 'Canceladas'], array_column($cards, 'label'));
            $this->assertSame([$drafts + $expired, $awaiting, 0], array_column(array_slice($cards, 1), 'count'));
            foreach (array_slice($cards, 1) as $card) {
                $page->assertSee($card['url']);
                parse_str(parse_url($card['url'], PHP_URL_QUERY), $params);
                Livewire::withQueryParams($params)->test(ListProposals::class)->assertCountTableRecords($card['count']);
            }
            Livewire::withQueryParams([])->test(ListProposals::class)
                ->filterTable('status', 'draft')->assertCountTableRecords($drafts)
                ->filterTable('status', 'expired')->assertCountTableRecords($expired)
                ->filterTable('status', 'pending')->assertCountTableRecords($drafts + $awaiting);
        };
        $check(1, 0);
        $issued = app(IssueProposalRevision::class)->execute($actor, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
        $check(0, 1);
        $expiry = now($this->member->tenant->timezone)->addDays(30)->endOfDay();
        $this->travelTo($expiry, fn () => $check(0, 1));
        $this->travelTo($expiry->copy()->addSecond(), fn () => $check(0, 0, 1));
        $this->data['registration_key'] = (string) Str::uuid();
        $this->save();
        $check(1, 1);
        $this->travelTo($expiry->copy()->addSecond(), fn () => $check(1, 0, 1));
        app(CreateProposalRevision::class)->execute($actor, $proposal, $issued->id, 'Revisão fictícia');
        $check(2, 0);
        for ($i = 0; $i < 9; $i++) {
            $this->data['registration_key'] = (string) Str::uuid();
            $this->save();
        }
        $check(11, 0);
        Livewire::test(ListProposals::class)->filterTable('status', 'draft')->call('gotoPage', 2)
            ->assertCanSeeTableRecords([$proposal])->assertTableActionVisible('edit', $proposal);
        $decision = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($decision);
        $this->roleFor($decision, PermissionKey::ProposalsRecordDecision);
        $this->actingAs($decision->user);
        $cards = Livewire::test(Overview::class)->assertDontSee('Pendentes de ação')->instance()->indicators();
        $this->assertSame(['Aguardando aprovação', 'Canceladas'], array_column($cards, 'label'));
        Livewire::withQueryParams(['filters' => ['status' => ['value' => 'action_required']]])->test(ListProposals::class)->assertCountTableRecords(0);
        $this->assertStringContainsString('awaiting_approval', $cards[0]['url']);
        $this->assertSame(0, $cards[0]['count']);
        Livewire::withQueryParams(['filters' => ['status' => ['value' => 'pending']]])->test(ListProposals::class)->assertCountTableRecords(0);
        Livewire::test(ListProposals::class)->filterTable('status', 'draft')->assertTableActionHidden('edit', $proposal);
    }

    public function test_preview_issue_and_new_revision_preserve_exact_pdf_price_number_and_snapshot(): void
    {
        $actor = $this->member->user;
        $this->data['items'][0] += ['technical_instructions' => "Faixa de 0 a 100 bar\nTAG: MAN-001", 'notes' => 'Condição para o cliente'];
        $this->data['general_conditions'] = 'Condição exclusiva da proposta';
        $this->data['reviewer_name'] = 'Nome livre da revisão inicial';
        $proposal = $this->save();
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['conditions' => 'Condição posterior']]);
        $draft = $proposal->draftRevision;
        $issue = app(IssueProposalRevision::class);
        $preview = $issue->preview($actor, $proposal, $draft->id);
        $this->assertGreaterThan(0, app(PdfValidator::class)->inspect($preview)->getPageCount());
        $this->assertSame(0, DocumentNumber::count());
        $this->assertSame(0, StoredFile::count());

        $fingerprint = $draft->fingerprint();
        $first = $issue->execute($actor, $proposal, $draft->id, $fingerprint);
        $proposal->refresh();
        $this->assertSame('awaiting_approval', $first->status);
        $this->assertSame($first->id, $proposal->current_revision_id);
        $this->assertSame(DocumentNumberState::Assigned, $proposal->number->state);
        $this->assertStringStartsWith('PROP-', $proposal->number->display_number);
        $this->assertSame(FilePurpose::ProposalPdf, $first->pdfFile->purpose);
        $firstBytes = Storage::disk('private')->get($first->pdfFile->storage_key);
        $this->assertSame(hash('sha256', $firstBytes), $first->pdfFile->sha256);
        $this->assertSame(ProposalSnapshot::hash($first->snapshot), $first->content_hash);
        $this->assertSame('pdf.proposal-v8', $first->snapshot['template']);
        $this->assertSame($this->data['items'][0]['technical_instructions'], $first->snapshot['items'][0]['technical_instructions']);
        $this->view('pdf.proposal-v8', ['snapshot' => $first->snapshot, 'draft' => false, 'logo' => null])
            ->assertSee('Condição exclusiva da proposta')->assertDontSee('Condição posterior')
            ->assertSee('Rev. 00')->assertDontSee('Revisão 00')
            ->assertSee('Proposta técnico-comercial')->assertSee('Instruções técnicas: Faixa de 0 a 100 bar')->assertSee('TAG: MAN-001')
            ->assertSee('Observações comerciais: Condição para o cliente');
        $this->assertSame('2200.00', $first->snapshot['totals']['grand_total']);
        $this->assertSame('110.25', $first->snapshot['items'][0]['unit_price']);
        $this->assertSame($first->snapshot['items'][0], $first->items->sole()->service_snapshot);
        $this->assertSame($first->pdf_file_id, $issue->execute($actor, $proposal, $first->id, $fingerprint)->pdf_file_id);
        $this->assertSame(1, StoredFile::count());
        $this->assertDenied(fn () => $first->items->sole()->update(['unit_price' => '99.00']));
        $this->assertDenied(fn () => $first->update(['technical_scope' => 'Mudança retroativa']));
        $this->assertDenied(fn () => app(SaveProposalDraft::class)->execute($actor, $this->data, $proposal, $fingerprint));

        $create = app(CreateProposalRevision::class);
        $next = $create->execute($actor, $proposal, $first->id, 'Ajuste de preço solicitado');
        $this->assertSame('Nome livre da revisão inicial', $first->refresh()->snapshot['terms']['reviewer_name']);
        $this->assertDenied(fn () => $first->update(['reviewer_name' => 'Troca retroativa']));
        $this->assertSame($actor->name, $next->reviewer_name);
        $this->assertSame('Condição exclusiva da proposta', $next->general_conditions);
        $this->assertSame(1, $next->revision_no);
        $this->assertSame($first->id, $next->base_revision_id);
        $this->assertSame($next->id, $create->execute($actor, $proposal, $first->id, 'Ajuste de preço solicitado')->id);
        $this->invalid(fn () => $create->execute($actor, $proposal, $first->id, 'Outra revisão'), 'reason');
        $this->assertSame($first->id, $proposal->refresh()->current_revision_id);
        $this->assertSame('110.25', $next->items->sole()->unit_price);
        $this->assertNull($next->items->sole()->service_snapshot);
        $this->customer->update(['legal_name' => 'Cliente atualizado fictício']);
        $this->service->classificationPrices()->sole()->update(['suggested_price' => '300.00']);
        $this->service->update(['name' => 'Serviço atualizado fictício']);
        $edit = $proposal->draftData();
        $edit['model_type'] = 'technical';
        $edit['supplier_responsibilities'] = null;
        $edit['customer_responsibilities'] = " \t\r\n";
        $edit['reviewer_name'] = '';
        $edit['items'][0]['unit_price'] = '125.00';
        $proposal = app(SaveProposalDraft::class)->execute($actor, $edit, $proposal, $proposal->fingerprint());
        $new = $issue->execute($actor, $proposal, $next->id, $proposal->fingerprint());
        $this->assertSame($new->id, $proposal->refresh()->current_revision_id);
        $this->assertSame(1, DocumentNumber::count());
        $this->assertSame('pdf.proposal-v8', $new->snapshot['template']);
        $this->assertNull($new->snapshot['terms']['reviewer_name']);
        $this->assertSame($this->data['items'][0]['technical_instructions'], $new->snapshot['items'][0]['technical_instructions']);
        $this->view('pdf.proposal-v8', ['snapshot' => $new->snapshot, 'draft' => false, 'logo' => null])
            ->assertSee('Rev. 01')->assertDontSee('Revisão 01')
            ->assertSee('Proposta comercial')->assertSee('Instruções técnicas: Faixa de 0 a 100 bar')->assertSee('TAG: MAN-001')
            ->assertSee('Observações comerciais: Condição para o cliente');
        $this->assertSame($first->snapshot['number'], $new->snapshot['number']);
        $this->assertSame('2495.00', $new->snapshot['totals']['grand_total']);
        $this->assertSame('Cliente atualizado fictício', $new->snapshot['customer']['legal_name']);
        $first->refresh();
        $this->assertSame('Cliente fictício DEV-030', $first->snapshot['customer']['legal_name']);
        $this->assertSame('2200.00', $first->grand_total);
        $this->assertSame($firstBytes, Storage::disk('private')->get($first->pdfFile->storage_key));
        $this->assertNotSame($first->pdf_file_id, $new->pdf_file_id);
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            foreach (['00' => $firstBytes, '01' => Storage::disk('private')->get($new->pdfFile->storage_key)] as $revision => $bytes) {
                $text = (new Process([$extractor, '-', '-'], input: $bytes))->mustRun()->getOutput();
                $this->assertMatchesRegularExpression("/FM-COM-001\s*\|\s*Rev\\. $revision\s*\|\s*Folha/", $text);
                $this->assertStringNotContainsString('Rev. 07', $text);
            }
        }

        $this->actingAs($actor);
        $tenant = $this->member->tenant->slug;
        $this->get(route('proposals.document', ['tenant' => $tenant, 'proposal' => $proposal->id, 'revision' => $first->id]))->assertOk()->assertContent($firstBytes);
        $this->get(route('private-files.download', ['tenant' => $tenant, 'identifier' => $first->pdfFile->identifier]))->assertOk()->assertContent($firstBytes);
        $technician = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($technician);
        $this->roleFor($technician, PermissionKey::ExecutionsRecord, PermissionKey::WorkOrdersManage);
        $this->actingAs($technician->user);
        $this->get(route('proposals.document', ['tenant' => $tenant, 'proposal' => $proposal->id, 'revision' => $first->id]))->assertForbidden();
        $this->get(route('private-files.download', ['tenant' => $tenant, 'identifier' => $first->pdfFile->identifier]))->assertForbidden();
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ProposalsManage);
        $this->actingAs($other->user);
        $this->get(route('proposals.document', ['tenant' => $other->tenant->slug, 'proposal' => $proposal->id, 'revision' => $first->id]))->assertNotFound();
        $this->get(route('private-files.download', ['tenant' => $other->tenant->slug, 'identifier' => $first->pdfFile->identifier]))->assertNotFound();
    }

    public function test_failed_render_and_concurrent_edit_leave_reservation_retryable_without_formalizing(): void
    {
        $actor = $this->member->user;
        $proposal = $this->save();
        $draft = $proposal->draftRevision;
        $fingerprint = $proposal->fingerprint();
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->once()->andThrow(new \RuntimeException('Falha fictícia de renderização')));
        try {
            app(IssueProposalRevision::class)->execute($actor, $proposal, $draft->id, $fingerprint);
            $this->fail('PDF failure formalized a proposal.');
        } catch (\RuntimeException $failure) {
            $this->assertSame('Falha fictícia de renderização', $failure->getMessage());
        }
        $reservation = DocumentNumber::sole();
        $this->assertSame(DocumentNumberState::Reserved, $reservation->state);
        $this->assertNull($proposal->refresh()->document_number_id);
        $this->assertSame('draft', $draft->refresh()->status);
        $this->assertSame(0, StoredFile::count());

        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'DEMO');
        $bytes = $pdf->Output('S');
        $this->forgetMock(PdfRenderer::class);
        $this->mock(PdfRenderer::class, function ($mock) use ($actor, $proposal, $fingerprint, $bytes) {
            $mock->shouldReceive('renderProposal')->once()->andReturnUsing(function () use ($actor, $proposal, $fingerprint, $bytes) {
                $data = $proposal->draftData();
                $data['items'][0]['unit_price'] = '130.00';
                app(SaveProposalDraft::class)->execute($actor, $data, $proposal, $fingerprint);

                return $bytes;
            });
        });
        $this->invalid(fn () => app(IssueProposalRevision::class)->execute($actor, $proposal, $draft->id, $fingerprint), 'revision');
        $this->assertSame(0, StoredFile::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
        $this->assertSame(DocumentNumberState::Reserved, $reservation->refresh()->state);
        $this->forgetMock(PdfRenderer::class);
        $proposal->refresh();
        $result = app(IssueProposalRevision::class)->execute($actor, $proposal, $draft->id, $proposal->fingerprint());
        $this->assertSame('awaiting_approval', $result->status);
        $this->assertSame('2595.00', $result->grand_total);
        $this->assertSame($reservation->id, $proposal->refresh()->document_number_id);
        $this->assertSame(DocumentNumberState::Assigned, $reservation->refresh()->state);
        $this->assertSame(1, DocumentNumber::count());
    }

    public function test_multi_page_pdf_embeds_logo_and_protects_original_bytes_after_brand_change(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CompanyManage);
        $files = app(PrivateFiles::class);
        $logo = $files->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->image('logo-ficticio.png', 120, 40));
        $line = $this->data['items'][0];
        $this->data['items'] = array_map(fn ($index) => ['description' => 'Item de demonstração '.$index.' — serviço de calibração por quantidade', 'quantity' => '1', 'discount' => '0'] + $line, range(1, 45));
        $this->data['model_type'] = 'commercial';
        $proposal = $this->save();
        $version = app(IssueProposalRevision::class)->execute($actor, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
        $bytes = Storage::disk('private')->get($version->pdfFile->storage_key);
        $this->assertGreaterThan(1, app(PdfValidator::class)->inspect($bytes)->getPageCount());
        $this->assertSame($logo->id, $version->snapshot['issuer']['logo']['id']);
        $this->assertSame($logo->sha256, $version->snapshot['issuer']['logo']['sha256']);
        $replacement = $files->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->image('novo-logo-ficticio.png', 160, 50));
        $this->assertNotSame($logo->id, $replacement->id);
        $this->assertSame($bytes, $files->read($actor, $version->pdfFile->identifier)[1]);
        $this->assertSame($logo->id, $version->refresh()->snapshot['issuer']['logo']['id']);
        Storage::disk('private')->put($version->pdfFile->storage_key, 'Conteúdo fictício corrompido');
        $this->actingAs($actor);
        $this->get(route('proposals.document', ['tenant' => $this->member->tenant->slug, 'proposal' => $proposal->id, 'revision' => $version->id]))->assertStatus(409);
        $this->activate($this->member);
        $this->assertSame($version->pdf_file_id, $version->refresh()->pdf_file_id);
    }

    public function test_old_snapshots_and_pending_edits_keep_their_original_conditions_even_after_a_change_of_defaults(): void
    {
        $base = $this->save()->draftRevision;
        $snapshot = app(ProposalSnapshot::class)->capture($base, null);
        unset($snapshot['terms']['general_conditions']);
        $snapshot['issuer']['conditions'] = 'Condições originais';
        $base->snapshot = $snapshot;
        TenantSetting::firstOrCreate([])->update(['document_defaults' => ['conditions' => 'Novo padrão']]);
        $pending = $snapshot['terms'] + ['items' => $snapshot['items']];
        $this->assertSame('Condições originais', CaseImpact::commercial($base, $pending)['general_conditions']);
        $this->assertNull(CaseImpact::commercial($base, ['general_conditions' => null] + $pending)['general_conditions']);
        $this->view('pdf.proposal-v8', ['snapshot' => $snapshot, 'draft' => false, 'logo' => null])
            ->assertSee('Condições originais')->assertDontSee('Novo padrão');
        $snapshot['terms']['general_conditions'] = null;
        $this->view('pdf.proposal-v8', ['snapshot' => $snapshot, 'draft' => false, 'logo' => null])
            ->assertDontSee('Condições originais')->assertDontSee('Novo padrão');
    }

    public function test_missing_required_terms_and_stale_fingerprint_do_not_reserve_number(): void
    {
        $this->data['payment_terms'] = null;
        $proposal = $this->save();
        $issue = app(IssueProposalRevision::class);
        $this->invalid(fn () => $issue->execute($this->member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint()), 'payment_terms');
        $this->invalid(fn () => $issue->execute($this->member->user, $proposal, $proposal->draftRevision->id, 'stale'), 'revision');
        $this->assertSame(0, DocumentNumber::count());
    }
}
