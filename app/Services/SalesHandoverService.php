<?php

namespace App\Services;

use App\Models\Quotation;
use Illuminate\Support\Facades\DB;

/**
 * Row 217: when a customer accepts a quotation the deal moves from Sales to Operations.
 * A handover records what was sold, what the customer expects, a checklist, and who in
 * operations owns it; operations acknowledges, works and completes it.
 */
class SalesHandoverService
{
    public const CHECKLIST = [
        'amc' => ['Customer contact & site confirmed', 'Devices verified against quotation', 'AMC barcodes printed & stuck', 'Visit schedule shared with customer', 'Engineer assigned'],
        'product' => ['Customer contact & site confirmed', 'Stock reserved / ordered', 'Delivery or installation date agreed', 'Invoice raised', 'Installation done & signed off'],
        'service' => ['Customer contact & site confirmed', 'Scope agreed with engineer', 'Engineer assigned', 'Job completed & signed off'],
    ];

    public function fromQuotation(Quotation $quotation, ?int $amcId = null): ?object
    {
        if ($existing = DB::table('sales_handovers')->where('quotation_id', $quotation->id)->first()) {
            return $existing;
        }
        $quotation->loadMissing('leadDetails', 'products', 'amcDetail.amcPlan');
        $amcDetail = $quotation->amcDetail->first(); // hasMany on the model
        $type = ($amcDetail?->amc_plan_id || $amcId) ? 'amc' : 'product';
        $scope = $quotation->products->map(fn ($p) => "{$p->quantity} × {$p->name}")->implode("\n");
        if ($amcDetail?->amcPlan) {
            $scope = 'AMC plan: '.$amcDetail->amcPlan->plan_name."\n".$scope;
        }

        return $this->create([
            'quotation_id' => $quotation->id,
            'lead_id' => $quotation->lead_id,
            'customer_id' => $quotation->leadDetails?->customer_id,
            'sales_staff_id' => $quotation->staff_id ?: $quotation->leadDetails?->staff_id,
            'handover_type' => $type,
            'scope' => trim("Quotation {$quotation->quote_number} (₹".number_format((float) $quotation->total_amount, 2).")\n".$scope),
            'customer_expectations' => $quotation->notes,
            'target_date' => now()->addDays(7)->toDateString(),
            'ops_reference' => $amcId ? 'AMC #'.$amcId : null,
        ]);
    }

    public function create(array $data): object
    {
        $prefix = 'HO-'.now()->format('Ym').'-';
        $last = DB::table('sales_handovers')->where('handover_number', 'like', $prefix.'%')->orderByDesc('handover_number')->value('handover_number');
        $type = $data['handover_type'] ?? 'product';
        $id = DB::table('sales_handovers')->insertGetId(array_merge([
            'handover_number' => $prefix.str_pad(((int) substr((string) $last, -4)) + 1, 4, '0', STR_PAD_LEFT),
            'checklist' => json_encode(collect(self::CHECKLIST[$type] ?? self::CHECKLIST['product'])->map(fn ($t) => ['item' => $t, 'done' => false])->all()),
            'status' => 'pending',
            'created_by' => auth('staff_web')->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $data));
        $h = DB::table('sales_handovers')->find($id);

        StaffAlert::send('New sales handover', "{$h->handover_number}: ".strtok((string) $h->scope, "\n").' – operations to acknowledge.', 'sales', 'handovers.index', ['status' => 'pending']);

        return $h;
    }
}
