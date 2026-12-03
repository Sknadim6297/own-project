<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Service;

class ServiceController extends Controller
{
    public function show(Service $service)
    {
        $service->load('detail');

        // Excel Row 15: business consulting is linked to career counselling.
        if ($service->slug === 'business-consulting') {
            $career = Service::query()->where('slug', 'career-counselling')->first();
            if ($career) {
                return redirect()->route('service.show', $career, 301);
            }
        }

        // Detail CMS content is optional; without it send users to Explore for that service.
        if (!$service->detail) {
            return redirect()
                ->route('gridlisting', ['service' => $service->slug])
                ->with('info', 'Detailed service page is not available yet. Browse matching experts instead.');
        }

        $services = Service::latest()->get();

        $metaTitle = $service->meta_title ?: $service->name . ' - Professional Services';
        $metaDescription = $service->meta_description ?: 'Find professional ' . strtolower($service->name) . ' services. Connect with verified experts and book appointments easily.';

        return view('frontend.sections.service', compact('service', 'services', 'metaTitle', 'metaDescription'));
    }
}
