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
    | This base limit grows for players who demonstrate genuine skill — extra
    | flags are earned for cells they've legitimately revealed (lifetime) and
    | for flags they've placed that turned out to be correct (confirmed once
    | the flag survives 10 minutes without being disproven, or the cell is
    | proven a mine). Flags that turn out wrong shrink the limit instead, so
    | players spamming flags at random gain little to nothing while players
    | who reveal and flag accurately unlock more room. See Player::flagLimit().
    |
    */
    'flag_limit' => (int) env('GAME_FLAG_LIMIT', 600),
    'flag_limit_min' => (int) env('GAME_FLAG_LIMIT_MIN', 100),
    'flag_limit_cells_per_bonus' => (int) env('GAME_FLAG_LIMIT_CELLS_PER_BONUS', 250),
    'flag_limit_cells_bonus' => (int) env('GAME_FLAG_LIMIT_CELLS_BONUS', 10),
    'flag_limit_correct_flags_per_bonus' => (int) env('GAME_FLAG_LIMIT_CORRECT_FLAGS_PER_BONUS', 5),
    'flag_limit_correct_flags_bonus' => (int) env('GAME_FLAG_LIMIT_CORRECT_FLAGS_BONUS', 25),
    'flag_limit_incorrect_flags_per_penalty' => (int) env('GAME_FLAG_LIMIT_INCORRECT_FLAGS_PER_PENALTY', 5),
    'flag_limit_incorrect_flags_penalty' => (int) env('GAME_FLAG_LIMIT_INCORRECT_FLAGS_PENALTY', 25),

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
    'cursor_ttl' => (int) env('GAME_CURSOR_TTL', 60),

    /*
    |--------------------------------------------------------------------------
    | Idle timeout
    |--------------------------------------------------------------------------
    |
    | How many seconds of client-side inactivity (no mouse/keyboard/touch
    | input) before the "Are you still there?" modal appears and the
    | player's Reverb WebSocket connection is disconnected to free up a
    | connection slot. Set GAME_IDLE_TIMEOUT in your .env to override.
    | Default: 300 (5 minutes)
    |
    */
    'idle_timeout' => (int) env('GAME_IDLE_TIMEOUT', 300),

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
    | Default: 600 (10 minutes)
    |
    */
    'color_change_cooldown' => (int) env('GAME_COLOR_CHANGE_COOLDOWN', 600),

    /*
    |--------------------------------------------------------------------------
    | Password change cooldown
    |--------------------------------------------------------------------------
    |
    | How many seconds a player must wait between password changes.
    | Set GAME_PASSWORD_CHANGE_COOLDOWN in your .env to override the default.
    | Default: 60 (1 minute)
    |
    */
    'password_change_cooldown' => (int) env('GAME_PASSWORD_CHANGE_COOLDOWN', 60),

    /*
    |--------------------------------------------------------------------------
    | Username change cooldown
    |--------------------------------------------------------------------------
    |
    | How many seconds a player must wait between username changes.
    | Set GAME_USERNAME_CHANGE_COOLDOWN in your .env to override the default.
    | Default: 1800 (30 minutes)
    |
    */
    'username_change_cooldown' => (int) env('GAME_USERNAME_CHANGE_COOLDOWN', 1800),

    /*
    |--------------------------------------------------------------------------
    | Email change cooldown
    |--------------------------------------------------------------------------
    |
    | How many seconds a player must wait between email address changes.
    | Set GAME_EMAIL_CHANGE_COOLDOWN in your .env to override the default.
    | Default: 3600 (1 hour)
    |
    */
    'email_change_cooldown' => (int) env('GAME_EMAIL_CHANGE_COOLDOWN', 3600),

    /*
    |--------------------------------------------------------------------------
    | Mutation definitions
    |--------------------------------------------------------------------------
    |
    | Each entry defines a game mutation with an icon, display name, and a
    | description shown to players when they load a page with active mutations.
    | This is the single source of truth used by both the admin panel and the
    | in-game mutations modal.
    |
    */
    'mutations' => [
        'hardcore' => [
            'icon' => '☠️',
            'name' => 'Hardcore',
            'desc' => '30-minute timeout on mine hits instead of the default 3 minutes.',
        ],
        'high_stakes' => [
            'icon' => '💸',
            'name' => 'High Stakes',
            'desc' => 'Hitting a mine costs -30 points instead of the usual -3.',
        ],
        'no_flagging' => [
            'icon' => '🚫',
            'name' => 'No Flagging',
            'desc' => 'Flags are disabled. Win by revealing all non-mine cells.',
        ],
        'purists_wet_dream' => [
            'icon' => '🧹',
            'name' => "Purist's Wet Dream",
            'desc' => 'Chording is disabled. Every cell must be opened individually.',
        ],
        'fog_of_war' => [
            'icon' => '🌫️',
            'name' => 'Fog of War',
            'desc' => 'Mine numbers are only visible to the player who revealed that cell.',
        ],
        'battle_royale' => [
            'icon' => '⚔️',
            'name' => 'Territory Control',
            'desc' => 'Your first reveal is free. After that, you can only reveal or flag cells adjacent to your own territory.',
        ],
    ],

];
