<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RequestDate
{
    /** The date typed in a page filter, or null when it is missing or not a real date. */
    public static function get(Request $request, string $key, ?string $format = null): ?Carbon
    {
        return self::parse($request->input($key), $format);
    }

    /** The value itself when it is a real date, otherwise null. */
    public static function valid(mixed $value): ?string
    {
        return self::parse($value) ? $value : null;
    }

    private static function parse(mixed $value, ?string $format = null): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return $format ? Carbon::createFromFormat('!'.$format, $value) : Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
