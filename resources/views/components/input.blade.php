@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'help' => null, 'required' => false, 'rows' => 3, 'blank' => null])
@php($id = 'f-'.\Illuminate\Support\Str::slug($name).'-'.substr(md5($label.$name), 0, 4))
@php($key = trim(str_replace(['[', ']'], ['.', ''], $name), '.'))
@php($val = $type === 'password' ? null : old($key, $value))
<div class="mb-3">
    @if ($type === 'checkbox')
        <div class="form-check"><input class="form-check-input" type="checkbox" value="1" id="{{ $id }}" name="{{ $name }}" @checked($val) {{ $attributes }}><label class="form-check-label" for="{{ $id }}">{{ $label }}</label></div>
    @else
        <label class="form-label {{ $required ? 'req' : '' }}" for="{{ $id }}">{{ $label }}</label>
        @if ($options !== null)
            <select class="form-select @error($key) is-invalid @enderror" id="{{ $id }}" name="{{ $name }}" @required($required) {{ $attributes }}>
                @if ($blank !== null)<option value="">{{ $blank }}</option>@endif
                @foreach ($options as $k => $o)<option value="{{ $k }}" @selected((string) $k === (string) $val)>{{ $o }}</option>@endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea class="form-control @error($key) is-invalid @enderror" id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) {{ $attributes }}>{{ $val }}</textarea>
        @else
            <input class="form-control @error($key) is-invalid @enderror" type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" @if ($type !== 'file') value="{{ $val }}" @endif @required($required) {{ $attributes }}>
        @endif
    @endif
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
