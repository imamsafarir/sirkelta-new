<?php

use Illuminate\Support\Facades\Route;
use Modules\Solution\Http\Controllers\SolutionController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('solutions', SolutionController::class)->names('solution');
});
