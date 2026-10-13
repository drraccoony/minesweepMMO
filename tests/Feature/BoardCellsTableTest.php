<?php

namespace Tests\Feature;

use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BoardCellsTableTest extends TestCase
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

    /**
     * @param  array<int, int>  $mines
     */
    private function tableBoard(array $mines, int $width = 5, int $height = 5): GameBoard
    {
        return GameBoard::create([
            'cells_table' => true,
            'width' => $width, 'height' => $height, 'mine_count' => count($mines),
            'mines' => $mines, 'revealed' => [], 'flagged' => [],
            'status' => 'playing', 'is_current' => true,
        ]);
    }

    public function test_new_public_boards_use_the_cells_table(): void
    {
        $this->assertTrue(GameBoard::createFresh(10, 10, 5)->fresh()->usesCellsTable());
        $this->assertFalse(GameBoard::create([
            'width' => 5, 'height' => 5, 'mine_count' => 0, 'mines' => [], 'revealed' => [], 'flagged' => [],
            'status' => 'new', 'is_current' => false,
        ])->fresh()->usesCellsTable());
    }

    public function test_flood_reveal_writes_rows_and_matches_the_legacy_result(): void
    {
        $mines = [24, 20];
        $table = $this->tableBoard($mines);
        $legacy = GameBoard::create([
            'width' => 5, 'height' => 5, 'mine_count' => 2, 'mines' => $mines, 'revealed' => [], 'flagged' => [],
            'status' => 'playing', 'is_current' => false,
        ]);

        $fromTable = $table->floodReveal(0, 0, 9);
        $fromLegacy = $legacy->floodReveal(0, 0, 9);

        $this->assertEqualsCanonicalizing($fromLegacy, $fromTable);
        $this->assertSame(count($fromTable), DB::table('board_cells')->where('board_id', $table->id)->count());
        $this->assertSame(count($fromTable), $table->revealed_count);
        $this->assertEqualsCanonicalizing(
            array_map(fn ($p) => [$p[0], $p[1], 9], $fromTable),
            $table->revealed
        );
    }

    public function test_flood_reveal_does_not_re_reveal_existing_cells_or_cross_flags(): void
    {
        $board = $this->tableBoard([24]);
        $board->flagged = [[1, 3, time()]];
        $board->save();

        $first = $board->floodReveal(0, 0, 4);
        $board->save();
        $second = $board->fresh()->floodReveal(0, 0, 4);

        $this->assertNotContains(1, array_column($first, 0));
        $this->assertSame([], $second);
        $this->assertSame(count($first), DB::table('board_cells')->where('board_id', $board->id)->count());
    }

    public function test_is_won_uses_the_revealed_counter(): void
    {
        $board = $this->tableBoard([24], 5, 5);
        $board->flagged = [[24, 1, time()]];
        $board->floodReveal(0, 0, 1);

        $this->assertTrue($board->isWon());
    }

    public function test_reveal_endpoint_persists_cells_and_rejects_a_repeat(): void
    {
        $player = $this->makePlayer('clicker');
        $board = $this->tableBoard([24]);

        $first = $this->withSession(['player_id' => $player->id])->postJson('/game/reveal/0/0');
        $first->assertJson(['ok' => true]);
        $this->assertGreaterThan(0, DB::table('board_cells')->where('board_id', $board->id)->count());
        $this->assertSame(
            DB::table('board_cells')->where('board_id', $board->id)->count(),
            $board->fresh()->revealed_count
        );

        $again = $this->withSession(['player_id' => $player->id])->postJson('/game/reveal/0/0');
        $again->assertJson(['ok' => false, 'reason' => 'already_done']);
    }

    public function test_game_state_lists_table_backed_revealed_cells(): void
    {
        $player = $this->makePlayer('viewer');
        $board = $this->tableBoard([24]);
        $new = $board->floodReveal(0, 0, $player->id);
        $board->save();

        $response = $this->withSession(['player_id' => $player->id])->getJson('/game/state');

        $this->assertCount(count($new), $response->json('revealed'));
    }

    public function test_chord_works_against_table_backed_cells(): void
    {
        $player = $this->makePlayer('chorder');
        $board = $this->tableBoard([0]);
        DB::table('board_cells')->insert(['board_id' => $board->id, 'idx' => 12, 'count' => 1, 'player_id' => 0]);
        $board->update(['revealed_count' => 1, 'flagged' => [[18, $player->id, time()]]]);

        $this->withSession(['player_id' => $player->id])->postJson('/game/chord/2/2')->assertJson(['ok' => true]);

        $this->assertGreaterThan(1, DB::table('board_cells')->where('board_id', $board->id)->count());
    }

    public function test_deleting_a_board_removes_its_cells(): void
    {
        $board = $this->tableBoard([24]);
        $board->floodReveal(0, 0, 1);
        $board->save();
        $this->assertGreaterThan(0, DB::table('board_cells')->where('board_id', $board->id)->count());

        $board->delete();

        $this->assertSame(0, DB::table('board_cells')->where('board_id', $board->id)->count());
    }

    public function test_assigning_cells_to_a_table_backed_board_is_rejected(): void
    {
        $this->expectException(\LogicException::class);

        $this->tableBoard([24])->revealed = [[1, 1, 0]];
    }
}
