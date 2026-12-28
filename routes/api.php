<?php

use App\Http\Controllers\InboundEmailController;
use App\Http\Controllers\PostmarkInboundController;
use App\Http\Controllers\ReaderController;
use App\Http\Middleware\EnsureReaderToken;
use Illuminate\Support\Facades\Route;

Route::get('/reader/screen', ReaderController::class)
    ->middleware(['throttle:30,1,reader', EnsureReaderToken::class])
    ->name('reader.screen');

Route::post('/inbound/school-email', InboundEmailController::class)
    ->name('inbound.school-email');

Route::post('/inbound/postmark', PostmarkInboundController::class)
    ->name('inbound.postmark');
