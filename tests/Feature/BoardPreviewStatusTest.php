<?php

namespace Tests\Feature;

use App\Models\GameBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BoardPreviewStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_superseded_public_board_shows_past_not_playing(): void
    {
        $board = GameBoard::create([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => false,
        ]);
        $board->ensurePreviewSlug();

        $response = $this->get(route('board.preview', ['token' => $board->preview_slug]));

        $response->assertOk();
        $response->assertSee('past');
        $response->assertDontSee('>playing<', false);
    }

    public function test_the_live_public_board_still_shows_playing(): void
    {
        $board = GameBoard::create([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => true,
        ]);
        $board->ensurePreviewSlug();

        $response = $this->get(route('board.preview', ['token' => $board->preview_slug]));

        $response->assertOk();
        $response->assertSee('>playing<', false);
    }

    public function test_a_won_public_board_still_shows_won(): void
    {
        $board = GameBoard::create([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'won',
            'is_current' => false,
        ]);
        $board->ensurePreviewSlug();

        $response = $this->get(route('board.preview', ['token' => $board->preview_slug]));

        $response->assertOk();
        $response->assertSee('>won<', false);
    }

    public function test_a_still_active_private_room_keeps_its_real_status(): void
    {
        $board = GameBoard::create([
            'width' => 20,
            'height' => 10,
            'mine_count' => 10,
            'mines' => [],
            'revealed' => [],
            'flagged' => [],
            'status' => 'playing',
            'is_current' => false,
            'slug' => 'aroom123',
        ]);
        $board->ensurePreviewSlug();

        $response = $this->get(route('board.preview', ['token' => $board->preview_slug]));

        $response->assertOk();
        $response->assertSee('>playing<', false);
    }
}
