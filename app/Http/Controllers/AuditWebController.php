<?php

namespace App\Http\Controllers;

use App\Models\AuditAssignment;
use App\Models\AuditDevice;
use App\Models\Lead;
use App\Models\Staff;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;

class AuditWebController extends Controller
{
    private const SAMPLE_HEADERS = [
        'Device Type',
        'Brand',
        'Model',
        'Serial Number',
        'OS Version',
        'Purchase Date',
        'Physical Condition',
        'AMC Suggested Price',
        'Existing Issues',
        'Installed Software',
        'Warranty Status',
        'Warranty Type',
        'Warranty Start Date',
        'Warranty Expiry Date',
        'Warranty Provider',
        'Warranty Ref Number',
    ];
    // ── List all audits ──────────────────────────────────────────────────────
    public function index()
    {
        $audits = AuditAssignment::with(['lead.customer', 'fieldExecutive', 'assignedBy', 'devices'])
            ->latest()
            ->get();

        return view('crm/audit/index', compact('audits'));
    }

    // ── Create form (can pre-fill from lead) ─────────────────────────────────
    public function create(Request $request)
    {
        $leads = Lead::with('customer')
            ->whereIn('status', ['new', 'contacted', 'qualified', 'proposal'])
            ->get();

        $engineers = Staff::whereIn('staff_role', ['engineer', 'field_executive', 'Field Executive'])
            ->orderBy('first_name')
            ->get();

        $selectedLead = $request->lead_id ? Lead::with('customer')->find($request->lead_id) : null;

        return view('crm/audit/create', compact('leads', 'engineers', 'selectedLead'));
    }

    // ── Store audit assignment ───────────────────────────────────────────────
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'lead_id'            => 'required|exists:leads,id',
            'field_executive_id' => 'required|exists:staff,id',
            'scheduled_date'     => 'required|date',
            'location'           => 'nullable|string|max:255',
            'client_contact'     => 'nullable|string|max:100',
            'notes'              => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $audit = AuditAssignment::create([
            'lead_id'            => $request->lead_id,
            'field_executive_id' => $request->field_executive_id,
            'assigned_by'        => auth('staff_web')->id(),
            'scheduled_date'     => $request->scheduled_date,
            'location'           => $request->location,
            'client_contact'     => $request->client_contact,
            'notes'              => $request->notes,
            'status'             => 'pending',
        ]);

