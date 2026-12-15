<?php

use App\Http\Controllers\Alkus\InvoiceController;
use App\Http\Controllers\Alkus\InvoiceScanController;
use App\Http\Controllers\Alkus\SessionController;
use App\Http\Controllers\Alkus\AiController;
use App\Http\Controllers\Alkus\ProfileController;
use App\Http\Controllers\Alkus\UserDirectoryController;
use App\Http\Controllers\Alkus\WarehouseController;
use App\Http\Controllers\ExportPaymentDocumentController;
use App\Http\Middleware\AlkusAccess;
use Illuminate\Support\Facades\Route;

Route::middleware('alkus')->prefix('api')->name('api.')->group(function () {
    Route::get('session', [SessionController::class, 'show'])->name('session');
    Route::post('login', [SessionController::class, 'store'])->name('login');
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
    Route::middleware(AlkusAccess::class)->group(function () {
        Route::get('profile', [ProfileController::class, 'show'])->name('profile');
        Route::get('profile/database', [ProfileController::class, 'database'])->name('profile.database');
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices');
        Route::get('warehouse', WarehouseController::class)->name('warehouse');
        Route::get('warehouse/article-code-preview', [WarehouseController::class, 'articleCodePreview'])->name('warehouse.article-code-preview');
        Route::post('warehouse', [WarehouseController::class, 'store'])->name('warehouse.store');
        Route::get('warehouse/history', [WarehouseController::class, 'history'])->name('warehouse.history');
        Route::get('warehouse/export', [WarehouseController::class, 'export'])->name('warehouse.export');
        Route::get('warehouse/recent', [WarehouseController::class, 'recent'])->name('warehouse.recent');
        Route::patch('warehouse/stock/{id}', [WarehouseController::class, 'adjust'])->whereNumber('id')->name('warehouse.adjust');
        Route::get('suppliers', [InvoiceController::class, 'suppliers'])->name('suppliers');
        Route::post('suppliers', [InvoiceController::class, 'storeSupplier'])->name('suppliers.store');
        Route::get('articles/search', [InvoiceScanController::class, 'searchArticles'])->name('articles.search');
        Route::post('articles/update', [InvoiceScanController::class, 'updateArticle'])->name('articles.update');
        Route::get('suppliers/export', [InvoiceController::class, 'exportSuppliers'])->name('suppliers.export');
        Route::post('suppliers/{supplierId}/optimization-request', [InvoiceController::class, 'requestSupplierOptimization'])
            ->where('supplierId', '[1-9][0-9]{0,9}')->name('suppliers.optimization.request');
        Route::post('suppliers/{supplierId}/code', [InvoiceController::class, 'updateSupplierCode'])
            ->where('supplierId', '[1-9][0-9]{0,9}')->name('suppliers.code');
        Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
        Route::get('invoices/{key}', [InvoiceController::class, 'show'])
            ->where('key', '[A-Za-z0-9]{1,20}')->name('invoices.show');
        Route::post('invoices/{key}/status', [InvoiceController::class, 'setStatus'])
            ->where('key', '[A-Za-z0-9]{1,20}')->name('invoices.status');
        Route::post('invoices/{key}/note', [InvoiceController::class, 'saveNote'])
            ->where('key', '[A-Za-z0-9]{1,20}')->name('invoices.note');
        Route::get('users', UserDirectoryController::class)->name('users');
        Route::get('users/export', [UserDirectoryController::class, 'export'])->name('users.export');
        Route::post('ai/chat', [AiController::class, 'chat'])->name('ai.chat');
        Route::get('ai/conversations', [AiController::class, 'conversations'])->name('ai.conversations');
        Route::get('ai/conversations/{conversationId}', [AiController::class, 'conversation'])->whereUuid('conversationId')->name('ai.conversation');
        Route::post('ai/extract', [AiController::class, 'extract'])->name('ai.extract');
        Route::get('scans', [InvoiceScanController::class, 'index'])->name('scans');
        Route::get('scans/monthly-usage', [InvoiceScanController::class, 'monthlyUsage'])->name('scans.monthly-usage');
        Route::get('scans/costs', [InvoiceScanController::class, 'costs'])->name('scans.costs');
        Route::get('scans/costs/{month}/invoice', [ExportPaymentDocumentController::class, 'alkusInvoice'])
            ->where('month', '[1-9][0-9]{3}-(?:0[1-9]|1[0-2])')->name('scans.costs.invoice');
        Route::get('scans/recent', [InvoiceScanController::class, 'recent'])->name('scans.recent');
        Route::get('scans/export', [InvoiceScanController::class, 'export'])->name('scans.export');
        Route::get('scans/{id}', [InvoiceScanController::class, 'show'])->whereNumber('id')->name('scans.show');
        Route::post('scans/{id}/note', [InvoiceScanController::class, 'saveNote'])->whereNumber('id')->name('scans.note');
        Route::post('scans/{id}/articles', [InvoiceScanController::class, 'articles'])->whereNumber('id')->name('scans.articles');
        Route::get('scans/{id}/transfer-preview', [InvoiceScanController::class, 'transferPreview'])->whereNumber('id')->name('scans.transfer-preview');
        Route::post('scans/{id}/transfer-expense', [InvoiceScanController::class, 'transferExpense'])->whereNumber('id')->name('scans.transfer-expense');
        Route::post('scans/{id}/calculate-amounts', [InvoiceScanController::class, 'calculateAmounts'])->whereNumber('id')->name('scans.calculate-amounts');
        Route::get('scans/{id}/source', [InvoiceScanController::class, 'source'])->whereNumber('id')->name('scans.source');
    });
});

require __DIR__ . '/alkus-frontend.php';
