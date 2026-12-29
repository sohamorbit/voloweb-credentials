<?php

use App\Http\Controllers\Hr;
use App\Http\Controllers\HrDirectory;
use App\Http\Controllers\HrTeam;
use App\Http\Controllers\OfferAdmin;
use Illuminate\Support\Facades\Route;

Route::post('offers/enable', [OfferAdmin::class, 'install'])->middleware('can:manage-modules');
Route::get('offers/{id}', [OfferAdmin::class, 'review']);
Route::post('offers/{id}/replace', [OfferAdmin::class, 'replace'])->whereNumber('id')->middleware('throttle:15,1');
Route::get('offers/{id}/signed', [OfferAdmin::class, 'finalCopy']);
Route::post('offers/{id}/{action}', [OfferAdmin::class, 'change'])->whereIn('action', ['edit', 'approve', 'cancel', 'invite', 'retry'])->middleware('throttle:15,1');

Route::get('/', [HrDirectory::class, 'index']);
Route::post('team/enable', [HrTeam::class, 'install'])->middleware('can:manage-modules');
Route::get('team/new', [HrTeam::class, 'show']);
Route::get('team/{id}', [HrTeam::class, 'show'])->whereNumber('id');
Route::get('team/{id}/photo', [HrTeam::class, 'photo'])->whereNumber('id');
Route::post('team/{id?}', [HrTeam::class, 'save'])->whereNumber('id')->middleware('throttle:20,1,hr-profile');
Route::post('people/{id?}', [Hr::class, 'save']);
Route::get('people/{id}/{tab?}', [Hr::class, 'profile'])->whereIn('tab', ['profile', 'documents', 'attendance', 'tasks', 'reviews', 'lifecycle', 'credentials']);
Route::post('{id}/entry/{kind}', [Hr::class, 'entry'])->whereIn('kind', ['attendance', 'tasks', 'reviews', 'onboarding', 'offboarding']);
Route::post('{id}/tasks/{entry}', [Hr::class, 'task'])->whereNumber('entry');
Route::post('{id}/letter/{kind}', [Hr::class, 'letter'])->whereIn('kind', ['Offer', 'Experience'])->middleware('throttle:15,1');
Route::post('{id}/evidence', [Hr::class, 'evidence'])->middleware('throttle:20,1');
Route::post('{id}/compare', [Hr::class, 'compare'])->middleware('throttle:20,1');
Route::get('{id}/document/{doc}', [Hr::class, 'download'])->whereNumber('doc');
Route::post('{id}/draft', [Hr::class, 'draft'])->middleware('can:prepare');
