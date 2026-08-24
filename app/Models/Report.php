<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    protected $fillable = [
        'reported_player_id',
        'reporter_player_id',
        'reporter_ip',
        'reason',
        'status',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function reportedPlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'reported_player_id');
    }

    public function reporterPlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'reporter_player_id');
    }
}
