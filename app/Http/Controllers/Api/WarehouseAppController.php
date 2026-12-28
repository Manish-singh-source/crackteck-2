<?php

namespace App\Http\Controllers\Api;

use App\Helpers\FileUpload;
use App\Http\Controllers\Controller;
use App\Models\EngineerHandover;
use App\Models\EngineerStock;
use App\Models\Installation;
use App\Models\ProductSerial;
use App\Models\StockDelivery;
use App\Services\Accounts\AccountsLedger;
use App\Services\Warehouse\Deliveries;
use App\Services\Warehouse\Handovers;
use App\Services\Warehouse\Installations;
use App\Support\ApiMediaUrl;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Warehouse work in the staff app. Everybody sees and changes only their own records.
 * Refusals are answered with 422 {success: false, message, errors}.
 */
class WarehouseAppController extends Controller
{
    private function me(): int
    {
        $user = auth('staff_api')->user();
        abort_unless($user && $user->status === 'active', 403, 'Staff login required.');

        return (int) $user->id;
    }

    private function run(Closure $action, string $message, ?Closure $data = null): JsonResponse
    {
        try {
            $result = $action();
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => $e->validator->errors()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json(['success' => true, 'message' => $message, 'data' => $data ? $data($result) : null]);
    }

    private static function unit(ProductSerial $s): array
    {
        return ['id' => $s->id, 'srb_serial' => $s->final_serial, 'manufacturer_serial' => $s->manual_serial, 'status' => $s->status];
    }

    private static function product($p): ?array
    {
        return $p ? ['id' => $p->id, 'name' => $p->product_name, 'sku' => $p->sku, 'model_no' => $p->model_no, 'serialized' => $p->isSerialized()] : null;
    }

    private static function customer($c): ?array
    {
        return $c ? ['name' => trim($c->first_name.' '.$c->last_name), 'phone' => $c->phone] : null;
    }

    // ------------------------------------------------------------ engineer: stock and handovers

    /** Stock the engineer holds now, with the exact units. */
    public function myStock(): JsonResponse
    {
        $rows = EngineerStock::with(['product', 'requestPart.serviceRequest', 'serials'])->where('engineer_id', $this->me())->holding()->latest('id')->get();

        return response()->json(['success' => true, 'data' => $rows->map(fn ($s) => ['id' => $s->id, 'issue_number' => $s->issue_number, 'issue_date' => $s->issue_date, 'product' => self::product($s->product), 'service_request' => $s->requestPart?->serviceRequest?->request_id,
            'issued' => (int) $s->issued_quantity, 'used' => (int) $s->consumed_quantity, 'returned' => (int) $s->returned_quantity, 'held' => $s->held(), 'units' => $s->serials->map(fn ($u) => self::unit($u))->values()])->values()]);
    }

    public function handovers(): JsonResponse
    {
        $rows = EngineerHandover::with(['product', 'warehouse', 'requestPart.serviceRequest'])->where('engineer_id', $this->me())->whereIn('status', EngineerHandover::OPEN)->latest('id')->get();

        return response()->json(['success' => true, 'data' => $rows->map(fn ($h) => ['id' => $h->id, 'handover_number' => $h->handover_number, 'status' => $h->status, 'product' => self::product($h->product), 'quantity' => (int) $h->quantity, 'warehouse' => $h->warehouse?->name, 'service_request' => $h->requestPart?->serviceRequest?->request_id, 'units' => $h->serials()->map(fn ($u) => self::unit($u))->values()])->values()]);
    }

    public function confirmHandover(Request $request, int $id, Handovers $service): JsonResponse
    {
        $d = $request->validate(['otp' => 'required|string|max:10']);
        $handover = EngineerHandover::where('engineer_id', $this->me())->findOrFail($id);

        return $this->run(fn () => $service->verify($handover, $d['otp'], 'app'), 'Receipt confirmed. The warehouse now completes the issue.');
    }

    // ------------------------------------------------------------ engineer: installations

    private function installation(Installation $i): array
    {
        return ['id' => $i->id, 'installation_number' => $i->installation_number, 'status' => $i->status, 'scheduled_date' => $i->scheduled_date?->toDateString(), 'invoice' => $i->saleReference(), 'service_request' => $i->serviceRequest?->request_id, 'customer' => self::customer($i->customer), 'address' => $i->address, 'product' => self::product($i->serial?->product),
            // The number itself is shown only after the unit was scanned, so that the engineer reads it from the unit.
            'unit' => $i->status === 'assigned' || ! $i->serial ? null : self::unit($i->serial), 'completed_at' => $i->completed_at?->toIso8601String(), 'remarks' => $i->remarks, 'photos' => collect($i->photos)->map(fn ($p) => ApiMediaUrl::make($p))->values()];
    }

    private function myInstallation(int $id): Installation
    {
        return Installation::with(['serial.product', 'invoice', 'order', 'customer', 'serviceRequest'])->where('engineer_id', $this->me())->findOrFail($id);
    }

    public function installations(Request $request): JsonResponse
    {
        $status = $request->input('status');
        $rows = Installation::with(['serial.product', 'invoice', 'order', 'customer', 'serviceRequest'])->where('engineer_id', $this->me())->when(is_string($status) && isset(Installation::STATUSES[$status]), fn ($q) => $q->where('status', $status), fn ($q) => $q->whereIn('status', ['assigned', 'scanned']))->orderBy('scheduled_date')->limit(100)->get();

        return response()->json(['success' => true, 'data' => $rows->map(fn ($i) => $this->installation($i))->values()]);
    }

    public function installationDetails(int $id): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->installation($this->myInstallation($id))]);
    }

    public function scanInstallation(Request $request, int $id, Installations $service): JsonResponse
    {
        $d = $request->validate(['serial_number' => 'required|string|max:100']);
        $job = $this->myInstallation($id);

        return $this->run(fn () => $service->scan($job, $d['serial_number']), 'The unit matches the invoice.', fn () => $this->installation($this->myInstallation($id)));
    }

    public function completeInstallation(Request $request, int $id, Installations $service): JsonResponse
    {
        $d = $request->validate(['remarks' => 'nullable|string|max:500', 'photos' => 'nullable|array|max:5', 'photos.*' => 'image|max:8192']);
        $job = $this->myInstallation($id);
        $photos = array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/installations/'), $request->file('photos', []));

        return $this->run(fn () => $service->complete($job, $d['remarks'] ?? null, $photos), 'Installation completed.', fn () => $this->installation($this->myInstallation($id)));
    }

    // ------------------------------------------------------------ delivery person

    private function delivery(StockDelivery $d): array
    {
        $open = in_array($d->status, ['assigned', 'dispatched'], true);
        $balance = $open ? Deliveries::balance($d->invoice) : 0;
        $column = $d->status === 'assigned' ? 'dispatch_scans' : 'delivery_scans';

        return ['id' => $d->id, 'delivery_number' => $d->delivery_number, 'status' => $d->status, 'invoice' => $d->invoice?->invoice_number, 'scheduled_date' => $d->scheduled_date?->toDateString(), 'customer' => self::customer($d->customer), 'address' => $d->address, 'payment_type' => $d->payment_type, 'amount_to_collect' => $d->payment_type === 'cod' ? round($balance, 2) : 0, 'payment_modes' => AccountsLedger::MODES,
            'units_to_scan' => $open ? Deliveries::missing($d) : 0, 'dispatched_at' => $d->dispatched_at?->toIso8601String(), 'delivered_at' => $d->delivered_at?->toIso8601String(),
            'items' => $d->items->map(fn ($i) => ['product' => self::product($i->product), 'warehouse' => $i->warehouse?->name, 'quantity' => (int) $i->quantity,
                'units' => ProductSerial::whereIn('id', $i->serial_ids ?? [])->get()->map(fn ($u) => self::unit($u) + ['scanned' => in_array($u->id, $i->{$column} ?? [], true)])->values()])->values()];
    }

    private function myDelivery(int $id): StockDelivery
    {
        return StockDelivery::with(['items.product', 'items.warehouse', 'invoice', 'customer'])->where('delivery_person_id', $this->me())->findOrFail($id);
    }

    public function deliveries(Request $request): JsonResponse
    {
        $status = $request->input('status');
        $rows = StockDelivery::with(['items.product', 'items.warehouse', 'invoice', 'customer'])->where('delivery_person_id', $this->me())->when(is_string($status) && isset(StockDelivery::STATUSES[$status]), fn ($q) => $q->where('status', $status), fn ($q) => $q->whereIn('status', ['assigned', 'dispatched']))->latest('id')->limit(100)->get();

        return response()->json(['success' => true, 'data' => $rows->map(fn ($d) => $this->delivery($d))->values()]);
    }

    public function deliveryDetails(int $id): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->delivery($this->myDelivery($id))]);
    }

    /** Used twice: when the goods leave the warehouse, and again at the customer. */
    public function scanDelivery(Request $request, int $id, Deliveries $service): JsonResponse
    {
        $d = $request->validate(['serial_number' => 'required|string|max:100']);
        $delivery = $this->myDelivery($id);

        return $this->run(fn () => $service->scan($delivery, $d['serial_number']), 'The unit matches the invoice.', fn () => $this->delivery($this->myDelivery($id)));
    }

    public function dispatchDelivery(int $id, Deliveries $service): JsonResponse
    {
        $delivery = $this->myDelivery($id);

        return $this->run(fn () => $service->dispatch($delivery), 'Dispatched. Warehouse stock is updated.', fn () => $this->delivery($this->myDelivery($id)));
    }

    public function sendDeliveryOtp(int $id, Deliveries $service): JsonResponse
    {
        $delivery = $this->myDelivery($id);

        return $this->run(fn () => $service->sendOtp($delivery), 'OTP created for the customer.', fn ($sent) => ['sms_sent' => (bool) $sent]);
    }

    public function completeDelivery(Request $request, int $id, Deliveries $service): JsonResponse
    {
        $d = $request->validate(['otp' => 'required|string|max:10', 'received_by_name' => 'nullable|string|max:100', 'payment_mode' => 'nullable|in:'.implode(',', array_keys(AccountsLedger::MODES)), 'payment_reference' => 'nullable|string|max:100', 'photos' => 'nullable|array|max:5', 'photos.*' => 'image|max:8192']);
        $delivery = $this->myDelivery($id);
        $d['photos'] = array_map(fn ($f) => FileUpload::fileUpload($f, 'uploads/deliveries/'), $request->file('photos', []));

        return $this->run(fn () => $service->complete($delivery, $d), 'Delivered.', fn () => $this->delivery($this->myDelivery($id)));
    }
}
