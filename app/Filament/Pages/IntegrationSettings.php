<?php

namespace App\Filament\Pages;

use App\Actions\Integrations\ManageIntegrations;
use App\Enums\IntegrationChannel;
use App\Enums\IntegrationError;
use App\Enums\PermissionKey;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Filament\Support\SettingsNotices;
use App\Models\TenantIntegration;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class IntegrationSettings extends CommunicationSettings
{
    protected static ?string $slug = 'settings/integrations';

    #[Locked]
    public bool $hasSmtpPassword = false;

    private string $credential = '';

    public static function canAccess(): bool
    {
        return Gate::allows(PermissionKey::CompanyManage->value);
    }

    protected function overview(): Collection
    {
        Gate::authorize(PermissionKey::CompanyManage->value);

        return TenantIntegration::query()->get()->keyBy(fn ($record) => $record->channel->value);
    }

    private function channel(array $arguments): IntegrationChannel
    {
        Gate::authorize(PermissionKey::CompanyManage->value);
        $channel = $arguments['channel'] ?? null;
        abort_unless(count($arguments) === 2 && is_string($channel) && IntegrationChannel::tryFrom($channel)
            && is_int($arguments['version'] ?? null) && $arguments['version'] >= 0, 403);

        return IntegrationChannel::from($channel);
    }

    private function selectChannel(Action $action, array $arguments): ?TenantIntegration
    {
        $channel = $this->channel($arguments);
        $record = TenantIntegration::query()->where('channel', $channel)->first();
        if (($record?->version ?? 0) !== $arguments['version']) {
            $this->failure('A configuração mudou. Recarregue a página antes de continuar.');
            $action->cancel();
        }
        $this->selection = [$action->getName(), $arguments, app(TenantContext::class)->membership()->id];

        return $record;
    }

    #[Exposed]
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        if (in_array($name, ['test', 'configure', 'enable', 'disable'], true)) {
            abort_if($this->mountedActions || $context, 403);
            $this->channel($arguments);
        } else {
            abort_if($name === 'customization' && $this->mountedActions, 403);
            abort_unless(in_array($name, ['sample', 'discardRegistration', 'customization'], true) && ! $arguments && ! $context, 403);
        }

        return parent::mountAction($name, $arguments, $context);
    }

    public function updating(string $property): void
    {
        if (str_starts_with($property, 'mountedActions')) {
            if ($property === 'mountedActions.0.data.recipient' && $this->isSmtpTest()) {
                return;
            }

            abort_unless(($this->mountedActions[0]['name'] ?? null) === 'configure'
                && preg_match('/^mountedActions\.0\.data\.(host|port|encryption|username|from_address|from_name|enabled)$/D', $property), 403);
        }
    }

    private function isSmtpTest(): bool
    {
        $mounted = $this->mountedActions[0] ?? null;

        return ($mounted['name'] ?? null) === 'test' && $mounted['arguments']['channel'] === IntegrationChannel::Smtp->value;
    }

    #[Exposed]
    public function callMountedAction(#[\SensitiveParameter] array $arguments = []): mixed
    {
        $mounted = $this->mountedActions[0] ?? null;
        if (! $mounted) {
            return null;
        }
        if ($mounted['name'] === 'customization') {
            abort_if($arguments || $mounted['arguments'] || ! empty($mounted['data']), 403);

            return parent::callMountedAction();
        }
        $this->channel($mounted['arguments']);
        abort_unless($this->selection === [$mounted['name'], $mounted['arguments'], app(TenantContext::class)->membership()->id], 403);
        if ($arguments === $mounted['arguments']) {
            $arguments = [];
        }
        if ($mounted['name'] === 'configure' && count($this->mountedActions) === 1) {
            abort_if(array_diff_key($arguments, ['credential' => true]) || ! is_string($arguments['credential'] ?? ''), 403);
            abort_unless(request()->isSecure(), 403);
            $this->credential = $arguments['credential'] ?? '';
        } elseif ($this->isSmtpTest()) {
            abort_if($arguments || array_diff_key($mounted['data'] ?? [], ['recipient' => true]), 403);
        } else {
            abort_if($arguments || ($mounted['name'] !== 'configure' && ! empty($mounted['data'])), 403);
        }

        try {
            return parent::callMountedAction();
        } finally {
            $this->credential = '';
        }
    }

    public function configureAction(): Action
    {
        $action = Action::make('configure')
            ->label(fn (array $arguments) => ($arguments['version'] ?? 0) ? 'Editar' : 'Configurar')
            ->icon('heroicon-o-pencil-square')->outlined()->slideOver()->modalWidth(Width::Large)
            ->modalHeading(fn (array $arguments) => $this->channel($arguments)->label())
            ->modalDescription(fn (array $arguments) => $arguments['version'] === 0
                ? 'Você poderá testar depois de salvar. Nenhuma mensagem automática será enviada.'
                : 'Ao alterar a configuração, faça um novo teste.')
            ->modalSubmitActionLabel('Salvar configuração')
            ->extraModalWindowAttributes([
                'x-on:submit.capture.prevent' => <<<'JS'
                    $event.stopImmediatePropagation();
                    if (!submitting) {
                        submitting = true;
                        const input = $el.querySelector('[data-credential]');
                        const request = $wire.callMountedAction({credential: input.value});
                        input.value = '';
                        credentialChanged = false;
                        request.finally(() => submitting = false);
                    }
                JS,
            ], merge: true)
            ->fillForm(function (Action $action, array $arguments): array {
                if (! request()->isSecure()) {
                    $this->failure('Acesse o SEND por HTTPS para cadastrar credenciais.');
                    $action->cancel();
                }
                $record = $this->selectChannel($action, $arguments);
                $settings = $record?->settings();
                $this->hasSmtpPassword = is_string($settings['password'] ?? null) && $settings['password'] !== '';
                if ($record && ! $settings) {
                    $this->failure(IntegrationError::Configuration->guidance());
                }

                return ($arguments['channel'] === 'smtp'
                    ? collect($settings)->only(['host', 'port', 'encryption', 'username', 'from_address', 'from_name'])->all()
                        + ['port' => 587, 'encryption' => 'starttls']
                    : []) + ($record ? [] : ['enabled' => true]);
            })
            ->schema(fn (array $arguments) => $this->fields($this->channel($arguments), $arguments['version'] === 0))
            ->action(function (Action $action, array $arguments, ManageIntegrations $manage): void {
                $channel = $this->channel($arguments);
                $raw = $this->getMountedActionSchema()->getRawState();
                abort_if(isset($raw[$channel->secret()]), 403);
                $raw[$channel->secret()] = $this->credential;
                $enabled = null;
                if ($arguments['version'] === 0) {
                    abort_unless(is_bool($raw['enabled'] ?? null), 403);
                    $enabled = $raw['enabled'];
                    unset($raw['enabled']);
                }
                try {
                    $manage->save($channel, $arguments['version'], $raw, $enabled);
                } catch (ValidationException $failure) {
                    if (isset($failure->errors()['version']) || isset($failure->errors()['configuration'])) {
                        $this->failure($failure->getMessage());
                        $action->halt();
                    }
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                } catch (AuthorizationException $denied) {
                    throw $denied;
                } catch (Throwable) {
                    Log::error('integration.save_failed');
                    $this->failure('Não foi possível salvar. Confira os dados e informe a credencial novamente.');
                    $action->halt();
                }
                $this->refreshNotices();
                $action->successNotificationTitle('Configuração salva')->success();
            });

        return DrawerDiscard::protect($action, 'Descartar alterações?', 'Os dados que você alterou serão perdidos.', 'Descartar alterações', localCredential: true);
    }

    private function fields(IntegrationChannel $channel, bool $creating): array
    {
        $smtp = $channel === IntegrationChannel::Smtp;
        $fields = $smtp ? [
            TextInput::make('host')->label('Servidor SMTP')->placeholder('smtp.exemplo.com')->required()->maxLength(253),
            Select::make('encryption')->label('Segurança da conexão')->options(['starttls' => 'STARTTLS obrigatório', 'tls' => 'TLS implícito'])
                ->selectablePlaceholder(false)->required()->afterStateUpdatedJs(<<<'JS'
                    if (['587', '465', ''].includes(String($get('port') ?? ''))) $set('port', $state === 'tls' ? 465 : 587)
                JS),
            TextInput::make('port')->label('Porta')->integer()->minValue(1)->maxValue(65535)->required(),
            TextInput::make('username')->label('Usuário SMTP')->required()->autocomplete('off')->maxLength(255),
        ] : [];

        $credential = ViewField::make($channel->secret())->view('filament.integrations.credential')->dehydrated(false);
        if ($smtp) {
            $fields[] = $credential->label('Senha SMTP')->markAsRequired(fn () => ! $this->hasSmtpPassword)
                ->afterLabel(Text::make('Senha cadastrada')->badge()->color('success')->icon('heroicon-m-check-circle')
                    ->visible(fn () => $this->hasSmtpPassword)->extraAttributes(['x-show' => '!credentialChanged']))
                ->helperText(fn () => $this->hasSmtpPassword
                    ? 'Deixe em branco para manter a senha. Se alterar o servidor, a porta, a segurança ou o usuário, informe a senha novamente.'
                    : null);
            $fields[] = TextInput::make('from_address')->label('E-mail do remetente')->required()->email()->maxLength(255);
            $fields[] = TextInput::make('from_name')->label('Nome do remetente')->required()->maxLength(255);
        } else {
            $fields[] = $credential->label('URL do webhook externo')->markAsRequired($creating)
                ->helperText(($creating ? '' : 'Deixe em branco para manter. ').'Confira o workspace de destino no Chait antes de salvar.');
        }
        if ($creating) {
            $fields[] = Toggle::make('enabled')->label('Habilitar integração');
        }

        return $fields;
    }

    public function sampleAction(): Action
    {
        return Action::make('sample')->label('Ver exemplo de teste')->link()->icon('heroicon-o-code-bracket')
            ->modalHeading('Exemplo de teste do Chait')->modalContent(view('filament.integrations.sample'))
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')->unsavedChangesAlert(false);
    }

    public function enableAction(): Action
    {
        return $this->operation('enable')->label('Habilitar')->icon('heroicon-o-power');
    }

    public function disableAction(): Action
    {
        return $this->operation('disable')->label('Desativar')->icon('heroicon-o-power')->color('danger')->grouped()
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => 'Desativar '.$this->channel($arguments)->label().'?')
            ->modalDescription('A credencial será mantida. Ao habilitar novamente, será necessário repetir o teste.')
            ->modalSubmitActionLabel('Desativar');
    }

    public function testAction(): Action
    {
        $action = $this->operation('test')->label('Testar')->icon('heroicon-o-paper-airplane')->requiresConfirmation()
            ->modalIcon(fn (array $arguments) => $this->channel($arguments) === IntegrationChannel::Smtp ? 'heroicon-o-envelope' : 'heroicon-o-exclamation-triangle')
            ->modalHeading(fn (array $arguments) => $this->channel($arguments) === IntegrationChannel::Smtp ? 'Enviar e-mail de teste' : 'Testar webhook do Chait')
            ->modalDescription(fn (array $arguments) => $this->channel($arguments) === IntegrationChannel::Smtp
                ? 'Informe o e-mail que receberá o teste. O endereço será usado apenas neste envio.'
                : 'Coloque o webhook do Chait em modo Teste. A captura pode substituir o exemplo anterior no Chait.')
            ->schema(fn (array $arguments) => $this->channel($arguments) === IntegrationChannel::Smtp ? [
                TextInput::make('recipient')->label('E-mail do destinatário')->placeholder('nome@exemplo.com')
                    ->required()->email()->maxLength(254)->autocomplete('off')->autofocus(),
            ] : [])
            ->modalSubmitActionLabel(fn (array $arguments) => $this->channel($arguments) === IntegrationChannel::Smtp ? 'Enviar e-mail de teste' : 'Enviar teste');

        return DrawerDiscard::protect($action, 'Descartar destinatário?', 'O e-mail de teste não será enviado.', 'Descartar', localCredential: true);
    }

    private function operation(string $name): Action
    {
        return Action::make($name)->unsavedChangesAlert(false)
            ->mountUsing(function (Action $action, array $arguments, ?Schema $schema): void {
                $this->selectChannel($action, $arguments);
                $schema?->fill();
            })
            ->action(function (Action $action, array $arguments, array $data, ManageIntegrations $manage) use ($name): void {
                $channel = $this->channel($arguments);
                try {
                    if ($name === 'test') {
                        $error = $manage->test($channel, $arguments['version'], $data['recipient'] ?? null);
                        $this->refreshNotices();
                        if ($error) {
                            $this->failure($error->guidance());

                            return;
                        }
                        $message = $channel === IntegrationChannel::Smtp
                            ? 'O servidor aceitou o e-mail de teste. Confira a caixa de entrada e a pasta de spam do destinatário.'
                            : 'O Chait recebeu o teste. Confira a amostra no webhook.';
                        Notification::make()->success()->title('Teste concluído')->body($message)->send();

                        return;
                    }
                    $manage->setEnabled($channel, $arguments['version'], $name === 'enable');
                    $this->refreshNotices();
                    $action->successNotificationTitle($name === 'enable' ? 'Integração habilitada' : 'Integração desativada')->success();
                } catch (ValidationException $failure) {
                    if (isset($failure->errors()['recipient'])) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    $this->failure($failure->getMessage());
                } catch (AuthorizationException $denied) {
                    throw $denied;
                } catch (Throwable) {
                    Log::error('integration.operation_failed', ['action' => $name]);
                    $this->failure('Não foi possível confirmar a operação. Verifique o resultado antes de repetir.');
                }
            });
    }

    private function refreshNotices(): void
    {
        app(SettingsNotices::class)->forget();
        $this->dispatch('refresh-sidebar');
    }

    private function failure(string $message): void
    {
        Notification::make()->danger()->title('Integração requer atenção')->body($message)->send();
    }
}
