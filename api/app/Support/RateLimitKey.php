<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Reads a request field for use in a rate-limiter key.
 *
 * Limiters run before validation, so a client can send `phone[]=1` or
 * `{"email": {...}}`. Using that raw value in string code raised
 * "Array to string conversion" (a 500 instead of a 422). Anything that is
 * not a plain scalar falls back to the given default (usually the IP), so
 * the request is still throttled and then rejected by validation.
 */
class RateLimitKey
{
    public static function input(Request $request, string $field, string $default): string
    {
        $value = $request->input($field);

        if (is_string($value) || is_int($value) || is_float($value)) {
            $value = trim((string) $value);

            return $value === '' ? $default : $value;
        }

        return $default;
    }
}
