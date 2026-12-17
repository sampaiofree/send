<?php

namespace App\Filament\Pages\Preview;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

class InterfaceStates extends PreviewPage
{
    protected static ?string $slug = 'preview/estados';

    protected static ?string $title = 'Estados da interface';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-information-circle';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.preview.interface-states';

    #[Locked]
    public bool $recovered = false;

    public ?array $data = [];

    public function mount(): void
    {
        $this->authorizePreview();
        $this->form->fill();
    }

    public function getSubheading(): ?string
    {
        return 'Padrões de notificação, confirmação, validação e feedback recuperável.';
    }

    public function notification(string $status): void
    {
        $this->authorizePreview();

        [$title, $body] = match ($status) {
            'success' => ['Operação concluída', 'Alterações de exemplo salvas.'],
            'danger' => ['Não foi possível concluir', 'Revise os dados e tente novamente.'],
            'warning' => ['Revisão necessária', 'Confira as informações antes de continuar.'],
            'info' => ['Informação atualizada', 'Novos dados estão disponíveis.'],
            default => abort(422),
        };

        Notification::make()->status($status)->title($title)->body($body)->send();
    }

    public function activateSampleAction(): Action
    {
        return Action::make('activateSample')->label('Ativar amostra')
            ->color('primary')->icon('heroicon-o-check-circle')->requiresConfirmation()
            ->modalHeading('Ativar amostra')
            ->modalDescription('A amostra voltará a ficar disponível para esta demonstração.')
            ->modalSubmitActionLabel('Ativar')
            ->action(fn () => $this->confirmSample('Amostra ativada'));
    }

    public function removeSampleAction(): Action
    {
        return Action::make('removeSample')->label('Remover amostra')
            ->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
            ->modalHeading('Remover amostra')
            ->modalDescription('A remoção será simulada somente nesta página.')
            ->modalSubmitActionLabel('Remover')
            ->action(fn () => $this->confirmSample('Amostra removida'));
    }

    private function confirmSample(string $title): void
    {
        $this->authorizePreview();
        if (app()->environment('local')) {
            usleep(800000);
        }
        Notification::make()->success()->title($title)->send();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('name')->label('Nome de exemplo')->required()->maxLength(80),
            TextInput::make('email')->label('E-mail de exemplo')->email()->required()->maxLength(255),
        ])->columns(2);
    }

    public function validateSample(): void
    {
        $this->authorizePreview();
        $this->form->getState();
        Notification::make()->success()->title('Dados validados')->send();
    }

    public function retry(): void
    {
        $this->authorizePreview();
        $this->recovered = true;
    }

    public function showError(): void
    {
        $this->authorizePreview();
        $this->recovered = false;
    }
}
