<?php

use App\Http\Controllers\AdministratorAccessController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app');

Route::get('/administrator-access', [AdministratorAccessController::class, 'show'])->name('administrator-access.show');
Route::post('/administrator-access', [AdministratorAccessController::class, 'claim'])->middleware('throttle:10,1')->name('administrator-access.claim');
