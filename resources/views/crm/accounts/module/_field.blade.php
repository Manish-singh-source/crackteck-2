{{-- $name, $x: label, type (text|number|date|select|textarea|file), value, options, required, max, hint --}}
@php($value = old($name, $x['value'] ?? ''))
@php($fid = ($prefix ?? 'f').'-'.$name)
<label class="form-label" for="{{ $fid }}">{{ $x['label'] }}@if ($x['required'] ?? false) <span class="text-danger">*</span>@endif</label>
@if ($x['type'] === 'select')
    <select name="{{ $name }}" id="{{ $fid }}" class="form-select" @required($x['required'] ?? false)>
        <option value="">Select</option>
        @foreach ($x['options'] as $k => $label)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $label }}</option>@endforeach
    </select>
@elseif ($x['type'] === 'textarea')
    <textarea name="{{ $name }}" id="{{ $fid }}" class="form-control" rows="2" maxlength="{{ $x['maxlength'] ?? 500 }}" @required($x['required'] ?? false)>{{ $value }}</textarea>
@elseif ($x['type'] === 'file')
    <input type="file" name="{{ $name }}" id="{{ $fid }}" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
@else
    <input type="{{ $x['type'] }}" name="{{ $name }}" id="{{ $fid }}" class="form-control" value="{{ $value }}" @required($x['required'] ?? false) @if ($x['type'] === 'number') step="0.01" min="0" @endif @isset($x['max']) max="{{ $x['max'] }}" @endisset>
@endif
@isset($x['hint'])<div class="form-text">{{ $x['hint'] }}</div>@endisset
@error($name)<div class="text-danger small">{{ $message }}</div>@enderror
