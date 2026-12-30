@extends('admin.layouts.layout')
@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-2">Professional catalogue mapping</h1>
                <p class="text-muted mb-0">Map experts to the approved 9 {{ \App\Support\Catalogue\YuktiOneTaxonomy::categoriesLabel() }} and 45 {{ \App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel() }}.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('admin.expert-categories.reviews') }}" class="btn btn-sm btn-outline-warning">
                    Mapping reviews
                    @if(($openReviews ?? 0) > 0)
                        <span class="badge bg-warning ms-1">{{ $openReviews }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.expert-categories.index') }}" class="btn btn-sm btn-outline-secondary">Expert categories</a>
            </div>
        </div>

        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

        @php
            $shapeOk = $catalogueShape['ok'] ?? false;
        @endphp
        <div class="alert alert-{{ $shapeOk ? 'success' : 'warning' }}-transparent mb-3">
            Catalogue shape:
            <strong>{{ $catalogueShape['catalogue_categories'] ?? 0 }}</strong> categories,
            <strong>{{ $catalogueShape['catalogue_subcategories'] ?? 0 }}</strong> expected subs,
            <strong>{{ $catalogueShape['subs_in_db'] ?? 0 }}</strong> active subs in database
            @unless($shapeOk)
                — sync catalogue before relying on selectors.
            @endunless
        </div>

        <div class="row g-3 mb-4">
            @foreach([
                ['mapped', $counts['mapped'] ?? 0, 'success'],
                ['proposed', $counts['proposed'] ?? 0, 'primary'],
                ['manual_review', $counts['manual_review'] ?? 0, 'warning'],
                ['locked', $counts['locked'] ?? 0, 'info'],
            ] as [$label, $n, $tone])
                <div class="col-6 col-md-3">
                    <div class="card custom-card border-0 shadow-none bg-{{ $tone }}-transparent">
                        <div class="card-body py-3">
                            <div class="text-muted text-uppercase fs-11">{{ str_replace('_', ' ', $label) }}</div>
                            <div class="fs-20 fw-semibold">{{ $n }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-5">
                <div class="card custom-card">
                    <div class="card-header"><h6 class="mb-0">Mapped experts by category</h6></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Category</th>
                                        <th class="text-end">Mapped</th>
                                        <th class="text-end">Subs</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($categoryCounts as $row)
                                        <tr>
                                            <td>
                                                <a href="{{ route('admin.professional-catalogue-mapping.index', ['category' => $row['slug']]) }}">{{ $row['name'] }}</a>
                                            </td>
                                            <td class="text-end">{{ $row['mapped'] }}</td>
                                            <td class="text-end">{{ $row['subs_in_catalogue'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card custom-card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">Dry-run mapping preview</h6>
                        <span class="text-muted fs-12">Rule-based before / after (sample)</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th>Expert</th>
                                        <th>Before</th>
                                        <th>After</th>
                                        <th>Status</th>
                                        <th>Conf.</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($dryRunPreview as $row)
                                        <tr>
                                            <td>
                                                <a href="{{ route('admin.professional-catalogue-mapping.edit', $row['professional_id']) }}">{{ $row['name'] }}</a>
                                            </td>
                                            <td class="text-muted fs-12">{{ $row['before']['category_label'] ?? '—' }}</td>
                                            <td class="fs-12">{{ $row['after']['category_label'] ?? '—' }}</td>
                                            <td><span class="badge bg-light text-dark">{{ $row['status'] }}</span></td>
                                            <td class="fs-12">{{ $row['confidence'] ?? '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-3">No preview rows.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card custom-card">
            <div class="card-body">
                <form method="get" class="row g-2 align-items-end mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Search</label>
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Name, email, specialization">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All</option>
                            @foreach(['mapped','proposed','manual_review','locked'] as $st)
                                <option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ ucwords(str_replace('_', ' ', $st)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Category</label>
                        <select name="category" class="form-select">
                            <option value="">Any</option>
                            @foreach($hubs as $hub)
                                <option value="{{ $hub['slug'] }}" @selected(($filters['category'] ?? '') === $hub['slug'])>{{ $hub['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" type="submit">Filter</button>
                    </div>
                </form>

                <form method="post" action="{{ route('admin.professional-catalogue-mapping.bulk') }}" onsubmit="return confirm('Apply high-confidence mappings for selected experts?');">
                    @csrf
                    <div class="table-responsive">
                        <table class="table text-nowrap align-middle">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="chk-all"></th>
                                    <th>Expert</th>
                                    <th>Current category</th>
                                    <th>Proposed</th>
                                    <th>Status</th>
                                    <th>Reason</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($professionals as $row)
                                    @php
                                        $statusTone = match($row['status'] ?? '') {
                                            'mapped' => 'success',
                                            'proposed' => 'primary',
                                            'manual_review' => 'warning',
                                            default => 'secondary',
                                        };
                                    @endphp
                                    <tr>
                                        <td>
                                            @if(!($row['mapping_locked'] ?? false) && ($row['confidence'] ?? '') === 'high' && ($row['status'] ?? '') === 'proposed')
                                                <input type="checkbox" name="professional_ids[]" value="{{ $row['professional_id'] }}" class="row-chk">
                                            @endif
                                        </td>
                                        <td>
                                            <span class="fw-semibold">{{ $row['name'] }}</span>
                                            <div class="text-muted fs-12">{{ $row['specialization'] ?: '—' }}</div>
                                        </td>
                                        <td>{{ $row['before']['category_label'] ?? '—' }}</td>
                                        <td>{{ $row['after']['category_label'] ?? '—' }}</td>
                                        <td>
                                            <span class="badge bg-{{ $statusTone }}-transparent">{{ $row['status'] }}</span>
                                            @if($row['mapping_locked'] ?? false)
                                                <span class="badge bg-info-transparent">Locked</span>
                                            @endif
                                        </td>
                                        <td class="text-muted fs-12" style="max-width:220px">{{ \Illuminate\Support\Str::limit($row['reason'] ?? '', 80) }}</td>
                                        <td>
                                            <a class="btn btn-sm btn-primary-light" href="{{ route('admin.professional-catalogue-mapping.edit', $row['professional_id']) }}">Edit</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted py-4">No professionals match these filters.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
                        <button type="submit" class="btn btn-sm btn-outline-primary">Bulk apply (high confidence, unlocked)</button>
                        <span class="text-muted fs-12">Only proposed rows with high confidence and no lock are selectable.</span>
                        {{ $professionals->links() }}
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
document.getElementById('chk-all')?.addEventListener('change', function () {
    document.querySelectorAll('.row-chk').forEach(cb => { cb.checked = this.checked; });
});
</script>
@endsection