@php
    $tools = old('tools_slugs', $category ? implode(', ', $category->tools_slugs ?? []) : '');
@endphp
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Name</label>
        <input type="text" name="name" class="form-control" value="{{ old('name', $category->name ?? '') }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Slug</label>
        <input type="text" name="slug" class="form-control" value="{{ old('slug', $category->slug ?? '') }}" placeholder="auto from name">
    </div>
    <div class="col-md-4">
        <label class="form-label">Tone</label>
        <input type="text" name="tone" class="form-control" value="{{ old('tone', $category->tone ?? 'lilac') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label">Icon key</label>
        <input type="text" name="icon" class="form-control" value="{{ old('icon', $category->icon ?? 'leaf') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label">Display order</label>
        <input type="number" name="display_order" class="form-control" value="{{ old('display_order', $category->display_order ?? 0) }}" min="0">
    </div>
    <div class="col-md-12">
        <label class="form-label">Tools / homepage slugs (comma-separated discovery aliases)</label>
        <input type="text" name="tools_slugs" class="form-control" value="{{ $tools }}" placeholder="astrology, tarot">
    </div>
    <div class="col-md-6">
        <div class="form-check">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" class="form-check-input" name="is_active" id="is_active" value="1" @checked(old('is_active', $category->is_active ?? true))>
            <label class="form-check-label" for="is_active">Active</label>
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-check">
            <input type="hidden" name="show_on_customer" value="0">
            <input type="checkbox" class="form-check-input" name="show_on_customer" id="show_on_customer" value="1" @checked(old('show_on_customer', $category->show_on_customer ?? true))>
            <label class="form-check-label" for="show_on_customer">Show on customer Experts</label>
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-check">
            <input type="hidden" name="hide_when_empty" value="0">
            <input type="checkbox" class="form-check-input" name="hide_when_empty" id="hide_when_empty" value="1" @checked(old('hide_when_empty', $category->hide_when_empty ?? true))>
            <label class="form-check-label" for="hide_when_empty">Hide when empty (no bookable experts)</label>
        </div>
    </div>
</div>
