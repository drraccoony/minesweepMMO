<?php

namespace App\Jobs;

use App\Events\CellFlagged;
use App\Models\GameBoard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class AutoUnflagCell implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly int    $idx,
        private readonly int    $playerId,
        private readonly int    $placedAt,
        private readonly int    $boardId,
        private readonly string $channel = 'game',
    ) {}

    /**
     * Remove the flag if it's still on a non-mine cell and hasn't been
     * touched since it was originally placed (same placedAt timestamp).
     */
    public function handle(): void
    {
        $removed = false;

        DB::transaction(function () use (&$removed) {
            $board = GameBoard::where('id', $this->boardId)->lockForUpdate()->first();
            if (!$board || $board->status !== 'playing') {
                return;
            }

            // Do nothing if this cell turned out to be a mine — correct flag
            $mineSet = array_flip($board->mines ?? []);
            if (isset($mineSet[$this->idx])) {
                return;
            }

            $flagged  = array_values(array_filter($board->flagged ?? [], 'is_array'));
            $foundKey = null;
            foreach ($flagged as $k => $entry) {
                // Match on idx + playerId + exact timestamp so re-placed flags are not prematurely removed
                if ($entry[0] === $this->idx
                    && $entry[1] === $this->playerId
                    && ($entry[2] ?? 0) === $this->placedAt) {
                    $foundKey = $k;
                    break;
                }
            }

            if ($foundKey === null) {
                return; // Already removed by the player themselves
            }

            array_splice($flagged, $foundKey, 1);
            $board->flagged = $flagged;
            $board->save();
            $removed = true;
        });

        if ($removed) {
            broadcast(new CellFlagged($this->idx, false, $this->playerId, '', '', false, null, null, $this->channel));
        }
    }
}
