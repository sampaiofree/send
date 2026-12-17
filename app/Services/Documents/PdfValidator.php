<?php

namespace App\Services\Documents;

use Illuminate\Validation\ValidationException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PdfReader;
use Throwable;

final class PdfValidator
{
    private const MAX_BYTES = 20 * 1024 * 1024;

    private const MAX_PAGES = 100;

    public function inspect(string $bytes, bool $forImport = false): PdfReader
    {
        if (strlen($bytes) > self::MAX_BYTES || ! str_starts_with($bytes, '%PDF-')
            || ! str_ends_with(rtrim($bytes), '%%EOF')
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'application/pdf') {
            $this->reject();
        }

        try {
            $parser = new PdfParser(StreamReader::createByString($bytes));
            $reader = new PdfReader($parser);
            $catalog = $parser->getCatalog()->value;
            $pages = $reader->getPageCount();
            if ($pages < 1 || $pages > self::MAX_PAGES) {
                $this->reject();
            }

            // External copies are supported only for static, unsigned PDFs.
            // Reject forms (including unsigned signature fields), permissions,
            // annotations, incremental revisions and suspicious signature markers.
            if ($forImport && (array_intersect(['AcroForm', 'Perms', 'OpenAction', 'AA', 'Names'], array_keys($catalog))
                || isset($parser->getCrossReference()->getTrailer()->value['Prev'])
                || preg_match('~/(?:ByteRange|Sig|DocMDP|FieldMDP|AcroForm|Encrypt)\b~', $bytes))) {
                $this->reject();
            }

            for ($page = 1; $page <= $pages; $page++) {
                $dictionary = $reader->getPage($page)->getPageDictionary()->value;
                if ($forImport && array_intersect(['Annots', 'AA'], array_keys($dictionary))) {
                    $this->reject();
                }
            }

            return $reader;
        } catch (Throwable) {
            $this->reject();
        }
    }

    private function reject(): never
    {
        throw ValidationException::withMessages(['pdf' => 'PDF inválido, protegido, assinado ou incompatível com o tratamento de demonstração.']);
    }
}
