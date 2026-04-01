<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Events\PlayerJoined;
use App\Events\PlayerColorChanged;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class PlayerController extends Controller
{
    /** Colors players may choose from. */
    private const ALLOWED_COLORS = [
        '#ef4444', // Red
        '#f97316', // Orange
        '#eab308', // Yellow
        '#22c55e', // Green
        '#14b8a6', // Teal
        '#3b82f6', // Blue
        '#8b5cf6', // Violet
        '#ec4899', // Pink
        '#f8fafc', // White
        '#94a3b8', // Silver
    ];

    /**
     * Register a new player and start their session.
     * Returns their generated 5-digit password (shown once).
     */
    public function join(Request $request): JsonResponse
    {
        $request->validate([
            'username' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[a-zA-Z0-9_\- ]+$/'],
            'color'    => ['required', 'string'],
            // 'color'    => ['required', 'string', 'in:' . implode(',', self::ALLOWED_COLORS)],
        ]);

        // Case-insensitive uniqueness check
        if (Player::whereRaw('LOWER(username) = LOWER(?)', [$request->username])->exists()) {
            return response()->json(['ok' => false, 'reason' => 'username_taken'], 422);
        }

        // Generate a zero-padded 5-digit password (e.g. "04271")
        $plain  = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $player = Player::create([
            'username' => $request->username,
            'password' => Hash::make($plain),
            'color'    => $request->color,
        ]);

        session(['player_id' => $player->id]);

        broadcast(new PlayerJoined($player->id, $player->username, $player->color));

        return response()->json([
            'ok'        => true,
            'player_id' => $player->id,
            'username'  => $player->username,
            'color'     => $player->color,
            'password'  => $plain,
        ]);
    }

    /**
     * Change the current player's colour. Rate-limited to once per 30 minutes.
     */
    public function changeColor(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (!$playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $request->validate([
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $cooldown = config('game.color_change_cooldown', 1800);
        $rateLimitKey = "minesweeper:color-change:{$playerId}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            return response()->json([
                'ok'          => false,
                'reason'      => 'rate_limited',
                'retry_after' => RateLimiter::availableIn($rateLimitKey),
            ]);
        }

        $player = Player::find($playerId);
        if (!$player) {
            return response()->json(['ok' => false, 'reason' => 'no_player'], 404);
        }

        $player->color = $request->color;
        $player->save();

        RateLimiter::hit($rateLimitKey, $cooldown);

        broadcast(new PlayerColorChanged($player->id, $player->username, $player->color));

        return response()->json(['ok' => true, 'color' => $player->color]);
    }

    /**
     * Authenticate a returning player and restore their session.
     */
    public function rejoin(Request $request): JsonResponse
    {
        $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string', 'size:5'],
        ]);

        $player = Player::whereRaw('LOWER(username) = LOWER(?)', [$request->username])->first();

        if (!$player || !Hash::check($request->password, $player->password)) {
            return response()->json(['ok' => false, 'reason' => 'invalid_credentials'], 401);
        }

        session(['player_id' => $player->id]);

        broadcast(new PlayerJoined($player->id, $player->username, $player->color));

        return response()->json([
            'ok'        => true,
            'player_id' => $player->id,
            'username'  => $player->username,
            'color'     => $player->color,
        ]);
    }
}
