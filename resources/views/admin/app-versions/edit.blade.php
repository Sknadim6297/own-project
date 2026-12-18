@extends('admin.layouts.layout')

@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb">
            <h1 class="page-title fw-medium fs-18 mb-2">App Version Management</h1>
            <p class="text-muted mb-0">
                Control Android and iOS update notifications for the YuktiOne mobile app.
                Notifications are off by default. Mandatory updates are never enabled unless you choose that policy and provide a trusted HTTPS store or download URL.
            </p>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="post" action="{{ route('admin.app-versions.update') }}">
            @csrf
            @method('PUT')

            <div class="row g-3">
                @foreach (['android' => $android, 'ios' => $ios] as $platform => $row)
                    @php
                        $label = $platform === 'android' ? 'Android' : 'iOS';
                        $prefix = "platforms[{$platform}]";
                        $old = fn ($key, $default = null) => old("platforms.{$platform}.{$key}", $row->{$key} ?? $default);
                    @endphp
                    <div class="col-12 col-xl-6">
                        <div class="card custom-card h-100">
                            <div class="card-header">
                                <div class="card-title mb-0">{{ $label }}</div>
                            </div>
                            <div class="card-body">
                                <div class="form-check form-switch mb-3">
                                    <input type="hidden" name="{{ $prefix }}[notification_enabled]" value="0">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        role="switch"
                                        id="notify-{{ $platform }}"
                                        name="{{ $prefix }}[notification_enabled]"
                                        value="1"
                                        @checked((string) $old('notification_enabled', false) === '1' || $old('notification_enabled', false) === true || $old('notification_enabled', false) === 1)
                                    >
                                    <label class="form-check-label" for="notify-{{ $platform }}">Update notification enabled</label>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Latest version</label>
                                        <input class="form-control" type="text" name="{{ $prefix }}[latest_version]" value="{{ $old('latest_version') }}" required placeholder="1.0.0">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Latest build {{ $platform === 'android' ? '(versionCode)' : '(buildNumber)' }}</label>
                                        <input class="form-control" type="number" min="1" name="{{ $prefix }}[latest_build]" value="{{ $old('latest_build') }}" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Minimum supported version</label>
                                        <input class="form-control" type="text" name="{{ $prefix }}[minimum_version]" value="{{ $old('minimum_version') }}" required placeholder="1.0.0">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Minimum supported build</label>
                                        <input class="form-control" type="number" min="1" name="{{ $prefix }}[minimum_build]" value="{{ $old('minimum_build') }}" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Update title</label>
                                        <input class="form-control" type="text" name="{{ $prefix }}[update_title]" value="{{ $old('update_title') }}" maxlength="120" placeholder="Update Available">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Update message</label>
                                        <textarea class="form-control" name="{{ $prefix }}[update_message]" rows="3" maxlength="2000">{{ $old('update_message') }}</textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Release notes</label>
                                        <textarea class="form-control" name="{{ $prefix }}[release_notes]" rows="3" maxlength="5000">{{ $old('release_notes') }}</textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Official update URL (HTTPS)</label>
                                        <input class="form-control" type="url" name="{{ $prefix }}[store_url]" value="{{ $old('store_url') }}" placeholder="https://play.google.com/... or https://apps.apple.com/...">
                                        <div class="form-text">
                                            Play Store, App Store, or official YuktiOne HTTPS download page only. The app never silently downloads APKs.
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Update policy</label>
                                        <select class="form-select" name="{{ $prefix }}[update_policy]" required>
                                            <option value="optional" @selected($old('update_policy') === 'optional')>Optional (soft prompt; force only below minimum)</option>
                                            <option value="mandatory" @selected($old('update_policy') === 'mandatory')>Mandatory (force whenever behind latest)</option>
                                        </select>
                                        <div class="form-text">Keep “Optional” unless you intentionally require every outdated install to update.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-3">
                <button class="btn btn-primary" type="submit">Save app version settings</button>
            </div>
        </form>
    </div>
</div>
@endsection
