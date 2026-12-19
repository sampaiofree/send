<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('portal:expire-downloads', function () {
    $removed = 0;
    DB::table('portal_download_batches')->where('expires_at', '<=', now())->orderBy('id')->chunkById(100, function ($batches) use (&$removed) {
        foreach ($batches as $batch) {
            if (! in_array($batch->disk, ['private', 's3'], true) || ! Str::isUuid($batch->identifier)) {
                continue;
            }
            $storage = Storage::disk($batch->disk);
            $key = "tenants/{$batch->tenant_id}/{$batch->identifier}";
            if ($storage->delete($key)) {
                $removed += DB::table('portal_download_batches')->where('id', $batch->id)->where('expires_at', '<=', now())->delete();
            }
        }
    });
    Log::info('Portal ZIP expiry completed', ['removed' => $removed]);
    $this->info("Lotes temporários expirados removidos: {$removed}");
})->purpose('Remove expired private portal ZIP archives');

Schedule::command('portal:expire-downloads')->everyTenMinutes()->withoutOverlapping();
