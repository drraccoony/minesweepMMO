<?php

namespace Tests\Feature;

use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BackfillFlagAccuracyTest extends TestCase
{
    use RefreshDatabase;

    private function makePlayer(string $username, array $overrides = []): Player
    {
        return Player::create(array_merge([
            'username' => $username,
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ], $overrides));
    }

    private function makeBoard(array $overrides = []): GameBoard
    {
        return GameBoard::create(array_merge([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => true,
        ], $overrides));
    }

    public function test_credits_correct_flags_for_flags_sitting_on_real_mines(): void
    {
        $player = $this->makePlayer('veteranflagger');
        $this->makeBoard([
            'mines' => [0, 1, 2],
            'flagged' => [[0, $player->id, 1000], [1, $player->id, 1000], [5, $player->id, 1000]],
        ]);

        $this->artisan('game:backfill-flag-accuracy')->assertSuccessful();

        // Two flags (idx 0 and 1) are on real mines; idx 5 is not, so it earns nothing.
        $this->assertSame(2, $player->fresh()->correct_flags);
    }

    public function test_never_lowers_correct_flags_already_earned_organically(): void
    {
        $player = $this->makePlayer('alreadycredited', ['correct_flags' => 50]);
        $this->makeBoard([
            'mines' => [0],
            'flagged' => [[0, $player->id, 1000]],
        ]);

        $this->artisan('game:backfill-flag-accuracy')->assertSuccessful();

        $this->assertSame(50, $player->fresh()->correct_flags);
    }

    public function test_ignores_the_auto_placed_detonated_mine_marker(): void
    {
        $player = $this->makePlayer('unluckyplayer');
        $this->makeBoard([
            'mines' => [0],
            'flagged' => [[0, $player->id, 1000, true]],
        ]);

        $this->artisan('game:backfill-flag-accuracy')->assertSuccessful();

        $this->assertSame(0, $player->fresh()->correct_flags);
    }

    public function test_dry_run_previews_without_saving(): void
    {
        $player = $this->makePlayer('previewplayer');
        $this->makeBoard([
            'mines' => [0],
            'flagged' => [[0, $player->id, 1000]],
        ]);

        $this->artisan('game:backfill-flag-accuracy --dry-run')->assertSuccessful();

        $this->assertSame(0, $player->fresh()->correct_flags);
    }

    public function test_is_idempotent_across_repeated_runs(): void
    {
        $player = $this->makePlayer('rerunplayer');
        $this->makeBoard([
            'mines' => [0],
            'flagged' => [[0, $player->id, 1000]],
        ]);

        $this->artisan('game:backfill-flag-accuracy')->assertSuccessful();
        $this->artisan('game:backfill-flag-accuracy')->assertSuccessful();

        $this->assertSame(1, $player->fresh()->correct_flags);
    }

    public function test_finished_boards_are_not_considered_live(): void
    {
        $player = $this->makePlayer('wonboardplayer');
        $this->makeBoard([
            'status' => 'won',
            'mines' => [0],
            'flagged' => [[0, $player->id, 1000]],
        ]);

        $this->artisan('game:backfill-flag-accuracy')->assertSuccessful();

        $this->assertSame(0, $player->fresh()->correct_flags);
    }
}
