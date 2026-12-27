<?php

namespace Tests\Feature\Customers;

use App\Actions\Certificates\ImportExistingCertificate;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Portal\CertificateAccess;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Jobs\DeliverCertificate;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Files\LogoThumbnail;
use App\Services\Files\PrivateFiles;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Portal\PortalAccess;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class PortalIdentityTest extends AuthorizationTestCase
{
    public function test_independent_invitations_password_recovery_and_contact_changes(): void
    {
        $member = TenantMembership::factory()->create();
        $tenant = $member->tenant;
        $tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $actor = $member->user;
        $registry = app(ManageCustomers::class);
        $customer = $registry->save($actor, null, ['legal_name' => 'Mar Azul', 'person_type' => 'company', 'primary_address' => ['city' => 'Rio de Janeiro']]);
        $ana = $registry->saveContact($actor, $customer, null, ['name' => 'Ana', 'email' => 'ana-portal@example.test']);
        $bruno = $registry->saveContact($actor, $customer, null, ['name' => 'Bruno', 'email' => 'bruno-portal@example.test']);
        $this->captureCompanyMail();
        $manager = app(ManageCustomerPortal::class);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tenant);
        Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertSee('Sem acesso')
            ->callAction(TestAction::make('portalInvite')->table($ana))->assertHasNoActionErrors()->assertSee('Convite pendente');
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $old = $customer->portalInvites()->sole();
        $invite = $messages->sole()->getOriginalMessage();
        $this->assertSame('Ativar meu acesso ao portal', $invite->getSubject());
        $this->assertStringContainsString('certificados de Mar Azul', $invite->getTextBody());
        $this->assertStringContainsString('Entre com '.$ana->email, $invite->getTextBody());
        $this->assertSame(1, preg_match('/#([a-f0-9]{64})/', $invite->getTextBody(), $token));
        $this->assertSame($old->token_hash, hash('sha256', $token[1]));
        $activation = 'https://localhost'.route('portal.activation', ['tenant' => $tenant->slug], false).'#'.$token[1];
        $this->assertStringContainsString('href="'.$activation.'"', $invite->getHtmlBody());
        $carla = $registry->saveContact($actor, $customer, null, ['name' => 'Carla', 'email' => 'carla-portal@example.test']);
        $manager->issue($actor, $customer, $carla);
        $manager->revokeInvite($actor, $customer, $customer->portalInvites()->where('customer_contact_id', $carla->id)->sole()->id);
        $this->assertEquals(2, $carla->fresh()->portal_version);
        $this->assertNull($old->fresh()->revoked_at);
        $registry->saveContact($actor, $customer, null, ['name' => 'Duplicada', 'email' => 'CARLA-portal@example.test']);
        try {
            $manager->issue($actor, $customer, $carla);
            $this->fail('Um endereço duplicado recebeu um convite.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('recipient_email', $failure->errors());
        }
        $b = parse_url($manager->issue($actor, $customer, $bruno), PHP_URL_FRAGMENT);
        $a = parse_url($manager->issue($actor, $customer, $ana), PHP_URL_FRAGMENT);
        $this->assertNotNull($old->fresh()->revoked_at);
        $claim = app(ClaimCustomerPortalInvite::class);
        $password = 'Ficticia-123456!';
        $claim->execute($tenant, $a, $ana->email, $password);
        $claim->execute($tenant, $b, $bruno->email, $password);
        $this->assertEquals(2, $customer->portalUsers()->where('status', 'active')->count());
        $user = User::where('email', $ana->email)->sole();
        $manager->scope($actor, $customer, $ana, true, $ana->refresh()->portal_version);
        $access = app(PortalAccess::class);
        $this->assertEquals(1, $access->links($user, $tenant)->sole()->portal_full_access);
        $forgot = route('portal.forgot', ['tenant' => $tenant->slug]);
        $reset = route('portal.reset', ['tenant' => $tenant->slug]);
        Storage::fake('private');
        $this->roleFor($member, PermissionKey::CompanyManage);
        $image = UploadedFile::fake()->image('empresa.png', 96, 40);
        $logo = app(PrivateFiles::class)->upload($actor, FilePurpose::CompanyLogo, $image);
        app(TenantContext::class)->clear();
        foreach (['unknown@example.test', $ana->email] as $email) {
            $this->post($forgot, compact('email'))->assertOk()->assertSee('Se houver uma conta');
        }
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        $recovery = $messages->last()->getOriginalMessage();
        $this->assertSame('Redefinir senha do portal', $recovery->getSubject());
        $this->assertSame(1, preg_match('/#([a-f0-9]{64})/', $recovery->getHtmlBody(), $matches));
        $url = 'https://localhost'.route('portal.reset', ['tenant' => $tenant->slug], false).'#'.$matches[1];
        $this->assertStringContainsString('href="'.$url.'"', $recovery->getHtmlBody());
        $this->assertStringContainsString($url, $recovery->getTextBody());
        $this->assertStringContainsString('O link vale por '.config('auth.passwords.users.expire').' minutos.', $recovery->getTextBody());
        $this->assertStringNotContainsString($activation, $recovery->getHtmlBody().$recovery->getTextBody());
        $this->assertCount(1, $recovery->getAttachments());
        $inline = $recovery->getAttachments()[0];
        $this->assertSame(LogoThumbnail::png($image->get(), 256, 108), $inline->getBody());
        $this->assertStringContainsString('src="cid:'.$inline->getContentId().'"', $recovery->getHtmlBody());
        $this->assertStringNotContainsString($logo->identifier, $recovery->getHtmlBody());
        $password = 'Senha-Ficticia-22!';
        $data = ['token' => $matches[1], 'password' => $password, 'password_confirmation' => $password, 'email' => $ana->email];
        $this->post($reset, $data)->assertRedirect();
        $this->post($reset, $data)->assertStatus(422);
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->activate($member);
        $other = $registry->save($actor, null, ['legal_name' => 'Outro cliente', 'person_type' => 'company']);
        $second = $registry->saveContact($actor, $other, null, ['name' => 'Ana', 'email' => $ana->email]);
        $claim->execute($tenant, parse_url($manager->issue($actor, $other, $second), PHP_URL_FRAGMENT), $second->email, $password);
        $link = $customer->portalUsers()->where('customer_contact_id', $ana->id)->sole();
        $before = $ana->refresh()->portal_version;
        $updated = $registry->saveContact($actor, $customer, $ana, ['name' => 'Ana', 'email' => 'nova-ana@example.test']);
        $this->assertSame($other->id, $access->links($user, $tenant)->sole()->customer_id);
        $this->assertNull($updated->portal_revoked_at);
        $this->assertTrue($updated->active);
        $this->assertTrue((bool) $updated->portal_full_access);
        $this->assertSame($before + 1, $updated->portal_version);
        $this->assertSame('inactive', $link->fresh()->status);
        $this->assertSame($link->access_version + 1, $link->fresh()->access_version);
        $this->assertEquals(1, $customer->portalUsers()->where('status', 'active')->count());
        $this->assertFalse(User::where('email', $updated->email)->exists());
        $newToken = parse_url($manager->issue($actor, $customer, $updated), PHP_URL_FRAGMENT);
        $claim->execute($tenant, $newToken, $updated->email, $password);
        $newUser = User::where('email', $updated->email)->sole();
        $this->assertEquals(1, $access->links($newUser, $tenant)->sole()->portal_full_access);
        $this->assertSame($ana->email, $user->fresh()->email);
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->assertSame($other->id, $access->links($user, $tenant)->sole()->customer_id);
    }

    public function test_email_change_keeps_the_individual_grant_but_invalidates_pending_invites_and_deliveries(): void
    {
        Storage::fake('private');
        Queue::fake();
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::CertificatesImportExisting, PermissionKey::NumberingManage);
        $actor = $member->user;
        $tenant = $member->tenant;
        $registry = app(ManageCustomers::class);
        $manager = app(ManageCustomerPortal::class);
        $customer = $registry->save($actor, null, ['legal_name' => 'Acervo de teste', 'person_type' => 'company']);
        $contact = $registry->saveContact($actor, $customer, null, ['name' => 'Bia', 'email' => 'bia-original@example.test'])->refresh();
        $old = parse_url($manager->issue($actor, $customer, $contact), PHP_URL_FRAGMENT);
        $mailer = $this->captureCompanyMail();
        app(ConfigureDocumentNumbering::class)->execute($actor, DocumentType::Certificate, ['default' => NumberingDefaults::format(DocumentType::Certificate)]);
        $revision = app(ImportExistingCertificate::class)->execute($actor, [
            'pdf' => UploadedFile::fake()->createWithContent('teste.pdf', file_get_contents(base_path('tests/Fixtures/documents/archive-signed-test.pdf'))),
            'customer_id' => $customer->id, 'number' => 'ARQ-0045/2025', 'issue_date' => '2025-01-01', 'revision' => '02',
            'classification' => 'accredited', 'authorized' => [$contact->id], 'notify' => true,
            'snapshot' => app(CertificateAccess::class)->archiveContacts($actor, $customer->id)['snapshot'],
        ]);
        $updated = $registry->saveContact($actor, $customer, $contact, ['name' => 'Bia', 'email' => 'bia-corrigida@example.test']);
        $this->assertNull($updated->portal_revoked_at);
        $this->assertFalse((bool) $updated->portal_full_access);
        $this->assertNotNull($customer->portalInvites()->sole()->revoked_at);
        $this->assertDatabaseHas('portal_certificate_grants', ['certificate_id' => $revision->certificate_id, 'customer_contact_id' => $contact->id, 'revoked_at' => null]);
        $delivery = DB::table('portal_certificate_deliveries')->where('certificate_revision_id', $revision->id)->sole();
        app()->call([new DeliverCertificate($tenant->id, $actor->id, $delivery->id), 'handle']);
        $this->assertDatabaseHas('portal_certificate_deliveries', ['id' => $delivery->id, 'status' => 'suppressed']);
        $claim = app(ClaimCustomerPortalInvite::class);
        $password = 'SenhaFicticia#2026';
        foreach ([
            'invite' => fn () => $claim->execute($tenant, $old, $contact->email, $password),
            'recipient_email' => fn () => $manager->send($actor, $customer, $contact),
        ] as $field => $attempt) {
            try {
                $attempt();
                $this->fail('The old address is no longer authorized.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field, $failure->errors());
            }
        }
        $this->assertCount(0, $mailer->messages());
        $manager->send($actor, $customer, $updated);
        $message = $mailer->messages()->sole()->getOriginalMessage();
        $this->assertSame($updated->email, $message->getTo()[0]->getAddress());
        preg_match('/#([a-f0-9]{64})/', $message->getHtmlBody(), $matches);
        $claim->execute($tenant, $matches[1], $updated->email, $password);
        $this->assertSame($contact->id, $customer->portalUsers()->sole()->customer_contact_id);
        $manager->blockContact($actor, $customer, $updated, $updated->portal_version);
        $this->assertNotNull($customer->portalUsers()->sole()->disabled_at);
        $this->assertNotNull(DB::table('portal_certificate_grants')->where('certificate_id', $revision->certificate_id)->sole()->revoked_at);
    }

    public function test_manual_block_without_a_login_requires_authorization_and_the_current_contact_version(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $actor = $member->user;
        $registry = app(ManageCustomers::class);
        $manager = app(ManageCustomerPortal::class);
        $customer = $registry->save($actor, null, ['legal_name' => 'Cliente de teste', 'person_type' => 'company']);
        $contact = $registry->saveContact($actor, $customer, null, ['name' => 'Lia', 'email' => 'lia@example.test'])->refresh();
        $other = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($other);
        $this->assertDenied(fn () => $manager->blockContact($other->user, $customer, $contact, $contact->portal_version));
        $this->activate($member);
        $this->assertDenied(fn () => $manager->blockContact($actor, $customer, $contact, $contact->portal_version + 1));
        $manager->blockContact($actor, $customer, $contact, $contact->portal_version);
        $blocked = $contact->fresh();
        $this->assertNotNull($blocked->portal_revoked_at);
        $this->assertSame($contact->portal_version + 1, $blocked->portal_version);
        $edited = $registry->saveContact($actor, $customer, $blocked, ['name' => 'Lia', 'email' => 'lia-corrigida@example.test']);
        $this->assertEquals($blocked->portal_revoked_at, $edited->portal_revoked_at);
        $this->assertFalse($customer->portalUsers()->exists());
        $this->expectException(ValidationException::class);
        $manager->issue($actor, $customer, $edited);
    }
}
