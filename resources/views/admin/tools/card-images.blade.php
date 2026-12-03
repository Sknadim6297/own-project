@extends('admin.layouts.layout')

@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-2">Tool Card Images</h1>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('admin.tools.index') }}">All Tools</a></li>
                        <li class="breadcrumb-item active">File Manager</li>
                    </ol>
                </nav>
            </div>
            @if ($returnToolId)
                <a class="btn btn-outline-primary" href="{{ route('admin.tools.edit', $returnToolId) }}">Back to tool edit</a>
            @endif
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="card custom-card mb-3">
            <div class="card-body">
                <p class="text-muted mb-3">Upload images for tool cards. After uploading, return to the tool edit form to select the new file.</p>
                <form method="post" action="{{ route('admin.tools.card-images.store') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
                    @csrf
                    @if ($returnToolId)
                        <input type="hidden" name="tool" value="{{ $returnToolId }}">
                    @endif
                    <div class="col-md-6">
                        <label class="form-label" for="image">Upload image</label>
                        <input id="image" class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" required>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary" type="submit">Upload</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card custom-card">
            <div class="card-header">
                <div class="card-title">Uploaded images</div>
            </div>
            <div class="card-body">
                @if ($images->isEmpty())
                    <p class="text-muted mb-0">No uploaded tool card images yet.</p>
                @else
                    <div class="row g-3">
                        @foreach ($images as $image)
                            <div class="col-6 col-md-3 col-xl-2">
                                <div class="border rounded p-2 h-100 text-center @if (request('selected') === $image['value']) border-primary @endif">
                                    <img src="{{ $image['url'] }}" alt="" class="img-fluid mb-2" style="max-height: 96px;">
                                    <div class="small text-truncate" title="{{ $image['filename'] }}">{{ $image['label'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
