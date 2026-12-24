<?php

namespace App\Filament\Pages;

use App\Actions\Company\UpdateCompanySettings;
use App\Models\TenantSetting;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Throwable;

abstract class CommunicationSettings extends Page
{
    use HasUnsavedDataChangesAlert;

    protected static ?string $title = 'Comunicações';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected string $view = 'filament.pages.communications';

    #[Locked]
    public array $data = [];

    #[Locked]
    public array $selection = [];

    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [IntegrationSettings::getRouteName(), MessageTemplates::getRouteName()];
    }

    public function getBreadcrumbs(): array
    {
        return [Overview::getUrl() => 'Visão geral', 'Configurações', static::$title];
    }

    protected function managesCustomization(): bool
    {
        // Keep the company preference available to administrators without template access.
        $page = MessageTemplates::canAccess() ? MessageTemplates::class : IntegrationSettings::class;

        return IntegrationSettings::canAccess() && $this instanceof $page;
    }

    protected function customizationAllowed(): bool
    {
        abort_unless($this->managesCustomization(), 403);

        return (bool) TenantSetting::query()->value('allow_message_customization');
    }

    public function customizationAction(): Action
    {
        $enable = fn () => $this->selection['enable'] ?? false;

        return Action::make('customization')->label('Alterar')->outlined()->icon('heroicon-o-adjustments-horizontal')
            ->authorize(fn () => $this->managesCustomization())->requiresConfirmation()->unsavedChangesAlert(false)
            ->mountUsing(function (TenantContext $tenantContext): void {
                $this->selection = ['enable' => ! $this->customizationAllowed(), 'member' => $tenantContext->membership()->id];
            })
            ->modalHeading(fn () => $enable() ? 'Permitir edição antes do envio?' : 'Bloquear edição antes do envio?')
            ->modalDescription(fn () => $enable()
                ? 'Quem pode enviar propostas poderá ajustar o texto de cada envio sem alterar os modelos da empresa.'
                : 'A equipe usará apenas os modelos da empresa. Envios personalizados ainda pendentes serão bloqueados.')
            ->modalSubmitActionLabel(fn () => $enable() ? 'Permitir edição' : 'Bloquear edição')
            ->modalSubmitAction(fn (Action $action) => $action->color($enable() ? 'primary' : 'danger'))
            ->modalIconColor(fn () => $enable() ? 'primary' : 'danger')
            ->action(function (UpdateCompanySettings $update, TenantContext $tenantContext) use ($enable): void {
                abort_unless($this->managesCustomization() && ($this->selection['member'] ?? null) === $tenantContext->membership()->id, 403);
                try {
                    $update->setMessageCustomization($tenantContext->actor(), $enable());
                } catch (AuthorizationException $denied) {
                    throw $denied;
                } catch (Throwable) {
                    Log::error('company.message_customization_failed', ['tenant_id' => $tenantContext->tenantId()]);
                    Notification::make()->danger()->persistent()->title('Não foi possível salvar a preferência')
                        ->body('Recarregue a página e tente novamente.')->send();

                    return;
                }
                Notification::make()->success()->title($enable() ? 'Edição permitida' : 'Edição bloqueada')->send();
            });
    }
}
