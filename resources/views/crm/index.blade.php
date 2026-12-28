@extends('crm.layouts.master')

@section('content')
<div class="content crm-dashboard-page">
    <div class="container-fluid">
        <style>
            .crm-dashboard-page { background: linear-gradient(180deg, #f4f7fb 0%, #eef2f8 100%); }
            .dashboard-surface, .metric-card, .chart-card, .insight-card, .section-shell { border: 0; border-radius: 22px; box-shadow: 0 14px 38px rgba(17, 33, 58, .08); }
            .crm-hero { border-radius: 28px; background: radial-gradient(circle at top left, #0d3b66, #102a43 52%, #081522 100%); color: #fff; padding: 2rem; overflow: hidden; position: relative; }
            .crm-hero::after { content: ''; position: absolute; right: -60px; bottom: -80px; width: 260px; height: 260px; border-radius: 50%; background: rgba(255,255,255,.08); }
            .metric-card { min-height: 190px; overflow: hidden; }
            .metric-card-link { display: block; height: 100%; color: inherit; text-decoration: none; }
            .metric-card-link .metric-card { height: 100%; cursor: pointer; transition: transform .15s ease, box-shadow .15s ease; }
            .metric-card-link:hover .metric-card, .metric-card-link:focus-visible .metric-card { transform: translateY(-3px); box-shadow: 0 18px 42px rgba(17, 33, 58, .14); }
            .metric-icon { width: 54px; height: 54px; border-radius: 18px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.25rem; }
            .metric-value { font-size: 1.85rem; font-weight: 700; color: #10243d; }
            .metric-label { color: #68798f; font-size: .92rem; }
            .metric-trend { border-radius: 999px; padding: .35rem .7rem; font-size: .78rem; font-weight: 600; }
            .metric-trend.up { background: rgba(22, 163, 74, .12); color: #15803d; }
            .metric-trend.down { background: rgba(220, 38, 38, .12); color: #b91c1c; }
            .metric-trend.neutral { background: rgba(30, 123, 255, .10); color: #1d4ed8; }
            .hero-kpi { background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.12); border-radius: 20px; padding: 1rem; }
            .hero-kpi-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .08em; opacity: .75; }
            .hero-kpi-value { font-size: 1.45rem; font-weight: 700; }
            .chart-box { min-height: 310px; }
            .section-shell { background: #fff; padding: 1.35rem; }
            .section-head { display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start; margin-bottom: 1rem; }
            .section-title { color: #10243d; font-size: 1.08rem; font-weight: 700; }
            .section-copy { color: #6d7f92; font-size: .9rem; margin: 0; }
            .insight-pill { background: #f6f9fc; border-radius: 18px; padding: .95rem 1rem; min-height: 100%; }
            .insight-label { color: #6d7f92; font-size: .8rem; text-transform: uppercase; letter-spacing: .06em; }
            .insight-value { color: #10243d; font-size: 1.2rem; font-weight: 700; margin-top: .35rem; }
            .note-card { background: linear-gradient(135deg, #fff7e7, #fff); border: 1px solid #fde7b0; }
            .dashboard-loading { position: fixed; inset: 0; display: none; align-items: center; justify-content: center; background: rgba(7, 21, 37, .34); z-index: 1080; }
            .dashboard-loading.show { display: flex; }
            .loading-pill { background: #fff; border-radius: 999px; padding: .9rem 1.2rem; box-shadow: 0 12px 35px rgba(16, 34, 60, .16); font-weight: 600; color: #16324f; }
        </style>

        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-3">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">CRM Admin Dashboard</h4>
            </div>
            <div class="d-flex flex-wrap gap-2" id="dashboardMetaChips"></div>
        </div>

        <div class="crm-hero mb-4">
            <div class="row g-4 align-items-center">
                <div class="col-xl-7">
                    <span class="badge rounded-pill text-bg-light text-dark mb-3">Analytics-rich CRM cockpit</span>
                    <h2 class="text-white mb-3" id="heroTitle"></h2>
                    <p class="mb-0 text-white text-opacity-75" id="heroSubtitle"></p>
                </div>
                <div class="col-xl-5">
                    <div class="row g-3" id="heroHighlights"></div>
                </div>
            </div>
        </div>

        @include('crm.partials.alerts-strip')

        @include('crm.partials.dashboard-filters')

        @if($visible['case_status'])
        <div class="section-shell mb-4" id="caseStatusPanel">
            <div class="section-head">
                <div>
                    <div class="section-title"><i class="las la-tasks text-primary me-1"></i> Case Status</div>
                    <p class="section-copy">Service requests split into pending, in-progress and completed.</p>
                </div>
            </div>
            <div class="row g-3" id="caseStatusCards"></div>
        </div>
        @endif

        @if($visible['report'])
        <div class="section-shell mb-4" id="periodReportPanel">
            <div class="section-head flex-wrap">
                <div>
                    <div class="section-title"><i class="las la-file-alt text-primary me-1"></i> Reports</div>
                    <p class="section-copy">Generate a daily, weekly or monthly report. Reports for the period that just ended are also sent automatically to CRM staff (bell, app and email with PDF).</p>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <div class="btn-group btn-group-sm" role="group" id="reportPeriodGroup">
                        <button type="button" class="btn btn-outline-primary active" data-period="daily">Daily</button>
                        <button type="button" class="btn btn-outline-primary" data-period="weekly">Weekly</button>
                        <button type="button" class="btn btn-outline-primary" data-period="monthly">Monthly</button>
                    </div>
                    <input type="date" class="form-control form-control-sm" id="reportDate" style="width: 150px;" value="{{ now()->toDateString() }}">
                    <button type="button" class="btn btn-sm btn-primary" id="reportGenerateBtn"><i class="las la-sync"></i> Generate</button>
                    <a href="#" class="btn btn-sm btn-outline-danger" id="reportPdfBtn"><i class="las la-file-pdf"></i> PDF</a>
                    <a href="#" class="btn btn-sm btn-outline-success" id="reportCsvBtn"><i class="las la-file-csv"></i> CSV</a>
                </div>
            </div>
            <div id="reportOutput"><div class="text-muted small">Choose a period and click Generate.</div></div>
        </div>
        @endif

        @if($visible['case_status'])
        <div class="section-shell mb-4" id="overdueCasesPanel">
            <div class="section-head">
                <div>
                    <div class="section-title">
                        <i class="las la-exclamation-triangle text-danger me-1"></i> Overdue Service Cases
                        <span class="badge bg-danger-subtle text-danger ms-2" id="overdueCasesCount">0</span>
                    </div>
                    <p class="section-copy">Open cases that have exceeded their expected completion time. Staff are alerted automatically (bell + app notification).</p>
                </div>
                <a href="#" class="btn btn-sm btn-outline-danger d-none" id="overdueCasesListLink">View Service Requests</a>
            </div>
            <div id="overdueCasesAlert"></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Case ID</th><th>Type</th><th>Customer</th><th>Status</th><th>Created</th><th>Expected By</th><th>Overdue By</th></tr>
                    </thead>
                    <tbody id="overdueCasesBody"></tbody>
                </table>
            </div>
        </div>
        @endif

        @if($visible['follow_ups'])
        <div class="section-shell mb-4" id="followUpAlertsPanel">
            <div class="section-head">
                <div>
                    <div class="section-title"><i class="las la-phone-volume text-warning me-1"></i> Follow-up Alerts</div>
                    <p class="section-copy">Pending follow-ups that are due today or overdue. The assigned sales person and CRM staff are alerted automatically.</p>
                </div>
                <a href="#" class="btn btn-sm btn-outline-warning d-none" id="followUpListLink">View Follow-ups</a>
            </div>
            <div class="row g-3 mb-3" id="followUpCounts"></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Alert</th><th>Lead</th><th>Customer</th><th>Sales Person</th><th>Type</th><th>Due</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody id="followUpBody"></tbody>
                </table>
            </div>
        </div>
        @endif

        <div class="row g-4" id="summaryCards"></div>

        @if($visible['tickets'])
        <!-- Recent AMC Support Tickets (Scanned Barcode Issues) -->
        <div class="section-shell mt-4" id="recentSupportTicketsPanel">
            <div class="section-head">
                <div>
                    <div class="section-title">
                        <i class="las la-ticket-alt text-danger me-1"></i> Recent AMC Support Tickets
                        <span class="badge bg-danger-subtle text-danger ms-2">{{ ($recentTickets ?? collect())->count() }}</span>
                    </div>
                    <p class="section-copy">Client-raised support tickets with scanned product barcode, serial number, and issue description.</p>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    @if(isset($recentTickets) && $recentTickets->isNotEmpty())
                        <span class="badge bg-danger-subtle text-danger px-2 py-1">
                            Pending: {{ $recentTickets->where('status', 'pending')->count() }}
                        </span>
                        <span class="badge bg-warning-subtle text-warning px-2 py-1">
                            In Progress: {{ $recentTickets->where('status', 'in_progress')->count() }}
                        </span>
                        <span class="badge bg-success-subtle text-success px-2 py-1">
                            Resolved: {{ $recentTickets->where('status', 'resolved')->count() }}
                        </span>
                    @endif
                    <a href="{{ route('support-ticket.index') }}" class="btn btn-sm btn-primary">
                        View All Support Tickets
                    </a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Ticket No</th>
                            <th>Customer</th>
                            <th>Service ID</th>
                            <th>Scanned Product &amp; Barcode</th>
                            <th>Subject &amp; Issue</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse(($recentTickets ?? collect()) as $ticket)
                            @php
                                $priorityClass = match($ticket->priority) {
                                    'high' => 'bg-danger-subtle text-danger',
                                    'medium' => 'bg-warning-subtle text-warning',
                                    'low' => 'bg-info-subtle text-info',
                                    default => 'bg-secondary-subtle text-secondary',
                                };
                                $statusClass = match($ticket->status) {
                                    'pending' => 'bg-danger-subtle text-danger',
                                    'in_progress' => 'bg-warning-subtle text-warning',
                                    'resolved' => 'bg-success-subtle text-success',
                                    default => 'bg-secondary-subtle text-secondary',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('support-ticket.view', $ticket->id) }}" class="fw-semibold text-primary">
                                        #{{ $ticket->ticket_no }}
                                    </a>
                                    <div class="text-muted small">{{ $ticket->created_at?->format('d M Y, h:i A') }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        {{ trim(($ticket->customer->first_name ?? '') . ' ' . ($ticket->customer->last_name ?? '')) ?: 'N/A' }}
                                    </div>
                                    @if(!empty($ticket->customer?->phone))
                                        <small class="text-muted">{{ $ticket->customer->phone }}</small>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $ticket->service_id ?? '-' }}</span>
                                </td>
                                <td>
                                    @if($ticket->product_name || $ticket->serial_number || $ticket->barcode_value)
                                        <div class="fw-semibold">{{ $ticket->product_name ?: 'Product' }}</div>
                                        <div class="small text-muted">
                                            {{ trim(($ticket->product_brand ?? '') . ' ' . ($ticket->product_model ?? '')) }}
                                            @if($ticket->product_type)
                                                ({{ $ticket->product_type }})
                                            @endif
                                        </div>
                                        <div class="small mt-1">
                                            @if($ticket->serial_number)
                                                <span class="badge bg-light text-dark border">SN: {{ $ticket->serial_number }}</span>
                                            @endif
                                            @if($ticket->barcode_value)
                                                <span class="badge bg-dark-subtle text-dark">Code: {{ $ticket->barcode_value }}</span>
                                            @endif
                                            @if($ticket->warranty_status)
                                                <span class="badge bg-info-subtle text-info">{{ $ticket->warranty_status }}</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-muted small">General / No device scanned</span>
                                    @endif
                                </td>
                                <td style="max-width: 260px;">
                                    <div class="fw-semibold">{{ $ticket->subject }}</div>
                                    @if($ticket->description)
                                        <div class="text-muted small text-truncate" title="{{ $ticket->description }}">
                                            {{ $ticket->description }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $priorityClass }} fw-semibold">{{ ucfirst($ticket->priority ?? 'low') }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $statusClass }} fw-semibold">{{ ucfirst(str_replace('_', ' ', $ticket->status ?? 'pending')) }}</span>
                                </td>
                                <td>
                                    <div class="d-flex gap-1">
                                        <a href="{{ route('support-ticket.view', $ticket->id) }}" class="btn btn-sm btn-outline-primary">
                                            View Ticket
                                        </a>
                                        @if($ticket->amc_id)
                                            <a href="{{ route('amcs-request.view', $ticket->amc_id) }}" class="btn btn-sm btn-outline-secondary">
                                                AMC
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">
                                    No support tickets raised yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @foreach($sectionMeta as $key => $section)
            <div class="section-shell mt-4">
                <div class="section-head">
                    <div>
                        <div class="section-title">{{ $section['title'] }}</div>
                        <p class="section-copy">{{ $section['description'] }}</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <select class="form-select form-select-sm section-source-filter" data-section="{{ $key }}" style="min-width: 180px;">
                            <option value="">All {{ strtolower($section['filter_label']) }}</option>
                            @foreach(($filterOptions[$section['options_key']] ?? []) as $value => $label)
                                <option value="{{ $value }}" @selected(($initialFilters['section_filters'][$key]['source'] ?? '') === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select class="form-select form-select-sm section-date-filter" data-section="{{ $key }}">
                            @foreach($filterOptions['date_presets'] as $value => $label)
                                <option value="{{ $value }}" @selected(($initialFilters['section_filters'][$key]['preset'] ?? $initialFilters['date_preset']) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row g-3 mb-3" id="{{ $key }}Insights"></div>
                <div class="row g-4">
                    <div class="col-xl-6"><div class="chart-card card"><div class="card-body"><div class="section-title small mb-3" id="{{ $key }}TimelineLabel"></div><div class="chart-box" id="{{ $key }}Timeline"></div></div></div></div>
                    <div class="col-xl-6"><div class="chart-card card"><div class="card-body"><div class="section-title small mb-3" id="{{ $key }}DistributionLabel"></div><div class="chart-box" id="{{ $key }}Distribution"></div></div></div></div>
                    <div class="col-xl-6"><div class="chart-card card"><div class="card-body"><div class="section-title small mb-3" id="{{ $key }}SegmentsLabel"></div><div class="chart-box" id="{{ $key }}Segments"></div></div></div></div>
                    <div class="col-xl-6"><div class="chart-card card"><div class="card-body"><div class="section-title small mb-3" id="{{ $key }}ValueLabel"></div><div class="chart-box" id="{{ $key }}Value"></div></div></div></div>
                </div>
            </div>
        @endforeach

        {{-- 
        <div class="card note-card dashboard-surface mt-4">
            <div class="card-body">
                <div class="section-title mb-3">Implementation Notes</div>
                <div class="row g-3">
                    @foreach($dashboardAssumptions as $note)
                        <div class="col-xl-6"><div class="insight-pill"><div class="insight-value fs-6 mt-0">{{ $note }}</div></div></div>
                    @endforeach
                </div>
            </div>
        </div> 
        --}}
    </div>
    <div class="dashboard-loading" id="dashboardLoading"><div class="loading-pill"><span class="spinner-border spinner-border-sm me-2"></span>Refreshing CRM analytics...</div></div>
</div>
@endsection

@section('scripts')
<script>
window.crmDashboardConfig = {
    endpoint: @json($dashboardDataUrl),
    reportEndpoint: @json(route('crm.dashboard.report')),
    initialData: @json($dashboardData),
    initialFilters: @json($initialFilters),
    sections: @json($sectionMeta),
};
</script>
<script>
(() => {
    const config = window.crmDashboardConfig || {};
    const charts = {};
    const form = document.getElementById('crmDashboardFilters');
    const loader = document.getElementById('dashboardLoading');
    const fmt = new Intl.NumberFormat('en-IN');
    const cur = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });
    const tones = { primary: '#1e7bff', info: '#00a6fb', warning: '#f59e0b', success: '#16a34a', secondary: '#7c3aed', danger: '#dc2626' };

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = (v, type = 'number') => type === 'currency' ? cur.format(Number(v || 0)) : fmt.format(Number(v || 0));
    const showLoading = (show) => loader.classList.toggle('show', !!show);
    const base = { chart: { toolbar: { show: false }, fontFamily: 'inherit' }, dataLabels: { enabled: false }, legend: { position: 'bottom' }, grid: { borderColor: '#ecf0f4' }, stroke: { curve: 'smooth', width: 3 }, colors: ['#1e7bff', '#16a34a', '#f59e0b', '#dc2626', '#7c3aed', '#00a6fb'], tooltip: { theme: 'light' } };
    function upsertChart(id, options) {
        const el = document.getElementById(id);
        if (!el) return;
        if (charts[id]) { charts[id].updateOptions(options, true, true); return; }
        charts[id] = new ApexCharts(el, options); charts[id].render();
    }

    function line(id, payload, area = false) {
        upsertChart(id, { ...base, chart: { ...base.chart, type: area ? 'area' : 'line', height: 310 }, series: payload.series || [], xaxis: { categories: payload.labels || [] }, fill: area ? { opacity: .18, type: 'solid' } : { opacity: 1 } });
    }

    function bar(id, payload) {
        upsertChart(id, { ...base, chart: { ...base.chart, type: 'bar', height: 310 }, plotOptions: { bar: { horizontal: true, borderRadius: 8, columnWidth: '40%' } }, series: payload.series || [], xaxis: { categories: payload.labels || [] } });
    }

    function donut(id, payload) {
        upsertChart(id, { ...base, chart: { ...base.chart, type: 'donut', height: 310 }, labels: payload.labels || [], series: payload.series || [], stroke: { width: 0 } });
    }

    function renderHero(payload) {
        document.getElementById('heroTitle').textContent = payload.hero.title || '';
        document.getElementById('heroSubtitle').textContent = payload.hero.subtitle || '';
        document.getElementById('heroHighlights').innerHTML = (payload.hero.highlights || []).map((item) => `<div class="col-sm-6"><div class="hero-kpi"><div class="hero-kpi-label">${esc(item.label)}</div><div class="hero-kpi-value">${esc(item.value)}</div></div></div>`).join('');
        document.getElementById('dashboardMetaChips').innerHTML = [`<span class="badge rounded-pill text-bg-light">${payload.meta.range.date_from} to ${payload.meta.range.date_to}</span>`, `<span class="badge rounded-pill text-bg-light">${payload.meta.range.days} days</span>`, `<span class="badge rounded-pill text-bg-light">Updated ${payload.meta.last_updated}</span>`].join('');
    }

    function renderSummary(cards) {
        document.getElementById('summaryCards').innerHTML = cards.map((card) => `<div class="col-md-6 col-xl-4">${card.url ? `<a href="${esc(card.url)}" class="metric-card-link" title="View ${esc(card.label)}">` : ''}<div class="metric-card card"><div class="card-body"><div class="d-flex justify-content-between align-items-start mb-4"><div><div class="metric-label mb-2">${esc(card.label)}</div><div class="metric-value">${num(card.value)}</div></div><span class="metric-icon" style="background:${tones[card.tone]}1A;color:${tones[card.tone]};"><i class="${card.icon}"></i></span></div><div class="d-flex justify-content-between align-items-center"><span class="metric-trend ${card.trend.direction}">${card.trend.direction === 'down' ? '' : '+'}${card.trend.percentage}%</span><span class="small text-muted">vs previous window</span></div><div class="mt-3" id="spark-${card.key}"></div></div></div>${card.url ? '</a>' : ''}</div>`).join('');
        cards.forEach((card) => upsertChart(`spark-${card.key}`, { chart: { type: 'area', height: 70, sparkline: { enabled: true }, toolbar: { show: false } }, stroke: { curve: 'smooth', width: 2 }, fill: { opacity: .2 }, colors: [tones[card.tone] || '#1e7bff'], series: [{ data: card.sparkline || [] }], tooltip: { enabled: false } }));
    }

    function renderCaseStatus(cards) {
        if (!document.getElementById('caseStatusCards')) return;
        document.getElementById('caseStatusCards').innerHTML = cards.map((card) => {
            const color = tones[card.tone] || '#1e7bff';
            const body = `<div class="insight-pill d-flex justify-content-between align-items-center"><div><div class="insight-label">${esc(card.label)}</div><div class="metric-value">${num(card.value)}</div><div class="small text-muted">${esc(card.share)}% of all cases</div></div><span class="metric-icon" style="background:${color}1A;color:${color};"><i class="${esc(card.icon)}"></i></span></div>`;
            return `<div class="col-md-4">${card.url ? `<a href="${esc(card.url)}" class="metric-card-link" title="View service requests">${body}</a>` : body}</div>`;
        }).join('');
    }

    function renderOverdueCases(payload) {
        if (!document.getElementById('overdueCasesPanel')) return;
        const items = payload.items || [];
        const count = Number(payload.count || 0);
        document.getElementById('overdueCasesCount').textContent = num(count);
        const link = document.getElementById('overdueCasesListLink');
        if (payload.list_url) { link.href = payload.list_url; link.classList.remove('d-none'); }
        document.getElementById('overdueCasesAlert').innerHTML = count > 0
            ? `<div class="alert alert-danger d-flex align-items-center gap-2 py-2"><i class="las la-bell fs-5"></i><span><strong>${num(count)}</strong> service case${count === 1 ? ' has' : 's have'} exceeded the expected timeline.${count > items.length ? ` Showing the ${items.length} most overdue.` : ''}</span></div>`
            : `<div class="alert alert-success d-flex align-items-center gap-2 py-2"><i class="las la-check-circle fs-5"></i><span>All open service cases are within their expected timeline.</span></div>`;
        document.getElementById('overdueCasesBody').innerHTML = items.length
            ? items.map((c) => `<tr><td class="fw-semibold">#${esc(c.request_id)}</td><td>${esc(c.service_type)}</td><td>${esc(c.customer)}</td><td><span class="badge bg-warning-subtle text-warning">${esc(c.status)}</span></td><td>${esc(c.created_at)}</td><td>${esc(c.deadline)} <span class="text-muted small">(${esc(c.sla_hours)}h)</span></td><td><span class="badge bg-danger">${esc(c.overdue)}</span></td></tr>`).join('')
            : `<tr><td colspan="7" class="text-center text-muted py-3">No overdue cases</td></tr>`;
    }

    function renderFollowUpAlerts(payload) {
        if (!document.getElementById('followUpAlertsPanel')) return;
        const counts = payload.counts || {};
        const items = payload.items || [];
        const link = document.getElementById('followUpListLink');
        if (payload.list_url) { link.href = payload.list_url; link.classList.remove('d-none'); }
        const tiles = [
            { label: 'Overdue', value: counts.overdue, color: tones.danger, icon: 'las la-exclamation-circle' },
            { label: 'Due Today', value: counts.due_today, color: tones.warning, icon: 'las la-calendar-day' },
            { label: 'Total Pending', value: counts.pending, color: tones.primary, icon: 'las la-hourglass-half' },
        ];
        document.getElementById('followUpCounts').innerHTML = tiles.map((t) => `<div class="col-md-4"><div class="insight-pill d-flex justify-content-between align-items-center"><div><div class="insight-label">${t.label}</div><div class="metric-value">${num(t.value)}</div></div><span class="metric-icon" style="background:${t.color}1A;color:${t.color};"><i class="${t.icon}"></i></span></div></div>`).join('');
        document.getElementById('followUpBody').innerHTML = items.length
            ? items.map((f) => {
                const badge = f.alert === 'overdue' ? `<span class="badge bg-danger">Overdue ${esc(f.overdue)}</span>` : `<span class="badge bg-warning text-dark">Due Today</span>`;
                const view = f.url ? `<a href="${esc(f.url)}" class="btn btn-sm btn-light">View</a>` : '';
                return `<tr><td>${badge}</td><td class="fw-semibold">${esc(f.lead)}</td><td>${esc(f.customer)}</td><td>${esc(f.staff)}</td><td>${esc(f.type)}</td><td>${esc(f.due_at)}</td><td>${esc(f.status)}</td><td class="text-end">${view}</td></tr>`;
            }).join('')
            : `<tr><td colspan="8" class="text-center text-muted py-3">No follow-ups due today or overdue</td></tr>`;
    }

    function renderSection(key, payload) {
        document.getElementById(`${key}TimelineLabel`).textContent = payload.timeline_label || 'Timeline';
        document.getElementById(`${key}DistributionLabel`).textContent = payload.distribution_label || 'Distribution';
        document.getElementById(`${key}SegmentsLabel`).textContent = payload.segments_label || 'Segments';
        document.getElementById(`${key}ValueLabel`).textContent = payload.value_label || 'Trend';
        document.getElementById(`${key}Insights`).innerHTML = (payload.cards || []).map((card) => `<div class="col-md-4"><div class="insight-pill"><div class="insight-label">${esc(card.label)}</div><div class="insight-value">${card.type === 'number' ? num(card.value) : esc(card.value)}</div></div></div>`).join('');
        line(`${key}Timeline`, payload.charts.timeline || {});
        donut(`${key}Distribution`, payload.charts.distribution || {});
        bar(`${key}Segments`, payload.charts.segments || {});
        line(`${key}Value`, payload.charts.value || {}, true);
    }

    function renderDashboard(payload) {
        renderHero(payload);
        renderSummary(payload.summary_cards || []);
        renderCaseStatus(payload.case_status || []);
        renderOverdueCases(payload.overdue_cases || {});
        renderFollowUpAlerts(payload.followup_alerts || {});
        Object.keys(config.sections || {}).forEach((key) => renderSection(key, payload.sections[key] || {}));
    }

    function buildParams() {
        const params = new URLSearchParams(new FormData(form));
        document.querySelectorAll('.section-source-filter').forEach((el) => params.set(`section_filters[${el.dataset.section}][source]`, el.value));
        document.querySelectorAll('.section-date-filter').forEach((el) => params.set(`section_filters[${el.dataset.section}][preset]`, el.value));
        return params;
    }

    async function refresh() {
        showLoading(true);
        const params = buildParams();
        const response = await fetch(`${config.endpoint}?${params.toString()}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const payload = await response.json();
        renderDashboard(payload.data);
        window.history.replaceState({}, '', `${window.location.pathname}?${params.toString()}`);
        showLoading(false);
    }

    // The main date range drives every section; a section can still be changed on its own afterwards.
    const globalPreset = document.getElementById('globalDatePreset');
    const syncSectionPresets = () => document.querySelectorAll('.section-date-filter').forEach((el) => { el.value = globalPreset.value; });
    globalPreset.addEventListener('change', syncSectionPresets);
    form.querySelectorAll('[name="date_from"], [name="date_to"]').forEach((el) => el.addEventListener('change', () => { globalPreset.value = 'custom'; syncSectionPresets(); }));

    form.addEventListener('submit', (event) => { event.preventDefault(); refresh().catch(() => showLoading(false)); });
    document.getElementById('resetCrmDashboardFilters').addEventListener('click', () => { form.reset(); document.querySelectorAll('.section-source-filter').forEach((el) => el.value = ''); document.querySelectorAll('.section-date-filter').forEach((el) => el.value = form.querySelector('[name="date_preset"]').value || 'last_30_days'); refresh().catch(() => showLoading(false)); });
    document.querySelectorAll('.section-source-filter, .section-date-filter').forEach((el) => el.addEventListener('change', () => refresh().catch(() => showLoading(false))));
    renderDashboard(config.initialData || {});

    // ---- Daily / weekly / monthly reports ----
    if (!document.getElementById('periodReportPanel')) return;
    let reportPeriod = 'daily';
    const reportUrl = (format) => `${config.reportEndpoint}?${new URLSearchParams({ period: reportPeriod, date: document.getElementById('reportDate').value, format })}`;
    const syncReportLinks = () => {
        document.getElementById('reportPdfBtn').href = reportUrl('pdf');
        document.getElementById('reportCsvBtn').href = reportUrl('csv');
    };

    function renderReport(r) {
        const fmtVal = (v) => Number.isInteger(Number(v)) ? num(v) : Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const change = (c) => `<span class="metric-trend ${c > 0 ? 'up' : (c < 0 ? 'down' : 'neutral')}">${c > 0 ? '+' : ''}${esc(c)}%</span>`;
        const activity = (r.activity || []).map((a) => `<tr><td>${esc(a.label)}</td><td class="text-end fw-semibold">${fmtVal(a.current)}</td><td class="text-end text-muted">${fmtVal(a.previous)}</td><td class="text-end">${change(a.change)}</td></tr>`).join('');
        const snapshot = (r.snapshot || []).map((s) => `<div class="col-6 col-md-4 col-xl-2"><div class="insight-pill"><div class="insight-label">${esc(s.label)}</div><div class="insight-value">${num(s.value)}</div></div></div>`).join('');
        document.getElementById('reportOutput').innerHTML = `
            <div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><div class="fw-semibold">${esc(r.title)}</div><div class="small text-muted">${esc(r.from)} to ${esc(r.to)} · Generated ${esc(r.generated_at)}</div></div>
            <div class="table-responsive mb-3"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Activity</th><th class="text-end">This period</th><th class="text-end">${esc(r.compare_label)}</th><th class="text-end">Change</th></tr></thead><tbody>${activity}</tbody></table></div>
            <div class="small text-muted text-uppercase mb-2">Open work right now</div>
            <div class="row g-2">${snapshot}</div>`;
    }

    async function generateReport() {
        showLoading(true);
        try {
            const response = await fetch(reportUrl('json'), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            renderReport(await response.json());
        } catch (e) {
            document.getElementById('reportOutput').innerHTML = `<div class="alert alert-danger py-2 mb-0">Could not generate the report (${esc(e.message)}).</div>`;
        } finally {
            showLoading(false);
        }
    }

    document.querySelectorAll('#reportPeriodGroup [data-period]').forEach((btn) => btn.addEventListener('click', () => {
        document.querySelectorAll('#reportPeriodGroup [data-period]').forEach((b) => b.classList.toggle('active', b === btn));
        reportPeriod = btn.dataset.period;
        syncReportLinks();
        generateReport();
    }));
    document.getElementById('reportDate').addEventListener('change', () => { syncReportLinks(); generateReport(); });
    document.getElementById('reportGenerateBtn').addEventListener('click', generateReport);
    syncReportLinks();
    generateReport();
})();
</script>
@endsection
