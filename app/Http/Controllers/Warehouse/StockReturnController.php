<?php

namespace App\Http\Controllers\Warehouse;

use App\Helpers\FileUpload;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockReturn;
use App\Services\BranchStockService;
use App\Services\Warehouse\Racks;
use App\Services\Warehouse\StockReturns;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use App\Support\RequestText;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Goods coming back from customers: quarantine, inspection, decision. */
class StockReturnController extends Controller
{
    use Listing;

    public function __construct(private StockReturns $service) {}

    public function index(Request $request)
    {
        RequestText::clean($request);
        $like = self::like($request);
        $status = $request->input('tab');
        $status = isset(StockReturn::STATUSES[$status]) || $status === 'all' ? $status : 'pending';
        $count = StockReturn::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        return $this->listing($request, [
            'title' => 'Returns', 'subtitle' => 'Returned goods wait in quarantine and cannot be sold or issued until they are inspected.', 'export' => 'returns', 'buttons' => [['Create Return', route('stock-returns.create'), 'stock-returns.create'], ['Damaged Stock', route('damaged-stock.index'), 'damaged-stock.index']],
            'tabs' => collect(StockReturn::STATUSES)->map(fn ($s, $k) => [$s[0].' ('.($count[$k] ?? 0).')', route('stock-returns.index', ['tab' => $k]), $status === $k])->values()->push(['All', route('stock-returns.index', ['tab' => 'all']), $status === 'all'])->all(),
            'rows' => self::rows()->when($status !== 'all', fn ($q) => $q->where('status', $status))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('return_date', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('return_date', '<=', $d))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('return_number', 'like', $like)->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))->orWhereHas('serial', fn ($s) => $s->where('auto_generated_serial', 'like', $like)->orWhere('manual_serial', 'like', $like))->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', $like)))),
            'filters' => ['q' => ['Search', 'text', 'Number, product, serial or invoice'], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => ['Return' => fn ($x) => self::link(route('stock-returns.show', $x->id), $x->return_number)] + self::columns(),
            'actions' => fn ($x) => [[$x->status === 'pending' ? 'Inspect' : 'View', route('stock-returns.show', $x->id)]],
        ]);
    }

    public static function rows()
    {
        return StockReturn::with(['product', 'serial', 'warehouse', 'invoice', 'order', 'serviceRequest', 'customer', 'inspector'])->latest('id');
    }

    /** Also used by the return report. */
    public static function columns(): array
    {
        return ['Return Date' => fn ($x) => self::date($x->return_date), 'Invoice / Request' => fn ($x) => $x->reference(), 'Customer' => fn ($x) => self::person($x->customer), 'Product' => fn ($x) => $x->product?->product_name, 'SRB Serial' => fn ($x) => $x->serial?->final_serial ?? '—', 'Manufacturer Serial' => fn ($x) => $x->serial?->manual_serial ?? '—', 'Quantity' => fn ($x) => $x->quantity, 'Warehouse' => fn ($x) => $x->warehouse?->name,
            'Reason' => fn ($x) => $x->reason, 'Inspected' => fn ($x) => $x->inspected_at ? self::date($x->inspected_at).' by '.self::person($x->inspector) : '—', 'Status' => fn ($x) => self::badge(StockReturn::STATUSES, $x->status)];
    }

    public function create()
    {
        return view('warehouse.module.form', [
            'title' => 'Create Return', 'subtitle' => 'The return number is created automatically. The goods go to quarantine until they are inspected.', 'back' => route('stock-returns.index'), 'action' => route('stock-returns.store'), 'submit' => 'Submit Return',
            'fields' => [
                'code' => ['label' => 'SRB or manufacturer serial number', 'maxlength' => 100, 'hint' => 'Scan the unit. Product, invoice and customer are found from it.'], 'reference' => ['label' => 'Original Invoice / Order / Service Request number', 'maxlength' => 100, 'hint' => 'Required for products without serial numbers.'],
                'product_id' => ['label' => 'Product (without serial number)', 'type' => 'select', 'options' => Product::whereNull('deleted_at')->where('product_type', '!=', 'serialized')->orderBy('product_name')->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->product_name} ({$p->sku})"])->all()], 'quantity' => ['label' => 'Quantity', 'type' => 'number', 'min' => 1, 'value' => 1, 'col' => 'col-md-3'],
                'return_date' => ['label' => 'Return Date', 'type' => 'date', 'value' => now(), 'max' => now()->toDateString(), 'required' => true, 'col' => 'col-md-3'], 'warehouse_id' => ['label' => 'Received in Warehouse', 'type' => 'select', 'options' => self::warehouses(), 'value' => BranchStockService::defaultWarehouseId(), 'required' => true], 'engineer_id' => ['label' => 'Brought by engineer (optional)', 'type' => 'select', 'options' => self::engineers()],
                'reason' => ['label' => 'Return Reason', 'required' => true, 'maxlength' => 500], 'remarks' => ['label' => 'Remarks', 'type' => 'textarea'], 'photos' => ['label' => 'Photos', 'type' => 'file', 'multiple' => true, 'hint' => 'Up to 5 files, 5 MB each'],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['code' => 'nullable|string|max:100|required_without:product_id', 'product_id' => 'nullable|exists:products,id', 'reference' => 'nullable|string|max:100', 'quantity' => 'nullable|integer|min:1|max:10000', 'return_date' => 'required|date|before_or_equal:today', 'warehouse_id' => 'required|exists:warehouses,id', 'engineer_id' => 'nullable|exists:staff,id',
            'reason' => 'required|string|max:500', 'remarks' => 'nullable|string|max:1000', 'photos' => 'nullable|array|max:5', 'photos.*' => 'file|mimes:pdf,jpg,jpeg,png|max:5120'], ['code.required_without' => 'Scan the serial number, or choose a product without serial numbers.']);

        return $this->step(function () use ($request, $d) {
            $code = trim((string) ($d['code'] ?? '')) ?: null;
            $product = $code ? (ProductSerial::with('product')->code($code)->first()?->product ?? throw ValidationException::withMessages(['code' => "{$code} is not a known serial number."])) : Product::findOrFail($d['product_id']);
            $photos = array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/returns/'), $request->file('photos', []));

            return $this->service->receive($product, (int) $d['warehouse_id'], $code ? 1 : (int) ($d['quantity'] ?? 1), $code, $d['reference'] ?? null, ['return_date' => $d['return_date'], 'reason' => $d['reason'], 'remarks' => $d['remarks'] ?? null, 'engineer_id' => $d['engineer_id'] ?? null, 'photos' => $photos]);
        }, fn ($x) => "{$x->return_number} received. Inspection is pending.", fn ($x) => route('stock-returns.show', $x->id));
    }

    public function show(StockReturn $return)
    {
        $return->load(['product', 'serial.customerWarranty', 'warehouse', 'invoice', 'order', 'serviceRequest', 'customer', 'engineer', 'receiver', 'inspector', 'rack', 'damaged']);
        $url = route('stock-returns.inspect', $return->id);
        $form = fn (string $result, string $title, string $submit, string $color, string $text, array $fields = []) => ['title' => $title, 'action' => $url, 'submit' => $submit, 'color' => $color, 'text' => $text, 'fields' => ['result' => ['type' => 'hidden', 'value' => $result]] + $fields + ['notes' => ['label' => 'Inspection Notes', 'type' => 'textarea', 'required' => true], 'photos' => ['label' => 'Photos', 'type' => 'file', 'multiple' => true]]];
        $warranty = $return->serial?->customerWarranty;

        return view('warehouse.module.show', [
            'heading' => $return->return_number, 'status' => self::badge(StockReturn::STATUSES, $return->status), 'back' => route('stock-returns.index', ['tab' => $return->status]),
            'links' => [$return->damaged_stock_id ? ['Repair / Damage Record', route('damaged-stock.show', $return->damaged_stock_id)] : null, $return->product_serial_id && PanelPermission::allowsRoute('track-product.show') ? ['Track Unit', route('track-product.show', $return->product_serial_id)] : null],
            'facts' => ['Original Invoice / Request' => $return->reference(), 'Customer' => self::person($return->customer), 'Engineer' => $return->engineer ? self::person($return->engineer) : null, 'Product' => $return->product ? "{$return->product->product_name} ({$return->product->sku})" : null, 'SRB Serial Number' => $return->serial?->final_serial, 'Manufacturer Serial Number' => $return->serial?->manual_serial, 'Quantity' => $return->quantity, 'Warehouse' => $return->warehouse?->name,
                'Return Date' => self::date($return->return_date), 'Received by' => self::person($return->receiver), 'Return Reason' => $return->reason, 'Remarks' => $return->remarks, 'Customer warranty' => $warranty ? $warranty->warranty_number.' until '.self::date($warranty->end_date) : null, 'Inspection Notes' => $return->inspection_notes, 'Inspected by' => $return->inspected_at ? self::person($return->inspector) : null, 'Decision Date' => $return->inspected_at ? self::date($return->inspected_at, 'd M Y, h:i A') : null, 'Rack / Bin' => $return->rack?->label()],
            'files' => collect($return->photos)->concat($return->inspection_photos ?? [])->values()->map(fn ($p, $i) => ['Photo '.($i + 1), asset($p)])->all(),
            'forms' => $return->status === 'pending' && PanelPermission::allowsRoute('stock-returns.inspect') ? [
                $form('restocked', 'Good', 'Approve Restock', 'success', 'The goods become available stock again.', ['warehouse_rack_id' => ['label' => 'Rack / Bin', 'type' => 'select', 'options' => Racks::options($return->warehouse_id)]]),
                $form('repair', 'Repair required', 'Send for Repair', 'primary', 'A repair record is opened in Damaged Stock.'),
                $form('warranty_claim', 'Warranty claim', 'Initiate Warranty Claim', 'info', $warranty ? 'The claim is added to the customer\'s warranty.' : 'No customer warranty is on record; the claim goes to the vendor.'),
                $form('scrap', 'Scrap', 'Mark for Scrap', 'outline-danger', 'Someone else must approve the scrap.'),
            ] : [],
        ]);
    }

    public function inspect(Request $request, StockReturn $return)
    {
        $d = $request->validate(['result' => 'required|in:restocked,repair,warranty_claim,scrap', 'notes' => 'required|string|max:1000', 'warehouse_rack_id' => 'nullable|exists:warehouse_racks,id', 'photos' => 'nullable|array|max:5', 'photos.*' => 'file|mimes:pdf,jpg,jpeg,png|max:5120']);
        $photos = array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/returns/'), $request->file('photos', []));

        return $this->step(fn () => $this->service->inspect($return, $d['result'], $d['notes'], $photos, (int) ($d['warehouse_rack_id'] ?? 0) ?: null), fn ($x) => "{$x->return_number}: ".StockReturn::STATUSES[$x->status][0].'.');
    }
}
