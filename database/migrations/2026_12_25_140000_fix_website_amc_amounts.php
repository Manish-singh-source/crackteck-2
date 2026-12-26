<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * AMCs bought on the website stored their price in paise; every other AMC (and Accounts) uses rupees.
 * Only rows whose price equals the paise amount of their own Razorpay order are changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('amcs as a')->join('remote_amc_payments as p', 'p.amc_id', '=', 'a.id')
            ->whereNotNull('p.gateway_order_id')->where('a.payment_amount', '>', 0)->whereColumn('p.amount', 'a.payment_amount')
            ->distinct()->pluck('a.id');

        DB::table('amcs')->whereIn('id', $ids)->update(['payment_amount' => DB::raw('ROUND(payment_amount / 100)')]);
    }

    public function down(): void
    {
        // The old values were wrong; nothing to restore.
    }
};
