@if ($items !== [])
    <div class="yk-gratitude-dialog" id="gratitude-delete-dialog" hidden data-gratitude-delete-dialog>
        <div class="yk-gratitude-dialog__backdrop" data-gratitude-delete-cancel></div>
        <div
            class="yk-gratitude-dialog__panel"
            role="dialog"
            aria-modal="true"
            aria-labelledby="gratitude-delete-title"
            aria-describedby="gratitude-delete-copy"
        >
            <h2 id="gratitude-delete-title">Delete this entry?</h2>
            <p id="gratitude-delete-copy">This permanently removes your private gratitude entry. This cannot be undone.</p>
            <div class="yk-gratitude-dialog__actions">
                <button class="yk-gratitude-dialog__cancel" type="button" data-gratitude-delete-cancel>Keep entry</button>
                <form method="post" action="{{ route('tools.psychology.gratitude.destroy', $items[0]['id']) }}">
                    @csrf
                    @method('DELETE')
                    <button class="yk-gratitude-dialog__confirm" type="submit" data-gratitude-delete-confirm>Delete entry</button>
                </form>
            </div>
        </div>
    </div>
    <script src="{{ asset('frontend/assets/js/yuktione-gratitude.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-gratitude.js')) }}" defer></script>
@endif
