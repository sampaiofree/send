<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\ManageCustomerPortal;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    public function getTitle(): string
    {
        return $this->record->legal_name;
    }

    public function portalInviteAction(): Action
    {
        return Action::make('portalInvite')->label('Gerar convite')->icon('heroicon-o-envelope')
            ->authorize(fn () => Gate::allows('managePortal', $this->record))
            ->slideOver()->modalWidth(Width::ExtraLarge)->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->modalHeading('Convidar para o portal')
            ->modalDescription('Gere um link individual válido por 30 minutos. Envie-o somente ao destinatário autorizado. Um novo convite invalida o anterior.')
            ->fillForm(fn () => ['recipient_email' => $this->record->email])
            ->schema([
                TextInput::make('recipient_name')->label('Nome do usuário')->required()->maxLength(255),
                TextInput::make('recipient_email')->label('E-mail de acesso')->email()->required()->maxLength(255),
            ])->modalSubmitActionLabel('Gerar convite')
            ->action(function (array $data, ManageCustomerPortal $manage, Action $action): void {
                try {
                    $url = $manage->issue(Filament::auth()->user(), $this->record, $data['recipient_name'], $data['recipient_email']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Não foi possível gerar o convite')->body('Confira o acesso e tente novamente.')->send();
                    $action->halt();
                }
                $this->replaceMountedAction('portalInviteReady', ['url' => $url]);
            });
    }

    public function portalInviteReadyAction(): Action
    {
        return Action::make('portalInviteReady')->authorize(fn () => Gate::allows('managePortal', $this->record))
            ->modalHeading('Convite gerado')->modalDescription('Copie o link e compartilhe com o cliente por um canal seguro. O link será usado uma única vez.')
            ->fillForm(fn (array $arguments) => ['invitation' => $arguments['url'] ?? ''])
            ->schema([TextInput::make('invitation')->label('Link de ativação')->readOnly()->dehydrated(false)->copyable()
                ->extraInputAttributes(['x-on:focus' => '$el.select()'])->helperText('Você também pode selecionar e copiar o endereço diretamente.')])
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar');
    }

    public function portalRevokeAction(): Action
    {
        return Action::make('portalRevoke')->label('Cancelar convite')->authorize(fn () => Gate::allows('managePortal', $this->record))
            ->color('danger')->requiresConfirmation()->modalHeading('Cancelar convite?')
            ->modalDescription('O link emitido ficará indisponível. Será possível gerar um novo convite.')
            ->modalSubmitActionLabel('Cancelar convite')
            ->action(function (array $arguments, ManageCustomerPortal $manage): void {
                $manage->revokeInvite(Filament::auth()->user(), $this->record, (int) ($arguments['invite'] ?? 0));
                Notification::make()->success()->title('Convite cancelado')->send();
            });
    }

    public function portalDisableAction(): Action
    {
        return Action::make('portalDisable')->label('Desativar acesso')->authorize(fn () => Gate::allows('managePortal', $this->record))
            ->color('danger')->requiresConfirmation()->modalHeading('Desativar acesso ao portal?')
            ->modalDescription('O usuário perderá o acesso a este cliente, inclusive em sessões abertas. Os registros serão preservados.')
            ->modalSubmitActionLabel('Desativar acesso')
            ->action(function (array $arguments, ManageCustomerPortal $manage): void {
                $manage->disable(Filament::auth()->user(), $this->record, (int) ($arguments['link'] ?? 0), (int) ($arguments['version'] ?? 0));
                Notification::make()->success()->title('Acesso desativado')->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar cadastro'),
            ActionGroup::make([
                Action::make('changeStatus')
                    ->authorize(fn () => Gate::allows('update', $this->record))
                    ->label(fn () => $this->record->active ? 'Desativar cliente' : 'Ativar cliente')
                    ->color(fn () => $this->record->active ? 'danger' : 'primary')
                    ->requiresConfirmation()
                    ->modalDescription(fn () => $this->record->active ? 'O cliente ficará inativo. Seus vínculos e dados históricos serão preservados.' : 'O cliente voltará a ficar ativo no cadastro.')
                    ->modalSubmitActionLabel(fn () => $this->record->active ? 'Desativar cliente' : 'Ativar cliente')
                    ->action(function (ManageCustomers $manage): void {
                        $manage->changeStatus(Filament::auth()->user(), $this->record, ! $this->record->active);
                        $this->record->refresh();
                        Notification::make()->success()->title('Situação atualizada')->send();
                    }),
            ])->label('Mais ações')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
