<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationProduct;
use App\Models\RemoteSupportJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Row 172: a remote-support engineer finds the customer needs new hardware (or a replacement)
 * and raises a product quotation from the job. The quotation is a normal sales quotation
 * (draft, linked to the case and to a product lead of its own), so it goes through the usual
 * send / accept / invoice workflow.
 */
class RemoteQuotationController extends Controller
{
    public function create($jobId)
    {
        $job = RemoteSupportJob::with(['serviceRequest.customer', 'serviceRequest.products'])->findOrFail($jobId);
        abort_unless($job->serviceRequest, 404, 'This remote job has no service request.');
        $products = Product::where('status', 'active')->whereNull('deleted_at')->orderBy('product_name')
            ->get(['id', 'product_name', 'sku', 'model_no', 'hsn_code', 'final_price', 'selling_price', 'tax', 'stock_quantity']);
        $existing = Quotation::where('service_request_id', $job->service_request_id)->orderByDesc('id')->get();

        return view('crm.assigned-jobs.quotation', compact('job', 'products', 'existing'));
    }

    public function store(Request $request, $jobId)
    {
        $job = RemoteSupportJob::with('serviceRequest.customer')->findOrFail($jobId);
        $case = $job->serviceRequest;
        abort_unless($case, 404);

        $data = $request->validate([
            'items' => 'required|array|min:1|max:20',
            'items.*.product_id' => 'required|distinct|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0|max:28',
            'items.*.reason' => 'nullable|string|max:255',
            'expiry_days' => 'required|integer|min:1|max:90',
            'notes' => 'nullable|string|max:2000',
        ]);

        $addressId = $case->customer_address_id
            ?: DB::table('customer_address_details')->where('customer_id', $case->customer_id)->whereNull('deleted_at')->orderByRaw("is_primary = 'yes' DESC")->orderBy('id')->value('id');
        if (! $addressId) {
            return back()->withInput()->withErrors(['items' => 'This customer has no address. Add one on the customer page, then create the quotation.']);
        }

        $staffId = (int) auth('staff_web')->id();
        $quotation = DB::transaction(function () use ($data, $case, $job, $staffId, $addressId) {
            // The customer's other leads (e.g. an AMC deal) must not be won by this product sale.
            $leadPrefix = 'LEAD-RS-'.str_pad((string) $case->id, 4, '0', STR_PAD_LEFT).'-';
            $leadId = DB::table('leads')->where('customer_id', $case->customer_id)->whereNull('deleted_at')
                ->where('lead_number', 'like', $leadPrefix.'%')->whereNotIn('status', ['lost', 'won'])->orderByDesc('id')->value('id');
            if (! $leadId) {
                $leadId = DB::table('leads')->insertGetId([
                    'customer_id' => $case->customer_id,
                    'customer_address_id' => $addressId,
                    'staff_id' => $staffId,
                    'lead_number' => $leadPrefix.(DB::table('leads')->where('lead_number', 'like', $leadPrefix.'%')->count() + 1),
                    'requirement_type' => 'Products (from remote support)',
                    'urgency' => 'medium',
                    'status' => 'proposal',
                    'notes' => json_encode(['lead_category' => 'product', 'additional_notes' => "Raised from remote support job #{$job->id} on case {$case->request_id}."]),
                    'created_by' => $staffId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $prefix = 'QT-'.date('Y').'-';
            $last = Quotation::where('quote_number', 'like', $prefix.'%')
                ->orderByRaw('CAST(SUBSTRING(quote_number, ?) AS UNSIGNED) DESC', [strlen($prefix) + 1])->value('quote_number');
            $number = $prefix.str_pad(((int) substr((string) $last, strlen($prefix))) + 1, 4, '0', STR_PAD_LEFT);

            $quotation = Quotation::create([
                'lead_id' => $leadId,
                'service_request_id' => $case->id,
                'staff_id' => $staffId,
                'quote_id' => $number,
                'quote_number' => $number,
                'quote_date' => today(),
                'expiry_date' => today()->addDays((int) $data['expiry_days']),
                'total_items' => count($data['items']),
                'currency' => 'INR',
                'subtotal' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 0,
                'status' => 'draft',
                'notes' => trim("Recommended during remote support of case {$case->request_id}.\n".($data['notes'] ?? '')),
            ]);

            $catalog = Product::whereIn('id', collect($data['items'])->pluck('product_id'))->get()->keyBy('id');
            $subtotal = $tax = 0;
            foreach (array_values($data['items']) as $i => $item) {
                $p = $catalog[$item['product_id']];
                $line = round($item['unit_price'] * $item['quantity'], 2);
                $lineTax = round($line * (float) ($item['tax_rate'] ?? 0) / 100, 2);
                $subtotal += $line;
                $tax += $lineTax;
                QuotationProduct::create([
                    'quotation_id' => $quotation->id,
                    'name' => $p->product_name,
                    'type' => 'product',
                    'model_no' => $p->model_no,
                    'sku' => $p->sku,
                    'hsn' => $p->hsn_code,
                    'description' => $item['reason'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_per_unit' => 0,
                    'tax_rate' => (float) ($item['tax_rate'] ?? 0),
                    'line_total' => $line + $lineTax,
                    'sort_order' => $i,
                ]);
            }
            $quotation->update(['subtotal' => $subtotal, 'tax_amount' => $tax, 'total_amount' => $subtotal + $tax]);

            DB::table('remote_support_jobs')->where('id', $job->id)->update([
                'notes' => trim(($job->notes ? $job->notes."\n" : '')."Quotation {$number} raised for ₹".number_format($subtotal + $tax, 2).'.'),
                'updated_at' => now(),
            ]);

            return $quotation;
        });

        \App\Services\StaffAlert::send('Quotation from remote support', "{$quotation->quote_number} (₹".number_format($quotation->total_amount, 2).") for case {$case->request_id} is ready to review and send.", 'sales', 'quotation.view', [$quotation->id]);

        $request->attributes->set('crm_notified', true);

        return redirect()->route('assigned-jobs.quotation-create', $job->id)->with('success', "Quotation {$quotation->quote_number} created as a draft for ₹".number_format($quotation->total_amount, 2).'. Sales can review and send it to the customer.');
    }
}
