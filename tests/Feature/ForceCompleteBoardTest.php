<?php

namespace Tests\Feature;

use App\Events\CellsRevealed;
use App\Models\GameBoard;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ForceCompleteBoardTest extends TestCase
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

    public function test_admin_can_force_complete_the_current_board_and_it_awards_flag_bonuses(): void
    {
        $flagger = $this->makePlayer('flagger');
        $wrongFlagger = $this->makePlayer('wrongflagger');
        $board = GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 2,
            'mines' => [0, 1],
            'revealed' => [],
            'flagged' => [[0, $flagger->id], [1, $flagger->id], [2, $wrongFlagger->id]],
            'status' => 'playing',
            'is_current' => true,
        ]);

        $response = $this->withSession(['admin_authed' => true])
            ->post(route('admin.new-game.force-complete'));

        $response->assertRedirect(route('admin.new-game'));
        $response->assertSessionHas('success');

        $board->refresh();
        $this->assertSame('won', $board->status);

        $flagger->refresh();
        $wrongFlagger->refresh();
        // 2 valid flags on actual mines -> +2 score and win_flag_bonus.
        $this->assertSame(2, $flagger->score);
        $this->assertSame(2, $flagger->lifetime_score);
        $this->assertSame(2, $flagger->win_flag_bonus);
        // Flagged a non-mine cell -> no bonus.
        $this->assertSame(0, $wrongFlagger->score);
        $this->assertSame(0, $wrongFlagger->win_flag_bonus);
    }

    public function test_it_broadcasts_a_won_event_so_connected_clients_pick_it_up(): void
    {
        Event::fake();

        GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => true,
        ]);

        $this->withSession(['admin_authed' => true])->post(route('admin.new-game.force-complete'));

        Event::assertDispatched(CellsRevealed::class, fn ($e) => $e->status === 'won' && $e->cells === []);
    }

    public function test_it_rejects_when_the_board_is_already_won(): void
    {
        GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0],
            'revealed' => [],
            'flagged' => [],
            'status' => 'won',
            'is_current' => true,
        ]);

        $response = $this->withSession(['admin_authed' => true])
            ->post(route('admin.new-game.force-complete'));

        $response->assertRedirect(route('admin.new-game'));
        $response->assertSessionHasErrors('force_complete');
    }

    public function test_it_requires_admin_auth(): void
    {
        GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => true,
        ]);

        $response = $this->post(route('admin.new-game.force-complete'));

        $response->assertForbidden();
    }

    public function test_a_subsequent_new_game_counts_the_forced_win_toward_games_won(): void
    {
        $player = $this->makePlayer('rotator');
        GameBoard::create([
            'width' => 5,
            'height' => 5,
            'mine_count' => 1,
            'mines' => [0],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => true,
        ]);

        $this->withSession(['admin_authed' => true])->post(route('admin.new-game.force-complete'));
        $this->withSession(['admin_authed' => true])->post(route('admin.new-game.store'), [
            'width' => 20,
            'height' => 10,
            'mine_pct' => 10,
        ]);

        $this->assertSame(1, $player->fresh()->games_won);
    }
}
