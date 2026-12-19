<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Actions\Certificates\SaveCertificateDraft;
use App\Filament\Resources\CertificateResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Filament\Support\FormErrors;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Services\Certificates\CertificateDraftEligibility;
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
            Action::make('createDraft')->label('Elaborar certificado')->icon('heroicon-m-plus')
                ->authorize(fn () => Gate::allows('create', Certificate::class))
                ->modalHeading('Elaborar certificado')->modalSubmitActionLabel('Criar rascunho')
                ->fillForm(fn (array $arguments) => ['execution_item_id' => $arguments['execution_item_id'] ?? null])
                ->schema([
                    Select::make('execution_item_id')->label('Execução do serviço')->required()->searchable()
                        ->options(fn () => CertificateDraftEligibility::query()->latest('id')->get()->filter(CertificateDraftEligibility::eligible(...))
                            ->mapWithKeys(fn (ServiceExecutionItem $item) => [$item->id => implode(' · ', array_filter([
                                $item->execution->workOrder->number->display_number, $item->asset_snapshot['tag'] ?? $item->asset_snapshot['internal_code'] ?? 'Sem equipamento',
                                $item->service_snapshot['name'], $item->classification === 'accredited' ? 'Acreditado' : 'Não acreditado', $item->performed_on->format('d/m/Y'),
                            ]))])->all())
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
}
