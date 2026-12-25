<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\WarrantyService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Milon\Barcode\Facades\DNS1DFacade;

class WarrantyController extends Controller
{
    public function __construct(private WarrantyService $warranties) {}

    /** Warranty Master list with status tabs and serial/customer search. */
    public function index(Request $request)
    {
        $status = $request->get('status');
        $search = trim((string) $request->get('q'));

        $warranties = Warranty::with(['product', 'order:id,order_number', 'openClaim'])
            ->status($status)
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('serial_number', 'like', "%{$search}%")
                        ->orWhere('original_serial_number', 'like', "%{$search}%")
                        ->orWhere('warranty_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        // a serial the unit had before a repair
                        ->orWhereHas('claims', fn ($c) => $c->where('old_serial_number', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->get();

        $counts = [
            'all' => Warranty::count(),
            Warranty::STATUS_ACTIVE => Warranty::status(Warranty::STATUS_ACTIVE)->count(),
            Warranty::STATUS_EXPIRED => Warranty::status(Warranty::STATUS_EXPIRED)->count(),
            Warranty::STATUS_SERIAL_PENDING => Warranty::status(Warranty::STATUS_SERIAL_PENDING)->count(),
            'open_claims' => WarrantyClaim::whereIn('status', ['received', 'in_repair'])->count(),
        ];

        return view('warehouse.warranty-master.index', compact('warranties', 'counts', 'status', 'search'));
    }

    /** Row 127: every warranty claim in one list, with turnaround and overdue tracking. */
    public function claims(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $status = $request->get('status');
        $search = trim((string) $request->get('q'));
        $all = WarrantyClaim::with(['warranty.product'])->latest('id')->get();

        $claims = $all
            ->when($status === 'open', fn ($c) => $c->whereIn('status', ['received', 'in_repair']))
            ->when($status === 'overdue', fn ($c) => $c->filter(fn ($x) => $x->remaining_days !== null && $x->remaining_days < 0))
            ->when($status && ! in_array($status, ['open', 'overdue'], true), fn ($c) => $c->where('status', $status))
            ->when($search !== '', fn ($c) => $c->filter(fn ($x) => str_contains(strtolower($x->claim_number.' '.$x->old_serial_number.' '.$x->new_serial_number.' '.$x->warranty?->customer_name.' '.$x->warranty?->warranty_number.' '.$x->service_center_name), strtolower($search))))
            ->values();

        $closed = $all->filter(fn ($x) => $x->successful_turnaround_days !== null);
        $stats = [
            'total' => $all->count(),
            'open' => $all->whereIn('status', ['received', 'in_repair'])->count(),
            'overdue' => $all->filter(fn ($x) => $x->remaining_days !== null && $x->remaining_days < 0)->count(),
            'repaired' => $all->where('status', 'repaired')->count(),
            'replaced' => $all->where('status', 'replaced')->count(),
            'rejected' => $all->where('status', 'rejected')->count(),
            'avg_tat' => $closed->isNotEmpty() ? round($closed->avg('successful_turnaround_days'), 1) : null,
        ];

        if ($request->get('export') === 'csv') {
            return response()->streamDownload(function () use ($claims) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Claim', 'Warranty', 'Product', 'Customer', 'Old serial', 'New serial', 'In warranty', 'Service center', 'Received', 'Sent for repair', 'Expected back', 'Closed', 'Status', 'Turnaround days']);
                foreach ($claims as $c) {
                    fputcsv($out, [$c->claim_number, $c->warranty?->warranty_number, $c->warranty?->product?->product_name, $c->warranty?->customer_name, $c->old_serial_number, $c->new_serial_number,
                        $c->within_warranty ? 'yes' : 'no', $c->service_center_name, optional($c->received_date)->toDateString(), optional($c->sent_for_repair_date)->toDateString(),
                        optional($c->effective_expected_return_date)->toDateString(), optional($c->repaired_date)->toDateString(), $c->status_label, $c->successful_turnaround_days]);
                }
                fclose($out);
            }, 'warranty-claims.csv', ['Content-Type' => 'text/csv']);
        }

        return view('warehouse.warranty-master.claims', compact('claims', 'stats', 'status', 'search'));
    }

    public function show($id)
    {
        $warranty = Warranty::with(['product', 'customer', 'order', 'claims.scrapItem'])->findOrFail($id);
        $barcode = $this->serialBarcode($warranty->serial_number);

        // In-stock units of the same product that can replace a unit that cannot be repaired
        $replacementUnits = ProductSerial::where('product_id', $warranty->product_id)
            ->where('status', 'active')
            ->latest('id')
            ->get(['id', 'auto_generated_serial', 'manual_serial']);

        return view('warehouse.warranty-master.show', compact('warranty', 'barcode', 'replacementUnits'));
    }

    /** Printable label with the barcode of the unit's current serial. */
    public function barcodeLabel($id)
    {
        $warranty = Warranty::with('product')->findOrFail($id);
        $barcode = $this->serialBarcode($warranty->serial_number);

        abort_unless($barcode, 404, 'This warranty has no serial number to print.');

        return view('warehouse.warranty-master.barcode-label', compact('warranty', 'barcode'));
    }

    /**
     * Code 128 barcode (base64 PNG) of the given serial, built on the fly so it always
     * matches the current serial, including after a repair. Null when there is no serial
     * or it contains characters Code 128 cannot encode.
     */
    private function serialBarcode(?string $serial): ?string
    {
        if (! $serial) {
            return null;
        }

        try {
            return DNS1DFacade::getBarcodePNG($serial, 'C128', 2, 70) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Fill in the serial for an auto-created warranty whose order had no serial. */
    public function updateSerial(Request $request, $id)
    {
        $warranty = Warranty::findOrFail($id);
        $data = $request->validate(['serial_number' => 'required|string|max:255']);
        $serial = trim($data['serial_number']);

        $stockUnit = ProductSerial::where('product_id', $warranty->product_id)
            ->where(fn ($q) => $q->where('auto_generated_serial', $serial)->orWhere('manual_serial', $serial))
            ->first();

        $this->warranties->assertSerialAvailable($serial, $warranty->id, $stockUnit?->id);

        $warranty->update([
            'serial_number' => $serial,
            'original_serial_number' => $warranty->original_serial_number ?: $serial,
            'product_serial_id' => $stockUnit?->id ?? $warranty->product_serial_id,
        ]);

        return back()->with('success', 'Serial number saved.');
    }

    /** Customer brings the unit to the service center: log it and check the warranty. */
    public function storeClaim(Request $request, $id)
    {
        $warranty = Warranty::findOrFail($id);

        if (empty($warranty->serial_number)) {
            return back()->with('error', 'Add the serial number for this unit before logging a service claim.');
        }
        if ($warranty->openClaim()->exists()) {
            return back()->with('error', 'This unit already has an open claim. Finish or reject it first.');
        }

        $data = $request->validate([
            'received_date' => 'required|date|before_or_equal:today',
            'issue_description' => 'required|string|max:2000',
            'estimated_days' => 'nullable|integer|min:1|max:365',
        ]);

        $within = $warranty->isWithinWarranty(Carbon::parse($data['received_date']));
        $estimatedDays = ! empty($data['estimated_days']) ? (int) $data['estimated_days'] : null;

        $claim = $warranty->claims()->create([
            'old_serial_number' => $warranty->serial_number,
            'received_date' => $data['received_date'],
            'issue_description' => $data['issue_description'],
            'estimated_days' => $within ? $estimatedDays : null,
            'expected_return_date' => ($within && $estimatedDays)
                ? Carbon::parse($data['received_date'])->addDays($estimatedDays)->toDateString()
                : null,
            'within_warranty' => $within,
            'status' => $within ? 'received' : 'rejected',
            'rejection_reason' => $within ? null : 'Warranty expired on '.$warranty->end_date->format('d M Y').'.',
            'created_by' => Auth::id(),
        ]);

        return back()->with(
            $within ? 'success' : 'error',
            $within
                ? "Claim {$claim->claim_number} logged. The unit is within warranty and can be repaired."
                : "Claim {$claim->claim_number} rejected: warranty expired on {$warranty->end_date->format('d M Y')}."
        );
    }

    /** Move a claim to "in repair" or reject it. */
    public function updateClaimStatus(Request $request, $claimId)
    {
        $claim = WarrantyClaim::findOrFail($claimId);

        $data = $request->validate([
            'status' => 'required|in:in_repair,rejected',
            'rejection_reason' => 'required_if:status,rejected|nullable|string|max:1000',
        ]);

        if (! in_array($claim->status, ['received', 'in_repair'])) {
            return back()->with('error', 'This claim is already closed.');
        }

        $claim->update([
            'status' => $data['status'],
            'rejection_reason' => $data['status'] === 'rejected' ? $data['rejection_reason'] : null,
            'updated_by' => Auth::id(),
        ]);

        return back()->with('success', 'Claim '.$claim->claim_number.' marked as '.$claim->status_label.'.');
    }

    /**
     * Record which service center the unit is sent to. On a "received" claim this also
     * starts the repair; on an "in repair" claim it corrects or changes the center.
     */
    public function updateServiceCenter(Request $request, $claimId)
    {
        $claim = WarrantyClaim::findOrFail($claimId);

        if (! in_array($claim->status, ['received', 'in_repair']) || ! $claim->within_warranty) {
            return back()->with('error', 'Only open, in-warranty claims can be sent for repair.');
        }

        $data = $request->validate([
            'service_center_name' => 'required|string|max:255',
            'service_center_phone' => 'nullable|string|max:20',
            'service_center_address' => 'nullable|string|max:1000',
            'sent_for_repair_date' => 'required|date|before_or_equal:today|after_or_equal:'.$claim->received_date->toDateString(),
            'estimated_days' => 'nullable|integer|min:1|max:365',
            'expected_return_date' => 'nullable|date|after_or_equal:sent_for_repair_date',
        ], [
            'sent_for_repair_date.after_or_equal' => 'The sent date cannot be before the unit was received ('.$claim->received_date->format('d M Y').').',
            'expected_return_date.after_or_equal' => 'Expected return date cannot be before the sent date.',
        ]);

        $sentDate = Carbon::parse($data['sent_for_repair_date']);
        $estimatedDays = ! empty($data['estimated_days']) ? (int) $data['estimated_days'] : null;
        $expectedReturnDate = $data['expected_return_date'] ?? null;

        if ($expectedReturnDate && $estimatedDays === null) {
            $estimatedDays = max(1, (int) $sentDate->diffInDays(Carbon::parse($expectedReturnDate)));
        } elseif ($estimatedDays !== null && ! $expectedReturnDate) {
            $expectedReturnDate = $sentDate->copy()->addDays($estimatedDays)->toDateString();
        }

        $data['estimated_days'] = $estimatedDays;
        $data['expected_return_date'] = $expectedReturnDate;

        $wasReceived = $claim->status === 'received';

        $claim->update($data + [
            'status' => 'in_repair',
            'updated_by' => Auth::id(),
        ]);

        return back()->with('success', $wasReceived
            ? "Claim {$claim->claim_number} sent for repair to {$claim->service_center_name}."
            : "Service center for claim {$claim->claim_number} updated.");
    }

    /** Unit cannot be repaired: scrap it and replace it; warranty keeps its original end date. */
    public function scrapAndReplace(Request $request, $claimId)
    {
        $claim = WarrantyClaim::with('warranty')->findOrFail($claimId);

        if (! in_array($claim->status, ['received', 'in_repair']) || ! $claim->within_warranty) {
            return back()->with('error', 'Only open, in-warranty claims can be scrapped and replaced.');
        }

        $data = $request->validate([
            'scrap_reason' => 'required|string|max:255',
            'replacement_source' => 'required|in:stock,manual',
            'replacement_serial_id' => 'required_if:replacement_source,stock|nullable|integer',
            'replacement_serial' => 'required_if:replacement_source,manual|nullable|string|max:255',
            'replaced_date' => 'required|date|before_or_equal:today|after_or_equal:'.$claim->received_date->toDateString(),
            'replace_notes' => 'nullable|string|max:2000',
        ], [
            'replacement_serial_id.required_if' => 'Pick the in-stock unit given to the customer.',
            'replacement_serial.required_if' => 'Enter the serial number of the replacement unit.',
            'replaced_date.after_or_equal' => 'The replacement date cannot be before the unit was received ('.$claim->received_date->format('d M Y').').',
        ]);

        $fromStock = $data['replacement_source'] === 'stock';

        $claim = $this->warranties->scrapAndReplace(
            $claim,
            $fromStock ? (int) $data['replacement_serial_id'] : null,
            $fromStock ? null : $data['replacement_serial'],
            $data['scrap_reason'],
            $data['replace_notes'] ?? null,
            $data['replaced_date'],
            Auth::id()
        );

        return back()->with('success', "Unit {$claim->old_serial_number} moved to Scrap Items and replaced with {$claim->new_serial_number}. Warranty still valid until {$claim->warranty->end_date->format('d M Y')}.");
    }

    /** Repair done: assign the new serial; warranty keeps its original end date. */
    public function completeRepair(Request $request, $claimId)
    {
        $claim = WarrantyClaim::with('warranty')->findOrFail($claimId);

        $data = $request->validate([
            'serial_mode' => 'required|in:manual,auto',
            'new_serial_number' => 'required_if:serial_mode,manual|nullable|string|max:255',
            'repaired_date' => 'required|date|before_or_equal:today',
            'repair_notes' => 'nullable|string|max:2000',
        ]);

        if (! in_array($claim->status, ['received', 'in_repair']) || ! $claim->within_warranty) {
            return back()->with('error', 'Only open, in-warranty claims can be marked as repaired.');
        }

        $claim = $this->warranties->completeRepair(
            $claim,
            $data['serial_mode'] === 'manual' ? $data['new_serial_number'] : null,
            $data['repair_notes'] ?? null,
            $data['repaired_date'],
            Auth::id()
        );

        return back()->with('success', "Repair completed. Serial changed from {$claim->old_serial_number} to {$claim->new_serial_number}. Warranty still valid until {$claim->warranty->end_date->format('d M Y')}.");
    }
}
