@extends('admin.layouts.layout')
@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb">
            <h1 class="page-title fw-medium fs-18 mb-2">Edit: {{ $category->name }}</h1>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="card custom-card mb-3">
            <div class="card-body">
                <form method="post" action="{{ route('admin.expert-categories.update', $category) }}">
                    @csrf
                    @method('PUT')
                    @include('admin.expert-categories._form', ['category' => $category])

                    <hr class="my-4">
                    <h2 class="fs-16 fw-semibold mb-2">Bookable consultation services</h2>
                    <p class="text-muted small">Only bookable services (not homepage/tools hubs) can be linked. Tarot remains a sub-service under Astrologers.</p>
                    <div class="row g-2">
                        @foreach($unassigned as $service)
                            <div class="col-md-6 col-lg-4">
                                <label class="form-check border rounded p-2 h-100">
                                    <input
                                        type="checkbox"
                                        class="form-check-input"
                                        name="service_ids[]"
                                        value="{{ $service->id }}"
                                        @checked((int) $service->expert_category_id === (int) $category->id)
                                    >
                                    <span class="form-check-label ms-1">
                                        {{ $service->name }}
                                        @if($service->status !== 'active')
                                            <span class="badge bg-secondary-transparent">{{ $service->status }}</span>
                                        @endif
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Save</button>
                        <a href="{{ route('admin.expert-categories.index') }}" class="btn btn-outline-secondary">Back</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
