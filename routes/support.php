<?php

use App\Support;
use App\SupportBot;
use App\SupportDesk;
use Illuminate\Support\Facades\Route;

// Customer service. The limits by address are wide, because a whole school shares one address; each chat has its own.
Route::middleware(['auth.session', 'throttle:6000,1,chat'])->prefix('chat')->group(function () {
    Route::get('/', [Support::class, 'page']);
    Route::get('/boot', [Support::class, 'boot']);
    Route::get('/older', [Support::class, 'older']);
    Route::get('/file/{id}', [Support::class, 'file'])->whereUuid('id');
    Route::post('/sync', [Support::class, 'sync']);
    Route::post('/send', [Support::class, 'send']);
    Route::post('/assist', [SupportBot::class, 'assist']);
    Route::post('/person', [SupportBot::class, 'person']);
    Route::post('/solved', [SupportBot::class, 'solved']);
    Route::post('/rate', [Support::class, 'rate']);
    Route::post('/leave', [Support::class, 'leave']);
});
Route::middleware(['auth', 'auth.session'])->prefix('support')->group(function () {
    Route::middleware('throttle:600,1,support-desk')->group(function () {
        Route::get('/', [SupportDesk::class, 'index']);
        Route::post('/sync', [SupportDesk::class, 'sync']);
        Route::get('/{id}/older', [SupportDesk::class, 'older'])->whereNumber('id');
        Route::post('/{id}/send', [SupportDesk::class, 'send'])->whereNumber('id');
        Route::post('/{id}/{action}', [SupportDesk::class, 'act'])->whereNumber('id')->whereIn('action', ['take', 'give', 'finish']);
    });
    Route::middleware('throttle:60,1,support-manage')->group(function () {
        Route::match(['get', 'post'], '/settings', [SupportDesk::class, 'settings']);
        Route::match(['get', 'post'], '/answers', [SupportBot::class, 'manage']);
        Route::match(['get', 'post'], '/team', [SupportDesk::class, 'team']);
        Route::get('/report', [App\Reports\SupportReport::class, 'page']);
    });
});
