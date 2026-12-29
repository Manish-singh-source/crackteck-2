<?php

namespace App\Services\Warehouse;

use App\Models\EngineerStockLog;
use App\Models\ProductSerial;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductRequestPart as Part;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Parts used on service requests, one row per serial number, including usage that has no serial on record. */
class PartUsage
{
    /** Remark put on usage where the system, not a person, chose which serial numbers were used. */
    public const AUTO = 'Serial numbers picked by the system (not confirmed)';

    public static function logs(): Builder
    {
        return EngineerStockLog::with(['stock.product', 'stock.engineer', 'serviceRequest.customer', 'device'])->where('type', 'consume');
    }

    public static function parts(): Builder
    {
        return Part::with(['product', 'engineer', 'serviceRequest.customer', 'serviceRequestProduct'])->where('used_quantity', '>', 0);
    }

    /** @return Collection<int,array<string,mixed>> */
    public static function forDevice(ServiceRequestProduct $device): Collection
    {
        return self::rows(
            self::logs()->where('service_request_product_id', $device->id)->get(),
            self::parts()->where('request_id', $device->service_requests_id)->where('product_id', $device->id)->get()
        );
    }

    /** @return Collection<int,array<string,mixed>> newest first */
    public static function rows(Collection $logs, Collection $parts): Collection
    {
        $units = ProductSerial::whereIn('id', $logs->pluck('serial_ids')->flatten()->filter()->unique()->values())->get()->keyBy('id');

        $rows = $logs->flatMap(function (EngineerStockLog $log) use ($units) {
            $base = ['at' => $log->created_at, 'case' => $log->serviceRequest, 'device' => $log->device, 'part' => $log->stock?->product, 'engineer' => $log->stock?->engineer];
            $serialized = (bool) $log->stock?->product?->isSerialized();
            $out = collect($log->serial_ids)->map(fn ($id) => $base + ['serial' => $units->get($id), 'quantity' => 1,
                'ok' => $log->remarks !== self::AUTO, 'record' => $log->remarks === self::AUTO ? 'Picked by system' : 'Confirmed']);
            if (($rest = $log->quantity - $out->count()) > 0) {
                $out->push($base + ['serial' => null, 'quantity' => $rest, 'ok' => ! $serialized, 'record' => $serialized ? 'Serial not recorded' : 'No serial for this part']);
            }

            return $out;
        });

        // Usage saved on the case that never came off an engineer's stock, so no serial was noted.
        $booked = [];
        foreach (EngineerStockLog::with('stock')->where('type', 'consume')->whereIn('service_request_id', $parts->pluck('request_id')->filter()->unique()->values())->get() as $log) {
            $key = $log->service_request_id.'-'.$log->service_request_product_id.'-'.$log->stock?->product_id;
            $booked[$key] = ($booked[$key] ?? 0) + $log->quantity;
        }
        foreach ($parts as $part) {
            $key = $part->request_id.'-'.$part->product_id.'-'.$part->part_id;
            $covered = min((int) $part->used_quantity, $booked[$key] ?? 0);
            $booked[$key] = ($booked[$key] ?? 0) - $covered;
            if (($missing = (int) $part->used_quantity - $covered) > 0) {
                $rows->push(['at' => $part->used_at ? \Illuminate\Support\Carbon::parse($part->used_at) : null, 'case' => $part->serviceRequest, 'device' => $part->serviceRequestProduct, 'part' => $part->product,
                    'engineer' => $part->engineer, 'serial' => null, 'quantity' => $missing, 'ok' => false, 'record' => 'Not taken from engineer stock']);
            }
        }

        return $rows->sortByDesc(fn ($r) => (string) $r['at'])->values();
    }
}
