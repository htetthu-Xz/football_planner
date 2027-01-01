<?php

use App\Http\Controllers\FixtureController as F;
use Illuminate\Support\Facades\Route;

Route::prefix('committee')->middleware(['auth', 'role:committee'])->group(function () {
    Route::get('/fixtures', [F::class, 'index']);
    Route::get('/competitions/{competition}/fixtures', [F::class, 'index'])->whereNumber('competition');
    Route::get('/competitions/{competition}/fixtures/{fixture}', [F::class, 'showScoped'])->whereNumber(['competition', 'fixture']);
    Route::post('/competitions/{competition}/fixtures/{fixture}/public-lineups', [F::class, 'publicLineups'])->whereNumber(['competition', 'fixture']);
    Route::get('/competitions/{competition}/fixtures/{fixture}/edit', [F::class, 'showScoped'])->whereNumber(['competition', 'fixture'])->name('competition.fixtures.edit');
    Route::put('/competitions/{competition}/fixtures/{fixture}', [F::class, 'saveScoped'])->whereNumber(['competition', 'fixture']);
    Route::post('/competitions/{competition}/fixtures/prepare', [F::class, 'prepare'])->whereNumber('competition');
    Route::post('/competitions/{competition}/fixtures/publish', [F::class, 'publish'])->whereNumber('competition');
    Route::get('/fixtures/{fixture}', [F::class, 'show'])->whereNumber('fixture');
    Route::get('/fixtures/{fixture}/edit', [F::class, 'show'])->whereNumber('fixture')->name('fixtures.edit');
    Route::put('/fixtures/{fixture}', [F::class, 'save'])->whereNumber('fixture');
});
Route::prefix('my')->middleware(['auth', 'role:player,coach'])->group(function () {
    Route::get('/matches', [F::class, 'my']);
    Route::get('/matches/{fixture}', [F::class, 'show'])->whereNumber('fixture');
    Route::put('/matches/{fixture}/lineups/{squad}', [F::class, 'lineup'])->whereNumber(['fixture', 'squad']);
    Route::post('/match-notices/{notice}/read', [F::class, 'readNotice'])->whereNumber('notice');
});
