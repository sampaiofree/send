<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Group;
use Filament\Support\Enums\Size;
use Illuminate\Support\Collection;

final class EditableItems extends Repeater
{
    public function itemTable(string $kind, Collection $services, array $fields, array $columns, ?RegistrationActions $caseCatalog = null): static
    {
        if ($caseCatalog) {
            return $this->schema(CaseItemFields::schema($fields, $caseCatalog, $kind === 'request'));
        }

        $editors = match ($kind) {
            'request' => ['asset_id', 'asset_type_id', 'proposal_asset_type_id', 'service_id', 'description'],
            'proposal' => ['service_id', 'classification_hint', 'price_resolution', 'kind', 'asset_type_id', 'asset_id', 'description'],
            'order' => ['service_id', 'asset_ids', 'asset_type_id'],
        };
        $modeKey = $kind === 'request' ? 'planned_mode' : 'mode_override';
        $inline = $details = [];
        foreach ($fields as $field) {
            $name = method_exists($field, 'getName') ? $field->getName() : null;
            if ($field instanceof Hidden || isset($columns[$name]) || $name === $modeKey || in_array($name, $editors, true)) {
                $inline[] = $field;
            } else {
                $details[] = $field;
            }
        }

        return $this->extraAttributes(['class' => 'compact-items'.(count($columns) > 1 ? ' has-prices' : '')])
            ->viewData([
                'itemKind' => $kind, 'services' => $services, 'columns' => $columns,
                'editors' => $editors, 'modeKey' => $modeKey,
                'description' => 'Edite os campos na linha. Para ver todos os detalhes, escolha Editar no menu Ações ou no botão da linha.',
                'requiredColumns' => ['quantity', 'unit_price'],
                'detailKeys' => ['technical_instructions', 'calibration_points', 'notes', 'equipment_data'],
            ])
            ->schema([...$inline, Group::make($details)->columns(2)->columnSpanFull()]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->view('filament.components.editable-items')
            ->hiddenLabel()->defaultItems(1)->reorderable(false)
            // In a case the table and drawer are rendered outside the repeater.
            ->partiallyRenderAfterActionsCalled(fn ($livewire) => ! empty($livewire->caseItemsOnly) ? false : null)
            ->addActionLabel('Adicionar serviço')
            ->addAction(fn (Action $action) => $action->size(Size::Medium)->icon('heroicon-m-plus')->outlined()
                ->after(function (Repeater $component, $livewire) {
                    $key = (string) array_key_last($component->getRawState());
                    $livewire->openItemDetails($key);
                    if (($livewire->originalItem['key'] ?? null) === $key) {
                        $livewire->originalItem['new'] = true;
                    }
                }))
            ->deleteAction(fn (Action $action) => $action->requiresConfirmation()
                ->modalHeading('Excluir item?')
                ->modalDescription('O item será retirado da lista. Salve o formulário para confirmar a alteração.')
                ->modalSubmitActionLabel('Excluir item'));
    }
}
