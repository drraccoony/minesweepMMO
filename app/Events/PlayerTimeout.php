<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class PlayerTimeout implements ShouldBroadcastNow
{
    use SerializesModels;

    /**
     * @param  string $player_id  Session UUID of the player who hit the mine
     * @param  int    $idx        Cell index that was hit (for the detonation flash)
     * @param  int    $until      Unix timestamp when the timeout expires
     */
    public function __construct(
        public readonly string $player_id,
        public readonly int    $idx,
        public readonly int    $until,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('game');
    }

    public function broadcastAs(): string
    {
        return 'player.timeout';
    }
}
