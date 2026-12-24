<?php

namespace App\Filament\Support;

use App\Filament\Resources\ProposalResource\Pages\EditCaseProposal;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Services\ServiceCases\CaseAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/** The linked editor supplies its own schema, version checks and domain action to the Items tab. */
trait SavesCaseItems
{
    #[Locked]
    public bool $caseItemsOnly = false;

    #[Locked]
    public array $itemBaseline = [];

    protected ?string $savingItemKey = null;

    protected bool $deletingItem = false;

    protected bool $returnAfterItemSave = false;

    protected function authorizeCaseItems(): void
    {
        abort_unless($this->caseItemsOnly && ($case = $this->editingCase()), 403);
        Gate::authorize('view', $case);
        [$request, $proposal, $order] = (new CaseAccess(auth()->user()))->records($case);
        abort_unless($this->getRecord()->is($proposal ?? $order ?? $request), 403);
        $this->authorizeAccess();
    }

    protected function beforeValidate(): void
    {
        // The embedded editor accepts only a single row, never a bulk form submission.
        abort_if($this->caseItemsOnly, 403);
    }

    public function removeCaseItemAction(): Action
    {
        $action = Action::make('removeCaseItem')->label('Excluir item')->icon('heroicon-o-trash')->color('danger')
            ->authorize(fn () => $this->caseItemsOnly && $this->form->getComponentByStatePath('items')->isDeletable())
            ->action(fn (array $arguments) => $this->persistCaseItem($arguments['key'], true));

        if ($this instanceof EditCaseProposal) {
            // The impact confirmation also confirms removal.
            return $action;
        }

        return $action->requiresConfirmation()->modalHeading('Excluir item?')
            ->modalDescription('O item será retirado da lista e os totais serão atualizados.')
            ->modalSubmitActionLabel('Excluir item');
    }

    #[Exposed]
    public function saveCaseItem(string $key, bool $return = false): void
    {
        $this->persistCaseItem($key, false, $return);
    }

    protected function persistCaseItem(string $key, bool $delete, bool $return = false): void
    {
        $this->authorizeCaseItems();
        $before = $this->itemBaseline['items'] ?? [];
        $pending = $this->data;
        $editing = $this->originalItem;
        abort_if($editing && $editing['key'] !== $key, 403);
        if ($delete) {
            abort_unless(! $editing && isset($before[$key]) && $this->form->getComponentByStatePath('items')->isDeletable(), 403);
        } else {
            abort_unless(isset($pending['items'][$key]), 403);
            $row = $pending['items'][$key];
            abort_unless(isset($before[$key]) || ($editing['new'] ?? false), 403);
            abort_unless(($row['id'] ?? null) === ($before[$key]['id'] ?? null), 403);
            if ($this->record instanceof Proposal) {
                abort_unless(($row['pending_key'] ?? null) === ($before[$key]['pending_key'] ?? null), 403);
            }
            if (! $editing) {
                $quick = ['quantity'];
                if ($this->record instanceof Proposal) {
                    $quick[] = 'unit_price';
                } elseif ($this->record instanceof CustomerRequest && Gate::allows('create', Proposal::class)) {
                    $quick[] = 'negotiated_price';
                }
                $row = Arr::only($row, $quick) + $before[$key];
                if ($this->record instanceof Proposal && $row['unit_price'] !== $before[$key]['unit_price']) {
                    $row['price_choice'] = 'manual';
                }
            }
        }

        // All three save actions take a full document. Rebuild it from the locked
        // initial state so other pending rows and header edits cannot leak into this save.
        $this->data = $this->itemBaseline;
        if ($delete) {
            unset($this->data['items'][$key]);
        } else {
            $this->data['items'][$key] = $row;
        }
        $persisted = false;
        try {
            unset($this->cachedSchemas['form']);
            $this->returnAfterItemSave = $return && ! empty($this->returnToProposal);
            if ($this->record instanceof Proposal) {
                // Other imported rows may still lack required fields. Validate
                // just this edit and let the action check the whole document.
                $document = $this->data;
                try {
                    $this->data['items'] = $delete ? [] : [$key => $row];
                    $data = $delete ? [] : $this->form->getState();
                } finally {
                    $this->data = $document;
                    unset($this->cachedSchemas['form']);
                }
            } else {
                $data = $this->form->getState();
            }
            $this->savingItemKey = $key;
            $this->deletingItem = $delete;
            $this->handleRecordUpdate($this->getRecord(), $data);
            $persisted = true;
        } catch (Halt) {
            return;
        } catch (ValidationException $failure) {
            $inline = ["data.items.$key.quantity", "data.items.$key.unit_price", "data.items.$key.negotiated_price"];
            if (! $editing && ! $delete && array_diff(array_keys($failure->errors()), $inline)) {
                $this->data = $pending;
                $this->openItemDetails($key);
            }
            if (! $delete && $this->originalItem) {
                Notification::make($this->itemValidationNotificationId())
                    ->danger()->persistent()
                    ->title('Não foi possível salvar o item')
                    ->body(e($failure->validator->errors()->first()))
                    ->send();
            }
            throw $failure;
        } catch (AuthorizationException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível salvar o item')->body('Confira os dados e tente novamente.')->send();

            return;
        } finally {
            $this->savingItemKey = null;
            $this->deletingItem = false;
            if (! $persisted) {
                $this->data = $pending;
                unset($this->cachedSchemas['form']);
            }
        }

        $this->originalItem = null;
        $this->resetValidation();
        $this->record->setRelations([])->refresh();
        unset($this->cachedSchemas['form']);
        $this->fillForm();
        $this->itemBaseline = $this->data;
        $this->rememberData();

        $this->restorePendingItemValues($key, $delete ? Arr::except($before, $key) : $before, $pending['items'] ?? []);
        if ($editing) {
            $this->closeItemDrawer($key);
        }
        Notification::make()->success()->title($delete ? 'Item excluído' : 'Item salvo')->send();
        if ($this->returnAfterItemSave && $this->data === $this->itemBaseline) {
            $this->redirect($this->proposalTabUrl());

            return;
        }
        $this->dispatch('case-items-saved');
    }

    private function restorePendingItemValues(string $key, array $before, array $pending): void
    {
        // Filament assigns fresh UUIDs on fill. Restore unsaved quick values by
        // persisted identity, or by position for new lines in a pending revision.
        $byId = [];
        foreach ($this->data['items'] as $newKey => $saved) {
            if (isset($saved['id'])) {
                $byId[$saved['id']] = $newKey;
            }
        }
        $keys = array_keys($this->data['items']);
        foreach (array_keys($before) as $index => $oldKey) {
            if ($oldKey === $key || ! isset($pending[$oldKey])) {
                continue;
            }
            $id = $before[$oldKey]['id'] ?? null;
            $newKey = $id ? ($byId[$id] ?? null) : ($keys[$index] ?? null);
            if ($newKey === null) {
                continue;
            }
            foreach (['quantity', 'unit_price', 'negotiated_price'] as $field) {
                $value = $pending[$oldKey][$field] ?? null;
                if (array_key_exists($field, $before[$oldKey]) && $value !== $before[$oldKey][$field]) {
                    $this->data['items'][$newKey][$field] = $value;
                    if ($field === 'unit_price' && $this->record instanceof Proposal) {
                        $this->data['items'][$newKey]['price_choice'] = 'manual';
                    }
                }
            }
        }
    }
}
