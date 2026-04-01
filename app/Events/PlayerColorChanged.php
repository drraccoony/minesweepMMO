<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class PlayerColorChanged implements ShouldBroadcastNow
{
    use SerializesModels;

    public function __construct(
        public readonly int    $playerId,
        public readonly string $username,
        public readonly string $color,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('game');
    }

    public function broadcastAs(): string
    {
        return 'player.color_changed';
    }
}
