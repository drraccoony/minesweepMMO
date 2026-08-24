<?php

namespace Tests\Feature;

use App\Models\Player;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GravatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_shows_gravatar_image_when_player_has_an_email(): void
    {
        Player::create([
            'username' => 'tester',
            'email' => 'tester@example.com',
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
        $expectedHash = md5('tester@example.com');

        $response = $this->get('/player/tester');

        $response->assertStatus(200);
        $response->assertSee("gravatar.com/avatar/{$expectedHash}", false);
    }

    public function test_profile_page_has_no_gravatar_image_without_an_email(): void
    {
        Player::create([
            'username' => 'tester',
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);

        $response = $this->get('/player/tester');

        $response->assertStatus(200);
        $response->assertDontSee('gravatar.com');
    }

    public function test_game_players_endpoint_exposes_gravatar_but_never_the_raw_email(): void
    {
        $player = Player::create([
            'username' => 'tester',
            'email' => 'tester@example.com',
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
        $player->update(['last_active_at' => now()]);

        $response = $this->get('/game/players');

        $response->assertStatus(200);
        $response->assertJsonFragment(['gravatar' => Player::gravatarUrlFor('tester@example.com')]);
        $response->assertDontSee('tester@example.com');
    }
}
