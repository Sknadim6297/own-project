@extends('professional.layout.layout')

@section('title', 'Add Service | YuktiOne')

@section('content')
<div class="service-create-page mx-auto w-full max-w-7xl space-y-5 text-text-primary">
    <div class="service-create-shell mx-auto w-full space-y-5">
        <section class="service-create-hero flex flex-col gap-4 rounded-panel border border-border bg-gradient-to-br from-white to-brand-50 p-5 shadow-card sm:flex-row sm:items-start sm:justify-between sm:p-6">
            <div class="hero-meta min-w-0">
                <nav aria-label="Breadcrumb" class="mb-2 text-xs font-medium text-text-muted">
                    <ol class="flex flex-wrap items-center gap-2">
                        <li><a class="text-brand-primary hover:text-brand-800" href="{{ route('professional.dashboard') }}">Dashboard</a></li>
                        <li aria-hidden="true" class="text-border">/</li>
                        <li><a class="text-brand-primary hover:text-brand-800" href="{{ route('professional.service.index') }}">Services</a></li>
                        <li aria-hidden="true" class="text-border">/</li>
                        <li aria-current="page" class="text-text-secondary">Add Service</li>
                    </ol>
                </nav>
                <span class="hero-eyebrow inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.16em] text-brand-700"><i class="fas fa-plus-circle" aria-hidden="true"></i>Add Service</span>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-brand-950 sm:text-[1.75rem]">Add Service</h1>
                <p class="mt-1 text-sm text-text-secondary">Create the service offering clients will see when booking with you.</p>
            </div>
            <a href="{{ route('professional.service.index') }}" class="btn-pill btn-pill--outline inline-flex min-h-10 items-center justify-center gap-2 rounded-control border border-border bg-white px-4 py-2 text-sm font-semibold text-text-secondary transition hover:border-brand-200 hover:bg-brand-50 hover:text-brand-800">
                <i class="fas fa-arrow-left" aria-hidden="true"></i>
                Back to Services
            </a>
        </section>

        <section class="form-card rounded-panel border border-border bg-white p-5 shadow-card sm:p-7">
            <form id="serviceForm" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="serviceDuration" value="60">

                <div class="form-section space-y-5 border-b border-divider pb-6">
                    <header>
                        <h2 class="text-base font-semibold text-brand-950 sm:text-lg">Service Details</h2>
                        <p class="mt-1 text-sm text-text-secondary">Your {{ \App\Support\Catalogue\YuktiOneTaxonomy::categoryLabel() }} comes from your registration or admin catalogue mapping.</p>
                    </header>
                    <div class="form-grid grid gap-5 md:grid-cols-2">
                        @if (($requiresCatalogueMapping ?? false) || ! ($matchingServiceId ?? null))
                            @include('professional.service.partials.catalogue-mapping-required')
                        @else
                        <div class="form-group space-y-2 md:col-span-2 lg:col-span-1">
                            <label for="expertCategory" class="block text-sm font-medium text-text-secondary">
                                {{ \App\Support\Catalogue\YuktiOneTaxonomy::categoryLabel() }} *
                                <span class="ml-1 inline-flex rounded-full bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-800">
                                    {{ ($catalogueMappingLocked ?? false) ? 'Admin mapping (locked)' : 'Mapped to your profile' }}
                                </span>
                            </label>
                            @php
                                $hubLabel = app(\App\Services\CategoryCatalog::class)->canonicalHubLabel($mappedHub->slug) ?? $mappedHub->name;
                            @endphp
                            <select id="expertCategory" class="form-control w-full rounded-control border border-border bg-surface-muted px-3 py-2.5 text-sm text-text-primary shadow-sm" disabled aria-readonly="true">
                                <option value="{{ $mappedHub->id }}" selected>{{ $hubLabel }}</option>
                            </select>
                            <input type="hidden" name="serviceId" id="serviceOfferingId" value="{{ $matchingServiceId ?? '' }}" required>
                            <span class="muted-note mt-2 block text-sm text-text-muted">
                                @if ($catalogueMappingLocked ?? false)
                                    This mapping is locked by an administrator. Contact support if it needs to change.
                                @else
                                    You can only add offerings under this catalogue category. Contact support to change your mapping.
                                @endif
                            </span>
                        </div>
                        @endif
                    </div>
                </div>

                @if (! ($requiresCatalogueMapping ?? false) && ($matchingServiceId ?? null))
                <div class="form-section space-y-5 border-b border-divider py-6">
                    <header>
                        <h2 class="text-base font-semibold text-brand-950 sm:text-lg">{{ \App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel() }}</h2>
                        <p class="mt-1 text-sm text-text-secondary">Optionally select up to two {{ strtolower(\App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel()) }} within your category.</p>
                    </header>
                    <div class="form-group space-y-2">
                        <label for="subServices" class="block text-sm font-medium text-text-secondary">{{ \App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel() }} (optional)</label>
                        <div id="subServiceContainer" class="sub-service-container grid gap-3 sm:grid-cols-2">
                            <p class="text-muted rounded-control border border-dashed border-border bg-surface-muted px-4 py-5 text-sm text-text-muted">Select a category to load {{ strtolower(\App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel()) }}.</p>
                        </div>
                        <span class="muted-note mt-2 block text-sm text-text-muted">Choose the catalogue {{ strtolower(\App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel()) }} you offer.</span>
                    </div>
                </div>
                @endif

                <div class="form-section space-y-5 pt-6">
                    <header>
                        <h2 class="text-base font-semibold text-brand-950 sm:text-lg">Additional Information</h2>
                        <p class="mt-1 text-sm text-text-secondary">Help clients understand what to expect before booking.</p>
                    </header>
                    <div class="form-grid grid gap-5 md:grid-cols-2">
                        <div class="form-group space-y-2">
                            <label class="block text-sm font-medium text-text-secondary">Service Features</label>
                            <div class="checkbox-group">
                                <label class="checkbox-item flex items-center gap-3 rounded-control border border-border bg-surface-muted px-3 py-3 text-sm font-medium text-text-secondary">
                                    <input type="checkbox" name="features[]" value="online" checked class="h-4 w-4 rounded border-border text-brand-600 focus:ring-brand-500"> Online Sessions
                                </label>
                            </div>
                        </div>
                        <div class="form-group space-y-2">
                            <label for="serviceTags" class="block text-sm font-medium text-text-secondary">Tags</label>
                            <input type="text" name="serviceTags" id="serviceTags" class="form-control w-full rounded-control border border-border bg-white px-3 py-2.5 text-sm text-text-primary shadow-sm placeholder:text-text-muted focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-200" placeholder="Add tags separated by commas">
                            <span class="muted-note mt-2 block text-sm text-text-muted">Example: coaching, business, career</span>
                        </div>
                    </div>
                    <div class="form-group space-y-2">
                        <label for="serviceRequirements" class="block text-sm font-medium text-text-secondary">Client Requirements</label>
                        <textarea name="serviceRequirements" id="serviceRequirements" class="form-control w-full rounded-control border border-border bg-white px-3 py-2.5 text-sm text-text-primary shadow-sm placeholder:text-text-muted focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-200" placeholder="List any requirements clients should know before booking" rows="3"></textarea>
                    </div>
                </div>

                <div class="form-actions flex flex-col-reverse gap-3 border-t border-divider pt-5 sm:flex-row sm:justify-end">
                    <a href="{{ route('professional.service.index') }}" class="btn btn-outline inline-flex min-h-10 items-center justify-center gap-2 rounded-control border border-border bg-white px-4 py-2.5 text-sm font-semibold text-text-secondary transition hover:bg-surface-muted">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i>
                        Cancel
                    </a>
                    <button type="submit" class="btn btn-primary inline-flex min-h-10 items-center justify-center gap-2 rounded-control bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800 focus:outline-none focus:ring-2 focus:ring-brand-300" @disabled(($requiresCatalogueMapping ?? false) || ! ($matchingServiceId ?? null))>
                        <i class="fas fa-save" aria-hidden="true"></i>
                        Save Service
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(document).ready(function() {
    $('#serviceCategory').change(function() {
        loadSubServices({ serviceId: $(this).val() });
    });

    @if (! ($requiresCatalogueMapping ?? false) && ($matchingServiceId ?? null))
    loadSubServices({ expertCategoryId: $('#expertCategory').val(), serviceId: $('#serviceOfferingId').val() });
    @endif
});

