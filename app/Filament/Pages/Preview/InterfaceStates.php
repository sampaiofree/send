<?php

namespace App\Filament\Pages\Preview;

use BackedEnum;
use Filament\Notifications\Notification;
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

    public function getSubheading(): ?string
    {
        return 'Padrões de status, ausência de dados e feedback recuperável.';
    }

    public function retry(): void
    {
        $this->authorizePreview();
        $this->recovered = true;
        Notification::make()->success()->title('Carregamento concluído')->body('A simulação foi concluída.')->send();
    }

    public function showError(): void
    {
        $this->authorizePreview();
        $this->recovered = false;
        Notification::make()->danger()->title('Não foi possível concluir')->body('Amostra de erro recuperável. Tente novamente.')->send();
    }
}
