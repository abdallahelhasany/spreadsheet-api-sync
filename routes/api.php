<?php

use App\Http\Controllers\Api\SandboxApiController;
use Illuminate\Support\Facades\Route;

// Demo REST target for the HTTP adapter: real HTTP round trips against the
// profile's fake store, authenticated by the profile's api_token in the URL.
Route::get('/sandbox/{token}/records', [SandboxApiController::class, 'index']);
Route::post('/sandbox/{token}/records', [SandboxApiController::class, 'store']);
Route::get('/sandbox/{token}/records/{key}', [SandboxApiController::class, 'show']);
Route::put('/sandbox/{token}/records/{key}', [SandboxApiController::class, 'update']);
Route::delete('/sandbox/{token}/records/{key}', [SandboxApiController::class, 'destroy']);
