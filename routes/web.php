<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\Finance\BankController;
use App\Http\Controllers\Finance\BankTransferController;
use App\Http\Controllers\Finance\ReportController;
use App\Http\Controllers\Invoice\AcceptPaymentController;
use App\Http\Controllers\Invoice\FormatTransactionController;
use App\Http\Controllers\Invoice\InvoiceController;
use App\Http\Controllers\Invoice\InvoiceLookupController;
use App\Http\Controllers\Invoice\InvoicePaymentController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\Purchase\PurchaseController;
use App\Http\Controllers\Purchase\PurchaseLookupController;
use App\Http\Controllers\Purchase\PurchasePaymentController;
use App\Http\Controllers\Purchase\PurchasePrintController;
use App\Http\Middleware\EnsureUserHasBankAccess;
use App\Http\Middleware\EnsureUserHasExpenseAccess;
use App\Http\Middleware\EnsureUserHasInvoiceAccess;
use App\Http\Middleware\EnsureUserHasPurchaseAccess;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Keuangan 
    Route::middleware(EnsureUserHasBankAccess::class)->group(function () {
        Route::get('/bank', [BankController::class, 'index'])->name('bank');
        Route::get('/bank-transfer', [BankTransferController::class, 'index'])->name('bank-transfer');
        Route::get('/report-admin', [ReportController::class, 'index'])->name('report.admin');
        Route::get('/income-statement', [ReportController::class, 'incomeStatement'])->name('report.income-statement');
    });
    // Penjualan
    Route::middleware(EnsureUserHasInvoiceAccess::class)->group(function () {
        Route::get('/invoice', [InvoiceController::class, 'index'])->name('invoice');

        Route::get('/invoice/new', [InvoiceController::class, 'create'])->name('invoice.new');
        Route::get('/invoice/accept-payment', [AcceptPaymentController::class, 'create'])->name('invoice.accept-payment');
        Route::post('/invoice/accept-payment', [AcceptPaymentController::class, 'store'])->name('invoice.accept-payment.store');
        Route::get('/edit-invoice', [InvoiceController::class, 'create'])->name('invoice.edit');
        Route::post('/invoice', [InvoiceController::class, 'store'])->name('invoice.store');

        Route::get('/invoice/lookup/buyers', [InvoiceLookupController::class, 'buyers'])->name('invoice.lookup.buyers');
        Route::get('/invoice/lookup/products', [InvoiceLookupController::class, 'products'])->name('invoice.lookup.products');

        Route::get('/invoice/{order_id}/print', [InvoiceController::class, 'print'])
            ->where('order_id', '.*')->name('invoice.print');
        Route::get('/invoice/{order_id}/delivery-note', [InvoiceController::class, 'deliveryNote'])
            ->where('order_id', '.*')->name('invoice.delivery-note');
        Route::get('/invoice/{order_id}', [InvoiceController::class, 'show'])
            ->where('order_id', '.*')->name('invoice.show');
        Route::delete('/invoice/{order_id}', [InvoiceController::class, 'destroy'])
            ->where('order_id', '.*')->name('invoice.destroy');
        Route::delete('/invoice-payments/{payment}', [InvoicePaymentController::class, 'destroy'])->name('invoice.payment.destroy');


        Route::post('/format-transactions', [FormatTransactionController::class, 'store'])->name('format-transactions.store');
        Route::delete('/format-transactions/{formatTransaction}', [FormatTransactionController::class, 'destroy'])->name('format-transactions.destroy');

        Route::get('/pos', [PosController::class, 'index'])->name('pos');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
        Route::get('/pos/print-thermal', [PosController::class, 'printThermal'])->name('pos.print');
    });

    Route::middleware(EnsureUserHasPurchaseAccess::class)->group(
        function () {
            Route::get('/purchase', [PurchaseController::class, 'index'])->name('purchase');
            Route::get('/purchase/new', [PurchaseController::class, 'create'])->name('purchase.new');
            Route::post('/purchase', [PurchaseController::class, 'store'])->name('purchase.store');

            Route::get('/purchase/make-payment', [PurchasePaymentController::class, 'create'])->name('purchase.make-payment');
            Route::post('/purchase/make-payment', [PurchasePaymentController::class, 'store'])->name('purchase.make-payment.store');

            Route::get('/purchase/lookup/suppliers', [PurchaseLookupController::class, 'suppliers'])->name('purchase.lookup.suppliers');
            Route::get('/purchase/lookup/products', [PurchaseLookupController::class, 'products'])->name('purchase.lookup.products');

            Route::get('/purchase/{order_id}/edit', [PurchaseController::class, 'edit'])
                ->where('order_id', '.*')->name('purchase.edit');
            Route::put('/purchase/{order_id}', [PurchaseController::class, 'update'])
                ->where('order_id', '.*')->name('purchase.update');
            Route::delete('/purchase/{order_id}', [PurchaseController::class, 'destroy'])
                ->where('order_id', '.*')->name('purchase.destroy');

            Route::get('/purchase/{order_id}/print', [PurchasePrintController::class, 'print'])
                ->where('order_id', '.*')->name('purchase.print');
            Route::get('/purchase/{order_id}/delivery-note', [PurchasePrintController::class, 'deliveryNote'])
                ->where('order_id', '.*')->name('purchase.delivery-note');
            Route::post('/purchase/{order_id}/email', [PurchasePrintController::class, 'sendEmail'])
                ->where('order_id', '.*')->name('purchase.email');

            Route::get('/purchase/{order_id}', [PurchaseController::class, 'show'])
                ->where('order_id', '.*')->name('purchase.show');
        }
    );



    Route::middleware(EnsureUserHasExpenseAccess::class)->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses');
        Route::get('/expenses/new', [ExpenseController::class, 'create'])->name('expenses.new');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('/expenses/{order_id}', [ExpenseController::class, 'show'])
            ->where('order_id', '.*')->name('expenses.show');
        Route::delete('/expenses/{order_id}', [ExpenseController::class, 'destroy'])
            ->where('order_id', '.*')->name('expenses.destroy');
    });
});