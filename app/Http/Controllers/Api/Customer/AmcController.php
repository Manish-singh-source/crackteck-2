<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\Amc;
use App\Models\AmcChangeLog;
use App\Models\AmcChangeRequest;
use App\Models\AmcPlan;
use App\Models\AmcProduct;
use App\Models\AmcScheduleMeeting;
use App\Models\AmcTicket;
use App\Models\DeviceSpecificDiagnosis;
use App\Models\Invoice;
use App\Models\ServiceRequest;
use App\Services\AmcChangeRequestService;
use App\Services\AmcLifecycleService;
use App\Services\CustomerServiceReport;
use App\Services\StaffAlert;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Customer side of an AMC contract: devices and history, visits, breakdown requests, changes, reports, invoices. */
class AmcController extends CustomerController
{
    public function overview(Request $request, $id, AmcLifecycleService $lifecycle)
    {
        $amc = $this->amc($request, $id);
        $visits = $this->visits($amc);

        return $this->ok([
            'id' => $amc->id,
            'request_id' => $amc->request_id,
            'status' => $amc->status,
            'amc_type' => $amc->amc_type,
            'plan' => $amc->amcPlan?->only(['id', 'plan_name', 'plan_code', 'duration', 'total_visits', 'total_cost']),
            'start_date' => $amc->contractStart()?->toDateString(),
            'end_date' => $amc->contractEnd()?->toDateString(),
            'days_to_renewal' => $amc->daysToRenewal(),
            'payment_status' => $amc->payment_status,
            'payment_due' => $amc->payment_status === 'paid' ? 0 : $lifecycle->billed($amc),
            'devices' => $amc->amcProducts->map(fn ($d) => $this->device($d))->values(),
            'visits' => $visits->map(fn ($v) => $this->visit($v))->values(),
            'tickets' => AmcTicket::where('amc_id', $amc->id)->latest('id')->get()->map(fn ($t) => $t->only(['id', 'ticket_no', 'subject', 'description', 'status', 'priority', 'product_name', 'created_at'])),
            'change_requests' => AmcChangeRequest::with('plan')->where('amc_id', $amc->id)->latest('id')->get()->map(fn ($c) => $this->change($c)),
            'invoices' => Invoice::where('amc_id', $amc->id)->whereNotIn('status', ['draft', 'cancelled'])->latest('id')->get()
                ->map(fn ($i) => ['id' => $i->id, 'invoice_number' => $i->invoice_number, 'date' => $i->invoice_date, 'total' => (float) $i->total_amount, 'paid' => (float) $i->paid_amount, 'status' => $i->status]),
            'history' => AmcChangeLog::where('amc_id', $amc->id)->latest('id')->get()->map(fn ($l) => ['action' => $l->action, 'details' => $l->details, 'amount' => (float) $l->amount, 'at' => $l->created_at]),
            'upgrade_plans' => $this->plans()->filter(fn ($p) => $amc->amcPlan && $p->id !== $amc->amcPlan->id && (float) $p->total_cost >= (float) $amc->amcPlan->total_cost
                && (int) $p->total_visits >= (int) $amc->amcPlan->total_visits && (int) $p->duration >= (int) $amc->amcPlan->duration)->values(),
            'renewal_plans' => $this->plans()->values(),
            'can_change' => $amc->status === 'active',
        ]);
    }

