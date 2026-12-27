<?php

namespace App\Filament\Pages;

use App\Actions\Integrations\SaveMessageTemplate;
use App\Enums\MessageEvent;
use App\Enums\PermissionKey;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class MessageTemplates extends CommunicationSettings
{
    protected static ?string $slug = 'settings/message-templates';

    private array $templates = [];

    protected function template(MessageEvent $event): array
    {
        return $this->templates[$event->value] ??= $event->current();
    }

    public static function canAccess(): bool
    {
        return Gate::allows(PermissionKey::MessageTemplatesManage->value);
    }

    private function event(array $arguments): MessageEvent
    {
        abort_unless(static::canAccess() && is_string($arguments['event'] ?? null) && MessageEvent::tryFrom($arguments['event']), 403);

        return MessageEvent::from($arguments['event']);
    }

    private function select(array $arguments): array
    {
        $event = $this->event($arguments);
        $current = $this->template($event);
        $this->selection = ['event' => $event->value, 'version' => $current['version'], 'member' => app(TenantContext::class)->membership()->id];

        return $current['text'];
    }

    private function saveTemplate(Action $action, array $arguments, ?array $data): void
    {
        $event = $this->event($arguments);
        abort_unless(($this->selection['event'] ?? null) === $event->value && $this->selection['member'] === app(TenantContext::class)->membership()->id, 403);
        try {
            app(SaveMessageTemplate::class)->execute($event, $this->selection['version'], $data ?? $event->defaults());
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
        unset($this->templates[$event->value]);
        $this->rememberData();
        Notification::make()->success()->title('Modelo salvo')->send();
    }

    public function editTemplateAction(): Action
    {
        $action = Action::make('editTemplate')->label('Editar')->icon('heroicon-o-pencil-square')->outlined()->slideOver()
            ->authorize(fn () => static::canAccess())->modalHeading(fn (array $arguments) => $this->event($arguments)->label())
            ->modalDescription(fn (array $arguments) => $this->event($arguments) === MessageEvent::Certificate
                ? 'O WhatsApp pode avisar antes da ativação do portal. O convite de primeiro acesso segue por e-mail com texto próprio.'
                : 'O texto será usado nos próximos envios de propostas por e-mail e WhatsApp.')
            ->modalSubmitActionLabel('Salvar modelo')->fillForm(fn (array $arguments) => $this->select($arguments))
            ->schema(fn (array $arguments) => [
                View::make('filament.messages.previous')->viewData(fn () => ['previous' => $this->template($this->event($arguments))['legacy']])
                    ->visible(fn () => $this->event($arguments) === MessageEvent::Proposal && $this->template($this->event($arguments))['legacy'] !== null),
                TextInput::make('subject')->label('Assunto do e-mail')->required()->maxLength(255)->live(onBlur: true),
                Textarea::make('body')->label('Mensagem para e-mail e WhatsApp')->required()->rows(7)->live(debounce: 450)->extraInputAttributes(['data-template-body' => true]),
                View::make('filament.messages.preview')->viewData(function (Get $get) use ($arguments) {
                    $event = $this->event($arguments);
                    $variables = array_keys($event->sample());
                    try {
                        return ['variables' => $variables, 'preview' => $event->preview(['subject' => $get('subject'), 'body' => $get('body')])];
                    } catch (ValidationException $e) {
                        return ['variables' => $variables, 'error' => $e->getMessage()];
                    }
                }),
            ])->action(fn (Action $action, array $arguments, array $data) => $this->saveTemplate($action, $arguments, $data));

        return DrawerDiscard::protect($action, 'Descartar alterações?', 'As alterações do modelo serão perdidas.', 'Descartar', localCredential: true);
    }

    public function restoreTemplateAction(): Action
    {
        return Action::make('restoreTemplate')->label('Restaurar padrão')->color('gray')->icon('heroicon-o-arrow-uturn-left')->grouped()->authorize(fn () => static::canAccess())
            ->requiresConfirmation()->modalHeading('Restaurar o texto padrão?')->modalDescription(fn (array $arguments) => 'O texto padrão de “'.$this->event($arguments)->label().'” será usado por e-mail e WhatsApp. O histórico ficará preservado.')
            ->modalSubmitActionLabel('Restaurar padrão')->modalSubmitAction(fn (Action $action) => $action->color('primary'))
            ->mountUsing(function (array $arguments) {
                $this->select($arguments);
            })
            ->action(fn (Action $action, array $arguments) => $this->saveTemplate($action, $arguments, null));
    }
}
