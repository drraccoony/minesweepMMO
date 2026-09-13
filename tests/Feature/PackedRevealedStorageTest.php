<?php

namespace Tests\Feature;

use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PackedRevealedStorageTest extends TestCase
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

    public function test_revealed_round_trips_through_the_packed_binary_cast(): void
    {
        $board = GameBoard::create([
            'width' => 10,
            'height' => 10,
            'mine_count' => 5,
            'mines' => [],
            'revealed' => [[5, 3, 42], [17, 0, 7]],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => false,
        ]);

        $fresh = $board->fresh();

        $this->assertEqualsCanonicalizing([[5, 3, 42], [17, 0, 7]], $fresh->revealed);
    }

    public function test_chord_reveals_every_safe_neighbour_in_one_batch(): void
    {
        $player = $this->makePlayer('chorder');
        $flagger = $this->makePlayer('flagger');
        $board = GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0], // far corner (0,0) — not adjacent to the chorded cell
            'revealed' => [[12, 1, 0]], // center (2,2), pre-revealed, numbered "1"
            'flagged' => [[18, $flagger->id, time()]], // satisfies the 1-flag requirement, leaves 7 safe neighbours
            'status' => 'playing',
            'is_current' => true,
        ]);

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/game/chord/2/2');

        $response->assertJson(['ok' => true]);

        // The 7 unflagged neighbours of (2,2) are safe — every one of them
        // should be revealed by a single floodRevealBatch() call. idx18 stays
        // flagged, not revealed.
        $expectedIdxs = [6, 7, 8, 11, 13, 16, 17];
        $revealedIdxs = array_column($board->fresh()->revealed, 0);
        foreach ($expectedIdxs as $idx) {
            $this->assertContains($idx, $revealedIdxs);
        }
        $this->assertNotContains(18, $revealedIdxs);
    }

    public function test_chord_stops_at_first_mine_leaving_later_neighbours_unrevealed(): void
    {
        $flagger = $this->makePlayer('flagger');
        $chorder = $this->makePlayer('chorder');

        // Center (2,2)=idx12 has exactly 1 adjacent mine, at (2,1)=idx7. Neighbour
        // iteration order for (2,2) is idx6, idx7, idx8, idx11, idx13, idx16, idx17,
        // idx18 — so idx6 is processed (and revealed) before the mine is hit, while
        // idx8/idx11/idx13/idx16/idx17 come after it and must never be touched.
        $board = GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [7],
            'revealed' => [[12, 1, 0]],
            'flagged' => [[18, $flagger->id, time()]], // satisfies the 1-flag requirement without touching the cells under test
            'status' => 'playing',
            'is_current' => true,
        ]);

        $response = $this->withSession(['player_id' => $chorder->id])
            ->postJson('/game/chord/2/2');

        $response->assertJson(['ok' => false, 'reason' => 'mine', 'mineIdx' => 7]);

        $fresh = $board->fresh();
        $revealedIdxs = array_column($fresh->revealed, 0);
        $this->assertContains(6, $revealedIdxs);
        foreach ([8, 11, 13, 16, 17] as $untouchedIdx) {
            $this->assertNotContains($untouchedIdx, $revealedIdxs);
        }

        $detonated = collect($fresh->flagged)->first(fn ($f) => $f[0] === 7);
        $this->assertNotNull($detonated);
        $this->assertTrue($detonated[3] ?? false);
    }

    public function test_game_state_reflects_new_reveals_after_the_cache_is_busted(): void
    {
        $player = $this->makePlayer('viewer');
        $board = GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => true,
        ]);

        $before = $this->withSession(['player_id' => $player->id])->getJson('/game/state');
        $before->assertJson(['revealed' => []]);

        $this->withSession(['player_id' => $player->id])->postJson('/game/reveal/4/4');

        $after = $this->withSession(['player_id' => $player->id])->getJson('/game/state');
        $this->assertNotEmpty($after->json('revealed'));
    }
}
