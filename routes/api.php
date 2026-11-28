<?php

use App\Http\Controllers\Api\V1\ApiIndexController;
use App\Http\Controllers\Api\V1\DiagnosticsController;
use App\Http\Controllers\Api\V1\DnsController;
use App\Http\Controllers\Api\V1\WhoisController;
use Illuminate\Support\Facades\Route;

Route::get('v1', ApiIndexController::class);

Route::prefix('v1/whois')->group(function (): void {
    Route::post('bulk', [WhoisController::class, 'bulk'])
        ->middleware('throttle:whois-bulk');

    Route::get('{domain}', [WhoisController::class, 'single'])
        ->middleware('throttle:whois')
        ->where('domain', '[^/]+(?:\.[^/]+)*');
});

Route::get('v1/dns/{domain}', [DnsController::class, 'show'])
    ->middleware('throttle:dns')
    ->where('domain', '[^/]+(?:\.[^/]+)*');

Route::prefix('v1')->where(['domain' => '[^/]+(?:\.[^/]+)*'])->group(function (): void {
    Route::middleware('throttle:diagnostics')->group(function (): void {
        Route::get('ssl/{domain}', [DiagnosticsController::class, 'ssl']);
        Route::get('http/{domain}', [DiagnosticsController::class, 'http']);
        Route::get('hosting/{domain}', [DiagnosticsController::class, 'hosting']);
        Route::get('email/{domain}', [DiagnosticsController::class, 'email']);
    });

    Route::get('lookalikes/{domain}', [DiagnosticsController::class, 'lookalikes'])
        ->middleware('throttle:lookalikes');
});
