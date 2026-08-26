<?php

namespace Tests\Feature;

use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PublicGameHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function makePlayer(string $username): Player
    {
        return Player::create([
            'username' => $username,
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
    }

    public function test_starting_a_new_public_game_snapshots_participant_scores_into_board_history(): void
    {
        $oldBoard = GameBoard::createFresh(20, 10, 10);
        $player = $this->makePlayer('publicplayer');
        $player->update(['score' => 42, 'cells_cleared' => 30, 'win_flag_bonus' => 2]);

        $response = $this->withSession(['admin_authed' => true])->post(route('admin.new-game.store'), [
            'width' => 20,
            'height' => 10,
            'mine_pct' => 10,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('board_scores', [
            'board_id' => $oldBoard->id,
            'player_id' => $player->id,
            'score' => 42,
            'cells_cleared' => 30,
            'win_flag_bonus' => 2,
        ]);

        // Lifetime totals still get folded in and the live score resets as before.
        $player->refresh();
        $this->assertSame(0, $player->score);
        $this->assertSame(0, $player->cells_cleared);
        $this->assertSame(42, $player->lifetime_score);
    }

    public function test_players_who_did_not_participate_get_no_board_score_row(): void
    {
        $oldBoard = GameBoard::createFresh(20, 10, 10);
        $bystander = $this->makePlayer('bystander');

        $this->withSession(['admin_authed' => true])->post(route('admin.new-game.store'), [
            'width' => 20,
            'height' => 10,
            'mine_pct' => 10,
        ]);

        $this->assertDatabaseMissing('board_scores', [
            'board_id' => $oldBoard->id,
            'player_id' => $bystander->id,
        ]);
    }

    public function test_profile_shows_public_game_history_after_a_new_game_starts(): void
    {
        GameBoard::createFresh(20, 10, 10);
        $player = $this->makePlayer('historicplayer');
        $player->update(['score' => 15, 'cells_cleared' => 8]);

        $this->withSession(['admin_authed' => true])->post(route('admin.new-game.store'), [
            'width' => 20,
            'height' => 10,
            'mine_pct' => 10,
        ]);

        $response = $this->get(route('player.profile', 'historicplayer'));

        $response->assertOk();
        $boardId = BoardScore::where('player_id', $player->id)->value('board_id');
        $response->assertSee(route('board.leaderboard', ['board' => $boardId]), false);

        // A superseded public board is never still "Active" in the history table.
        $response->assertSee('Past');
        $response->assertDontSee('Active');
    }

    public function test_profile_shows_the_players_rank_on_each_public_board(): void
    {
        $oldBoard = GameBoard::createFresh(20, 10, 10);
        $leader = $this->makePlayer('leader');
        $leader->update(['score' => 100, 'cells_cleared' => 50]);
        $runnerUp = $this->makePlayer('runnerup');
        $runnerUp->update(['score' => 40, 'cells_cleared' => 20]);

        $this->withSession(['admin_authed' => true])->post(route('admin.new-game.store'), [
            'width' => 20,
            'height' => 10,
            'mine_pct' => 10,
        ]);

        $response = $this->get(route('player.profile', 'runnerup'));

        $response->assertOk();
        $response->assertSee('#2');

        $this->assertDatabaseHas('board_scores', [
            'board_id' => $oldBoard->id,
            'player_id' => $leader->id,
            'score' => 100,
        ]);
    }
}
