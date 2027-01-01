<?php

use App\Http\Controllers\CompetitionDrawController as S3;
use App\Http\Controllers\PublicCompetitionController;
use Illuminate\Support\Facades\Route;

Route::get('/competitions', [PublicCompetitionController::class, 'index']);
Route::get('/competitions/{competition}', [PublicCompetitionController::class, 'detail'])->whereNumber('competition');
Route::get('/competitions/{competition}/feed', [PublicCompetitionController::class, 'detailFeed'])->whereNumber('competition')->middleware('throttle:60,1');
Route::get('/matches', [PublicCompetitionController::class, 'matches']);
Route::get('/matches/feed', [PublicCompetitionController::class, 'matchesFeed'])->middleware('throttle:60,1');
Route::get('/competitions/{competition}/draw', [S3::class, 'publicShow'])->whereNumber('competition');
Route::prefix('committee')->middleware(['auth', 'role:committee'])->group(function () {
    Route::get('/competitions/{competition}/builder', [S3::class, 'show'])->whereNumber('competition');
    Route::post('/competitions/{competition}/builder/publish', [S3::class, 'publish'])->whereNumber('competition');
    Route::post('/competitions/{competition}/builder/draw', [S3::class, 'run'])->whereNumber('competition');
});
