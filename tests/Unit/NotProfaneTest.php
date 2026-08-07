<?php

namespace Tests\Unit;

use App\Rules\NotProfane;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotProfaneTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function profaneUsernames(): array
    {
        return [
            'exact match' => ['fuck'],
            'mixed case' => ['FuCk'],
            'separated' => ['f-u-c-k'],
            'spaced' => ['f u c k'],
            'trailing digits' => ['fuck123'],
            'leetspeak digits' => ['sh1t'],
        ];
    }

    #[DataProvider('profaneUsernames')]
    public function test_it_rejects_profane_usernames(string $username): void
    {
        $failed = false;

        (new NotProfane)->validate('username', $username, function () use (&$failed) {
            $failed = true;
        });

        $this->assertTrue($failed, "Expected \"{$username}\" to be rejected as profane.");
    }

    /** @return array<string, array{0: string}> */
    public static function cleanUsernames(): array
    {
        return [
            'plain word' => ['Shadow'],
            'scunthorpe-style false pos.' => ['classic'],
            'contains ass but curated out' => ['assassin'],
            'contains coon but is the site mascot' => ['Raccoon'],
            'contains anal but is a common word' => ['Analyst'],
        ];
    }

    #[DataProvider('cleanUsernames')]
    public function test_it_allows_clean_usernames(string $username): void
    {
        $failed = false;

        (new NotProfane)->validate('username', $username, function () use (&$failed) {
            $failed = true;
        });

        $this->assertFalse($failed, "Expected \"{$username}\" to be allowed.");
    }
}
