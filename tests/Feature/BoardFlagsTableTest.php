<?php

namespace Tests\Feature;

use App\Jobs\AutoUnflagCell;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BoardFlagsTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Queue::fake(); // the sync driver would run the delayed AutoUnflagCell job immediately
    }

    private function makePlayer(string $username): Player
    {
        return Player::create([
            'username' => $username,
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
    }

    /**
     * @param  array<int, int>  $mines
     */
    private function board(array $mines, string $status = 'playing'): GameBoard
    {
        return GameBoard::create([
            'cells_table' => true,
            'flags_table' => true,
            'width' => 5, 'height' => 5, 'mine_count' => count($mines),
            'mines' => $mines, 'revealed' => [], 'flagged' => [],
            'status' => $status, 'is_current' => true,
        ]);
    }

    private function flagRows(GameBoard $board): int
    {
        return DB::table('board_flags')->where('board_id', $board->id)->count();
    }

    public function test_new_public_boards_use_the_flags_table(): void
    {
        $this->assertTrue(GameBoard::createFresh(10, 10, 5)->fresh()->usesFlagsTable());
    }

    public function test_flag_endpoint_places_and_removes_a_flag_as_a_row(): void
    {
        $player = $this->makePlayer('flagger');
        $board = $this->board([24]);

        $this->withSession(['player_id' => $player->id])->postJson('/game/flag/1/1')->assertJson(['ok' => true, 'flagged' => true]);
        $this->assertSame(1, $this->flagRows($board));
        $this->assertSame([[6, $player->id]], array_map(fn ($e) => [$e[0], $e[1]], $board->fresh()->flagged));

        $this->withSession(['player_id' => $player->id])->postJson('/game/flag/1/1')->assertJson(['ok' => true, 'flagged' => false]);
        $this->assertSame(0, $this->flagRows($board));
    }

    public function test_only_the_owner_can_remove_a_flag_and_detonated_flags_are_permanent(): void
    {
        $owner = $this->makePlayer('owner');
        $other = $this->makePlayer('other');
        $board = $this->board([24]);
        $board->addFlag(6, $owner->id, time());
        $board->addFlag(7, $owner->id, time(), true);

        $this->withSession(['player_id' => $other->id])->postJson('/game/flag/1/1')->assertJson(['ok' => false, 'reason' => 'not_owner']);
        $this->withSession(['player_id' => $owner->id])->postJson('/game/flag/2/1')->assertJson(['ok' => false, 'reason' => 'detonated_mine']);
        $this->assertSame(2, $this->flagRows($board));
    }

    public function test_the_per_player_flag_limit_counts_rows(): void
    {
        config(['game.flag_limit' => 2]);
        $player = $this->makePlayer('capped');
        $board = $this->board([24]);
        $board->addFlag(0, $player->id, time());
        $board->addFlag(1, $player->id, time());

        $this->withSession(['player_id' => $player->id])->postJson('/game/flag/2/0')
            ->assertJson(['ok' => false, 'reason' => 'flag_limit', 'limit' => $player->flagLimit()]);
    }

    public function test_flood_reveal_does_not_cross_flagged_cells(): void
    {
        $board = $this->board([24]);
        $board->addFlag(1, 1, time());

        $revealed = $board->floodReveal(0, 0, 1);

        $this->assertNotContains(1, array_column($revealed, 0));
    }

    public function test_flagging_the_last_mine_after_everything_is_revealed_wins(): void
    {
        $player = $this->makePlayer('winner');
        $board = $this->board([24]);
        $board->floodReveal(0, 0, $player->id);
        $board->save();
        $this->assertSame('playing', $board->fresh()->status);

        $this->withSession(['player_id' => $player->id])->postJson('/game/flag/4/4')->assertJson(['ok' => true, 'status' => 'won']);

        $this->assertSame('won', $board->fresh()->status);
    }

    public function test_a_flag_placed_before_the_first_click_is_reconciled_when_mines_are_generated(): void
    {
        $player = $this->makePlayer('early');
        $board = $this->board([], 'new');
        $board->addFlag(12, $player->id, time());
        $this->assertSame(0, DB::table('board_flags')->where('is_mine', true)->count());

        $board->mine_count = 24;
        $board->generateMines(0, 0);

        $this->assertSame(
            in_array(12, $board->mines, true) ? 1 : 0,
            DB::table('board_flags')->where('board_id', $board->id)->where('is_mine', true)->count()
        );
    }

    public function test_hitting_a_mine_leaves_a_detonated_flag_row(): void
    {
        $player = $this->makePlayer('unlucky');
        $board = $this->board([24]);

        $this->withSession(['player_id' => $player->id])->postJson('/game/reveal/4/4')->assertJson(['ok' => false, 'reason' => 'mine']);

        $row = DB::table('board_flags')->where('board_id', $board->id)->first();
        $this->assertSame(24, $row->idx);
        $this->assertTrue((bool) $row->detonated);
        $this->assertTrue((bool) $row->is_mine);
    }

    public function test_chord_counts_flags_from_the_table(): void
    {
        $player = $this->makePlayer('chorder');
        $board = $this->board([0]);
        DB::table('board_cells')->insert(['board_id' => $board->id, 'idx' => 12, 'count' => 1, 'player_id' => 0]);
        $board->update(['revealed_count' => 1]);
        $board->addFlag(18, $player->id, time());

        $this->withSession(['player_id' => $player->id])->postJson('/game/chord/2/2')->assertJson(['ok' => true]);

        $this->assertGreaterThan(1, DB::table('board_cells')->where('board_id', $board->id)->count());
    }

    public function test_auto_unflag_removes_a_wrong_flag_but_keeps_a_correct_one(): void
    {
        $player = $this->makePlayer('autoflagger');
        $board = $this->board([24]);
        $board->addFlag(3, $player->id, 1000);
        $board->addFlag(24, $player->id, 1000);

        (new AutoUnflagCell(3, $player->id, 1000, $board->id))->handle();
        (new AutoUnflagCell(24, $player->id, 1000, $board->id))->handle();

        $this->assertNull($board->fresh()->flagEntry(3));
        $this->assertNotNull($board->fresh()->flagEntry(24));
        $this->assertSame(1, $player->fresh()->correct_flags);
        $this->assertSame(1, $player->fresh()->incorrect_flags);
    }

    public function test_game_state_lists_table_backed_flags(): void
    {
        $player = $this->makePlayer('viewer');
        $board = $this->board([24]);
        $board->addFlag(6, $player->id, 1234);
        $board->save();

        $flagged = $this->withSession(['player_id' => $player->id])->getJson('/game/state')->json('flagged');

        $this->assertSame([[6, '#3b82f6', 'viewer', false, 1234]], $flagged);
    }

    public function test_deleting_a_board_removes_its_flags_and_assigning_flags_is_rejected(): void
    {
        $board = $this->board([24]);
        $board->addFlag(1, 1, time());

        $board->delete();
        $this->assertSame(0, DB::table('board_flags')->count());

        $this->expectException(\LogicException::class);
        $this->board([24])->flagged = [[1, 1, 0]];
    }

    public function test_legacy_json_flags_are_unchanged_on_old_boards(): void
    {
        $player = $this->makePlayer('legacy');
        $board = GameBoard::create([
            'width' => 5, 'height' => 5, 'mine_count' => 1, 'mines' => [24], 'revealed' => [], 'flagged' => [],
            'status' => 'playing', 'is_current' => true,
        ]);

        $this->withSession(['player_id' => $player->id])->postJson('/game/flag/1/1')->assertJson(['ok' => true, 'flagged' => true]);

        $this->assertSame(0, DB::table('board_flags')->count());
        $this->assertSame(6, $board->fresh()->flagged[0][0]);
    }
}
