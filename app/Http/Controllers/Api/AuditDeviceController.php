<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AuditWebController;
use App\Http\Controllers\Controller;
use App\Models\AuditAssignment;
use App\Models\AuditDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AuditDeviceController extends Controller
{
    /**
     * List all devices for an audit assignment.
     */
    public function index(Request $request, $audit_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $audit = AuditAssignment::find($audit_id);

        if (! $audit) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        $devices = AuditDevice::where('audit_assignment_id', $audit_id)->get();

        return response()->json(['success' => true, 'data' => $devices, 'total' => $devices->count()]);
    }

    /**
     * Add a device to an audit assignment.
     */
    public function store(Request $request, $audit_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id'              => 'required|integer',
            'device_type'          => 'required|in:PC,Laptop,Server,Printer,Other',
            'brand'                => 'nullable|string|max:100',
            'model'                => 'nullable|string|max:100',
            'serial_number'        => 'nullable|string|max:100',
            'os_version'           => 'nullable|string|max:100',
            'purchase_date'        => 'nullable|date',
            'existing_issues'      => 'nullable|string',
            'physical_condition'   => 'nullable|in:good,average,poor',
            'installed_software'   => 'nullable|string',
            'amc_suggested_price'  => 'nullable|numeric|min:0',
            'photo'                => 'nullable|image|mimes:jpeg,png,jpg|max:5120',

            // warranty
            'warranty_status'      => 'nullable|in:in_warranty,expired,unknown',
            'warranty_type'        => 'nullable|in:onsite,carry_in,mail_in,none',
            'warranty_start_date'  => 'nullable|date',
            'warranty_expiry_date' => 'nullable|date',
            'warranty_provider'    => 'nullable|string|max:100',
            'warranty_ref_number'  => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $audit = AuditAssignment::find($audit_id);

        if (! $audit) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $file     = $request->file('photo');
            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('uploads/audit/devices'), $filename);
            $photoPath = 'uploads/audit/devices/' . $filename;
        }

        $device = AuditDevice::create([
            'audit_assignment_id' => $audit_id,
            'device_type'         => $request->device_type,
            'brand'               => $request->brand,
            'model'               => $request->model,
            'serial_number'       => $request->serial_number,
            'os_version'          => $request->os_version,
            'purchase_date'       => $request->purchase_date,
            'existing_issues'     => $request->existing_issues,
            'physical_condition'  => $request->physical_condition ?? 'good',
            'installed_software'  => $request->installed_software,
            'photo_url'           => $photoPath,
            'amc_suggested_price' => $request->amc_suggested_price,
            'warranty_status'     => $request->warranty_status ?? 'unknown',
            'warranty_type'       => $request->warranty_type ?? 'none',
            'warranty_start_date' => $request->warranty_start_date,
            'warranty_expiry_date' => $request->warranty_expiry_date,
            'warranty_provider'   => $request->warranty_provider,
            'warranty_ref_number' => $request->warranty_ref_number,
        ]);

        if ($audit->status === 'pending') {
            $audit->update(['status' => 'in_progress']);
        }

        return response()->json(['success' => true, 'message' => 'Device added to audit.', 'data' => $device], 201);
    }

    /**
     * Bulk-add devices to an audit via JSON array.
     */
    public function bulkStore(Request $request, $audit_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id'                         => 'required|integer',
            'devices'                         => 'required|array|min:1',
            'devices.*.device_type'           => 'required|in:PC,Laptop,Server,Printer,Other',
            'devices.*.brand'                 => 'nullable|string|max:100',
            'devices.*.model'                 => 'nullable|string|max:100',
            'devices.*.serial_number'         => 'nullable|string|max:100',
            'devices.*.os_version'            => 'nullable|string|max:100',
            'devices.*.purchase_date'         => 'nullable|date',
            'devices.*.existing_issues'       => 'nullable|string',
            'devices.*.physical_condition'    => 'nullable|in:good,average,poor',
            'devices.*.installed_software'    => 'nullable|string',
            'devices.*.amc_suggested_price'   => 'nullable|numeric|min:0',
            'devices.*.warranty_status'       => 'nullable|in:in_warranty,expired,unknown',
            'devices.*.warranty_type'         => 'nullable|in:onsite,carry_in,mail_in,none',
            'devices.*.warranty_start_date'   => 'nullable|date',
            'devices.*.warranty_expiry_date'  => 'nullable|date',
            'devices.*.warranty_provider'     => 'nullable|string|max:100',
            'devices.*.warranty_ref_number'   => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $audit = AuditAssignment::find($audit_id);
        if (! $audit) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        $created = DB::transaction(function () use ($request, $audit) {
            $items = [];
            foreach ($request->devices as $row) {
                $items[] = AuditDevice::create([
                    'audit_assignment_id'  => $audit->id,
                    'device_type'          => $row['device_type'],
                    'brand'                => $row['brand'] ?? null,
                    'model'                => $row['model'] ?? null,
                    'serial_number'        => $row['serial_number'] ?? null,
                    'os_version'           => $row['os_version'] ?? null,
                    'purchase_date'        => $row['purchase_date'] ?? null,
                    'existing_issues'      => $row['existing_issues'] ?? null,
                    'physical_condition'   => ($row['physical_condition'] ?? null) ?: 'good',
                    'installed_software'   => $row['installed_software'] ?? null,
                    'amc_suggested_price'  => $row['amc_suggested_price'] ?? null,
                    'warranty_status'      => ($row['warranty_status'] ?? null) ?: 'unknown',
                    'warranty_type'        => ($row['warranty_type'] ?? null) ?: 'none',
                    'warranty_start_date'  => $row['warranty_start_date'] ?? null,
                    'warranty_expiry_date' => $row['warranty_expiry_date'] ?? null,
                    'warranty_provider'    => $row['warranty_provider'] ?? null,
                    'warranty_ref_number'  => $row['warranty_ref_number'] ?? null,
                ]);
            }

            if ($audit->status === 'pending') {
                $audit->update(['status' => 'in_progress']);
            }

            return $items;
        });

        return response()->json([
            'success' => true,
            'message' => count($created) . ' device(s) added to audit.',
            'data'    => $created,
        ], 201);
    }

    /**
     * Download sample Excel template for audit devices.
     */
    public function downloadSampleExcel()
    {
        return app(AuditWebController::class)->downloadSampleExcel();
    }

    /**
     * Import devices into an audit from Excel/CSV file.
     */
    public function importExcel(Request $request, $audit_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id'    => 'required|integer',
            'excel_file' => 'required|file|mimes:xlsx,csv|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $audit = AuditAssignment::find($audit_id);
        if (! $audit) {
            return response()->json(['success' => false, 'message' => 'Audit assignment not found'], 404);
        }

        $result = app(AuditWebController::class)->importFromUploadedFile($audit, $request->file('excel_file'));

        if (! empty($result['empty'])) {
            return response()->json(['success' => false, 'message' => 'The uploaded file does not contain any device rows.'], 422);
        }

        if (! empty($result['errors'])) {
            return response()->json(['success' => false, 'message' => 'Some rows failed validation.', 'errors' => $result['errors']], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['imported_count'] . ' device(s) imported successfully.',
            'data'    => $result['devices'],
        ], 201);
    }

    /**
     * Update a device in the audit.
     */
    public function update(Request $request, $audit_id, $device_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id'              => 'required|integer',
            'device_type'          => 'nullable|in:PC,Laptop,Server,Printer,Other',
            'brand'                => 'nullable|string|max:100',
            'model'                => 'nullable|string|max:100',
            'serial_number'        => 'nullable|string|max:100',
            'os_version'           => 'nullable|string|max:100',
            'purchase_date'        => 'nullable|date',
            'existing_issues'      => 'nullable|string',
            'physical_condition'   => 'nullable|in:good,average,poor',
            'amc_suggested_price'  => 'nullable|numeric|min:0',
            'warranty_status'      => 'nullable|in:in_warranty,expired,unknown',
            'warranty_type'        => 'nullable|in:onsite,carry_in,mail_in,none',
            'warranty_start_date'  => 'nullable|date',
            'warranty_expiry_date' => 'nullable|date',
            'warranty_provider'    => 'nullable|string|max:100',
            'warranty_ref_number'  => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $device = AuditDevice::where('audit_assignment_id', $audit_id)->find($device_id);

        if (! $device) {
            return response()->json(['success' => false, 'message' => 'Device not found'], 404);
        }

        $data = $request->except(['user_id', 'photo']);
        foreach (['physical_condition' => 'good', 'warranty_status' => 'unknown', 'warranty_type' => 'none'] as $field => $default) {
            if (array_key_exists($field, $data) && empty($data[$field])) {
                $data[$field] = $default;
            }
        }
        $device->update($data);

        return response()->json(['success' => true, 'message' => 'Device updated.', 'data' => $device]);
    }

    /**
     * Delete a device from the audit.
     */
    public function destroy(Request $request, $audit_id, $device_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $device = AuditDevice::where('audit_assignment_id', $audit_id)->find($device_id);

        if (! $device) {
            return response()->json(['success' => false, 'message' => 'Device not found'], 404);
        }

        $device->delete();

        return response()->json(['success' => true, 'message' => 'Device removed from audit.']);
    }

    /**
     * Get all devices with expiring or expired warranties (for dashboard alerts).
     */
    public function warrantyExpiring(Request $request)
    {
        $days    = intval($request->days ?? 30);
        $devices = AuditDevice::with('auditAssignment.lead.customer')
            ->where('warranty_status', 'in_warranty')
            ->whereNotNull('warranty_expiry_date')
            ->whereDate('warranty_expiry_date', '<=', now()->addDays($days))
            ->whereDate('warranty_expiry_date', '>=', now())
            ->orderBy('warranty_expiry_date')
            ->get();

        return response()->json(['success' => true, 'data' => $devices]);
    }

    /**
     * Get all devices with expired warranties.
     */
    public function warrantyExpired(Request $request)
    {
        $devices = AuditDevice::with('auditAssignment.lead.customer')
            ->where(function ($q) {
                $q->where('warranty_status', 'expired')
                  ->orWhere(function ($q2) {
                      $q2->whereNotNull('warranty_expiry_date')
                         ->whereDate('warranty_expiry_date', '<', now());
                  });
            })
            ->orderByDesc('warranty_expiry_date')
            ->get();

        return response()->json(['success' => true, 'data' => $devices]);
    }
}
