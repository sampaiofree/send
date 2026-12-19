<?php

namespace Tests\Feature\Proposals;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Enums\DocumentNumberState;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\StoredFile;
use App\Models\TenantMembership;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Files\PrivateFiles;
use App\Services\Proposals\ProposalSnapshot;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ProposalIssuanceTest extends AuthorizationTestCase
{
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
        $this->roleFor($member, PermissionKey::ProposalsManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage);
        $this->customer = $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício DEV-030', 'new_locations' => [['name' => 'Instalação fictícia', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $this->service = $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'suggested_price' => '200.00', 'commercial_description' => 'Calibração fictícia']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data = [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id, 'model_type' => 'technical',
            'issue_date' => now($member->tenant->timezone)->toDateString(), 'valid_until' => now($member->tenant->timezone)->addDays(30)->toDateString(),
            'technical_scope' => 'Calibração de 20 manômetros', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'customer_responsibilities' => 'Disponibilizar equipamentos', 'supplier_responsibilities' => 'Executar o serviço',
            'items' => [['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '20', 'unit_price' => '110.25', 'discount' => '5.00', 'planned_mode' => 'field']],
        ];
    }

    private function save(): Proposal
    {
        return app(SaveProposalDraft::class)->execute($this->member->user, $this->data);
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

    public function test_preview_issue_and_new_revision_preserve_exact_pdf_price_number_and_snapshot(): void
    {
        $actor = $this->member->user;
        $this->data['items'][0] += ['technical_instructions' => "Faixa de 0 a 100 bar\nTAG: MAN-001", 'notes' => 'Condição para o cliente'];
        $proposal = $this->save();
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
        $this->assertSame('pdf.proposal-v2', $first->snapshot['template']);
        $this->assertSame($this->data['items'][0]['technical_instructions'], $first->snapshot['items'][0]['technical_instructions']);
        $this->view('pdf.proposal-v2', ['snapshot' => $first->snapshot, 'draft' => false, 'logo' => null])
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
        $this->assertSame(1, $next->revision_no);
        $this->assertSame($first->id, $next->base_revision_id);
        $this->assertSame($next->id, $create->execute($actor, $proposal, $first->id, 'Ajuste de preço solicitado')->id);
        $this->invalid(fn () => $create->execute($actor, $proposal, $first->id, 'Outra revisão'), 'reason');
        $this->assertSame($first->id, $proposal->refresh()->current_revision_id);
        $this->assertSame('110.25', $next->items->sole()->unit_price);
        $this->assertNull($next->items->sole()->service_snapshot);
        $this->customer->update(['legal_name' => 'Cliente atualizado fictício']);
        $this->service->update(['suggested_price' => '300.00', 'name' => 'Serviço atualizado fictício']);
        $edit = $proposal->draftData();
        $edit['model_type'] = 'commercial';
        $edit['items'][0]['unit_price'] = '125.00';
        $proposal = app(SaveProposalDraft::class)->execute($actor, $edit, $proposal, $proposal->fingerprint());
        $new = $issue->execute($actor, $proposal, $next->id, $proposal->fingerprint());
        $this->assertSame($new->id, $proposal->refresh()->current_revision_id);
        $this->assertSame(1, DocumentNumber::count());
        $this->assertSame('pdf.proposal-v2', $new->snapshot['template']);
        $this->assertSame($this->data['items'][0]['technical_instructions'], $new->snapshot['items'][0]['technical_instructions']);
        $this->view('pdf.proposal-v2', ['snapshot' => $new->snapshot, 'draft' => false, 'logo' => null])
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
