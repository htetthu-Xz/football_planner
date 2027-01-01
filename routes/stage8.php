<?php

use App\Http\Controllers\AnnouncementController as A;
use App\Http\Controllers\NoticeController as N;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:committee,coach,player'])->group(function () {
    Route::get('/announcements', [A::class, 'index']);
    Route::get('/announcements/create', [A::class, 'composer']);
    Route::post('/announcements/preview', [A::class, 'preview']);
    Route::post('/announcements', [A::class, 'save']);
    Route::get('/announcements/{id}', [A::class, 'detail'])->whereNumber('id');
    Route::get('/announcements/{id}/edit', [A::class, 'composer'])->whereNumber('id');
    Route::post('/announcements/{id}/preview', [A::class, 'preview'])->whereNumber('id');
    Route::put('/announcements/{id}', [A::class, 'save'])->whereNumber('id');
    Route::post('/announcements/{id}/close', [A::class, 'close'])->whereNumber('id');
});
Route::middleware('auth')->group(function () {
    Route::get('/notifications', [N::class, 'index']);
    Route::get('/notifications/feed', [N::class, 'feed'])->middleware('throttle:120,1');
    Route::post('/notifications/read-all', [N::class, 'markAll']);
    Route::post('/notifications/{notice}/open', [N::class, 'open'])->whereNumber('notice');
});
Route::get('/news', [\App\Http\Controllers\PublicNewsController::class, 'index']);
Route::get('/news/{id}', [\App\Http\Controllers\PublicNewsController::class, 'detail'])->whereNumber('id');
