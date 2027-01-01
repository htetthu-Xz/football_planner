<?php

use App\Http\Controllers\TrainingController as T;
use Illuminate\Support\Facades\Route;

Route::prefix('my/training')->middleware(['auth', 'role:player,coach'])->group(function () {
    Route::get('/', [T::class, 'index']);
    Route::post('/', [T::class, 'create']);
    Route::get('/{session}', [T::class, 'show'])->whereNumber('session');
    Route::put('/{session}', [T::class, 'update'])->whereNumber('session');
    Route::get('/{session}/qr', [T::class, 'qr'])->whereNumber('session')->middleware('throttle:60,1');
    Route::get('/{session}/scan', [T::class, 'show'])->whereNumber('session')->name('training.scan')->middleware('role:player');
    Route::post('/{session}/check', [T::class, 'check'])->whereNumber('session')->middleware(['role:player', 'throttle:30,1']);
    Route::post('/{session}/{action}', [T::class, 'act'])->whereNumber('session')->whereIn('action', ['cancel', 'delegate', 'revoke', 'open', 'close', 'manual', 'review', 'finalize', 'correct']);
});
Route::prefix('committee/teams/{team}/training')->whereNumber('team')->middleware(['auth', 'role:committee'])->group(function () {
    Route::get('/', [T::class, 'index']);
    Route::get('/{session}', [T::class, 'committeeShow'])->whereNumber('session');
});

Route::post('/my/training-notices/{notice}/read', [T::class, 'readNotice'])->whereNumber('notice')->middleware(['auth', 'role:player,coach']);
