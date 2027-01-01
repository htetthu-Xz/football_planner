<?php

use App\Http\Controllers\RecordsController as R;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:committee'])->prefix('committee')->group(function () {
    Route::get('/competitions/{competition}/records', [R::class, 'competition'])->whereNumber('competition');
    Route::post('/competitions/{competition}/awards', [R::class, 'saveCompetitionAward'])->whereNumber('competition');
    Route::put('/competitions/{competition}/awards/{award}', [R::class, 'saveCompetitionAward'])->whereNumber(['competition', 'award']);
    Route::post('/competitions/{competition}/awards/{award}/{action}', [R::class, 'competitionAwardAction'])->whereNumber(['competition', 'award'])->whereIn('action', ['publish', 'discard', 'withdraw']);
    Route::get('/seasons/{season}/records', [R::class, 'season'])->whereNumber('season');
    Route::get('/seasons/{season}/awards', [R::class, 'season'])->whereNumber('season');
    Route::post('/seasons/{season}/awards', [R::class, 'saveSeasonAward'])->whereNumber('season');
    Route::put('/seasons/{season}/awards/{award}', [R::class, 'saveSeasonAward'])->whereNumber(['season', 'award']);
    Route::post('/seasons/{season}/awards/{award}/{action}', [R::class, 'seasonAwardAction'])->whereNumber(['season', 'award'])->whereIn('action', ['publish', 'discard', 'withdraw']);
});
Route::get('/history', [\App\Http\Controllers\PublicHistoryController::class, 'index']);
Route::get('/history/competitions/{competition}', [\App\Http\Controllers\PublicHistoryController::class, 'detail'])->whereNumber('competition');
