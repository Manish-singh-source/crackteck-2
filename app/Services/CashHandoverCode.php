<?php

namespace App\Services;

use App\Models\CashReceived;
use Illuminate\Validation\ValidationException;

/**
 * One-time code an engineer reads out when handing collected cash to Accounts. It is shown only in the
 * engineer's app, so Accounts can confirm a handover only with the engineer present.
 */
class CashHandoverCode
{
    public static function for(CashReceived $entry): string
    {
        $hash = hash_hmac('sha256', "cash-handover:{$entry->id}:{$entry->amount}", (string) config('app.key'));

        return str_pad((string) (hexdec(substr($hash, 0, 8)) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Applies to cash an engineer is still holding; other staff hand over as before. */
    public static function required(CashReceived $entry): bool
    {
        return $entry->status === CashReceived::STATUS_CUSTOMER_PAID && $entry->staff?->staff_role === 'engineer';
    }

    public static function check(CashReceived $entry, ?string $code): void
    {
        if (self::required($entry) && ! hash_equals(self::for($entry), trim((string) $code))) {
            throw ValidationException::withMessages(['handover_code' => 'Enter the handover code shown in the engineer\'s app.']);
        }
    }
}
