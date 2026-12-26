<?php

namespace App\Http\Controllers\Warehouse;

use App\Helpers\FileUpload;
use App\Http\Controllers\Controller;
use App\Models\DamagedStock;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ScrapItem;
use App\Services\BranchStockService;
use App\Services\Warehouse\DamagedStockService;
use App\Services\Warehouse\Serials;
use App\Support\RequestDate;
use App\Support\RequestText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Units written off for good. They are scrapped only after approval (Damaged Stock) and never come back. */
class ScrapItemController extends Controller
{
    use Listing;

    public function index(Request $request)
    {
        RequestText::clean($request);
        $like = self::like($request);
        $units = fn ($q) => (int) $q->sum(DB::raw('GREATEST(1, CAST(quantity_scrapped AS UNSIGNED))'));

        return $this->listing($request, [
            'title' => 'Scrap Product List', 'subtitle' => 'Approved scrap. These units are blocked from sale, transfer, issue and reuse.', 'export' => 'scrap-items',
            'buttons' => [['Add Scrap Product', route('scrap-items.create'), 'scrap-items.create'], ['Waiting for approval', route('damaged-stock.index', ['status' => 'scrap_requested']), 'damaged-stock.index']],
            'cards' => [['Units scrapped', $units(ScrapItem::query()), 'danger'], ['Loss value', self::money(ScrapItem::sum('loss_value')), 'danger'], ['From warranty claims', $units(ScrapItem::whereNotNull('warranty_claim_id'))], ['This month', $units(ScrapItem::where('scrapped_at', '>=', now()->startOfMonth()))], ['To approve', (int) DamagedStock::where('status', 'scrap_requested')->sum('quantity'), 'warning', route('damaged-stock.index', ['status' => 'scrap_requested'])]],
            'rows' => self::rows()->when($like, fn ($q) => $q->where(fn ($w) => $w->where('serial_number', 'like', $like)->orWhere('product_name', 'like', $like)->orWhere('product_sku', 'like', $like)->orWhereHas('productSerial', fn ($s) => $s->where('manual_serial', 'like', $like)->orWhere('auto_generated_serial', 'like', $like))))
                ->when(isset(DamagedStock::SCRAP_TYPES[$request->input('type')]), fn ($q) => $q->where('scrap_type', $request->input('type')))->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('scrapped_at', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('scrapped_at', '<=', $d)),
            'filters' => ['q' => ['Search', 'text', 'Serial, product or SKU'], 'type' => ['Scrap Type', 'select', DamagedStock::SCRAP_TYPES], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => self::columns(),
            'actions' => fn ($s) => [$s->damaged_stock_id ? ['Record', route('damaged-stock.show', $s->damaged_stock_id)] : null, $s->product_serial_id ? ['Track', route('track-product.show', $s->product_serial_id)] : null],
        ]);
    }

    public static function rows()
    {
        return ScrapItem::with(['product', 'productSerial.receipt', 'approver', 'warrantyClaim'])->latest('id');
    }

    /** Also used by the scrap report. */
    public static function columns(): array
    {
        return ['Date' => fn ($s) => self::date($s->scrapped_at), 'Product' => fn ($s) => $s->product?->product_name ?? $s->product_name, 'SKU' => fn ($s) => $s->product_sku, 'SRB Serial' => fn ($s) => $s->display_serial ?: '—', 'Manufacturer Serial' => fn ($s) => $s->productSerial?->manual_serial ?? '—', 'Original GRN' => fn ($s) => $s->productSerial?->receipt?->receipt_number ?? '—',
            'Quantity' => fn ($s) => max(1, (int) $s->quantity_scrapped), 'Type' => fn ($s) => DamagedStock::SCRAP_TYPES[$s->scrap_type] ?? '—', 'Reason' => fn ($s) => $s->reason_for_scrap.($s->warrantyClaim ? ' ('.$s->warrantyClaim->claim_number.')' : ''), 'Loss Value' => fn ($s) => self::money($s->loss_value), 'Approved by' => fn ($s) => self::person($s->approver)];
    }

    public function create()
    {
        return view('warehouse.module.form', [
            'title' => 'Add Scrap Product', 'subtitle' => 'The units leave available stock now and are scrapped after someone else approves.', 'back' => route('scrap-items.index'), 'action' => route('scrap-items.store'), 'submit' => 'Submit for Approval',
            'fields' => [
                'serials' => ['label' => 'SRB serial numbers (serialized products)', 'type' => 'textarea', 'rows' => 3, 'max' => 20000, 'hint' => 'Scan or type one per line. Product, manufacturer serial, GRN and warehouse are found from the number.'],
                'product_id' => ['label' => 'Or: product without serial numbers', 'type' => 'select', 'options' => Product::whereNull('deleted_at')->where('product_type', '!=', 'serialized')->orderBy('product_name')->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->product_name} ({$p->sku})"])->all()],
                'warehouse_id' => ['label' => 'Warehouse (product without serial numbers)', 'type' => 'select', 'options' => self::warehouses(), 'value' => BranchStockService::defaultWarehouseId()], 'quantity' => ['label' => 'Quantity (product without serial numbers)', 'type' => 'number', 'min' => 1],
                'scrap_type' => ['label' => 'Scrap Type', 'type' => 'select', 'options' => DamagedStock::SCRAP_TYPES, 'required' => true], 'reason' => ['label' => 'Scrap Reason', 'required' => true],
                'photos' => ['label' => 'Supporting Photos', 'type' => 'file', 'multiple' => true, 'hint' => 'Up to 5 files, 5 MB each'], 'notes' => ['label' => 'Remarks', 'type' => 'textarea'],
            ],
        ]);
    }

    public function store(Request $request, DamagedStockService $damaged)
    {
        $d = $request->validate(['serials' => 'nullable|string|max:20000|required_without:product_id', 'product_id' => 'nullable|exists:products,id', 'warehouse_id' => 'nullable|required_with:product_id|exists:warehouses,id', 'quantity' => 'nullable|integer|min:1|max:10000|required_with:product_id', 'scrap_type' => 'required|in:'.implode(',', array_keys(DamagedStock::SCRAP_TYPES)),
            'reason' => 'required|string|max:255', 'notes' => 'nullable|string|max:1000', 'photos' => 'nullable|array|max:5', 'photos.*' => 'file|mimes:pdf,jpg,jpeg,png|max:5120'], ['serials.required_without' => 'Enter serial numbers, or choose a product without serial numbers.']);

        return $this->step(fn () => DB::transaction(function () use ($request, $d, $damaged) {
            $data = ['reason' => $d['reason'], 'remarks' => $d['notes'] ?? null, 'scrap_type' => $d['scrap_type'], 'photos' => array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/damaged-stock/'), $request->file('photos', [])) ?: null];
            $codes = Serials::parse($d['serials'] ?? null);
            foreach ($codes as $code) {
                $this->sendUnit($code, $data, $damaged);
            }
            if (! empty($d['product_id'])) {
                $product = Product::findOrFail($d['product_id']);
                $product->isSerialized() && Serials::fail("{$product->product_name} is serialized: enter its serial numbers.");
                $damaged->move($damaged->report($product, (int) $d['warehouse_id'], (int) $d['quantity'], [], $data)[0], 'scrap_requested', $d['reason']);
            }

            return count($codes) + (int) ($d['quantity'] ?? 0);
        }), fn ($n) => "{$n} unit(s) sent for scrap approval.", fn () => route('damaged-stock.index', ['status' => 'scrap_requested']));
    }

    /** One unit: out of stock when it was there, then to scrap approval. */
    private function sendUnit(string $code, array $data, DamagedStockService $damaged): void
    {
        $serial = ProductSerial::with('product')->code($code)->lockForUpdate()->first();
        if (! $serial?->product) {
            Serials::fail("Serial number '{$code}' was not found.");
        }
        $record = $serial->status === 'damaged' ? DamagedStock::where('product_serial_id', $serial->id)->where('status', 'damaged')->latest('id')->first() : null;
        if (! $record && ! in_array($serial->status, ['active', 'sold', 'inactive'], true)) {
            Serials::fail("Serial number '{$code}' is ".mb_strtolower(ProductSerial::STATUSES[$serial->status][0] ?? $serial->status).'. '.match ($serial->status) {
                'with_engineer' => 'Return it from the engineer first.', 'reserved' => 'Release it from its invoice, transfer or handover first.', 'delivered', 'installed', 'used' => 'Receive it under Returns first.', 'returned' => 'Inspect the return first.', default => '',
            });
        }
        $warehouse = (int) ($serial->warehouse_id ?: BranchStockService::defaultWarehouseId());
        // A sold unit already left stock when it was sold.
        $record ??= $serial->status === 'active' ? $damaged->report($serial->product, $warehouse, 1, [$code], $data)[0] : $damaged->record($serial->product, $warehouse, 1, [$serial], $data + ['source' => 'warehouse'])[0];
        $record->update(array_filter(['scrap_type' => $data['scrap_type'] ?? 'other', 'photos' => array_merge($record->photos ?? [], $data['photos'] ?? []) ?: null]));
        $damaged->move($record, 'scrap_requested', $data['reason']);
    }

    /** From the product pages: units leave available stock at once and are scrapped after approval. */
    public function addToScrap(Request $request, DamagedStockService $damaged)
    {
        $validator = Validator::make($request->all(), ['serial_ids' => 'required|string', 'reason' => 'required|string|max:255']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }
        $sent = 0;
        $errors = [];
        foreach (Serials::parse($request->serial_ids) as $code) {
            try {
                DB::transaction(fn () => $this->sendUnit($code, ['reason' => $request->reason, 'remarks' => is_string($request->notes) ? $request->notes : null], $damaged));
                $sent++;
            } catch (ValidationException $e) {
                $errors[] = $e->validator->errors()->first();
            }
        }
        $problems = $errors ? ' '.implode(' ', $errors) : '';

        return $sent ? response()->json(['success' => true, 'message' => "{$sent} item(s) sent for scrap approval.{$problems}", 'scrapped_count' => $sent])
            : response()->json(['success' => false, 'message' => 'Nothing was sent for scrap.'.$problems], 400);
    }

}
