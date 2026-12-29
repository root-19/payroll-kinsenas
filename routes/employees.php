<?php

use App\Http\Controllers\Employees\EmployeeController;
use App\Http\Controllers\Employees\EmployeeExportController;
use App\Http\Controllers\Employees\EmployeeImportController;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureCompanyOwner::class])->prefix('employees')->name('employees.')->group(function () {
    Route::get('export', EmployeeExportController::class)->middleware('throttle:20,1')->name('export');

    Route::get('import', [EmployeeImportController::class, 'show'])->name('import.show');
    Route::post('import', [EmployeeImportController::class, 'store'])->middleware('throttle:20,1')->name('import.store');
    Route::post('import/confirm', [EmployeeImportController::class, 'confirm'])->name('import.confirm');
    Route::delete('import', [EmployeeImportController::class, 'destroy'])->name('import.destroy');
    Route::get('import/template', [EmployeeImportController::class, 'template'])->name('import.template');

    Route::put('work-days', [EmployeeController::class, 'updateWorkDays'])->name('work-days.update');

    Route::get('/', [EmployeeController::class, 'index'])->name('index');
    Route::get('create', [EmployeeController::class, 'create'])->name('create');
    Route::post('/', [EmployeeController::class, 'store'])->name('store');

    Route::whereNumber('employee')->group(function () {
        Route::get('{employee}', [EmployeeController::class, 'show'])->name('show');
        Route::get('{employee}/edit', [EmployeeController::class, 'edit'])->name('edit');
        // POST, because browsers cannot upload the photo with PUT.
        Route::post('{employee}', [EmployeeController::class, 'update'])->name('update');
        Route::patch('{employee}/status', [EmployeeController::class, 'updateStatus'])->name('status.update');
        Route::delete('{employee}', [EmployeeController::class, 'destroy'])->name('destroy');
        Route::get('{employee}/numbers', [EmployeeController::class, 'numbers'])->middleware('throttle:60,1')->name('numbers');
        Route::get('{employee}/photo', [EmployeeController::class, 'photo'])->name('photo');
    });
});
