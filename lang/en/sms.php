<?php

declare(strict_types=1);

// Text messages (SPEC §11). The sign-in code must be the only run of 4-10 digits, so Android's SMS User Consent API
// can offer to fill it in. :app is APP_NAME, because the product name isn't final.

return [
    'otp' => 'Your :app code is :code. It expires in :minutes minutes. Never share it, not even with an official.',
    'invite' => ':inviter added you to :group on :app as member :member_no. To answer, open :url on your phone and sign in with this number.',
];
