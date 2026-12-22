<?php

use App\Http\Controllers\DeviceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\ReaderAppController;
use App\Http\Middleware\EnsureDeviceToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:30,1,device', EnsureDeviceToken::class])
    ->prefix('r1/{token}')
    ->group(function () {
        Route::get('/', [DeviceController::class, 'show'])->name('r1.show');
        Route::get('/arrivals', [DeviceController::class, 'arrivals'])->name('r1.arrivals');
    });

Route::get('/', HomeController::class)->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1,login')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::view('/admin', 'admin')->name('admin');
    Route::view('/admin/reminders', 'reminders')->name('reminders');
    Route::view('/admin/emails', 'emails')->name('emails');
    Route::view('/admin/weeks', 'school-weeks')->name('weeks');
    Route::view('/admin/school', 'school')->name('school');
    Route::view('/admin/buses', 'bus-stops')->name('buses');
    Route::view('/admin/trains', 'trains')->name('trains');
    Route::view('/admin/reader', 'reader')->name('reader');
    Route::view('/admin/reader/layout', 'reader-layout')->name('reader.layout');
    Route::view('/admin/reader/setup', 'reader-setup')->name('reader.setup');
    Route::view('/admin/preview', 'reader-preview')->name('reader.preview');
    Route::get('/admin/reader/app', ReaderAppController::class)->name('reader.app');
    Route::view('/admin/r1', 'r1-settings')->name('r1');
    Route::view('/admin/r1/preview', 'r1-preview')->name('r1.preview');
    Route::get('/admin/r1/arrivals/{at?}', [DeviceController::class, 'preview'])->name('r1.preview.arrivals');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
