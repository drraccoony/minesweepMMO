<?php

namespace App\Models;

use App\Casts\PackedRevealedCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class GameBoard extends Model
{
    protected $fillable = ['width', 'height', 'mine_count', 'mines', 'revealed', 'flagged', 'status', 'mutations', 'is_current', 'slug', 'name', 'chording_enabled', 'preview_slug', 'owner_id'];

    protected $casts = [
        'mines' => 'array',   // [idx, ...]
        'revealed' => PackedRevealedCast::class,   // packed hex string; [[idx, count, player_id], ...] in PHP
        'flagged' => 'array',   // [[idx, player_id], ...]
        'mutations' => 'array',   // ['hardcore', 'high_stakes', ...]
        'chording_enabled' => 'boolean',
    ];

    /**
     * Bust the cached `/game/state` payload whenever a board is written to,
     * from any code path — reveal/flag/chord/reset/admin actions included.
     */
    protected static function booted(): void
    {
        static::saved(fn (self $board) => Cache::forget("board_state_json:{$board->id}"));
    }

    /**
     * Select only the small metadata columns, leaving out the `mines`,
     * `revealed` and `flagged` blobs (each can be hundreds of KB, and several
     * times that once decoded into PHP arrays). Use for listings and lookups
     * that never touch cell data.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     */
    public function scopeWithoutCellData($query): void
    {
        $query->select(['id', 'width', 'height', 'mine_count', 'status', 'mutations', 'is_current', 'slug', 'name', 'chording_enabled', 'preview_slug', 'owner_id', 'created_at', 'updated_at']);
    }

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
        [$revMap, $playerMap, $flagSet, $mineSet] = $this->freshLookupMaps();

        $newPairs = $this->floodRevealInto($revMap, $playerMap, $flagSet, $mineSet, $x, $y, $playerId);

        $this->revealed = $this->pairsFromMaps($revMap, $playerMap);

        return $newPairs;
    }

    /**
     * Flood-reveal from multiple seed cells (e.g. every safe neighbour in a
     * chord), building the lookup maps and persisting `revealed` only once
     * for the whole batch instead of once per seed cell.
     *
     * @param  array<int, array{0: int, 1: int}>  $cells  [x, y] pairs to flood-reveal from
     * @return array<int, array{0: int, 1: int}> all newly revealed [idx, count] pairs, combined
     */
    public function floodRevealBatch(array $cells, int $playerId = 0): array
    {
        [$revMap, $playerMap, $flagSet, $mineSet] = $this->freshLookupMaps();

        $allNewPairs = [];
        foreach ($cells as [$x, $y]) {
            array_push($allNewPairs, ...$this->floodRevealInto($revMap, $playerMap, $flagSet, $mineSet, $x, $y, $playerId));
        }

        if (! empty($allNewPairs)) {
            $this->revealed = $this->pairsFromMaps($revMap, $playerMap);
        }

        return $allNewPairs;
    }

    /**
     * Build the idx-keyed lookup maps once, for a caller that will run one or
     * more flood-reveals against the board's current state.
     *
     * @return array{0: array<int, int>, 1: array<int, int>, 2: array<int, bool>, 3: array<int, bool>}
     */
    private function freshLookupMaps(): array
    {
        $revMap = [];   // idx => count
        $playerMap = [];   // idx => player_id (preserved for pre-existing cells)
        foreach ($this->revealed ?? [] as $entry) {
            $revMap[$entry[0]] = $entry[1];
            $playerMap[$entry[0]] = $entry[2] ?? 0;
        }

        return [$revMap, $playerMap, $this->flaggedIdxSet(), array_flip($this->mines ?? [])];
    }

    /**
     * Core BFS flood-reveal, mutating the given lookup maps in place so
     * callers can run it repeatedly (e.g. once per chord neighbour) without
     * rebuilding the maps or re-persisting `revealed` on every call.
     *
     * @param  array<int, int>  $revMap  idx => count, mutated in place
     * @param  array<int, int>  $playerMap  idx => player_id, mutated in place
     * @param  array<int, bool>  $flagSet
     * @param  array<int, bool>  $mineSet
     * @return array<int, array{0: int, 1: int}> newly revealed [idx, count] pairs
     */
    private function floodRevealInto(array &$revMap, array &$playerMap, array $flagSet, array $mineSet, int $x, int $y, int $playerId): array
    {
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

        return $newPairs;
    }

    /**
     * @param  array<int, int>  $revMap
     * @param  array<int, int>  $playerMap
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    private function pairsFromMaps(array $revMap, array $playerMap): array
    {
        $pairs = [];
        foreach ($revMap as $idx => $count) {
            $pairs[] = [$idx, $count, $playerMap[$idx] ?? 0];
        }

        return $pairs;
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
