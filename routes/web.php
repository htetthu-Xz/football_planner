<?php

use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\StaffAccountController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

Route::get('/login', [AuthenticatedSessionController::class, 'create'])->middleware('guest:web')->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware(['guest:web', 'throttle:login'])->name('login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth:web')->name('logout');
Route::get('/', [\App\Http\Controllers\PublicHomeController::class, 'index'])->name('home');
Route::get('/match-center/feed', [\App\Http\Controllers\PublicHomeController::class, 'feed'])->middleware('throttle:60,1')->name('public.match-center.feed');
Route::post('/preferences', [PreferencesController::class, 'update'])->name('preferences.update');
Route::middleware('auth')->group(function () {
    Route::get('/password/initial', [PasswordController::class, 'initial'])->name('password.initial.edit');
    Route::put('/password/initial', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('password.initial.update');
    Route::get('/dashboard', [\App\Http\Controllers\FixtureController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [PasswordController::class, 'profile'])->name('profile.edit');
    Route::put('/profile/password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('profile.password');
    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::get('/committee-members', [StaffAccountController::class, 'index'])->name('committee-members.index');
        Route::post('/committee-members', [StaffAccountController::class, 'store'])->name('committee-members.store');
        Route::patch('/committee-members/{staff}', [StaffAccountController::class, 'update'])->whereNumber('staff')->name('committee-members.update');
        Route::patch('/committee-members/{staff}/status', [StaffAccountController::class, 'status'])->whereNumber('staff')->name('committee-members.status');
        Route::put('/committee-members/{staff}/password', [StaffAccountController::class, 'resetPassword'])->whereNumber('staff')->name('committee-members.password');
        Route::get('/staff', fn () => redirect()->route('committee-members.index'));
        Route::inertia('/settings', 'workspace/SystemSettings')->name('system.settings');
    });
    Route::prefix('committee')->middleware('role:committee')->group(function () {
        Route::get('/coaches', [StaffAccountController::class, 'index'])->name('coaches.index');
        Route::post('/coaches', [StaffAccountController::class, 'store'])->name('coaches.store');
        Route::patch('/coaches/{staff}', [StaffAccountController::class, 'update'])->whereNumber('staff')->name('coaches.update');
        Route::patch('/coaches/{staff}/status', [StaffAccountController::class, 'status'])->whereNumber('staff')->name('coaches.status');
        Route::put('/coaches/{staff}/password', [StaffAccountController::class, 'resetPassword'])->whereNumber('staff')->name('coaches.password');
    });
});

require __DIR__.'/stage2.php';
require __DIR__.'/stage3.php';
require __DIR__.'/stage4.php';
require __DIR__.'/stage5.php';
require __DIR__.'/stage7.php';
require __DIR__.'/stage8.php';
require __DIR__.'/stage9.php';

Route::fallback(fn () => abort(404));
