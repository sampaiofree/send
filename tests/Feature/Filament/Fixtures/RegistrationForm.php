<?php

namespace Tests\Feature\Filament\Fixtures;

use App\Actions\Registrations\RegistrationContext;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Models\User;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

final class RegistrationForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public array $fields = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        $context = new class implements RegistrationContext
        {
            public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
            {
                Gate::forUser($actor)->authorize('create', Customer::class);
            }
        };
        $actions = new RegistrationActions($context);

        return $schema->statePath('fields')->components([
            Select::make('company')->live()->options(fn () => $actions->customers())
                ->belowContent($actions->customer()),
            Select::make('people')->multiple()->options(fn (Get $get) => $actions->contacts($get('company')))
                ->belowContent($actions->contact('company')),
            Select::make('site')->options(fn (Get $get) => $actions->locations($get('company')))
                ->belowContent($actions->location('company')),
            Select::make('procedure')->options(fn () => $actions->services()->pluck('name', 'id'))
                ->belowContent($actions->service()),
            Select::make('instrument')->options(fn (Get $get) => $actions->assets($get('company')))
                ->belowContent($actions->asset('company')),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}<x-filament-actions::modals /></div>';
    }
}
