@extends('admin.layouts.layout')
@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-2">Expert Categories</h1>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="javascript:void(0);">Experts</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Categories</li>
                    </ol>
                </nav>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.expert-categories.reviews') }}" class="btn btn-sm btn-outline-warning">
                    Mapping reviews
                    @if(($pendingReviews ?? 0) > 0)
                        <span class="badge bg-warning text-dark">{{ $pendingReviews }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.expert-categories.create') }}" class="btn btn-sm btn-primary">Add category</a>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <div class="card custom-card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table text-nowrap mb-0">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Name</th>
                                <th>Slug</th>
                                <th>Services</th>
                                <th>Profiles</th>
                                <th>Status</th>
                                <th>Customer</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($categories as $category)
                                <tr>
                                    <td>{{ $category->display_order }}</td>
                                    <td class="fw-semibold">{{ $category->name }}</td>
                                    <td><code>{{ $category->slug }}</code></td>
                                    <td>{{ $category->services_count }}</td>
                                    <td>{{ $category->profiles_count }}</td>
                                    <td>
                                        @if($category->is_active)
                                            <span class="badge bg-success-transparent">Active</span>
                                        @else
                                            <span class="badge bg-secondary-transparent">Inactive</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($category->show_on_customer)
                                            <span class="badge bg-info-transparent">Visible</span>
                                        @else
                                            <span class="badge bg-light text-muted">Hidden</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('admin.expert-categories.edit', $category) }}" class="btn btn-sm btn-primary-light">Edit</a>
                                        <form action="{{ route('admin.expert-categories.destroy', $category) }}" method="post" class="d-inline" onsubmit="return confirm('Deactivate or delete this category?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger-light">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No expert categories yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
