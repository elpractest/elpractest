<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The one place that decides whether online payments may run.
 *
 * Both must be true:
 *  1. the server switch config('payments.enabled') (PAYMENTS_ENABLED env), and
 *  2. the Super-Admin toggle, the `payment_gateway_enabled` setting.
 *
 * The server switch wins: with it off, no request and no admin click can
 * start a payment.
 */
class PaymentGate
{
    public const SETTING_KEY = 'payment_gateway_enabled';

    public static function serverAllows(): bool
    {
        return (bool) config('payments.enabled', false);
    }

    public static function enabled(): bool
    {
        if (!self::serverAllows()) {
            return false;
        }

        $value = optional(Setting::where('key', self::SETTING_KEY)->first())->typed_value;

        return $value === true || $value === 'true' || $value === 1 || $value === '1';
    }
}
