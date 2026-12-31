@extends('admin.layouts.layout')

@section('content')
@php
    $browseValue = \App\Support\Tools\ToolIllustration::BROWSE_VALUE;
    $selectedCard = (string) old('card_image', $cardImageSelected);
    $defaultCardOption = collect($cardImageOptions)->firstWhere('value', '');
@endphp
<div class="main-content app-content">
    <div class="container-fluid">
        <div class="my-4 page-header-breadcrumb">
            <h1 class="page-title fw-medium fs-18 mb-2">Edit {{ $tool->name }}</h1>
            <nav>
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.tools.index') }}">All Tools</a></li>
                    <li class="breadcrumb-item active">Edit</li>
                </ol>
            </nav>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        @php
            $toolsCatalog = app(\App\Services\ToolsCatalog::class);
            $exploreHubLabel = $toolsCatalog->exploreHubLabelFor($tool);
            $registryHints = \App\Support\Tools\ToolAdminTerminology::formatCatalogueHubHints($tool->category?->slug);
        @endphp

        <div class="card custom-card">
            <div class="card-body">
                @unless ($tool->is_implemented)
                    <p class="alert alert-warning">This tool is {{ $tool->statusLabel() }}. Its workflow is not built, so it cannot be launched or made public.</p>
                @endunless
                <form method="post" action="{{ route('admin.tools.update', $tool) }}" class="row g-3" id="tool-edit-form">
                    @csrf
                    @method('PUT')
                    <div class="col-md-6">
                        <label class="form-label" for="name">Name</label>
                        <input id="name" class="form-control" name="name" value="{{ old('name', $tool->name) }}" required maxlength="120">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="slug">Slug</label>
                        <input id="slug" class="form-control" name="slug" value="{{ old('slug', $tool->slug) }}" required maxlength="120">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="tool_category_id">Registry category</label>
                        <select id="tool_category_id" class="form-select" name="tool_category_id">
                            <option value="">None</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('tool_category_id', $tool->tool_category_id) == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">
                            Groups this tool in the admin registry.
                            @if ($registryHints !== '—')
                                Often related to catalogue hub(s): {{ $registryHints }}.
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="module_key">Module key</label>
                        <input id="module_key" class="form-control font-monospace" name="module_key" value="{{ old('module_key', $tool->module_key) }}" required maxlength="60">
                        <div class="form-text">Stable integration id (routes, code). Not a product “module” name — usually matches the owning tool pack (e.g. <code>psychology</code>, <code>money-finance</code>).</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="explore_catalogue_hub">Explore catalogue hub</label>
                        <input id="explore_catalogue_hub" class="form-control" value="{{ $exploreHubLabel }}" readonly tabindex="-1" aria-readonly="true">
                        <div class="form-text">Where this tool is listed on public <code>/tools</code>. Set via category–tool mapping in Services, not this form.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="icon">Icon class</label>
                        <input id="icon" class="form-control" name="icon" value="{{ old('icon', $tool->icon) }}" maxlength="80">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="description">Description</label>
                        <textarea id="description" class="form-control" name="description" rows="3" maxlength="1000">{{ old('description', $tool->description) }}</textarea>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" id="card_image_label">Tool Card Image</label>
                        <div class="d-flex flex-wrap gap-2 align-items-start">
                            <div
                                class="yk-card-dd"
                                id="card-image-dropdown"
                                data-browse-value="{{ $browseValue }}"
                                data-options-url="{{ route('admin.tools.card-image-options', ['tool' => $tool->id]) }}"
                                data-upload-url="{{ route('admin.tools.card-images.store') }}"
                                data-delete-url="{{ route('admin.tools.card-images.destroy') }}"
                                data-tool-id="{{ $tool->id }}"
                                data-default-url="{{ $defaultCardOption['url'] ?? '' }}"
                                data-default-label="{{ $defaultCardOption['label'] ?? 'Use current default image' }}"
                            >
                                <input type="hidden" id="card_image" name="card_image" value="{{ $selectedCard }}">
                                <input type="file" id="card-image-file" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
                                <button type="button" class="yk-card-dd__toggle form-select text-start d-flex align-items-center gap-2" id="card-image-toggle" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="card_image_label">
                                    <span class="yk-card-dd__thumb" id="card-image-toggle-thumb" aria-hidden="true">
                                        @if ($cardImagePreviewUrl)
                                            <img src="{{ $cardImagePreviewUrl }}" alt="">
                                        @endif
                                    </span>
                                    <span class="yk-card-dd__label flex-grow-1 text-truncate" id="card-image-toggle-label">
                                        {{ collect($cardImageOptions)->firstWhere('value', $selectedCard)['label'] ?? 'Use current default image' }}
                                    </span>
                                </button>
                                <div class="yk-card-dd__menu" id="card-image-menu" role="listbox" hidden>
                                    @foreach ($cardImageOptions as $option)
                                        <div
                                            class="yk-card-dd__row{{ $selectedCard === (string) $option['value'] ? ' is-active' : '' }}"
                                            role="option"
                                            data-value="{{ $option['value'] }}"
                                            data-url="{{ $option['url'] }}"
                                            data-label="{{ $option['label'] }}"
                                            data-removable="{{ ! empty($option['removable']) ? '1' : '0' }}"
                                            aria-selected="{{ $selectedCard === (string) $option['value'] ? 'true' : 'false' }}"
                                        >
                                            <button
                                                type="button"
                                                class="yk-card-dd__option"
                                                data-value="{{ $option['value'] }}"
                                                data-url="{{ $option['url'] }}"
                                                data-label="{{ $option['label'] }}"
                                            >
                                                <span class="yk-card-dd__thumb" aria-hidden="true">
                                                    @if (! empty($option['url']))
                                                        <img src="{{ $option['url'] }}" alt="">
                                                    @else
                                                        <span class="yk-card-dd__placeholder">—</span>
                                                    @endif
                                                </span>
                                                <span class="yk-card-dd__option-label">{{ $option['label'] }}</span>
                                            </button>
                                            @if (! empty($option['removable']))
                                                <button type="button" class="yk-card-dd__remove" data-value="{{ $option['value'] }}" title="Remove" aria-label="Remove {{ $option['label'] }}">
                                                    <i class="ri-close-circle-fill" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div class="form-text">Each picture has a remove icon. Uploaded images are deleted; built-in ones clear the selection. “Browse / Upload…” opens your file picker; duplicate names get -2, -3…. Save applies the choice on /tools.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label d-block">Preview</label>
                        <div class="border rounded p-2 bg-light text-center" style="min-height: 120px;">
                            <img id="card-image-preview" src="{{ $cardImagePreviewUrl }}" alt="" class="img-fluid" style="max-height: 110px;{{ $cardImagePreviewUrl ? '' : ' display:none;' }}">
                            <span id="card-image-preview-empty" class="text-muted small" @if ($cardImagePreviewUrl) style="display:none;" @endif>SVG icon fallback</span>
                        </div>
                    </div>
