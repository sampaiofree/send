<?php

namespace Tests\Feature\Proposals;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\ShareProposal;
use App\Enums\PermissionKey;
use App\Filament\Support\CaseProposalSheet;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Services\Documents\PdfValidator;
use App\Services\Proposals\ProposalSnapshot;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ProposalSheetTest extends AuthorizationTestCase
{
    use CreatesProposalFromRequest;

    private TenantMembership $member;

    public static function pageCounts(): array
    {
        return [
            'curta' => [1, 1],
            'reduz linhas em branco' => [2, 1],
            'treze itens curtos' => [13, 1],
            'várias folhas' => [30, 2],
        ];
    }

    #[DataProvider('pageCounts')]
    public function test_preview_download_and_share_use_the_same_frozen_commercial_sheet(int $items, int $pages): void
    {
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private', 'services.proposal_origin' => 'https://localhost']);
        $this->member = $member = TenantMembership::factory()->create();
        $registration = $items === 1 ? null : '001.234.567';
        $member->tenant->update(['state_registration' => $registration]);
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert,
            PermissionKey::CustomersManage, PermissionKey::ProposalsManage, PermissionKey::ProposalsShare);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente da emissão']);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'default_classification' => 'non_accredited',
            'requires_asset' => false, 'compatibility_mode' => 'all', 'commercial_description' => 'Calibração de referência']);
        $reference = $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '9876.54']);
        $proposal = $this->proposalFromRequest([
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id,
            'issue_date' => now($member->tenant->timezone)->toDateString(), 'valid_until' => now($member->tenant->timezone)->addDays(30)->toDateString(),
            'reviewer_name' => 'Ana Nunes', 'technical_scope' => ($items === 2 ? str_repeat("Condição técnica.\n", 16) : '').'Conferência de instrumentos', 'general_conditions' => 'Agendar a entrega.', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'items' => array_fill(0, $items, ['service_id' => $service->id, 'quantity' => '2', 'unit_price' => '110.25', 'discount' => '5.00',
                'planned_mode' => 'laboratory', 'classification_hint' => 'non_accredited']),
        ]);

        $revision = app(IssueProposalRevision::class)->execute($member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
        $reference->update(['suggested_price' => '1234.56']);
        $customer->update(['legal_name' => 'Nome posterior']);
        $member->tenant->update(['state_registration' => '1111111111']);
        $snapshot = $revision->refresh()->snapshot;
        $this->assertSame($registration, $snapshot['issuer']['state_registration']);
        $this->assertArrayNotHasKey('suggested_price', $snapshot['items'][0]);
        $this->assertArrayNotHasKey('price_source', $snapshot['items'][0]);
        $sheet = CaseProposalSheet::data(new ServiceCase, $revision, [], []);
        $this->assertFalse($sheet['legacy_sheet']);
        $legacy = array_replace($snapshot, [
            'template' => 'pdf.proposal-v3',
            'template_checksum' => ProposalSnapshot::templateChecksum('pdf.proposal-v3'),
        ]);
        unset($legacy['issuer']['state_registration']);
        $legacySheet = CaseProposalSheet::fromSnapshot($legacy, false, null);
        $this->assertTrue($legacySheet['legacy_sheet']);
        $this->view('pdf.proposal-page-v7', ['sheet' => $legacySheet])
            ->assertSee('PROPOSTA • DEMONSTRAÇÃO')->assertDontSee('Insc. Estadual');
        $this->assertTrue(ProposalSnapshot::usesSharedSheet('pdf.proposal-v4'));
        $this->assertNotSame(ProposalSnapshot::templateChecksum('pdf.proposal-v4'), $snapshot['template_checksum']);
        $this->assertTrue(ProposalSnapshot::usesSharedSheet('pdf.proposal-v5'));
        $this->assertNotSame(ProposalSnapshot::templateChecksum('pdf.proposal-v5'), $snapshot['template_checksum']);
        $this->view('pdf.proposal-v3', ['snapshot' => $legacy, 'logo' => null])->assertSee('PROPOSTA • DEMONSTRAÇÃO');
        $this->assertTrue(ProposalSnapshot::usesSharedSheet('pdf.proposal-v6'));
        $this->assertNotSame(ProposalSnapshot::templateChecksum('pdf.proposal-v6'), $snapshot['template_checksum']);
        $this->assertSame('pdf.proposal-v8', $sheet['template']);
        $this->assertTrue(ProposalSnapshot::usesSharedSheet('pdf.proposal-v7'));
        $this->assertSame('js/proposal-pagination.js', ProposalSnapshot::paginationScript('pdf.proposal-v7'));
        $this->assertNotSame(ProposalSnapshot::templateChecksum('pdf.proposal-v7'), $snapshot['template_checksum']);
        unset($legacy['terms']['reviewer_name']);
        $this->view('pdf.proposal-page-v7', ['sheet' => CaseProposalSheet::fromSnapshot($legacy, false, null)])
            ->assertDontSee('Ana Nunes');
        $paper = trim(view('pdf.proposal-page-v7', compact('sheet'))->render());
        $this->view('pdf.proposal-v8', ['snapshot' => $snapshot, 'logo' => null])->assertSee($paper, false);
        $total = 'R$ '.number_format(215.50 * $items, 2, ',', '.');
        $expected = ['FM-COM-001', 'Ana Nunes', 'Rev. 00', 'Cliente da emissão', 'Não acreditado', '110,25', 'Desconto: R$ 5,00', '215,50', $total];
        $this->assertStringNotContainsString('Revisão 00', $paper);
        $hidden = ['DEMONSTRAÇÃO', 'Demonstração', 'RASCUNHO', 'Nome posterior', '9.876,54', '1.234,56', 'price_source', 'suggested_price'];
        $hidden[] = '1111111111';
        if ($registration === null) {
            $hidden[] = 'Insc. Estadual';
        } else {
            $expected[] = 'Insc. Estadual: '.$registration;
        }
        $bytes = Storage::disk('private')->get($revision->pdfFile->storage_key);
        $reader = app(PdfValidator::class)->inspect($bytes);
        $this->assertSame($pages, $reader->getPageCount());
        for ($i = 1; $i <= $pages; $i++) {
            $box = $reader->getPage($i)->getBoundary();
            $this->assertEqualsWithDelta(595.32, $box->getWidth(), 1);
            $this->assertEqualsWithDelta(841.92, $box->getHeight(), 1);
        }

        $outputs = [$paper];
        if ($extractor = (new ExecutableFinder)->find('pdftotext')) {
            $text = (new Process([$extractor, '-', '-'], input: $bytes))->mustRun()->getOutput();
            $pageTexts = explode("\f", trim($text, "\f\n\r"));
            $this->assertCount($pages, $pageTexts);
            foreach ($pageTexts as $index => $pageText) {
                $this->assertStringContainsString('Rev. 00', $pageText);
                $this->assertStringNotContainsString('Rev. 07', $pageText);
                $this->assertStringContainsString('Folha '.($index + 1).'/'.$pages, $pageText);
            }
            $this->assertSame($items, substr_count($text, 'Não acreditado'));
            $this->assertSame(1, substr_count($text, 'Autorização do cliente para execução do serviço'));
            $this->assertSame($items === 2 ? 16 : 0, substr_count($text, 'Condição técnica.'));
            $outputs[] = $text;
        }
        foreach ($outputs as $output) {
            foreach ($expected as $value) {
                $this->assertStringContainsString($value, $output);
            }
            foreach ($hidden as $value) {
                $this->assertStringNotContainsString($value, $output);
            }
        }

        $url = app(ShareProposal::class)->copy($member->user, $proposal->id, $revision->id);
        $this->get($url)->assertOk()->assertContent($bytes);
        $this->activate($member);
        $this->actingAs($member->user)->get(route('proposals.document', [
            'tenant' => $member->tenant->slug, 'proposal' => $proposal->id, 'revision' => $revision->id,
        ]))->assertOk()->assertContent($bytes);
    }
}
