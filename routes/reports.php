<?php

use App\Http\Controllers\Reports\ReportController;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureCompanyOwner::class])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::post('contributions/numbers', [ReportController::class, 'numbers'])->middleware('throttle:60,1')->name('numbers');

    Route::whereIn('report', array_keys(ReportController::REPORTS))->group(function () {
        Route::get('{report}', [ReportController::class, 'show'])->name('show');
        Route::get('{report}/export', [ReportController::class, 'export'])->middleware('throttle:20,1')->name('export');
    });
});
