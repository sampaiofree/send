<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Actions\Certificates\PrintCalibrationLabel;
use App\Filament\Resources\CertificateResource;
use App\Filament\Support\CertificateNavigation;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PrintCertificateLabel extends Page
{
    use InteractsWithRecord;

    protected static string $resource = CertificateResource::class;

    protected static ?string $title = 'Imprimir etiqueta';

    protected string $view = 'filament.certificates.print-label';

    #[Locked]
    public int $revisionId;

    #[Locked]
    public array $listContext;

    #[Locked]
    public ?string $fingerprint = null;

    public function mount(int|string $record, int $revision): void
    {
        $this->record = $this->resolveRecord($record);
        $this->revisionId = $revision;
        $this->listContext = CertificateNavigation::listContext(request()->query());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadLabel')->label('Baixar PDF da etiqueta')->icon('heroicon-o-arrow-down-tray')
                ->visible(fn () => filled($this->fingerprint))
                ->action(function (PrintCalibrationLabel $labels): ?StreamedResponse {
                    try {
                        $pdf = $labels->execute(Filament::auth()->user(), $this->record, $this->revisionId, $this->fingerprint);
                    } catch (AuthorizationException $exception) {
                        throw $exception;
                    } catch (Throwable $exception) {
                        Notification::make()->title('Não foi possível gerar a etiqueta')
                            ->body($this->failureMessage($exception))->danger()->persistent()->send();

                        return null;
                    }

                    return response()->streamDownload(static function () use ($pdf) {
                        echo $pdf;
                    }, "etiqueta-{$this->revisionId}.pdf", ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
                }),
        ];
    }

    protected function getViewData(): array
    {
        $back = CertificateNavigation::backLink($this->listContext, null);
        try {
            $label = app(PrintCalibrationLabel::class)->preview(Filament::auth()->user(), $this->record, $this->revisionId);
            $this->fingerprint = $label['fingerprint'];

            return compact('back', 'label');
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->fingerprint = null;

            return ['back' => $back, 'failure' => $this->failureMessage($exception)];
        }
    }

    private function failureMessage(Throwable $exception): string
    {
        if ($exception instanceof ValidationException) {
            return $exception->errors()['label'][0] ?? 'Volte à lista e confira a revisão publicada.';
        }

        report($exception);

        return 'Tente novamente. Se a falha persistir, entre em contato com o suporte.';
    }
}
