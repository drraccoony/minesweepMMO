<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Flag limit per player
    |--------------------------------------------------------------------------
    |
    | Maximum number of flags a single player may have on the board at one time.
    | Set GAME_FLAG_LIMIT in your .env to override the default.
    |
    */
    'flag_limit' => (int) env('GAME_FLAG_LIMIT', 60),

    /*
    |--------------------------------------------------------------------------
    | Zoom limits
    |--------------------------------------------------------------------------
    |
    | GAME_ZOOM_MIN  – absolute floor for the dynamic minimum zoom (default 0.5).
    |                  The actual minimum is also capped by the viewport-density
    |                  heuristic, so the effective minimum may be higher.
    | GAME_ZOOM_MAX  – maximum zoom level (default 6).
    |
    */
    'zoom_min' => (float) env('GAME_ZOOM_MIN', 0.5),
    'zoom_max' => (float) env('GAME_ZOOM_MAX', 6),

    /*
    |--------------------------------------------------------------------------
    | Chording enabled (default)
    |--------------------------------------------------------------------------
    |
    | Whether chording is allowed at startup. Admins can toggle this live via
    | the admin panel; that runtime value is stored in the cache and overrides
    | this default. Set GAME_CHORDING_ENABLED=false in .env to disable at boot.
    |
    */
    'chording_enabled' => (bool) env('GAME_CHORDING_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Cursor sharing
    |--------------------------------------------------------------------------
    |
    | GAME_CURSOR_INTERVAL – how often (seconds) each client sends its cursor
    |                        position to the server and receives others'.
    |                        Default: 3
    | GAME_CURSOR_TTL      – a player's cursor is shown to others only while
    |                        their last_active_at is within this many seconds.
    |                        Default: 60
    |
    */
    'cursor_interval' => (int) env('GAME_CURSOR_INTERVAL', 3),
    'cursor_ttl'      => (int) env('GAME_CURSOR_TTL', 60),

    /*
    |--------------------------------------------------------------------------
    | Mine hit cooldown
    |--------------------------------------------------------------------------
    |
    | How many seconds a player is timed out after hitting a mine.
    | Set GAME_MINE_COOLDOWN in your .env to override the default.
    | Default: 180 (3 minutes)
    |
    */
    'mine_cooldown' => (int) env('GAME_MINE_COOLDOWN', 180),

    /*
    |--------------------------------------------------------------------------
    | Color change cooldown
    |--------------------------------------------------------------------------
    |
    | How many seconds a player must wait between color changes.
    | Set GAME_COLOR_CHANGE_COOLDOWN in your .env to override the default.
    | Default: 1800 (30 minutes)
    |
    */
    'color_change_cooldown' => (int) env('GAME_COLOR_CHANGE_COOLDOWN', 1800),

];
