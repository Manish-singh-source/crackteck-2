<?php

namespace App\Services\Warehouse;

use Illuminate\Support\Facades\DB;

/** Running document numbers: PREFIX-YYYYMM-0001. */
class DocNumber
{
    public static function next(string $table, string $column, string $prefix): string
    {
        $prefix .= '-'.now()->format('Ym').'-';
        $last = DB::table($table)->where($column, 'like', $prefix.'%')->lockForUpdate()->max($column);

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
