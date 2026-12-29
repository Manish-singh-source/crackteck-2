<?php

namespace App\Services;

use App\Services\Accounts\AccountsLedger;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Money received from customers less refunds: the same receipts as the Accounts module, for the whole company. */
class RevenueService
{
    public const SOURCES = [
        'order' => 'Orders',
        'service' => 'Service Requests',
        'amc' => 'AMC Payments',
        'sales_invoice' => 'Manual Sales Invoices',
        'quotation_invoice' => 'Quotation Invoices',
        'spare_part' => 'Spare Parts (service cases)',
        'cash' => 'Not linked to a bill',
    ];

    /** Type of the Accounts invoice => source. */
    private const TYPES = ['order' => 'order', 'service' => 'service', 'amc' => 'amc', 'manual' => 'sales_invoice', 'invoice' => 'quotation_invoice', 'part' => 'spare_part'];

    /** Payment table => source, when the bill itself no longer exists. */
    private const ORIGINS = ['payments' => 'order', 'order_payments' => 'order', 'service_request_payments' => 'service', 'remote_amc_payments' => 'amc', 'parts' => 'spare_part'];

    public function __construct(private AccountsLedger $ledger) {}

    /** Rows of source, method, amount (a refund is negative) and received_at. */
    public function receipts(Carbon $from, Carbon $to): Collection
    {
        return $this->ledger->companyReceipts()
            ->filter(fn ($r) => (float) $r['net'] !== 0.0 && $r['date']->between($from, $to))
            ->map(fn ($r) => (object) [
                'source' => self::TYPES[strtok((string) $r['invoice_key'], ':')] ?? self::ORIGINS[$r['origin']] ?? 'cash',
                'method' => $r['mode'],
                'amount' => $r['net'],
                'received_at' => $r['date']->toDateTimeString(),
            ])->values();
    }
}
