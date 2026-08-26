<?php

namespace Tests\Feature;

use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BackfillBoardScoresTest extends TestCase
{
    use RefreshDatabase;

    private function makePlayer(string $username): Player
    {
        return Player::create([
            'username' => $username,
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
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
            'is_current' => false,
        ], $overrides));
    }

    public function test_reconstructs_cells_cleared_and_the_milestone_bonus(): void
    {
        $player = $this->makePlayer('reconstructed');
        // 7 cells revealed by this player -> bonus = floor(7/5)*3 = 3, score = 10
        $board = $this->makeBoard(['revealed' => [
            [0, 1, $player->id], [1, 1, $player->id], [2, 1, $player->id],
            [3, 1, $player->id], [4, 1, $player->id], [5, 1, $player->id], [6, 1, $player->id],
        ]]);

        $this->artisan('game:backfill-board-scores')->assertSuccessful();

        $this->assertDatabaseHas('board_scores', [
            'board_id' => $board->id,
            'player_id' => $player->id,
            'cells_cleared' => 7,
            'score' => 10,
            'win_flag_bonus' => 0,
        ]);
    }

    public function test_reconstructs_win_flag_bonus_only_for_won_boards(): void
    {
        $player = $this->makePlayer('flagger');
        $wonBoard = $this->makeBoard([
            'status' => 'won',
            'mines' => [5, 9],
            'flagged' => [[5, $player->id], [9, $player->id], [3, $player->id]],
        ]);
        $playingBoard = $this->makeBoard([
            'status' => 'playing',
            'mines' => [5, 9],
            'flagged' => [[5, $player->id], [9, $player->id]],
        ]);

        $this->artisan('game:backfill-board-scores')->assertSuccessful();

        // Won board: 2 valid flags on mines (idx 3 wasn't a mine, doesn't count).
        $this->assertDatabaseHas('board_scores', [
            'board_id' => $wonBoard->id,
            'player_id' => $player->id,
            'cells_cleared' => 0,
            'win_flag_bonus' => 2,
            'score' => 2,
        ]);

        // Not won -> flags never scored, no row at all (nothing else to recover).
        $this->assertDatabaseMissing('board_scores', ['board_id' => $playingBoard->id]);
    }

    public function test_skips_boards_that_already_have_scores(): void
    {
        $player = $this->makePlayer('already-scored');
        $board = $this->makeBoard(['revealed' => [[0, 1, $player->id]]]);
        BoardScore::create(['board_id' => $board->id, 'player_id' => $player->id, 'score' => 999, 'cells_cleared' => 999]);

        $this->artisan('game:backfill-board-scores')->assertSuccessful();

        // Untouched — the real snapshot wasn't overwritten with a reconstruction.
        $this->assertDatabaseHas('board_scores', ['board_id' => $board->id, 'player_id' => $player->id, 'score' => 999]);
        $this->assertSame(1, BoardScore::where('board_id', $board->id)->count());
    }

    public function test_skips_private_rooms_and_the_current_board(): void
    {
        $player = $this->makePlayer('roomplayer');
        $room = $this->makeBoard(['slug' => 'aroom123', 'revealed' => [[0, 1, $player->id]]]);
        $current = $this->makeBoard(['is_current' => true, 'revealed' => [[0, 1, $player->id]]]);

        $this->artisan('game:backfill-board-scores')->assertSuccessful();

        $this->assertDatabaseMissing('board_scores', ['board_id' => $room->id]);
        $this->assertDatabaseMissing('board_scores', ['board_id' => $current->id]);
    }

    public function test_dry_run_reports_without_writing(): void
    {
        $player = $this->makePlayer('dryrun');
        $board = $this->makeBoard(['revealed' => [[0, 1, $player->id]]]);

        $this->artisan('game:backfill-board-scores', ['--dry-run' => true])->assertSuccessful();

        $this->assertDatabaseMissing('board_scores', ['board_id' => $board->id]);
    }

    public function test_ignores_unattributed_legacy_reveals(): void
    {
        // player_id 0 (or missing) predates per-cell attribution and can't be recovered.
        $board = $this->makeBoard(['revealed' => [[0, 1, 0], [1, 1]]]);

        $this->artisan('game:backfill-board-scores')->assertSuccessful();

        $this->assertDatabaseMissing('board_scores', ['board_id' => $board->id]);
    }
}
