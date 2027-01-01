<?php

use App\Http\Controllers\BankRecon\BankStatementController;
use App\Http\Controllers\BankRecon\BankTransactionController;
use App\Http\Middleware\EnsureBankReconTables;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureCompanyOwner::class, EnsureBankReconTables::class])->prefix('bank-recon')->name('bank-recon.')->group(function () {
    Route::get('transactions', [BankTransactionController::class, 'index'])->name('index');
    Route::patch('transactions/{bankTransaction}', [BankTransactionController::class, 'update'])->whereNumber('bankTransaction')->name('transactions.update');
    Route::get('transactions/{bankTransaction}/history', [BankTransactionController::class, 'history'])->whereNumber('bankTransaction')->middleware('throttle:120,1')->name('transactions.history');

    Route::get('statements', [BankStatementController::class, 'index'])->name('statements.index');
    Route::post('statements', [BankStatementController::class, 'store'])->middleware('throttle:20,1')->name('statements.store');
    Route::post('statements/import', [BankStatementController::class, 'import'])->name('statements.import');
    Route::delete('statements/upload', [BankStatementController::class, 'cancel'])->name('statements.cancel');
    Route::delete('statements/{bankStatement}', [BankStatementController::class, 'destroy'])->whereNumber('bankStatement')->name('statements.destroy');
});
