@extends('admin.layouts.layout')
@section('content')
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4">
            <a href="{{ route('admin.professional-catalogue-mapping.index') }}" class="text-muted">← Back to mapping list</a>
            <h1 class="page-title fw-medium fs-18 mt-2">{{ $professional->name }}</h1>
            <p class="text-muted">Specialization: {{ $audit['specialization'] ?? '—' }} · Linked: {{ $audit['linked_service'] ?? '—' }}</p>
        </div>

        @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

        <div class="row g-3">
            <div class="col-lg-5">
                <div class="card custom-card">
                    <div class="card-header"><h6 class="mb-0">Current mapping</h6></div>
                    <div class="card-body fs-13">
                        <p><strong>Category:</strong> {{ $audit['before']['category_label'] ?? 'Unmapped' }}</p>
                        <p><strong>{{ \App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel() }}:</strong>
                            @if(!empty($audit['before']['subcategory_slugs']))
                                {{ implode(', ', $audit['before']['subcategory_slugs']) }}
                            @else
                                —
                            @endif
                        </p>
                        <p><strong>Proposed (rule):</strong> {{ $audit['after']['category_label'] ?? '—' }}</p>
                        <p><strong>Audit status:</strong> {{ $audit['status'] }} · {{ $audit['confidence'] ?? '—' }}</p>
                        @if($audit['mapping_locked'] ?? false)
                            <p><span class="badge bg-info-transparent">Locked</span> Protected from catalogue sync overwrites.</p>
                        @endif
                        <p class="text-muted mb-0">{{ $audit['reason'] }}</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card custom-card">
                    <div class="card-header"><h6 class="mb-0">Edit mapping</h6></div>
                    <div class="card-body">
                        <form method="post" action="{{ route('admin.professional-catalogue-mapping.update', $professional) }}">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label class="form-label">Main category</label>
                                <select name="category_slug" id="category_slug" class="form-select" required>
                                    <option value="">Select…</option>
                                    @foreach($hubs as $hub)
                                        <option value="{{ $hub['slug'] }}" @selected(($audit['before']['category_slug'] ?? $audit['after']['category_slug'] ?? '') === $hub['slug'])>{{ $hub['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Consultation offering (bookable)</label>
                                <select name="consultation_service_id" id="consultation_service_id" class="form-select">
                                    <option value="">Auto (first in category)</option>
                                    @foreach($consultationServices as $svc)
                                        <option value="{{ $svc['id'] }}" @selected((int)($audit['before']['consultation_service_id'] ?? 0) === (int)$svc['id'])>{{ $svc['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">{{ \App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel() }}</label>
                                <select name="sub_slugs[]" id="sub_slugs" class="form-select" multiple size="8">
                                    @php $selectedSubs = $audit['before']['subcategory_slugs'] ?? []; @endphp
                                    @foreach($subcategories as $sub)
                                        <option value="{{ $sub->slug }}" @selected(in_array($sub->slug, $selectedSubs, true))>{{ $sub->name }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Hold Ctrl/Cmd to select multiple.</div>
                            </div>
                            <input type="hidden" name="lock" value="0">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="lock" value="1" id="lock" @checked($audit['mapping_locked'] ?? true)>
                                <label class="form-check-label" for="lock">Lock mapping (prevents catalogue sync from overwriting this expert)</label>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">Save mapping</button>
                            </div>
                        </form>
                        <p class="text-muted fs-12 mt-3 mb-2">Remove hub visibility only — historical booking service rows are not deleted.</p>
                        <form method="post" action="{{ route('admin.professional-catalogue-mapping.destroy', $professional) }}" onsubmit="return confirm('Clear mapping for this expert?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove mapping</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    const hubSel = document.getElementById('category_slug');
    const subSel = document.getElementById('sub_slugs');
    const svcSel = document.getElementById('consultation_service_id');
    if (!hubSel) return;
    hubSel.addEventListener('change', function () {
        const slug = this.value;
        fetch(@json(route('admin.professional-catalogue-mapping.subcategories')).replace(/&amp;/g, '&') + '?category_slug=' + encodeURIComponent(slug))
            .then(r => r.json())
            .then(data => {
                subSel.innerHTML = '';
                (data.subcategories || []).forEach(s => {
                    const o = document.createElement('option');
                    o.value = s.slug;
                    o.textContent = s.name;
                    subSel.appendChild(o);
                });
                svcSel.innerHTML = '<option value="">Auto (first in category)</option>';
                (data.consultation_services || []).forEach(s => {
                    const o = document.createElement('option');
                    o.value = s.id;
                    o.textContent = s.name;
                    svcSel.appendChild(o);
                });
            });
    });
})();
</script>
@endsection