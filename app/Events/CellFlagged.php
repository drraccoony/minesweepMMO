<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class CellFlagged implements ShouldBroadcastNow
{
    use SerializesModels;

    public function __construct(
        public readonly int     $idx,
        public readonly bool    $flagged,
        public readonly int     $playerId,
        public readonly string  $color,
        public readonly string  $username,
        public readonly bool    $isDetonated = false,
        public readonly ?int    $placedAt    = null,
        public readonly ?string $status      = null,
        public readonly string  $channel     = 'game',
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'cell.flagged';
    }
}
