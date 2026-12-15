@extends('admin.layouts.layout')

@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-2">Food Catalogue</h1>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Dashboard</a></li>
                        <li class="breadcrumb-item">Tools Management</li>
                        <li class="breadcrumb-item active">Nutrition Foods</li>
                    </ol>
                </nav>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a class="btn btn-outline-primary" href="{{ route('admin.nutrition-imports.index') }}">Import batches</a>
                <a class="btn btn-primary" href="{{ route('admin.nutrition-foods.create') }}">Add food</a>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        @if (session('bulk_messages'))
            <div class="alert alert-warning">
                <ul class="mb-0">
                    @foreach (session('bulk_messages') as $msg)
                        <li>{{ $msg }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php $preview = session('bulk_preview'); @endphp
        @if (is_array($preview))
            <div class="alert alert-secondary">
                <div class="fw-semibold mb-2">{{ ($preview['kind'] ?? '') === 'source_approve' ? 'Source-approval eligibility preview' : 'Publication eligibility preview' }}</div>
                <div class="row g-2 mb-2">
                    <div class="col-6 col-md-2"><strong>{{ number_format($preview['selection_count'] ?? $preview['total'] ?? 0) }}</strong><div class="fs-12 text-muted">Selected ({{ $preview['selection_mode'] ?? 'ids' }})</div></div>
                    <div class="col-6 col-md-2"><strong class="text-success">{{ number_format($preview['eligible'] ?? 0) }}</strong><div class="fs-12 text-muted">Eligible</div></div>
                    <div class="col-6 col-md-2"><strong class="text-danger">{{ number_format($preview['blocked'] ?? 0) }}</strong><div class="fs-12 text-muted">Blocked</div></div>
                    <div class="col-6 col-md-2"><strong>{{ number_format($preview['needs_verification'] ?? 0) }}</strong><div class="fs-12 text-muted">Need review level</div></div>
                    <div class="col-6 col-md-2"><strong>{{ number_format($preview['needs_licensing'] ?? 0) }}</strong><div class="fs-12 text-muted">Need licensing</div></div>
                    <div class="col-6 col-md-2"><strong>{{ number_format(($preview['already_published'] ?? 0) + ($preview['already_approved'] ?? 0)) }}</strong><div class="fs-12 text-muted">{{ ($preview['kind'] ?? '') === 'source_approve' ? 'Already approved/verified' : 'Already published' }}</div></div>
                </div>
                <p class="mb-2 small text-muted">Source approval is not professional verification. Licensing clearance and publication remain separate. Nothing is approved or published until you confirm the corresponding action.</p>
                @if (! empty($preview['items']))
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>ID</th><th>Name</th><th>Result</th><th>Reasons</th></tr></thead>
                            <tbody>
                                @foreach ($preview['items'] as $item)
                                    <tr>
                                        <td>{{ $item['id'] }}</td>
                                        <td>{{ $item['name'] }}</td>
                                        <td>{{ $item['bucket'] }}</td>
                                        <td>{{ implode(' ', $item['reasons'] ?? []) ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="fs-12 text-muted mt-1">Sample of up to {{ $preview['sample_limit'] ?? 40 }} records.</div>
                @endif
            </div>
        @endif

        <div class="alert alert-info">
            <div class="fw-semibold mb-1">Customer catalogue activation (source approval ≠ professional verification)</div>
            <ol class="mb-2 small ps-3">
                <li>Filter <strong>unpublished + not flagged</strong>. Prefer ODbL / packaged first; leave IFCT/INDB permission rows until written clearance is recorded.</li>
                <li>Selection scope → <strong>All matching filtered records across every page</strong> (not “current page only”).</li>
                <li>Run <em>Preview source-approval eligibility</em>, then <em>Source-approve eligible</em> with source evidence + audit notes.</li>
                <li>Where needed, <em>Record licensing clearance</em> (IFCT/INDB only after documented permission).</li>
                <li>Run <em>Preview publish eligibility</em>, then <em>Publish eligible only</em>.</li>
                <li>Confirm https://yuktione.in/tools/nutrition search / filters show foods. Keep catalogue preview env off in production.</li>
            </ol>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.nutrition-foods.index', ['published' => '0', 'flagged' => '0', 'license' => 'odbl', 'status' => 'unverified', 'per_page' => 100]) }}">Activate-ready ODbL</a>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.nutrition-foods.index', ['published' => '0', 'flagged' => '0', 'status' => 'source_approved', 'per_page' => 100]) }}">Source-approved → publish</a>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.nutrition-foods.index', ['flagged' => '1', 'per_page' => 100]) }}">Flagged / deep-fry (keep blocked)</a>
            </div>
            <p class="small text-muted mb-0 mt-2">Large runs (1k+): prefer CLI <code>php artisan nutrition:catalogue-activate --dry-run</code> then <code>--approve --force</code> / <code>--publish --force</code> after approval. Do not enable <code>YUKTIONE_NUTRITION_CATALOGUE_PREVIEW</code> in production.</p>
        </div>

        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-3 mb-3">
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Total catalogue</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['total'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Published</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['published'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Unpublished</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['unpublished'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Unreviewed</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['unreviewed'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Source-approved</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['source_approved'] ?? 0) }}</div>
                        <div class="fs-12 text-muted">Not professional verification</div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Professionally verified</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['verified'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Needs verification</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['needs_verification'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card custom-card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted fs-12">Licensing clearance</div>
                        <div class="fw-semibold fs-18">{{ number_format($stats['license_cleared_events'] ?? 0) }} <span class="fs-12 fw-normal text-muted">/ {{ number_format($stats['license_permission'] ?? 0) }} require</span></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card custom-card">
            <div class="card-header">
                <form method="get" action="{{ route('admin.nutrition-foods.index') }}" class="row g-3 align-items-end" id="nutrition-food-filters">
                    <div class="col-12 col-lg-4">
                        <label class="form-label" for="food-q">Search</label>
                        <input id="food-q" class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Name, brand, client ID, group">
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label" for="food-status">Verification</label>
                        <select id="food-status" class="form-select" name="status">
                            <option value="">All</option>
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label" for="food-completeness">Completeness</label>
                        <select id="food-completeness" class="form-select" name="completeness">
                            <option value="">All</option>
                            @foreach ($completeness as $key => $label)
                                <option value="{{ $key }}" @selected(request('completeness') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label" for="food-published">Published</label>
                        <select id="food-published" class="form-select" name="published">
                            <option value="">All</option>
                            <option value="1" @selected(request('published') === '1')>Yes</option>
                            <option value="0" @selected(request('published') === '0')>No</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label" for="food-type">Catalogue type</label>
                        <select id="food-type" class="form-select" name="catalogue_type">
                            <option value="">All</option>
                            @foreach (($catalogueTypes ?? []) as $key => $label)
                                <option value="{{ $key }}" @selected(request('catalogue_type') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label" for="food-flagged">Flagged</label>
                        <select id="food-flagged" class="form-select" name="flagged">
                            <option value="">All</option>
                            <option value="1" @selected(request('flagged') === '1')>Yes</option>
                            <option value="0" @selected(request('flagged') === '0')>No</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label" for="food-license">Licensing</label>
                        <select id="food-license" class="form-select" name="license">
                            <option value="">All</option>
                            <option value="odbl" @selected(request('license') === 'odbl')>ODbL / packaged</option>
                            <option value="ifct" @selected(request('license') === 'ifct')>IFCT</option>
                            <option value="indb" @selected(request('license') === 'indb')>INDB</option>
                            <option value="permission_required" @selected(request('license') === 'permission_required')>Permission required</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label class="form-label" for="food-per-page">Per page</label>
                        <select id="food-per-page" class="form-select" name="per_page">
                            @foreach ([25, 50, 100] as $size)
                                <option value="{{ $size }}" @selected((int) request('per_page', 25) === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if (request('batch_id'))
                        <input type="hidden" name="batch_id" value="{{ request('batch_id') }}">
                    @endif
                    <div class="col-12 col-lg-4 d-flex gap-2 flex-wrap">
                        <button class="btn btn-primary" type="submit">Filter</button>
                        <a class="btn btn-outline-secondary" href="{{ route('admin.nutrition-foods.index') }}">Clear</a>
                    </div>
                </form>
            </div>

            <form method="post" action="{{ route('admin.nutrition-foods.bulk') }}" id="nutrition-bulk-form">
                @csrf
                <input type="hidden" name="selection_mode" id="bulk-selection-mode" value="ids">
                <input type="hidden" name="confirm_filtered" id="bulk-confirm-filtered" value="0">
                <input type="hidden" name="confirm_publish" id="bulk-confirm-publish" value="0">
                <input type="hidden" name="q" value="{{ request('q') }}">
                <input type="hidden" name="status" value="{{ request('status') }}">
                <input type="hidden" name="completeness" value="{{ request('completeness') }}">
                <input type="hidden" name="catalogue_type" value="{{ request('catalogue_type') }}">
                <input type="hidden" name="published" value="{{ request('published') }}">
                <input type="hidden" name="flagged" value="{{ request('flagged') }}">
                <input type="hidden" name="license" value="{{ request('license') }}">
                <input type="hidden" name="batch_id" value="{{ request('batch_id') }}">

            <div class="card-body border-bottom py-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                        <div class="text-muted fs-13">
                            @if ($foods->total() > 0)
                                Showing
                                <strong>{{ number_format($foods->firstItem()) }}</strong>–
                                <strong>{{ number_format($foods->lastItem()) }}</strong>
                                of
                                <strong>{{ number_format($foods->total()) }}</strong>
                                matching foods
                                · page {{ $foods->currentPage() }} of {{ number_format($foods->lastPage()) }}
                            @else
                                No matching foods
                            @endif
                        </div>
                        <div class="alert alert-light border py-2 px-3 mb-0">
                            <div class="fw-semibold">Selected for bulk action: <span id="bulk-selected-count">0</span></div>
                            <div class="fs-12 text-muted" id="bulk-selection-label">Current page checkboxes only</div>
                        </div>
                    </div>

                    <div class="border rounded p-3 mb-3 bg-light">
                        <div class="fw-semibold mb-2">Selection scope</div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="bulk_scope_ui" id="bulk-scope-page" value="page" checked>
                            <label class="form-check-label" for="bulk-scope-page">
                                Current page only — use row checkboxes / “select page” (max {{ $foods->count() }} on this page)
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="bulk_scope_ui" id="bulk-scope-filtered" value="filtered">
                            <label class="form-check-label" for="bulk-scope-filtered">
                                All matching filtered records across every page —
                                <strong>{{ number_format($matchedTotal ?? $foods->total()) }}</strong> foods
                            </label>
                        </div>
                        <p class="small text-muted mb-0 mt-2">Page checkboxes never include other pages. Choose “all matching filtered records” to operate on the full filter result ({{ number_format($matchedTotal ?? $foods->total()) }}).</p>
                    </div>

                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-md-3">
                            <label class="form-label" for="bulk-action">Bulk action</label>
                            <select id="bulk-action" class="form-select" name="action" required>
                                <option value="preview_source_approve">Preview source-approval eligibility</option>
                                <option value="source_approve">Source-approve eligible (not professional verify)</option>
                                <option value="preview_publish">Preview publish eligibility</option>
                                <option value="publish">Publish eligible only</option>
                                <option value="unpublish">Unpublish</option>
                                <option value="needs_verification">Mark needs verification</option>
                                <option value="clear_licensing">Record licensing clearance</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="bulk-source-basis">Source / permission evidence</label>
                            <input id="bulk-source-basis" class="form-control" name="source_basis" maxlength="255" placeholder="Required for source-approve / licensing">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="bulk-notes">Audit notes</label>
                            <input id="bulk-notes" class="form-control" name="notes" maxlength="2000" placeholder="Required for source-approve / review / licensing">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary w-100" type="submit" id="bulk-submit">Run</button>
                        </div>
                    </div>
                    <p class="small text-muted mb-0">Source approval validates provenance, licensing class, macros and servings — it is <strong>not</strong> professional verification. Publish still requires source-approved or professionally verified status, clear licensing where needed, and no nutrition flags. Nothing is auto-approved or auto-published. “All matching filtered records” always re-queries every matching page — page checkboxes alone never cover other pages.</p>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th style="width:42px">
                                    <input type="checkbox" class="form-check-input" id="bulk-select-page" title="Select all on this page">
                                </th>
                                <th style="min-width:110px">ID / Client</th>
                                <th style="min-width:220px">Name</th>
                                <th>Type</th>
                                <th>Brand</th>
                                <th>Status</th>
                                <th>Completeness</th>
                                <th>Published</th>
                                <th class="text-end">Calories</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($foods as $food)
                                <tr>
                                    <td>
                                        <input type="checkbox"
                                               class="form-check-input food-row-check"
                                               name="food_ids[]"
                                               value="{{ $food->id }}">
                                    </td>
                                    <td>
                                        <div class="fw-semibold">{{ $food->id }}</div>
                                        <small class="text-muted">{{ $food->client_food_id ?: '—' }}</small>
                                    </td>
                                    <td>
                                        <div>{{ $food->name }}</div>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            @if ($food->is_flagged)
                                                <span class="badge bg-warning text-dark">flagged</span>
                                            @endif
                                            @if ($food->requires_deep_fry_review)
                                                <span class="badge bg-secondary">deep-fry review</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>{{ ($catalogueTypes[$food->catalogue_type] ?? null) ?: ($food->catalogue_type ?: '—') }}</td>
                                    <td>{{ $food->brand ?: '—' }}</td>
                                    <td>{{ $statuses[$food->verification_status] ?? $food->verification_status }}</td>
                                    <td>{{ $completeness[$food->nutrient_completeness] ?? ($food->nutrient_completeness ?: '—') }}</td>
                                    <td>
                                        @if ($food->is_published)
                                            <span class="badge bg-success">Yes</span>
                                        @else
                                            <span class="badge bg-light text-muted border">No</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        {{ $food->calories_kcal === null ? '—' : number_format((float) $food->calories_kcal, 1) }}
                                    </td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.nutrition-foods.edit', $food) }}">Review</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center p-4 text-muted">
                                        No foods match these filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($foods->hasPages())
                <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="text-muted fs-13">
                        Page {{ $foods->currentPage() }} / {{ number_format($foods->lastPage()) }}
                    </div>
                    <div class="nutrition-admin-pagination">
                        {{ $foods->onEachSide(1)->links('pagination::bootstrap-4') }}
                    </div>
                </div>
            @endif
                </form>
        </div>
    </div>
</div>
@endsection

@section('styles')
<style>
    .nutrition-admin-pagination .pagination { margin-bottom: 0; flex-wrap: wrap; }
    .nutrition-admin-pagination .page-link { min-width: 2.25rem; text-align: center; }
</style>
@endsection

@section('scripts')
<script>
(function () {
    var pageToggle = document.getElementById('bulk-select-page');
    var scopePage = document.getElementById('bulk-scope-page');
    var scopeFiltered = document.getElementById('bulk-scope-filtered');
    var modeInput = document.getElementById('bulk-selection-mode');
    var confirmFiltered = document.getElementById('bulk-confirm-filtered');
    var confirmPublish = document.getElementById('bulk-confirm-publish');
    var confirmSourceApprove = document.createElement('input');
    confirmSourceApprove.type = 'hidden';
    confirmSourceApprove.name = 'confirm_source_approve';
    confirmSourceApprove.id = 'bulk-confirm-source-approve';
    confirmSourceApprove.value = '0';
    var countEl = document.getElementById('bulk-selected-count');
    var labelEl = document.getElementById('bulk-selection-label');
    var form = document.getElementById('nutrition-bulk-form');
    var matchedTotal = {{ (int) ($matchedTotal ?? $foods->total()) }};
    if (form) form.appendChild(confirmSourceApprove);

    function rowChecks() {
        return Array.prototype.slice.call(document.querySelectorAll('.food-row-check'));
    }

    function usingFiltered() {
        return !!(scopeFiltered && scopeFiltered.checked);
    }

    function selectedCount() {
        return usingFiltered()
            ? matchedTotal
            : rowChecks().filter(function (el) { return el.checked; }).length;
    }

    function updateCount() {
        var n = selectedCount();
        countEl.textContent = n.toLocaleString();
        if (usingFiltered()) {
            modeInput.value = 'filtered';
            confirmFiltered.value = '1';
            labelEl.textContent = 'All ' + matchedTotal.toLocaleString() + ' matching filtered records across every page';
            rowChecks().forEach(function (el) { el.disabled = true; el.checked = false; });
            if (pageToggle) { pageToggle.checked = false; pageToggle.disabled = true; }
        } else {
            modeInput.value = 'ids';
            confirmFiltered.value = '0';
            labelEl.textContent = 'Current page checkboxes only (' + n + ' of ' + rowChecks().length + ' on this page)';
            rowChecks().forEach(function (el) { el.disabled = false; });
            if (pageToggle) pageToggle.disabled = false;
        }
    }

    if (pageToggle) {
        pageToggle.addEventListener('change', function () {
            if (usingFiltered()) return;
            rowChecks().forEach(function (el) { el.checked = pageToggle.checked; });
            updateCount();
        });
    }

    rowChecks().forEach(function (el) {
        el.addEventListener('change', function () {
            if (usingFiltered()) return;
            if (pageToggle) {
                pageToggle.checked = rowChecks().length > 0 && rowChecks().every(function (c) { return c.checked; });
            }
            updateCount();
        });
    });

    function onScopeChange() {
            if (usingFiltered()) {
            if (matchedTotal < 1) {
                alert('No filtered records match. Adjust filters first.');
                if (scopePage) scopePage.checked = true;
                updateCount();
                return;
            }
            var ok = window.confirm(
                'Use ALL ' + matchedTotal.toLocaleString() +
                ' matching filtered records across every page?\n\n' +
                'This is not limited to the current page (' + rowChecks().length +
                ' rows). Page checkboxes will be ignored.\n' +
                'It does not approve or publish anything by itself.'
            );
            if (!ok) {
                if (scopePage) scopePage.checked = true;
                updateCount();
                return;
            }
        }
        updateCount();
    }

    if (scopePage) scopePage.addEventListener('change', onScopeChange);
    if (scopeFiltered) scopeFiltered.addEventListener('change', onScopeChange);

    if (form) {
        form.addEventListener('submit', function (e) {
            updateCount();
            var action = document.getElementById('bulk-action').value;
            var selected = selectedCount();
            if (!selected) {
                e.preventDefault();
                alert('Select at least one food record, or choose all matching filtered records.');
                return;
            }
            if (usingFiltered() && confirmFiltered.value !== '1') {
                e.preventDefault();
                alert('Confirm all matching filtered records before running.');
                return;
            }

            var scopeText = usingFiltered()
                ? ('ALL ' + selected.toLocaleString() + ' matching filtered records')
                : (selected.toLocaleString() + ' checkbox-selected record(s) on this page');

            confirmPublish.value = '0';
            confirmSourceApprove.value = '0';

            if (action === 'source_approve') {
                var approveMsg = 'Source-approve eligible records among ' + scopeText +
                    '?\n\nThis is NOT professional nutrition verification.\n' +
                    'Flagged / deep-fry / invalid data rows will be skipped.\n' +
                    'Run Preview source-approval eligibility first if you have not.';
                if (!window.confirm(approveMsg)) {
                    e.preventDefault();
                    return;
                }
                confirmSourceApprove.value = '1';
            }

            if (action === 'publish') {
                var msg = 'Publish only eligible records among ' + scopeText +
                    '?\n\nBlocked / not source-approved / uncleared licensing / flagged records will be skipped.\n' +
                    'Run Preview publish eligibility first if you have not.';
                if (!window.confirm(msg)) {
                    e.preventDefault();
                    return;
                }
                confirmPublish.value = '1';
            }

            if (action === 'clear_licensing' || action === 'needs_verification' || action === 'source_approve') {
                if (!document.getElementById('bulk-notes').value.trim()) {
                    e.preventDefault();
                    alert('Audit notes are required for this action.');
                    return;
                }
            }
            if (action === 'clear_licensing' || action === 'source_approve') {
                if (!document.getElementById('bulk-source-basis').value.trim()) {
                    e.preventDefault();
                    alert('Source / permission evidence is required for this action.');
                    return;
                }
            }

            if (usingFiltered() && selected >= 500 && (action === 'preview_publish' || action === 'preview_source_approve' || action === 'source_approve' || action === 'publish')) {
                if (!window.confirm('Exact selected count: ' + selected.toLocaleString() + '.\nContinue with “' + action + '”?')) {
                    e.preventDefault();
                }
            }
        });
    }

    updateCount();
})();
</script>
@endsection
