{{-- Round 5 row 61: diagnosis videos (and extra diagnosis photos) for one diagnosis record --}}
@php
    $dVideos = json_decode((string) $diagnosis->diagnosis_videos, true) ?: [];
    $dPhotos = json_decode((string) $diagnosis->diagnosis_photos, true) ?: [];
@endphp
<div class="mb-3">
    <h6 class="fw-semibold mb-2">Diagnosis videos &amp; photos</h6>
    @if ($dVideos)
        <div class="d-flex flex-wrap gap-2 mb-2">
            @foreach ($dVideos as $v)
                <video src="{{ \App\Support\ApiMediaUrl::make($v) }}" controls preload="metadata" class="rounded border" style="width:220px;max-height:160px;background:#000"></video>
            @endforeach
        </div>
    @endif
    @if ($dPhotos)
        <div class="d-flex flex-wrap gap-2 mb-2">
            @foreach ($dPhotos as $p)
                <a href="{{ \App\Support\ApiMediaUrl::make($p) }}" target="_blank"><img src="{{ \App\Support\ApiMediaUrl::make($p) }}" alt="Diagnosis photo" class="rounded border" style="width:80px;height:80px;object-fit:cover"></a>
            @endforeach
        </div>
    @endif
    @if (! $dVideos && ! $dPhotos)
        <p class="small text-muted mb-1">No diagnosis videos yet. Engineers can attach them from the app (diagnosis_videos[]) or here.</p>
    @endif
    @canroute('service-request.diagnosis-media')
        <form method="POST" action="{{ route('service-request.diagnosis-media', $diagnosis->id) }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-center">
            @csrf
            <input type="file" name="videos[]" accept="video/*" multiple class="form-control form-control-sm" style="max-width:240px" title="Videos (max 3, 35 MB each)">
            <input type="file" name="photos[]" accept="image/*" multiple class="form-control form-control-sm" style="max-width:240px" title="Photos">
            <button class="btn btn-sm btn-outline-primary"><i class="mdi mdi-upload"></i> Upload</button>
            <small class="text-muted">Video: MP4/MOV/WebM, up to 35 MB each.</small>
        </form>
    @endcanroute
</div>
