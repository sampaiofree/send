<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Actions\Certificates\SaveCertificateDraft;
use App\Filament\Resources\CertificateResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Filament\Support\FormErrors;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Certificates\CertificateWorkQueue;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ListCertificates extends AuthorizedListRecords
{
    protected static string $resource = CertificateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('queue')->label('Certificados a elaborar')->icon('heroicon-o-queue-list')->color('gray')
                ->authorize(fn () => CertificateResource::canCreate())->url(CertificateResource::getUrl('queue')),
            Action::make('createDraft')->label('Elaborar certificado')->icon('heroicon-m-plus')
                ->authorize(fn () => Gate::allows('create', Certificate::class))
                ->modalHeading('Elaborar certificado')->modalSubmitActionLabel('Criar rascunho')
                ->fillForm(fn (array $arguments) => ['execution_item_id' => $arguments['execution_item_id'] ?? null])
                ->schema([
                    Select::make('execution_item_id')->label('Execução do serviço')->required()->searchable()
                        ->getSearchResultsUsing(function (string $search) {
                            $eligibility = new CertificateDraftEligibility;

                            return CertificateWorkQueue::search(CertificateDraftEligibility::query(), $search)
                                ->latest('id')->limit(50)->get()
                                ->filter(fn ($item) => $eligibility->blockingReason($item) === null)
                                ->mapWithKeys(fn ($item) => [$item->id => self::optionLabel($item)])->all();
                        })
                        ->getOptionLabelUsing(function ($value) {
                            $item = CertificateDraftEligibility::query()->find($value);

                            return $item && CertificateDraftEligibility::eligible($item) ? self::optionLabel($item) : null;
                        })
                        ->placeholder('Buscar por cliente, OS, equipamento ou serviço')
                        ->helperText('Serviços executados com classificação confirmada e documento esperado configurado.'),
                ])->action(function (Action $action, array $data) {
                    try {
                        $certificate = app(SaveCertificateDraft::class)->create(Filament::auth()->user(), (int) $data['execution_item_id']);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $action->getLivewire()->getMountedActionSchema());
                    }
                    $this->redirect(CertificateResource::getUrl('edit', ['record' => $certificate->id]));
                }),
        ];
    }

    private static function optionLabel(ServiceExecutionItem $item): string
    {
        return implode(' · ', [
            $item->execution->workOrder->number->display_number,
            $item->asset_snapshot['tag'] ?? $item->asset_snapshot['internal_code'] ?? 'Sem equipamento',
            $item->service_snapshot['name'], $item->classification === 'accredited' ? 'Acreditado' : 'Não acreditado',
            $item->performed_on->format('d/m/Y'),
        ]);
    }
}
