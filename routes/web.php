<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\ReaderAppController;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\KeepPrivate;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:30,1,device', EnsureDeviceToken::class])
    ->prefix('r1/{token}')
    ->group(function () {
        Route::get('/', [DeviceController::class, 'show'])->name('r1.show');
        Route::get('/arrivals', [DeviceController::class, 'arrivals'])->name('r1.arrivals');
    });

Route::view('/', 'home')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware([KeepPrivate::class, 'throttle:20,1,join'])->group(function () {
    Route::get('/join/{token}', [JoinController::class, 'create'])->name('join');
    Route::post('/join/{token}', [JoinController::class, 'store'])->name('join.store');
});

Route::middleware([KeepPrivate::class, 'auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'mine'])->name('dashboard');
    Route::post('/dashboard/theme', [DashboardController::class, 'theme'])->name('dashboard.theme');
    Route::get('/d/{link}', [DashboardController::class, 'show'])->name('dashboard.show');
    Route::view('/setup', 'setup')->name('setup');
    Route::view('/admin/people', 'people')->name('people');
    Route::view('/admin', 'admin')->name('admin');
    Route::view('/admin/reminders', 'reminders')->name('reminders');
    Route::view('/admin/emails', 'emails')->name('emails');
    Route::view('/admin/weeks', 'school-weeks')->name('weeks');
    Route::view('/admin/school', 'school')->name('school');
    Route::view('/admin/buses', 'bus-stops')->name('buses');
    Route::view('/admin/trains', 'trains')->name('trains');
    Route::view('/admin/day', 'day')->name('day');
    Route::view('/admin/devices', 'devices')->name('devices');
    // The timeline was here before it had a page of its own.
    Route::redirect('/admin/reader', '/admin/reader/layout')->name('reader');
    Route::view('/admin/reader/layout', 'reader-layout')->name('reader.layout');
    Route::view('/admin/reader/setup', 'reader-setup')->name('reader.setup');
    Route::view('/admin/preview', 'reader-preview')->name('reader.preview');
    Route::get('/admin/reader/app', ReaderAppController::class)->name('reader.app');
    Route::view('/admin/r1', 'r1-settings')->name('r1');
    Route::view('/admin/r1/preview', 'r1-preview')->name('r1.preview');
    Route::get('/admin/r1/arrivals/{at?}', [DeviceController::class, 'preview'])->name('r1.preview.arrivals');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
