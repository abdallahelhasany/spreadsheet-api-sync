<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConflictController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FakeApiRecordController;
use App\Http\Controllers\SyncProfileController;
use App\Http\Controllers\SyncRunController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::resource('profiles', SyncProfileController::class);
    Route::post('/profiles/{profile}/run', [SyncProfileController::class, 'runNow'])->name('profiles.run');
    Route::post('/profiles/{profile}/sheet', [SyncProfileController::class, 'uploadSheet'])->name('profiles.sheet.upload');
    Route::get('/profiles/{profile}/sheet/download', [SyncProfileController::class, 'downloadSheet'])->name('profiles.sheet.download');

    Route::get('/runs/{run}', [SyncRunController::class, 'show'])->name('runs.show');

    Route::get('/conflicts/{conflict}', [ConflictController::class, 'show'])->name('conflicts.show');
    Route::post('/conflicts/{conflict}/resolve', [ConflictController::class, 'resolve'])->name('conflicts.resolve');

    Route::post('/profiles/{profile}/fake-api', [FakeApiRecordController::class, 'store'])->name('fake-api.store');
    Route::put('/profiles/{profile}/fake-api/{key}', [FakeApiRecordController::class, 'update'])->name('fake-api.update');
    Route::delete('/profiles/{profile}/fake-api/{key}', [FakeApiRecordController::class, 'destroy'])->name('fake-api.destroy');
});
