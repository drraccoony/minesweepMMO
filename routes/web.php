<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\PlayerController;
use Illuminate\Support\Facades\Route;

Route::get('/', [GameController::class, 'index']);
Route::get('/game/state', [GameController::class, 'state']);
Route::post('/game/reveal/{x}/{y}', [GameController::class, 'reveal'])->whereNumber(['x', 'y']);
Route::post('/game/flag/{x}/{y}', [GameController::class, 'flag'])->whereNumber(['x', 'y']);
Route::post('/game/chord/{x}/{y}', [GameController::class, 'chord'])->whereNumber(['x', 'y']);
Route::post('/game/reset', [GameController::class, 'reset']);
Route::post('/game/cursor', [GameController::class, 'cursor']);
Route::get('/game/players', [GameController::class, 'players']);

Route::post('/player/join',            [PlayerController::class, 'join']);
Route::post('/player/rejoin',          [PlayerController::class, 'rejoin']);
Route::post('/player/color',           [PlayerController::class, 'changeColor']);
Route::post('/player/forgot-password', [PlayerController::class, 'forgotPassword']);

Route::get('/admin',                 [AdminController::class, 'index'])->name('admin');
Route::post('/admin/login',          [AdminController::class, 'login'])->name('admin.login');
Route::post('/admin/logout',         [AdminController::class, 'logout'])->name('admin.logout');
Route::post('/admin/new-game',       [AdminController::class, 'newGame'])->name('admin.new-game');
Route::post('/admin/reset-password', [AdminController::class, 'resetPassword'])->name('admin.reset-password');
Route::post('/admin/toggle-chording',[AdminController::class, 'toggleChording'])->name('admin.toggle-chording');
