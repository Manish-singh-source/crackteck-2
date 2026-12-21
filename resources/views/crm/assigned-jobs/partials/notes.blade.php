@php
    $label = fn ($value) => $value ? ucwords(str_replace('_', ' ', $value)) : 'N/A';
    $productNames = $remoteSupportJob->serviceRequest?->products?->pluck('name', 'id') ?? collect();
    $diagnoses = \App\Models\RemoteSupportDiagnosis::where('remote_support_job_id', $remoteSupportJob->id)->get();
@endphp

<div class="card">
    <div class="card-header border-bottom-dashed">
        <h5 class="card-title mb-0">Remote Support Notes &amp; Resolution &mdash; {{ $label($remoteSupportJob->status) }}</h5>
    </div>
    <div class="card-body">
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr><th>Product</th><th>Result</th><th>Diagnosis Notes</th><th>Fix</th><th>Escalation</th></tr>
                </thead>
                <tbody>
                    @forelse ($diagnoses as $diagnosis)
                        <tr>
                            <td>{{ $productNames[$diagnosis->service_request_product_id] ?? 'N/A' }}</td>
                            <td>{{ $label($diagnosis->status) }}</td>
                            <td>{{ $diagnosis->diagnosis_notes ?: '-' }}</td>
                            <td>{{ $diagnosis->fix_description ?: '-' }}</td>
                            <td>{{ trim($label($diagnosis->reason_for_escalation) . ' ' . $diagnosis->escalation_notes) === 'N/A' ? '-' : trim($label($diagnosis->reason_for_escalation) . ' ' . $diagnosis->escalation_notes) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">No diagnosis recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h6 class="fw-semibold">Follow-up Notes</h6>
        <p style="white-space: pre-line;">{{ $remoteSupportJob->notes ?: 'No follow-up notes yet.' }}</p>

        <form method="POST" action="{{ route('assigned-jobs.note', $remoteSupportJob->id) }}">
            @csrf
            <textarea name="note" class="form-control mb-2" rows="2" maxlength="2000" required placeholder="Add a follow-up note"></textarea>
            <button type="submit" class="btn btn-primary btn-sm">Add Note</button>
        </form>
    </div>
</div>
