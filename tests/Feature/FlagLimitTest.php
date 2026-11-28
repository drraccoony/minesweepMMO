<?php

namespace Tests\Feature;

use App\Jobs\AutoUnflagCell;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FlagLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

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
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => true,
        ], $overrides));
    }

    public function test_default_flag_limit_matches_base_config_for_a_fresh_player(): void
    {
        $player = $this->makePlayer('freshplayer');

        $this->assertSame(config('game.flag_limit'), $player->flagLimit());
    }

    public function test_flag_limit_grows_with_lifetime_cells_revealed_and_correct_flags(): void
    {
        $player = $this->makePlayer('goodplayer', [
            'lifetime_cells_cleared' => 250 * 3,
            'correct_flags' => 5 * 2,
        ]);

        $expected = config('game.flag_limit')
            + 3 * config('game.flag_limit_cells_bonus')
            + 2 * config('game.flag_limit_correct_flags_bonus');

        $this->assertSame($expected, $player->flagLimit());
    }

    public function test_flag_limit_shrinks_for_incorrect_flags_but_never_below_the_floor(): void
    {
        $player = $this->makePlayer('badplayer', [
            'incorrect_flags' => 5 * 1000,
        ]);

        $this->assertSame(min(config('game.flag_limit'), config('game.flag_limit_min')), $player->flagLimit());
    }

    public function test_flagging_is_blocked_once_the_players_dynamic_limit_is_reached(): void
    {
        // Keep the limit small enough that the quota and the next flag fit on the board,
        // whatever GAME_FLAG_LIMIT is set to in the local environment.
        config(['game.flag_limit' => 20]);

        $player = $this->makePlayer('cappedplayer');
        $board = $this->makeBoard(['width' => 10, 'height' => 10, 'mine_count' => 0, 'mines' => []]);

        // Fill the player's flag quota directly.
        $limit = $player->flagLimit();
        $flagged = [];
        for ($i = 0; $i < $limit; $i++) {
            $flagged[] = [$i, $player->id, time()];
        }
        $board->update(['flagged' => $flagged]);

        $nextX = $limit % $board->width;
        $nextY = intdiv($limit, $board->width);
        $response = $this->withSession(['player_id' => $player->id])
            ->postJson("/game/flag/{$nextX}/{$nextY}");

        $response->assertJson(['ok' => false, 'reason' => 'flag_limit', 'limit' => $limit]);
    }

    public function test_a_flag_confirmed_on_a_mine_increments_correct_flags(): void
    {
        $player = $this->makePlayer('accurateflagger');
        $board = $this->makeBoard(['flagged' => [[0, $player->id, 1000]]]);

        (new AutoUnflagCell(0, $player->id, 1000, $board->id))->handle();

        $this->assertSame(1, $player->fresh()->correct_flags);
        $this->assertSame(0, $player->fresh()->incorrect_flags);
        $this->assertDatabaseHas('game_boards', ['id' => $board->id]);
        $this->assertContains([0, $player->id, 1000], $board->fresh()->flagged);
    }

    public function test_a_flag_disproven_after_ten_minutes_increments_incorrect_flags(): void
    {
        $player = $this->makePlayer('spamflagger');
        $board = $this->makeBoard(['mines' => [0], 'flagged' => [[1, $player->id, 1000]]]);

        (new AutoUnflagCell(1, $player->id, 1000, $board->id))->handle();

        $this->assertSame(0, $player->fresh()->correct_flags);
        $this->assertSame(1, $player->fresh()->incorrect_flags);
        $this->assertSame([], $board->fresh()->flagged);
    }
}
