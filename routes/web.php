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
