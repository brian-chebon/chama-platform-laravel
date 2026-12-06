<?php

declare(strict_types=1);

/*
| Live updates (SPEC §15). Reverb is the WebSocket server; the web uses Echo and the app speaks the Pusher protocol.
| Events are signals ("this meeting changed"), and clients fetch the data through the API or the page, where the
| policies apply. `log` and `null` turn it off (tests, and a demo without a Reverb process).
*/

return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            // Where this app sends events: the Reverb process, e.g. the `reverb` container on the Docker network.
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            // Where browsers and phones connect, which behind nginx is the site itself (wss://<domain>:443). Sent to
            // them at run time (RealtimeSettings), so one built image works on any host.
            'public' => [
                'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST')),
                'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
                'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
            ],
            'client_options' => [],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
