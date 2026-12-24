@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3">
        <h4 class="fs-18 fw-semibold m-0">Barcode Scan</h4>
        <p class="text-muted mb-0 fs-13">Scan with a USB / Bluetooth scanner (it types into the box and presses Enter) or with the camera. Finds product units by serial, products by SKU or model, AMC devices and warranties.</p>
    </div>

    <div class="row">
        <div class="col-lg-5">
            <div class="card"><div class="card-body">
                <form id="scan-form" class="d-flex gap-2 mb-3">
                    <input id="scan-code" class="form-control form-control-lg" placeholder="Scan or type a code" autocomplete="off" autofocus>
                    <button class="btn btn-primary">Find</button>
                </form>
                <button id="cam-btn" type="button" class="btn btn-outline-secondary w-100"><i class="mdi mdi-camera"></i> Scan with camera</button>
                <div id="cam-wrap" class="mt-3 d-none">
                    <video id="cam" class="w-100 rounded border" playsinline muted></video>
                    <small id="cam-msg" class="text-muted"></small>
                </div>
                <hr>
                <h6 class="small text-uppercase text-muted">Recent scans</h6>
                <ul id="history" class="list-unstyled small mb-0"></ul>
            </div></div>
        </div>
        <div class="col-lg-7"><div id="result"></div></div>
    </div>
</div></div>
@endsection

@section('scripts')
<script>
(function () {
    const input = document.getElementById('scan-code'), result = document.getElementById('result'), history = document.getElementById('history');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    async function lookup(code) {
        code = (code || '').trim();
        if (!code) return;
        result.innerHTML = '<div class="card"><div class="card-body text-muted">Looking up ' + esc(code) + '…</div></div>';
        const res = await fetch(@json(route('barcode.lookup')) + '?code=' + encodeURIComponent(code), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        const data = await res.json();
        const li = document.createElement('li');
        li.innerHTML = '<a href="#">' + esc(code) + '</a> <span class="text-' + (data.found ? 'success' : 'danger') + '">' + (data.found ? '✓' : '✗') + '</span>';
        li.querySelector('a').onclick = e => { e.preventDefault(); lookup(code); };
        history.prepend(li);
        if (!data.found) {
            result.innerHTML = '<div class="alert alert-warning">' + esc(data.message || 'Not found') + '</div>';
            return;
        }
        result.innerHTML = data.results.map(r => '<div class="card"><div class="card-body">'
            + '<span class="badge bg-primary-subtle text-primary mb-2">' + esc(r.type) + '</span>'
            + '<h5 class="mb-3">' + esc(r.title) + '</h5>'
            + '<table class="table table-sm mb-2">' + Object.entries(r.lines).map(([k, v]) => '<tr><th class="text-muted fw-normal" style="width:35%">' + esc(k) + '</th><td>' + esc(v) + '</td></tr>').join('') + '</table>'
            + Object.entries(r.links || {}).map(([k, v]) => '<a class="btn btn-sm btn-outline-primary me-1" href="' + esc(v) + '">Open ' + esc(k) + '</a>').join('')
            + '</div></div>').join('');
    }
    window.barcodeLookup = lookup;

    document.getElementById('scan-form').addEventListener('submit', e => { e.preventDefault(); lookup(input.value); input.select(); });

    // Camera scanning with the browser's built-in BarcodeDetector (Chrome / Edge / Android).
    let stream = null, timer = null;
    document.getElementById('cam-btn').addEventListener('click', async () => {
        const wrap = document.getElementById('cam-wrap'), msg = document.getElementById('cam-msg'), video = document.getElementById('cam');
        if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; clearInterval(timer); wrap.classList.add('d-none'); return; }
        if (!('BarcodeDetector' in window)) { wrap.classList.remove('d-none'); msg.textContent = 'This browser cannot read barcodes from the camera. Use a scanner or type the code.'; return; }
        try {
            stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}});
        } catch (e) { wrap.classList.remove('d-none'); msg.textContent = 'Camera not available: ' + e.message; return; }
        wrap.classList.remove('d-none'); video.srcObject = stream; await video.play();
        const detector = new BarcodeDetector({formats: ['code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'qr_code']});
        msg.textContent = 'Point the camera at a barcode…';
        let last = '';
        timer = setInterval(async () => {
            const codes = await detector.detect(video).catch(() => []);
            if (codes.length && codes[0].rawValue !== last) { last = codes[0].rawValue; input.value = last; lookup(last); }
        }, 400);
    });

    const q = new URLSearchParams(location.search).get('code');
    if (q) { input.value = q; lookup(q); }
})();
</script>
@endsection