    /** One covered device: details and everything that happened to it. */
    public function showDevice(Request $request, $id, $deviceId)
    {
        $amc = $this->amc($request, $id);
        $device = $amc->amcProducts->firstWhere('id', (int) $deviceId) ?? $this->abortWith('Device not found on this AMC.', 404);

        $visits = $this->visits($amc)->keyBy('service_request_id');
        $cases = ServiceRequest::with(['products.diagnosisDetails.assignedEngineer.engineer'])
            ->whereIn('id', $visits->keys()->filter())->get();

        $history = [];
        $parts = collect();
        foreach ($cases as $case) {
            $product = $case->products->first(fn ($p) => $this->sameDevice($device, $p));
            if (! $product) {
                continue;
            }
            $visit = $visits->get($case->id);
            $engineers = $product->diagnosisDetails->map(fn ($d) => $d->assignedEngineer?->engineer)->filter()->push($visit->activeAssignment?->engineer)->filter()->unique('id');
            $used = DB::table('service_request_product_request_parts as p')->leftJoin('products as pr', 'pr.id', '=', 'p.part_id')
                ->where('p.request_id', $case->id)->where('p.product_id', $product->id)->whereNull('p.deleted_at')->whereIn('p.status', ['delivered', 'used'])
                ->get(['pr.product_name as name', 'p.requested_quantity', 'p.used_quantity'])
                ->map(fn ($r) => ['name' => $r->name ?: 'Spare part', 'quantity' => (int) ($r->used_quantity ?: $r->requested_quantity), 'visit' => $visit->visits_count]);
            $parts = $parts->concat($used);
            $history[] = [
                'visit' => $visit->visits_count,
                'visit_id' => $visit->id,
                'date' => ($visit->completed_at ?: $visit->rescheduled_at ?: $visit->scheduled_at),
                'status' => $visit->status,
                'engineers' => $engineers->map(fn ($e) => trim($e->first_name.' '.$e->last_name))->values(),
                'issues' => array_values(array_filter($product->diagnosisDetails->pluck('diagnosis_notes')->all())),
                'solutions' => array_values(array_filter(array_merge([$product->work_performed], DB::table('remote_support_diagnoses')->where('service_request_product_id', $product->id)->pluck('fix_description')->all()))),
                'recommendation' => $product->recommendation,
                'report_available' => $visit->status === 'completed',
            ];
        }

        $tickets = AmcTicket::where('amc_id', $amc->id)->where('amc_product_id', $device->id)->latest('id')->get();

        return $this->ok($this->device($device) + [
            'service_history' => collect($history)->sortByDesc('visit')->values(),
            'issues_reported' => $tickets->map(fn ($t) => ['ticket_no' => $t->ticket_no, 'subject' => $t->subject, 'description' => $t->description, 'status' => $t->status, 'at' => $t->created_at])->values(),
            'spare_parts_used' => $parts->values(),
            'transactions' => AmcChangeLog::where('amc_id', $amc->id)->where('details', 'like', '%'.addcslashes((string) $device->name, '%_\\').'%')->get()
                ->map(fn ($l) => ['action' => $l->action, 'details' => $l->details, 'amount' => (float) $l->amount, 'at' => $l->created_at])->values(),
        ]);
    }

    public function rescheduleVisit(Request $request, $id, $visitId)
    {
        $amc = $this->amc($request, $id);
        $visit = $amc->amcScheduleMeetings()->findOrFail($visitId);
        $data = $this->check($request, ['date' => 'required|date|after:today', 'reason' => 'nullable|string|max:500']);
        if ($visit->status !== 'scheduled') {
            $this->abortWith('Only an upcoming visit can be rescheduled.');
        }
        $date = Carbon::parse($data['date'])->startOfDay();
        if ($amc->contractEnd() && $date->gt($amc->contractEnd())) {
            $this->abortWith('Choose a date within the contract period (up to '.$amc->contractEnd()->format('d M Y').').');
        }

        DB::transaction(function () use ($visit, $date) {
            $visit->update(['rescheduled_at' => $date]);
            if ($visit->service_request_id) {
                ServiceRequest::whereKey($visit->service_request_id)->update(['reschedule_date' => $date->toDateString()]);
            }
        });
        StaffAlert::send('AMC visit rescheduled by customer', "AMC {$amc->request_id}, visit {$visit->visits_count} moved to {$date->format('d M Y')}".(! empty($data['reason']) ? ": {$data['reason']}" : '.'), 'amc', 'amcs-request.view', ['id' => $amc->id]);

        return $this->ok($this->visit($visit->fresh()), 'Visit rescheduled.');
    }

