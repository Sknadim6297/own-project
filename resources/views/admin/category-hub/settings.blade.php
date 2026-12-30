@extends('admin.layouts.layout')

@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb">
            <h1 class="page-title fw-medium fs-18 mb-2">All Categories — WhatsApp</h1>
            <p class="text-muted mb-0">Number and pre-filled message for the “Chat on WhatsApp” button on each category card.</p>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card custom-card">
            <div class="card-body">
                <form method="post" action="{{ route('admin.category-hub.settings.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="mb-4">
                        <label for="whatsapp_number" class="form-label">WhatsApp number</label>
                        <input
                            type="text"
                            class="form-control"
                            id="whatsapp_number"
                            name="whatsapp_number"
                            value="{{ old('whatsapp_number', $whatsappNumber) }}"
                            placeholder="+91 90641 88500"
                            required
                            autocomplete="tel"
                        >
                        <p class="form-text text-muted">Use country code. Saved as digits only for wa.me links.</p>
                    </div>

                    <div class="mb-4">
                        <label for="whatsapp_message" class="form-label">Pre-filled message</label>
                        <textarea
                            class="form-control"
                            id="whatsapp_message"
                            name="whatsapp_message"
                            rows="5"
                            required
                            maxlength="2000"
                        >{{ old('whatsapp_message', $whatsappMessage) }}</textarea>
                        <p class="form-text text-muted mb-0">Include <code>%s</code> where the category name should appear (for example Mental Wellness).</p>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Save settings</button>
                        <a href="{{ route('categories.index') }}" class="btn btn-outline-secondary" target="_blank" rel="noopener">Preview categories page</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection