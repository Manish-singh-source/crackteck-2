<?php

namespace App\Services;

use App\Models\AssignedEngineer;
use App\Models\ServiceRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

/** OTR (Onsite Technical Report) of a service case as the customer may see it: no internal notes. */
class CustomerServiceReport
{
    public function data(ServiceRequest $case): array
    {
        $case->loadMissing(['customer', 'customerAddress', 'products.diagnosisDetails']);
        $productIds = $case->products->pluck('id');

        return [
            'case' => $case,
            'engineers' => AssignedEngineer::with('engineer')->where('service_request_id', $case->id)->orderBy('assigned_at')->get()
                ->map(fn ($a) => $a->engineer ? trim($a->engineer->first_name.' '.$a->engineer->last_name) : null)->filter()->unique()->values(),
            'devices' => $case->products->map(fn ($p) => [
                'name' => $p->name,
                'brand' => $p->brand,
                'model_no' => $p->model_no,
                'serial' => $p->sku ?: $p->mac_address,
                'issue' => $p->description,
                'findings' => $p->diagnosisDetails->pluck('diagnosis_notes')->filter()->values()->all(),
                'solution' => array_values(array_filter(array_merge(
                    [$p->work_performed],
                    DB::table('remote_support_diagnoses')->where('service_request_product_id', $p->id)->pluck('fix_description')->all(),
                ))),
                'recommendation' => $p->recommendation,
                'status' => $p->status,
            ])->values(),
            'parts' => DB::table('service_request_product_request_parts as p')->leftJoin('products as pr', 'pr.id', '=', 'p.part_id')
                ->where('p.request_id', $case->id)->whereIn('p.product_id', $productIds->all() ?: [0])->whereNull('p.deleted_at')
                ->whereIn('p.status', ['delivered', 'used'])
                ->get(['pr.product_name as name', 'p.requested_quantity', 'p.used_quantity'])
                ->map(fn ($r) => ['name' => $r->name ?: 'Spare part', 'quantity' => (int) ($r->used_quantity ?: $r->requested_quantity)]),
        ];
    }

    public function download(ServiceRequest $case)
    {
        return Pdf::loadView('pdf.customer-service-report', $this->data($case))->setPaper('A4')->download('service-report-'.$case->request_id.'.pdf');
    }
}
