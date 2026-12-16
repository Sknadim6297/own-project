<div @include('frontend.refer-and-earn.partials.share-data')>
    <dialog class="re-modal" id="refer-earn-sharing" aria-labelledby="refer-earn-sharing-title">
        <div class="re-mbox">
            <button type="button" class="re-x" data-close-dialog aria-label="Close" autofocus>×</button>
            @include('frontend.refer-and-earn.partials.sharing', ['inSharingDialog' => true])
        </div>
    </dialog>
    @include('frontend.refer-and-earn.partials.modals')
</div>
