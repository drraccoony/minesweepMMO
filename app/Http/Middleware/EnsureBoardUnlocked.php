<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureBoardUnlocked
{
    /**
     * Block gameplay actions while an admin-set announcement has the board locked.
     * Private rooms are exempt — the lock only applies to the public board.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->route('room')) {
            return $next($request);
        }

        $announcement = Cache::get('minesweeper:announcement');

        if ($announcement && ($announcement['lock_board'] ?? false)) {
            $targetAt = Carbon::parse($announcement['target_at']);

            if (now()->lt($targetAt)) {
                return response()->json([
                    'ok' => false,
                    'reason' => 'board_locked',
                    'unlock_at' => $targetAt->toIso8601String(),
                ], 403);
            }
        }

        return $next($request);
    }
}
