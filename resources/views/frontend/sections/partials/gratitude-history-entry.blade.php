@php
    $selected = isset($selectedEntryId) && $selectedEntryId === $item['id'];
@endphp
<li
    id="gratitude-entry-{{ $item['id'] }}"
    class="yk-gratitude-history__card yk-gratitude-entry__card @if ($selected) is-selected @endif"
>
    <header class="yk-gratitude-entry__header">
        <h3 class="yk-gratitude-entry__date">
            <time datetime="{{ $item['datetime'] }}">{{ $item['when'] }}</time>
            @if ($item['feelings'] !== [])
                <span class="yk-gratitude-entry__feelings" aria-label="How you felt">
                    @foreach ($item['feelings'] as $feeling)
                        <span title="{{ $feeling['label'] }}" aria-label="{{ $feeling['label'] }}">{{ $feeling['emoji'] }}</span>
                    @endforeach
                </span>
            @endif
        </h3>
        <div class="yk-gratitude-entry__actions">
            <a class="yk-gratitude-entry__edit" href="{{ route('tools.psychology.gratitude.edit', $item['id']) }}">Edit</a>
            <button
                class="yk-gratitude-entry__delete"
                type="button"
                data-gratitude-delete-open
                data-delete-action="{{ route('tools.psychology.gratitude.destroy', $item['id']) }}"
                aria-haspopup="dialog"
                aria-controls="gratitude-delete-dialog"
            >Delete</button>
        </div>
    </header>

    <div class="yk-gratitude-entry__notes">
        @foreach ($item['cards'] as $card)
            @php
                $noteTone = [
                    'something-good-today' => 'sun',
                    'someone-i-appreciate' => 'people',
                    'something-about-myself' => 'self',
                ][$card['key']] ?? 'sun';
            @endphp
            <article class="yk-gratitude-entry__note yk-gratitude-entry__note--{{ $noteTone }}">
                <p class="yk-gratitude-entry__prompt">{{ $card['prompt'] }}</p>
                <p class="yk-gratitude-entry__answer">{{ $card['answer'] }}</p>
            </article>
        @endforeach
    </div>
</li>
