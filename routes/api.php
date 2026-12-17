<?php

use App\Http\Controllers\RunController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/pair', [RunController::class, 'pair'])->middleware('throttle:10,1');
    Route::post('/runs/claim', [RunController::class, 'claim']);
    Route::post('/runs/{run}/result', [RunController::class, 'receive'])->whereNumber('run');
});
