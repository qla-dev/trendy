<?php

use App\Http\Controllers\Alkus\FrontendController;
use Illuminate\Support\Facades\Route;

Route::get('/', FrontendController::class)->name('home');
Route::get('login', FrontendController::class)->name('login');
Route::get('{section}', FrontendController::class)
    ->whereIn('section', ['fakture', 'obrada', 'optimizacije', 'historija-skeniranja', 'chat', 'dobavljaci', 'korisnici', 'skladiste', 'profil'])
    ->name('section');
Route::get('fakture/{key}', FrontendController::class)
    ->where('key', '[A-Za-z0-9]{1,20}')->name('invoice');
