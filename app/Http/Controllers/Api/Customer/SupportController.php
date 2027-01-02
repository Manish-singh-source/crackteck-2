<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\AmcTicket;
use App\Models\CustomerComplaint;
use App\Models\CustomerDisclaimer;
use App\Models\QuotationInvoice;
use App\Models\ServiceRequest;
use App\Models\SupportChat;
use App\Services\StaffAlert;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Support contacts and FAQs, complaints, support history, account type and disclaimers. */
class SupportController extends CustomerController
{
    /** Public: the signup screen needs the disclaimer text before there is an account. */
    public function info()
    {
        $disclaimers = config('customer_app.disclaimers');

        return $this->ok([
            'contact' => config('customer_app.support'),
            'faqs' => config('customer_app.faqs'),
            'disclaimers' => $disclaimers,
            'disclaimer_version' => config('customer_app.disclaimer_version'),
            'complaint_categories' => CustomerComplaint::CATEGORIES,
        ]);
    }

    public function complaints(Request $request)
    {
        $customer = $this->customer($request);

        return $this->ok(CustomerComplaint::with('updates')->where('customer_id', $customer->id)->latest('id')->get()->map(fn ($c) => $this->complaint($c))->values());
    }

    public function createComplaint(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, [
            'subject' => 'required|string|max:255',
            'description' => 'required|string|max:3000',
            'category' => 'required|in:'.implode(',', array_keys(CustomerComplaint::CATEGORIES)),
            'service_request_id' => 'nullable|integer',
        ]);
        if (! empty($data['service_request_id']) && ! ServiceRequest::where('customer_id', $customer->id)->whereKey($data['service_request_id'])->exists()) {
            $this->abortWith('Service request not found.');
        }

        $complaint = Cache::lock('complaint-number', 10)->block(5, fn () => DB::transaction(function () use ($data, $customer) {
            $complaint = CustomerComplaint::create($data + ['customer_id' => $customer->id, 'source' => 'app', 'status' => 'open', 'priority' => 'medium']);
            $complaint->updates()->create(['type' => 'created', 'to_status' => 'open', 'note' => 'Raised by the customer from the app.']);

            return $complaint;
        }));
        StaffAlert::send('New complaint (Customer App)', "{$complaint->complaint_no}: {$complaint->subject}", 'support', 'complaints.show', ['complaint' => $complaint->id]);

        return $this->ok($this->complaint($complaint->load('updates')), 'Complaint registered.', 201);
    }

    /** Everything the customer raised with support, newest first. */
    public function history(Request $request)
    {
        $customer = $this->customer($request);
        $rows = CustomerComplaint::where('customer_id', $customer->id)->get()
            ->map(fn ($c) => ['type' => 'complaint', 'id' => $c->id, 'number' => $c->complaint_no, 'title' => $c->subject, 'status' => CustomerComplaint::STATUSES[$c->status] ?? $c->status, 'at' => $c->created_at->toIso8601String()])
            ->concat(AmcTicket::where('customer_id', $customer->id)->get()
                ->map(fn ($t) => ['type' => 'amc_ticket', 'id' => $t->id, 'number' => $t->ticket_no, 'title' => $t->subject, 'status' => ucwords(str_replace('_', ' ', $t->status)), 'amc_id' => $t->amc_id, 'at' => $t->created_at->toIso8601String()]))
            ->concat(SupportChat::where('customer_id', $customer->id)->get()
                ->map(fn ($c) => ['type' => 'chat', 'id' => $c->id, 'number' => null, 'title' => $c->subject, 'status' => ucfirst($c->status), 'at' => ($c->last_message_at ?? $c->created_at)->toIso8601String()]));

        return $this->ok($rows->sortByDesc('at')->values());
    }

    /** PDF of a service / quotation invoice of this customer. */
    public function invoicePdf(Request $request, $id)
    {
        $customer = $this->customer($request);
        $invoice = QuotationInvoice::with('items')
            ->whereHas('quoteDetails.leadDetails', fn ($q) => $q->where('customer_id', $customer->id))
            ->findOrFail($id);

        return Pdf::loadView('pdf.customer-quotation-invoice', ['invoice' => $invoice, 'customer' => $customer])
            ->download(($invoice->invoice_number ?: 'invoice-'.$invoice->id).'.pdf');
    }

    public function acceptDisclaimer(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, [
            'type' => 'required|in:'.implode(',', array_keys(config('customer_app.disclaimers'))),
            'context_id' => 'nullable|integer',
        ]);
        CustomerDisclaimer::create($data + [
            'customer_id' => $customer->id,
            'version' => config('customer_app.disclaimer_version'),
            'ip' => $request->ip(),
            'accepted_at' => now(),
        ]);

        return $this->ok(null, 'Recorded.', 201);
    }

    public function accountType(Request $request)
    {
        $customer = $this->customer($request);

        return $this->ok(['account_type' => $customer->account_type, 'has_company_details' => $customer->companyDetails()->exists()]);
    }

    public function updateAccountType(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, ['account_type' => 'required|in:individual,business']);
        if ($data['account_type'] === 'business' && ! $customer->companyDetails()->whereNotNull('company_name')->exists()) {
            $this->abortWith('Add your company details first.', 422);
        }
        $customer->forceFill(['account_type' => $data['account_type']])->save();

        return $this->accountType($request);
    }

    private function complaint(CustomerComplaint $c): array
    {
        return [
            'id' => $c->id,
            'complaint_no' => $c->complaint_no,
            'subject' => $c->subject,
            'description' => $c->description,
            'category' => CustomerComplaint::CATEGORIES[$c->category] ?? $c->category,
            'status' => $c->status,
            'status_label' => CustomerComplaint::STATUSES[$c->status] ?? $c->status,
            'resolution' => $c->resolution_details,
            'created_at' => $c->created_at->toIso8601String(),
            // Internal notes and assignments are not shown to the customer.
            'timeline' => $c->updates->whereNotNull('to_status')->sortBy('id')
                ->map(fn ($u) => ['status' => CustomerComplaint::STATUSES[$u->to_status] ?? $u->to_status, 'at' => $u->created_at->toIso8601String()])->values(),
        ];
    }
}
