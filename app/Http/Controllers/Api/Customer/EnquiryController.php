<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\CustomerEnquiry;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Services\CustomerCartService;
use App\Services\StaffAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** IT consultation and project enquiries: submit, follow, and convert an accepted quotation. */
class EnquiryController extends CustomerController
{
    public function index(Request $request)
    {
        $customer = $this->customer($request);

        return $this->ok([
            'types' => CustomerEnquiry::TYPES,
            'enquiries' => CustomerEnquiry::with('lead')->where('customer_id', $customer->id)->latest('id')->get()->map(fn ($e) => $this->present($e))->values(),
        ]);
    }

    public function store(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, [
            'type' => 'required|in:'.implode(',', array_keys(CustomerEnquiry::TYPES)),
            'subject' => 'required|string|max:255',
            'details' => 'required|string|max:3000',
            'customer_address_id' => 'required|integer',
            'budget' => 'nullable|string|max:100',
            'preferred_date' => 'nullable|date|after_or_equal:today',
            'preferred_time' => 'nullable|string|max:30',
            'duration_months' => 'nullable|integer|in:3,6,12,24',
            'device_count' => 'nullable|integer|min:1|max:10000',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx|max:5120',
        ]);
        if (! CustomerAddressDetail::where('customer_id', $customer->id)->whereKey($data['customer_address_id'])->exists()) {
            $this->abortWith('Select one of your saved addresses.');
        }

        $files = [];
        foreach ($request->file('attachments', []) as $file) {
            $name = time().'_'.uniqid().'.'.($file->guessExtension() ?: $file->getClientOriginalExtension());
            $original = $file->getClientOriginalName();
            $file->move(public_path('uploads/crm/enquiry'), $name);
            $files[] = ['path' => 'uploads/crm/enquiry/'.$name, 'name' => $original];
        }
        unset($data['attachments']);

        $enquiry = DB::transaction(function () use ($data, $customer, $files) {
            $enquiry = CustomerEnquiry::create($data + ['customer_id' => $customer->id, 'attachments' => $files, 'status' => 'new']);
            // The sales team works it as a lead; its quotation reaches the customer through the Quotation screen.
            $lead = Lead::create([
                'customer_id' => $customer->id,
                'customer_address_id' => $data['customer_address_id'],
                'lead_number' => uniqid(),
                'requirement_type' => $data['type'] === 'amc_custom' ? 'amc' : $data['type'],
                'status' => 'new',
                'urgency' => 'medium',
                'notes' => implode("\n", array_filter([
                    "{$enquiry->enquiry_number} · ".CustomerEnquiry::TYPES[$data['type']]." (Customer App)",
                    $data['subject'],
                    $data['details'],
                    ! empty($data['budget']) ? 'Budget: '.$data['budget'] : null,
                    ! empty($data['preferred_date']) ? 'Preferred visit: '.$data['preferred_date'].' '.($data['preferred_time'] ?? '') : null,
                    ! empty($data['duration_months']) ? 'AMC duration: '.$data['duration_months'].' months' : null,
                    ! empty($data['device_count']) ? 'Devices: '.$data['device_count'] : null,
                ])),
            ]);
            $enquiry->update(['lead_id' => $lead->id]);

            return $enquiry;
        });
        StaffAlert::send('New enquiry (Customer App)', "{$enquiry->enquiry_number}: {$enquiry->subject}", 'sales', 'app-desk.enquiries.index');