    /** Breakdown / service request under the contract: as many as the customer needs. */
    public function raiseTicket(Request $request, $id)
    {
        $amc = $this->amc($request, $id);
        $data = $this->check($request, [
            'subject' => 'required|string|max:255',
            'description' => 'required|string|max:2000',
            'priority' => 'nullable|in:low,medium,high',
            'amc_product_id' => 'nullable|integer',
        ]);
        if ($amc->status !== 'active' || $amc->renewalState() === 'expired') {
            $this->abortWith('Service requests can be raised only on an active AMC.');
        }
        $device = ! empty($data['amc_product_id'])
            ? ($amc->amcProducts->firstWhere('id', (int) $data['amc_product_id']) ?? $this->abortWith('Device not found on this AMC.'))
            : null;

        $ticket = AmcTicket::create([
            'ticket_no' => AmcTicket::generateTicketNo(),
            'customer_id' => $amc->customer_id,
            'amc_id' => $amc->id,
            'amc_product_id' => $device?->id,
            'service_id' => $amc->request_id,
            'barcode_value' => $device?->barcode,
            'serial_number' => $device?->sku ?: $device?->mac_address,
            'product_name' => $device?->name,
            'product_brand' => $device?->brand,
            'product_model' => $device?->model_no,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'priority' => $data['priority'] ?? 'low',
            'status' => 'pending',
        ]);
        StaffAlert::send('New AMC service request', "{$ticket->ticket_no}: {$ticket->subject} (AMC {$amc->request_id})", 'support', 'support-ticket.view', ['id' => $ticket->id]);

        return $this->ok($ticket->only(['id', 'ticket_no', 'subject', 'status']), 'Service request raised.', 201);
    }

    public function requestChange(Request $request, $id)
    {
        $amc = $this->amc($request, $id);
        $data = $this->check($request, [
            'type' => 'required|in:add_device,upgrade,extension',
            'amc_plan_id' => 'required_unless:type,add_device|nullable|integer|exists:amc_plans,id',
            'customer_note' => 'nullable|string|max:1000',
            'device' => 'required_if:type,add_device|nullable|array',
            'device.name' => 'required_if:type,add_device|nullable|string|max:255',
            'device.type' => 'nullable|string|max:100',
            'device.brand' => 'required_if:type,add_device|nullable|string|max:255',
            'device.model_no' => 'nullable|string|max:255',
            'device.sku' => 'nullable|string|max:255',
            'device.mac_address' => 'nullable|string|max:255',
            'device.description' => 'nullable|string|max:1000',
        ]);
        // A finished contract can still be extended.
        if ($data['type'] !== 'extension' && $amc->status !== 'active') {
            $this->abortWith('Only an active AMC can be changed.');
        }
        if (AmcChangeRequest::where('amc_id', $amc->id)->where('type', $data['type'])->whereIn('status', ['requested', 'quoted'])->exists() && $data['type'] !== 'add_device') {
            $this->abortWith('A request of this kind is already open for this AMC.');
        }

        $device = null;
        if ($data['type'] === 'add_device') {
            $device = array_filter($data['device'], fn ($v) => $v !== null && $v !== '');
            if (! empty($device['type']) && ($known = DeviceSpecificDiagnosis::where('device_type', $device['type'])->first())) {
                $device['type'] = $known->id;
            }
        }
        $change = AmcChangeRequest::create([
            'customer_id' => $amc->customer_id,
            'amc_id' => $amc->id,
            'type' => $data['type'],
            'amc_plan_id' => $data['type'] === 'add_device' ? null : $data['amc_plan_id'],
            'device' => $device,
            'customer_note' => $data['customer_note'] ?? null,
        ]);
        StaffAlert::send('AMC change requested', "{$change->request_number}: ".AmcChangeRequest::TYPES[$change->type]." on AMC {$amc->request_id}.", 'amc', 'app-desk.changes.index');

        return $this->ok($this->change($change->load('plan')), 'Request sent. You will receive a quotation.', 201);
    }

