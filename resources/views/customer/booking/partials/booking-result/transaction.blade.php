@if ($c['transaction'])
    <details class="ykb-tx">
        <summary>Transaction Details <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
        <dl>
            @foreach ($c['transaction'] as $label => $value)
                <div><dt>{{ $label }}</dt><dd @class(['ykb-tx-code' => str_ends_with($label, 'reference')])>{{ $value }}</dd></div>
            @endforeach
        </dl>
    </details>
@endif
