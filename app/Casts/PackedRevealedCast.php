<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * Packs `revealed` cells into a fixed-size binary buffer instead of a JSON
 * array that grows — and gets slower to decode/encode — for the life of a
 * board, holding the "current" public board's row lock longer with every
 * click as more of the board fills in.
 *
 * Buffer layout: `width * height * self::RECORD_SIZE` bytes, no delimiters.
 * For cell `idx` (`idx = y * width + x`, the same offset convention used
 * everywhere else in the app), the record at byte offset `idx * RECORD_SIZE`
 * is:
 *   - byte 0: adjacent-mine count 0-8, or `self::UNREVEALED` (0xFF) meaning
 *     "not revealed"
 *   - bytes 1-4: revealer player_id as unsigned 32-bit little-endian, 0 = none
 *
 * The buffer itself is stored hex-encoded (`bin2hex`) rather than as raw
 * bytes: PDO's pgsql driver sends string parameters as text over the wire,
 * and Postgres validates arbitrary byte values like 0xFF against the client
 * encoding (UTF-8) before it ever reaches the `bytea` column, rejecting them.
 * Hex text sidesteps that entirely and stays trivially portable across
 * Postgres/MySQL/SQLite — at 10 bytes/cell instead of 5, still a fixed cost
 * far below JSON's per-entry, ever-growing overhead.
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
    public const UNREVEALED = 0xFF;

    public const RECORD_SIZE = 5;

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    public function get($model, string $key, $value, array $attributes): array
    {
        return self::unpack($value, (int) ($attributes['width'] ?? $model->width), (int) ($attributes['height'] ?? $model->height));
    }

    /**
     * @param  array<int, array{0: int, 1: int, 2?: int}>|null  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set($model, string $key, $value, array $attributes): string
    {
        return self::pack($value ?? [], (int) ($attributes['width'] ?? $model->width), (int) ($attributes['height'] ?? $model->height));
    }

    /**
     * @param  array<int, array{0: int, 1: int, 2?: int}>  $pairs
     * @return string hex-encoded fixed-size buffer, safe to store as text on any DB engine
     */
    public static function pack(array $pairs, int $width, int $height): string
    {
        $area = $width * $height;
        $buffer = str_repeat(chr(self::UNREVEALED)."\x00\x00\x00\x00", $area);

        foreach ($pairs as $entry) {
            $idx = (int) $entry[0];
            if ($idx < 0 || $idx >= $area) {
                continue;
            }

            $count = min((int) $entry[1], self::UNREVEALED - 1);
            $playerId = (int) ($entry[2] ?? 0);

            $offset = $idx * self::RECORD_SIZE;
            $record = pack('CV', $count, $playerId);
            for ($i = 0; $i < self::RECORD_SIZE; $i++) {
                $buffer[$offset + $i] = $record[$i];
            }
        }

        return bin2hex($buffer);
    }

    /**
     * @param  ?string  $hex  hex-encoded buffer as produced by pack()
     * @return array<int, array{0: int, 1: int, 2: int}>
     */
    public static function unpack(?string $hex, int $width, int $height): array
    {
        if (empty($hex)) {
            return [];
        }

        $buffer = hex2bin($hex);
        $area = $width * $height;
        $pairs = [];

        for ($idx = 0; $idx < $area; $idx++) {
            $offset = $idx * self::RECORD_SIZE;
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
