<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * Packs `revealed` cells into a compact binary buffer instead of a JSON array
 * — sized by how many cells are actually revealed, not by board area, so an
 * early- or mid-game board (the vast majority of a board's lifetime) stays
 * cheap to encode/decode on every single click.
 *
 * Buffer layout: a 1-byte `self::SPARSE_MARKER` header, then one 9-byte
 * record per revealed cell, in no particular order:
 *   - bytes 0-3: cell idx (`idx = y * width + x`) as unsigned 32-bit little-endian
 *   - byte 4: adjacent-mine count 0-8
 *   - bytes 5-8: revealer player_id as unsigned 32-bit little-endian, 0 = none
 *
 * The buffer is stored hex-encoded (`bin2hex`) rather than as raw bytes:
 * PDO's pgsql driver sends string parameters as text over the wire, and
 * Postgres validates arbitrary byte values against the client encoding
 * (UTF-8) before it ever reaches the `bytea` column, rejecting them. Hex
 * text sidesteps that entirely and stays trivially portable across
 * Postgres/MySQL/SQLite.
 *
 * A previous version of this cast used a fixed-size buffer addressed
 * positionally by idx (`width * height * 5` bytes, always, however few
 * cells were actually revealed) to get O(1) lookups. In practice that traded
 * a real problem (JSON parsing cost growing across a board's life) for a
 * worse one: every board, even one with a single revealed cell, paid the
 * full board-area encode/decode cost on every click. `self::SPARSE_MARKER`
 * (a byte value no legacy record could start with — legacy byte 0 is always
 * a count 0-8 or the legacy `0xFF` "unrevealed" sentinel) lets `unpack()`
 * tell the two formats apart, so already-migrated rows keep decoding
 * correctly while every new write uses the sparse layout.
 *
 * `get()`/`set()` still deal in the `[[idx, count, player_id], ...]` array
 * shape every consumer (GameController, BoardController,
 * BoardPreviewController, AdminController, Player::applyWinFlagBonuses,
 * BackfillBoardScores, BotPlay) already expects, so this is a drop-in
 * replacement for the previous `'array'` cast — nothing else needs to change.
 *
 * @implements CastsAttributes<array<int, array{0: int, 1: int, 2: int}>, array<int, array{0: int, 1: int, 2?: int}>>
 */
class PackedRevealedCast implements CastsAttributes
{
    /** Legacy fixed-buffer format's "not revealed" sentinel byte. */
    public const UNREVEALED = 0xFF;

    /** Legacy fixed-buffer format's per-cell record size, in bytes. */
    public const LEGACY_RECORD_SIZE = 5;

    /**
     * Leading byte identifying the current sparse format. Chosen outside
     * {0..8, 0xFF} so it can never be mistaken for the first byte of a
     * legacy fixed-buffer record.
     */
    public const SPARSE_MARKER = 0xFE;

    /** Sparse format's per-entry record size, in bytes (idx + count + player_id). */
    public const SPARSE_RECORD_SIZE = 9;

    /**
     * Per-model memoization of the last decoded value, keyed by model
     * instance so unrelated boards never share a cache slot. A single reveal
     * request reads `$board->revealed` several times (already-revealed
     * checks, flood-reveal, win check) before writing it once; custom cast
     * classes aren't covered by Eloquent's built-in attribute-cast cache
     * (that only applies when `get()` returns an object), so without this
     * every one of those reads re-parsed the buffer from scratch.
     *
     * @var \WeakMap<object, array{0: ?string, 1: array<int, array{0: int, 1: int, 2: int}>}>|null
     */
    private static ?\WeakMap $cache = null;

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    public function get($model, string $key, $value, array $attributes): array
    {
        // Table-backed boards keep their cells in `board_cells`, not in this column.
        if (! empty($attributes['cells_table'])) {
            return $model->revealedCellTriplets();
        }

        self::$cache ??= new \WeakMap;

        $cached = self::$cache[$model] ?? null;
        if ($cached !== null && $cached[0] === $value) {
            return $cached[1];
        }

        $result = self::unpack($value, (int) ($attributes['width'] ?? $model->width), (int) ($attributes['height'] ?? $model->height));
        self::$cache[$model] = [$value, $result];

        return $result;
    }

    /**
     * @param  array<int, array{0: int, 1: int, 2?: int}>|null  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set($model, string $key, $value, array $attributes): string
    {
        if (! empty($attributes['cells_table'])) {
            if (! empty($value)) {
                throw new \LogicException('Revealed cells of a table-backed board are stored in board_cells; reveal through GameBoard::floodReveal().');
            }

            return self::pack([], 0, 0);
        }

        return self::pack($value ?? [], (int) ($attributes['width'] ?? $model->width), (int) ($attributes['height'] ?? $model->height));
    }

    /**
     * @param  array<int, array{0: int, 1: int, 2?: int}>  $pairs
     * @return string hex-encoded sparse buffer, safe to store as text on any DB engine
     */
    public static function pack(array $pairs, int $width, int $height): string
    {
        $area = $width * $height;
        $buffer = chr(self::SPARSE_MARKER);

        foreach ($pairs as $entry) {
            $idx = (int) $entry[0];
            if ($idx < 0 || $idx >= $area) {
                continue;
            }

            $count = min((int) $entry[1], 8);
            $playerId = (int) ($entry[2] ?? 0);

            $buffer .= pack('VCV', $idx, $count, $playerId);
        }

        return bin2hex($buffer);
    }

    /**
     * @param  ?string  $hex  hex-encoded buffer as produced by pack(), current or legacy format
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    public static function unpack(?string $hex, int $width, int $height): array
    {
        if (empty($hex)) {
            return [];
        }

        $buffer = hex2bin($hex);
        if ($buffer === false || $buffer === '') {
            return [];
        }

        if (ord($buffer[0]) === self::SPARSE_MARKER) {
            return self::unpackSparse($buffer);
        }

        return self::unpackLegacyFixed($buffer, $width, $height);
    }

    /**
     * Decode straight to an `idx => adjacent-mine count` map, skipping the
     * per-cell `[idx, count, player_id]` arrays — all the reveal hot path
     * needs for already-revealed checks and flood-fill, and far cheaper in
     * time and memory on a large board.
     *
     * @return array<int, int>
     */
    public static function countMap(?string $hex, int $width, int $height): array
    {
        if (empty($hex)) {
            return [];
        }

        $buffer = hex2bin($hex);
        if ($buffer === false || $buffer === '') {
            return [];
        }

        $map = [];
        if (ord($buffer[0]) !== self::SPARSE_MARKER) {
            foreach (self::unpackLegacyFixed($buffer, $width, $height) as [$idx, $count]) {
                $map[$idx] = $count;
            }

            return $map;
        }

        $len = strlen($buffer);
        for ($offset = 1; $offset + self::SPARSE_RECORD_SIZE <= $len; $offset += self::SPARSE_RECORD_SIZE) {
            $record = unpack('Vidx/Ccount', $buffer, $offset);
            $map[$record['idx']] = $record['count'];
        }

        return $map;
    }

    /**
     * Whether the hex buffer is in the current sparse (append-friendly) format.
     */
    public static function isSparse(?string $hex): bool
    {
        return $hex !== null && str_starts_with($hex, bin2hex(chr(self::SPARSE_MARKER)));
    }

    /**
     * Encode records for appending to an existing sparse buffer (no marker header).
     *
     * @param  array<int, array{0: int, 1: int, 2?: int}>  $pairs
     */
    public static function packRecords(array $pairs): string
    {
        $buffer = '';
        foreach ($pairs as $entry) {
            $buffer .= pack('VCV', (int) $entry[0], min((int) $entry[1], 8), (int) ($entry[2] ?? 0));
        }

        return bin2hex($buffer);
    }

    /**
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    private static function unpackSparse(string $buffer): array
    {
        $pairs = [];
        $len = strlen($buffer);

        for ($offset = 1; $offset + self::SPARSE_RECORD_SIZE <= $len; $offset += self::SPARSE_RECORD_SIZE) {
            $record = unpack('Vidx/Ccount/VplayerId', $buffer, $offset);
            $pairs[] = [$record['idx'], $record['count'], $record['playerId']];
        }

        return $pairs;
    }

    /**
     * Decodes a buffer written by the previous fixed-size, area-addressed
     * format, so rows migrated before this change keep working until they're
     * next saved (at which point they're rewritten in the sparse format).
     *
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    private static function unpackLegacyFixed(string $buffer, int $width, int $height): array
    {
        $area = $width * $height;
        $pairs = [];

        for ($idx = 0; $idx < $area; $idx++) {
            $offset = $idx * self::LEGACY_RECORD_SIZE;
            if (! isset($buffer[$offset])) {
                break;
            }
            $count = ord($buffer[$offset]);
            if ($count === self::UNREVEALED) {
                continue;
            }

            $playerId = unpack('V', $buffer, $offset + 1)[1];
            $pairs[] = [$idx, $count, $playerId];
        }

        return $pairs;
    }
}
