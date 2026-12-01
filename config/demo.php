<?php

declare(strict_types=1);

/*
| The public demo (SPEC §25, ADR 0007).
|
| With DEMO_MODE on, every page shows a banner saying the data is made up, the login page lists the two demo logins,
| those two accounts can't be changed, and `demo:reset` rebuilds the database every night at 03:00 EAT.
|
| demo:reset wipes the whole database. Never turn this on for a deployment that holds real groups.
*/

return [
    'enabled' => (bool) env('DEMO_MODE', false),

    // The password of the two demo logins. It is shown on the login page, so it is not a secret. Everyone else in the
    // demo data gets a random password nobody knows.
    'password' => (string) (env('DEMO_PASSWORD') ?: 'password'),

    // Both logins belong to the sandbox group. Visitors may change its data; the nightly reset puts it back.
    'logins' => [
        'treasurer' => 'demo.treasurer@example.com',
        'member' => 'demo.member@example.com',
    ],

    // How far back the seeded contribution history goes.
    'history_months' => 24,
];
