<?php

namespace App\Http\Controllers;

use App\Services\AlertCenterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Rows 8-11, 161: one page for stock ageing, warranty, creditor and AMC renewal alerts. */
class AlertCenterController extends Controller
{
    public function index(Request $request, AlertCenterService $service)
    {
        $alerts = $service->all();
        $type = array_key_exists($request->input('type'), AlertCenterService::TYPES) ? $request->input('type') : array_key_first(array_filter(array_map(fn ($c) => $c->count(), $alerts))) ?? 'stock_ageing';
        $sent = DB::table('alert_logs')->whereIn('alert_key', collect($alerts)->flatten(1)->pluck('key'))->pluck('sent_at', 'alert_key');
        $lastRun = DB::table('alert_logs')->max('sent_at');

        return view('crm.alerts.index', compact('alerts', 'type', 'sent', 'lastRun'));
    }

    public function run(AlertCenterService $service)
    {
        $sent = $service->sendNew();

        return back()->with('success', array_sum($sent) ? array_sum($sent).' new alert(s) sent to staff.' : 'No new alerts. Everything shown was already sent.');
    }
}
