<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BoardPreviewController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\SignageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [GameController::class, 'index']);
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/youwantthis', 'for-conventions')->name('for-conventions');
Route::get('/preview/{token}', [BoardPreviewController::class, 'show'])
    ->where('token', '[a-z0-9]+')
    ->name('board.preview');
Route::get('/board/{board}/leaderboard', [BoardController::class, 'leaderboard'])
    ->whereNumber('board')
    ->name('board.leaderboard');
Route::get('/signage', [SignageController::class, 'show'])->name('signage');
Route::get('/game/state', [GameController::class, 'state']);
Route::middleware('banned')->group(function () {
    Route::post('/game/reveal/{x}/{y}', [GameController::class, 'reveal'])->whereNumber(['x', 'y'])->middleware('board-lock');
    Route::post('/game/flag/{x}/{y}', [GameController::class, 'flag'])->whereNumber(['x', 'y'])->middleware('board-lock');
    Route::post('/game/chord/{x}/{y}', [GameController::class, 'chord'])->whereNumber(['x', 'y'])->middleware('board-lock');
    Route::post('/game/reset', [GameController::class, 'reset']);
    Route::post('/game/cursor', [GameController::class, 'cursor']);
    Route::post('/game/cursor/clear', [GameController::class, 'clearCursor']);
});
Route::get('/game/players', [GameController::class, 'players']);

Route::get('/player/{username}', [PlayerController::class, 'profile'])->name('player.profile');
Route::post('/player/join', [PlayerController::class, 'join']);
Route::post('/player/rejoin', [PlayerController::class, 'rejoin']);
Route::post('/player/color', [PlayerController::class, 'changeColor'])->middleware('banned');
Route::post('/player/username', [PlayerController::class, 'changeUsername'])->middleware('banned');
Route::post('/player/password', [PlayerController::class, 'changePassword'])->middleware('banned');
Route::post('/player/email', [PlayerController::class, 'changeEmail'])->middleware('banned');
Route::post('/player/gravatar-visibility', [PlayerController::class, 'updateGravatarVisibility'])->middleware('banned');
Route::post('/player/forgot-password', [PlayerController::class, 'forgotPassword']);
Route::post('/player/{username}/report', [PlayerController::class, 'report'])->name('player.report');

// ─── Private rooms ────────────────────────────────────────────────────────────
Route::post('/room', [GameController::class, 'createRoom'])->middleware('banned');
Route::get('/room/my-rooms', [GameController::class, 'myRooms']);
Route::prefix('room/{room}')
    ->where(['room' => '[a-z0-9]+'])
    ->group(function () {
        Route::get('/', [GameController::class, 'index'])->name('room.show');
        Route::get('/state', [GameController::class, 'state']);
        Route::middleware(['banned', 'room-kick-check'])->group(function () {
            Route::post('/reveal/{x}/{y}', [GameController::class, 'revealInRoom'])->whereNumber(['x', 'y'])->middleware('board-lock');
            Route::post('/flag/{x}/{y}', [GameController::class, 'flagInRoom'])->whereNumber(['x', 'y'])->middleware('board-lock');
            Route::post('/chord/{x}/{y}', [GameController::class, 'chordInRoom'])->whereNumber(['x', 'y'])->middleware('board-lock');
            Route::post('/cursor', [GameController::class, 'cursor']);
            Route::post('/cursor/clear', [GameController::class, 'clearCursor']);
            Route::post('/end', [GameController::class, 'endRoom']);
            Route::post('/delete', [GameController::class, 'deleteRoom']);
            Route::post('/regenerate', [GameController::class, 'regenerateRoom']);
            Route::post('/toggle-chording', [GameController::class, 'toggleRoomChording']);
            Route::post('/kick', [GameController::class, 'kickFromRoom']);
            Route::post('/rename', [GameController::class, 'renameRoom']);
        });
        Route::get('/players', [GameController::class, 'players']);
    });

Route::get('/admin', [AdminController::class, 'index'])->name('admin');
Route::post('/admin/login', [AdminController::class, 'login'])->name('admin.login');
Route::post('/admin/logout', [AdminController::class, 'logout'])->name('admin.logout');

Route::get('/admin/new-game', [AdminController::class, 'newGameForm'])->name('admin.new-game');
Route::post('/admin/new-game', [AdminController::class, 'newGame'])->name('admin.new-game.store');
Route::post('/admin/new-game/force-complete', [AdminController::class, 'forceCompleteBoard'])->name('admin.new-game.force-complete');

Route::get('/admin/settings', [AdminController::class, 'settings'])->name('admin.settings');
Route::post('/admin/toggle-chording', [AdminController::class, 'toggleChording'])->name('admin.toggle-chording');
Route::post('/admin/toggle-private-rooms', [AdminController::class, 'togglePrivateRooms'])->name('admin.toggle-private-rooms');

Route::get('/admin/announcements', [AdminController::class, 'announcementForm'])->name('admin.announcement');
Route::post('/admin/announcement', [AdminController::class, 'updateAnnouncement'])->name('admin.announcement.update');
Route::post('/admin/announcement/clear', [AdminController::class, 'clearAnnouncement'])->name('admin.announcement.clear');

Route::get('/admin/players', [AdminController::class, 'players'])->name('admin.players');
Route::post('/admin/reset-password', [AdminController::class, 'resetPassword'])->name('admin.reset-password');
Route::post('/admin/toggle-developer', [AdminController::class, 'toggleDeveloper'])->name('admin.toggle-developer');
Route::post('/admin/toggle-ban', [AdminController::class, 'toggleBan'])->name('admin.toggle-ban');
Route::post('/admin/delete-player', [AdminController::class, 'deletePlayer'])->name('admin.delete-player');

Route::get('/admin/previous-games', [AdminController::class, 'previousGames'])->name('admin.previous-games');
Route::post('/admin/previous-games/{game}/preview', [AdminController::class, 'createPreviewLink'])
    ->whereNumber('game')
    ->name('admin.previous-games.preview');

Route::get('/admin/private-games', [AdminController::class, 'privateGames'])->name('admin.private-games');
Route::post('/admin/private-games/{room}/delete', [AdminController::class, 'deleteRoom'])->name('admin.delete-room')
    ->where('room', '[a-z0-9]+');

Route::get('/admin/reverb-status', [AdminController::class, 'reverbStatus'])->name('admin.reverb-status');

Route::get('/admin/achievements', [AdminController::class, 'achievements'])->name('admin.achievements');
Route::post('/admin/achievements', [AdminController::class, 'storeAchievement'])->name('admin.achievements.store');
Route::post('/admin/achievements/{achievement}/update', [AdminController::class, 'updateAchievement'])->name('admin.achievements.update');
Route::post('/admin/achievements/{achievement}/delete', [AdminController::class, 'deleteAchievement'])->name('admin.achievements.delete');

Route::get('/admin/reports', [AdminController::class, 'reports'])->name('admin.reports');
Route::post('/admin/reports/{report}/dismiss', [AdminController::class, 'dismissReport'])->name('admin.reports.dismiss');
Route::post('/admin/reports/{report}/ban', [AdminController::class, 'banReportedPlayer'])->name('admin.reports.ban');
