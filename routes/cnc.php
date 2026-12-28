<?php

use App\Http\Controllers\Cnc\CncApiController;
use App\Http\Controllers\Cnc\CncAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/cnc')->group(function () {

    Route::middleware('cnc.auth')->group(function () {
        Route::post('/auth/logout', [\App\Http\Controllers\AuthenticationController::class, 'logout']);
        Route::post('/auth/password', [\App\Http\Controllers\AuthenticationController::class, 'changePassword'])
            ->middleware('throttle:6,1');
        Route::get('/auth/me', [CncAuthController::class, 'me']);

        // Customers
        Route::get('/customers', [CncApiController::class, 'customers']);
        Route::post('/customers', [CncApiController::class, 'storeCustomer']);
        Route::put('/customers/{id}', [CncApiController::class, 'updateCustomer']);
        Route::delete('/customers/{id}', [CncApiController::class, 'deleteCustomer']);

        // Materials
        Route::get('/materials', [CncApiController::class, 'materials']);
        Route::post('/materials', [CncApiController::class, 'storeMaterial']);
        Route::put('/materials/{id}', [CncApiController::class, 'updateMaterial']);

        // Machines
        Route::get('/machines', [CncApiController::class, 'machines']);
        Route::post('/machines', [CncApiController::class, 'storeMachine']);
        Route::put('/machines/{id}', [CncApiController::class, 'updateMachine']);

        // Surface Protections
        Route::get('/surface-protections', [CncApiController::class, 'surfaceProtections']);
        Route::post('/surface-protections', [CncApiController::class, 'storeSurfaceProtection']);
        Route::put('/surface-protections/{id}', [CncApiController::class, 'updateSurfaceProtection']);
        Route::delete('/surface-protections/{id}', [CncApiController::class, 'deleteSurfaceProtection']);

        // Heat Treatments
        Route::get('/heat-treatments', [CncApiController::class, 'heatTreatments']);
        Route::post('/heat-treatments', [CncApiController::class, 'storeHeatTreatment']);
        Route::put('/heat-treatments/{id}', [CncApiController::class, 'updateHeatTreatment']);
        Route::delete('/heat-treatments/{id}', [CncApiController::class, 'deleteHeatTreatment']);

        // Other Operations
        Route::get('/other-operations', [CncApiController::class, 'otherOperations']);
        Route::post('/other-operations', [CncApiController::class, 'storeOtherOperation']);
        Route::put('/other-operations/{id}', [CncApiController::class, 'updateOtherOperation']);
        Route::delete('/other-operations/{id}', [CncApiController::class, 'deleteOtherOperation']);

        Route::post('/position-drawings', [CncApiController::class, 'uploadDrawing'])->middleware('throttle:30,1');
        Route::get('/position-drawings/{name}', [CncApiController::class, 'showDrawing'])
            ->where('name', '[0-9a-f-]{36}\.[a-z]{3,4}');

        Route::get('/machining-operations', [CncApiController::class, 'machiningOperations']);
        Route::middleware('cnc.admin')->group(function () {
            Route::post('/machining-operations', [CncApiController::class, 'changeMachiningOperation']);
            Route::match(['put', 'delete'], '/machining-operations/{id}', [CncApiController::class, 'changeMachiningOperation'])
                ->whereUuid('id');
        });

        // Positions
        Route::get('/positions', [CncApiController::class, 'positions']);
        Route::post('/positions', [CncApiController::class, 'storePosition']);
        Route::get('/positions/by-code', [CncApiController::class, 'findPositionByCode']);
        Route::get('/positions/{id}', [CncApiController::class, 'showPosition']);
        Route::put('/positions/{id}', [CncApiController::class, 'updatePosition']);
        Route::delete('/positions/{id}', [CncApiController::class, 'deletePosition']);

        // Quotes
        Route::get('/quotes', [CncApiController::class, 'quotes']);
        Route::post('/quotes', [CncApiController::class, 'storeQuote']);
        Route::get('/quotes/{id}', [CncApiController::class, 'showQuote']);
        Route::put('/quotes/{id}', [CncApiController::class, 'updateQuote']);
        Route::delete('/quotes/{id}', [CncApiController::class, 'deleteQuote']);
        Route::post('/quotes/{id}/contact-history', [CncApiController::class, 'addContactHistory']);

        // Settings
        Route::get('/settings', [CncApiController::class, 'settings']);
        Route::put('/settings', [CncApiController::class, 'updateSettings']);
        Route::get('/settings/{key}', [CncApiController::class, 'getSetting']);
        Route::put('/settings/{key}', [CncApiController::class, 'putSetting']);

        // Activity Logs
        Route::get('/activity-logs', [CncApiController::class, 'activityLogs']);

        // Quote Drafts
        Route::get('/drafts', [CncApiController::class, 'quoteDrafts']);
        Route::get('/drafts/{draftId}', [CncApiController::class, 'showQuoteDraft']);
        Route::post('/drafts', [CncApiController::class, 'saveQuoteDraft']);
        Route::delete('/drafts/{draftId}', [CncApiController::class, 'deleteQuoteDraft']);

        // Users (admin only)
        Route::middleware('cnc.admin')->group(function () {
            Route::get('/users', [CncApiController::class, 'users']);
            Route::post('/users', [CncApiController::class, 'storeUser']);
            Route::put('/users/{id}', [CncApiController::class, 'updateUser']);
            Route::post('/users/{id}/link', [CncApiController::class, 'linkUser']);
        });
    });
});
