<?php

use App\Http\Controllers\Payroll\PayrollAdjustmentController;
use App\Http\Controllers\Payroll\PayrollLoanController;
use App\Http\Controllers\Payroll\PayrollPayItemController;
use App\Http\Controllers\Payroll\PayrollRunController;
use App\Http\Controllers\Payroll\PayrollSettingController;
use App\Http\Controllers\Payroll\PayslipController;
use App\Http\Middleware\EnsureCompanyOwner;
use App\Http\Middleware\EnsurePayrollTables;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureCompanyOwner::class, EnsurePayrollTables::class])->prefix('payroll')->name('payroll.')->group(function () {
    Route::prefix('runs')->name('runs.')->whereNumber(['payrollRun', 'payrollItem', 'payrollAdjustment'])->group(function () {
        Route::get('/', [PayrollRunController::class, 'index'])->name('index');
        Route::get('create', [PayrollRunController::class, 'create'])->name('create');
        Route::post('/', [PayrollRunController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('{payrollRun}', [PayrollRunController::class, 'show'])->name('show');
        Route::patch('{payrollRun}', [PayrollRunController::class, 'update'])->middleware('throttle:60,1')->name('update');
        Route::delete('{payrollRun}', [PayrollRunController::class, 'destroy'])->name('destroy');
        Route::post('{payrollRun}/submit', [PayrollRunController::class, 'submit'])->name('submit');
        Route::post('{payrollRun}/send-back', [PayrollRunController::class, 'sendBack'])->name('send-back');
        Route::post('{payrollRun}/approve', [PayrollRunController::class, 'approve'])->name('approve');
        Route::post('{payrollRun}/pay', [PayrollRunController::class, 'pay'])->name('pay');
        Route::post('{payrollRun}/reopen', [PayrollRunController::class, 'reopen'])->name('reopen');
        Route::get('{payrollRun}/employees/{payrollItem}', [PayrollRunController::class, 'item'])->name('item');
        Route::get('{payrollRun}/employees/{payrollItem}/pdf', PayslipController::class)->middleware('throttle:60,1')->name('payslip');
        Route::post('{payrollRun}/employees/{payrollItem}/adjustments', [PayrollAdjustmentController::class, 'store'])->name('adjustments.store');
        Route::delete('{payrollRun}/adjustments/{payrollAdjustment}', [PayrollAdjustmentController::class, 'destroy'])->name('adjustments.destroy');
    });

    Route::prefix('loans')->name('loans.')->whereNumber('payrollLoan')->group(function () {
        Route::get('/', [PayrollLoanController::class, 'index'])->name('index');
        Route::post('/', [PayrollLoanController::class, 'store'])->name('store');
        Route::get('{payrollLoan}', [PayrollLoanController::class, 'show'])->name('show');
        Route::patch('{payrollLoan}', [PayrollLoanController::class, 'update'])->name('update');
        Route::delete('{payrollLoan}', [PayrollLoanController::class, 'destroy'])->name('destroy');
        Route::post('{payrollLoan}/payments', [PayrollLoanController::class, 'payment'])->name('payment');
    });

    Route::prefix('pay-items')->name('pay-items.')->whereNumber('payrollPayItem')->group(function () {
        Route::get('/', [PayrollPayItemController::class, 'index'])->name('index');
        Route::post('/', [PayrollPayItemController::class, 'store'])->name('store');
        Route::patch('{payrollPayItem}', [PayrollPayItemController::class, 'update'])->name('update');
        Route::delete('{payrollPayItem}', [PayrollPayItemController::class, 'destroy'])->name('destroy');
    });

    Route::get('settings', [PayrollSettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [PayrollSettingController::class, 'update'])->name('settings.update');
    Route::put('settings/employees/{employee}', [PayrollSettingController::class, 'employee'])->whereNumber('employee')->name('settings.employee');
});
