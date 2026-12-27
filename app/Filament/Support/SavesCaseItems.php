<?php

namespace App\Filament\Support;

use App\Actions\ServiceCases\ReorderCaseItems;
use App\Filament\Resources\ProposalResource\Pages\EditCaseProposal;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Services\ServiceCases\CaseAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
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

    public function canReorderCaseItems(): bool
    {
        $record = $this->getRecord();

        return $this->caseItemsOnly && ! ($this instanceof EditCaseProposal)
            && ($record instanceof CustomerRequest || $record instanceof Proposal)
            && ReorderCaseItems::allowed(auth()->user(), $record);
    }

    #[Exposed]
    public function moveCaseItem(int $itemId, string $direction): void
    {
        $ids = array_column($this->itemBaseline['items'] ?? [], 'id');
        $index = array_search($itemId, $ids, true);
        abort_if($index === false || ! in_array($direction, ['up', 'down'], true), 403);

        $this->reorderCaseItem($itemId, $index + ($direction === 'up' ? -1 : 1));
    }

    #[Exposed]
    public function reorderCaseItem(int $itemId, int $position): void
    {
        $this->authorizeCaseItems();
        abort_unless(! $this->originalItem && $this->canReorderCaseItems(), 403);
        $record = $this->getRecord();
        try {
            app(ReorderCaseItems::class)->execute(auth()->user(), $record, $itemId, $position,
                $record instanceof Proposal ? $this->fingerprint : $this->version);
        } catch (AuthorizationException $failure) {
            throw $failure;
        } catch (ValidationException $failure) {
            Notification::make()->danger()->persistent()->title('Não foi possível reordenar os serviços')
                ->body(e($failure->validator->errors()->first()))->send();
            $this->refreshCaseItems();

            return;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível reordenar os serviços')
                ->body('Atualize o atendimento e tente novamente.')->send();

            return;
        }

        $this->refreshCaseItems();
        $this->dispatch('case-items-saved');
        Notification::make()->success()->title('Ordem dos serviços atualizada')->send();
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
        if ($delete) {
            abort_unless(! $editing && isset($before[$key]) && $this->form->getComponentByStatePath('items')->isDeletable(), 403);
        } else {
            abort_unless(($editing['key'] ?? null) === $key && isset($pending['items'][$key]), 403);
            $row = $pending['items'][$key];
            abort_unless(isset($before[$key]) || ($editing['new'] ?? false), 403);
            abort_unless(($row['id'] ?? null) === ($before[$key]['id'] ?? null), 403);
            if ($this->record instanceof Proposal) {
                abort_unless(($row['pending_key'] ?? null) === ($before[$key]['pending_key'] ?? null), 403);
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
            if (! $delete) {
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

        if ($this instanceof EditCaseProposal && $this->getRecord()->draftRevision()->exists()) {
            // The parent remounts EditProposal for the new draft on case-items-saved.
            $this->originalItem = null;
            $this->resetValidation();
            $this->rememberData();
        } else {
            $this->refreshCaseItems();
        }

        if ($editing) {
            $this->closeItemDrawer($key);
        }
        Notification::make()->success()->title($delete ? 'Item excluído' : 'Item salvo')->send();
        if ($this->returnAfterItemSave) {
            $this->redirect($this->proposalTabUrl());

            return;
        }
        $this->dispatch('case-items-saved');
    }

    private function refreshCaseItems(): void
    {
        $this->originalItem = null;
        $this->resetValidation();
        $this->record->setRelations([])->refresh();
        unset($this->cachedSchemas['form']);
        $this->fillForm();
        $this->itemBaseline = $this->data;
        $this->rememberData();
    }
}
