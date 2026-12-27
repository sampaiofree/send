<?php

namespace App\Services\Files;

use Aws\CommandInterface;
use Aws\Middleware;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PrivateStorage
{
    public const DISKS = ['private', 's3', 'r2'];

    public static function bucketName(int $tenantId): string
    {
        return config('filesystems.r2.bucket_prefix').'-'.$tenantId;
    }

    public static function disk(string $disk, int $tenantId): Filesystem
    {
        throw_unless($tenantId > 0 && in_array($disk, self::DISKS, true), RuntimeException::class, 'Disco privado inválido.');

        if ($disk !== 'r2') {
            return Storage::disk($disk);
        }

        $account = config('filesystems.r2.account_id');
        $bucket = self::bucketName($tenantId);
        $options = config('filesystems.r2.client');
        if (! is_string($account) || ! preg_match('/^[a-f0-9]{32}$/D', $account)
            || ! preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D', $bucket)
            || ! is_string($options['key']) || ! trim($options['key'])
            || ! is_string($options['secret']) || ! trim($options['secret'])) {
            throw new RuntimeException('Configuração do armazenamento R2 inválida.');
        }

        // Build on demand so workers never reuse another tenant's bucket.
        $storage = Storage::build([
            'driver' => 's3',
            'region' => 'auto',
            'endpoint' => "https://{$account}.r2.cloudflarestorage.com",
            'bucket' => $bucket,
            'use_path_style_endpoint' => true,
            'request_checksum_calculation' => 'when_required',
            'visibility' => 'private',
            'throw' => false,
        ] + $options);

        // R2 uses bucket privacy. Flysystem sends an unsupported ACL even for private writes.
        $storage->getClient()->getHandlerList()->appendInit(Middleware::mapCommand(
            static function (CommandInterface $command): CommandInterface {
                unset($command['ACL']);

                return $command;
            }
        ));

        return $storage;
    }
}
