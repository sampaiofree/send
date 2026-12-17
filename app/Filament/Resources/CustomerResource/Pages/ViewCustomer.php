<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    public function getTitle(): string
    {
        return $this->record->legal_name;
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
