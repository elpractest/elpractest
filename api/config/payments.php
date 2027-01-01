<?php

return [
    /*
    | Server-level kill switch for every online payment path (Razorpay
    | checkout, batch payments, Google Play purchase verification).
    |
    | Off unless PAYMENTS_ENABLED=true is set on the server. While it is off,
    | the Super-Admin "payment gateway" toggle cannot be switched on and the
    | apps are told payments are unavailable, whatever the database says.
    | The business does not take online payments, so this stays off.
    */
    'enabled' => (bool) env('PAYMENTS_ENABLED', false),
];
