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
     * @param  string $username   Display name of the player who hit the mine
     * @param  string $color      Hex colour of that player
     */
    public function __construct(
        public readonly string $player_id,
        public readonly int    $idx,
        public readonly int    $until,
        public readonly string $username = '',
        public readonly string $color    = '#94a3b8',
        public readonly string $channel  = 'game',
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'player.timeout';
    }
}
