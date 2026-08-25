<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameBoard extends Model
{
    protected $fillable = ['width', 'height', 'mine_count', 'mines', 'revealed', 'flagged', 'status', 'mutations', 'is_current', 'slug', 'name', 'chording_enabled', 'preview_slug', 'owner_id'];

    protected $casts = [
        'mines' => 'array',   // [idx, ...]
        'revealed' => 'array',   // [[idx, count], ...]
        'flagged' => 'array',   // [[idx, player_id], ...]
        'mutations' => 'array',   // ['hardcore', 'high_stakes', ...]
        'chording_enabled' => 'boolean',
    ];

    // ─── Factory ─────────────────────────────────────────────────────────────

    public static function createFresh(int $width = 200, int $height = 100, int $mineCount = 3600, array $mutations = []): self
    {
        return static::create([
            'width' => $width,
            'height' => $height,
            'mine_count' => $mineCount,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'new',
            'mutations' => array_values($mutations),
            'is_current' => true,
        ]);
    }

    public function hasMutation(string $mutation): bool
    {
        return in_array($mutation, $this->mutations ?? [], true);
    }

    public static function current(): self
    {
        return static::where('is_current', true)->first() ?? static::createFresh();
    }

    /**
     * Return this board's public preview slug, generating and persisting one
     * on first request. Safe to call on any board — the preview route only
     * ever renders a read-only snapshot of the stored state.
     */
    public function ensurePreviewSlug(): string
    {
        if ($this->preview_slug) {
            return $this->preview_slug;
        }

        do {
            $slug = bin2hex(random_bytes(5));
        } while (static::where('preview_slug', $slug)->exists());

        $this->preview_slug = $slug;
        $this->save();

        return $slug;
    }

    // ─── Mine generation ──────────────────────────────────────────────────────

    /**
     * Place mines randomly, keeping the clicked cell and its neighbours safe.
     */
    public function generateMines(int $safeX, int $safeY): void
    {
        // Build a set of safe indices (the clicked cell + 8 neighbours)
        $safeSet = [];
        for ($dy = -1; $dy <= 1; $dy++) {
            for ($dx = -1; $dx <= 1; $dx++) {
                $nx = $safeX + $dx;
                $ny = $safeY + $dy;
                if ($nx >= 0 && $nx < $this->width && $ny >= 0 && $ny < $this->height) {
                    $safeSet[$ny * $this->width + $nx] = true;
                }
            }
        }

        $total = $this->width * $this->height;
        $available = [];
        for ($i = 0; $i < $total; $i++) {
            if (! isset($safeSet[$i])) {
                $available[] = $i;
            }
        }

        shuffle($available);
        $this->mines = array_slice($available, 0, $this->mine_count);
    }

    // ─── BFS flood-reveal ────────────────────────────────────────────────────

    /**
     * Flood-reveal starting from (x, y).
     * Returns newly revealed cells as [[idx, count], ...].
     * Stores [[idx, count, player_id], ...] internally (third element added for heatmap attribution).
     */
    public function floodReveal(int $x, int $y, int $playerId = 0): array
    {
        $mineSet = array_flip($this->mines ?? []);

        // Build O(1) lookup maps from stored tuples
        $revMap = [];   // idx => count
        $playerMap = [];   // idx => player_id (preserved for pre-existing cells)
        foreach ($this->revealed ?? [] as $entry) {
            $revMap[$entry[0]] = $entry[1];
            $playerMap[$entry[0]] = $entry[2] ?? 0;
        }

        $flagSet = $this->flaggedIdxSet();

        $startIdx = $y * $this->width + $x;

        // Skip if already revealed or flagged
        if (array_key_exists($startIdx, $revMap) || array_key_exists($startIdx, $flagSet)) {
            return [];
        }

        $queue = [[$x, $y]];
        $queued = [$startIdx => true];
        $head = 0;
        $newPairs = [];

        while ($head < count($queue)) {
            [$cx, $cy] = $queue[$head++];
            $idx = $cy * $this->width + $cx;

            if (array_key_exists($idx, $revMap) || array_key_exists($idx, $flagSet)) {
                continue;
            }

            $count = $this->adjacentMineCount($cx, $cy, $mineSet);
            $revMap[$idx] = $count;
            $playerMap[$idx] = $playerId;
            $newPairs[] = [$idx, $count];

            if ($count === 0) {
                foreach ($this->neighbours($cx, $cy) as [$nx, $ny]) {
                    $nIdx = $ny * $this->width + $nx;
                    if (! array_key_exists($nIdx, $revMap) && ! array_key_exists($nIdx, $queued)) {
                        $queue[] = [$nx, $ny];
                        $queued[$nIdx] = true;
                    }
                }
            }
        }

        // Persist revealed as [[idx, count, player_id], ...]
        $pairs = [];
        foreach ($revMap as $idx => $count) {
            $pairs[] = [$idx, $count, $playerMap[$idx] ?? 0];
        }
        $this->revealed = $pairs;

        return $newPairs;
    }

    public function isWon(): bool
    {
        $mines = $this->mines ?? [];
        if (count($this->revealed ?? []) < ($this->width * $this->height - count($mines))) {
            return false;
        }
        // No-flagging mutation: win as soon as all non-mine cells are revealed
        if ($this->hasMutation('no_flagging')) {
            return true;
        }
        $flaggedSet = $this->flaggedIdxSet();
        foreach ($mines as $mineIdx) {
            if (! isset($flaggedSet[$mineIdx])) {
                return false;
            }
        }

        return true;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Returns an idx-keyed set of all flagged cell indices.
     * Handles both old format [idx, ...] and new format [[idx, player_id], ...].
     */
    public function flaggedIdxSet(): array
    {
        $set = [];
        foreach ($this->flagged ?? [] as $entry) {
            $set[is_array($entry) ? $entry[0] : (int) $entry] = true;
        }

        return $set;
    }

    private function adjacentMineCount(int $x, int $y, array $mineSet): int
    {
        $count = 0;
        foreach ($this->neighbours($x, $y) as [$nx, $ny]) {
            if (isset($mineSet[$ny * $this->width + $nx])) {
                $count++;
            }
        }

        return $count;
    }

    private function neighbours(int $x, int $y): array
    {
        $result = [];
        for ($dy = -1; $dy <= 1; $dy++) {
            for ($dx = -1; $dx <= 1; $dx++) {
                if ($dx === 0 && $dy === 0) {
                    continue;
                }
                $nx = $x + $dx;
                $ny = $y + $dy;
                if ($nx >= 0 && $nx < $this->width && $ny >= 0 && $ny < $this->height) {
                    $result[] = [$nx, $ny];
                }
            }
        }

        return $result;
    }
}