        return redirect()->route('audit.view', $audit->id)
            ->with('success', 'Audit assigned successfully.');
    }

    // ── View audit detail + device list (report) ─────────────────────────────
    public function view($id)
    {
        $audit = AuditAssignment::with([
            'lead.customer',
            'fieldExecutive',
            'assignedBy',
            'devices',
        ])->findOrFail($id);

        return view('crm/audit/view', compact('audit'));
    }

    // ── Device Management Page ───────────────────────────────────────────────
    public function addDevice($auditId)
    {
        $audit = AuditAssignment::with(['lead.customer', 'devices'])->findOrFail($auditId);

        // Parse products already listed in the lead's notes (from website form)
        $leadProducts = [];
        $notes = $audit->lead->notes ?? null;
        if ($notes) {
            $parsed = is_string($notes) ? json_decode($notes, true) : $notes;
            if (is_array($parsed) && !empty($parsed['products'])) {
                $leadProducts = $parsed['products'];
            }
        }

        // Find which lead products are already added to audit (match by model_number/model)
        $addedModels = $audit->devices->pluck('model')->map(fn($m) => strtolower(trim($m)))->toArray();

        return view('crm/audit/add-device', compact('audit', 'leadProducts', 'addedModels'));
    }

    // ── Store device ─────────────────────────────────────────────────────────
    public function storeDevice(Request $request, $auditId)
    {
        $audit = AuditAssignment::findOrFail($auditId);

        $validator = $this->validateDevice($request);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $device = AuditDevice::create(array_merge(
            ['audit_assignment_id' => $audit->id],
            $this->devicePayload($request)
        ));

        if ($audit->status === 'pending') {
            $audit->update(['status' => 'in_progress']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Device saved successfully.',
            'device'  => $device,
        ]);
    }

    // ── Update existing device ────────────────────────────────────────────────
    public function updateDevice(Request $request, $auditId, $deviceId)
    {
        $device = AuditDevice::where('audit_assignment_id', $auditId)->findOrFail($deviceId);

        $validator = $this->validateDevice($request);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $device->update($this->devicePayload($request));

        return response()->json([
            'success' => true,
            'message' => 'Device updated.',
            'device'  => $device->fresh(),
        ]);
    }

    private function validateDevice(Request $request)
    {
        return Validator::make($request->all(), [
            'device_type'          => 'required|in:PC,Laptop,Server,Printer,Other',
            'brand'                => 'required|string|max:100',
            'model'                => 'required|string|max:100',
            'serial_number'        => 'nullable|string|max:100',
            'os_version'           => 'nullable|string|max:100',
            'purchase_date'        => 'nullable|date',
            'existing_issues'      => 'nullable|string',
            'physical_condition'   => 'nullable|in:good,average,poor',
            'installed_software'   => 'nullable|string',
            'amc_suggested_price'  => 'nullable|numeric',
            'warranty_status'      => 'nullable|in:in_warranty,expired,unknown',
            'warranty_type'        => 'nullable|in:onsite,carry_in,mail_in,none',
            'warranty_start_date'  => 'nullable|date',
            'warranty_expiry_date' => 'nullable|date',
            'warranty_provider'    => 'nullable|string|max:100',
            'warranty_ref_number'  => 'nullable|string|max:100',
        ]);
    }

    private function devicePayload(Request $request): array
    {
        $data = $request->only([
            'device_type', 'brand', 'model', 'serial_number', 'os_version',
            'purchase_date', 'existing_issues', 'physical_condition',
            'installed_software', 'amc_suggested_price',
            'warranty_status', 'warranty_type', 'warranty_start_date',
            'warranty_expiry_date', 'warranty_provider', 'warranty_ref_number',
        ]);

        // Ensure NOT NULL enum columns receive valid defaults when inputs are blank/null
        $data['physical_condition'] = ($data['physical_condition'] ?? null) ?: 'good';
        $data['warranty_status']    = ($data['warranty_status'] ?? null) ?: 'unknown';
        $data['warranty_type']      = ($data['warranty_type'] ?? null) ?: 'none';

        return $data;
    }

    // ── Delete device ─────────────────────────────────────────────────────────
    public function deleteDevice(Request $request, $auditId, $deviceId)
    {
        $device = AuditDevice::where('audit_assignment_id', $auditId)->findOrFail($deviceId);
        $device->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Device removed.']);
        }
        return redirect()->route('audit.view', $auditId)->with('success', 'Device removed.');
    }

    // ── Submit audit (mark completed) ─────────────────────────────────────────
    public function submit($auditId)
    {
        $audit = AuditAssignment::withCount('devices')->findOrFail($auditId);

        if ($audit->devices_count === 0) {
            return back()->with('error', 'Add at least one device before submitting.');
        }

        $audit->update([
            'status'       => 'completed',
            'submitted_at' => now(),
        ]);

        return redirect()->route('audit.index')
            ->with('success', 'Audit report submitted successfully.');
    }

    // ── Update audit status ───────────────────────────────────────────────────
    public function updateStatus(Request $request, $id)
    {
        $audit = AuditAssignment::findOrFail($id);
        $audit->update(['status' => $request->status]);

        return back()->with('success', 'Status updated.');
    }

    // ── Download Sample Excel Template ────────────────────────────────────────
    public function downloadSampleExcel()
    {
        $dir = storage_path('app/temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $path = $dir . '/audit_devices_sample_' . Str::random(8) . '.xlsx';
        $writer = SimpleExcelWriter::create($path);
        $writer->addHeader(self::SAMPLE_HEADERS);
        $writer->addRow([
            'Device Type'         => 'PC',
            'Brand'               => 'Dell',
            'Model'               => 'OptiPlex 7090',
            'Serial Number'       => 'SN-DELL-1001',
            'OS Version'          => 'Windows 11 Pro',
            'Purchase Date'       => '2024-06-15',
            'Physical Condition'  => 'good',
            'AMC Suggested Price' => 2500,
            'Existing Issues'     => 'Slow boot, dust in fan',
            'Installed Software'  => 'MS Office, Tally',
            'Warranty Status'     => 'expired',
            'Warranty Type'       => 'onsite',
            'Warranty Start Date' => '2024-06-15',
            'Warranty Expiry Date'=> '2025-06-15',
            'Warranty Provider'   => 'Dell India',
            'Warranty Ref Number' => 'WRN-DELL-001',
        ]);
        $writer->addRow([
            'Device Type'         => 'Laptop',
            'Brand'               => 'HP',
            'Model'               => 'ProBook 450 G9',
            'Serial Number'       => 'SN-HP-2002',
            'OS Version'          => 'Windows 11 Home',
            'Purchase Date'       => '2025-01-10',
            'Physical Condition'  => 'average',
            'AMC Suggested Price' => 3000,
            'Existing Issues'     => 'Battery drains fast',
            'Installed Software'  => 'MS Office, Chrome',
            'Warranty Status'     => 'in_warranty',
            'Warranty Type'       => 'carry_in',
            'Warranty Start Date' => '2025-01-10',
            'Warranty Expiry Date'=> '2028-01-10',
            'Warranty Provider'   => 'HP Care',
            'Warranty Ref Number' => 'WRN-HP-002',
        ]);
        $writer->close();

        return response()->download(
            $path,
            'audit-devices-sample.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    // ── Import Devices from Excel / CSV ───────────────────────────────────────
    public function importDevicesExcel(Request $request, $auditId)
    {
        $audit = AuditAssignment::findOrFail($auditId);

        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,csv|max:5120',
        ]);

        $result = $this->importFromUploadedFile($audit, $request->file('excel_file'));

        if (! empty($result['empty'])) {
            return back()->with('error', 'The uploaded file does not contain any device rows.');
        }

        if (! empty($result['errors'])) {
            return back()->with('import_errors', $result['errors']);
        }

        return back()->with('success', $result['imported_count'] . ' device(s) imported successfully from Excel.');
    }

    /**
     * Shared Excel/CSV import handler used by both Web and API controllers.
     */
    public function importFromUploadedFile(AuditAssignment $audit, \Illuminate\Http\UploadedFile $file): array
    {
        $rows = SimpleExcelReader::create($file->getRealPath(), strtolower($file->getClientOriginalExtension()))
            ->headersToSnakeCase()
            ->getRows();

        $preparedRows = [];
        $importErrors = [];
        $rowNumber = 1;

        foreach ($rows as $row) {
            $rowNumber++;

            $hasContent = collect($row)->contains(fn ($v) => $v !== null && trim((string) $v) !== '');
            if (! $hasContent) {
                continue;
            }

            $brand = trim((string) ($row['brand'] ?? ''));
            $model = trim((string) ($row['model'] ?? ''));
            if ($brand === '' || $model === '') {
                $importErrors[] = "Row {$rowNumber}: Brand and Model are required.";
                continue;
            }

            $deviceType = $this->matchEnumValue(
                $row['device_type'] ?? '',
                ['PC', 'Laptop', 'Server', 'Printer', 'Other'],
                'Other'
            );
            $physicalCondition = $this->matchEnumValue(
                $row['physical_condition'] ?? '',
                ['good', 'average', 'poor'],
                'good'
            );
            $warrantyStatus = $this->matchEnumValue(
                str_replace(' ', '_', (string) ($row['warranty_status'] ?? '')),
                ['in_warranty', 'expired', 'unknown'],
                'unknown'
            );
            $warrantyType = $this->matchEnumValue(
                str_replace([' ', '-'], '_', (string) ($row['warranty_type'] ?? '')),
                ['onsite', 'carry_in', 'mail_in', 'none'],
                'none'
            );

            $amcPriceRaw = trim((string) ($row['amc_suggested_price'] ?? ''));
            $amcPrice = $amcPriceRaw !== '' && is_numeric($amcPriceRaw) ? (float) $amcPriceRaw : null;

            $preparedRows[] = [
                'audit_assignment_id' => $audit->id,
                'device_type'         => $deviceType,
                'brand'               => $brand,
                'model'               => $model,
                'serial_number'       => ($v = trim((string) ($row['serial_number'] ?? ''))) !== '' ? $v : null,
                'os_version'          => ($v = trim((string) ($row['os_version'] ?? ''))) !== '' ? $v : null,
                'purchase_date'       => $this->parseExcelDate($row['purchase_date'] ?? null),
                'physical_condition'  => $physicalCondition,
                'amc_suggested_price' => $amcPrice,
                'existing_issues'     => ($v = trim((string) ($row['existing_issues'] ?? ''))) !== '' ? $v : null,
                'installed_software'  => ($v = trim((string) ($row['installed_software'] ?? ''))) !== '' ? $v : null,
                'warranty_status'     => $warrantyStatus,
                'warranty_type'       => $warrantyType,
                'warranty_start_date' => $this->parseExcelDate($row['warranty_start_date'] ?? null),
                'warranty_expiry_date'=> $this->parseExcelDate($row['warranty_expiry_date'] ?? null),
                'warranty_provider'   => ($v = trim((string) ($row['warranty_provider'] ?? ''))) !== '' ? $v : null,
                'warranty_ref_number' => ($v = trim((string) ($row['warranty_ref_number'] ?? ''))) !== '' ? $v : null,
            ];
        }

        if (empty($preparedRows) && empty($importErrors)) {
            return ['empty' => true, 'errors' => [], 'imported_count' => 0, 'devices' => []];
        }

        if (! empty($importErrors)) {
            return ['empty' => false, 'errors' => $importErrors, 'imported_count' => 0, 'devices' => []];
        }

        $createdDevices = DB::transaction(function () use ($preparedRows, $audit) {
            $devices = [];
            foreach ($preparedRows as $data) {
                $devices[] = AuditDevice::create($data);
            }

            if ($audit->status === 'pending') {
                $audit->update(['status' => 'in_progress']);
            }

            return $devices;
        });

        return [
            'empty'          => false,
            'errors'         => [],
            'imported_count' => count($createdDevices),
            'devices'        => $createdDevices,
        ];
    }

    // ── Download Audit Report PDF ─────────────────────────────────────────────
    public function downloadPdf($id)
    {
        $audit = AuditAssignment::with([
            'lead.customer',
            'lead.customerAddress',
            'fieldExecutive',
            'assignedBy',
            'devices',
        ])->findOrFail($id);

        $pdf = Pdf::loadView('crm.audit.report_pdf', compact('audit'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('Audit-Report-' . $audit->id . '.pdf');
    }

    private function matchEnumValue($raw, array $allowed, string $default): string
    {
        $clean = strtolower(trim((string) $raw));
        foreach ($allowed as $option) {
            if (strtolower($option) === $clean) {
                return $option;
            }
        }

        return $default;
    }

    private function parseExcelDate($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m-d');
        }

        try {
            return Carbon::parse((string) $value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
