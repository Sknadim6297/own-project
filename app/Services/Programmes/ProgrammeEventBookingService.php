<?php

namespace App\Services\Programmes;

use App\Models\AllEvent;
use App\Models\EventBooking;
use App\Models\EventDetail;
use App\Models\EventFAQ;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Shared programme (AllEvent) booking rules for web and mobile APIs. */
class ProgrammeEventBookingService
{
    public const GATEWAY_MIN_PAISE = 100;

    public function isNegativeTotal(float $totalRupees): bool
    {
        return round($totalRupees, 2) < 0.0;
    }

    /** Free only when the server total is exactly zero — not below gateway minimum, not negative. */
    public function isGenuinelyFree(float $totalRupees): bool
    {
        return round($totalRupees, 2) === 0.0;
    }

    public function invalidTotalResponse(): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => 'Invalid programme price.'], 422);
    }

    public function isOnlinePayable(int $paise): bool
    {
        return $paise >= self::GATEWAY_MIN_PAISE;
    }

    public function totalPaise(float $totalRupees): int
    {
        return (int) round($totalRupees * 100);
    }

    public function approvedEvent(int $id): ?AllEvent
    {
        return AllEvent::query()
            ->with(['professional', 'eventDetails'])
            ->where('status', 'approved')
            ->whereKey($id)
            ->first();
    }

    public function programmeEnded(AllEvent $event): bool
    {
        if (! filled($event->date)) {
            return false;
        }
        try {
            return Carbon::parse($event->date)->startOfDay()->lt(Carbon::today());
        } catch (\Throwable) {
            return false;
        }
    }

    public function hasActiveBooking(User $user, AllEvent $event): bool
    {
        return EventBooking::query()
            ->where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->where('payment_status', 'success')
            ->exists();
    }

    public function eligibilityBlock(User $user, AllEvent $event): ?JsonResponse
    {
        if (! config('yuktione.programmes_enabled', true)) {
            return response()->json(['status' => 'error', 'message' => 'Programmes are not available right now.'], 403);
        }
        if ($this->programmeEnded($event)) {
            return response()->json(['status' => 'error', 'message' => 'This programme has already taken place.'], 422);
        }
        if ($this->hasActiveBooking($user, $event)) {
            return response()->json(['status' => 'error', 'message' => 'You already have a booking for this programme.'], 409);
        }

        return null;
    }

    /**
     * @param  array{persons: int, phone: string, type?: string|null, location?: string|null}  $data
     * @return array<string, mixed>
     */
    public function bookingSnapshot(AllEvent $event, array $data): array
    {
        /** @var EventDetail|null $detail */
        $detail = $event->eventDetails->first();
        $mode = $detail?->event_mode;
        $venue = filled($detail?->city) ? $detail->city : null;
        $unitPrice = round((float) ($event->starting_fees ?? $detail?->starting_fees ?? 0), 2);
        if ($unitPrice < 0) {
            throw new \InvalidArgumentException('negative_unit_price');
        }
        $persons = max(1, (int) $data['persons']);
        $totalPrice = round($unitPrice * $persons, 2);
        if ($this->isNegativeTotal($totalPrice)) {
            throw new \InvalidArgumentException('negative_total_price');
        }
        $eventDate = filled($event->date)
            ? Carbon::parse($event->date)->format('d-m-Y')
            : ($detail?->starting_date?->format('d-m-Y') ?? now()->format('d-m-Y'));

        return [
            'event_id' => $event->id,
            'event_name' => $event->heading,
            'location' => $data['location'] ?? $venue ?? ($mode === 'online' ? 'Online' : 'To be announced'),
            'type' => $data['type'] ?? ($mode ?: 'offline'),
            'event_date' => $eventDate,
            'phone' => $data['phone'],
            'persons' => $persons,
            'price' => $unitPrice,
            'total_price' => $totalPrice,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function confirmFreeBooking(User $user, AllEvent $event, array $snapshot): EventBooking
    {
        return DB::transaction(function () use ($user, $event, $snapshot) {
            $existing = EventBooking::query()
                ->where('user_id', $user->id)
                ->where('event_id', $event->id)
                ->where('payment_status', 'success')
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $booking = new EventBooking();
            $booking->user_id = $user->id;
            $booking->event_id = $event->id;
            $booking->event_name = $snapshot['event_name'];
            $booking->event_date = $this->normalizedEventDate((string) $snapshot['event_date']);
            $booking->location = $snapshot['location'] ?? '';
            $booking->type = $snapshot['type'] ?? '';
            $booking->persons = $snapshot['persons'] ?? 1;
            $booking->phone = $snapshot['phone'] ?? '';
            $booking->price = $snapshot['price'] ?? 0;
            $booking->total_price = $snapshot['total_price'] ?? 0;
            $booking->payment_status = 'success';
            $booking->order_id = null;
            $booking->razorpay_payment_id = 'free';
            $booking->save();

            return $booking;
        });
    }

    public function normalizedEventDate(string $eventDate): string
    {
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $eventDate, $matches)) {
            return $matches[3].'-'.$matches[2].'-'.$matches[1];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate)) {
            return $eventDate;
        }
        try {
            return Carbon::createFromFormat('d-m-Y', $eventDate)->format('Y-m-d');
        } catch (\Throwable) {
            return now()->format('Y-m-d');
        }
    }

    /** @return list<array{question: string, answer: string}> */
    public function faqItems(): array
    {
        $items = [];
        foreach (EventFAQ::query()->latest()->get() as $row) {
            foreach ([1, 2, 3, 4] as $index) {
                $question = $row->{'question'.$index};
                $answer = $row->{'answer'.$index};
                if (filled($question) && filled($answer)) {
                    $items[] = ['question' => (string) $question, 'answer' => (string) $answer];
                }
            }
        }

        return $items;
    }

    /** @return list<string> */
    public function galleryUrls(?EventDetail $detail): array
    {
        if (! $detail?->event_gallery) {
            return [];
        }
        $raw = $detail->event_gallery;
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }
        if (! is_array($decoded)) {
            return [];
        }

        $urls = [];
        foreach ($decoded as $entry) {
            $url = $this->publicUrl(is_array($entry) ? ($entry[0] ?? null) : $entry);
            if ($url) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    public function publicUrl(mixed $path): ?string
    {
        if (is_array($path)) {
            $path = $path[0] ?? null;
        }
        if (is_string($path)) {
            $trim = trim(str_replace('\\/', '/', $path));
            if (Str::startsWith($trim, ['http://', 'https://'])) {
                return $trim;
            }
            $decoded = json_decode($trim, true);
            if (is_array($decoded)) {
                return $this->publicUrl($decoded[0] ?? null);
            }
            $path = $trim;
        }
        $path = ltrim((string) $path, '/');
        if ($path === '') {
            return null;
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