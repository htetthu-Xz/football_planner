<?php

use App\Http\Controllers\MatchResultController as R;
use Illuminate\Support\Facades\Route;

Route::prefix('committee/competitions/{competition}/results')->whereNumber('competition')->middleware(['auth', 'role:committee'])->group(function () {
    Route::get('/', [R::class, 'index']);
    Route::post('/resolve', [R::class, 'resolve']);
    Route::post('/complete', [R::class, 'complete']);
    Route::get('/{fixture}', [R::class, 'show'])->whereNumber('fixture');
    Route::post('/{fixture}/preview', [R::class, 'preview'])->whereNumber('fixture');
    Route::post('/{fixture}/{action}', [R::class, 'act'])->whereNumber('fixture')->whereIn('action', ['start', 'direct', 'score', 'end', 'draft', 'finalize', 'correct']);
});
Route::get('/competitions/{competition}/results-data', [R::class, 'publicResults'])->whereNumber('competition');
