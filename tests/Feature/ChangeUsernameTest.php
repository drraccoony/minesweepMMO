<?php

namespace Tests\Feature;

use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangeUsernameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function makePlayer(string $username): Player
    {
        return Player::create(['username' => $username, 'password' => Hash::make('12345'), 'color' => '#3b82f6']);
    }

    public function test_player_can_change_their_username(): void
    {
        $player = $this->makePlayer('OldName');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/username', ['username' => 'NewName']);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'username' => 'NewName']);
        $this->assertSame('NewName', $player->fresh()->username);
    }

    public function test_cannot_take_an_existing_username(): void
    {
        $player = $this->makePlayer('me');
        $this->makePlayer('taken');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/username', ['username' => 'taken']);

        $response->assertStatus(422);
        $response->assertJson(['ok' => false, 'reason' => 'username_taken']);
        $this->assertSame('me', $player->fresh()->username);
    }

    public function test_case_change_of_own_username_is_allowed(): void
    {
        $player = $this->makePlayer('CaseTest');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/username', ['username' => 'casetest']);

        $response->assertOk();
        $this->assertSame('casetest', $player->fresh()->username);
    }

    public function test_unauthenticated_cannot_change_username(): void
    {
        $response = $this->postJson('/player/username', ['username' => 'whatever']);
        $response->assertStatus(401);
    }

    public function test_profane_username_is_rejected(): void
    {
        config(['profanity.words' => ['badword']]);
        $player = $this->makePlayer('me2');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/username', ['username' => 'badword']);

        $response->assertStatus(422);
        $this->assertSame('me2', $player->fresh()->username);
    }
}