    public function decideChange(Request $request, $changeId, AmcChangeRequestService $changes)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, ['decision' => 'required|in:approve,decline']);
        $change = AmcChangeRequest::where('customer_id', $customer->id)->findOrFail($changeId);

        if ($data['decision'] === 'decline') {
            $changes->decline($change);
        } else {
            $change = $changes->approve($change);
        }
        StaffAlert::send('AMC quotation '.($data['decision'] === 'approve' ? 'approved' : 'declined'), "{$change->request_number} was {$data['decision']}d by the customer.", 'amc', 'app-desk.changes.index');

        return $this->ok($this->change($change->fresh('plan')), $data['decision'] === 'approve' ? 'Approved. The contract has been updated.' : 'Quotation declined.');
    }

    public function visitReport(Request $request, $id, $visitId, CustomerServiceReport $report)
    {
        $amc = $this->amc($request, $id);
        $visit = $amc->amcScheduleMeetings()->findOrFail($visitId);
        if ($visit->status !== 'completed') {
            $this->abortWith('The report is available once the visit is completed.');
        }
        if ($case = ServiceRequest::find($visit->service_request_id)) {
            return $report->download($case);
        }

        return Pdf::loadView('pdf.customer-visit-report', ['amc' => $amc, 'visit' => $visit])->download("visit-report-{$amc->request_id}-{$visit->visits_count}.pdf");
    }

    public function invoicePdf(Request $request, $id, $invoiceId)
    {
        $amc = $this->amc($request, $id);
        $invoice = Invoice::with('items')->where('amc_id', $amc->id)->whereNotIn('status', ['draft', 'cancelled'])->findOrFail($invoiceId);

        return Pdf::loadView('pdf.customer-amc-invoice', ['amc' => $amc, 'invoice' => $invoice])->download($invoice->invoice_number.'.pdf');
    }

    private function amc(Request $request, $id): Amc
    {
        $customer = $this->customer($request);

        return Amc::with(['amcPlan', 'amcProducts', 'customer', 'customerAddress'])->where('customer_id', $customer->id)->findOrFail($id);
    }

    private function visits(Amc $amc): Collection
    {
        return $amc->amcScheduleMeetings()->with('activeAssignment.engineer')->orderBy('visits_count')->get();
    }

    private function plans(): Collection
    {
        return AmcPlan::where('status', 'active')->orderBy('duration')->get(['id', 'plan_name', 'duration', 'total_visits', 'total_cost']);
    }

    private function sameDevice(AmcProduct $device, $product): bool
    {
        foreach (['sku', 'mac_address'] as $key) {
            if (filled($device->{$key}) && filled($product->{$key})) {
                return $device->{$key} === $product->{$key};
            }
        }

        return $product->name === $device->name && (string) $product->model_no === (string) $device->model_no;
    }

    private function device(AmcProduct $d): array
    {
        $type = is_numeric($d->type) ? DeviceSpecificDiagnosis::find($d->type)?->device_type : $d->type;

        return [
            'id' => $d->id,
            'name' => $d->name,
            'device_type' => $type,
            'brand' => $d->brand,
            'model_no' => $d->model_no,
            'serial_number' => $d->sku,
            'mac_address' => $d->mac_address,
            'configuration' => $d->description,
            'purchase_date' => $d->purchase_date,
            'barcode' => $d->barcode,
            'status' => $d->status,
            'images' => array_map(fn ($i) => $this->mediaUrl($i), (array) $d->images),
        ];
    }

    private function visit(AmcScheduleMeeting $v): array
    {
        $engineer = $v->activeAssignment?->engineer;

        return [
            'id' => $v->id,
            'number' => $v->visits_count,
            'status' => $v->status,
            'scheduled_at' => $v->rescheduled_at ?: $v->scheduled_at,
            'completed_at' => $v->completed_at,
            'service_request_id' => $v->service_request_id,
            'engineer' => $engineer ? trim($engineer->first_name.' '.$engineer->last_name) : null,
            'remarks' => $v->status === 'completed' ? $v->remarks : null,
            'can_reschedule' => $v->status === 'scheduled',
            'report_available' => $v->status === 'completed',
        ];
    }

    private function change(AmcChangeRequest $c): array
    {
        return [
            'id' => $c->id,
            'request_number' => $c->request_number,
            'type' => $c->type,
            'type_label' => AmcChangeRequest::TYPES[$c->type] ?? $c->type,
            'status' => $c->status,
            'status_label' => AmcChangeRequest::STATUSES[$c->status] ?? $c->status,
            'plan_name' => $c->plan?->plan_name,
            'device_name' => $c->device['name'] ?? null,
            'quoted_amount' => $c->quoted_amount !== null ? (float) $c->quoted_amount : null,
            'customer_note' => $c->customer_note,
            'staff_note' => $c->staff_note,
            'created_at' => $c->created_at,
        ];
    }
}
