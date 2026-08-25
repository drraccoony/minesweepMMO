<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast when a private room's owner toggles chording on/off for that room.
 */
class RoomChordingToggled implements ShouldBroadcastNow
{
    use SerializesModels;

    public function __construct(
        public readonly string $channel,
        public readonly bool $enabled,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'room.chording_toggled';
    }
}
