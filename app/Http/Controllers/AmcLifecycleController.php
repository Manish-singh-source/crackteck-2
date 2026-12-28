<?php

namespace App\Http\Controllers;

use App\Models\Amc;
use App\Models\AmcPlan;
use App\Services\AmcLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Add device / upgrade / renew an AMC from the AMC page. */
class AmcLifecycleController extends Controller
{
    public function __construct(private AmcLifecycleService $amcs) {}

    public function addDevice(Request $request, $id)
    {
        $amc = Amc::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'nullable|string|max:255',
            'brand' => 'nullable|string|max:255',
            'model_no' => 'nullable|string|max:255',
            'sku' => 'nullable|string|max:255',
            'mac_address' => 'nullable|string|max:255',
            'purchase_date' => 'nullable|date|before_or_equal:today',
            'description' => 'nullable|string|max:255',
            'charge' => 'nullable|integer|min:0', // contracts are billed in whole rupees
        ]);
        $charge = (float) ($data['charge'] ?? 0);
        unset($data['charge']);

        return $this->run($id, function () use ($amc, $data, $charge) {
            $invoice = $this->amcs->addDevice($amc, $data + ['model_no' => null], $charge, auth('staff_web')->id());

            return 'Device added to the AMC'.($charge > 0 ? ' and ₹'.number_format($charge, 2).' billed'.($invoice ? " on invoice {$invoice}" : '') : '').'.';
        });
    }

    public function upgrade(Request $request, $id)
    {
        $amc = Amc::with('amcPlan')->findOrFail($id);
        $data = $request->validate(['amc_plan_id' => 'required|exists:amc_plans,id']);

        return $this->run($id, function () use ($amc, $data) {
            [$diff, $invoice] = $this->amcs->upgrade($amc, AmcPlan::findOrFail($data['amc_plan_id']), auth('staff_web')->id());

            return 'Plan upgraded. Difference billed: ₹'.number_format($diff, 2).($invoice ? " on invoice {$invoice}" : '').'.';
        });
    }

    public function renew(Request $request, $id)
    {
        $amc = Amc::with(['amcPlan', 'amcProducts'])->findOrFail($id);
        $data = $request->validate([
            'amc_plan_id' => 'required|exists:amc_plans,id',
            'start_date' => 'nullable|date',
        ]);

        try {
            $new = $this->amcs->renew($amc, AmcPlan::findOrFail($data['amc_plan_id']), $data['start_date'] ?? null, auth('staff_web')->id());
        } catch (ValidationException $e) {
            return redirect()->route('amcs-request.view', $id)->withErrors($e->errors());
        }

        // Row 193: the renewal is billed straight away (free plans have nothing to bill).
        $invoiceNote = '';
        try {
            $invoice = app(\App\Services\AmcInvoiceService::class)->generate($new->fresh(['amcPlan', 'customer']), auth('staff_web')->id());
            $invoiceNote = " Renewal invoice {$invoice->invoice_number} raised for ₹".number_format($invoice->total_amount, 2).'.';
        } catch (ValidationException $e) {
            $invoiceNote = ' No renewal invoice: '.collect($e->errors())->flatten()->first();
        }

        return redirect()->route('amcs-request.view', $new->id)->with('success', "AMC renewed as {$new->request_id}.".$invoiceNote);
    }

    private function run($id, callable $action)
    {
        try {
            $result = $action();
        } catch (ValidationException $e) {
            return redirect()->route('amcs-request.view', $id)->withErrors($e->errors());
        }

        return redirect()->route('amcs-request.view', $id)->with('success', $result);
    }
}
