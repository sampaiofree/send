<?php

namespace App\Services\Documents;

use Dom\HTMLDocument;
use InvalidArgumentException;

final class DocumentHtml
{
    public static function assertEmbeddedAssets(string $html): void
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        foreach ($document->getElementsByTagName('img') as $image) {
            throw_unless(str_starts_with($image->getAttribute('src') ?? '', 'data:image/png;base64,')
                && ! $image->hasAttribute('srcset'), InvalidArgumentException::class, 'Only embedded PNG images are permitted.');
        }

        foreach (['script', 'iframe', 'object', 'embed', 'link', 'base'] as $tag) {
            throw_unless($document->getElementsByTagName($tag)->length === 0, InvalidArgumentException::class, 'External or active document resources are prohibited.');
        }
    }
}
