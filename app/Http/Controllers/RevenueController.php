<?php

namespace App\Http\Controllers;

use App\Services\RevenueService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class RevenueController extends Controller
{
    public function index(Request $request, RevenueService $revenue)
    {
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : now()->startOfYear();
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();

        $receipts = $revenue->receipts($from, $to);
        $sum = fn ($rows) => round($rows->sum(fn ($r) => (float) $r->amount), 2);

        return view('crm.accounts.revenue', [
            'from' => $from,
            'to' => $to,
            'total' => $sum($receipts),
            'count' => $receipts->where('amount', '>', 0)->count(),
            'refunds' => $sum($receipts->where('amount', '<', 0)),
            'bySource' => $receipts->groupBy('source')->map($sum),
            'byMethod' => $receipts->groupBy(fn ($r) => strtolower($r->method ?: 'not recorded'))->map($sum)->sortDesc(),
            'byMonth' => $receipts->groupBy(fn ($r) => substr($r->received_at, 0, 7))->map($sum)->sortKeys(),
        ]);
    }
}
