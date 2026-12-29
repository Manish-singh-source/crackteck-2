<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Feedback;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerFeedbackController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only('rating', 'sentiment', 'review_status', 'service_type', 'source', 'from', 'to', 'search');

        $query = Feedback::with(['customer', 'serviceRequest', 'reviewer'])
            ->withCount('complaints')
            ->when($filters['rating'] ?? null, fn ($q, $v) => $q->where('rating', $v))
            ->when($filters['sentiment'] ?? null, fn ($q, $v) => match ($v) {
                'positive' => $q->where('rating', '>=', 4),
                'neutral' => $q->where('rating', 3),
                'negative' => $q->where('rating', '<=', 2),
                default => $q,
            })
            ->when($filters['review_status'] ?? null, fn ($q, $v) => $q->where('review_status', $v))
            ->when($filters['service_type'] ?? null, fn ($q, $v) => $q->where('service_type', $v))
            ->when($filters['source'] ?? null, fn ($q, $v) => $q->where('source', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($filters['search'] ?? null, function ($q, $v) {
                $q->where(function ($w) use ($v) {
                    $w->where('comments', 'like', "%{$v}%")
                        ->orWhereHas('customer', fn ($c) => $c->where(DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%"));
                });
            });

        $stats = Feedback::selectRaw('COUNT(*) as total, AVG(rating) as avg_rating,
                SUM(rating >= 4) as positive, SUM(rating = 3) as neutral, SUM(rating <= 2) as negative,
                SUM(review_status = "new") as pending_review')
            ->first();
        $distribution = Feedback::select('rating', DB::raw('COUNT(*) as c'))->groupBy('rating')->pluck('c', 'rating');

        return view('crm.feedback.index', [
            'feedbacks' => $query->latest()->paginate(25)->withQueryString(),
            'stats' => $stats,
            'distribution' => $distribution,
            'filters' => $filters,
            'serviceTypes' => Feedback::whereNotNull('service_type')->distinct()->orderBy('service_type')->pluck('service_type'),
            'customers' => Customer::orderBy('first_name')->get(['id', 'customer_code', 'first_name', 'last_name', 'phone']),
        ]);
    }

    /** Record feedback taken by phone / in person. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'service_id' => ['nullable', Rule::exists('service_requests', 'id')->where('customer_id', $request->input('customer_id'))],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comments' => ['nullable', 'string', 'max:5000'],
        ], ['service_id.exists' => 'The selected service request does not belong to this customer.']);

        $serviceType = ! empty($data['service_id']) ? DB::table('service_requests')->where('id', $data['service_id'])->value('service_type') : null;

        $feedback = Feedback::create($data + [
            'service_type' => $serviceType,
            'source' => 'web',
            'review_status' => 'reviewed',
            'reviewed_by' => auth('staff_web')->id(),
            'reviewed_at' => now(),
        ]);

        $message = 'Feedback recorded.';
        if ($feedback->rating <= 2) {
            $message .= ' This is a low rating. You can raise a complaint from it.';
        }

        return redirect()->route('customer-feedback.index')->with('success', $message);
    }

    /** Mark reviewed / actioned and save internal notes. */
    public function review(Request $request, Feedback $feedback)
    {
        $data = $request->validate([
            'review_status' => ['required', Rule::in(array_keys(Feedback::REVIEW_STATUSES))],
            'admin_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $feedback->fill($data);
        $feedback->reviewed_by = auth('staff_web')->id();
        $feedback->reviewed_at = now();
        $feedback->save();

        return back()->with('success', 'Feedback review saved.');
    }

    public function destroy(Feedback $feedback)
    {
        $feedback->delete();

        return redirect()->route('customer-feedback.index')->with('success', 'Feedback deleted.');
    }
}
