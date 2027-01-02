@extends('admin.layouts.layout')
@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-2">Expert mapping reviews</h1>
                <p class="text-muted mb-0">Unresolved or conflicting professional category relationships.</p>
            </div>
            <a href="{{ route('admin.expert-categories.index') }}" class="btn btn-sm btn-outline-secondary">Back to categories</a>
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
                    <table class="table mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Pro ID</th>
                                <th>Specialization</th>
                                <th>Linked service</th>
                                <th>Proposed</th>
                                <th>Status / conflict</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($reviews as $review)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.manage-professional.show', $review->professional_id) }}">#{{ $review->professional_id }}</a>
                                        <div class="small text-muted">{{ $review->professional->name ?? '' }}</div>
                                    </td>
                                    <td>{{ $review->existing_specialization ?: '—' }}</td>
                                    <td>{{ $review->existingService->name ?? ('#'.$review->existing_service_id ?: '—') }}</td>
                                    <td>
                                        {{ $review->proposedCategory->name ?? '—' }}
                                        @if($review->proposedService)
                                            <div class="small text-muted">{{ $review->proposedService->name }}</div>
                                        @endif
                                        @if($review->evidence)
                                            <div class="small text-muted">{{ $review->evidence }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge bg-{{ $review->status === 'pending' ? 'warning' : ($review->status === 'resolved' ? 'success' : 'secondary') }}-transparent">{{ $review->status }}</span>
                                        @if($review->conflict_reason)
                                            <div class="small text-danger mt-1">{{ $review->conflict_reason }}</div>
                                        @endif
                                    </td>
                                    <td style="min-width: 16rem;">
                                        @if(in_array($review->status, ['pending', 'skipped'], true))
                                            <a class="btn btn-sm btn-primary-light mb-1" href="{{ route('admin.manage-professional.show', $review->professional_id) }}#catalogue-assignment">Assign catalogue</a>
                                            @if($review->status === 'pending')
                                            <form method="post" action="{{ route('admin.expert-categories.reviews.resolve', $review) }}" class="d-flex flex-column gap-1">
                                                @csrf
                                                <select name="action" class="form-select form-select-sm" required>
                                                    <option value="apply_proposed">Apply proposed</option>
                                                    <option value="keep_existing">Keep existing</option>
                                                    <option value="skip">Skip</option>
                                                </select>
                                                <input type="text" name="admin_notes" class="form-control form-control-sm" placeholder="Notes (optional)">
                                                <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                            </form>
                                            @endif
                                        @else
                                            <span class="text-muted small">{{ $review->admin_notes }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No mapping reviews.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($reviews->hasPages())
                <div class="card-footer">{{ $reviews->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
