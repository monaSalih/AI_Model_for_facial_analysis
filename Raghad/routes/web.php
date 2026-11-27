<?php

use App\Http\Controllers\InterviewRecordingsController;
use Illuminate\Support\Facades\Route;


Route::get('/', [InterviewRecordingsController::class, 'index'])->name('recordings.index');
Route::get('/recordings/create', [InterviewRecordingsController::class, 'create'])->name('recordings.create');
Route::post('/recordings', [InterviewRecordingsController::class, 'store'])->name('recordings.store');

Route::post('/recordings/{recording}/analyze', [InterviewRecordingsController::class, 'analyze'])->name('recordings.analyze');
Route::get('/recordings/{recording}/reports', [InterviewRecordingsController::class, 'reports'])->name('recordings.reports');