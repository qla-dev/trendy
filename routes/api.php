<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MobileController;
use App\Http\Controllers\Api\OtaController;
use App\Http\Controllers\Api\SaraChatController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\WorkOrderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Public, signed Expo updates. A single download can exceed the API's 60 requests/minute.
Route::prefix('ota')->withoutMiddleware('api')->group(function () {
    Route::get('manifest', [OtaController::class, 'manifest'])->name('api.ota.manifest');
    Route::get('assets/{filename}', [OtaController::class, 'asset'])
        ->where('filename', '[A-Za-z0-9_-]{43}\.[a-z0-9]+')->name('api.ota.asset');
});

Route::middleware(['auth:sanctum', \App\Http\Middleware\RestrictSupplier::class])->get('/user', function (Request $request) {
    return $request->user();
});

/*
|--------------------------------------------------------------------------
| eNalog mobile app (token auth)
|--------------------------------------------------------------------------
| One Sanctum token layer for the Expo app: email/password + Google/Apple
| login, read-only data feeds (narudžbe / AI skenovi / nalozi) and Sara AI
| chat. These reuse existing services; the web app (auth:web) is untouched.
*/
Route::prefix('auth')->name('api.auth.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login');
    Route::post('google', [AuthController::class, 'google'])->middleware('throttle:10,1')->name('google');
    Route::post('apple', [AuthController::class, 'apple'])->middleware('throttle:10,1')->name('apple');

    Route::middleware(['auth:sanctum', \App\Http\Middleware\RestrictSupplier::class])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::patch('profile', [AuthController::class, 'updateProfile'])->name('profile');
        Route::post('sign-in-methods/{provider}', [AuthController::class, 'linkMethod'])->middleware('throttle:10,1')->name('link');
        Route::delete('sign-in-methods/{provider}', [AuthController::class, 'unlinkMethod'])->name('unlink');
    });
});

Route::middleware(['auth:sanctum', \App\Http\Middleware\RestrictSupplier::class])->group(function () {
    Route::get('mobile/orders', [MobileController::class, 'orders'])->name('api.mobile.orders');
    Route::get('mobile/ai-scans', [MobileController::class, 'aiScans'])->name('api.mobile.ai-scans');
    Route::get('mobile/work-orders', [MobileController::class, 'workOrders'])->name('api.mobile.work-orders');

    Route::post('sara/chat', [SaraChatController::class, 'chat'])->middleware('throttle:12,1')->name('api.sara.chat');
    Route::post('sara/reports', [SaraChatController::class, 'report'])->middleware('throttle:10,1')->name('api.sara.report');
    Route::get('sara/conversations', [SaraChatController::class, 'conversations'])->name('api.sara.conversations');
    Route::get('sara/conversations/{conversationId}', [SaraChatController::class, 'conversation'])
        ->whereUuid('conversationId')->name('api.sara.conversation');
});

if (app()->environment('local')) {
    Route::get('/__codex/orders/inspect', [OrderController::class, 'inspectMaintenance'])->middleware(['auth:sanctum', \App\Http\Middleware\RestrictSupplier::class])
        ->name('api.__codex.orders.inspect');
    Route::post('/__codex/orders/by-key-delete', [OrderController::class, 'destroyByKeyMaintenance'])->middleware(['auth:sanctum', \App\Http\Middleware\RestrictSupplier::class])
        ->name('api.__codex.orders.by-key-delete');
}

Route::middleware(['auth:sanctum', \App\Http\Middleware\RestrictSupplier::class])->group(function () {
    Route::post('/orders', [OrderController::class, 'store'])->name('api.orders.store');
    Route::delete('/orders', [OrderController::class, 'destroyLinkedOrder'])->name('api.orders.destroy');
    Route::get('/work-orders', [WorkOrderController::class, 'index'])->name('api.work-orders.index');
    Route::get('/work-orders/{id}', [WorkOrderController::class, 'show'])->name('api.work-orders.show');
    Route::get('/work-orders-calendar', [WorkOrderController::class, 'calendar'])->name('api.work-orders.calendar');
    Route::get('/work-orders-yearly-summary', [WorkOrderController::class, 'yearlySummary'])->name('api.work-orders.yearly-summary');
});
