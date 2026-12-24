<?php

namespace App\Console\Commands;

use App\Services\AlertCenterService;
use Illuminate\Console\Command;

/** Rows 8-11, 161: stock ageing, warranty expiry, creditor and AMC renewal alerts (each sent once). */
class DailyAlertsCommand extends Command
{
    protected $signature = 'alerts:daily';

    protected $description = 'Send stock ageing, warranty expiry, creditor due and AMC renewal alerts that were not sent before.';

    public function handle(AlertCenterService $alerts): int
    {
        foreach ($alerts->sendNew() as $type => $n) {
            $this->line(str_pad($type, 14).": {$n} new alert(s) sent");
        }

        return self::SUCCESS;
    }
}
