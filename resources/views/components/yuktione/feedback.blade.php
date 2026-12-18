<div data-yuktione-feedback class="yk-feedback">
    <div class="yk-toast-region" data-yuktione-toast-region aria-label="Notifications"></div>
    <div data-yuktione-flashes hidden>
        @if (session()->has('password_reset_requested'))
            <span data-yuktione-flash="info" data-yuktione-flash-title="Password reset requested">{{ session('password_reset_requested') }}</span>
        @endif
        @if (session()->has('status') && ! session()->has('success'))
            <span data-yuktione-flash="success" data-yuktione-flash-title="{{ request()->routeIs('tools.pfm.money-planner.results') && session('status') === 'Calculation already saved.' ? 'Already saved' : (request()->routeIs('tools.pfm.money-planner.results') ? 'Calculation saved' : 'Success') }}">{{ session('status') }}</span>
        @endif
        @if (session()->has('message') && ! session()->has('info') && ! session()->has('success') && ! session()->has('error') && ! session()->has('warning'))
            <span data-yuktione-flash="info" data-yuktione-flash-title="Please note">{{ session('message') }}</span>
        @endif
        @foreach (['success', 'error', 'warning', 'info'] as $type)
            @if (session()->has($type))
                <span data-yuktione-flash="{{ $type }}">{{ session($type) }}</span>
            @endif
        @endforeach
    </div>
</div>