function loadSubServices({ expertCategoryId = '', serviceId = '' } = {}) {
    const container = $('#subServiceContainer');
  const emptyPrompt = '<p class="text-muted rounded-control border border-dashed border-border bg-surface-muted px-4 py-5 text-sm text-text-muted">Select a category to load {{ strtolower(\App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel()) }}.</p>';

    if (!expertCategoryId && !serviceId) {
        container.html(emptyPrompt);
        return;
    }

    container.html('<div class="sub-service-loading flex items-center gap-2 rounded-control border border-border bg-surface-muted px-4 py-5 text-sm text-text-secondary"><i class="fas fa-spinner fa-spin text-brand-primary" aria-hidden="true"></i> Loading {{ strtolower(\App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel()) }}...</div>');

    $.ajax({
        url: "{{ route('professional.service.getSubServices') }}",
        type: "GET",
        data: {
            expert_category_id: expertCategoryId || undefined,
            service_id: expertCategoryId ? undefined : serviceId
        },
        success: function(response) {
            if (response.success && response.subServices.length > 0) {
                let html = '';
                response.subServices.forEach(function(subService) {
                    html += `
                        <div class="sub-service-item flex items-center gap-3 rounded-control border border-border bg-surface-muted p-3">
                            <input type="checkbox" name="subServices[]" value="${subService.id}" id="subService${subService.id}" class="h-4 w-4 rounded border-border text-brand-600 focus:ring-brand-500">
                            <label for="subService${subService.id}" class="block text-sm font-medium text-text-secondary">${subService.name}</label>
                        </div>
                    `;
                });
                container.html(html);
                enforceSubServiceLimit(container);
            } else {
                container.html('<p class="text-muted rounded-control border border-dashed border-border bg-surface-muted px-4 py-5 text-sm text-text-muted">No {{ strtolower(\App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel()) }} are configured for this category yet.</p>');
            }
        },
        error: function(xhr) {
            const message = xhr.responseJSON?.message;
            container.html('<p class="text-danger rounded-control border border-error/20 bg-error-surface px-4 py-5 text-sm text-error">' + (message ? message : 'Could not load {{ strtolower(\App\Support\Catalogue\YuktiOneTaxonomy::subcategoriesLabel()) }}. Please try again.') + '</p>');
        }
    });
}

