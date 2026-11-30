<?php

return [
    // Infraxis releases are built and reviewed from this source repository.
    // Opt in only for controlled maintenance of an upstream-compatible instance.
    'allow_upstream_updates' => env('INFRAXIS_ALLOW_UPSTREAM_UPDATES', false),
];
