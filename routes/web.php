<?php

use App\Http\Controllers\GameController;
use Illuminate\Support\Facades\Route;

Route::get('/', [GameController::class, 'index']);
Route::get('/game/state', [GameController::class, 'state']);
Route::post('/game/reveal/{x}/{y}', [GameController::class, 'reveal'])->whereNumber(['x', 'y']);
Route::post('/game/flag/{x}/{y}', [GameController::class, 'flag'])->whereNumber(['x', 'y']);
Route::post('/game/reset', [GameController::class, 'reset']);
