<?php

namespace Tests\Feature;

use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BoardLeaderboardTest extends TestCase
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

    private function makeBoard(): GameBoard
    {
        return GameBoard::create([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'won',
            'is_current' => false,
        ]);
    }

    public function test_leaderboard_lists_scores_ranked_highest_first(): void
    {
        $board = $this->makeBoard();
        $top = $this->makePlayer('topscorer');
        $runnerUp = $this->makePlayer('runnerup');
        BoardScore::create(['board_id' => $board->id, 'player_id' => $top->id, 'score' => 100, 'cells_cleared' => 50]);
        BoardScore::create(['board_id' => $board->id, 'player_id' => $runnerUp->id, 'score' => 40, 'cells_cleared' => 20]);

        $response = $this->get(route('board.leaderboard', ['board' => $board->id]));

        $response->assertOk();
        $response->assertSeeInOrder(['topscorer', 'runnerup']);
    }

    public function test_leaderboard_handles_board_with_no_scores(): void
    {
        $board = $this->makeBoard();

        $response = $this->get(route('board.leaderboard', ['board' => $board->id]));

        $response->assertOk();
        $response->assertSee('No scores recorded for this board yet.');
    }

    public function test_profile_links_to_leaderboard_for_played_boards(): void
    {
        $board = $this->makeBoard();
        $player = $this->makePlayer('historyplayer');
        BoardScore::create(['board_id' => $board->id, 'player_id' => $player->id, 'score' => 15, 'cells_cleared' => 5]);

        $response = $this->get(route('player.profile', 'historyplayer'));

        $response->assertOk();
        $response->assertSee(route('board.leaderboard', ['board' => $board->id]), false);
    }

    public function test_leaderboard_links_to_a_viewable_preview_of_the_board(): void
    {
        $board = $this->makeBoard();
        $this->assertNull($board->preview_slug);

        $response = $this->get(route('board.leaderboard', ['board' => $board->id]));

        $response->assertOk();
        $board->refresh();
        $this->assertNotNull($board->preview_slug);
        $response->assertSee(route('board.preview', ['token' => $board->preview_slug]), false);

        $previewResponse = $this->get(route('board.preview', ['token' => $board->preview_slug]));
        $previewResponse->assertOk();
    }

    public function test_leaderboard_shows_mines_hit_from_the_stored_score_row(): void
    {
        $board = $this->makeBoard();
        $player = $this->makePlayer('minehitter');
        BoardScore::create(['board_id' => $board->id, 'player_id' => $player->id, 'score' => 5, 'cells_cleared' => 5, 'mines_hit' => 3]);

        $response = $this->get(route('board.leaderboard', ['board' => $board->id]));

        $response->assertOk();
        $response->assertSee('3');
    }

    public function test_leaderboard_shows_flags_placed_derived_from_board_state(): void
    {
        $board = $this->makeBoard();
        $board->update(['mines' => [1, 2], 'flagged' => [[1, 0], [2, 0]]]);
        $player = $this->makePlayer('flagger');
        $board->update(['flagged' => [[1, $player->id], [2, $player->id], [3, $player->id]]]);
        BoardScore::create(['board_id' => $board->id, 'player_id' => $player->id, 'score' => 0, 'cells_cleared' => 0]);

        $response = $this->get(route('board.leaderboard', ['board' => $board->id]));

        $response->assertOk();
        // 3 flagged cells attributed to this player, regardless of whether they were mines.
        $response->assertSeeInOrder(['flagger', '3']);
    }

    public function test_win_flag_bonus_helper_text_shown_only_when_a_score_has_one(): void
    {
        $board = $this->makeBoard();
        $player = $this->makePlayer('bonusplayer');
        BoardScore::create(['board_id' => $board->id, 'player_id' => $player->id, 'score' => 20, 'cells_cleared' => 10, 'win_flag_bonus' => 5]);

        $response = $this->get(route('board.leaderboard', ['board' => $board->id]));
        $response->assertOk();
        $response->assertSee('win-flag bonus');

        $plainBoard = $this->makeBoard();
        $plainPlayer = $this->makePlayer('noflagplayer');
        BoardScore::create(['board_id' => $plainBoard->id, 'player_id' => $plainPlayer->id, 'score' => 20, 'cells_cleared' => 10]);

        $plainResponse = $this->get(route('board.leaderboard', ['board' => $plainBoard->id]));
        $plainResponse->assertOk();
        $plainResponse->assertDontSee('win-flag bonus');
    }
}
