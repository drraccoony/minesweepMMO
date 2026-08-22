<?php

namespace App\Http\Middleware;

use App\Models\Player;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotBanned
{
    /**
     * Block gameplay actions from a banned player's session.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $playerId = session('player_id');

        if ($playerId && Player::where('id', $playerId)->where('is_banned', true)->exists()) {
            session()->forget('player_id');

            return response()->json(['ok' => false, 'reason' => 'banned'], 403);
        }

        return $next($request);
    }
}
