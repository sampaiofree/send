<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\PermissionKey;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;

class InviteActivationTest extends AuthorizationTestCase
{
    #[TestWith(['portal'])]
    #[TestWith(['employee'])]
    public function test_validation_explains_each_field_without_returning_or_flashing_credentials(string $area): void
    {
        $url = route($area.'.claim', Tenant::factory()->create()->slug);
        $this->postJson($url, [])->assertUnprocessable()->assertExactJson(['errors' => [
            'email' => ['Informe o e-mail que recebeu o convite.'],
            'password' => ['Informe sua senha.'],
            'password_confirmation' => ['Confirme sua senha.'],
            'token' => ['Abra o link completo do convite mais recente recebido por e-mail.'],
        ]]);

        $data = ['token' => 'incompleto', 'email' => 'sem-arroba', 'password' => str_repeat('á', 37), 'password_confirmation' => 'Diferente-123'];
        $this->postJson($url, $data)->assertUnprocessable()
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertJsonValidationErrors(['email', 'password', 'password_confirmation', 'token'])
            ->assertJsonPath('errors.email.0', 'Informe um e-mail válido.')
            ->assertJsonPath('errors.password_confirmation.0', 'As senhas não coincidem. Digite a mesma senha nos dois campos.')
            ->assertSee('72 bytes')->assertDontSee('incompleto')->assertDontSee('Diferente-123')->assertSessionMissing('_old_input');

        $data['token'] = bin2hex(random_bytes(32));
        $this->post($url, $data)->assertUnprocessable()->assertViewIs('portal.activation')
            ->assertViewHas('employee', $area === 'employee')->assertViewHas('email', 'sem-arroba')
            ->assertSee('As senhas não coincidem.')->assertSee('72 bytes')
            ->assertDontSee($data['token'])->assertDontSee($data['password'])->assertDontSee($data['password_confirmation'])
            ->assertSessionMissing('_old_input');
    }

    #[TestWith(['portal'])]
    #[TestWith(['employee'])]
    public function test_corrected_submission_uses_original_invitation_only_once_for_its_company(string $area): void
    {
        $email = 'pessoa@example.test';
        [$tenant, $token] = $this->issueInvitation($area, $email);

        $url = route($area.'.claim', $tenant->slug);
        $other = route($area.'.claim', Tenant::factory()->create()->slug);
        $data = compact('token', 'email') + ['password' => 'Curta-1', 'password_confirmation' => 'Curta-1'];
        $denied = $this->postJson($other, $data)->assertUnprocessable()->assertJsonValidationErrors('invite')->json();
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('password')
            ->assertSee('12')->assertDontSee($token)->assertDontSee('Curta-1')->assertSessionMissing('_old_input');
        $this->assertDatabaseMissing('users', ['email' => $email]);

        $data['password'] = $data['password_confirmation'] = str_repeat('á', 36);
        $this->postJson($url, $data)->assertOk()->assertExactJson(['success' => true])
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->postJson($url, $data)->assertUnprocessable()->assertExactJson($denied);
        $user = User::where('email', $email)->sole();
        $this->assertDatabaseHas($area === 'portal' ? 'customer_portal_users' : 'tenant_user', [
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active',
        ]);
    }

    #[TestWith(['portal'])]
    #[TestWith(['employee'])]
    public function test_existing_account_requires_its_current_password_without_applying_the_new_password_minimum(string $area): void
    {
        $user = User::factory()->create(['email' => 'pessoa@example.test', 'password' => 'Curta-1']);
        [$tenant, $token] = $this->issueInvitation($area, $user->email);
        $url = route($area.'.claim', $tenant->slug);
        $data = ['token' => $token, 'email' => $user->email, 'password' => 'Senha-incorreta', 'password_confirmation' => 'Senha-incorreta'];
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('invite');

        $data['password'] = $data['password_confirmation'] = 'Curta-1';
        $this->postJson($url, $data)->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame($user->password, $user->fresh()->password);
    }

    private function issueInvitation(string $area, string $email): array
    {
        $issuer = TenantMembership::factory()->create();
        $this->activate($issuer);
        if ($area === 'portal') {
            $this->roleFor($issuer, PermissionKey::CustomersManage);
            $registry = app(ManageCustomers::class);
            $customer = $registry->save($issuer->user, null, ['legal_name' => 'Cliente fictício', 'person_type' => 'company']);
            $contact = $registry->saveContact($issuer->user, $customer, null, ['name' => 'Pessoa', 'email' => $email]);
            $token = parse_url(app(ManageCustomerPortal::class)->issue($issuer->user, $customer, $contact), PHP_URL_FRAGMENT);
        } else {
            $this->roleFor($issuer, PermissionKey::UsersManage);
            $mail = $this->captureCompanyMail();
            app(ManageEmployeeAccess::class)->issue($issuer->user, 'Pessoa', $email);
            preg_match('/#([a-f0-9]{64})/', $mail->messages()->sole()->getOriginalMessage()->getHtmlBody(), $matches);
            $token = $matches[1];
        }

        return [$issuer->tenant, $token];
    }
}
