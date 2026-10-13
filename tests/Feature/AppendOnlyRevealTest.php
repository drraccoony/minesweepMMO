<?php

namespace Tests\Feature;

use App\Casts\PackedRevealedCast;
use App\Models\GameBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppendOnlyRevealTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, int>  $mines
     * @param  array<int, array{0: int, 1: int, 2?: int}>  $revealed
     */
    private function board(array $mines, array $revealed = []): GameBoard
    {
        return GameBoard::create([
            'width' => 5, 'height' => 5, 'mine_count' => count($mines),
            'mines' => $mines, 'revealed' => $revealed, 'flagged' => [],
            'status' => 'playing', 'is_current' => true,
        ]);
    }

    public function test_flood_reveal_appends_to_the_stored_buffer_without_losing_earlier_cells(): void
    {
        $board = $this->board([24], [[23, 1, 7]]);
        $before = $board->getRawOriginal('revealed');

        $new = $board->floodReveal(0, 0, 9);
        $board->save();

        $fresh = $board->fresh();
        $this->assertStringStartsWith($before, $fresh->getRawOriginal('revealed'));
        $this->assertCount(count($new) + 1, $fresh->revealed);
        $this->assertContains([23, 1, 7], $fresh->revealed);
        $this->assertSame(9, $fresh->revealed[1][2]);
    }

    public function test_count_map_matches_the_decoded_pairs(): void
    {
        $board = $this->board([24]);
        $board->floodReveal(0, 0, 3);

        $map = $board->revealedCountMap();
        foreach ($board->revealed as [$idx, $count]) {
            $this->assertSame($count, $map[$idx]);
        }
        $this->assertCount(count($board->revealed), $map);
    }

    public function test_a_legacy_fixed_buffer_is_converted_on_the_first_reveal(): void
    {
        $legacy = str_repeat(chr(PackedRevealedCast::UNREVEALED).pack('V', 0), 25);
        $legacy = chr(2).pack('V', 5).substr($legacy, 5);
        $board = $this->board([24]);
        $board->setRawAttributes(['revealed' => bin2hex($legacy)] + $board->getAttributes());

        $board->floodReveal(4, 0, 2);

        $this->assertTrue(PackedRevealedCast::isSparse($board->getAttributes()['revealed']));
        $this->assertContains([0, 2, 5], $board->revealed);
    }
}
