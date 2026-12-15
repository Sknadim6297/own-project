@extends('admin.layouts.layout')
@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb">
            <h1 class="page-title fw-medium fs-18 mb-2">Add Expert Category</h1>
        </div>

        <div class="card custom-card">
            <div class="card-body">
                <form method="post" action="{{ route('admin.expert-categories.store') }}">
                    @csrf
                    @include('admin.expert-categories._form', ['category' => null])
                    <div class="mt-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Create</button>
                        <a href="{{ route('admin.expert-categories.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
