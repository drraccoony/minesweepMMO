<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class GameOver implements ShouldBroadcastNow
{
    use SerializesModels;

    /**
     * @param  array  $mines      All mine indices
     * @param  int    $detonated  Index of the mine that was triggered
     */
    public function __construct(
        public readonly array $mines,
        public readonly int   $detonated,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('game');
    }

    public function broadcastAs(): string
    {
        return 'game.over';
    }
}
