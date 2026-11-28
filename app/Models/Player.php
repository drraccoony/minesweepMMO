<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Player extends Model
{
    protected $fillable = [
        'username',
        'email',
        'show_gravatar_avatar',
        'show_gravatar_bio',
        'password',
        'color',
        'is_developer',
        'is_banned',
        'score',
        'lifetime_score',
        'cells_cleared',
        'win_flag_bonus',
        'games_played',
        'games_won',
        'mines_hit',
        'best_score',
        'lifetime_cells_cleared',
        'correct_flags',
        'incorrect_flags',
        'last_active_at',
        'last_ip',
        'user_agent',
        'cursor_x',
        'cursor_y',
        'current_board_id',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'last_active_at' => 'datetime',
        'is_developer' => 'boolean',
        'is_banned' => 'boolean',
        'show_gravatar_avatar' => 'boolean',
        'show_gravatar_bio' => 'boolean',
    ];

    public function boardScores()
    {
        return $this->hasMany(BoardScore::class);
    }

    public function achievements()
    {
        return $this->belongsToMany(Achievement::class, 'player_achievement')
            ->withPivot('unlocked_at')
            ->withTimestamps();
    }

    public function hasAchievement(string $key): bool
    {
        return $this->achievements()->where('key', $key)->exists();
    }

    /**
     * The Gravatar image URL for the given email, or null if no email was given.
     * Uses `d=404` so the caller can fall back to the colored-initial avatar via
     * the <img>'s onerror handler when the email has no matching Gravatar.
     */
    public static function gravatarUrlFor(?string $email, int $size = 80): ?string
    {
        if (! $email) {
            return null;
        }

        $hash = md5(strtolower(trim($email)));

        return "https://www.gravatar.com/avatar/{$hash}?s={$size}&d=404";
    }

    public function gravatarUrl(int $size = 80): ?string
    {
        return static::gravatarUrlFor($this->email, $size);
    }

    /**
     * Readable text color (#0f172a or #ffffff) for a background of the given hex color.
     * Mirrors the isLightColor() contrast formula in resources/js/game/player.js.
     */
    public static function textColorFor(string $hex): string
    {
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));

        return ($r * 0.299 + $g * 0.587 + $b * 0.114) > 170 ? '#0f172a' : '#ffffff';
    }

    /**
     * Stamp last-seen activity, IP, and user agent from the current request.
     */
    public function recordActivity(Request $request): void
    {
        $this->last_active_at = now();
        $this->last_ip = $request->ip();
        $this->user_agent = substr((string) $request->userAgent(), 0, 512);
        $this->save();
    }

    /**
     * The maximum number of active flags this player may have on a board at once.
     *
     * Starts from the configured base limit and grows with demonstrated skill:
     * bonuses for lifetime cells revealed and for flags confirmed correct, minus
     * a penalty for flags confirmed incorrect (see AutoUnflagCell, which is the
     * single source of truth for correct/incorrect flag counts). This rewards
     * genuine players with more room over time while leaving players who spam
     * flags at random capped near — or below — the base limit.
     */
    public function flagLimit(): int
    {
        $cellsRevealed = $this->lifetime_cells_cleared + $this->cells_cleared;

        $revealBonus = intdiv($cellsRevealed, config('game.flag_limit_cells_per_bonus'))
            * config('game.flag_limit_cells_bonus');

        $correctBonus = intdiv($this->correct_flags, config('game.flag_limit_correct_flags_per_bonus'))
            * config('game.flag_limit_correct_flags_bonus');

        $incorrectPenalty = intdiv($this->incorrect_flags, config('game.flag_limit_incorrect_flags_per_penalty'))
            * config('game.flag_limit_incorrect_flags_penalty');

        $base = config('game.flag_limit');
        $limit = $base + $revealBonus + $correctBonus - $incorrectPenalty;

        // The floor never lifts a fresh player above the configured base limit —
        // it only stops penalties from driving a bad actor too close to zero.
        $floor = min($base, config('game.flag_limit_min'));

        return max($limit, $floor);
    }

    /**
     * Award +1 score per valid flag to each player at public-game end.
     * Shared by both the HTTP game controller and the bot player command.
     */
    public static function applyWinFlagBonuses(array $flagged, array $mineSet): array
    {
        $validFlagsByPlayer = [];
        foreach ($flagged as $flag) {
            [$flagIdx, $flagPlayerId] = $flag;
            if (isset($mineSet[$flagIdx])) {
                $validFlagsByPlayer[$flagPlayerId] = ($validFlagsByPlayer[$flagPlayerId] ?? 0) + 1;
            }
        }
        static::query()->update(['win_flag_bonus' => 0]);
        foreach ($validFlagsByPlayer as $fpId => $count) {
            static::where('id', $fpId)->increment('score', $count);
            static::where('id', $fpId)->increment('lifetime_score', $count);
            static::where('id', $fpId)->update(['win_flag_bonus' => $count]);
        }

        return $validFlagsByPlayer;
    }
}
