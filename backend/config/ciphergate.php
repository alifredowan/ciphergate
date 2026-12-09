<?php

return [
    // Enables the X-Ray panel, Attack Lab and demo mailbox. Never enable on a public server.
    'demo' => (bool) env('CIPHERGATE_DEMO', false),
];
