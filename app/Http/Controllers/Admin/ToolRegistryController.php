<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesToolRegistry;
use App\Http\Controllers\Controller;
use App\Models\Tool;
use App\Models\ToolCategory;
use App\Services\ToolsCatalog;
use App\Support\Tools\ToolIllustration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ToolRegistryController extends Controller
{
    use AuthorizesToolRegistry;

    public function index(Request $request)
    {
        $this->authorizeToolRegistry('tools.all');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:tool_categories,id'],
            'status' => ['nullable', Rule::in(Tool::STATUSES)],
        ]);

        $tools = Tool::query()
            ->with('category')
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('module_key', 'like', $like)
                        ->orWhere('slug', 'like', $like);
                });
            })
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('tool_category_id', $category))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('display_order')
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('admin.tools.index', [
            'tools' => $tools,
            'categories' => ToolCategory::query()->orderBy('display_order')->orderBy('name')->get(),
            'filters' => $filters,
            'statuses' => Tool::STATUSES,
        ]);
    }

    public function edit(Tool $tool): View
    {
        $this->authorizeToolRegistry('tools.all');

        $iconKey = app(ToolsCatalog::class)->iconKey($tool);
        $saved = Schema::hasColumn('tools', 'card_image') ? (string) ($tool->card_image ?? '') : '';
        $selected = (string) old('card_image', $saved);

        return view('admin.tools.edit', [
            'tool' => $tool->load('category'),
            'categories' => ToolCategory::query()->orderBy('display_order')->orderBy('name')->get(),
            'cardImageOptions' => ToolIllustration::adminOptions($selected, $tool->slug, $iconKey),
            'cardImageSelected' => $selected,
            'cardImagePreviewUrl' => ToolIllustration::resolveSrc($selected !== '' ? $selected : null, $tool->slug, $iconKey),
            'cardImageIconKey' => $iconKey,
        ]);
    }

    public function update(Request $request, Tool $tool)
    {
        $this->authorizeToolRegistry('tools.all');

        $data = $this->validated($request, $tool);
        $tool->update($data);

        return redirect()
            ->route('admin.tools.index')
            ->with('success', $tool->name.' was updated.');
    }

    public function toggle(Tool $tool)
    {
        $this->authorizeToolRegistry('tools.all');

        if (! $tool->is_implemented) {
            return back()->withErrors([
                'status' => $tool->name.' is '.$tool->statusLabel().' and cannot be enabled until its workflow exists.',
            ]);
        }

        $tool->update([
            'status' => $tool->status === 'active' ? 'inactive' : 'active',
        ]);

        return back()->with('success', $tool->name.' is now '.$tool->statusLabel().'.');
    }

    /**
     * Lightweight File Manager for tool card images (browse + upload).
     * Opens from the edit form dropdown without a site-wide media library.
     */
    public function cardImages(Request $request): View
    {
        $this->authorizeToolRegistry('tools.all');
        ToolIllustration::ensureMediaDirectory();

        return view('admin.tools.card-images', [
            'images' => collect(ToolIllustration::mediaFiles())->map(fn (string $file) => [
                'value' => ToolIllustration::mediaValue($file),
                'label' => ToolIllustration::readableName($file),
                'url' => ToolIllustration::publicUrl(ToolIllustration::mediaValue($file)),
                'filename' => $file,
            ]),
            'returnToolId' => $request->integer('tool') ?: null,
        ]);
    }

    public function storeCardImage(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorizeToolRegistry('tools.all');
        ToolIllustration::ensureMediaDirectory();

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'],
        ]);

        $file = $request->file('image');
        $name = ToolIllustration::uniqueMediaFilename((string) $file->getClientOriginalName());
        $file->storeAs(ToolIllustration::MEDIA_DIRECTORY, $name, 'public');
        $mediaValue = ToolIllustration::mediaValue($name);
        $toolId = $request->integer('tool') ?: null;
        $tool = $toolId ? Tool::query()->find($toolId) : null;
        $slug = $tool?->slug ?? '';
        $icon = $tool ? app(ToolsCatalog::class)->iconKey($tool) : 'leaf';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'value' => $mediaValue,
                'label' => ToolIllustration::readableName($name),
                'url' => ToolIllustration::publicUrl($mediaValue),
                'filename' => $name,
                'options' => ToolIllustration::adminOptions($mediaValue, $slug, $icon),
                'preview' => ToolIllustration::publicUrl($mediaValue),
            ], Response::HTTP_CREATED);
        }

        if ($toolId) {
            return redirect()
                ->route('admin.tools.edit', $toolId)
                ->withInput(['card_image' => $mediaValue])
                ->with('success', 'Image uploaded and selected. Click Save to apply it on /tools.');
        }

        return redirect()
            ->route('admin.tools.card-images', ['selected' => $mediaValue])
            ->with('success', 'Image uploaded. Open a tool edit form to select it.');
    }

    public function cardImageOptions(Request $request): JsonResponse
    {
        $this->authorizeToolRegistry('tools.all');

        $tool = null;
        if ($request->filled('tool')) {
            $tool = Tool::query()->find($request->integer('tool'));
        }

        $slug = $tool?->slug ?? (string) $request->query('slug', '');
        $icon = $tool ? app(ToolsCatalog::class)->iconKey($tool) : (string) $request->query('icon', 'leaf');
        $selected = (string) $request->query('selected', $tool?->card_image ?? '');

        return response()->json([
            'options' => ToolIllustration::adminOptions($selected, $slug, $icon),
            'preview' => ToolIllustration::resolveSrc($selected !== '' ? $selected : null, $slug, $icon),
        ]);
    }

    public function destroyCardImage(Request $request): JsonResponse
    {
        $this->authorizeToolRegistry('tools.all');

        $data = $request->validate([
            'value' => ['required', 'string', 'max:255'],
            'tool' => ['nullable', 'integer'],
            'selected' => ['nullable', 'string', 'max:255'],
        ]);

        $value = trim($data['value']);
        if (! ToolIllustration::deleteMediaValue($value)) {
            throw ValidationException::withMessages([
                'value' => 'Only uploaded card images can be removed.',
            ]);
        }

        if (Schema::hasColumn('tools', 'card_image')) {
            Tool::query()->where('card_image', $value)->update(['card_image' => null]);
        }

        $tool = ! empty($data['tool']) ? Tool::query()->find((int) $data['tool']) : null;
        $slug = $tool?->slug ?? '';
        $icon = $tool ? app(ToolsCatalog::class)->iconKey($tool) : 'leaf';
        $selected = (string) ($data['selected'] ?? '');
        if ($selected === $value) {
            $selected = '';
        }

        return response()->json([
            'deleted' => $value,
            'options' => ToolIllustration::adminOptions($selected, $slug, $icon),
            'preview' => ToolIllustration::resolveSrc($selected !== '' ? $selected : null, $slug, $icon),
            'selected' => $selected,
        ]);
    }

    private function validated(Request $request, Tool $tool): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'alpha_dash', 'max:120', Rule::unique('tools', 'slug')->ignore($tool->id)],
            'module_key' => ['required', 'alpha_dash', 'max:60'],
            'tool_category_id' => ['nullable', 'integer', 'exists:tool_categories,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9 _-]+$/'],
            'access_type' => ['required', Rule::in(Tool::ACCESS_TYPES)],
            'status' => ['required', Rule::in(Tool::STATUSES)],
            'display_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'route_name' => ['nullable', 'string', 'max:120'],
            'card_image' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $tool->is_implemented && ! in_array($data['status'], ['coming_soon', 'unavailable'], true)) {
            abort(422, 'Unimplemented tools can only stay Coming Soon or Unavailable.');
        }

        if (! $tool->is_implemented) {
            $data['route_name'] = null;
        }

        if (! $request->exists('card_image') || ! Schema::hasColumn('tools', 'card_image')) {
            unset($data['card_image']);
        } else {
            $value = trim((string) ($data['card_image'] ?? ''));
            if ($value === '' || $value === ToolIllustration::BROWSE_VALUE) {
                $data['card_image'] = null;
            } elseif (! ToolIllustration::isEligible($value)) {
                throw ValidationException::withMessages([
                    'card_image' => 'Choose a listed tool card image or clear the field to use the default.',
                ]);
            } else {
                $data['card_image'] = $value;
            }
        }

        return $data;
    }
}
