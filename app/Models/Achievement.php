<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Achievement extends Model
{
    /**
     * Player stat fields that condition-based achievements can threshold against,
     * keyed by condition_type value with a human-readable label for the admin panel.
     *
     * @var array<string, string>
     */
    public const CONDITION_TYPES = [
        'games_played' => 'Games played',
        'games_won' => 'Games won',
        'mines_hit' => 'Mines hit',
        'lifetime_score' => 'Lifetime score',
        'lifetime_cells_cleared' => 'Cells cleared (lifetime)',
        'best_score' => 'Best single-game score',
    ];

    protected $fillable = [
        'key',
        'name',
        'description',
        'icon',
        'hidden',
        'active',
        'unlock_type',
        'condition_type',
        'condition_threshold',
    ];

    protected $casts = [
        'hidden' => 'boolean',
        'active' => 'boolean',
        'condition_threshold' => 'integer',
    ];

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'player_achievement')
            ->withPivot('unlocked_at')
            ->withTimestamps();
    }

    /**
     * Whether the icon is a full URL (public CDN image) rather than a Font Awesome class.
     */
    public function iconIsUrl(): bool
    {
        return $this->icon !== null && Str::startsWith($this->icon, ['http://', 'https://']);
    }

    /**
     * The player's current value for this achievement's condition stat, or null
     * if this isn't a condition-based achievement.
     */
    public function currentValueFor(Player $player): ?int
    {
        if ($this->unlock_type !== 'condition' || ! $this->condition_type) {
            return null;
        }

        return match ($this->condition_type) {
            'games_played' => $player->games_played,
            'games_won' => $player->games_won,
            'mines_hit' => $player->mines_hit,
            'lifetime_score' => $player->lifetime_score + $player->score,
            'lifetime_cells_cleared' => $player->lifetime_cells_cleared + $player->cells_cleared,
            'best_score' => $player->best_score ?? 0,
            default => null,
        };
    }

    /**
     * Whether the given player's current stats satisfy this achievement's condition.
     */
    public function conditionMet(Player $player): bool
    {
        if ($this->condition_threshold === null) {
            return false;
        }

        $value = $this->currentValueFor($player);

        return $value !== null && $value >= $this->condition_threshold;
    }

    /**
     * Unlock every active, condition-based achievement the player newly qualifies for.
     *
     * @return array<int, array{key: string, name: string, icon: ?string, icon_is_url: bool}>
     */
    public static function checkForPlayer(Player $player): array
    {
        $unlockedIds = $player->achievements()->pluck('achievements.id');

        $candidates = static::where('active', true)
            ->where('unlock_type', 'condition')
            ->whereNotIn('id', $unlockedIds)
            ->get();

        $unlocked = [];
        foreach ($candidates as $achievement) {
            if (! $achievement->conditionMet($player)) {
                continue;
            }

            $player->achievements()->attach($achievement->id, ['unlocked_at' => now()]);
            $unlocked[] = [
                'key' => $achievement->key,
                'name' => $achievement->name,
                'icon' => $achievement->icon,
                'icon_is_url' => $achievement->iconIsUrl(),
            ];
        }

        return $unlocked;
    }
}
