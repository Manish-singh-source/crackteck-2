@extends('crm.layouts.master')

@section('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<style>#staff-map { height: 560px; border-radius: 6px; } .staff-row { cursor: pointer; } .staff-row.active { background: #eef4ff; }</style>
@endsection

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Field Staff Live Location</h4>
            <p class="text-muted mb-0 fs-13">Positions sent by the engineer / delivery app. “Live” = updated in the last {{ $liveMinutes }} minutes. Refreshes every 30 seconds.</p>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <select id="role" class="form-select form-select-sm"><option value="">All field staff</option>@foreach ($roles as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            <small class="text-muted text-nowrap" id="updated"></small>
        </div>
    </div>

    <div class="row g-2 mb-3" id="tiles"></div>

    <div class="row">
        <div class="col-lg-8"><div class="card"><div class="card-body p-2"><div id="staff-map"></div></div></div></div>
        <div class="col-lg-4">
            <div class="card"><div class="card-body">
                <h6 class="fw-semibold">Staff</h6>
                <div class="table-responsive" style="max-height:330px"><table class="table table-sm align-middle mb-0"><tbody id="staff-list"><tr><td class="text-muted">Loading…</td></tr></tbody></table></div>
            </div></div>
            <div class="card"><div class="card-body">
                <h6 class="fw-semibold">Route for the day</h6>
                <div class="d-flex gap-2"><input type="date" id="trail-date" class="form-control form-control-sm" value="{{ today()->toDateString() }}"><button id="clear-trail" class="btn btn-sm btn-light">Clear</button></div>
                <small class="text-muted d-block mt-1" id="trail-info">Click a staff member to draw their route.</small>
            </div></div>
        </div>
    </div>
</div></div>
@endsection

@section('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
(function () {
    const dataUrl = @json(route('staff-tracking.data'));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const map = L.map('staff-map').setView([19.076, 72.8777], 11);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(map);
    const markers = L.layerGroup().addTo(map); let trail = null, selected = null, fitted = false;

    async function load() {
        const q = new URLSearchParams({role: document.getElementById('role').value});
        if (selected) { q.set('staff_id', selected); q.set('date', document.getElementById('trail-date').value); }
        const d = await (await fetch(dataUrl + '?' + q, {headers: {Accept: 'application/json'}})).json();
        document.getElementById('updated').textContent = 'Updated ' + d.updated_at;
        const s = d.summary;
        document.getElementById('tiles').innerHTML = [['Field staff', s.field_staff, 'primary'], ['Live now', s.live, 'success'], ['Offline (last seen < 7 days)', s.offline, 'warning'], ['Never shared location', s.never, 'secondary']]
            .map(([l, v, c]) => '<div class="col"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">' + l + '</div><div class="fs-4 fw-semibold text-' + c + '">' + v + '</div></div></div></div>').join('');

        markers.clearLayers();
        const list = document.getElementById('staff-list');
        list.innerHTML = d.staff.length ? '' : '<tr><td class="text-muted">No location received yet. The app sends it with POST /api/v1/staff-location.</td></tr>';
        d.staff.forEach(p => {
            const color = p.live ? '#1c8c4c' : '#999';
            const m = L.circleMarker([p.lat, p.lng], {radius: 9, color: color, fillColor: color, fillOpacity: .8}).addTo(markers)
                .bindPopup('<strong>' + esc(p.name) + '</strong> (' + esc(p.role) + ')<br>' + esc(p.phone) + '<br>' + esc(p.recorded_at) + (p.battery != null ? '<br>Battery ' + p.battery + '%' : '') + '<br>Open jobs: ' + p.open_jobs);
            const tr = document.createElement('tr');
            tr.className = 'staff-row' + (selected == p.staff_id ? ' active' : '');
            tr.innerHTML = '<td><span class="badge bg-' + (p.live ? 'success' : 'secondary') + '">' + (p.live ? 'Live' : 'Offline') + '</span></td><td>' + esc(p.name) + '<small class="d-block text-muted">' + esc(p.role) + ' · ' + p.open_jobs + ' open job(s)</small></td><td class="small text-end">' + (p.minutes_ago < 1 ? 'now' : p.minutes_ago < 120 ? p.minutes_ago + ' min ago' : esc(p.recorded_at)) + '</td>';
            tr.onclick = () => { selected = p.staff_id; map.setView([p.lat, p.lng], 14); m.openPopup(); load(); };
            list.appendChild(tr);
        });
        if (!fitted && d.staff.length) { map.fitBounds(d.staff.map(p => [p.lat, p.lng]), {padding: [40, 40], maxZoom: 14}); fitted = true; }

        if (trail) { map.removeLayer(trail); trail = null; }
        if (selected) {
            const pts = d.trail.map(t => [t.lat, t.lng]);
            document.getElementById('trail-info').textContent = pts.length ? pts.length + ' point(s), ' + d.trail[0].at + ' – ' + d.trail[d.trail.length - 1].at : 'No points on this day.';
            if (pts.length) trail = L.polyline(pts, {color: '#2563eb', weight: 4}).addTo(map);
        }
    }
    document.getElementById('role').onchange = () => { fitted = false; load(); };
    document.getElementById('trail-date').onchange = load;
    document.getElementById('clear-trail').onclick = () => { selected = null; document.getElementById('trail-info').textContent = 'Click a staff member to draw their route.'; load(); };
    load(); setInterval(load, 30000);
})();
</script>
@endsection
