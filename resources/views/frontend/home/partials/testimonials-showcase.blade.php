{{-- Home testimonials showcase — driven by admin Testimonials Section (DB). --}}
@php
    use App\Support\BrandCopy;
    $voices = collect($testimonials ?? []);
@endphp

<section class="yk-voices" aria-labelledby="yk-voices-title">
    <div class="yk-voices__container">
        <header class="yk-voices__head">
            <div class="yk-voices__heading">
                <span class="yk-voices__rule" aria-hidden="true"></span>
                <h2 id="yk-voices-title"><x-yuktione.two-tone text="Testimonials" :words="1" /></h2>
                <span class="yk-voices__rule" aria-hidden="true"></span>
            </div>
            <p>Real stories from our growing community</p>
        </header>

        @if ($voices->isEmpty())
            <p class="yk-voices__empty">Client stories will appear here when published from the admin Testimonials Section.</p>
        @else
            <ul class="yk-voices__grid" aria-label="Client testimonials">
                @foreach ($voices as $voice)
                    @php
                        $name = $voice->displayName();
                        $role = $voice->displayRole();
                        $avatar = $voice->avatarUrl();
                        $quote = BrandCopy::publicText(trim((string) $voice->description));
                    @endphp
                    <li>
                        <figure class="yk-voice">
                            <svg class="yk-voice__mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
                                <path d="M17.4 8.5c-6.3 2.8-10 7.8-10 15.1 0 4.3 2.3 7.1 5.8 7.1 3.2 0 5.4-2.3 5.4-5.4 0-3-2.1-5.1-5-5.1-.5 0-.9.1-1.3.2.8-3.3 3.3-5.7 7-7.7l-1.9-4.2Zm16 0c-6.3 2.8-10 7.8-10 15.1 0 4.3 2.3 7.1 5.8 7.1 3.2 0 5.4-2.3 5.4-5.4 0-3-2.1-5.1-5-5.1-.5 0-.9.1-1.3.2.8-3.3 3.3-5.7 7-7.7l-1.9-4.2Z"/>
                            </svg>
                            <blockquote class="yk-voice__quote">
                                <p>&ldquo;{{ $quote }}&rdquo;</p>
                            </blockquote>
                            <figcaption class="yk-voice__who">
                                @if ($avatar)
                                    <img
                                        class="yk-voice__avatar"
                                        src="{{ $avatar }}"
                                        alt="{{ $name }}"
                                        width="68"
                                        height="68"
                                        loading="lazy"
                                        decoding="async"
                                    >
                                @else
                                    <span class="yk-voice__avatar yk-voice__avatar--fallback" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" focusable="false">
                                            <circle cx="12" cy="8" r="3.5"/>
                                            <path d="M5 20a7 7 0 0 1 14 0"/>
                                        </svg>
                                    </span>
                                @endif
                                <span class="yk-voice__id">
                                    <strong>{{ $name }}</strong>
                                    <span>{{ $role }}</span>
                                </span>
                                <span class="yk-voice__stars" role="img" aria-label="Rated 5 out of 5">
                                    @for ($i = 0; $i < 5; $i++)
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m12 2.8 2.75 5.7 6.25.9-4.5 4.4 1.05 6.2L12 17.100 6.45 20l1.05-6.2L3 9.400l6.25-.9L12 2.800Z"/></svg>
                                    @endfor
                                </span>
                            </figcaption>
                        </figure>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
