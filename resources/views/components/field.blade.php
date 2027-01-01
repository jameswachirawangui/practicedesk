@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])
@php($key = str_replace(['[', ']'], ['.', ''], $name))
<div><label for="{{ $name }}">{{ $label }}</label>
@if ($slot->isNotEmpty())<select id="{{ $name }}" name="{{ $name }}" @error($key) aria-invalid="true" @enderror {{ $attributes }}>{{ $slot }}</select>
@else<input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if ($type !== 'password') value="{{ old($key, $value) }}" @endif @error($key) aria-invalid="true" aria-describedby="{{ $name }}-e" @enderror {{ $attributes }}>@endif
@if ($hint)<p class="hint">{{ $hint }}</p>@endif
@error($key)<p class="err" id="{{ $name }}-e">{{ $message }}</p>@enderror</div>
