<?php

namespace Tests\Feature;

use App\Mail\EmailChangedMail;
use App\Models\Player;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ChangeEmailTest extends TestCase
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

    public function test_player_can_set_their_email(): void
    {
        $player = $this->makePlayer('NoEmail');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/email', ['email' => 'Player@Example.com']);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'email' => 'player@example.com']);
        $this->assertSame('player@example.com', $player->fresh()->email);
    }

    public function test_player_can_change_their_email_and_previous_address_is_notified(): void
    {
        Mail::fake();
        $player = $this->makePlayer('HasEmail', 'old@example.com');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/email', ['email' => 'new@example.com']);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'email' => 'new@example.com', 'emailed' => true]);
        $this->assertSame('new@example.com', $player->fresh()->email);
        Mail::assertSent(EmailChangedMail::class, function (EmailChangedMail $mail) use ($player) {
            return $mail->hasTo('old@example.com') && $mail->username === $player->username;
        });
    }

    public function test_player_can_clear_their_email(): void
    {
        Mail::fake();
        $player = $this->makePlayer('ClearMe', 'old@example.com');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/email', ['email' => '']);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'email' => null]);
        $this->assertNull($player->fresh()->email);
        Mail::assertSent(EmailChangedMail::class);
    }

    public function test_cannot_take_an_existing_email(): void
    {
        $player = $this->makePlayer('me', 'me@example.com');
        $this->makePlayer('other', 'taken@example.com');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/email', ['email' => 'taken@example.com']);

        $response->assertStatus(422);
        $response->assertJson(['ok' => false, 'reason' => 'email_taken']);
        $this->assertSame('me@example.com', $player->fresh()->email);
    }

    public function test_setting_the_same_email_again_does_not_send_a_notification(): void
    {
        Mail::fake();
        $player = $this->makePlayer('Same', 'same@example.com');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/email', ['email' => 'same@example.com']);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'emailed' => false]);
        Mail::assertNotSent(EmailChangedMail::class);
    }

    public function test_invalid_email_is_rejected(): void
    {
        $player = $this->makePlayer('BadEmail');

        $response = $this->withSession(['player_id' => $player->id])
            ->postJson('/player/email', ['email' => 'not-an-email']);

        $response->assertStatus(422);
        $this->assertNull($player->fresh()->email);
    }

    public function test_unauthenticated_cannot_change_email(): void
    {
        $response = $this->postJson('/player/email', ['email' => 'whoever@example.com']);
        $response->assertStatus(401);
    }
}
