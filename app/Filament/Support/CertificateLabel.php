<?php

namespace App\Filament\Support;

use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\CertificateResource\Pages\ListPublishedCertificates;
use App\Models\Certificate;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

final class CertificateLabel
{
    public static function action(): Action
    {
        return Action::make('printLabel')
            ->icon('heroicon-o-printer')
            ->visible(fn (Certificate $record) => Gate::allows('printLabel', $record))
            ->label(function (Certificate $record, ListRecords $livewire): string {
                if (! $livewire instanceof ListPublishedCertificates && $record->workingRevision?->id !== $record->current_published_revision_id) {
                    return sprintf('Imprimir etiqueta da revisão %02d', $record->publishedRevision->revision_no);
                }

                return 'Imprimir etiqueta';
            })
            ->url(fn (Certificate $record, ListRecords $livewire) => CertificateResource::getUrl('label', [
                'record' => $record,
                'revision' => $record->current_published_revision_id,
            ] + CertificateNavigation::fromList($livewire)));
    }
}
