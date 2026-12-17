<?php

namespace Tests\Feature\Filament;

use App\Enums\PermissionKey;
use App\Filament\Admin\Resources\TenantResource\Pages\ListTenants;
use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\Preview\InterfaceStates;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class FeedbackTest extends AuthorizationTestCase
{
    private function previewMember(): TenantMembership
    {
        $tenant = Tenant::factory()->create(['slug' => 'ui-preview-feedback-test']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tenant);

        return $member;
    }

    public function test_native_notification_defaults_and_confirmation_colors(): void
    {
        foreach (['success' => 4000, 'danger' => 'persistent', 'warning' => 'persistent', 'info' => 4000] as $status => $duration) {
            $notification = Notification::make()->status($status)->title('Amostra');
            $this->assertSame($duration, $notification->getDuration());
            $this->assertSame($status, $notification->getColor());
            $this->assertSame($status, $notification->getIconColor());
            $this->assertNotNull($notification->getIcon());
        }
        $this->assertSame(4000, Notification::make()->warning()->seconds(4)->getDuration());
        $this->assertSame(Alignment::Right, Notifications::$alignment);
        $this->assertSame(VerticalAlignment::Start, Notifications::$verticalAlignment);

        foreach (['danger' => 'danger', 'success' => 'primary', 'gray' => 'primary'] as $color => $expected) {
            $action = Action::make('example')->color($color)->requiresConfirmation();
            $this->assertSame($expected, $action->getModalSubmitAction()->getColor());
            $this->assertSame('gray', $action->getModalCancelAction()->getColor());
            $this->assertSame(Alignment::Center, $action->getModalAlignment());
        }
    }

    public function test_preview_notifications_and_field_errors_preserve_values(): void
    {
        $this->previewMember();
        foreach (['success' => 'Operação concluída', 'danger' => 'Não foi possível concluir', 'warning' => 'Revisão necessária', 'info' => 'Informação atualizada'] as $status => $title) {
            Livewire::test(InterfaceStates::class)->call('notification', $status)->assertNotified($title);
        }

        Livewire::test(InterfaceStates::class)
            ->fillForm(['name' => 'Nome preservado', 'email' => ''])
            ->call('validateSample')->assertHasFormErrors(['email' => 'required'])
            ->assertSet('data.name', 'Nome preservado')
            ->assertNotNotified('Dados validados')
            ->fillForm(['email' => 'demo@example.test'])
            ->call('validateSample')->assertHasNoFormErrors()->assertNotified('Dados validados');

        Livewire::test(InterfaceStates::class)
            ->callAction('activateSample')->assertNotified('Amostra ativada');
        Livewire::test(InterfaceStates::class)
            ->callAction('removeSample')->assertNotified('Amostra removida');
    }

    public function test_company_domain_validation_appears_at_original_field(): void
    {
        $this->previewMember();

        Livewire::test(CompanySettings::class)
            ->fillForm(['tax_id' => '!inválido!', 'legal_name' => 'Nome mantido'])
            ->call('save')->assertHasFormErrors(['tax_id'])
            ->assertSet('data.legal_name', 'Nome mantido')
            ->assertNotNotified('Configurações salvas');
    }

    public function test_platform_action_domain_validation_preserves_drawer_data(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $this->actingAs($operator, 'platform');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListTenants::class)->mountAction('createTenant')
            ->fillForm(['slug' => 'ui-preview-reservado', 'legal_name' => 'Nome preservado', 'timezone' => 'America/Sao_Paulo'])
            ->callMountedAction()->assertHasActionErrors(['slug'])
            ->assertSet('mountedActions.0.data.legal_name', 'Nome preservado')
            ->assertNotNotified('Empresa cadastrada');
    }

    public function test_technical_errors_are_hidden_even_with_debug_enabled(): void
    {
        config(['app.debug' => true]);
        Route::get('/app/feedback-test-error', fn () => throw new \RuntimeException('SQLSTATE secret test detail'));

        $this->withHeader('X-Livewire', 'true')->get('/app/feedback-test-error')
            ->assertStatus(500)->assertJson(['message' => 'Não foi possível concluir a operação.'])
            ->assertDontSee('SQLSTATE secret test detail');
        $this->flushHeaders();
        $this->get('/app/feedback-test-error')->assertStatus(500)
            ->assertSee('Não foi possível concluir')->assertDontSee('SQLSTATE secret test detail');
    }

    public function test_invitation_validation_preserves_safe_email_without_echoing_credentials(): void
    {
        $this->post('/administrator-access', [
            'email' => 'pessoa@example.test',
            'token' => str_repeat('a', 64),
            'password' => 'secret-password',
            'password_confirmation' => 'different-password',
        ])->assertUnprocessable()->assertSee('password_confirmation-error')
            ->assertSee('pessoa@example.test')->assertDontSee('secret-password')
            ->assertDontSee(str_repeat('a', 64));
    }
}
