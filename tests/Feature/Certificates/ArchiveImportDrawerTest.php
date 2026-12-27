<?php

namespace Tests\Feature\Certificates;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Portal\CertificateAccess;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Models\ArchiveQrReservation;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Portal\CertificateWhatsApp;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ArchiveImportDrawerTest extends AuthorizationTestCase
{
    public function test_only_authorized_staff_can_open_the_import_drawer(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesDraft);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(ListCertificates::class)->assertActionHidden('importExisting')
            ->mountAction('importExisting')->assertSet('archiveQr', null);
        $this->assertFalse(ArchiveQrReservation::query()->exists());
    }

    public function test_reservation_survives_nested_actions_but_not_discard_or_client_tampering(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesImportExisting, PermissionKey::CustomersManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        $form = Livewire::test(ListCertificates::class)->mountAction('importExisting');
        $qr = $form->get('archiveQr');
        $form->mountAction(TestAction::make('createOption')->schemaComponent('customer_id', 'mountedActionSchema0'))
            ->assertMountedActionModalSee('Cadastrar cliente')->unmountAction(false)->assertSet('archiveQr', $qr)
            ->fillForm(['number' => 'ARQ-01'])->mountAction('discardRegistration')
            ->unmountAction(false)->assertSet('archiveQr', $qr)->assertMountedActionModalSee($qr['url']);
        $this->assertSame($qr['id'], ArchiveQrReservation::query()->sole()->id);
        $form->mountAction('discardRegistration')->callMountedAction()->assertSet('archiveQr', null);
        $this->assertFalse(ArchiveQrReservation::query()->exists());
        $form->mountAction('importExisting');
        $this->assertNotSame($qr['url'], $form->get('archiveQr.url'));
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $form->set('archiveQr.id', $qr['id']);
    }

    public function test_original_number_and_revision_appear_in_the_archive_filter(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $member->tenant->update(['slug' => 'empresa-'.strtolower(Str::random(12))]);
        $this->roleFor($member, PermissionKey::CertificatesImportExisting, PermissionKey::CustomersManage, PermissionKey::NumberingManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        app(ConfigureDocumentNumbering::class)->execute($member->user, DocumentType::Certificate, ['default' => array_replace(NumberingDefaults::format(DocumentType::Certificate), ['prefix' => 'DEMO-', 'initial_counter' => 5001])]);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente de acervo fictício']);
        $member = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesImportExisting);
        $this->actingAs($member->user);
        $page = Livewire::test(ListCertificates::class)->mountAction('importExisting')
            ->assertMountedActionModalSee(['Importe primeiro a revisão vigente', 'Baixar QR Code', 'Copiar link', 'O SEND guarda o PDF sem alterações.']);
        $qr = $page->get('archiveQr');
        $png = route('certificates.archive-qr', ['tenant' => $member->tenant->slug, 'reservation' => $qr['id']]);
        $page->assertMountedActionModalSee([$qr['url'], $png])->callMountedAction()
            ->assertHasActionErrors(['revision' => 'required', 'pdf' => 'required'])
            ->assertSet('archiveQr', $qr)->assertMountedActionModalSee([$qr['url'], $png]);
        $bytes = file_get_contents(base_path('tests/Fixtures/documents/archive-compressed.pdf'));
        $fields = ['customer_id' => $customer->id, 'number' => 'ARQ-001/2025', 'revision' => '02', 'classification' => 'non_accredited', 'issue_date' => '2025-01-14'];
        $page->fillForm($fields + [
            'pdf' => UploadedFile::fake()->createWithContent('incompleto.pdf', substr($bytes, 0, strrpos($bytes, '%%EOF')))])
            ->assertMountedActionModalDontSee('Cadastrar novo equipamento')
            ->assertMountedActionModalSee('Configure a integração')
            ->callMountedAction()->assertHasActionErrors(['pdf'])
            ->assertMountedActionModalSee(['O PDF não tem o marcador de fim de arquivo', $qr['url'], $png])
            ->assertSet('archiveQr', $qr)->assertSchemaStateSet($fields);
        $this->assertFalse(Certificate::query()->exists());
        $page->fillForm(['pdf' => []])
            ->fillForm(['pdf' => UploadedFile::fake()->createWithContent('original.pdf', $bytes)])
            ->callMountedAction()->assertHasNoActionErrors()->filterTable('origin', 'archive')
            ->assertSee('ARQ-001/2025')->assertSee('Revisão 02')->assertSee('14/01/2025');
        $certificate = Certificate::query()->sole();
        $this->assertSame($qr['url'], $certificate->publishedRevision->archiveQr->verification_url);
        $this->assertSame(hash('sha256', $bytes), $certificate->publishedRevision->pdf_sha256);
        $this->assertSame($bytes, Storage::disk('private')->get($certificate->publishedRevision->finalPdf->storage_key));
        $page->assertSet('archiveQr', null)->mountTableAction('archiveDetail', $certificate)
            ->assertMountedActionModalDontSee('Próxima calibração em')
            ->assertMountedActionModalSee(['Importado por', 'Baixar PDF original', 'Baixar QR Code', $png]);
        $form = Livewire::test(ListCertificates::class)->mountAction('importExisting')
            ->fillForm(['customer_id' => $customer->id, 'number' => 'ARQ-001/2025', 'revision' => '03'])
            ->assertMountedActionModalDontSee(['Enviar notificação por WhatsApp', 'Unidade ou instalação', 'Cadastrar contato'])
            ->assertMountedActionModalSee('Abrir registro existente')
            ->assertMountedActionModalSee('Importar revisão 03 e substituir a 02');
        $form->fillForm(['revision' => '01'])->assertMountedActionModalSee('Adicionar ao histórico')
            ->assertMountedActionModalDontSee($qr['url'])->unmountAction();
        $this->assertSame($qr['id'], ArchiveQrReservation::query()->sole()->id);
    }

    public function test_quick_registration_is_bound_to_the_import_customer_and_clears_on_discard_or_customer_change(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesImportExisting, PermissionKey::CustomersManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $registry = app(ManageCustomers::class);
        $first = $registry->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente A']);
        $second = $registry->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente B']);
        $site = $registry->saveLocation($member->user, $first, null, ['type_name' => 'Base', 'name' => 'Unidade de campo A']);
        $inactive = $registry->saveLocation($member->user, $first, null, ['type_name' => 'Base', 'name' => 'Unidade encerrada']);
        $registry->changeStatus($member->user, $first, false, $inactive);
        $registry->saveLocation($member->user, $second, null, ['type_name' => 'Base', 'name' => 'Unidade de campo B']);
        $register = fn () => TestAction::make('registerContact')->schemaComponent('authorized', 'mountedActionSchema0');
        $page = Livewire::test(ListCertificates::class)->mountAction('importExisting')
            ->fillForm(['customer_id' => $first->id])->fillForm(['customer_location_id' => $site->id]);
        $options = $page->instance()->mountedActionSchema0->getFlatFields()['customer_location_id']->getOptions();
        $this->assertArrayHasKey($site->id, $options);
        $this->assertArrayNotHasKey($inactive->id, $options);
        $this->assertNotContains('Unidade de campo B', $options);
        $qr = $page->get('archiveQr');
        $firstSnapshot = $page->get('mountedActions.0.data.snapshot');
        $page->mountAction($register())->assertSet('archiveContactSnapshot', $firstSnapshot)
            ->fillForm(['name' => 'Contato descartado'])->mountAction('discardRegistration')->callMountedAction()
            ->assertSet('archiveContactSnapshot', null)->assertSet('archiveQr', $qr)
            ->assertSet('mountedActions.0.data.customer_location_id', $site->id)
            ->mountAction($register())->fillForm(['name' => 'Contato da empresa A', 'email' => 'contato.a@example.test'])
            ->set('mountedActions.0.data.customer_id', $second->id)
            ->assertSet('mountedActions.0.data.customer_location_id', null)
            ->callMountedAction()->assertNotified('Confira o cliente e os contatos')
            ->assertSet('archiveQr', $qr)->unmountAction(false)->assertSet('archiveContactSnapshot', null);
        $this->assertFalse($first->contacts()->exists());
        $this->assertFalse($second->contacts()->exists());
        $page->mountAction(TestAction::make('registerLocation')->schemaComponent('customer_location_id', 'mountedActionSchema0'))
            ->assertSet('archiveLocationCustomerId', $second->id)
            ->fillForm(['type_name' => 'Base', 'name' => 'Unidade indevida'])
            ->set('mountedActions.0.data.customer_id', $first->id)
            ->callMountedAction()->assertNotified('O cliente mudou')->unmountAction(false)
            ->assertSet('archiveLocationCustomerId', null)->fillForm(['customer_id' => $second->id]);
        $this->assertDatabaseMissing('customer_locations', ['tenant_id' => $member->tenant_id, 'name' => 'Unidade indevida']);
        $page->callAction($register(), ['name' => 'Contato da empresa B', 'email' => 'contato.b@example.test'])
            ->assertHasNoActionErrors()->assertSet('archiveContactSnapshot', null)
            ->assertMountedActionModalSee('1 contato aguarda ativação.')
            ->assertMountedActionModalDontSee('Ninguém possui acesso no momento.')
            ->assertFormFieldIsEnabled('notify')->assertFormFieldIsDisabled('notify_whatsapp')
            ->assertSet('mountedActions.0.data.notify', false)->assertSet('mountedActions.0.data.notify_whatsapp', false)
            ->assertSet('mountedActions.0.data.authorized', [$second->contacts()->sole()->id])
            ->fillForm(['customer_id' => $first->id])->assertSet('mountedActions.0.data.authorized', [])
            ->assertSet('archiveQr', $qr)->unmountAction();
    }

    public function test_import_preserves_the_selected_equipment_due_date_and_qr_and_confirms_each_channel(): void
    {
        Storage::fake('private');
        Queue::fake();
        config(['services.chait.allowed_hosts' => ['hooks.example.com']]);
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesImportExisting, PermissionKey::CustomersManage,
            PermissionKey::NumberingManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage);
        app(ConfigureDocumentNumbering::class)->execute($member->user, DocumentType::Certificate, ['default' => NumberingDefaults::format(DocumentType::Certificate)]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente de acervo fictício']);
        $contact = $customer->contacts()->create(['name' => 'Ana Exemplo', 'email' => 'ana.acervo@example.test',
            'phones' => [['country' => 'BR', 'number' => '5511998765432'], ['country' => 'BR', 'number' => '5511987654321']]])->refresh();
        $pending = $customer->contacts()->create(['name' => 'Pedro Exemplo', 'email' => 'pedro.acervo@example.test',
            'phones' => [['country' => 'BR', 'number' => '5511987654322']]])->refresh();
        $noPhone = $customer->contacts()->create(['name' => 'Bia Exemplo', 'email' => 'bia.acervo@example.test'])->refresh();
        $single = $customer->contacts()->create(['name' => 'Lia Exemplo', 'email' => 'lia.acervo@example.test',
            'phones' => [['country' => 'BR', 'number' => '5511987654323']]])->refresh();
        $verified = now();
        (new TenantIntegration)->forceFill(['channel' => 'chait', 'configuration' => ['webhook_url' => 'https://hooks.example.com/webhooks/'.str_repeat('b', 64)],
            'enabled' => true, 'verified_at' => $verified, 'last_test_at' => $verified, 'last_test_result' => 'success'])->save();
        $portal = app(ManageCustomerPortal::class);
        foreach ([$contact, $noPhone, $single] as $recipient) {
            $token = parse_url($portal->issue($member->user, $customer, $recipient), PHP_URL_FRAGMENT);
            app(ClaimCustomerPortalInvite::class)->execute($member->tenant, $token, $recipient->email, 'SenhaFicticia#2026');
            $this->activate($member);
        }
        $portal->scope($member->user, $customer, $contact, true, $contact->refresh()->portal_version);
        $portal->scope($member->user, $customer, $pending, true, $pending->refresh()->portal_version);
        $importer = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($importer);
        $this->roleFor($importer, PermissionKey::CertificatesImportExisting);
        $this->actingAs($importer->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(ListCertificates::class)->mountAction('importExisting')
            ->fillForm(['customer_id' => $customer->id])->fillForm(['authorized' => [$pending->id]])
            ->assertMountedActionModalSee('Para convidar quem tem acesso total')
            ->assertMountedActionModalDontSee(['Cadastrar contato', 'Cadastrar unidade ou instalação'])
            ->assertFormFieldIsDisabled('notify')->assertFormFieldIsEnabled('notify_whatsapp')->unmountAction();
        $this->activate($member);
        $this->actingAs($member->user);
        $keys = array_keys(CertificateWhatsApp::options(collect([$contact->id => $contact])));
        $this->assertCount(2, $keys);
        $page = Livewire::test(ListCertificates::class)->mountAction('importExisting')
            ->fillForm(['customer_id' => $customer->id, 'number' => 'ARQ-001/2025', 'revision' => '02', 'issue_date' => '2025-01-14',
                'next_due_date' => '2026-01-14', 'classification' => 'non_accredited',
                'pdf' => UploadedFile::fake()->createWithContent('original.pdf', file_get_contents(base_path('tests/Fixtures/documents/archive-signed-test.pdf')))])
            ->assertMountedActionModalSee(['Próxima calibração', 'Cadastrar novo equipamento', 'Cadastrar contato', 'Cadastrar unidade ou instalação', 'Selecione os contatos para enviar avisos.', 'Acesso total pelo cadastro — Ana Exemplo'])
            ->assertMountedActionModalDontSee(['Destinatários do e-mail', 'Telefones com DDI'])
            ->assertSet('mountedActions.0.data.snapshot', app(CertificateAccess::class)->archiveContacts($member->user, $customer->id)['snapshot'])
            ->assertSet('mountedActions.0.data.authorized', [])
            ->assertSet('mountedActions.0.data.notify_whatsapp', false);
        $qr = $page->get('archiveQr');
        $page->callAction(TestAction::make('registerLocation')->schemaComponent('customer_location_id', 'mountedActionSchema0'),
            ['type_name' => 'Base', 'name' => 'Unidade de campo'])
            ->assertHasNoActionErrors()->assertSet('archiveQr', $qr);
        $site = $customer->locations()->where('name', 'Unidade de campo')->sole();
        $page->assertSet('mountedActions.0.data.customer_location_id', $site->id);
        $page->callAction(TestAction::make('registerAsset')->schemaComponent('asset_id', 'mountedActionSchema0'),
            ['asset_type_id' => $type->id, 'tag' => 'MAN-005', 'name' => 'Manômetro de teste'])
            ->assertHasNoActionErrors()->assertSet('archiveQr', $qr)->assertSet('mountedActions.0.data.next_due_date', '2026-01-14');
        $asset = Asset::query()->sole();
        $this->assertSame($customer->id, $asset->customer_id);
        $page->assertSet('mountedActions.0.data.asset_id', $asset->id)
            ->fillForm(['authorized' => [$noPhone->id, $pending->id]])->assertMountedActionModalSee([
                'Primeiro acesso ao PDF por convite via e-mail — Pedro Exemplo', 'Bia Exemplo não tem telefone válido',
            ])
            ->assertMountedActionModalDontSee('Para convidar quem tem acesso total')
            ->fillForm(['notify_whatsapp' => true])->assertMountedActionModalSee(['Pedro Exemplo · +5511987654322', 'Os contatos autorizaram o envio por WhatsApp'])
            ->fillForm(['authorized' => [$single->id]])->fillForm(['notify_whatsapp' => true, 'notify' => true])
            ->assertMountedActionModalSee(['Lia Exemplo · +5511987654323', 'lia.acervo@example.test'])
            ->assertMountedActionModalDontSee(['Escolha um ou mais números.', '+5511998765432'])
            ->fillForm(['chait_confirm' => true])
            ->fillForm(['authorized' => [$single->id, $contact->id]])->assertSet('mountedActions.0.data.chait_confirm', false)
            ->assertSet('mountedActions.0.data.notify_whatsapp', true)->assertSet('mountedActions.0.data.notify', true)
            ->assertSet('mountedActions.0.data.chait_choices.'.$contact->id, [$keys[0]])
            ->assertMountedActionModalSee(['WhatsApp de Ana Exemplo', 'E-mail (2) · WhatsApp (2)'])
            ->fillForm(['available' => false])->assertSet('mountedActions.0.data.notify_whatsapp', false)
            ->assertSet('mountedActions.0.data.chait_choices', [])->assertSet('mountedActions.0.data.chait_confirm', false)
            ->fillForm(['authorized' => [$contact->id]])
            ->fillForm(['available' => true])->fillForm(['notify_whatsapp' => true, 'notify' => true])
            ->assertMountedActionModalSee('E-mail (1) · WhatsApp (1)')
            ->fillForm(['chait_confirm' => true])
            ->set('mountedActions.0.data.chait_choices.'.$contact->id, $keys)
            ->assertSet('mountedActions.0.data.chait_confirm', false)
            ->assertMountedActionModalSee('E-mail (1) · WhatsApp (2)')
            ->fillForm(['chait_confirm' => true])
            ->mountAction(TestAction::make('registerContact')->schemaComponent('authorized', 'mountedActionSchema0'))
            ->assertMountedActionModalSee(['Cadastrar contato', 'Cliente de acervo fictício', 'WhatsApp (opcional)', 'Salvar e selecionar'])
            ->fillForm(['name' => 'Rui Exemplo', 'email' => $single->email])
            ->callMountedAction()->assertHasActionErrors(['email'])->assertSet('archiveQr', $qr)
            ->fillForm(['email' => 'rui.acervo@example.test', 'phones' => [['country' => 'BR', 'number' => '11998765434']]])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Contato cadastrado e selecionado');
        $created = $customer->contacts()->where('email', 'rui.acervo@example.test')->sole();
        $this->assertFalse((bool) $created->portal_full_access);
        $this->assertFalse($customer->portalInvites()->where('customer_contact_id', $created->id)->exists());
        $page->assertSet('archiveContactSnapshot', null)->assertSet('archiveQr', $qr)
            ->assertSet('mountedActions.0.data.snapshot', app(CertificateAccess::class)->archiveContacts($member->user, $customer->id)['snapshot'])
            ->assertSchemaStateSet(['authorized' => [$contact->id, $created->id], 'notify' => true, 'notify_whatsapp' => true,
                'chait_confirm' => false, 'asset_id' => $asset->id, 'customer_location_id' => $site->id, 'next_due_date' => '2026-01-14'])
            ->assertSet('mountedActions.0.data.chait_choices.'.$contact->id, $keys)
            ->assertMountedActionModalSee(['Rui Exemplo · +5511998765434', 'rui.acervo@example.test', 'E-mail (2) · WhatsApp (3)'])
            ->callMountedAction()->assertHasActionErrors(['chait_confirm'])->assertSet('archiveQr', $qr)
            ->fillForm(['chait_confirm' => true])->callMountedAction()->assertHasNoActionErrors()->assertNotified('Certificado importado');
        $certificate = Certificate::query()->sole();
        $this->assertSame($asset->id, $certificate->asset_id);
        $this->assertSame($site->id, $certificate->customer_location_id);
        $this->assertSame($qr['id'], $certificate->publishedRevision->archiveQr->id);
        $this->assertDatabaseHas('portal_certificate_grants', ['certificate_id' => $certificate->id, 'customer_contact_id' => $created->id, 'revoked_at' => null]);
        $this->assertEqualsCanonicalizing(['email', 'email', 'chait', 'chait', 'chait'], DB::table('portal_certificate_deliveries')
            ->where('certificate_id', $certificate->id)->where('initial_import', true)->pluck('channel')->all());
        $page->mountTableAction('archiveDetail', $certificate)->assertMountedActionModalSee(['Próxima calibração em 14/01/2026', 'Unidade de campo (Base)']);

        if (env('ARCHIVE_SCREENSHOTS')) {
            $this->capture($member);
            $this->assertSame($qr['id'], ArchiveQrReservation::query()->sole()->id);
        }
    }

    public function test_expiry_never_silently_changes_the_link_and_failed_setup_allows_explicit_import_without_qr(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesImportExisting, PermissionKey::CustomersManage, PermissionKey::NumberingManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        app(ConfigureDocumentNumbering::class)->execute($member->user, DocumentType::Certificate, ['default' => NumberingDefaults::format(DocumentType::Certificate)]);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente de acervo fictício']);
        $data = fn () => ['customer_id' => $customer->id, 'number' => 'ARQ-001/2025', 'revision' => '02', 'classification' => 'non_accredited', 'issue_date' => '2025-01-14',
            'pdf' => UploadedFile::fake()->createWithContent('original.pdf', file_get_contents(base_path('tests/Fixtures/documents/archive-signed-test.pdf')))];
        $form = Livewire::test(ListCertificates::class)->mountAction('importExisting');
        $qr = $form->get('archiveQr');
        ArchiveQrReservation::query()->whereKey($qr['id'])->update(['created_at' => now()->subHours(ArchiveQrReservation::HOURS)]);
        $form->fillForm($data())->callMountedAction()->assertHasActionErrors(['qr_reservation_id'])
            ->assertMountedActionModalSee('Reserva indisponível ou expirada')->assertSet('archiveQr', $qr)->unmountAction();
        $this->assertFalse(Certificate::query()->exists());

        Exceptions::fake();
        config(['documents.verification_url' => 'invalid']);
        $form->mountAction('importExisting')->assertSet('archiveQr', null)->assertNotified('QR Code indisponível')
            ->assertMountedActionModalSee('A importação será feita sem QR Code')->assertMountedActionModalDontSee('Baixar QR Code');
        Exceptions::assertReported(\InvalidArgumentException::class);
        Exceptions::fake()->throwOnReport();
        $form->fillForm($data())->callMountedAction()->assertHasNoActionErrors()->assertNotified('Certificado importado')
            ->mountTableAction('archiveDetail', Certificate::query()->sole())->assertMountedActionModalDontSee('Baixar QR Code');
    }

    private function capture(TenantMembership $captureMember): void
    {
        app(NotificationMailbox::class)->pull();
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $captureMember->user->update(['name' => 'Operador de teste']);
        $captureMember->tenant->update(['trade_name' => 'Laboratório de demonstração']);
        Livewire::flushState();
        $this->activate($captureMember);
        $html = $this->get('https://localhost/app/'.$captureMember->tenant->slug.'/certificates?filters[origin][value]=archive')->assertOk()->getContent();
        $input = new InputStream;
        $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
        $process = new Process(['node', base_path('tests/Browser/archive-import.cjs')], base_path(), input: $input);
        $process->setTimeout(100);
        $buffer = '';
        $process->run(function ($type, $chunk) use (&$buffer, $input, $captureMember) {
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
                if (isset($payload['downloadQr'])) {
                    $this->assertMatchesRegularExpression('~^/certificate-archive/'.preg_quote($captureMember->tenant->slug, '~').'/[0-9]+/qr$~D', $payload['downloadQr']);
                    $png = $this->get('https://localhost'.$payload['downloadQr'])->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
                    $input->write(base64_encode($png)."\n");

                    continue;
                }
                $result = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                $input->write($result->getContent()."\n");
            }
        });
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        Livewire::flushState();
        $this->activate($captureMember);
        Filament::setTenant($captureMember->tenant);
    }
}
