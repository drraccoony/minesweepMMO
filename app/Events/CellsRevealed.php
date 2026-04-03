<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class CellsRevealed implements ShouldBroadcastNow
{
    use SerializesModels;

    /**
     * @param  array  $cells     Newly revealed cells as [[idx, count], ...]
     * @param  string $status    Board status after reveal
     * @param  int    $playerId  Player who triggered the reveal
     * @param  string $color     Player's colour
     * @param  string $username  Player's username
     * @param  int    $ox        Origin cell X (clicked cell)
     * @param  int    $oy        Origin cell Y (clicked cell)
     * @param  int|null $newScore  Acting player's updated score (null for non-final chunks)
     */
    public function __construct(
        public readonly array  $cells,
        public readonly string $status,
        public readonly int    $playerId,
        public readonly string $color,
        public readonly string $username,
        public readonly int    $ox,
        public readonly int    $oy,
        public readonly ?int   $newScore = null,
        public readonly string $channel  = 'game',
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'cells.revealed';
    }
}
