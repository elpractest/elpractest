<?php

// Error reporting to the self-hosted GlitchTip project "practest".
// Off unless GLITCHTIP_DSN is set. Nothing but a scrubbed message, the
// stack trace (file/line/function only) and the route path is ever sent.
return [
    'dsn' => env('GLITCHTIP_DSN', ''),
    'environment' => env('APP_ENV', 'production'),
    'release' => env('GLITCHTIP_RELEASE', ''),
];
