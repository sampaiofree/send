<?php

namespace App\Actions\Documents;

use App\Models\StoredFile;
use App\Models\User;
use App\Services\Documents\DemoDocument;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\PrivateFiles;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class GenerateDemoPdf
{
    public function __construct(private PdfRenderer $renderer, private PrivateFiles $files) {}

    public function execute(User $actor, string $requestId, DemoDocument $document): StoredFile
    {
        throw_unless(Str::isUuid($requestId), InvalidArgumentException::class);
        $fingerprint = $document->fingerprint();
        if ($existing = $this->files->findDemoPdf($actor, $requestId, $fingerprint)) {
            return $existing;
        }

        $bytes = $this->renderer->render('pdf.demo-v1', $document);

        return $this->files->storeDemoPdf($actor, $requestId, $fingerprint, $bytes);
    }
}
