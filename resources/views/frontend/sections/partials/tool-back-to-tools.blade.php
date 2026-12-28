@php
    $label = $label ?? 'Back to Tools';
    $class = trim(($class ?? '').' yk-tool-back');
@endphp
<a class="{{ $class }}" href="{{ $toolsCatalogBackUrl ?? \App\Support\Tools\ToolsCatalogReturn::backHref(request()) }}">
    <span aria-hidden="true">←</span> {{ $label }}
</a>
