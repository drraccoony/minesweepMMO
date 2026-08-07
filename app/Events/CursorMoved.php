<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class CursorMoved implements ShouldBroadcastNow
{
    use SerializesModels;

    public function __construct(
        public readonly int $playerId,
        public readonly string $username,
        public readonly string $color,
        public readonly int $x,
        public readonly int $y,
        public readonly bool $isDeveloper = false,
        public readonly string $channel = 'game',
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'cursor.moved';
    }
}
