<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Filament\Resources\CertificateResource;
use Filament\Actions\Action;
use Filament\Tables\Table;

class ListPublishedCertificates extends CertificateList
{
    protected static ?string $title = 'Certificados publicados';

    protected static ?string $breadcrumb = 'Publicados';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('all')->label('Todos os certificados')->color('gray')
                ->url(CertificateResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(CertificateResource::publishedQuery(...));
    }
}
