<?php

declare(strict_types=1);

// Text messages (SPEC §11). The sign-in code must be the only run of 4-10 digits, so Android's SMS User Consent API
// can offer to fill it in.

return [
    'otp' => 'Your Chama Ledger code is :code. It expires in :minutes minutes. Never share it, not even with an official.',
];
