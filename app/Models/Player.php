<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Player extends Model
{
    protected $fillable = ['username', 'password', 'color', 'score', 'lifetime_score', 'last_active_at'];

    protected $hidden = ['password'];

    protected $casts = ['last_active_at' => 'datetime'];
}
