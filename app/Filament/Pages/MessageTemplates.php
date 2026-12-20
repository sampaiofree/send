<?php

namespace App\Filament\Pages;

use App\Actions\Proposals\SaveMessageTemplate;
use App\Enums\IntegrationChannel as Channel;
use App\Enums\PermissionKey;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Services\Proposals\ProposalMessage;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class MessageTemplates extends Page
{
    use HasUnsavedDataChangesAlert;

    protected static ?string $slug = 'settings/message-templates';

    protected static ?string $title = 'Modelos de mensagens';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected string $view = 'filament.messages.index';

    #[Locked]
    public array $data = [];

    #[Locked]
    public array $selection = [];

    public static function canAccess(): bool
    {
        return Gate::allows(PermissionKey::MessageTemplatesManage->value);
    }

    public function getBreadcrumbs(): array
    {
        return [Overview::getUrl() => 'Visão geral', 'Configurações', static::$title];
    }

    private function select(array $arguments): array
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(is_string($arguments['channel'] ?? null) && Channel::tryFrom($arguments['channel']), 403);
        $channel = Channel::from($arguments['channel']);
        $current = ProposalMessage::current($channel);
        $this->selection = [$channel->value, $current['version'], app(TenantContext::class)->membership()->id];

        return $current['text'];
    }

    private function saveTemplate(Action $action, array $arguments, ?array $data): void
    {
        abort_unless(static::canAccess() && $this->selection[0] === $arguments['channel'] && $this->selection[2] === app(TenantContext::class)->membership()->id, 403);
        $channel = Channel::from($arguments['channel']);
        try {
            app(SaveMessageTemplate::class)->execute($channel, $this->selection[1], $data ?? ProposalMessage::defaults($channel));
        } catch (ValidationException $failure) {
            if ($data !== null) {
                throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
            }
            Notification::make()->danger()->persistent()->title('Confira a versão atual antes de restaurar.')->send();
            $action->halt();
        } catch (Throwable) {
            Log::error('message_template.save_failed');
            Notification::make()->danger()->persistent()->title('Falha ao salvar o modelo')->body('Confira os dados e tente novamente.')->send();
            $action->halt();
        }
        $this->rememberData();
        Notification::make()->success()->title('Modelo salvo')->send();
    }

    public function editTemplateAction(): Action
    {
        $action = Action::make('editTemplate')->label('Editar')->icon('heroicon-o-pencil-square')->outlined()->slideOver()
            ->authorize(fn () => static::canAccess())->modalHeading(fn (array $arguments) => 'Envio de proposta · '.Channel::from($arguments['channel'])->label())
            ->modalSubmitActionLabel('Salvar modelo')->fillForm(fn (array $arguments) => $this->select($arguments))
            ->schema(fn (array $arguments) => [
                TextInput::make('subject')->label('Assunto')->visible($arguments['channel'] === 'smtp')->required()->live(onBlur: true),
                Textarea::make('body')->label('Mensagem')->required()->rows(10)->live(debounce: 450)->extraInputAttributes(['data-template-body' => true]),
                View::make('filament.messages.preview')->viewData(function (Get $get) use ($arguments) {
                    try {
                        return ['preview' => ProposalMessage::render(Channel::from($arguments['channel']), ['subject' => $get('subject'), 'body' => $get('body')])];
                    } catch (ValidationException $e) {
                        return ['error' => $e->getMessage()];
                    }
                }),
            ])->action(fn (Action $action, array $arguments, array $data) => $this->saveTemplate($action, $arguments, $data));

        return DrawerDiscard::protect($action, 'Descartar alterações?', 'As alterações do modelo serão perdidas.', 'Descartar', localCredential: true);
    }

    public function restoreTemplateAction(): Action
    {
        return Action::make('restoreTemplate')->label('Restaurar padrão')->color('gray')->link()->authorize(fn () => static::canAccess())
            ->requiresConfirmation()->modalHeading('Restaurar o texto padrão?')->modalDescription('O modelo padrão será usado nos próximos envios. O histórico ficará preservado.')
            ->modalSubmitActionLabel('Restaurar padrão')->modalSubmitAction(fn (Action $action) => $action->color('primary'))
            ->mountUsing(function (array $arguments) {
                $this->select($arguments);
            })
            ->action(fn (Action $action, array $arguments) => $this->saveTemplate($action, $arguments, null));
    }
}
