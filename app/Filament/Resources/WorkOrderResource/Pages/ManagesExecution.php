<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\Executions\ExecutionDocument;
use App\Actions\Executions\ManageExecutionItem;
use App\Actions\Executions\RecordExecutionItem;
use App\Enums\ExecutionItemStatus;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\ExecutionConflict;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Models\Asset;
use App\Models\ServiceExecutionItem;
use App\Services\Certificates\PressureGaugeTemplate;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait ManagesExecution
{
    #[Locked]
    public array $returnFilters = [];

    #[Locked]
    public bool $previewing = false;

    private function executionUrl(ServiceExecutionItem $item): string
    {
        return WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $item->id] + $this->returnFilters);
    }

    private function assignment(string $name, string $label, string $description): Action
    {
        $ability = match ($name) {
            'claim','reclaim' => $name,default => 'record'
        };

        return Action::make($name)->label($label)->color($name === 'cancel' ? 'danger' : 'gray')->requiresConfirmation()
            ->modalDescription($description)->modalSubmitActionLabel($label)
            ->visible(function () use ($ability, $name) {
                $item = $this->item();

                return $item && $item->status === ExecutionItemStatus::InProgress && Gate::allows($ability, $item)
                    && ($name !== 'change_asset' || ($item->asset_id && ! $item->repeated_from_item_id && ! $item->plannedItem?->asset_id && ! $item->current_technical_record_id && ! $item->attachments->count()))
                    && ($name !== 'reclaim' || Gate::denies('record', $item));
            })
            ->schema(function () use ($name) {
                $item = $this->item();
                $fields = [];
                if ($name === 'claim') {
                    $fields[] = Hidden::make('asset_id')->default($item->asset_id);
                }
                if ($name === 'change_asset') {
                    $fields[] = Select::make('asset_id')->label('Equipamento correto')->searchable()->live()->required()
                        ->options(fn () => Asset::where('customer_id', $this->record->customer_id)->whereKeyNot($item->asset_id)->get()->mapWithKeys(fn ($a) => [$a->id => implode(' · ', array_filter($a->only('internal_code', 'name', 'tag', 'serial_number')))]));
                }
                if (in_array($name, ['claim', 'change_asset'], true)) {
                    $fields[] = ExecutionConflict::field($this->record, $item->id);
                }
                if (in_array($name, ['reclaim', 'cancel', 'change_asset'], true)) {
                    $fields[] = Textarea::make('reason')->label('Justificativa')->required()->maxLength(10000);
                }

                return $fields;
            })
            ->action(function (array $data) use ($name) {
                if ($name !== 'release' && isset($this->savedDataHash) && $this->savedDataHash !== md5((string) str(json_encode($this->data, JSON_UNESCAPED_UNICODE))->replace('\\', ''))) {
                    Notification::make()->warning()->persistent()->title('Salve ou descarte as alterações da ficha antes de continuar.')->send();

                    return;
                }
                if ($name === 'release') {
                    $this->saveBeforeLeaving();
                }
                try {
                    $item = app(ManageExecutionItem::class)->run(auth()->user(), $this->item(), $this->fingerprint, $name, $data);
                } catch (ValidationException $failure) {
                    if ($failure->errors()['status'] ?? false) {
                        Notification::make()->danger()->persistent()->title($failure->errors()['status'][0])->send();

                        return;
                    }
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Execução atualizada')->send();
                $this->redirect($this->executionUrl($item));
            });
    }

    private function supportsMeasurements(ServiceExecutionItem $item): bool
    {
        $copy = clone $item;
        $copy->classification = $this->data['classification'] ?? $item->classification;

        return app(ExecutionDocument::class)->supports($copy);
    }

    private function measurements(ServiceExecutionItem $item): Section
    {
        $fields = PressureGaugeTemplate::schema(true);
        $inputs = fn (array $labels, string $prefix = '') => collect($labels)->map(fn ($label, $key) => $key === 'due_date' ? DatePicker::make($key)->label($label) : TextInput::make($prefix.$key)->label($label)->maxLength(255))->values()->all();

        return OptionalSection::make('Medições e padrões de calibração', 'heroicon-o-calculator', ['document'])->columns(3)
            ->visible(fn () => $this->supportsMeasurements($item))
            ->schema([
                ...$inputs(array_diff_key($fields['fields'], array_flip(['procedure_description', 'environment_notes', 'standards_notes', 'results_notes', 'observations'])), 'document.technical.'),
                Repeater::make('document.technical.standards')->label('Identificação dos padrões')->addActionLabel('Adicionar padrão')->schema($inputs($fields['standards']))->columns(3)->defaultItems(0)->maxItems(30)->columnSpanFull(),
                Repeater::make('document.technical.rows')->label('Pontos de medição')->addActionLabel('Adicionar ponto de medição')->schema($inputs($fields['rows']))->columns(3)->defaultItems(0)->maxItems(100)->columnSpanFull(),
            ]);
    }

    private function executionErrors(ValidationException $failure): ValidationException
    {
        $errors = [];
        foreach ($failure->errors() as $path => $messages) {
            if (str_starts_with($path, 'technical.') && ! array_key_exists(substr($path, 10), RecordExecutionItem::TECHNICAL_FIELDS)) {
                $path = 'document.'.$path;
            }
            $errors[$path] = $messages;
        }

        return FormErrors::forSchema(ValidationException::withMessages($errors), $this->form);
    }

    private function saveBeforeLeaving(): void
    {
        $this->authorizeItem();
        $item = $this->item();
        abort_unless($item, 403);
        if ($item->status === ExecutionItemStatus::InProgress && Gate::allows('record', $item)) {
            $data = $this->form->getState();
            $data['status'] = 'in_progress';
            try {
                $item = app(RecordExecutionItem::class)->update(auth()->user(), $item, $this->fingerprint, $data);
            } catch (ValidationException $failure) {
                throw $this->executionErrors($failure);
            }
            $this->loadedExecution = null;
            $this->fingerprint = app(RecordExecutionItem::class)->fingerprint($item->refresh());
            $this->rememberData();
        }
    }

    public function showPreview(): void
    {
        $this->saveBeforeLeaving();
        $this->previewing = true;
    }

    public function editInformation(): void
    {
        $this->previewing = false;
    }
}
