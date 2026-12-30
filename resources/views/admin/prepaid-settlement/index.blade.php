@extends('admin.layout.layout')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0">Prepaid plan settlement reviews</h1>
        <p class="text-muted small mb-0">Manual review only — no automatic refunds or wallet credits.</p>
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-striped mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Purchase</th>
                        <th>Booking</th>
                        <th>Context</th>
                        <th>Status</th>
                        <th>Reason</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reviews as $review)
                        <tr>
                            <td>{{ $review->id }}</td>
                            <td>#{{ $review->session_plan_purchase_id }}</td>
                            <td>#{{ $review->booking_id }}</td>
                            <td>{{ $review->context }}</td>
                            <td>{{ $review->status }}</td>
                            <td>{{ Str::limit($review->reason, 80) }}</td>
                            <td>{{ $review->created_at }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No settlement reviews yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($reviews->hasPages())
            <div class="card-footer">{{ $reviews->links() }}</div>
        @endif
    </div>
</div>
@endsection