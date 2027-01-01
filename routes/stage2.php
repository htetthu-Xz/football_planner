<?php

use App\Http\Controllers\PublicTeamController;
use App\Http\Controllers\StageTwoController as S2;
use Illuminate\Support\Facades\Route;

Route::get('/teams', [PublicTeamController::class, 'index'])->name('public.teams');
Route::get('/teams/{team}', [PublicTeamController::class, 'show'])->whereNumber('team')->name('public.team');
Route::get('/matches/{fixture}', [PublicTeamController::class, 'match'])->whereNumber('fixture')->name('public.match');
Route::get('/matches/{fixture}/feed', [PublicTeamController::class, 'matchFeed'])->whereNumber('fixture')->middleware('throttle:60,1')->name('public.match.feed');
Route::get('/teams/rosters', [S2::class, 'publicRosters'])->name('public.rosters');
Route::get('/teams/rosters/{squad}', [S2::class, 'publicRoster'])->whereNumber('squad')->name('public.roster');
Route::middleware(['auth', 'role:committee'])->prefix('committee')->group(function () {
    Route::get('/seasons', [S2::class, 'seasons']);
    Route::post('/seasons', [S2::class, 'saveSeason']);
    Route::get('/seasons/{season}', [S2::class, 'season'])->whereNumber('season');
    Route::delete('/seasons/{season}', [S2::class, 'deleteSeason'])->whereNumber('season');
    Route::post('/seasons/{season}/archive', [S2::class, 'archiveSeason'])->whereNumber('season');
    Route::patch('/seasons/{season}', [S2::class, 'saveSeason'])->whereNumber('season');
    Route::get('/teams', [S2::class, 'teams']);
    Route::post('/teams', [S2::class, 'saveTeam']);
    Route::get('/teams/{team}', [S2::class, 'team'])->whereNumber('team');
    Route::patch('/teams/{team}', [S2::class, 'saveTeam'])->whereNumber('team');
    Route::post('/teams/{team}/captain', [S2::class, 'captain'])->whereNumber('team');
    Route::post('/teams/{team}/register', [S2::class, 'registerFromTeam'])->whereNumber('team');
    Route::post('/teams/{team}/coach', [S2::class, 'coach'])->whereNumber('team');
    Route::post('/teams/{team}/revoke', [S2::class, 'revoke'])->whereNumber('team');
    Route::get('/competitions', [S2::class, 'competitions']);
    Route::post('/competitions', [S2::class, 'saveCompetition']);
    Route::get('/competitions/{competition}', [S2::class, 'competition'])->whereNumber('competition');
    Route::get('/competitions/{competition}/entries', [S2::class, 'competition'])->whereNumber('competition')->name('competition.entries');
    Route::get('/competitions/{competition}/rosters/{squad}', [S2::class, 'reviewScoped'])->whereNumber(['competition', 'squad']);
    Route::get('/competitions/{competition}/rosters/{squad}/accounts', [S2::class, 'accountsScoped'])->whereNumber(['competition', 'squad']);
    Route::post('/competitions/{competition}/rosters/{squad}/decision', [S2::class, 'decideScoped'])->whereNumber(['competition', 'squad']);
    Route::post('/competitions/{competition}/rosters/{squad}/accounts', [S2::class, 'batchAccountsScoped'])->whereNumber(['competition', 'squad']);
    Route::post('/competitions/{competition}/rosters/{squad}/publish', [S2::class, 'publishScoped'])->whereNumber(['competition', 'squad']);
    Route::patch('/competitions/{competition}', [S2::class, 'saveCompetition'])->whereNumber('competition');
    Route::post('/competitions/{competition}/register', [S2::class, 'register'])->whereNumber('competition');
    Route::get('/rosters', [S2::class, 'rosters']);
    Route::get('/rosters/{squad}', [S2::class, 'review'])->whereNumber('squad');
    Route::post('/rosters/{squad}/decision', [S2::class, 'decide'])->whereNumber('squad');
    Route::post('/rosters/{squad}/publish', [S2::class, 'publish'])->whereNumber('squad');
    Route::get('/players', [S2::class, 'accounts']);
    Route::post('/rosters/{squad}/accounts', [S2::class, 'batchAccounts'])->whereNumber('squad');
    Route::post('/players/{player}/status', [S2::class, 'playerStatus'])->whereNumber('player');
    Route::post('/players/{player}/password', [S2::class, 'playerReset'])->whereNumber('player');
});
Route::middleware(['auth', 'role:player,coach'])->get('/my/teams', [S2::class, 'myTeams']);
Route::middleware(['auth', 'role:player'])->group(function () {
    Route::get('/my/rosters', [S2::class, 'myRosters']);
    Route::get('/my/rosters/{squad}', [S2::class, 'myRoster'])->whereNumber('squad');
    Route::post('/my/rosters/{squad}', [S2::class, 'saveRoster'])->whereNumber('squad');
});