        return $this->ok($this->present($enquiry->load('lead')), 'Enquiry submitted. Our team will contact you.', 201);
    }

    /** Turn an accepted quotation of this enquiry into a product order or a service request. */
    public function convert(Request $request, $id, CustomerCartService $carts)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, [
            'to' => 'required|in:order,service_request',
            'service_type' => 'required_if:to,service_request|in:installation,repair,quick_service',
            'payment_method' => 'required_if:to,order|in:online,cod,credit',
        ]);

        $result = DB::transaction(function () use ($customer, $id, $data, $carts) {
            $enquiry = CustomerEnquiry::where('customer_id', $customer->id)->lockForUpdate()->findOrFail($id);
            if ($enquiry->converted_type) {
                $this->abortWith('This enquiry was already converted.');
            }

            return $data['to'] === 'order'
                ? $this->toOrder($customer, $enquiry, $data['payment_method'], $carts)
                : $this->toServiceRequest($customer, $enquiry, $data['service_type']);
        });

        return $this->ok($result, $data['to'] === 'order' ? 'Order placed.' : 'Service request created.', 201);
    }

    private function toOrder(Customer $customer, CustomerEnquiry $enquiry, string $method, CustomerCartService $carts): array
    {
        $quotation = $this->acceptedQuotation($enquiry) ?? $this->abortWith('Accept the quotation before placing the order.');

        // Every quoted line must be a product in the catalogue; otherwise the sales team places the order.
        $items = $quotation->products->map(function ($line) {
            $warehouse = Product::where(fn ($q) => $q->when($line->sku, fn ($w) => $w->where('sku', $line->sku), fn ($w) => $w->where('product_name', $line->name)))->with('ecommerceProduct')->first();

            return $warehouse?->ecommerceProduct
                ? ['ecommerce_product_id' => $warehouse->ecommerceProduct->id, 'quantity' => (int) $line->quantity, 'quoted_total' => (float) $line->line_total]
                : null;
        });
        if ($items->isEmpty() || $items->contains(null)) {
            $this->abortWith('Some quoted items are not sold online. Our sales team will place this order for you.');
        }

        $order = $carts->placeOrder($customer, $items->all(), (int) $enquiry->customer_address_id, $method, 'From enquiry '.$enquiry->enquiry_number);

        // Charge what was quoted, not today's list price.
        $quoted = (float) $quotation->total_amount;
        if ($quoted > 0) {
            $order->orderItems()->get()->values()->each(function ($item, $i) use ($items) {
                $total = $items[$i]['quoted_total'];
                $item->update(['unit_price' => round($total / max(1, $item->quantity), 2), 'line_total' => $total, 'tax_per_unit' => 0]);
            });
            $order->update(['subtotal' => $quoted, 'total_amount' => $quoted, 'tax_amount' => (float) $quotation->tax_amount, 'shipping_charges' => 0]);
            $order->orderPayments()->update(['amount' => $quoted]);
        }
        $enquiry->update(['status' => 'converted', 'converted_type' => 'order', 'converted_id' => $order->id]);
        StaffAlert::send('Enquiry converted to order', "{$enquiry->enquiry_number} became order {$order->order_number}.", 'order', 'order.view', ['id' => $order->id]);

        return ['type' => 'order', 'id' => $order->id, 'number' => $order->order_number];
    }

    private function toServiceRequest(Customer $customer, CustomerEnquiry $enquiry, string $serviceType): array
    {
        $case = ServiceRequest::create([
            'request_id' => uniqid(),
            'service_type' => $serviceType,
            'customer_id' => $customer->id,
            'customer_address_id' => $enquiry->customer_address_id,
            'created_by' => $customer->id,
            'request_date' => now(),
            'request_source' => 'customer',
            'preferred_start_date' => $enquiry->preferred_date?->toDateString(),
            'preferred_time' => $enquiry->preferred_time,
            'additional_notes' => "From enquiry {$enquiry->enquiry_number}: {$enquiry->details}",
            'status' => 'pending',
        ]);
        $case->products()->create([
            'service_requests_id' => $case->id,
            'name' => $enquiry->subject,
            'description' => $enquiry->details,
            'service_charge' => 0,
            'images' => [],
        ]);
        $enquiry->update(['status' => 'converted', 'converted_type' => 'service_request', 'converted_id' => $case->id]);
        StaffAlert::send('Enquiry converted to service request', "{$enquiry->enquiry_number} became case {$case->request_id}.", 'service', 'service-request.view-quick-service-request', ['id' => $case->id]);

        return ['type' => 'service_request', 'id' => $case->id, 'number' => $case->request_id];
    }

    private function acceptedQuotation(CustomerEnquiry $enquiry): ?Quotation
    {
        return $enquiry->lead_id
            ? Quotation::with('products')->where('lead_id', $enquiry->lead_id)->whereIn('status', ['accepted', 'converted'])->latest('id')->first()
            : null;
    }

    private function present(CustomerEnquiry $e): array
    {
        $quotation = $e->lead_id ? Quotation::where('lead_id', $e->lead_id)->where('status', '!=', 'draft')->latest('id')->first() : null;
        $status = match (true) {
            $e->status === 'converted' || $e->status === 'closed' => $e->status,
            (bool) $quotation => 'quoted',
            $e->lead && $e->lead->status !== 'new' => 'in_review',
            default => $e->status,
        };

        return [
            'id' => $e->id,
            'enquiry_number' => $e->enquiry_number,
            'type' => $e->type,
            'type_label' => CustomerEnquiry::TYPES[$e->type] ?? $e->type,
            'subject' => $e->subject,
            'details' => $e->details,
            'budget' => $e->budget,
            'preferred_date' => $e->preferred_date?->toDateString(),
            'preferred_time' => $e->preferred_time,
            'status' => $status,
            'status_label' => CustomerEnquiry::STATUSES[$status] ?? $status,
            'quotation_id' => $quotation?->id,
            'quotation_status' => $quotation?->status,
            'can_convert' => ! $e->converted_type && $e->type !== 'amc_custom' && $quotation && in_array($quotation->status, ['accepted', 'converted'], true),
            'converted_type' => $e->converted_type,
            'converted_id' => $e->converted_id,
            'attachments' => array_map(fn ($a) => ['name' => $a['name'], 'url' => $this->mediaUrl($a['path'])], (array) $e->attachments),
            'created_at' => $e->created_at->toIso8601String(),
        ];
    }
}
