<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DrowsinessController;

Route::get('/drowsiness', [DrowsinessController::class, 'index'])->name('drowsiness.index');
Route::post('/drowsiness/start', [DrowsinessController::class, 'startDetection'])->name('drowsiness.start');
Route::post('/drowsiness/stop', [DrowsinessController::class, 'stopDetection'])->name('drowsiness.stop');
Route::get('/drowsiness/status', [DrowsinessController::class, 'getStatus'])->name('drowsiness.status');