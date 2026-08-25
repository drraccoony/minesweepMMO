<?php

namespace Tests\Feature;

use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GravatarVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function makePlayer(string $username, ?string $email = null): Player
    {
        return Player::create(['username' => $username, 'email' => $email, 'password' => Hash::make('12345'), 'color' => '#3b82f6']);
    }

    public function test_gravatar_avatar_and_bio_are_shown_by_default(): void
    {
        $player = $this->makePlayer('Default');

        $this->assertTrue($player->fresh()->show_gravatar_avatar);
        $this->assertTrue($player->fresh()->show_gravatar_bio);
    }

    public function test_player_can_hide_gravatar_avatar_and_bio(): void
    {
        $player = $this->makePlayer('Hider', 'hider@example.com');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/gravatar-visibility', ['show_avatar' => false, 'show_bio' => false]);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'show_avatar' => false, 'show_bio' => false]);
        $this->assertFalse($player->fresh()->show_gravatar_avatar);
        $this->assertFalse($player->fresh()->show_gravatar_bio);
    }

    public function test_hidden_avatar_is_not_rendered_for_other_viewers(): void
    {
        $player = $this->makePlayer('Hidden', 'hidden@example.com');
        $player->update(['show_gravatar_avatar' => false]);
        $viewer = $this->makePlayer('Viewer');

        $response = $this->withSession(['player_id' => $viewer->id])->get("/player/{$player->username}");

        $response->assertOk();
        $response->assertDontSee('id="gravatar-avatar-img"', false);
    }

    public function test_hidden_avatar_is_still_rendered_as_a_preview_for_the_owner(): void
    {
        $player = $this->makePlayer('Owner', 'owner@example.com');
        $player->update(['show_gravatar_avatar' => false]);

        $response = $this->withSession(['player_id' => $player->id])->get("/player/{$player->username}");

        $response->assertOk();
        $response->assertSee('id="gravatar-avatar-img"', false);
    }

    public function test_unauthenticated_cannot_update_gravatar_visibility(): void
    {
        $response = $this->postJson('/player/gravatar-visibility', ['show_avatar' => false, 'show_bio' => false]);
        $response->assertStatus(401);
    }
}