<style>
.yk-card-dd { position: relative; width: 100%; max-width: 28rem; }
.yk-card-dd__toggle { min-height: 38px; padding-top: .375rem; padding-bottom: .375rem; }
.yk-card-dd__thumb { width: 36px; height: 28px; flex: 0 0 36px; border-radius: .25rem; background: #f3f3f3; display: inline-flex; align-items: center; justify-content: center; overflow: hidden; }
.yk-card-dd__thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.yk-card-dd__placeholder { font-size: 12px; color: #888; }
.yk-card-dd__menu { position: absolute; z-index: 1050; top: calc(100% + 4px); left: 0; right: 0; max-height: 280px; overflow: auto; background: #fff; border: 1px solid #dee2e6; border-radius: .375rem; box-shadow: 0 .5rem 1rem rgba(0,0,0,.08); padding: .25rem; }
.yk-card-dd__row { display: flex; align-items: center; gap: .15rem; border-radius: .25rem; }
.yk-card-dd__row:hover, .yk-card-dd__row.is-active { background: #f0f4ff; }
.yk-card-dd__option { flex: 1; min-width: 0; display: flex; align-items: center; gap: .5rem; border: 0; background: transparent; text-align: left; padding: .4rem .5rem; border-radius: .25rem; }
.yk-card-dd__option-label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .9rem; }
.yk-card-dd__remove { flex: 0 0 auto; width: 28px; height: 28px; margin-right: .25rem; border: 0; border-radius: 999px; background: transparent; color: #c0392b; display: inline-flex; align-items: center; justify-content: center; line-height: 1; padding: 0; }
.yk-card-dd__remove:hover { background: #fdecea; color: #922b21; }
.yk-card-dd__remove i { font-size: 16px; }
</style>
                    <div class="col-md-3">
                        <label class="form-label" for="access_type">Free/Paid</label>
                        <select id="access_type" class="form-select" name="access_type">
                            <option value="free" @selected(old('access_type', $tool->access_type) === 'free')>Free</option>
                            <option value="paid" @selected(old('access_type', $tool->access_type) === 'paid')>Paid</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="status">Status</label>
                        <select id="status" class="form-select" name="status">
                            @foreach (['coming_soon', 'unavailable', 'active', 'inactive'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $tool->status) === $status) @disabled(!$tool->is_implemented && !in_array($status, ['coming_soon', 'unavailable'], true))>{{ \Illuminate\Support\Str::headline($status) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="display_order">Display order</label>
                        <input id="display_order" class="form-control" type="number" name="display_order" min="0" max="9999" value="{{ old('display_order', $tool->display_order) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="route_name">Route name</label>
                        <input id="route_name" class="form-control" name="route_name" value="{{ old('route_name', $tool->route_name) }}" maxlength="120" @disabled(!$tool->is_implemented)>
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button class="btn btn-primary" type="submit">Save</button>
                        <a class="btn btn-light" href="{{ route('admin.tools.index') }}">Back</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
(function () {
    var root = document.getElementById('card-image-dropdown');
    var input = document.getElementById('card_image');
    var toggle = document.getElementById('card-image-toggle');
    var menu = document.getElementById('card-image-menu');
    var toggleThumb = document.getElementById('card-image-toggle-thumb');
    var toggleLabel = document.getElementById('card-image-toggle-label');
    var preview = document.getElementById('card-image-preview');
    var empty = document.getElementById('card-image-preview-empty');
    var fileInput = document.getElementById('card-image-file');
    if (!root || !input || !toggle || !menu || !preview || !fileInput) return;

    var browseValue = root.getAttribute('data-browse-value');
    var defaultUrl = root.getAttribute('data-default-url') || '';
    var defaultLabel = root.getAttribute('data-default-label') || 'Use current default image';
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function setOpen(open) {
        menu.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function setPreview(url) {
        if (url) {
            preview.src = url;
            preview.style.display = '';
            if (empty) empty.style.display = 'none';
            toggleThumb.innerHTML = '<img src="' + url + '" alt="">';
        } else {
            preview.removeAttribute('src');
            preview.style.display = 'none';
            if (empty) empty.style.display = '';
            toggleThumb.innerHTML = '';
        }
    }

    function markActive(value) {
        menu.querySelectorAll('.yk-card-dd__row').forEach(function (row) {
            var on = row.getAttribute('data-value') === value;
            row.classList.toggle('is-active', on);
            row.setAttribute('aria-selected', on ? 'true' : 'false');
        });
    }

    function applySelection(value, url, label, keepOpen) {
        input.value = value;
        toggleLabel.textContent = label || defaultLabel;
        markActive(value);
        setPreview(url || '');
        if (!keepOpen) setOpen(false);
    }

    function choose(value, url, label) {
        if (value === browseValue) {
            setOpen(false);
            fileInput.value = '';
            fileInput.click();
            return;
        }
        applySelection(value, url, label);
    }

    function isMediaValue(value) {
        return String(value || '').indexOf('media:') === 0;
    }

    function buildRow(item, selected) {
        var row = document.createElement('div');
        row.className = 'yk-card-dd__row' + (item.value === selected ? ' is-active' : '');
        row.setAttribute('role', 'option');
        row.setAttribute('data-value', item.value);
        row.setAttribute('data-url', item.url || '');
        row.setAttribute('data-label', item.label || '');
        row.setAttribute('data-removable', item.removable ? '1' : '0');
        row.setAttribute('aria-selected', item.value === selected ? 'true' : 'false');

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'yk-card-dd__option';
        btn.setAttribute('data-value', item.value);
        btn.setAttribute('data-url', item.url || '');
        btn.setAttribute('data-label', item.label || '');
        var thumb = '<span class="yk-card-dd__thumb" aria-hidden="true">';
        thumb += item.url
            ? '<img src="' + item.url + '" alt="">'
            : '<span class="yk-card-dd__placeholder">—</span>';
        thumb += '</span><span class="yk-card-dd__option-label"></span>';
        btn.innerHTML = thumb;
        btn.querySelector('.yk-card-dd__option-label').textContent = item.label || '';
        row.appendChild(btn);

        if (item.removable) {
            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'yk-card-dd__remove';
            removeBtn.setAttribute('data-value', item.value);
            removeBtn.title = 'Remove';
            removeBtn.setAttribute('aria-label', 'Remove ' + (item.label || 'image'));
            removeBtn.innerHTML = '<i class="ri-close-circle-fill" aria-hidden="true"></i>';
            row.appendChild(removeBtn);
        }

        return row;
    }

    function rebuildMenu(payload, selectedOverride) {
        var selected = typeof selectedOverride === 'string' ? selectedOverride : (input.value || '');
        menu.innerHTML = '';
        (payload.options || []).forEach(function (item) {
            menu.appendChild(buildRow(item, selected));
        });
        var selectedItem = (payload.options || []).find(function (item) { return item.value === selected; });
        if (selectedItem) {
            applySelection(selectedItem.value, selectedItem.url || '', selectedItem.label || '', true);
        } else if (selected === '') {
            applySelection('', payload.preview || defaultUrl, defaultLabel, true);
        } else if (payload.preview && selected) {
            applySelection(selected, payload.preview, toggleLabel.textContent, true);
        } else {
            applySelection('', payload.preview || defaultUrl, defaultLabel, true);
        }
    }

    function clearToDefault(keepOpen) {
        applySelection('', defaultUrl, defaultLabel, keepOpen);
    }

    function removeImage(value) {
        if (!value) return;
        if (!isMediaValue(value)) {
            if (input.value === value) clearToDefault(true);
            return;
        }
        var deleteUrl = root.getAttribute('data-delete-url');
        if (!deleteUrl) return;
        toggle.disabled = true;
        fetch(deleteUrl, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                value: value,
                tool: root.getAttribute('data-tool-id') || '',
                selected: input.value || ''
            })
        })
            .then(function (res) {
                if (!res.ok) throw new Error('delete failed');
                return res.json();
            })
            .then(function (payload) {
                rebuildMenu(payload, typeof payload.selected === 'string' ? payload.selected : '');
            })
            .catch(function () {
                window.alert('Could not remove that image. Try again.');
            })
            .finally(function () {
                toggle.disabled = false;
            });
    }

    function uploadSelectedFile(file) {
        var uploadUrl = root.getAttribute('data-upload-url');
        if (!uploadUrl || !file) return;
        var body = new FormData();
        body.append('image', file);
        body.append('tool', root.getAttribute('data-tool-id') || '');
        toggle.disabled = true;
        fetch(uploadUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            body: body
        })
            .then(function (res) {
                if (!res.ok) throw new Error('upload failed');
                return res.json();
            })
            .then(function (payload) {
                rebuildMenu(payload, payload.value || '');
            })
            .catch(function () {
                window.alert('Image upload failed. Please choose a JPG, PNG, GIF, or WebP under 4MB.');
            })
            .finally(function () {
                toggle.disabled = false;
                fileInput.value = '';
            });
    }

    toggle.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        setOpen(menu.hidden);
    });

    menu.addEventListener('click', function (event) {
        var removeBtn = event.target.closest('.yk-card-dd__remove');
        if (removeBtn && menu.contains(removeBtn)) {
            event.preventDefault();
            event.stopPropagation();
            removeImage(removeBtn.getAttribute('data-value') || '');
            return;
        }
        var btn = event.target.closest('.yk-card-dd__option');
        if (!btn || !menu.contains(btn)) return;
        event.preventDefault();
        event.stopPropagation();
        choose(
            btn.getAttribute('data-value') || '',
            btn.getAttribute('data-url') || '',
            btn.getAttribute('data-label') || ''
        );
    });

    fileInput.addEventListener('change', function () {
        if (fileInput.files && fileInput.files[0]) {
            uploadSelectedFile(fileInput.files[0]);
        }
    });

    document.addEventListener('click', function (event) {
        if (!root.contains(event.target)) setOpen(false);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') setOpen(false);
    });

})();
</script>
@endsection
