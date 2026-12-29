@extends('crm.layouts.master')

@section('content')
@use('App\Models\CustomerComplaint', 'C')
@php
    $name = fn ($s) => $s ? trim($s->first_name.' '.$s->last_name) : '—';
    $icons = ['created' => 'la-flag text-primary', 'status_change' => 'la-exchange-alt text-warning', 'assignment' => 'la-user-tag text-info', 'note' => 'la-comment text-secondary', 'resolution' => 'la-check-circle text-success', 'escalation' => 'la-level-up-alt text-danger'];
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">
                    {{ $complaint->complaint_no }}
                    <span class="badge bg-{{ C::STATUS_COLORS[$complaint->status] ?? 'secondary' }} align-middle ms-1">{{ C::STATUSES[$complaint->status] ?? $complaint->status }}</span>
                    <span class="badge bg-{{ C::PRIORITY_COLORS[$complaint->priority] ?? 'secondary' }} align-middle">{{ C::PRIORITIES[$complaint->priority] }} priority</span>
                    @if ($complaint->escalation_level > 0)
                        <span class="badge bg-danger align-middle"><i class="las la-level-up-alt"></i> Escalated · L{{ $complaint->escalation_level }}</span>
                    @endif
                </h4>
                <div class="text-muted small">Raised {{ $complaint->created_at->format('d M Y, h:i A') }} ({{ $complaint->created_at->diffForHumans() }}){{ $complaint->creator ? ' by '.$name($complaint->creator) : '' }}</div>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('complaints.edit', $complaint) }}" class="btn btn-light"><i class="las la-pen"></i> Edit</a>
                <form method="POST" action="{{ route('complaints.destroy', $complaint) }}" onsubmit="return confirm('Delete complaint {{ $complaint->complaint_no }}?')">
                    @csrf @method('DELETE')
                    <button class="btn btn-light text-danger"><i class="las la-trash"></i> Delete</button>
                </form>
                <a href="{{ route('complaints.index') }}" class="btn btn-light">Back</a>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif

        <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">{{ $complaint->subject }}</h5></div>
                    <div class="card-body">
                        <p class="mb-0" style="white-space: pre-line;">{{ $complaint->description }}</p>
                    </div>
                </div>

                <div class="card {{ $complaint->resolution_details ? 'border-success' : '' }}">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="las la-check-circle text-success"></i> Resolution</h5></div>
                    <div class="card-body">
                        @if ($complaint->resolution_details)
                            <p style="white-space: pre-line;">{{ $complaint->resolution_details }}</p>
                            <div class="small text-muted">
                                @if ($complaint->resolved_at)
                                    Resolved {{ $complaint->resolved_at->format('d M Y, h:i A') }}{{ $complaint->resolver ? ' by '.$name($complaint->resolver) : '' }}
                                    · took {{ $complaint->created_at->diffForHumans($complaint->resolved_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}
                                @endif
                                @if ($complaint->closed_at) · Closed {{ $complaint->closed_at->format('d M Y') }} @endif
                            </div>
                        @else
                            <div class="text-muted">Not resolved yet. Add the resolution details below when you mark it resolved.</div>
                        @endif
                    </div>
                </div>

                {{-- Update status / resolution --}}
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Update Complaint</h5></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('complaints.progress', $complaint) }}">
                            @csrf
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Status</label>
                                    <select name="status" id="statusSelect" class="form-select">
                                        @foreach ($complaint->nextStatuses() as $k => $v)<option value="{{ $k }}" @selected(old('status', $complaint->status) === $k)>{{ $v }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Assigned To</label>
                                    <select name="assigned_to" class="form-select">
                                        <option value="">Unassigned</option>
                                        @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(old('assigned_to', $complaint->assigned_to) == $s->id)>{{ $name($s) }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-12" id="resolutionBox">
                                    <label class="form-label">Resolution Details <span class="text-danger" id="resolutionReq">*</span></label>
                                    <textarea name="resolution_details" class="form-control" rows="3" maxlength="5000" placeholder="What was done to resolve the complaint">{{ old('resolution_details', $complaint->resolution_details) }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Note <span class="text-muted small">(added to the timeline)</span></label>
                                    <textarea name="note" class="form-control" rows="2" maxlength="2000" placeholder="e.g. Called the customer, engineer visit scheduled for tomorrow">{{ old('note') }}</textarea>
                                </div>
                                <div class="col-12 text-end">
                                    <button class="btn btn-primary">Save Update</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Escalation --}}
                <div class="card {{ $complaint->escalation_level > 0 ? 'border-danger' : '' }}" id="escalation">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0"><i class="las la-level-up-alt text-danger"></i> Escalation</h5>
                        @if ($complaint->isOpen())
                            <span class="small {{ $complaint->escalationDueAt()->isPast() ? 'text-danger fw-semibold' : 'text-muted' }}">
                                {{ $complaint->escalation_level < config('service_sla.complaint_max_escalation_level', 3) ? 'Auto-escalates' : 'Was due' }}
                                {{ $complaint->escalationDueAt()->isPast() ? 'now (overdue since '.$complaint->escalationDueAt()->diffForHumans().')' : $complaint->escalationDueAt()->diffForHumans() }}
                                · {{ $complaint->resolutionHours() }}h target for {{ C::PRIORITIES[$complaint->priority] }}
                            </span>
                        @endif
                    </div>
                    <div class="card-body">
                        @if ($complaint->escalation_level > 0)
                            <div class="mb-3 small">
                                <div><strong>{{ C::ESCALATION_LEVELS[$complaint->escalation_level] ?? 'Level '.$complaint->escalation_level }}</strong> → {{ $name($complaint->escalatedTo) }} · {{ $complaint->escalated_at?->format('d M Y, h:i A') }}</div>
                                <div class="text-muted">{{ $complaint->escalation_reason }}</div>
                            </div>
                        @else
                            <p class="small text-muted">Not escalated.</p>
                        @endif

                        @if ($canEscalate)
                            @error('escalation')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
                            <form method="POST" action="{{ route('complaints.escalate', $complaint) }}" class="row g-2 align-items-end">
                                @csrf
                                <div class="col-md-4">
                                    <label class="form-label">Escalate to ({{ C::ESCALATION_LEVELS[$complaint->escalation_level + 1] }})</label>
                                    <select name="escalated_to" class="form-select">
                                        <option value="">Automatic ({{ $escalationTarget ? $name($escalationTarget) : 'admin on duty' }})</option>
                                        @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(old('escalated_to') == $s->id)>{{ $name($s) }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Reason <span class="text-danger">*</span></label>
                                    <input name="escalation_reason" class="form-control" maxlength="1000" value="{{ old('escalation_reason') }}" placeholder="e.g. Customer called 3 times, still not fixed">
                                </div>
                                <div class="col-md-2"><button class="btn btn-danger w-100" onclick="return confirm('Escalate this complaint to the next level?')">Escalate</button></div>
                            </form>
                        @elseif ($complaint->isOpen())
                            <div class="small text-muted">Already at the highest escalation level.</div>
                        @endif
                    </div>
                </div>

                {{-- Timeline --}}
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Timeline</h5></div>
                    <div class="card-body">
                        @forelse ($complaint->updates as $u)
                            <div class="d-flex gap-3 {{ ! $loop->last ? 'pb-3 mb-3 border-bottom' : '' }}">
                                <i class="las {{ $icons[$u->type] ?? 'la-circle' }} fs-4"></i>
                                <div class="flex-grow-1">
                                    <div class="small">
                                        <strong>{{ $u->staff ? $name($u->staff) : 'System' }}</strong>
                                        @switch($u->type)
                                            @case('status_change') changed status from <strong>{{ C::STATUSES[$u->from_status] ?? $u->from_status }}</strong> to <strong>{{ C::STATUSES[$u->to_status] ?? $u->to_status }}</strong> @break
                                            @case('created') registered the complaint @break
                                            @case('assignment') updated the assignment @break
                                            @case('resolution') added resolution details @break
                                            @case('escalation') <span class="text-danger">escalated the complaint</span> @break
                                            @default added a note
                                        @endswitch
                                        <span class="text-muted">· {{ $u->created_at->format('d M Y, h:i A') }}</span>
                                    </div>
                                    @if ($u->note)<div class="mt-1" style="white-space: pre-line;">{{ $u->note }}</div>@endif
                                </div>
                            </div>
                        @empty
                            <div class="text-muted">No activity yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Customer</h5></div>
                    <div class="card-body">
                        <div class="fw-semibold">{{ $name($complaint->customer) }}</div>
                        <div class="small text-muted">{{ $complaint->customer->customer_code ?? '' }}</div>
                        @if ($complaint->customer?->phone)<div class="mt-2"><i class="las la-phone"></i> <a href="tel:{{ $complaint->customer->phone }}">{{ $complaint->customer->phone }}</a></div>@endif
                        @if ($complaint->customer?->email)<div><i class="las la-envelope"></i> <a href="mailto:{{ $complaint->customer->email }}">{{ $complaint->customer->email }}</a></div>@endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Details</h5></div>
                    <div class="card-body">
                        <table class="table table-sm table-borderless mb-0 small">
                            <tr><td class="text-muted">Category</td><td>{{ C::CATEGORIES[$complaint->category] ?? $complaint->category }}</td></tr>
                            <tr><td class="text-muted">Received via</td><td>{{ C::SOURCES[$complaint->source] ?? $complaint->source }}</td></tr>
                            <tr><td class="text-muted">Assigned to</td><td>{{ $name($complaint->assignee) }}</td></tr>
                            <tr><td class="text-muted">Escalation</td><td>{{ $complaint->escalation_level ? 'L'.$complaint->escalation_level.' → '.$name($complaint->escalatedTo) : 'None' }}</td></tr>
                            <tr><td class="text-muted">Service request</td><td>{{ $complaint->serviceRequest ? '#'.$complaint->serviceRequest->request_id.' ('.ucwords(str_replace('_', ' ', (string) $complaint->serviceRequest->service_type)).')' : '—' }}</td></tr>
                            @if ($complaint->feedback)
                                <tr><td class="text-muted">From feedback</td><td>{{ str_repeat('★', $complaint->feedback->rating) }}{{ str_repeat('☆', 5 - $complaint->feedback->rating) }} <a href="{{ route('customer-feedback.index', ['search' => $complaint->customer->phone ?? '']) }}">view</a></td></tr>
                            @endif
                            <tr><td class="text-muted">Last updated</td><td>{{ $complaint->updated_at->diffForHumans() }}</td></tr>
                        </table>
                    </div>
                </div>

                @if ($otherComplaints->isNotEmpty())
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Other complaints from this customer</h5></div>
                        <ul class="list-group list-group-flush">
                            @foreach ($otherComplaints as $o)
                                <li class="list-group-item d-flex justify-content-between align-items-center small">
                                    <a href="{{ route('complaints.show', $o) }}">{{ $o->complaint_no }}</a>
                                    <span class="badge bg-{{ C::STATUS_COLORS[$o->status] ?? 'secondary' }}">{{ C::STATUSES[$o->status] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
(() => {
    const status = document.getElementById('statusSelect');
    const req = document.getElementById('resolutionReq');
    const sync = () => req.classList.toggle('d-none', !['resolved', 'closed'].includes(status.value));
    status.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
