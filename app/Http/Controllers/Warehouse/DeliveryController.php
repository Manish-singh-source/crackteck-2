<?php

namespace App\Http\Controllers\Warehouse;

use App\Helpers\FileUpload;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\ProductSerial;
use App\Models\Staff;
use App\Models\StockDelivery;
use App\Services\Accounts\AccountsLedger;
use App\Services\Warehouse\Deliveries;
use App\Services\Warehouse\InvoiceStock;
use App\Services\Warehouse\Otp;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use App\Support\RequestText;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;

/** Delivery of sales invoices: assign, scan and dispatch, scan and hand over with the customer's OTP. */
class DeliveryController extends Controller
{
    use Listing;

    public function __construct(private Deliveries $service) {}

    public function index(Request $request)
    {
        RequestText::clean($request);
        $like = self::like($request);
        $tab = $request->input('tab') === 'waiting' || isset(StockDelivery::STATUSES[$request->input('tab')]) || $request->input('tab') === 'all' ? $request->input('tab') : 'waiting';
        $count = StockDelivery::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        $tabs = [['Waiting for assignment ('.self::waiting()->count().')', route('stock-deliveries.index'), $tab === 'waiting']];
        foreach (StockDelivery::STATUSES as $k => $s) {
            $tabs[] = [$s[0].' ('.($count[$k] ?? 0).')', route('stock-deliveries.index', ['tab' => $k]), $tab === $k];
        }
        $tabs[] = ['All', route('stock-deliveries.index', ['tab' => 'all']), $tab === 'all'];
        $common = ['title' => 'Delivery Management', 'subtitle' => 'Only the exact units allocated to an invoice can be dispatched and delivered.', 'tabs' => $tabs];
        if ($tab === 'waiting') {
            return $this->listing($request, $common + [
                'rows' => self::waiting()->with(['customer', 'items.product'])->when($like, fn ($q) => $q->where('invoice_number', 'like', $like))->latest('id'), 'filters' => ['q' => ['Invoice Number', 'text', '']],
                'columns' => ['Invoice' => fn ($i) => $i->invoice_number, 'Date' => fn ($i) => self::date($i->invoice_date), 'Customer' => fn ($i) => self::person($i->customer), 'Products' => fn ($i) => $i->items->whereNotNull('product_id')->map(fn ($x) => $x->product?->product_name.' × '.$x->quantity)->implode(', ')],
                'actions' => fn ($i) => [PanelPermission::allowsRoute('stock-deliveries.create') ? ['Assign Delivery', route('stock-deliveries.create', ['invoice' => $i->id])] : null],
                'note' => 'Invoices with reserved goods and no open delivery.',
            ]);
        }

        return $this->listing($request, $common + [
            'export' => 'deliveries',
            'rows' => StockDelivery::with(['invoice', 'customer', 'person', 'items.product'])->when($tab !== 'all', fn ($q) => $q->where('status', $tab))->when($request->integer('person_id'), fn ($q, $v) => $q->where('delivery_person_id', $v))
                ->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('delivery_number', 'like', $like)->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', $like))->orWhereHas('customer', fn ($c) => $c->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('phone', 'like', $like))))->latest('id'),
            'filters' => ['q' => ['Search', 'text', 'Delivery, invoice or customer'], 'person_id' => ['Delivery Person', 'select', self::people()], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => ['Delivery' => fn ($d) => self::link(route('stock-deliveries.show', $d->id), $d->delivery_number), 'Invoice' => fn ($d) => $d->invoice?->invoice_number, 'Customer' => fn ($d) => self::person($d->customer), 'Delivery Person' => fn ($d) => self::person($d->person), 'Products' => fn ($d) => $d->items->map(fn ($x) => $x->product?->product_name.' × '.$x->quantity)->implode(', '),
                'Payment' => fn ($d) => StockDelivery::PAYMENTS[$d->payment_type], 'Dispatched' => fn ($d) => self::date($d->dispatched_at, 'd M Y, h:i A'), 'Delivered' => fn ($d) => self::date($d->delivered_at, 'd M Y, h:i A'), 'Status' => fn ($d) => self::badge(StockDelivery::STATUSES, $d->status)],
            'actions' => fn ($d) => [['Open', route('stock-deliveries.show', $d->id)]],
        ]);
    }

    /** Invoices whose goods are reserved and not on an open delivery. */
    public static function waiting()
    {
        return Invoice::where('fulfilment', 'reserved')->where('status', '!=', 'cancelled')->whereDoesntHave('deliveries', fn ($q) => $q->whereIn('status', ['assigned', 'dispatched']));
    }

    /** Delivery people first; engineers deliver too. */
    private static function people(): array
    {
        return Staff::whereIn('staff_role', ['delivery_man', 'engineer'])->where('status', 'active')->orderBy('staff_role')->orderBy('first_name')->get()->mapWithKeys(fn ($s) => [$s->id => self::person($s).($s->staff_role === 'engineer' ? ' (engineer)' : '')])->all();
    }

    public function create(Request $request)
    {
        if (! $request->filled('invoice')) {
            return redirect()->route('stock-deliveries.index');
        }

        $invoice = self::waiting()->with(['customer', 'items.product', 'items.warehouse'])->findOrFail($request->integer('invoice'));
        $balance = Deliveries::balance($invoice);

        return view('warehouse.module.show', [
            'heading' => 'Assign delivery for '.$invoice->invoice_number, 'back' => route('stock-deliveries.index'),
            'facts' => ['Invoice Number' => $invoice->invoice_number, 'Customer' => self::person($invoice->customer), 'Phone' => $invoice->customer?->phone, 'Invoice total' => self::money($invoice->total_amount), 'Still to pay' => self::money($balance)],
            'tables' => [['Assigned products', ['Product', 'Quantity', 'Warehouse', 'Serial numbers (manufacturer)'], $invoice->items->whereNotNull('product_id')->map(fn ($i) => [$i->product?->product_name, $i->quantity, $i->warehouse?->name, self::codes(InvoiceStock::serialIds($i))])]],
            'forms' => [['title' => 'Delivery', 'action' => route('stock-deliveries.store'), 'submit' => 'Assign Delivery', 'fields' => [
                'invoice_id' => ['type' => 'hidden', 'value' => $invoice->id], 'delivery_person_id' => ['label' => 'Delivery Person', 'type' => 'select', 'options' => self::people(), 'required' => true], 'address' => ['label' => 'Delivery Address', 'type' => 'textarea', 'value' => Deliveries::addressOf($invoice), 'required' => true, 'max' => 500],
                'scheduled_date' => ['label' => 'Delivery Date', 'type' => 'date', 'value' => now()], 'payment_type' => ['label' => 'Payment', 'type' => 'select', 'options' => StockDelivery::PAYMENTS, 'value' => $balance <= 0 ? 'prepaid' : 'cod', 'required' => true, 'hint' => 'Prepaid: the invoice must be fully paid before the delivery can be completed.'], 'remarks' => ['label' => 'Remarks'],
            ]]],
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['invoice_id' => 'required|integer', 'delivery_person_id' => ['required', Rule::exists('staff', 'id')->whereIn('staff_role', ['delivery_man', 'engineer'])->where('status', 'active')], 'address' => 'required|string|max:500', 'scheduled_date' => 'nullable|date', 'payment_type' => 'required|in:'.implode(',', array_keys(StockDelivery::PAYMENTS)), 'remarks' => 'nullable|string|max:255']);
        $invoice = Invoice::findOrFail($d['invoice_id']);
        unset($d['invoice_id']);

        return $this->step(fn () => $this->service->assign($invoice, $d), fn ($x) => "{$x->delivery_number} assigned.", fn ($x) => route('stock-deliveries.show', $x->id));
    }

    private static function codes(array $ids): string
    {
        return ProductSerial::whereIn('id', $ids ?: [0])->get()->map(fn ($s) => $s->final_serial.($s->manual_serial ? " ({$s->manual_serial})" : ''))->implode(', ') ?: '—';
    }

    public function show(StockDelivery $delivery)
    {
        $delivery->load(['items.product', 'items.warehouse', 'invoice', 'customer', 'person', 'dispatcher', 'completer']);
        $may = fn (string $r) => PanelPermission::allowsRoute("stock-deliveries.{$r}");
        $open = in_array($delivery->status, ['assigned', 'dispatched'], true);
        $missing = $open ? Deliveries::missing($delivery) : 0;
        $sent = $delivery->status === 'assigned';
        $balance = $open ? Deliveries::balance($delivery->invoice) : 0;
        $forms = [];
        if ($open && $missing && $may('scan')) {
            $forms[] = ['title' => $sent ? 'Scan for dispatch' : 'Scan at the customer', 'action' => route('stock-deliveries.scan', $delivery->id), 'submit' => 'Check unit', 'text' => "{$missing} unit(s) still to scan.", 'fields' => ['code' => ['label' => 'SRB serial number', 'required' => true, 'maxlength' => 100]]];
        }
        if ($sent && ! $missing && $may('dispatch')) {
            $forms[] = ['title' => 'Dispatch', 'action' => route('stock-deliveries.dispatch', $delivery->id), 'submit' => 'Confirm Dispatch', 'color' => 'success', 'text' => 'Warehouse stock goes down now.', 'fields' => []];
        }
        if ($delivery->status === 'dispatched' && ! $missing && $may('complete')) {
            $pay = $balance > 0 && $delivery->payment_type === 'cod' ? ['payment_mode' => ['label' => 'Collected '.self::money($balance).' by', 'type' => 'select', 'options' => AccountsLedger::MODES, 'required' => true], 'payment_reference' => ['label' => 'Payment reference', 'maxlength' => 100]] : [];
            $common = ['received_by_name' => ['label' => 'Received by', 'maxlength' => 100], 'photos' => ['label' => 'Delivery proof', 'type' => 'file', 'multiple' => true, 'accept' => 'image/*']];
            $forms[] = ['title' => 'Customer OTP', 'action' => route('stock-deliveries.otp', $delivery->id), 'submit' => $delivery->otp ? 'Send a new OTP' : 'Send OTP to customer', 'color' => 'outline-primary', 'fields' => []];
            if ($delivery->otp) {
                $forms[] = ['title' => 'Complete delivery', 'action' => route('stock-deliveries.complete', $delivery->id), 'submit' => 'Confirm Delivery', 'color' => 'success', 'fields' => ['otp' => ['label' => 'Customer OTP', 'required' => true, 'maxlength' => 6, 'hint' => Otp::hint($delivery)]] + $pay + $common];
            }
            if ($may('complete-office')) {
                $forms[] = ['title' => 'Complete without OTP', 'action' => route('stock-deliveries.complete-office', $delivery->id), 'submit' => 'Confirm without OTP', 'color' => 'outline-secondary', 'text' => 'Only when the customer cannot receive an OTP. Your name and the note are kept.', 'fields' => ['note' => ['label' => 'Why, and how the customer confirmed', 'type' => 'textarea', 'required' => true, 'max' => 500]] + $pay + $common];
            }
        }
        if ($open && $may('cancel')) {
            $forms[] = ['title' => $sent ? 'Cancel delivery' : 'Not delivered', 'action' => route('stock-deliveries.cancel', $delivery->id), 'submit' => $sent ? 'Cancel delivery' : 'Goods are back in the warehouse', 'color' => 'outline-danger', 'text' => 'The goods stay reserved for the invoice and can be assigned again.', 'fields' => ['reason' => ['label' => 'Reason', 'required' => true]]];
        }
        $scan = fn ($i, $s, $col) => in_array($s->id, $i->{$col} ?? [], true) ? new HtmlString('<span class="text-success">✓ matches</span>') : '—';
        $units = $delivery->items->flatMap(fn ($i) => $i->serial_ids ? ProductSerial::whereIn('id', $i->serial_ids)->get()->map(fn ($s) => [$i->product?->product_name, 1, $i->warehouse?->name, PanelPermission::allowsRoute('track-product.show') ? self::link(route('track-product.show', $s->id), $s->final_serial) : $s->final_serial, $s->manual_serial ?? '—', $scan($i, $s, 'dispatch_scans'), $scan($i, $s, 'delivery_scans')])
            : [[$i->product?->product_name, $i->quantity, $i->warehouse?->name, 'Not serialized', '—', '—', '—']]);

        return view('warehouse.module.show', [
            'heading' => $delivery->delivery_number, 'status' => self::badge(StockDelivery::STATUSES, $delivery->status), 'back' => route('stock-deliveries.index', ['tab' => $delivery->status]), 'forms' => $forms,
            'links' => [PanelPermission::allowsRoute('accounts.invoices.show') ? ['Invoice', route('accounts.invoices.show', ['manual', $delivery->invoice_id])] : null, $delivery->status === 'delivered' && PanelPermission::allowsRoute('installations.create') ? ['Assign Installation', route('installations.create', ['invoice' => $delivery->invoice_id])] : null],
            'facts' => ['Invoice Number' => $delivery->invoice?->invoice_number, 'Customer' => self::person($delivery->customer), 'Phone' => $delivery->customer?->phone, 'Delivery Address' => $delivery->address, 'Delivery Person' => self::person($delivery->person), 'Delivery Date' => self::date($delivery->scheduled_date), 'Payment' => StockDelivery::PAYMENTS[$delivery->payment_type], 'Still to pay' => $open ? self::money($balance) : null,
                'Dispatched' => $delivery->dispatched_at ? self::date($delivery->dispatched_at, 'd M Y, h:i A').' by '.self::person($delivery->dispatcher) : null, 'Delivered' => $delivery->delivered_at ? self::date($delivery->delivered_at, 'd M Y, h:i A').' by '.self::person($delivery->completer) : null, 'Confirmed by' => ['otp' => 'Customer OTP', 'office' => 'Office, without OTP'][$delivery->confirmation] ?? null, 'Confirmation note' => $delivery->confirmation_note, 'Received by' => $delivery->received_by_name, 'Closed because' => $delivery->close_reason, 'Remarks' => $delivery->remarks],
            'files' => collect($delivery->photos)->values()->map(fn ($p, $i) => ['Delivery proof '.($i + 1), asset($p)])->all(),
            'tables' => [['Units', ['Product', 'Quantity', 'Warehouse', 'SRB Serial', 'Manufacturer Serial', 'Dispatch scan', 'Delivery scan'], $units]],
        ]);
    }

    public function scan(Request $request, StockDelivery $delivery)
    {
        $d = $request->validate(['code' => 'required|string|max:100']);

        return $this->step(fn () => $this->service->scan($delivery, $d['code']), fn ($r) => "{$r['serial']->final_serial} ({$r['serial']->product?->product_name}) matches the invoice.");
    }

    public function dispatch(StockDelivery $delivery)
    {
        return $this->step(fn () => $this->service->dispatch($delivery), 'Dispatched. Warehouse stock is updated.');
    }

    public function otp(StockDelivery $delivery)
    {
        return $this->step(fn () => $this->service->sendOtp($delivery), fn ($sent) => $sent ? 'OTP sent to the customer by SMS.' : (Otp::hint($delivery->fresh()) ? 'OTP created.' : 'The SMS could not be sent. Check the customer\'s phone number, or complete without OTP.'));
    }

    public function complete(Request $request, StockDelivery $delivery)
    {
        return $this->finish($request, $delivery, false);
    }

    public function completeOffice(Request $request, StockDelivery $delivery)
    {
        return $this->finish($request, $delivery, true);
    }

    private function finish(Request $request, StockDelivery $delivery, bool $withoutOtp)
    {
        $d = $request->validate(['otp' => 'nullable|string|max:10', 'note' => 'nullable|string|max:500', 'received_by_name' => 'nullable|string|max:100', 'payment_mode' => 'nullable|in:'.implode(',', array_keys(AccountsLedger::MODES)), 'payment_reference' => 'nullable|string|max:100', 'photos' => 'nullable|array|max:5', 'photos.*' => 'image|max:8192']);
        $d['photos'] = array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/deliveries/'), $request->file('photos', []));

        return $this->step(fn () => $this->service->complete($delivery, $d, $withoutOtp), 'Delivered. The invoice and warranty are updated.');
    }

    public function cancel(Request $request, StockDelivery $delivery)
    {
        $d = $request->validate(['reason' => 'required|string|max:255']);
        $sent = $delivery->status === 'dispatched';

        return $this->step(fn () => $sent ? $this->service->bringBack($delivery, $d['reason']) : $this->service->cancel($delivery, $d['reason']), $sent ? 'Recorded. The goods are back in the warehouse and still reserved for the invoice.' : 'Delivery cancelled. The goods stay reserved.');
    }
}
