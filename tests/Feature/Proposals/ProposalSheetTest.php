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
        return ['curta' => [1, 1], 'várias folhas' => [13, 2]];
    }

    #[DataProvider('pageCounts')]
    public function test_preview_download_and_share_use_the_same_frozen_commercial_sheet(int $items, int $pages): void
    {
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private', 'services.proposal_origin' => 'https://localhost']);
        $this->member = $member = TenantMembership::factory()->create();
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
            'technical_scope' => 'Conferência de instrumentos', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'items' => array_fill(0, $items, ['service_id' => $service->id, 'quantity' => '2', 'unit_price' => '110.25', 'discount' => '5.00',
                'planned_mode' => 'laboratory', 'classification_hint' => 'non_accredited']),
        ]);

        $revision = app(IssueProposalRevision::class)->execute($member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
        $reference->update(['suggested_price' => '1234.56']);
        $customer->update(['legal_name' => 'Nome posterior']);
        $snapshot = $revision->refresh()->snapshot;
        $this->assertArrayNotHasKey('suggested_price', $snapshot['items'][0]);
        $this->assertArrayNotHasKey('price_source', $snapshot['items'][0]);
        $sheet = CaseProposalSheet::data(new ServiceCase, $revision, [], []);
        $this->assertFalse($sheet['legacy_sheet']);
        $legacy = array_replace($snapshot, [
            'template' => 'pdf.proposal-v3',
            'template_checksum' => ProposalSnapshot::templateChecksum('pdf.proposal-v3'),
        ]);
        $this->assertTrue(CaseProposalSheet::fromSnapshot($legacy, false, null)['legacy_sheet']);
        $this->view('pdf.proposal-v3', ['snapshot' => $legacy, 'logo' => null])->assertSee('PROPOSTA • DEMONSTRAÇÃO');
        $paper = trim(view('pdf.proposal-page-v4', compact('sheet'))->render());
        $this->view('pdf.proposal-v4', ['snapshot' => $snapshot, 'logo' => null])->assertSee($paper, false);
        $total = $items === 1 ? 'R$ 215,50' : 'R$ 2.801,50';
        $expected = ['FM-COM-001', 'Rev. 07', 'Cliente da emissão', 'Não acreditado', '110,25', 'Desconto: R$ 5,00', '215,50', $total];
        $hidden = ['DEMONSTRAÇÃO', 'Demonstração', 'RASCUNHO', 'Nome posterior', '9.876,54', '1.234,56', 'price_source', 'suggested_price'];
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
            $this->assertStringContainsString("Folha $pages/$pages", $text);
            $this->assertSame($items, substr_count($text, 'Não acreditado'));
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
