<?php

namespace Tests\Feature;

use App\Models\Player;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GravatarBioTest extends TestCase
{
    use RefreshDatabase;

    private function makePlayer(string $username, ?string $email = null): Player
    {
        return Player::create([
            'username' => $username,
            'email' => $email,
            'password' => Hash::make('12345'),
            'color' => '#3b82f6',
        ]);
    }

    public function test_profile_shows_gravatar_bio_when_present(): void
    {
        Http::fake([
            'api.gravatar.com/*' => Http::response(['description' => 'I sweep mines for a living.'], 200),
        ]);

        $player = $this->makePlayer('bioplayer', 'bio@example.com');

        $response = $this->get(route('player.profile', 'bioplayer'));

        $response->assertOk();
        $response->assertSee('I sweep mines for a living.');
    }

    public function test_profile_hides_bio_section_when_gravatar_has_none(): void
    {
        Http::fake([
            'api.gravatar.com/*' => Http::response(['description' => ''], 200),
        ]);

        $player = $this->makePlayer('nobioplayer', 'nobio@example.com');

        $response = $this->get(route('player.profile', 'nobioplayer'));

        $response->assertOk();
        $response->assertDontSee('border-t border-slate-700 mt-4', false);
    }

    public function test_profile_hides_bio_section_when_gravatar_profile_not_found(): void
    {
        Http::fake([
            'api.gravatar.com/*' => Http::response(['error' => 'Profile not found'], 404),
        ]);

        $player = $this->makePlayer('notfoundplayer', 'notfound@example.com');

        $response = $this->get(route('player.profile', 'notfoundplayer'));

        $response->assertOk();
        Http::assertSentCount(1);
    }

    public function test_profile_does_not_call_gravatar_when_no_email_on_file(): void
    {
        Http::fake();

        $player = $this->makePlayer('noemailplayer', null);

        $response = $this->get(route('player.profile', 'noemailplayer'));

        $response->assertOk();
        Http::assertNothingSent();
    }

    public function test_gravatar_bio_lookup_is_cached_per_email(): void
    {
        Http::fake([
            'api.gravatar.com/*' => Http::response(['description' => 'Cached bio.'], 200),
        ]);

        $player = $this->makePlayer('cacheplayer', 'cache@example.com');

        $this->get(route('player.profile', 'cacheplayer'));
        $this->get(route('player.profile', 'cacheplayer'));

        Http::assertSentCount(1);
    }

    public function test_bio_is_escaped_to_prevent_xss(): void
    {
        Http::fake([
            'api.gravatar.com/*' => Http::response(['description' => '<script>alert(1)</script>'], 200),
        ]);

        $player = $this->makePlayer('xssplayer', 'xss@example.com');

        $response = $this->get(route('player.profile', 'xssplayer'));

        $response->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
