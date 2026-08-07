<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Banned words
    |--------------------------------------------------------------------------
    |
    | Usernames are rejected if, once lowercased with spaces/underscores/
    | hyphens/digits stripped, they contain any of these as a substring.
    | Keep entries lowercase, letters only.
    |
    */
    'words' => [
        // General profanity (incl. spellings that dodge the leetspeak/digit fold)
        'fuck', 'phuck', 'phuk', 'fck', 'shit', 'shyt', 'bitch', 'biatch',
        'cunt', 'asshole', 'dick', 'pussy', 'cock', 'whore', 'slut',
        'bastard', 'damn', 'douche', 'piss',

        // Sexual
        'penis', 'vagina', 'boob', 'blowjob', 'handjob', 'orgasm',
        'masturbate', 'dildo', 'clit', 'cumshot', 'jizz',

        // Ableist / disability slur
        'retard',

        // Sexual violence
        'rape',

        // Racial / ethnic slurs
        'nigger', 'nigga', 'chink', 'spic', 'kike', 'wetback',
        'gook', 'beaner', 'raghead',

        // Anti-LGBTQ slurs
        'faggot', 'fag', 'tranny', 'dyke',

        // Hate groups / extremism
        'nazi', 'hitler', 'kkk',
    ],

];
