<?php

use App\Http\Controllers\AdministratorAccessController;
use App\Http\Controllers\CertificateDraftPreviewController;
use App\Http\Controllers\PortalActivationController;
use App\Http\Controllers\PortalCertificateController;
use App\Http\Controllers\PortalSessionController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\PublicCertificateVerificationController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::redirect('/', '/app');

Route::get('/administrator-access', [AdministratorAccessController::class, 'show'])->name('administrator-access.show');
Route::post('/administrator-access', [AdministratorAccessController::class, 'claim'])->middleware('throttle:10,1')->name('administrator-access.claim');

Route::middleware(['auth:web', 'tenant.context'])->prefix('private-files/{tenant}')->group(function () {
    Route::post('/upload/{purpose}', [PrivateFileController::class, 'upload'])->name('private-files.upload')->middleware('throttle:20,1');
    Route::get('/{identifier}', [PrivateFileController::class, 'download'])->whereUuid('identifier')->name('private-files.download');
});

Route::get('/certificate-drafts/{tenant}/{certificate}/preview', CertificateDraftPreviewController::class)
    ->whereNumber('certificate')->middleware(['auth:web', 'tenant.context', 'throttle:10,1'])->name('certificates.draft-preview');

Route::get('/certificate-verification/{token}', PublicCertificateVerificationController::class)
    ->name('certificates.public-verification')->middleware('throttle:certificate-verification')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);

Route::prefix('portal/{tenant}')->name('portal.')->group(function () {
    Route::get('/login', [PortalSessionController::class, 'show'])->name('login');
    Route::post('/login', [PortalSessionController::class, 'login'])->name('authenticate')->middleware('throttle:10,1,portal-login:');
    Route::post('/logout', [PortalSessionController::class, 'logout'])->name('logout');
    Route::get('/activate', [PortalActivationController::class, 'show'])->name('activation');
    Route::post('/activate', [PortalActivationController::class, 'claim'])->name('claim')->middleware('throttle:10,1,portal-activation:');
    Route::get('/', [PortalCertificateController::class, 'index'])->name('certificates');
    Route::post('/select-customer', [PortalSessionController::class, 'choose'])->name('select-customer');
    Route::post('/switch-customer', [PortalCertificateController::class, 'switchCustomer'])->name('switch-customer');
    Route::get('/certificates/{revision}/download', [PortalCertificateController::class, 'download'])->whereNumber('revision')->middleware('throttle:30,1,portal-download:')->name('download');
});

Route::get('/demo-verification/{token}', function (string $token) {
    abort_unless(app()->environment(['local', 'testing']) && in_array($token, config('documents.demo_tokens'), true), 404);

    return response('<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Demonstração técnica</title><main style="font:16px Arial;max-width:600px;margin:60px auto;padding:20px"><h1>Documento de demonstração</h1><p>Sem validade técnica. Este QR Code pertence a uma prova de infraestrutura com dados fictícios.</p></main></html>')
        ->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
})->whereUuid('token')->middleware('throttle:30,1');
