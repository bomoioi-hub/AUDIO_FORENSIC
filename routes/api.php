<?php

use App\Http\Controllers\Api as A;
use Illuminate\Support\Facades\Route;

Route::post('/registrations', [A\PublicController::class, 'register'])->middleware('throttle:register');
Route::post('/status', [A\PublicController::class, 'status'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum', 'staff'])->controller(A\StaffController::class)->group(function () {
    Route::get('/me', 'me');
    Route::get('/health', 'health');
    Route::get('/cases', 'cases');
    Route::get('/cases/{case}', 'case');
    Route::get('/evidences/{evidence}', 'evidence');
    Route::get('/evidences/{evidence}/transcription', 'transcription');
    Route::get('/evidences/{evidence}/analysis/{module}', 'analysis');
    Route::get('/evidences/{evidence}/custody', 'custody');
    Route::post('/evidences/{evidence}/verify-hash', 'verify');
    Route::post('/evidences/{evidence}/analyze', 'analyze');
    Route::get('/jobs/{job}', 'job');
});
