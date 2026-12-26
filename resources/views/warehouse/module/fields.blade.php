{{-- $fields: name => [label, type, options, value, required, hint, col, attrs] --}}
<div class="row g-3">
@foreach ($fields as $name => $f)
    @php $type = $f['type'] ?? 'text'; $key = str_replace(['[', ']'], ['.', ''], $name); $val = old($key, $f['value'] ?? null); $val = $val instanceof \DateTimeInterface ? $val->format('Y-m-d') : $val; $req = ! empty($f['required']); @endphp
    @if ($type === 'hidden')
        <input type="hidden" name="{{ $name }}" value="{{ $f['value'] ?? '' }}">
        @continue
    @endif
    <div class="{{ $f['col'] ?? 'col-md-6' }}">
        @if ($type === 'checkbox')
            <div class="form-check mt-2"><input type="hidden" name="{{ $name }}" value="0"><input type="checkbox" class="form-check-input" id="f_{{ $name }}" name="{{ $name }}" value="1" @checked($val)><label class="form-check-label" for="f_{{ $name }}">{{ $f['label'] }}</label></div>
        @else
            <label class="form-label" for="f_{{ $name }}">{{ $f['label'] }} @if ($req)<span class="text-danger">*</span>@endif</label>
            @if ($type === 'select')
                <select id="f_{{ $name }}" name="{{ $name }}" class="form-select {{ count($f['options']) > 12 ? 'searchable' : '' }}" @required($req)>
                    <option value="">Select…</option>
                    @foreach ($f['options'] as $k => $label)<option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $label }}</option>@endforeach
                </select>
            @elseif ($type === 'textarea')
                <textarea id="f_{{ $name }}" name="{{ $name }}" rows="{{ $f['rows'] ?? 2 }}" class="form-control" maxlength="{{ $f['max'] ?? 1000 }}" @required($req)>{{ $val }}</textarea>
            @elseif ($type === 'file')
                <input id="f_{{ $name }}" type="file" name="{{ $name }}{{ ! empty($f['multiple']) ? '[]' : '' }}" class="form-control" accept="{{ $f['accept'] ?? '.pdf,.jpg,.jpeg,.png' }}" @required($req) @if (! empty($f['multiple'])) multiple @endif>
            @else
                <input id="f_{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $val }}" class="form-control" @required($req) @isset($f['min']) min="{{ $f['min'] }}" @endisset @isset($f['max']) max="{{ $f['max'] }}" @endisset @if ($type === 'text') maxlength="{{ $f['maxlength'] ?? 255 }}" @endif>
            @endif
        @endif
        @isset($f['hint'])<div class="form-text">{{ $f['hint'] }}</div>@endisset
        @error($key)<div class="text-danger small">{{ $message }}</div>@enderror
    </div>
@endforeach
</div>
