<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AllEvent;
use App\Models\EventDetail;
use App\Services\ExploreCatalog;
use App\Services\Programmes\ProgrammeEventBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Website “programme events” live in all_events (admin/professional workshops).
 * These are NOT day-based wellness programmes with enrolment progress.
 */
class ProgrammeEventController extends Controller
{
    public function __construct(private readonly ProgrammeEventBookingService $programmes)
    {
    }

    public function show(int $id): JsonResponse
    {
        $programme = AllEvent::query()
            ->with(['professional', 'eventDetails'])
            ->where('status', 'approved')
            ->whereKey($id)
            ->first();

        if (! $programme && ! AllEvent::query()->whereKey($id)->exists()) {
            $detail = EventDetail::query()->whereKey($id)->first();
            if ($detail?->event_id) {
                $programme = AllEvent::query()
                    ->with(['professional', 'eventDetails'])
                    ->where('status', 'approved')
                    ->whereKey($detail->event_id)
                    ->first();
            }
        }

        if (! $programme) {
            return response()->json(['status' => 'error', 'message' => 'Programme not found.'], 404);
        }

        $detail = $programme->eventDetails->first();
        $fee = $programme->starting_fees ?? $detail?->starting_fees;
        $ended = false;
        if (filled($programme->date)) {
            try {
                $ended = \Carbon\Carbon::parse($programme->date)->startOfDay()->lt(\Carbon\Carbon::today());
            } catch (\Throwable) {
                $ended = false;
            }
        }

        return response()->json([
            'status' => 'success',
            'programme' => [
                'id' => $programme->id,
                'heading' => $programme->heading,
                'mini_heading' => $programme->mini_heading,
                'short_description' => $programme->short_description,
                'description' => trim((string) ($detail?->event_details ?: $programme->short_description)),
                'date' => $programme->date,
                'time' => $programme->time,
                'starting_fees' => is_numeric($fee) ? (float) $fee : null,
                'currency' => 'INR',
                'free' => is_numeric($fee) && (float) $fee == 0.0,
                'mode' => $detail?->event_mode,
                'city' => $detail?->city,
                'meet_link' => $programme->meet_link,
                'card_image_url' => $this->programmes->publicUrl($programme->card_image),
                'banner_image_url' => $this->programmes->publicUrl($detail?->banner_image),
                'gallery_urls' => $this->programmes->galleryUrls($detail),
                'faqs' => $this->programmes->faqItems(),
                'bookable' => config('yuktione.programmes_enabled', true) && ! $ended,
                'ended' => $ended,
                'professional' => $programme->professional ? [
                    'id' => $programme->professional->id,
                    'name' => $programme->professional->name,
                ] : null,
            ],
        ]);
    }

    public function index(Request $request, ExploreCatalog $catalog): JsonResponse
    {
        $homepageOnly = $request->boolean('homepage');
        $category = trim((string) $request->query('category', ''));

        $query = AllEvent::query()
            ->with(['professional', 'eventDetails'])
            ->where('status', 'approved');

        if ($homepageOnly) {
            // Same source + order as the website home Programmes showcase.
            $query->where('show_on_homepage', true)
                ->whereNotNull('heading')
                ->where('heading', '!=', '')
                ->orderByDesc('date')
                ->orderByDesc('id');
        } else {
            $query->latest();
        }

        if ($category !== '') {
            $catalog->constrainProgrammesToCategory($query, $category);
        }

        $events = $query->limit($homepageOnly ? 6 : 24)->get()->map(function (AllEvent $event) {
            return [
                'id' => $event->id,
                'heading' => $event->heading,
                'mini_heading' => $event->mini_heading,
                'short_description' => $event->short_description,
                'date' => $event->date,
                'time' => $event->time,
                'starting_fees' => is_numeric($event->starting_fees) ? (float) $event->starting_fees : null,
                'currency' => 'INR',
                'show_on_homepage' => (bool) $event->show_on_homepage,
                'card_image' => $event->card_image,
                'card_image_url' => $this->publicUrl($event->card_image),
                'kind' => 'website_event',
                'enrolment_supported' => false,
                'progress_supported' => false,
                'mobile_note' => 'Website event listing only. Day-based programme enrolment is not available in the database.',
                'professional' => $event->professional ? [
                    'id' => $event->professional->id,
                    'name' => $event->professional->name,
                ] : null,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'programmes_backend' => 'all_events',
            'day_based_programmes_available' => false,
            'events' => $events,
        ]);
    }

    private function publicUrl(?string $path): ?string
    {
        $path = ltrim((string) $path, '/');
        if ($path === '') {
            return null;
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }
        if (Str::startsWith($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }
        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        return asset('storage/'.$path);
    }
}
