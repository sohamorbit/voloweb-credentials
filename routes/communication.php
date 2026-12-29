<?php

use App\Http\Controllers\Communication;
use App\Http\Controllers\MailSettings;
use Illuminate\Support\Facades\Route;

Route::get('/', [Communication::class, 'overview']);
Route::get('editor.js', [Communication::class, 'script']);
Route::get('compose/{id?}', [Communication::class, 'compose']);
Route::post('compose/{id?}', [Communication::class, 'save'])->middleware('throttle:25,1');
Route::get('history', [Communication::class, 'history']);
Route::get('messages/{id}', [Communication::class, 'read']);
Route::post('messages/{id}/{action}', [Communication::class, 'change'])->whereIn('action', ['cancel', 'retry', 'Delivered', 'Bounced'])->middleware('throttle:12,1');
Route::get('workflows', [Communication::class, 'flows']);
Route::post('workflows', [Communication::class, 'step'])->middleware('throttle:10,1');
Route::middleware('can:manage-modules')->group(function () {
    Route::get('requests/{id?}', [Communication::class, 'requests']);
    Route::post('requests/{id?}', [Communication::class, 'requestSave'])->middleware('throttle:20,1');
    Route::get('settings/{tab?}', [MailSettings::class, 'show']);
    Route::post('settings/{tab}', [MailSettings::class, 'save'])->middleware('throttle:30,1');
    Route::post('account/{key}/{action}', [MailSettings::class, 'check'])->middleware('throttle:8,1');
});