function enforceSubServiceLimit(container) {
    container.find('input[type="checkbox"]').off('change').on('change', function() {
        const selected = container.find('input[type="checkbox"]:checked').length;
        if (selected > 2) {
            this.checked = false;
            toastr.error('You can select up to two sub-services.');
        }
    });
}

$('#serviceForm').submit(function(e) {
    e.preventDefault();
    let form = this;
    const submitButton = form.querySelector('button[type="submit"]');
    if (submitButton.disabled) {
        return;
    }
    let formData = new FormData(form);
    submitButton.disabled = true;
    submitButton.dataset.originalText = submitButton.innerHTML;
    submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

    $.ajax({
        url: "{{ route('professional.service.store') }}",
        type: "POST",
        data: formData,
        contentType: false,
        processData: false,
        cache: false,
        success: function(response) {
            if (response.success) {
                toastr.success(response.message);
                form.reset();
                setTimeout(() => {
                    window.location.href = "{{ route('professional.service.index') }}";
                }, 1500);
            } else {
                toastr.error(response.message || "Something went wrong");
                submitButton.disabled = false;
                submitButton.innerHTML = submitButton.dataset.originalText;
            }
        },
        error: function(xhr) {
            submitButton.disabled = false;
            submitButton.innerHTML = submitButton.dataset.originalText;
            if (xhr.status === 422) {
                const errors = xhr.responseJSON?.errors || {};
                if (Object.keys(errors).length) {
                    $.each(errors, function(key, value) {
                        toastr.error(value[0]);
                    });
                } else {
                    toastr.error(xhr.responseJSON?.message || 'Please check the submitted information.');
                }
            } else {
                toastr.error(xhr.responseJSON?.message || "An unexpected error occurred");
            }
        }
    });
});
</script>
@endsection
