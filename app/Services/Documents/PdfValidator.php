<?php

namespace App\Services\Documents;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\PdfParserException;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PdfReader;
use setasign\Fpdi\PdfReader\PdfReaderException;
use Throwable;

final class PdfValidator
{
    private const MAX_BYTES = 20 * 1024 * 1024;

    private const MAX_PAGES = 100;

    private const ENCRYPTED = 'O PDF está criptografado. Solicite ao emissor um original sem proteção por senha ou restrições de leitura.';

    public function inspect(string $bytes, bool $forImport = false): PdfReader
    {
        return $this->read($bytes, $forImport, false);
    }

    public function inspectArchive(string $bytes): void
    {
        $this->read($bytes, false, true);
    }

    private function checkEnvelope(string $bytes): void
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            $this->reject('O PDF ultrapassa o limite de 20 MB.');
        }
        if (! str_starts_with($bytes, '%PDF-') || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'application/pdf') {
            $this->reject('O arquivo não foi reconhecido como PDF. Selecione o PDF original do certificado.');
        }
        if (! str_ends_with(rtrim($bytes), '%%EOF')) {
            $this->reject('O PDF não tem o marcador de fim de arquivo na posição esperada. Baixe o original novamente e tente importar.');
        }
    }

    private function read(string $bytes, bool $forImport, bool $archive): PdfReader
    {
        $this->checkEnvelope($bytes);
        $page = null;
        try {
            $parser = $archive ? $this->archiveParser($bytes) : new PdfParser(StreamReader::createByString($bytes));
            $reader = new PdfReader($parser);
            $catalog = $parser->getCatalog()->value;
            $pages = $reader->getPageCount();
            if ($pages < 1) {
                $this->reject('O PDF não contém páginas. Confira o arquivo original.');
            }
            if ($pages > self::MAX_PAGES) {
                $this->reject("O PDF tem {$pages} páginas. O limite é de ".self::MAX_PAGES.' páginas.');
            }
            // External copies for technical processing must be static and unsigned.
            if ($forImport && (array_intersect(['AcroForm', 'Perms', 'OpenAction', 'AA', 'Names'], array_keys($catalog))
                || isset($parser->getCrossReference()->getTrailer()->value['Prev'])
                || preg_match('~/(?:ByteRange|Sig|DocMDP|FieldMDP|AcroForm|Encrypt)\b~', $bytes))) {
                $this->reject();
            }

            for ($page = 1; $page <= $pages; $page++) {
                $sheet = $reader->getPage($page);
                $dictionary = $sheet->getPageDictionary()->value;
                if ($forImport && array_intersect(['Annots', 'AA'], array_keys($dictionary))) {
                    $this->reject();
                }
                if ($archive && ! $sheet->getBoundary()) {
                    $this->reject("O PDF não informa as dimensões da página {$page}. Solicite o original ao emissor.");
                }
                if ($archive && trim($sheet->getContentStream()) === '') {
                    $this->reject("Não foi possível ler o conteúdo da página {$page}. Confira se ela está em branco ou solicite um PDF compatível ao emissor.");
                }
            }

            return $reader;
        } catch (ValidationException $error) {
            throw $error;
        } catch (CrossReferenceException $error) {
            $this->reject(match ($error->getCode()) {
                CrossReferenceException::ENCRYPTED => self::ENCRYPTED,
                CrossReferenceException::COMPRESSED_XREF => 'O PDF usa um índice comprimido que o SEND não consegue ler. Solicite ao emissor uma versão com índice tradicional, como PDF 1.4.',
                default => $page ? "Não foi possível localizar os dados da página {$page}. Baixe o original novamente." : 'Não foi possível ler o índice interno do PDF. Baixe o original novamente ou solicite outra via ao emissor.',
            });
        } catch (Throwable $error) {
            if (! $error instanceof PdfParserException && ! $error instanceof PdfReaderException) {
                Log::warning('pdf.read_failed', ['exception' => $error::class, 'page' => $page]);
            }
            $this->reject($page
                ? "Não foi possível ler a página {$page} do PDF. Confira essa página no original e solicite outra via ao emissor."
                : 'Não foi possível ler a estrutura interna do PDF. Baixe o arquivo original novamente ou solicite outra via ao emissor.');
        }
    }

    private function archiveParser(string $original): PdfParser
    {
        // A classic trailer can still delegate objects to a hybrid index.
        if (! $this->checkArchiveFeatures($original)) {
            $parser = new PdfParser(StreamReader::createByString($original));
            try {
                $parser->getCrossReference();

                return $parser;
            } catch (CrossReferenceException $error) {
                if ($error->getCode() !== CrossReferenceException::COMPRESSED_XREF) {
                    throw $error;
                }
            }
        }

        $copy = app(ArchivePdfReader::class)->expand($original);
        $this->checkEnvelope($copy);
        // qpdf may retain orphaned object streams. Never expand the inspection copy again.
        $this->checkArchiveFeatures($copy);

        return new PdfParser(StreamReader::createByString($copy));
    }

    /** Reject prohibited features and indicate whether the object index needs expansion. */
    private function checkArchiveFeatures(string $bytes): bool
    {
        // Allow signature dictionaries and incremental signatures, never active content.
        $decoded = preg_replace_callback('/#([0-9a-fA-F]{2})/', static fn ($hex) => chr(hexdec($hex[1])), $bytes);
        $result = $decoded === null ? false : preg_match('~/(OpenAction|AA|JS|JavaScript|Launch|EmbeddedFiles?|FileAttachment|EF|RichMedia|XFA|SubmitForm|GoToR|GoToE|ImportData|Encrypt|Movie|Sound|Rendition|3D)\b~', $decoded, $match);
        if ($result === false) {
            $this->reject('Não foi possível verificar os recursos internos do PDF. Solicite o original ao emissor.');
        }
        if ($result === 1) {
            $feature = match ($match[1]) {
                'Encrypt' => $this->reject(self::ENCRYPTED),
                'JS', 'JavaScript' => 'código JavaScript',
                'EmbeddedFile', 'EmbeddedFiles', 'FileAttachment', 'EF' => 'arquivos incorporados',
                'OpenAction', 'AA' => 'ações automáticas',
                'XFA', 'SubmitForm', 'ImportData' => 'formulários interativos',
                'Launch', 'GoToR', 'GoToE' => 'ações de abertura de outros arquivos',
                default => 'conteúdo multimídia ou 3D',
            };
            $this->reject("O SEND identificou um recurso incompatível no PDF ({$feature}). Solicite ao emissor uma versão sem esse recurso.");
        }

        return preg_match('~/(?:ObjStm|XRefStm|XRef)\b~', $decoded) === 1;
    }

    private function reject(string $message = 'PDF inválido, protegido, assinado ou incompatível com o processamento.'): never
    {
        throw ValidationException::withMessages(['pdf' => $message]);
    }
}
