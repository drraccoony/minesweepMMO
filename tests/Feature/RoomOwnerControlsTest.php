<?php

namespace Tests\Feature;

use App\Models\BoardScore;
use App\Models\GameBoard;
use App\Models\Player;
use App\Models\RoomBan;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RoomOwnerControlsTest extends TestCase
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

    private function makeRoom(Player $owner, string $slug = 'testroom1'): GameBoard
    {
        return GameBoard::create([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => false,
            'slug' => $slug,
            'owner_id' => $owner->id,
        ]);
    }

    // ── End game early ──────────────────────────────────────────────────────

    public function test_owner_can_end_the_game_early(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/end");

        $response->assertOk();
        $response->assertJson(['ok' => true]);
        $this->assertSame('ended', $board->fresh()->status);
    }

    public function test_non_owner_cannot_end_the_game(): void
    {
        $owner = $this->makePlayer('owner');
        $intruder = $this->makePlayer('intruder');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $intruder->id])
            ->postJson("/room/{$board->slug}/end");

        $response->assertStatus(403);
        $this->assertSame('playing', $board->fresh()->status);
    }

    public function test_reveal_is_blocked_once_the_room_owner_ends_the_game(): void
    {
        $owner = $this->makePlayer('owner');
        $player = $this->makePlayer('player');
        $board = $this->makeRoom($owner);

        $this->withSession(['player_id' => $owner->id])->postJson("/room/{$board->slug}/end");

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson("/room/{$board->slug}/reveal/0/0");

        $response->assertJson(['ok' => false, 'reason' => 'game_over']);
    }

    // ── Delete room ─────────────────────────────────────────────────────────

    public function test_owner_can_delete_the_room(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);
        BoardScore::create(['board_id' => $board->id, 'player_id' => $owner->id, 'score' => 5]);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/delete");

        $response->assertOk();
        $response->assertJson(['ok' => true]);
        $this->assertDatabaseMissing('game_boards', ['id' => $board->id]);
        $this->assertDatabaseMissing('board_scores', ['board_id' => $board->id]);
    }

    public function test_non_owner_cannot_delete_the_room(): void
    {
        $owner = $this->makePlayer('owner');
        $intruder = $this->makePlayer('intruder');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $intruder->id])
            ->postJson("/room/{$board->slug}/delete");

        $response->assertStatus(403);
        $this->assertDatabaseHas('game_boards', ['id' => $board->id]);
    }

    // ── Regenerate board ────────────────────────────────────────────────────

    public function test_owner_can_regenerate_the_board(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);
        $board->update([
            'mines' => [1, 2, 3],
            'revealed' => [[0, 1, $owner->id]],
            'flagged' => [[1, $owner->id]],
        ]);
        BoardScore::create(['board_id' => $board->id, 'player_id' => $owner->id, 'score' => 42]);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/regenerate");

        $response->assertOk();
        $response->assertJson(['ok' => true]);

        $fresh = $board->fresh();
        $this->assertSame('new', $fresh->status);
        $this->assertSame([], $fresh->mines);
        $this->assertSame([], $fresh->revealed);
        $this->assertSame([], $fresh->flagged);
        $this->assertSame(20, $fresh->width);
        $this->assertSame(10, $fresh->height);
        $this->assertDatabaseMissing('board_scores', ['board_id' => $board->id]);
    }

    public function test_non_owner_cannot_regenerate_the_board(): void
    {
        $owner = $this->makePlayer('owner');
        $intruder = $this->makePlayer('intruder');
        $board = $this->makeRoom($owner);
        $board->update(['mines' => [1, 2, 3]]);

        $response = $this->withSession(['player_id' => $intruder->id])
            ->postJson("/room/{$board->slug}/regenerate");

        $response->assertStatus(403);
        $this->assertSame([1, 2, 3], $board->fresh()->mines);
    }

    // ── Chording toggle ─────────────────────────────────────────────────────

    public function test_owner_can_toggle_chording_for_the_room(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);
        $this->assertTrue($board->fresh()->chording_enabled);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/toggle-chording");

        $response->assertOk();
        $response->assertJson(['ok' => true, 'enabled' => false]);
        $this->assertFalse($board->fresh()->chording_enabled);

        $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/toggle-chording");
        $this->assertTrue($board->fresh()->chording_enabled);
    }

    public function test_non_owner_cannot_toggle_chording(): void
    {
        $owner = $this->makePlayer('owner');
        $intruder = $this->makePlayer('intruder');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $intruder->id])
            ->postJson("/room/{$board->slug}/toggle-chording");

        $response->assertStatus(403);
        $this->assertTrue($board->fresh()->chording_enabled);
    }

    // ── Kick player ──────────────────────────────────────────────────────────

    public function test_owner_can_kick_a_player_from_the_room(): void
    {
        $owner = $this->makePlayer('owner');
        $target = $this->makePlayer('target');
        $board = $this->makeRoom($owner);
        $target->update(['current_board_id' => $board->id]);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/kick", ['player_id' => $target->id]);

        $response->assertOk();
        $response->assertJson(['ok' => true]);
        $this->assertDatabaseHas('room_bans', ['board_id' => $board->id, 'player_id' => $target->id]);
        $this->assertNull($target->fresh()->current_board_id);
    }

    public function test_a_kicked_player_cannot_reveal_cells_in_that_room(): void
    {
        $owner = $this->makePlayer('owner');
        $target = $this->makePlayer('target');
        $board = $this->makeRoom($owner);
        RoomBan::create(['board_id' => $board->id, 'player_id' => $target->id]);

        $response = $this->withSession(['player_id' => $target->id])
            ->postJson("/room/{$board->slug}/reveal/0/0");

        $response->assertStatus(403);
        $response->assertJson(['ok' => false, 'reason' => 'kicked']);
    }

    public function test_owner_cannot_kick_themselves(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/kick", ['player_id' => $owner->id]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('room_bans', ['board_id' => $board->id, 'player_id' => $owner->id]);
    }

    public function test_non_owner_cannot_kick_players(): void
    {
        $owner = $this->makePlayer('owner');
        $intruder = $this->makePlayer('intruder');
        $target = $this->makePlayer('target');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $intruder->id])
            ->postJson("/room/{$board->slug}/kick", ['player_id' => $target->id]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('room_bans', ['board_id' => $board->id, 'player_id' => $target->id]);
    }

    // ── Rename room ──────────────────────────────────────────────────────────

    public function test_owner_can_rename_the_room(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/rename", ['name' => 'Friday Night Sweep']);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'name' => 'Friday Night Sweep']);
        $this->assertSame('Friday Night Sweep', $board->fresh()->name);
    }

    public function test_owner_can_clear_the_room_name(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);
        $board->update(['name' => 'Old Name']);

        $response = $this->withSession(['player_id' => $owner->id])
            ->postJson("/room/{$board->slug}/rename", ['name' => '']);

        $response->assertOk();
        $this->assertNull($board->fresh()->name);
    }

    public function test_non_owner_cannot_rename_the_room(): void
    {
        $owner = $this->makePlayer('owner');
        $intruder = $this->makePlayer('intruder');
        $board = $this->makeRoom($owner);

        $response = $this->withSession(['player_id' => $intruder->id])
            ->postJson("/room/{$board->slug}/rename", ['name' => 'Hijacked']);

        $response->assertStatus(403);
        $this->assertNull($board->fresh()->name);
    }

    // ── Unauthenticated ──────────────────────────────────────────────────────

    public function test_unauthenticated_requests_are_rejected_for_all_owner_actions(): void
    {
        $owner = $this->makePlayer('owner');
        $board = $this->makeRoom($owner);

        foreach (['end', 'delete', 'regenerate', 'toggle-chording', 'rename'] as $action) {
            $response = $this->postJson("/room/{$board->slug}/{$action}");
            $response->assertStatus(401);
        }

        $response = $this->postJson("/room/{$board->slug}/kick", ['player_id' => $owner->id]);
        $response->assertStatus(401);
    }
}
