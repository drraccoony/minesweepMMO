<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class GameReset implements ShouldBroadcastNow
{
    use SerializesModels;

    public function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly int $mineCount,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('game');
    }

    public function broadcastAs(): string
    {
        return 'game.reset';
    }
}
