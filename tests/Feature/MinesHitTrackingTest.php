<?php

namespace Tests\Feature;

use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MinesHitTrackingTest extends TestCase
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

    /** A tiny board that's already generated, with cell (0,0) guaranteed to be a mine. */
    private function makeMinedBoard(array $overrides = []): GameBoard
    {
        return GameBoard::create(array_merge([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => false,
        ], $overrides));
    }

    public function test_hitting_a_mine_on_the_public_board_tracks_mines_hit(): void
    {
        $player = $this->makePlayer('publicminer');
        $board = $this->makeMinedBoard(['is_current' => true]);

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/game/reveal/0/0');

        $response->assertJson(['ok' => false, 'reason' => 'mine']);

        $this->assertDatabaseHas('board_scores', [
            'board_id' => $board->id,
            'player_id' => $player->id,
            'mines_hit' => 1,
        ]);

        // players.mines_hit (lifetime) still increments as before.
        $this->assertSame(1, $player->fresh()->mines_hit);
    }

    public function test_hitting_a_mine_in_a_private_room_tracks_mines_hit(): void
    {
        $player = $this->makePlayer('roomminer');
        $board = $this->makeMinedBoard(['slug' => 'mineroom1', 'owner_id' => $player->id]);

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/room/mineroom1/reveal/0/0');

        $response->assertJson(['ok' => false, 'reason' => 'mine']);

        $this->assertDatabaseHas('board_scores', [
            'board_id' => $board->id,
            'player_id' => $player->id,
            'mines_hit' => 1,
        ]);
    }

    public function test_a_second_mine_hit_after_the_cooldown_increments_mines_hit_further(): void
    {
        $player = $this->makePlayer('repeatminer');
        $board = $this->makeMinedBoard(['is_current' => true, 'mines' => [0, 1], 'mine_count' => 2]);

        // First hit already exists as a row via firstOrCreate — simulate it directly
        // to avoid juggling the mine-hit cooldown cache across two real requests.
        BoardScore::create(['board_id' => $board->id, 'player_id' => $player->id, 'mines_hit' => 1]);

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/game/reveal/1/0');

        $response->assertJson(['ok' => false, 'reason' => 'mine']);

        $this->assertDatabaseHas('board_scores', [
            'board_id' => $board->id,
            'player_id' => $player->id,
            'mines_hit' => 2,
        ]);
    }

    public function test_admin_new_game_snapshot_preserves_a_live_tracked_mines_hit_count(): void
    {
        $player = $this->makePlayer('rotatedminer');
        $board = $this->makeMinedBoard(['is_current' => true]);
        BoardScore::create(['board_id' => $board->id, 'player_id' => $player->id, 'mines_hit' => 1, 'score' => 0, 'cells_cleared' => 0]);
        $player->update(['score' => 25, 'cells_cleared' => 10]);

        $response = $this->withSession(['admin_authed' => true])->post(route('admin.new-game.store'), [
            'width' => 20,
            'height' => 10,
            'mine_pct' => 10,
        ]);

        $response->assertRedirect();

        // Score/cells_cleared get folded in by the rotation as usual, but the
        // mines_hit that was already tracked live must survive the upsert.
        $this->assertDatabaseHas('board_scores', [
            'board_id' => $board->id,
            'player_id' => $player->id,
            'score' => 25,
            'cells_cleared' => 10,
            'mines_hit' => 1,
        ]);
    }
}
