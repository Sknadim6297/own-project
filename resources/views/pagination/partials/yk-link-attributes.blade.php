@php
    $attributes = $attributes ?? [];
@endphp
@foreach ($attributes as $name => $value)
@if ($value === true) {{ $name }}@else {{ $name }}="{{ $value }}"@endif
@endforeach