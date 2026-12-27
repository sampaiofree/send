<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Actions\Customers\ManageCustomers;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\CustomerNavigation;
use App\Filament\Support\CustomerSections;
use App\Filament\Support\HasRegistrationDrawer;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class ViewCustomer extends ViewRecord
{
    use HasCustomerDrawer;
    use HasRegistrationDrawer;

    protected static string $resource = CustomerResource::class;

    #[Locked]
    public string $section = '';

    // The legacy relation query is read only on entry. Filament must not rewrite the URL.
    #[Locked]
    public ?string $activeRelationManager = null;

    protected string $sectionLabel;

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        $available = CustomerSections::available($this->getRecord());
        $query = request()->query();
        $this->section = CustomerSections::resolve(
            $available,
            $this->section !== '' ? $this->section : ($query['aba'] ?? null),
            $query['relation'] ?? null,
        );
        $this->sectionLabel = $available[$this->section];
        CustomerNavigation::register($this->getRecord(), $available, $this->section);
    }

    protected function getAllRelationManagers(): array
    {
        $manager = CustomerResource::getRelations()[$this->section] ?? null;

        return $manager ? [$this->section => $manager::make(['lazy' => false])] : [];
    }

    public function infolist(Schema $schema): Schema
    {
        return $this->section === 'portal' ? CustomerResource::portalInfolist($schema) : parent::infolist($schema);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            in_array($this->section, ['dados', 'portal'], true)
                ? $this->getInfolistContentComponent()
                : $this->getRelationManagersContentComponent(),
        ]);
    }

    public function getTitle(): string
    {
        return $this->record->legal_name;
    }

    public function getBreadcrumbs(): array
    {
        return [
            CustomerResource::listUrl() => 'Clientes',
            CustomerResource::getUrl('view', ['record' => $this->record]) => $this->getTitle(),
            $this->sectionLabel,
        ];
    }

    public function getSubheading(): string
    {
        return $this->sectionLabel.' · '.($this->record->active ? 'Ativo' : 'Inativo');
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->customerDrawer(editing: true)->label('Editar cadastro')
                ->successRedirectUrl(fn () => CustomerResource::getUrl('view', ['record' => $this->record, 'aba' => $this->section])),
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
                        Notification::make()->success()->title('Situação atualizada')->send();
                        $this->redirect(CustomerResource::getUrl('view', ['record' => $this->record, 'aba' => $this->section]));
                    }),
            ])->label('Mais ações')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
