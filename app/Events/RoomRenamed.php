<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast when a private room's owner renames it.
 */
class RoomRenamed implements ShouldBroadcastNow
{
    use SerializesModels;

    public function __construct(
        public readonly string $channel,
        public readonly ?string $name,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'room.renamed';
    }
}
