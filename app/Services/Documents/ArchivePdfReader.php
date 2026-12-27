<?php

namespace App\Services\Documents;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

final class ArchivePdfReader
{
    private const MAX_EXPANDED_BYTES = 20 * 1024 * 1024;

    private const INVALID_INDEX = 'Não foi possível validar a estrutura do PDF com índice comprimido. Baixe o original novamente ou solicite outra via ao emissor.';

    /** The output is for inspection only. Returning it to storage would invalidate signatures. */
    public function expand(#[\SensitiveParameter] string $bytes): string
    {
        $input = null;
        try {
            $binary = config('documents.qpdf_path');
            if (! is_string($binary) || ! str_starts_with($binary, '/') || ! is_file($binary) || ! is_executable($binary)) {
                $this->unavailable('binary');
            }

            // qpdf needs seekable input. tmpfile is private and is removed on close.
            $input = tmpfile();
            if (! $input || fwrite($input, $bytes) !== strlen($bytes) || ! fflush($input)) {
                $this->unavailable('temporary_file');
            }
            $path = stream_get_meta_data($input)['uri'];
            $deadline = hrtime(true) / 1e9 + 10;
            $run = function (array $arguments, ?callable $read = null) use ($binary, $path, $deadline): int {
                $remaining = $deadline - hrtime(true) / 1e9;
                if ($remaining <= 0) {
                    $this->unavailable('timeout');
                }
                $process = new Process([$binary, '--suppress-recovery', $path, ...$arguments], timeout: $remaining);
                try {
                    return $process->disableOutput()->run($read);
                } finally {
                    $process->stop(0);
                }
            };

            // --is-encrypted returns 0 for encrypted and 2 for cleartext. A separate
            // strict check is necessary since a parse failure can also return 2.
            $status = $run(['--is-encrypted']);
            if ($status === 0) {
                throw ValidationException::withMessages(['pdf' => 'O PDF está criptografado. Solicite ao emissor um original sem proteção por senha ou restrições de leitura.']);
            }
            if ($status !== 2 || $run(['--check']) !== 0) {
                throw ValidationException::withMessages(['pdf' => self::INVALID_INDEX]);
            }

            $copy = '';
            $status = $run(['--object-streams=disable', '--preserve-unreferenced', '--stream-data=uncompress', '-'],
                function (string $type, string $chunk) use (&$copy) {
                    if ($type !== Process::OUT) {
                        return;
                    }
                    if (strlen($copy) + strlen($chunk) > self::MAX_EXPANDED_BYTES) {
                        throw ValidationException::withMessages(['pdf' => 'O PDF ultrapassa 20 MB após a descompressão para leitura. Solicite ao emissor um arquivo menor.']);
                    }
                    $copy .= $chunk;
                });
            if ($status !== 0 || $copy === '') {
                throw ValidationException::withMessages(['pdf' => self::INVALID_INDEX]);
            }

            return $copy;
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            $this->unavailable($error instanceof ProcessTimedOutException ? 'timeout' : $error::class);
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
        }
    }

    private function unavailable(string $reason): never
    {
        Log::error('archive_pdf.reader_unavailable', ['reason' => $reason]);
        throw ValidationException::withMessages(['pdf' => 'O leitor de PDFs com índice comprimido está indisponível. Tente novamente ou peça ao administrador para verificar o leitor no servidor.']);
    }
}
