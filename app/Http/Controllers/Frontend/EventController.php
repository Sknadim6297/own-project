<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\AllEvent;
use App\Models\EventDetail;
use App\Models\EventFAQ;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    /**
     * Display approved programmes for the public listing.
     */
    public function index(Request $request): View
    {
        $search = trim(strip_tags((string) $request->query('q', '')));
        $when = (string) $request->query('when', '');
        $mode = strtolower((string) $request->query('event_mode', ''));

        if (! in_array($when, ['upcoming'], true)) {
            $when = '';
        }
        if (! in_array($mode, ['online', 'offline'], true)) {
            $mode = '';
        }

        $programmes = AllEvent::query()
            ->with(['eventDetails', 'professional'])
            ->where('status', 'approved')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('heading', 'like', '%'.$search.'%')
                        ->orWhere('short_description', 'like', '%'.$search.'%')
                        ->orWhere('mini_heading', 'like', '%'.$search.'%')
                        ->orWhereHas('eventDetails', function ($detail) use ($search) {
                            $detail->where('city', 'like', '%'.$search.'%')
                                ->orWhere('event_type', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($when === 'upcoming', function ($query) {
                $query->whereDate('date', '>=', Carbon::today()->toDateString());
            })
            ->when($mode !== '', function ($query) use ($mode) {
                $query->whereHas('eventDetails', function ($detail) use ($mode) {
                    $detail->where('event_mode', $mode);
                });
            })
            ->get()
            ->sortBy(function (AllEvent $programme) {
                $date = $this->programmeDate($programme);
                if (! $date) {
                    return [2, 0];
                }

                $isPast = $date->copy()->startOfDay()->lt(Carbon::today());

                return [$isPast ? 1 : 0, $isPast ? -$date->timestamp : $date->timestamp];
            })
            ->values();

        return view('frontend.sections.programmes', [
            'programmes' => $programmes,
            'search' => $search,
            'when' => $when,
            'mode' => $mode,
        ]);
    }

    /**
     * Display one approved programme. Unpublished records stay hidden.
     */
    public function show(int|string $id): View
    {
        $programme = AllEvent::query()
            ->with(['eventDetails', 'professional'])
            ->where('status', 'approved')
            ->whereKey($id)
            ->first();

        // Legacy detail ids are accepted only when that number is not an AllEvent id.
        // An unpublished programme must 404 instead of resolving to a different record.
        if (! $programme && ! AllEvent::query()->whereKey($id)->exists()) {
            $detail = EventDetail::query()->whereKey($id)->first();
            if ($detail?->event_id) {
                $programme = AllEvent::query()
                    ->with(['eventDetails', 'professional'])
                    ->where('status', 'approved')
                    ->whereKey($detail->event_id)
                    ->first();
            }
        }

        if (! $programme) {
            abort(404, 'Programme not found');
        }

        return view('frontend.sections.programme-detail', [
            'programme' => $programme,
            'eventDetail' => $programme->eventDetails->first(),
            'eventfaqs' => EventFAQ::query()->latest()->get(),
        ]);
    }

    private function programmeDate(AllEvent $programme): ?Carbon
    {
        if (! filled($programme->date)) {
            return null;
        }

        try {
            return Carbon::parse($programme->date);
        } catch (\Throwable) {
            return null;
        }
    }
}
