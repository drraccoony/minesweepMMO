<?php

namespace App\Http\Middleware;

use App\Models\GameBoard;
use App\Models\RoomBan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotKickedFromRoom
{
    /**
     * Block gameplay actions from a player the room owner has kicked.
     * No-op outside a private room (route has no {room} slug).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $playerId = session('player_id');
        $room = $request->route('room');

        if ($playerId && $room) {
            $boardId = GameBoard::where('slug', $room)->value('id');

            if ($boardId && RoomBan::where('board_id', $boardId)->where('player_id', $playerId)->exists()) {
                return response()->json(['ok' => false, 'reason' => 'kicked'], 403);
            }
        }

        return $next($request);
    }
}
