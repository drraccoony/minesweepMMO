<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class CellsRevealed implements ShouldBroadcastNow
{
    use SerializesModels;

    /**
     * @param  array  $cells   Newly revealed cells as [[idx, count], ...]
     * @param  string $status  Board status after reveal
     */
    public function __construct(
        public readonly array  $cells,
        public readonly string $status,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('game');
    }

    public function broadcastAs(): string
    {
        return 'cells.revealed';
    }
}
