<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AiAnalysisController;

Route::get('/', [AiAnalysisController::class, 'index'])->name('analysis.index');
Route::post('/analyze', [AiAnalysisController::class, 'analyze'])->name('analysis.store');