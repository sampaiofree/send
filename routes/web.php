<?php

use App\Http\Controllers\AdministratorAccessController;
use App\Http\Controllers\PrivateFileController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app');

Route::get('/administrator-access', [AdministratorAccessController::class, 'show'])->name('administrator-access.show');
Route::post('/administrator-access', [AdministratorAccessController::class, 'claim'])->middleware('throttle:10,1')->name('administrator-access.claim');

Route::middleware(['auth:web', 'tenant.context'])->prefix('private-files/{tenant}')->group(function () {
    Route::post('/upload/{purpose}', [PrivateFileController::class, 'upload'])->name('private-files.upload')->middleware('throttle:20,1');
    Route::get('/{identifier}', [PrivateFileController::class, 'download'])->whereUuid('identifier')->name('private-files.download');
});

Route::get('/demo-verification/{token}', function (string $token) {
    abort_unless(app()->environment(['local', 'testing']) && in_array($token, config('documents.demo_tokens'), true), 404);

    return response('<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Demonstração técnica</title><main style="font:16px Arial;max-width:600px;margin:60px auto;padding:20px"><h1>Documento de demonstração</h1><p>Sem validade técnica. Este QR Code pertence a uma prova de infraestrutura com dados fictícios.</p></main></html>')
        ->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
})->whereUuid('token')->middleware('throttle:30,1');
