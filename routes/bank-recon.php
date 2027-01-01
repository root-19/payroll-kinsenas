<?php

use App\Http\Controllers\BankRecon\BankReceiptController;
use App\Http\Controllers\BankRecon\BankStatementController;
use App\Http\Controllers\BankRecon\BankTransactionController;
use App\Http\Middleware\EnsureBankReconTables;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureCompanyOwner::class, EnsureBankReconTables::class])->prefix('bank-recon')->name('bank-recon.')->group(function () {
    Route::get('transactions', [BankTransactionController::class, 'index'])->name('index');
    Route::patch('transactions/{bankTransaction}', [BankTransactionController::class, 'update'])->whereNumber('bankTransaction')->name('transactions.update');
    Route::get('transactions/{bankTransaction}/history', [BankTransactionController::class, 'history'])->whereNumber('bankTransaction')->middleware('throttle:120,1,bank-history')->name('transactions.history');

    Route::post('receipts/check', [BankReceiptController::class, 'check'])->middleware('throttle:240,1,bank-receipts-check')->name('receipts.check');
    Route::post('receipts/mark', [BankReceiptController::class, 'mark'])->middleware('throttle:60,1,bank-receipts-mark')->name('receipts.mark');
    Route::post('transactions/{bankTransaction}/receipts', [BankReceiptController::class, 'store'])->whereNumber('bankTransaction')->middleware('throttle:120,1,bank-receipts-store')->name('receipts.store');
    Route::get('receipts/{bankReceipt}', [BankReceiptController::class, 'show'])->whereNumber('bankReceipt')->name('receipts.show');
    Route::delete('receipts/{bankReceipt}', [BankReceiptController::class, 'destroy'])->whereNumber('bankReceipt')->name('receipts.destroy');

    Route::get('statements', [BankStatementController::class, 'index'])->name('statements.index');
    Route::post('statements', [BankStatementController::class, 'store'])->middleware('throttle:20,1,bank-statements-store')->name('statements.store');
    Route::post('statements/import', [BankStatementController::class, 'import'])->name('statements.import');
    Route::delete('statements/upload', [BankStatementController::class, 'cancel'])->name('statements.cancel');
    Route::delete('statements/{bankStatement}', [BankStatementController::class, 'destroy'])->whereNumber('bankStatement')->name('statements.destroy');
});
