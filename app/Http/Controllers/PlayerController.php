<?php

namespace App\Http\Controllers;

use App\Events\PlayerColorChanged;
use App\Events\PlayerJoined;
use App\Mail\EmailChangedMail;
use App\Mail\PasswordChangedMail;
use App\Mail\PlayerPasswordMail;
use App\Models\Achievement;
use App\Models\BoardScore;
use App\Models\Player;
use App\Models\Report;
use App\Rules\NotProfane;
use App\Rules\ValidTurnstile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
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
     * Public profile page for a player.
     */
    public function profile(string $username): View
    {
        $player = Player::whereRaw('LOWER(username) = LOWER(?)', [$username])->firstOrFail();

        $boardScores = $player->boardScores()
            ->with('board:id,width,height,mine_count,status,slug,created_at')
            ->orderByDesc('updated_at')
            ->get();

        // Private rooms carry a slug; the shared public board never does. A
        // deleted board (null relation) can only be an orphaned public-game
        // score, since deleting a room always deletes its scores with it.
        $partitioned = $boardScores->partition(fn ($bs) => $bs->board && $bs->board->slug !== null);
        $privateGameScores = $partitioned->get(0);
        $publicGameScores = $partitioned->get(1);

        $this->attachRanks($publicGameScores);

        $gamesPlayed = $player->games_played;
        $minesHit = $player->mines_hit;
        $bestScore = $player->best_score;
        $avgCells = $gamesPlayed > 0
            ? round(($player->lifetime_cells_cleared + $player->cells_cleared) / ($gamesPlayed + 1))
            : $player->cells_cleared;

        $unlockedAchievements = $player->achievements()->get()->keyBy('key');
        $achievements = Achievement::where('active', true)->orderBy('name')->get();
        $gravatarBio = $this->fetchGravatarBio($player->email);

        return view('player.profile', compact(
            'player', 'publicGameScores', 'privateGameScores',
            'gamesPlayed',
            'minesHit', 'bestScore', 'avgCells',
            'achievements', 'unlockedAchievements',
            'gravatarBio'
        ));
    }

    /**
     * Set a `rank` attribute on each score (1-indexed, competition ranking —
     * tied scores share a rank) reflecting the player's placement among all
     * scores on that same board. Batches one query per distinct board rather
     * than querying per row.
     *
     * @param  Collection<int, BoardScore>  $scores
     */
    private function attachRanks($scores): void
    {
        $boardIds = $scores->pluck('board_id')->unique();
        if ($boardIds->isEmpty()) {
            return;
        }

        $ranksByBoard = BoardScore::whereIn('board_id', $boardIds)
            ->orderByDesc('score')
            ->get(['board_id', 'player_id', 'score'])
            ->groupBy('board_id')
            ->map(function ($boardScores) {
                $ranks = [];
                $rank = 0;
                $previousScore = null;
                foreach ($boardScores->values() as $i => $score) {
                    if ($previousScore === null || $score->score < $previousScore) {
                        $rank = $i + 1;
                    }
                    $ranks[$score->player_id] = $rank;
                    $previousScore = $score->score;
                }

                return $ranks;
            });

        foreach ($scores as $bs) {
            $bs->rank = $ranksByBoard->get($bs->board_id)[$bs->player_id] ?? null;
        }
    }

    /**
     * The player's Gravatar "About Me" bio, or null if they have no email,
     * no Gravatar profile, or it has no bio set. Cached for a few hours per
     * email since this hits Gravatar's public profile API on a cache miss.
     */
    private function fetchGravatarBio(?string $email): ?string
    {
        if (! $email) {
            return null;
        }

        $hash = hash('sha256', strtolower(trim($email)));

        $bio = Cache::remember("gravatar-bio:{$hash}", now()->addHours(6), function () use ($hash) {
            try {
                $response = Http::timeout(4)->get("https://api.gravatar.com/v3/profiles/{$hash}");
            } catch (\Throwable $e) {
                Log::warning('Gravatar profile request failed.', ['message' => $e->getMessage()]);

                return '';
            }

            if (! $response->successful()) {
                return '';
            }

            // Cache an empty string (not null) on a miss so `remember` treats
            // it as a real cached value instead of retrying on every request.
            return trim((string) $response->json('description', ''));
        });

        return $bio !== '' ? $bio : null;
    }

    /**
     * Register a new player and start their session.
     * Returns their generated 5-digit password (shown once).
     */
    public function join(Request $request): JsonResponse
    {
        $request->validate([
            'username' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[a-zA-Z0-9_\- ]+$/', new NotProfane],
            'color' => ['required', 'string'],
            'email' => ['nullable', 'email', 'max:254'],
            'cf-turnstile-response' => ['required', 'string', new ValidTurnstile($request->ip())],
        ]);

        // Case-insensitive uniqueness check
        if (Player::whereRaw('LOWER(username) = LOWER(?)', [$request->username])->exists()) {
            return response()->json(['ok' => false, 'reason' => 'username_taken'], 422);
        }

        $email = $request->filled('email') ? strtolower(trim($request->email)) : null;
        if ($email && Player::where('email', $email)->exists()) {
            return response()->json(['ok' => false, 'reason' => 'email_taken'], 422);
        }

        // Generate a zero-padded 5-digit password (e.g. "04271")
        $plain = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $player = Player::create([
            'username' => $request->username,
            'email' => $email,
            'password' => Hash::make($plain),
            'color' => $request->color,
        ]);
        $player->recordActivity($request);

        session(['player_id' => $player->id]);

        broadcast(new PlayerJoined($player->id, $player->username, $player->color));

        return response()->json([
            'ok' => true,
            'player_id' => $player->id,
            'username' => $player->username,
            'color' => $player->color,
            'password' => $plain,
        ]);
    }

    /**
     * Change the current player's colour. Rate-limited to once per minute.
     */
    public function changeColor(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $request->validate([
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $cooldown = config('game.color_change_cooldown', 1800);
        $rateLimitKey = "minesweeper:color-change:{$playerId}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            return response()->json([
                'ok' => false,
                'reason' => 'rate_limited',
                'retry_after' => RateLimiter::availableIn($rateLimitKey),
            ]);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player'], 404);
        }

        $player->color = $request->color;
        $player->save();

        RateLimiter::hit($rateLimitKey, $cooldown);

        broadcast(new PlayerColorChanged($player->id, $player->username, $player->color));

        return response()->json(['ok' => true, 'color' => $player->color]);
    }

    /**
     * Change the current player's username. Rate-limited to deter using
     * frequent renames to dodge reports or confuse other players.
     */
    public function changeUsername(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $request->validate([
            'username' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[a-zA-Z0-9_\- ]+$/', new NotProfane],
        ]);

        $cooldown = config('game.username_change_cooldown', 1800);
        $rateLimitKey = "minesweeper:username-change:{$playerId}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            return response()->json([
                'ok' => false,
                'reason' => 'rate_limited',
                'retry_after' => RateLimiter::availableIn($rateLimitKey),
            ]);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player'], 404);
        }

        // Case-insensitive uniqueness, excluding the player's own current row
        // (so e.g. "Bob" -> "BOB" is allowed).
        $taken = Player::whereRaw('LOWER(username) = LOWER(?)', [$request->username])
            ->where('id', '!=', $player->id)
            ->exists();
        if ($taken) {
            return response()->json(['ok' => false, 'reason' => 'username_taken'], 422);
        }

        $player->username = $request->username;
        $player->save();

        RateLimiter::hit($rateLimitKey, $cooldown);

        return response()->json(['ok' => true, 'username' => $player->username]);
    }

    /**
     * Set a custom password for the current player, replacing their generated one.
     * Rate-limited to once per minute.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $request->validate([
            'password' => ['required', 'string', 'min:5', 'max:72'],
        ]);

        $cooldown = config('game.password_change_cooldown', 60);
        $rateLimitKey = "minesweeper:password-change:{$playerId}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            return response()->json([
                'ok' => false,
                'reason' => 'rate_limited',
                'retry_after' => RateLimiter::availableIn($rateLimitKey),
            ]);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player'], 404);
        }

        $player->password = Hash::make($request->input('password'));
        $player->save();

        RateLimiter::hit($rateLimitKey, $cooldown);

        $emailed = false;
        if ($player->email) {
            Mail::to($player->email)->send(new PasswordChangedMail($player->username, $request->ip()));
            $emailed = true;
        }

        return response()->json(['ok' => true, 'emailed' => $emailed]);
    }

    /**
     * Change the current player's email address. Rate-limited to deter abuse.
     * Notifies the previous address (if any) so the player can catch unauthorized changes.
     */
    public function changeEmail(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $request->validate([
            'email' => ['nullable', 'email', 'max:254'],
        ]);

        $cooldown = config('game.email_change_cooldown', 600);
        $rateLimitKey = "minesweeper:email-change:{$playerId}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            return response()->json([
                'ok' => false,
                'reason' => 'rate_limited',
                'retry_after' => RateLimiter::availableIn($rateLimitKey),
            ]);
        }

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player'], 404);
        }

        $email = $request->filled('email') ? strtolower(trim($request->email)) : null;

        if ($email) {
            $taken = Player::where('email', $email)->where('id', '!=', $player->id)->exists();
            if ($taken) {
                return response()->json(['ok' => false, 'reason' => 'email_taken'], 422);
            }
        }

        $previousEmail = $player->email;
        $player->email = $email;
        $player->save();

        RateLimiter::hit($rateLimitKey, $cooldown);

        $emailed = false;
        if ($previousEmail && $previousEmail !== $email) {
            Mail::to($previousEmail)->send(new EmailChangedMail($player->username, $request->ip()));
            $emailed = true;
        }

        return response()->json(['ok' => true, 'email' => $player->email, 'emailed' => $emailed]);
    }

    /**
     * Toggle whether this player's Gravatar avatar and/or "About Me" bio are
     * shown on their public profile page.
     */
    public function updateGravatarVisibility(Request $request): JsonResponse
    {
        $playerId = session('player_id');
        if (! $playerId) {
            return response()->json(['ok' => false, 'reason' => 'no_session'], 401);
        }

        $request->validate([
            'show_avatar' => ['required', 'boolean'],
            'show_bio' => ['required', 'boolean'],
        ]);

        $player = Player::find($playerId);
        if (! $player) {
            return response()->json(['ok' => false, 'reason' => 'no_player'], 404);
        }

        $player->show_gravatar_avatar = $request->boolean('show_avatar');
        $player->show_gravatar_bio = $request->boolean('show_bio');
        $player->save();

        return response()->json([
            'ok' => true,
            'show_avatar' => $player->show_gravatar_avatar,
            'show_bio' => $player->show_gravatar_bio,
        ]);
    }

    /**
     * Authenticate a returning player and restore their session.
     */
    public function rejoin(Request $request): JsonResponse
    {
        $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        $player = Player::whereRaw('LOWER(username) = LOWER(?)', [$request->username])->first();

        if (! $player || ! Hash::check($request->password, $player->password)) {
            return response()->json(['ok' => false, 'reason' => 'invalid_credentials'], 401);
        }

        if ($player->is_banned) {
            return response()->json(['ok' => false, 'reason' => 'banned'], 403);
        }

        $player->recordActivity($request);

        session(['player_id' => $player->id]);

        broadcast(new PlayerJoined($player->id, $player->username, $player->color));

        return response()->json([
            'ok' => true,
            'player_id' => $player->id,
            'username' => $player->username,
            'color' => $player->color,
            'score' => $player->score,
            'lifetime_score' => $player->lifetime_score,
            'win_flag_bonus' => $player->win_flag_bonus,
        ]);
    }

    /**
     * Reset a player's password and email them the new code.
     * Always returns ok:true to prevent username/email enumeration.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:254'],
        ]);

        // Rate-limit: 3 requests per hour per email address
        $rateLimitKey = 'forgot-password:'.strtolower(trim($request->email));
        if (RateLimiter::tooManyAttempts($rateLimitKey, 3)) {
            return response()->json(['ok' => false, 'reason' => 'rate_limited']);
        }
        RateLimiter::hit($rateLimitKey, 3600);

        $player = Player::where('email', strtolower(trim($request->email)))->first();

        if ($player) {
            $plain = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
            $player->password = Hash::make($plain);
            $player->save();
            Mail::to($player->email)->send(new PlayerPasswordMail($player->username, $plain));
        }

        // Always succeed — don't reveal whether the email exists
        return response()->json(['ok' => true]);
    }

    /**
     * Report a player for review by an admin. Anonymous visitors may report
     * (their IP is recorded), but the acting session's own player is attached
     * when they're logged in. Rate-limited per IP to deter spam.
     */
    public function report(Request $request, string $username): RedirectResponse
    {
        $reportedPlayer = Player::whereRaw('LOWER(username) = LOWER(?)', [$username])->firstOrFail();

        $reporterId = session('player_id');
        if ($reporterId && (int) $reporterId === $reportedPlayer->id) {
            return back()->withErrors(['reason' => 'You can\'t report yourself.']);
        }
        if ($reporterId && Player::where('id', $reporterId)->where('is_banned', true)->exists()) {
            return back()->withErrors(['reason' => 'Banned players cannot submit reports.']);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $rateLimitKey = 'report:'.$request->ip();
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            return back()->withErrors(['reason' => 'Too many reports submitted — please try again later.']);
        }
        RateLimiter::hit($rateLimitKey, 3600);

        Report::create([
            'reported_player_id' => $reportedPlayer->id,
            'reporter_player_id' => $reporterId,
            'reporter_ip' => $request->ip(),
            'reason' => $data['reason'],
            'status' => 'pending',
        ]);

        return redirect()->route('player.profile', ['username' => $reportedPlayer->username])
            ->with('success', 'Report submitted. Thank you! Our team will review it.');
    }
}
