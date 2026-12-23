<?php

use App\Http\Controllers\ActingModeController;
use App\Http\Controllers\AdministratorAccessController;
use App\Http\Controllers\CertificateDraftPreviewController;
use App\Http\Controllers\CertificateQrController;
use App\Http\Controllers\EmployeeActivationController;
use App\Http\Controllers\PortalActivationController;
use App\Http\Controllers\PortalAssetController;
use App\Http\Controllers\PortalBatchController;
use App\Http\Controllers\PortalCertificateController;
use App\Http\Controllers\PortalPasswordController;
use App\Http\Controllers\PortalSessionController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\ProposalDocumentController;
use App\Http\Controllers\PublicCertificateVerificationController;
use App\Http\Controllers\SharedProposalController;
use App\Http\Controllers\WorkOrderPrintController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/p/{token}', SharedProposalController::class)
    ->name('proposals.shared')->middleware('throttle:shared-proposal')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);

Route::redirect('/', '/app');

Route::get('/administrator-access', [AdministratorAccessController::class, 'show'])->name('administrator-access.show');
Route::post('/app/{tenant}/acting-mode', ActingModeController::class)
    ->middleware(['auth:web', 'tenant.context'])->name('acting.switch');

Route::post('/administrator-access', [AdministratorAccessController::class, 'claim'])->middleware('throttle:10,1')->name('administrator-access.claim');

Route::middleware(['auth:web', 'tenant.context'])->prefix('private-files/{tenant}')->group(function () {
    Route::post('/upload/{purpose}', [PrivateFileController::class, 'upload'])->name('private-files.upload')->middleware('throttle:20,1');
    Route::get('/{identifier}', [PrivateFileController::class, 'download'])->whereUuid('identifier')->name('private-files.download');
});

Route::get('/work-orders/{tenant}/{case}/{revision}/print', WorkOrderPrintController::class)
    ->whereNumber(['case', 'revision'])->middleware(['auth:web', 'tenant.context'])->name('work-orders.print');

Route::get('/proposal-documents/{tenant}/{proposal}/{revision}', ProposalDocumentController::class)
    ->whereNumber(['proposal', 'revision'])->middleware(['auth:web', 'tenant.context', 'throttle:10,1'])->name('proposals.document');

Route::get('/certificate-drafts/{tenant}/{certificate}/preview', CertificateDraftPreviewController::class)
    ->whereNumber('certificate')->middleware(['auth:web', 'tenant.context', 'throttle:10,1'])->name('certificates.draft-preview');

Route::get('/certificate-drafts/{tenant}/{certificate}/qr', CertificateQrController::class)
    ->whereNumber('certificate')->middleware(['auth:web', 'tenant.context', 'throttle:30,1'])->name('certificates.draft-qr');

Route::get('/certificate-verification/{token}', PublicCertificateVerificationController::class)
    ->name('certificates.public-verification')->middleware('throttle:certificate-verification')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);

Route::get('/employee/{tenant}/activate', [EmployeeActivationController::class, 'show'])->name('employee.activation');
Route::post('/employee/{tenant}/activate', [EmployeeActivationController::class, 'claim'])->middleware('throttle:10,1,employee-activation:')->name('employee.claim');

Route::prefix('portal/{tenant}')->name('portal.')->group(function () {
    Route::get('/login', [PortalSessionController::class, 'show'])->name('login');
    Route::post('/login', [PortalSessionController::class, 'login'])->name('authenticate')->middleware('throttle:10,1,portal-login:');
    Route::post('/logout', [PortalSessionController::class, 'logout'])->name('logout');
    Route::get('/activate', [PortalActivationController::class, 'show'])->name('activation');
    Route::post('/activate', [PortalActivationController::class, 'claim'])->name('claim')->middleware('throttle:10,1,portal-activation:');
    Route::get('/', [PortalCertificateController::class, 'index'])->name('certificates');
    Route::post('/select-customer', [PortalSessionController::class, 'choose'])->name('select-customer');
    Route::post('/switch-customer', [PortalCertificateController::class, 'switchCustomer'])->name('switch-customer');
    Route::get('/certificates', [PortalCertificateController::class, 'index'])->name('documents');
    Route::get('/certificates/{revision}', [PortalCertificateController::class, 'detail'])->whereNumber('revision')->name('certificate-detail');
    Route::post('/downloads', [PortalBatchController::class, 'prepare'])->middleware('throttle:6,1,portal-batch:')->name('batch.prepare');
    Route::get('/downloads/{identifier}', [PortalBatchController::class, 'download'])->whereUuid('identifier')->middleware('throttle:30,1,portal-batch-download:')->name('batch.download');
    Route::post('/account/password', [PortalPasswordController::class, 'update'])->middleware('throttle:6,1,portal-password:')->name('account.password');
    Route::get('/account', [PortalCertificateController::class, 'account'])->name('account');
    Route::get('/assets', [PortalAssetController::class, 'index'])->name('assets');
    Route::get('/assets/{asset}', [PortalAssetController::class, 'show'])->whereNumber('asset')->name('asset-detail');
    Route::get('/certificates/{revision}/download', [PortalCertificateController::class, 'download'])->whereNumber('revision')->middleware('throttle:30,1,portal-download:')->name('download');
});

Route::get('/demo-verification/{token}', function (string $token) {
    abort_unless(app()->environment(['local', 'testing']) && in_array($token, config('documents.demo_tokens'), true), 404);

    return response('<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Demonstração técnica</title><main style="font:16px Arial;max-width:600px;margin:60px auto;padding:20px"><h1>Documento de demonstração</h1><p>Sem validade técnica. Este QR Code pertence a uma prova de infraestrutura com dados fictícios.</p></main></html>')
        ->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
})->whereUuid('token')->middleware('throttle:30,1');
