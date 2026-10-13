<?php

namespace App\Models;

use App\Casts\PackedRevealedCast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GameBoard extends Model
{
    protected $fillable = ['width', 'height', 'mine_count', 'mines', 'revealed', 'flagged', 'status', 'mutations', 'is_current', 'slug', 'name', 'chording_enabled', 'preview_slug', 'owner_id', 'cells_table', 'flags_table', 'revealed_count'];

    protected $casts = [
        'mines' => 'array',   // [idx, ...]
        'revealed' => PackedRevealedCast::class,   // packed hex string; [[idx, count, player_id], ...] in PHP
        'flagged' => 'array',   // [[idx, player_id], ...]
        'mutations' => 'array',   // ['hardcore', 'high_stakes', ...]
        'chording_enabled' => 'boolean',
        'cells_table' => 'boolean',
        'flags_table' => 'boolean',
        'revealed_count' => 'integer',
    ];

    /**
     * Bust the cached `/game/state` payload whenever a board is written to,
     * from any code path — reveal/flag/chord/reset/admin actions included.
     */
    protected static function booted(): void
    {
        static::saved(fn (self $board) => Cache::forget("board_state_json:{$board->id}"));
        static::deleted(function (self $board) {
            DB::table('board_cells')->where('board_id', $board->id)->delete();
            DB::table('board_flags')->where('board_id', $board->id)->delete();
        });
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
        $query->select(['id', 'width', 'height', 'mine_count', 'status', 'mutations', 'is_current', 'slug', 'name', 'chording_enabled', 'preview_slug', 'owner_id', 'cells_table', 'flags_table', 'revealed_count', 'created_at', 'updated_at']);
    }

    /**
     * Memo of the last decoded `idx => count` map, keyed by the raw stored
     * value it was decoded from.
     *
     * @var array{0: ?string, 1: array<int, int>}|null
     */
    private ?array $revealedMapMemo = null;

    /**
     * `idx => adjacent-mine count` for every revealed cell, decoded straight
     * from the stored buffer (see PackedRevealedCast::countMap) and memoized
     * until the stored value changes.
     *
     * @return array<int, int>
     */
    public function revealedCountMap(): array
    {
        if ($this->usesCellsTable()) {
            return $this->revealedCountsFromTable();
        }

        $raw = $this->attributes['revealed'] ?? null;
        if ($this->revealedMapMemo !== null && $this->revealedMapMemo[0] === $raw) {
            return $this->revealedMapMemo[1];
        }

        $map = PackedRevealedCast::countMap($raw, (int) $this->width, (int) $this->height);
        $this->revealedMapMemo = [$raw, $map];

        return $map;
    }

    /**
     * Load the board without its `mines` column, selecting only a digest of it
     * instead. `mines` never changes after the first click but is ~1MB on a
     * large board, so it's fetched lazily from a local cache keyed by that
     * digest (see `getAttribute()`) rather than re-read from the database on
     * every reveal. Only applies on Postgres; elsewhere it's a plain select.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithDeferredMines(Builder $query): void
    {
        if ($query->getQuery()->getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $query->select(['id', 'width', 'height', 'mine_count', 'revealed', 'flagged', 'status', 'mutations', 'is_current', 'slug', 'name', 'chording_enabled', 'preview_slug', 'owner_id', 'cells_table', 'flags_table', 'revealed_count', 'created_at', 'updated_at'])
            ->selectRaw('md5(mines::text) as mines_digest');
    }

    /**
     * Hydrate a deferred `mines` attribute on first access.
     */
    public function getAttribute($key)
    {
        if ($key === 'flagged' && $this->exists && $this->usesFlagsTable()) {
            return $this->flagEntries();
        }

        if ($key === 'mines' && $this->exists && ! array_key_exists('mines', $this->attributes) && isset($this->attributes['mines_digest'])) {
            $this->hydrateDeferredMines((string) $this->attributes['mines_digest']);
        }

        return parent::getAttribute($key);
    }

    /**
     * Flags of a table-backed board live in `board_flags`; they're changed
     * through addFlag()/removeFlag(), never by assigning the whole list.
     */
    public function setAttribute($key, $value)
    {
        if ($key === 'flagged' && ! empty($value) && ! empty($this->attributes['flags_table'])) {
            throw new \LogicException('Flags of a table-backed board are stored in board_flags; use GameBoard::addFlag()/removeFlag().');
        }

        return parent::setAttribute($key, $value);
    }

    private function hydrateDeferredMines(string $digest): void
    {
        $raw = null;
        try {
            $raw = Cache::store('file')->get("board_mines:{$this->id}:{$digest}");
        } catch (\Throwable) {
            // An unreadable local cache must never fail a reveal; fall through to the database.
        }

        if (! is_string($raw)) {
            $raw = (string) static::query()->whereKey($this->id)->toBase()->value('mines');
            // Key by the digest of what was actually read, so a concurrent
            // write between the two selects can never be cached under a
            // stale key.
            try {
                Cache::store('file')->put('board_mines:'.$this->id.':'.md5($raw), $raw, now()->addDay());
            } catch (\Throwable) {
                // Caching is best-effort.
            }
        }

        $this->attributes['mines'] = $raw;
        $this->original['mines'] = $raw;
    }

    /**
     * When the only change to `revealed` is new records appended to the end of
     * the stored sparse buffer, return just those new hex characters.
     */
    private function revealedAppendSuffix(): ?string
    {
        $original = $this->original['revealed'] ?? null;
        $current = $this->attributes['revealed'] ?? null;

        if (! is_string($original) || ! is_string($current) || $original === $current) {
            return null;
        }
        if (! PackedRevealedCast::isSparse($original) || ! str_starts_with($current, $original)) {
            return null;
        }

        return substr($current, strlen($original));
    }

    /**
     * Persist an append-only `revealed` change as a SQL concatenation, so only
     * the new records travel to the database instead of the whole buffer
     * (multiple MB on a large board). The caller holds the row lock, so the
     * concatenation can't interleave with another writer.
     */
    protected function performUpdate(Builder $query)
    {
        $suffix = $this->revealedAppendSuffix();
        if ($suffix === null) {
            return parent::performUpdate($query);
        }

        $full = $this->attributes['revealed'];
        $this->attributes['revealed'] = $this->original['revealed'];
        try {
            $saved = parent::performUpdate($query);
        } finally {
            $this->attributes['revealed'] = $full;
        }

        if ($saved === false) {
            return false;
        }

        $connection = $this->getConnection();
        $concat = $connection->getDriverName() === 'mysql' ? 'concat(revealed, ?)' : 'revealed || ?';
        $connection->update(
            "update {$this->getTable()} set revealed = {$concat}, updated_at = ? where id = ?",
            [$suffix, $this->freshTimestamp(), $this->getKey()]
        );

        return true;
    }

    // ─── Table-backed revealed cells ─────────────────────────────────────────

    /**
     * Memo of every revealed cell as `[idx, count, player_id]`, for table-backed
     * boards. Dropped whenever a flood-reveal writes new rows.
     *
     * @var array<int, array{0: int, 1: int, 2: int}>|null
     */
    private ?array $cellsMemo = null;

    /**
     * Whether this board keeps its revealed cells in `board_cells` rather than
     * in the packed `revealed` column.
     */
    public function usesCellsTable(): bool
    {
        return (bool) ($this->attributes['cells_table'] ?? false);
    }

    /**
     * Every revealed cell of a table-backed board. Loads the whole board, so
     * keep it off the hot path (state endpoint, previews, admin, bots).
     *
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    public function revealedCellTriplets(): array
    {
        if (! $this->exists) {
            return [];
        }

        if ($this->cellsMemo === null) {
            $cells = [];
            foreach (DB::table('board_cells')->where('board_id', $this->id)->cursor() as $row) {
                $cells[] = [(int) $row->idx, (int) $row->count, (int) $row->player_id];
            }
            $this->cellsMemo = $cells;
        }

        return $this->cellsMemo;
    }

    /**
     * @return array<int, int> idx => count, for every revealed cell
     */
    private function revealedCountsFromTable(): array
    {
        $map = [];
        foreach ($this->revealedCellTriplets() as [$idx, $count]) {
            $map[$idx] = $count;
        }

        return $map;
    }

    public function isRevealed(int $idx): bool
    {
        if (! $this->usesCellsTable()) {
            return array_key_exists($idx, $this->revealedCountMap());
        }

        return DB::table('board_cells')->where('board_id', $this->id)->where('idx', $idx)->exists();
    }

    /**
     * Counts for just the given cells that are revealed.
     *
     * @param  array<int, int>  $idxs
     * @return array<int, int> idx => count, revealed cells only
     */
    public function revealedCountsAt(array $idxs): array
    {
        if (! $this->usesCellsTable()) {
            return array_intersect_key($this->revealedCountMap(), array_flip($idxs));
        }

        $counts = [];
        foreach (DB::table('board_cells')->where('board_id', $this->id)->whereIn('idx', $idxs)->get(['idx', 'count']) as $row) {
            $counts[(int) $row->idx] = (int) $row->count;
        }

        return $counts;
    }

    public function revealedTotal(): int
    {
        return $this->usesCellsTable()
            ? (int) $this->revealed_count
            : count($this->revealedCountMap());
    }

    /**
     * Battle Royale rule: a player who already owns revealed cells may only
     * act on cells adjacent to their own territory.
     */
    public function isOutsideTerritory(int $playerId, int $x, int $y): bool
    {
        $neighbourIdxs = array_map(fn ($n) => $n[1] * $this->width + $n[0], $this->neighbours($x, $y));

        if ($this->usesCellsTable()) {
            $owned = DB::table('board_cells')->where('board_id', $this->id)->where('player_id', $playerId);

            return (clone $owned)->exists() && ! $owned->whereIn('idx', $neighbourIdxs)->exists();
        }

        $playerCells = [];
        foreach ($this->revealed ?? [] as $entry) {
            if (($entry[2] ?? 0) === $playerId) {
                $playerCells[$entry[0]] = true;
            }
        }
        if (empty($playerCells)) {
            return false;
        }

        foreach ($neighbourIdxs as $nIdx) {
            if (isset($playerCells[$nIdx])) {
                return false;
            }
        }

        return true;
    }

    /**
     * BFS flood-reveal from one or more seed cells against the `board_cells`
     * table. Each wave of the search checks the table once for which of its
     * cells are already revealed, and the new cells are inserted in batches —
     * the cost follows the cells touched, not the size of the board.
     *
     * @param  array<int, array{0: int, 1: int}>  $seeds  [x, y] pairs
     * @return array<int, array{0: int, 1: int}> newly revealed [idx, count] pairs
     */
    private function floodRevealViaTable(array $seeds, int $playerId): array
    {
        $flagsInTable = $this->usesFlagsTable();
        $flagSet = $flagsInTable ? [] : $this->flaggedIdxSet();
        $mineSet = $this->mineSet();
        $known = [];     // idx => true: revealed before, or during, this flood
        $looked = [];    // idx => true: already checked against the table
        $queued = [];
        $newPairs = [];

        $wave = [];
        foreach ($seeds as [$sx, $sy]) {
            $sIdx = $sy * $this->width + $sx;
            if (! isset($queued[$sIdx])) {
                $queued[$sIdx] = true;
                $wave[] = [$sx, $sy];
            }
        }

        while ($wave) {
            $unchecked = [];
            foreach ($wave as [$cx, $cy]) {
                $idx = $cy * $this->width + $cx;
                if (! isset($looked[$idx])) {
                    $looked[$idx] = true;
                    $unchecked[] = $idx;
                }
            }
            foreach (array_chunk($unchecked, 5000) as $chunk) {
                foreach (DB::table('board_cells')->where('board_id', $this->id)->whereIn('idx', $chunk)->pluck('idx') as $revealedIdx) {
                    $known[(int) $revealedIdx] = true;
                }
                if ($flagsInTable) {
                    $flagSet += $this->flagsAmong($chunk);
                }
            }

            $next = [];
            foreach ($wave as [$cx, $cy]) {
                $idx = $cy * $this->width + $cx;
                if (isset($known[$idx]) || isset($flagSet[$idx])) {
                    continue;
                }

                $count = $this->adjacentMineCount($cx, $cy, $mineSet);
                $known[$idx] = true;
                $newPairs[] = [$idx, $count];

                if ($count === 0) {
                    foreach ($this->neighbours($cx, $cy) as [$nx, $ny]) {
                        $nIdx = $ny * $this->width + $nx;
                        if (! isset($known[$nIdx]) && ! isset($queued[$nIdx])) {
                            $queued[$nIdx] = true;
                            $next[] = [$nx, $ny];
                        }
                    }
                }
            }
            $wave = $next;
        }

        if ($newPairs) {
            foreach (array_chunk($newPairs, 5000) as $chunk) {
                DB::table('board_cells')->insert(array_map(
                    fn ($pair) => ['board_id' => $this->id, 'idx' => $pair[0], 'count' => $pair[1], 'player_id' => $playerId],
                    $chunk
                ));
            }
            $this->revealed_count = (int) $this->revealed_count + count($newPairs);
            $this->cellsMemo = null;
        }

        return $newPairs;
    }

    // ─── Factory ─────────────────────────────────────────────────────────────

    public static function createFresh(int $width = 200, int $height = 100, int $mineCount = 3600, array $mutations = []): self
    {
        return static::create([
            'cells_table' => true,
            'flags_table' => true,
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
        $this->mineSetMemo = null;

        // A flag placed before the first click was stored without knowing
        // which cells are mines; reconcile it now.
        if ($this->usesFlagsTable() && $this->exists) {
            $mineSet = $this->mineSet();
            foreach (DB::table('board_flags')->where('board_id', $this->id)->pluck('idx') as $flagIdx) {
                DB::table('board_flags')->where('board_id', $this->id)->where('idx', $flagIdx)
                    ->update(['is_mine' => isset($mineSet[(int) $flagIdx])]);
            }
            $this->flagsMemo = null;
        }
    }

    // ─── BFS flood-reveal ────────────────────────────────────────────────────

    /**
     * Flood-reveal starting from (x, y).
     * Returns newly revealed cells as [[idx, count], ...].
     * Stores [[idx, count, player_id], ...] internally (third element added for heatmap attribution).
     */
    public function floodReveal(int $x, int $y, int $playerId = 0): array
    {
        if ($this->usesCellsTable()) {
            return $this->floodRevealViaTable([[$x, $y]], $playerId);
        }

        [$revMap, $flagSet, $mineSet] = $this->freshLookupMaps();

        $newPairs = $this->floodRevealInto($revMap, $flagSet, $mineSet, $x, $y);

        $this->appendRevealed($newPairs, $playerId, $revMap);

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
        if ($this->usesCellsTable()) {
            return $this->floodRevealViaTable($cells, $playerId);
        }

        [$revMap, $flagSet, $mineSet] = $this->freshLookupMaps();

        $allNewPairs = [];
        foreach ($cells as [$x, $y]) {
            array_push($allNewPairs, ...$this->floodRevealInto($revMap, $flagSet, $mineSet, $x, $y));
        }

        if (! empty($allNewPairs)) {
            $this->appendRevealed($allNewPairs, $playerId, $revMap);
        }

        return $allNewPairs;
    }

    /**
     * Build the idx-keyed lookup maps once, for a caller that will run one or
     * more flood-reveals against the board's current state.
     *
     * @return array{0: array<int, int>, 1: array<int, bool>, 2: array<int, bool>}
     */
    private function freshLookupMaps(): array
    {
        return [$this->revealedCountMap(), $this->flaggedIdxSet(), array_flip($this->mines ?? [])];
    }

    /**
     * Core BFS flood-reveal, mutating the given lookup maps in place so
     * callers can run it repeatedly (e.g. once per chord neighbour) without
     * rebuilding the maps or re-persisting `revealed` on every call.
     *
     * @param  array<int, int>  $revMap  idx => count, mutated in place
     * @param  array<int, bool>  $flagSet
     * @param  array<int, bool>  $mineSet
     * @return array<int, array{0: int, 1: int}> newly revealed [idx, count] pairs
     */
    private function floodRevealInto(array &$revMap, array $flagSet, array $mineSet, int $x, int $y): array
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
     * Append newly revealed cells to the stored buffer, attributed to the
     * revealer. The sparse format is append-friendly, so this concatenates the
     * new records onto the raw stored value instead of decoding, merging and
     * re-packing every revealed cell. A board still in the legacy fixed format
     * is converted by a full rewrite the first time it's written.
     *
     * @param  array<int, array{0: int, 1: int}>  $newPairs
     * @param  array<int, int>  $revMap  idx => count including $newPairs, to re-memoize
     */
    private function appendRevealed(array $newPairs, int $playerId, array $revMap): void
    {
        $raw = $this->attributes['revealed'] ?? null;

        if (! empty($raw) && ! PackedRevealedCast::isSparse($raw)) {
            $revealed = $this->revealed ?? [];
            foreach ($newPairs as [$idx, $count]) {
                $revealed[] = [$idx, $count, $playerId];
            }
            $this->revealed = $revealed;

            return;
        }

        $raw = empty($raw) ? bin2hex(chr(PackedRevealedCast::SPARSE_MARKER)) : $raw;
        $records = PackedRevealedCast::packRecords(array_map(fn ($pair) => [$pair[0], $pair[1], $playerId], $newPairs));

        $this->attributes['revealed'] = $raw.$records;
        $this->revealedMapMemo = [$this->attributes['revealed'], $revMap];
    }

    public function isWon(): bool
    {
        $mines = $this->mines ?? [];
        if ($this->revealedTotal() < ($this->width * $this->height - count($mines))) {
            return false;
        }
        // No-flagging mutation: win as soon as all non-mine cells are revealed
        if ($this->hasMutation('no_flagging')) {
            return true;
        }

        return $this->allMinesFlagged();
    }

    // ─── Flags ───────────────────────────────────────────────────────────────

    /**
     * Memo of every flag as `[idx, player_id, placed_at, detonated]` for
     * table-backed boards; dropped whenever a flag is added or removed.
     *
     * @var array<int, array{0: int, 1: int, 2: int, 3: bool}>|null
     */
    private ?array $flagsMemo = null;

    /** @var array<int, bool>|null */
    private ?array $mineSetMemo = null;

    /**
     * Whether this board keeps its flags in `board_flags` rather than in the
     * `flagged` JSON column.
     */
    public function usesFlagsTable(): bool
    {
        return (bool) ($this->attributes['flags_table'] ?? false);
    }

    /**
     * @return array<int, bool> idx => true for every mine
     */
    public function mineSet(): array
    {
        return $this->mineSetMemo ??= array_flip($this->mines ?? []);
    }

    /**
     * Every flag as `[idx, player_id, placed_at, detonated]`. Loads the whole
     * board's flags, so keep it off the hot path.
     *
     * @return array<int, array{0: int, 1: int, 2: int, 3: bool}>
     */
    public function flagEntries(): array
    {
        if (! $this->usesFlagsTable()) {
            return array_values(array_filter($this->flagged ?? [], 'is_array'));
        }

        if (! $this->exists) {
            return [];
        }

        if ($this->flagsMemo === null) {
            $entries = [];
            foreach (DB::table('board_flags')->where('board_id', $this->id)->cursor() as $row) {
                $entries[] = [(int) $row->idx, (int) $row->player_id, (int) $row->placed_at, (bool) $row->detonated];
            }
            $this->flagsMemo = $entries;
        }

        return $this->flagsMemo;
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: bool}|null
     */
    public function flagEntry(int $idx): ?array
    {
        if (! $this->usesFlagsTable()) {
            foreach ($this->flagEntries() as $entry) {
                if ($entry[0] === $idx) {
                    return [$entry[0], $entry[1], $entry[2] ?? 0, ! empty($entry[3])];
                }
            }

            return null;
        }

        $row = DB::table('board_flags')->where('board_id', $this->id)->where('idx', $idx)->first();

        return $row ? [(int) $row->idx, (int) $row->player_id, (int) $row->placed_at, (bool) $row->detonated] : null;
    }

    public function isFlagged(int $idx): bool
    {
        return $this->usesFlagsTable()
            ? DB::table('board_flags')->where('board_id', $this->id)->where('idx', $idx)->exists()
            : isset($this->flaggedIdxSet()[$idx]);
    }

    /**
     * Which of the given cells are flagged.
     *
     * @param  array<int, int>  $idxs
     * @return array<int, bool> idx => true, flagged cells only
     */
    public function flagsAmong(array $idxs): array
    {
        if (! $this->usesFlagsTable()) {
            return array_intersect_key($this->flaggedIdxSet(), array_flip($idxs));
        }

        $set = [];
        foreach (DB::table('board_flags')->where('board_id', $this->id)->whereIn('idx', $idxs)->pluck('idx') as $idx) {
            $set[(int) $idx] = true;
        }

        return $set;
    }

    public function playerFlagCount(int $playerId): int
    {
        if (! $this->usesFlagsTable()) {
            return count(array_filter($this->flagEntries(), fn ($entry) => $entry[1] === $playerId));
        }

        return DB::table('board_flags')->where('board_id', $this->id)->where('player_id', $playerId)->count();
    }

    public function addFlag(int $idx, int $playerId, int $placedAt, bool $detonated = false): void
    {
        if (! $this->usesFlagsTable()) {
            $entry = $detonated ? [$idx, $playerId, $placedAt, true] : [$idx, $playerId, $placedAt];
            $this->flagged = array_merge($this->flagEntries(), [$entry]);

            return;
        }

        DB::table('board_flags')->insert([
            'board_id' => $this->id,
            'idx' => $idx,
            'player_id' => $playerId,
            'placed_at' => $placedAt,
            'detonated' => $detonated,
            'is_mine' => isset($this->mineSet()[$idx]),
        ]);
        $this->flagsMemo = null;
    }

    public function removeFlag(int $idx): void
    {
        if (! $this->usesFlagsTable()) {
            $this->flagged = array_values(array_filter($this->flagEntries(), fn ($entry) => $entry[0] !== $idx));

            return;
        }

        DB::table('board_flags')->where('board_id', $this->id)->where('idx', $idx)->delete();
        $this->flagsMemo = null;
    }

    /**
     * Whether every mine has a flag on it.
     */
    public function allMinesFlagged(): bool
    {
        $mines = $this->mines ?? [];

        if ($this->usesFlagsTable()) {
            return DB::table('board_flags')->where('board_id', $this->id)->where('is_mine', true)->count() >= count($mines);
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
