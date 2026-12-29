<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

// Entries can only be read. There are no routes that change or delete them.
Route::middleware(['auth', EnsureCompanyOwner::class])->prefix('audit-logs')->name('audit-logs.')->group(function () {
    Route::get('/', [AuditLogController::class, 'index'])->name('index');
    Route::get('export', [AuditLogController::class, 'export'])->middleware('throttle:20,1')->name('export');
});
