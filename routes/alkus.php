<?php

use App\Http\Controllers\Alkus\FrontendController;
use App\Http\Controllers\Alkus\InvoiceController;
use App\Http\Controllers\Alkus\SessionController;
use App\Http\Controllers\Alkus\AiController;
use App\Http\Controllers\Alkus\UserDirectoryController;
use App\Http\Middleware\AlkusAccess;
use Illuminate\Support\Facades\Route;

Route::middleware('alkus')->prefix('api')->name('api.')->group(function () {
    Route::get('session', [SessionController::class, 'show'])->name('session');
    Route::post('login', [SessionController::class, 'store'])->name('login');
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
    Route::middleware(AlkusAccess::class)->group(function () {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices');
        Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
        Route::get('invoices/{key}', [InvoiceController::class, 'show'])
            ->where('key', '[A-Za-z0-9]{1,20}')->name('invoices.show');
        Route::get('users', UserDirectoryController::class)->name('users');
        Route::get('users/export', [UserDirectoryController::class, 'export'])->name('users.export');
        Route::post('ai/chat', [AiController::class, 'chat'])->name('ai.chat');
        Route::post('ai/extract', [AiController::class, 'extract'])->name('ai.extract');
    });
});

Route::get('/', FrontendController::class)->name('home');
Route::get('login', FrontendController::class)->name('login');
Route::get('{section}', FrontendController::class)
    ->whereIn('section', ['obrada', 'chat', 'korisnici'])->name('section');
Route::get('fakture/{key}', FrontendController::class)
    ->where('key', '[A-Za-z0-9]{1,20}')->name('invoice');
