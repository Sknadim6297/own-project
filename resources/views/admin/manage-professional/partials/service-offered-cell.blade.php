@php
    $offered = $serviceOffered ?? null;
@endphp
@if(is_array($offered))
    <h6 class="fw-semibold mb-1 {{ ($offered['mapping_required'] ?? false) ? 'text-warning' : 'text-dark' }}">
        {{ $offered['primary'] ?? '—' }}
    </h6>
    @foreach($offered['lines'] ?? [] as $line)
        <small class="text-muted d-block">{{ $line }}</small>
    @endforeach
@else
    <span class="text-muted">—</span>
@endif