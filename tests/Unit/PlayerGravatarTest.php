<?php

namespace Tests\Unit;

use App\Models\Player;
use Tests\TestCase;

class PlayerGravatarTest extends TestCase
{
    public function test_gravatar_url_is_null_without_an_email(): void
    {
        $this->assertNull(Player::gravatarUrlFor(null));
    }

    public function test_gravatar_url_hashes_the_lowercased_trimmed_email(): void
    {
        $expectedHash = md5('player@example.com');

        $url = Player::gravatarUrlFor('  Player@Example.com  ');

        $this->assertStringContainsString("gravatar.com/avatar/{$expectedHash}", $url);
        $this->assertStringContainsString('d=404', $url);
    }

    public function test_gravatar_url_accepts_a_custom_size(): void
    {
        $url = Player::gravatarUrlFor('player@example.com', 200);

        $this->assertStringContainsString('s=200', $url);
    }
}
