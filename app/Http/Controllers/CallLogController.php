<?php

namespace App\Http\Controllers;

use App\Models\CallLog;
use App\Models\Customer;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CallLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only(['search', 'status', 'direction', 'customer_id', 'due']);

        $callLogs = CallLog::with(['customer', 'staff'])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['due'] ?? null, fn ($q) => $q->where('status', 'follow_up')->where('follow_up_at', '<=', now()->endOfDay()))
            ->when($filters['direction'] ?? null, fn ($q, $v) => $q->where('direction', $v))
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('subject', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($q) => $q->where(DB::raw("CONCAT_WS(' ', first_name, last_name)"), 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->latest('called_at')
            ->paginate(20)
            ->withQueryString();

        return view('/crm/call-logs/index', [
            'callLogs' => $callLogs,
            'filters' => $filters,
            'customers' => Customer::whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone']),
            'serviceRequests' => ServiceRequest::whereNull('deleted_at')->latest()->get(['id', 'request_id', 'customer_id']),
            'dueFollowUps' => CallLog::where('status', 'follow_up')->where('follow_up_at', '<=', now()->endOfDay())->count(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            // a linked case must belong to the chosen customer
            'service_request_id' => ['nullable', Rule::exists('service_requests', 'id')->where('customer_id', $request->customer_id)],
            'direction' => ['required', Rule::in(array_keys(CallLog::DIRECTIONS))],
            'subject' => 'required|string|max:255',
            'called_at' => 'required|date|before_or_equal:now',
            'duration_minutes' => 'nullable|integer|min:0|max:1440',
        ] + $this->updatableRules());

        CallLog::create($this->withFollowUp($data) + ['staff_id' => auth('staff_web')->id()]);

        return redirect()->route('call-logs.index')->with('success', 'Call logged.');
    }

    public function view($id)
    {
        $callLog = CallLog::with(['customer', 'staff', 'serviceRequest'])->findOrFail($id);
        $history = CallLog::where('customer_id', $callLog->customer_id)->whereKeyNot($callLog->id)->latest('called_at')->limit(10)->get();

        return view('/crm/call-logs/view', compact('callLog', 'history'));
    }

    public function update(Request $request, $id)
    {
        CallLog::findOrFail($id)->update($this->withFollowUp($request->validate($this->updatableRules())));

        return redirect()->route('call-logs.view', $id)->with('success', 'Call log updated.');
    }

    /** The follow-up date only counts while a follow-up is still needed. */
    private function withFollowUp(array $data): array
    {
        return ['follow_up_at' => $data['status'] === 'follow_up' ? $data['follow_up_at'] : null] + $data;
    }

    private function updatableRules(): array
    {
        return [
            'status' => ['required', Rule::in(array_keys(CallLog::STATUSES))],
            'follow_up_at' => 'nullable|required_if:status,follow_up|date',
            'notes' => 'nullable|string|max:5000',
        ];
    }
}
