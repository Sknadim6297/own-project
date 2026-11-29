@props([
    'text' => '',
    'words' => 2,
])

<span class="yk-heading-plain">{!! htmlspecialchars((string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') !!}</span><span aria-hidden="true">{!! \App\Support\BrandHeading::twoTone((string) $text, (int) $words) !!}</span>
