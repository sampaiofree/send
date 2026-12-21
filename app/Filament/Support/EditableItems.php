<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Support\Enums\Size;

final class EditableItems extends Repeater
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->view('filament.components.editable-items')
            ->hiddenLabel()->defaultItems(1)->reorderable(false)
            ->addActionLabel('Adicionar item')
            ->addAction(fn (Action $action) => $action->size(Size::Medium)->icon('heroicon-m-plus')->outlined()
                ->after(function (Repeater $component, $livewire) {
                    $livewire->dispatch('item-added', path: $component->getStatePath().'.'.array_key_last($component->getRawState()));
                }))
            ->deleteAction(fn (Action $action) => $action->button()->outlined()->hiddenLabel()->tooltip('Excluir item'));
    }
}
