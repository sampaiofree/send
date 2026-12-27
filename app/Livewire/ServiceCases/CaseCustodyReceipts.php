<?php

namespace App\Livewire\ServiceCases;

use App\Actions\Custody\IssueCustodyReceipt;
use App\Filament\Resources\ServiceCaseResource;
use App\Models\CustodyReceipt;
use App\Models\ServiceCase;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class CaseCustodyReceipts extends Component
{
    use HasUnsavedDataChangesAlert;
    use WithPagination;

    #[Locked]
    public int $caseId;

    #[Locked]
    public bool $issuing;

    #[Locked]
    public array $entryIds = [];

    #[Locked]
    public array $data = ['excluded' => []];

    #[Locked]
    public string $registrationKey;

    public string $search = '';

    public function mount(int $caseId, bool $issuing = false): void
    {
        $this->caseId = $caseId;
        $this->issuing = $issuing;
        $case = $this->serviceCase();
        if ($issuing) {
            $this->registrationKey = (string) Str::uuid();
            $this->entryIds = app(IssueCustodyReceipt::class)->pendingEntries(auth()->user(), $case)->orderBy('id')->pluck('id')->all();
            $this->rememberData();
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage('entradas');
    }

    public function toggleEntry(int $id): void
    {
        abort_unless($this->issuing && in_array($id, $this->entryIds, true), 422);
        Gate::authorize('issueCustodyReceipt', $this->serviceCase());
        $excluded = $this->data['excluded'];
        $this->data['excluded'] = in_array($id, $excluded, true)
            ? array_values(array_diff($excluded, [$id]))
            : [...$excluded, $id];
        sort($this->data['excluded']);
    }

    public function issue(): void
    {
        abort_unless($this->issuing, 404);
        $case = $this->serviceCase();
        $action = app(IssueCustodyReceipt::class);
        $this->resetErrorBag('selection');
        try {
            $receipt = $action->prepare(auth()->user(), $case->id, $this->registrationKey, array_diff($this->entryIds, $this->data['excluded']));
        } catch (ValidationException $failure) {
            $available = $action->pendingEntries(auth()->user(), $case)->whereKey($this->entryIds)->pluck('id')->all();
            $this->entryIds = array_values(array_intersect($this->entryIds, $available));
            $this->data['excluded'] = array_values(array_intersect($this->data['excluded'], $available));
            $this->resetPage('entradas');
            $this->addError('selection', $failure->errors()['selection'][0]);

            return;
        } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível preparar o recibo')
                ->body('Confira os recibos deste atendimento e tente novamente.')->send();

            return;
        }

        $this->rememberData();
        $this->generateReceipt($case, $receipt->id);
        $this->redirect(ServiceCaseResource::itemsUrl($case, 'recebimento', ['custodia' => 'recibos']));
    }

    public function retry(int $receiptId): void
    {
        abort_if($this->issuing, 404);
        $this->generateReceipt($this->serviceCase(), $receiptId);
    }

    private function generateReceipt(ServiceCase $case, int $receiptId): void
    {
        try {
            app(IssueCustodyReceipt::class)->generate(auth()->user(), $case->id, $receiptId);
        } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível gerar o PDF')
                ->body('A seleção foi guardada. Use Tentar novamente na lista de recibos.')->send();

            return;
        }

        Notification::make()->success()->title('Recibo de entrega emitido')->send();
    }

    private function serviceCase(): ServiceCase
    {
        $case = ServiceCase::query()->findOrFail($this->caseId);
        Gate::authorize('viewCustodyReceipts', $case);

        return $case;
    }

    public function render(): View
    {
        $case = $this->serviceCase();
        $canIssue = Gate::allows('issueCustodyReceipt', $case);
        $data = ['case' => $case, 'canIssue' => $canIssue, 'zone' => filament()->getTenant()->timezone];
        if ($this->issuing) {
            $search = trim(Str::substr($this->search, 0, 100));
            $data['entries'] = app(IssueCustodyReceipt::class)->pendingEntries(auth()->user(), $case)
                ->whereKey($this->entryIds)
                ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                    ->where('asset_snapshot->internal_code', 'like', '%'.$search.'%')
                    ->orWhere('asset_snapshot->name', 'like', '%'.$search.'%')
                    ->orWhere('asset_snapshot->tag', 'like', '%'.$search.'%')
                    ->orWhere('asset_snapshot->serial_number', 'like', '%'.$search.'%')))
                ->orderBy('id')->paginate(25, ['id', 'asset_snapshot', 'occurred_at'], 'entradas');
        } else {
            $data['receipts'] = CustodyReceipt::query()->where('service_case_id', $case->id)
                ->when(! $canIssue, fn ($query) => $query->whereNotNull('issued_at'))
                ->select(['id', 'stored_file_id', 'issued_at'])
                ->selectRaw("JSON_LENGTH(snapshot, '$.equipment') as equipment_count, snapshot->>'$.timezone' as issue_timezone")
                ->with('file:id,identifier')->orderByRaw('issued_at IS NULL DESC')
                ->latest('issued_at')->latest('id')->paginate(20, pageName: 'recibos');
            $data['hasPendingEntries'] = $canIssue && app(IssueCustodyReceipt::class)->pendingEntries(auth()->user(), $case)->exists();
        }

        return view('filament.service-cases.custody-receipts', $data);
    }
}
