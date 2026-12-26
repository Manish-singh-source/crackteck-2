<?php

namespace App\Services\Warehouse;

use App\Services\Fast2smsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** One-time codes on engineer handovers and deliveries (columns otp, otp_expires_at, otp_attempts). */
class Otp
{
    private const MINUTES = 30;

    private const ATTEMPTS = 5;

    public static function issue(Model $record): string
    {
        $otp = (string) random_int(1000, 9999);
        $record->update(['otp' => $otp, 'otp_expires_at' => now()->addMinutes(self::MINUTES), 'otp_attempts' => 0]);

        return $otp;
    }

    /** Real messages only go out on the live system. @return bool whether the SMS was accepted */
    public static function sms(?string $phone, string $otp): bool
    {
        if (app()->environment('local', 'testing') || ! $phone) {
            return false;
        }
        try {
            return (bool) (app(Fast2smsService::class)->sendOtp($phone, $otp)['success'] ?? false);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Wrong entries are counted, so this must not run inside a transaction that is rolled back on failure. */
    public static function check(Model $record, ?string $otp): void
    {
        $why = match (true) {
            ! $record->otp => 'Send an OTP first.',
            now()->greaterThan($record->otp_expires_at) => 'The OTP has expired. Send a new one.',
            (int) $record->otp_attempts >= self::ATTEMPTS => 'Too many wrong entries. Send a new OTP.',
            ! hash_equals((string) $record->otp, trim((string) $otp)) => 'Wrong OTP.',
            default => null,
        };
        if ($why) {
            if ($why === 'Wrong OTP.') {
                $record->increment('otp_attempts');
            }
            throw ValidationException::withMessages(['otp' => $why]);
        }
    }

    /** Shown on screen on a developer's computer only, where no SMS is sent. */
    public static function hint(Model $record): ?string
    {
        return app()->environment('local', 'testing') && $record->otp ? 'Test system, no SMS is sent. OTP: '.$record->otp : null;
    }
}
