<?php

namespace App\Support;

use Illuminate\Http\Request;

class RequestText
{
    /** Drops page filters sent as lists (q[]=...) on pages whose filters are all single values. */
    public static function clean(Request $request): void
    {
        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
    }
}
