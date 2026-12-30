<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\CategoryCatalog;
use App\Services\CategoryEnquiryWhatsApp;
use App\Services\CategoryHub;
use App\Services\ExploreCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Request $request, CategoryHub $hub, CategoryEnquiryWhatsApp $categoryEnquiryWhatsApp): View
    {
        $q = trim(strip_tags((string) $request->query('q', '')));
        $categories = $hub->list($q);

        return view('frontend.sections.categories-index', [
            'categories' => $categories,
            'q' => $q,
            'categoryEnquiryWhatsApp' => $categoryEnquiryWhatsApp,
        ]);
    }

    public function show(Request $request, string $category, CategoryHub $hub, CategoryCatalog $catalog): View|RedirectResponse
    {
        if ($catalog->shouldRedirectPublicCategoryToIndex($category)) {
            return redirect()->route('categories.index', [], 301);
        }

        $canonical = $catalog->publicHubSlug($category);
        if ($canonical === null) {
            abort(404);
        }

        if ($canonical !== $category) {
            return redirect()->route('categories.show', [
                'category' => $canonical,
                'tab' => $request->query('tab', 'experts'),
            ], 301);
        }

        $tab = (string) $request->query('tab', 'experts');
        $payload = $hub->show($canonical, $tab);

        return view('frontend.sections.category-show', $payload);
    }

    /**
     * Preserve old Explore bookmarks: /gridlisting → All Categories,
     * /gridlisting?category=slug → category detail.
     */
    public function legacyExploreRedirect(Request $request, ExploreCatalog $explore, CategoryCatalog $catalog): RedirectResponse
    {
        $category = (string) $request->query('category', '');

        if ($category === '' || (
            ! array_key_exists($category, ExploreCatalog::CATEGORIES)
            && $catalog->canonicalizeSlug($category) === null
        )) {
            $browse = $explore->browse($request);
            $category = (string) ($browse['filters']['category'] ?? '');
        }

        $canonical = $catalog->publicHubSlug($category) ?? '';

        if ($canonical !== '') {
            $tab = (string) $request->query('type', 'tools');
            if ($tab === 'experts') {
                $tab = 'experts';
            } elseif ($tab === 'programmes') {
                $tab = 'programmes';
            } else {
                $tab = 'tools';
            }

            return redirect()->route('categories.show', [
                'category' => $canonical,
                'tab' => $tab,
            ], 301);
        }

        return redirect()->route('categories.index', $request->only('q'), 301);
    }
}
