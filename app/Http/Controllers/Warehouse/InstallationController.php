<?php

namespace App\Http\Controllers\Warehouse;

use App\Helpers\FileUpload;
use App\Http\Controllers\Controller;
use App\Models\Installation;
use App\Models\Invoice;
use App\Models\ProductSerial;
use App\Models\ServiceRequest;
use App\Services\Warehouse\Deliveries;
use App\Services\Warehouse\Installations;
use App\Services\Warehouse\InvoiceStock;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use App\Support\RequestText;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Installation of sold units: the engineer must scan the same unit that is on the invoice. */
class InstallationController extends Controller
{
    use Listing;

    public function __construct(private Installations $service) {}

    public function index(Request $request)
    {
        RequestText::clean($request);
        $like = self::like($request);
        $status = $request->input('status');

        return $this->listing($request, [
            'title' => 'Installations', 'subtitle' => 'The unit on the invoice is scanned at the customer. No new serial number is created.', 'export' => 'installations', 'buttons' => [['Assign Installation', route('installations.create'), 'installations.create']],
            'rows' => self::rows()->when(isset(Installation::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when($request->integer('engineer_id'), fn ($q, $v) => $q->where('engineer_id', $v))
                ->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('scheduled_date', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('scheduled_date', '<=', $d))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('installation_number', 'like', $like)->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', $like))->orWhereHas('order', fn ($i) => $i->where('order_number', 'like', $like))->orWhereHas('serial', fn ($s) => $s->where('auto_generated_serial', 'like', $like)->orWhere('manual_serial', 'like', $like)))),
            'filters' => ['q' => ['Search', 'text', 'Number, invoice or serial'], 'engineer_id' => ['Engineer', 'select', self::engineers()], 'status' => ['Status', 'select', array_map(fn ($s) => $s[0], Installation::STATUSES)], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => ['Installation' => fn ($i) => self::link(route('installations.show', $i->id), $i->installation_number)] + self::columns(),
            'actions' => fn ($i) => [['Open', route('installations.show', $i->id)]],
        ]);
    }

    public static function rows()
    {
        return Installation::with(['serial.product', 'invoice', 'order', 'customer', 'engineer', 'serviceRequest'])->latest('id');
    }

    /** Also used by the installation report. */
    public static function columns(): array
    {
        return ['Invoice / Order' => fn ($i) => $i->saleReference(), 'Customer' => fn ($i) => self::person($i->customer), 'Product' => fn ($i) => $i->serial?->product?->product_name, 'SRB Serial' => fn ($i) => $i->serial?->final_serial, 'Manufacturer Serial' => fn ($i) => $i->serial?->manual_serial ?? '—', 'Engineer' => fn ($i) => self::person($i->engineer), 'Service Request' => fn ($i) => $i->serviceRequest?->request_id ?? '—',
            'Planned for' => fn ($i) => self::date($i->scheduled_date), 'Installed' => fn ($i) => self::date($i->completed_at, 'd M Y, h:i A'), 'Status' => fn ($i) => self::badge(Installation::STATUSES, $i->status)];
    }

    public function create(Request $request)
    {
        // From an invoice: choose one of its units. Otherwise scan the unit.
        $invoice = $request->integer('invoice') ? Invoice::with(['items.product', 'customer'])->where('status', '!=', 'cancelled')->find($request->integer('invoice')) : null;
        $busy = Installation::whereIn('status', ['assigned', 'scanned', 'completed'])->pluck('product_serial_id');
        $units = $invoice ? ProductSerial::with('product')->whereIn('id', $invoice->items->flatMap(fn ($i) => InvoiceStock::serialIds($i))->all() ?: [0])->whereNotIn('id', $busy)->whereNotIn('status', ['returned', 'active', 'scrap', 'damaged'])->get()->mapWithKeys(fn ($s) => [$s->final_serial => "{$s->final_serial} · {$s->product?->product_name}"])->all() : [];

        return view('warehouse.module.form', [
            'title' => 'Assign Installation', 'subtitle' => $invoice ? "Invoice {$invoice->invoice_number}, ".self::person($invoice->customer).($units ? '' : '. This invoice has no unit left to install.') : 'Scan the unit that was sold. The invoice and customer are found from it.', 'back' => route('installations.index'), 'action' => route('installations.store'), 'submit' => 'Assign Engineer',
            'fields' => [
                'code' => $invoice ? ['label' => 'Unit', 'type' => 'select', 'options' => $units, 'required' => true] : ['label' => 'SRB or manufacturer serial number', 'required' => true, 'maxlength' => 100],
                'engineer_id' => ['label' => 'Engineer', 'type' => 'select', 'options' => self::engineers(), 'required' => true], 'scheduled_date' => ['label' => 'Installation Date', 'type' => 'date', 'value' => now(), 'required' => true, 'col' => 'col-md-3'],
                'service_request_id' => ['label' => 'Service Request (optional)', 'type' => 'select', 'col' => 'col-md-9', 'options' => ServiceRequest::with('customer')->whereNull('deleted_at')->whereNotIn('status', ['cancelled', 'expired', 'completed'])->when($invoice, fn ($q) => $q->where('customer_id', $invoice->customer_id))->latest('id')->limit(300)->get()->mapWithKeys(fn ($r) => [$r->id => $r->request_id.' · '.self::person($r->customer)])->all()],
                'address' => ['label' => 'Installation Address', 'type' => 'textarea', 'max' => 500, 'value' => $invoice ? Deliveries::addressOf($invoice) : null, 'required' => true], 'remarks' => ['label' => 'Remarks', 'type' => 'textarea', 'max' => 500],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['code' => 'required|string|max:100', 'engineer_id' => ['required', Rule::exists('staff', 'id')->where('staff_role', 'engineer')->where('status', 'active')], 'scheduled_date' => 'required|date', 'service_request_id' => 'nullable|exists:service_requests,id', 'address' => 'required|string|max:500', 'remarks' => 'nullable|string|max:500']);
        $code = $d['code'];
        unset($d['code']);

        return $this->step(fn () => $this->service->assign($code, $d), fn ($j) => "{$j->installation_number} assigned.", fn ($j) => route('installations.show', $j->id));
    }

    public function show(Installation $installation)
    {
        $installation->load(['serial.product', 'invoice', 'order', 'serviceRequest', 'customer', 'engineer']);
        $forms = [];
        if (in_array($installation->status, ['assigned', 'scanned'], true) && PanelPermission::allowsRoute('installations.complete')) {
            $url = route('installations.complete', $installation->id);
            $forms[] = $installation->status === 'assigned'
                ? ['title' => 'Scan unit', 'action' => $url, 'submit' => 'Check unit', 'text' => 'Normally done by the engineer in the app.', 'fields' => ['do' => ['type' => 'hidden', 'value' => 'scan'], 'code' => ['label' => 'Serial number on the unit', 'required' => true, 'maxlength' => 100]]]
                : ['title' => 'Confirm Installation', 'action' => $url, 'submit' => 'Confirm Installation', 'color' => 'success', 'fields' => ['do' => ['type' => 'hidden', 'value' => 'complete'], 'remarks' => ['label' => 'Remarks', 'maxlength' => 500], 'photos' => ['label' => 'Photos', 'type' => 'file', 'multiple' => true, 'accept' => 'image/*']]];
            $forms[] = ['title' => 'Cancel installation', 'action' => $url, 'submit' => 'Cancel', 'color' => 'outline-danger', 'fields' => ['do' => ['type' => 'hidden', 'value' => 'cancel'], 'remarks' => ['label' => 'Reason', 'required' => true, 'maxlength' => 500]]];
        }
        $s = $installation->serial;

        return view('warehouse.module.show', [
            'heading' => $installation->installation_number, 'status' => self::badge(Installation::STATUSES, $installation->status), 'back' => route('installations.index'), 'forms' => $forms, 'links' => [PanelPermission::allowsRoute('track-product.show') ? ['Track Unit', route('track-product.show', $s->id)] : null],
            'facts' => ['Invoice / Order' => $installation->saleReference(), 'Customer' => self::person($installation->customer), 'Phone' => $installation->customer?->phone, 'Installation Address' => $installation->address, 'Product' => $s?->product?->product_name, 'SRB Serial Number' => $s?->final_serial, 'Manufacturer Serial Number' => $s?->manual_serial, 'Unit now' => self::badge(ProductSerial::STATUSES, $s?->status),
                'Assigned Engineer' => self::person($installation->engineer), 'Installation Date' => self::date($installation->scheduled_date), 'Service Request' => $installation->serviceRequest?->request_id, 'Unit scanned' => $installation->scanned_at ? self::date($installation->scanned_at, 'd M Y, h:i A') : null, 'Completed' => $installation->completed_at ? self::date($installation->completed_at, 'd M Y, h:i A') : null, 'Remarks' => $installation->remarks],
            'files' => collect($installation->photos)->values()->map(fn ($p, $i) => ['Photo '.($i + 1), asset($p)])->all(),
        ]);
    }

    public function complete(Request $request, Installation $installation)
    {
        $d = $request->validate(['do' => 'required|in:scan,complete,cancel', 'code' => 'nullable|required_if:do,scan|string|max:100', 'remarks' => 'nullable|required_if:do,cancel|string|max:500', 'photos' => 'nullable|array|max:5', 'photos.*' => 'image|max:8192']);
        $photos = array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/installations/'), $request->file('photos', []));

        return $this->step(fn () => match ($d['do']) {
            'scan' => $this->service->scan($installation, $d['code']), 'complete' => $this->service->complete($installation, $d['remarks'] ?? null, $photos), 'cancel' => $this->service->cancel($installation, $d['remarks']),
        }, ['scan' => 'The unit matches the invoice.', 'complete' => 'Installation completed. The unit is linked to the customer\'s warranty.', 'cancel' => 'Installation cancelled.'][$d['do']]);
    }
}
