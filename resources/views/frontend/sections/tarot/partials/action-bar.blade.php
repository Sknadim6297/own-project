@php
    /** Journey HTML #bar — Save / Share / New reading / Talk to a tarot expert. */
    $saved = ! empty($savedReadingId);
    $expertUrl = $discovery['url'] ?? route('professionals', ['category' => 'astrology-tarot']);
    $shareText = $reading['share_text'] ?? '';
    $saveUrl = $saveUrl ?? route('tools.tarot.save');
    $newReadingUrl = $newReadingUrl ?? route('tools.tarot.start');
@endphp
<div
    class="yk-tarot__bar"
    data-tarot-action-bar
    data-tarot-share-text="{{ e($shareText) }}"
    data-tarot-saved="{{ $saved ? '1' : '0' }}"
    role="toolbar"
    aria-label="Reading actions"
>
    @if ($saved)
        <button type="button" class="yk-tarot__bar-p" data-tarot-cta="save" data-tarot-save-btn disabled>Saved</button>
    @else
        <form method="post" action="{{ $saveUrl }}" data-tarot-save-once data-tarot-bar-save class="yk-tarot__bar-form">
            @csrf
            <input type="hidden" name="user_note" value="" data-tarot-save-note>
            <button
                type="submit"
                class="yk-tarot__bar-p"
                data-tarot-cta="save"
                data-tarot-save-btn
                data-tarot-save-label="Save"
            >Save</button>
        </form>
    @endif
    <button type="button" data-tarot-cta="share" data-tarot-share-btn>Share</button>
    <form method="post" action="{{ $newReadingUrl }}" data-tarot-once class="yk-tarot__bar-form">
        @csrf
        <input type="hidden" name="restart" value="1">
        <button type="submit" data-tarot-cta="new">New reading</button>
    </form>
    <a href="{{ $expertUrl }}" data-tarot-cta="expert">Talk to a tarot expert</a>
</div>
<div class="yk-tarot__toast" id="tarot-toast" role="status" aria-live="polite" hidden></div>
