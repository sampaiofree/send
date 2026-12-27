<?php

namespace Tests\Feature\Custody;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Custody\IssueCustodyReceipt;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\ServiceCases\TransitionCases;
use App\Enums\AssetCustodyEventType;
use App\Enums\PermissionKey;
use App\Filament\Resources\ServiceCaseResource\Pages\ViewServiceCase;
use App\Livewire\ServiceCases\CaseCustody;
use App\Livewire\ServiceCases\CaseCustodyReceipts;
use App\Models\AssetType;
use App\Models\CustodyReceipt;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Documents\PdfRenderer;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;

final class CustodyReceiptTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private ServiceCase $case;

    private AssetType $type;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private']);
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::NumberingManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage,
            PermissionKey::CustodyRecord, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage);
        app(TransitionCases::class)->execute($member->user, ['initial_counter' => 4100, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->case = $this->createCase();
        $this->type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant->refresh());
    }

    private function createCase(): ServiceCase
    {
        $user = $this->member->user;
        $customer = app(ManageCustomers::class)->save($user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício — Recibos']);
        $request = app(ManageCustomerRequests::class)->save($user, ['customer_id' => $customer->id, 'items' => []]);

        return ServiceCase::whereCustomerRequestId($request->id)->sole();
    }

    private function receive(ServiceCase $case, int $start, int $quantity, string $time): array
    {
        $user = $this->member->user;
        $ids = [];
        foreach (range($start, $start + $quantity - 1) as $i) {
            $ids[] = AssetFixture::existing([
                'customer_id' => $case->customer_id, 'asset_type_id' => $this->type->id, 'status' => 'active',
                'name' => 'Manômetro de teste '.$i, 'tag' => 'REC-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            ])->id;
        }

        return app(RecordAssetCustody::class)->execute($user, $case->customerRequest, (string) Str::uuid(), AssetCustodyEventType::Received, [
            'asset_ids' => $ids, 'occurred_at' => $time, 'condition_notes' => 'Observação interna de teste',
        ])->pluck('id')->all();
    }

    public function test_received_equipment_explains_why_removal_is_blocked_and_has_no_submit_action(): void
    {
        $this->receive($this->case, 1, 1, '2025-01-02 10:00:00');
        $assetId = $this->case->customerRequest->custodyEvents()->sole()->asset_id;
        $table = Livewire::test(CaseCustody::class, ['caseId' => $this->case->id])
            ->mountTableAction('removeEquipment', $assetId)
            ->assertMountedActionModalSee('já teve recebimento registrado');
        $this->assertNull($table->instance()->getMountedAction()->getModalSubmitAction());
        $table->callMountedAction()->assertNotDispatched('case-items-saved')->assertCountTableRecords(1);
    }

    public function test_case_preselects_all_pages_and_downloads_the_original_multipage_pdf(): void
    {
        $ids = array_merge(
            $this->receive($this->case, 1, 100, '2025-01-03 09:02:00'),
            $this->receive($this->case, 101, 100, '2025-01-03 09:07:00'),
            $this->receive($this->case, 201, 100, '2025-01-03 09:15:00'),
            $this->receive($this->case, 301, 1, '2025-01-03 09:20:00'),
        );
        Livewire::withQueryParams(['aba' => 'itens', 'subaba' => 'recebimento', 'custodia' => 'recibos'])
            ->test(ViewServiceCase::class, ['record' => $this->case->id])
            ->assertSee('Equipamentos')->assertSee('Recibos de entrega')->assertSee('Emitir recibo');

        $url = '/app/'.$this->member->tenant->slug.'/atendimentos/'.$this->case->id.'?aba=itens&subaba=recebimento&custodia=';
        if ($sample = getenv('CUSTODY_RECEIPT_SAMPLE')) {
            file_put_contents($sample.'.selection.html', $this->get('https://localhost'.$url.'emitir')->assertOk()->getContent());
            $this->activate($this->member);
            Filament::setTenant($this->member->tenant);
        }
        $form = Livewire::test(CaseCustodyReceipts::class, ['caseId' => $this->case->id, 'issuing' => true])
            ->assertSet('entryIds', $ids)->assertSee('301 entradas selecionadas')
            ->call('gotoPage', 2, 'entradas')->assertSee('REC-026')
            ->set('search', 'REC-301')->assertSee('REC-301')->assertDontSee('REC-001')
            ->call('toggleEntry', $ids[300])->assertSee('300 entradas selecionadas');
        $new = $this->receive($this->case, 302, 1, '2025-01-03 09:22:00')[0];
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(18, 22, 10));
        $form->call('issue')->assertHasNoErrors()->assertRedirect();

        $this->activate($this->member);
        $receipt = CustodyReceipt::query()->sole();
        $this->assertNotNull($receipt->issued_at, 'A geração deve concluir na ação de emissão.');
        $this->assertCount(300, $receipt->snapshot['equipment']);
        $this->assertSame([$ids[300], $new], app(IssueCustodyReceipt::class)->pendingEntries($this->member->user, $this->case)->orderBy('id')->pluck('id')->all());
        $file = $receipt->file;
        $bytes = Storage::disk('private')->get($file->storage_key);
        $this->assertSame(hash('sha256', $bytes), $file->sha256);
        if ($tool = (new ExecutableFinder)->find('pdftotext')) {
            $text = (new Process([$tool, '-', '-'], input: $bytes))->mustRun()->getOutput();
            $this->assertStringContainsString($receipt->issued_at->setTimezone($this->member->tenant->timezone)->format('d/m/Y H:i:s'), $text);
            $this->assertStringContainsString('REC-001', $text);
            $this->assertStringContainsString('REC-300', $text);
            $this->assertStringNotContainsString('REC-301', $text);
            $this->assertStringNotContainsString('09:02:00', $text);
            $this->assertStringNotContainsString('Observação interna de teste', $text);
        }
        if ($sample) {
            file_put_contents($sample, $bytes);
            file_put_contents($sample.'.list.html', $this->get('https://localhost'.$url.'recibos')->assertOk()->getContent());
            $this->activate($this->member);
        }
        $this->case->customer->update(['legal_name' => 'Cliente renomeado']);
        $url = route('private-files.download', ['tenant' => $this->member->tenant->slug, 'identifier' => $file->identifier]);
        $this->get($url)->assertOk()->assertContent($bytes)->assertHeader('Content-Disposition', 'attachment; filename="'.$file->identifier.'.pdf"');
        $this->get($url.'?visualizar=1')->assertOk()->assertContent($bytes)->assertHeader('Content-Disposition', 'inline; filename="'.$file->identifier.'.pdf"');

        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, PermissionKey::CustomerRequestsView);
        $this->actingAs($viewer->user)->get($url)->assertForbidden();
        $foreign = TenantMembership::factory()->create();
        $this->actingAs($foreign->user)->get($url)->assertForbidden();
        $this->get(route('private-files.download', ['tenant' => $foreign->tenant->slug, 'identifier' => $file->identifier]))->assertNotFound();

        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->member->tenant, $viewer->id, 'Cenário fictício de proprietário', 'password');
        $this->activate($viewer);
        $this->assertTrue($viewer->user->can('issueCustodyReceipt', $this->case));
        $this->actingAs($viewer->user)->get($url)->assertOk()->assertContent($bytes);
    }

    public function test_overlapping_selection_and_failed_render_keep_one_reserved_selection_for_retry(): void
    {
        $user = $this->member->user;
        $ids = $this->receive($this->case, 1, 2, '2025-01-03 09:00:00');
        $otherCase = $this->createCase();
        $otherEntry = $this->receive($otherCase, 3, 1, '2025-01-03 09:00:00')[0];
        $action = app(IssueCustodyReceipt::class);
        foreach ([[$otherEntry], [$ids[0], $otherEntry]] as $selection) {
            try {
                $action->prepare($user, $this->case->id, (string) Str::uuid(), $selection);
                $this->fail('Uma entrada de outro atendimento não pode ser emitida.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey('selection', $failure->errors());
            }
        }
        $this->assertSame(0, CustodyReceipt::count());
        $key = (string) Str::uuid();
        $receipt = $action->prepare($user, $this->case->id, $key, [$ids[0]]);
        $this->assertSame($receipt->id, $action->prepare($user, $this->case->id, $key, [$ids[0]])->id);

        try {
            $action->prepare($user, $this->case->id, (string) Str::uuid(), $ids);
            $this->fail('A seleção sobreposta deve ser revista.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('selection', $failure->errors());
        }
        $this->assertSame(1, CustodyReceipt::count());
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderCustodyReceipt')->once()->andThrow(new RuntimeException('Falha simulada')));
        try {
            app(IssueCustodyReceipt::class)->generate($user, $this->case->id, $receipt->id);
            $this->fail('A falha simulada deve chegar à interface.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Falha simulada', $failure->getMessage());
        }
        $this->assertNull($receipt->refresh()->stored_file_id);
        $this->assertNull($receipt->issued_at);
        $equipment = fn () => Livewire::test(CaseCustody::class, ['caseId' => $this->case->id])->searchTable('REC-001');
        $equipment()->assertSee('Não emitido')->assertDontSee('Emitido');
        $this->assertSame([$ids[1]], $action->pendingEntries($user, $this->case)->pluck('id')->all());

        $this->app->forgetInstance(PdfRenderer::class);
        $action = app(IssueCustodyReceipt::class);
        Livewire::test(CaseCustodyReceipts::class, ['caseId' => $this->case->id])
            ->assertSee('PDF pendente')->call('retry', $receipt->id)->assertSee('Visualizar PDF')->assertDontSee('PDF pendente');
        $equipment()->assertSee('Emitido')->assertDontSee('Não emitido');
        $fileId = $receipt->refresh()->stored_file_id;
        $action->generate($user, $this->case->id, $receipt->id);
        $this->assertSame($fileId, $receipt->refresh()->stored_file_id);
        $this->assertSame(1, DB::table('custody_receipt_entries')->where('custody_receipt_id', $receipt->id)->count());
    }
}
