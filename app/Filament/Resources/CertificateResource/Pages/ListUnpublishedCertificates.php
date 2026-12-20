<?php

namespace App\Filament\Resources\CertificateResource\Pages;

class ListUnpublishedCertificates extends ListCertificateQueue
{
    protected static ?string $title = 'Certificados não publicados';

    protected static ?string $breadcrumb = 'Não publicados';

    protected static bool $draftsOnly = false;
}
