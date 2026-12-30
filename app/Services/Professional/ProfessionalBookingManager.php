<?php

namespace App\Services\Professional;

use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\BookingTimedate;
use App\Models\McqAnswer;
use App\Models\Professional;
use App\Services\Dashboard\ProfessionalDashboardStats;
use App\Services\ReferAndEarn\ReferralPurchaseQualification;
use App\Services\YuktiRewards\YuktiCustomerRewardHooks;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ProfessionalBookingManager
{
    public function __construct(
        private readonly ProfessionalDashboardStats $dashboard,
        private readonly YuktiCustomerRewardHooks $rewards,
        private readonly ReferralPurchaseQualification $referrals,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listPayload(Request $request, Professional $professional): array
    {
        $query = $this->filteredQuery($request, $professional);
        $perPage = min(max((int) $request->input('per_page', 15), 1), 50);
        $page = $query->orderByDesc('booking_date')->paginate($perPage)->withQueryString();

        $unreadByBooking = BookingChat::query()
            ->whereIn('booking_id', $page->getCollection()->pluck('id'))
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->selectRaw('booking_id, count(*) as unread')
            ->groupBy('booking_id')
            ->pluck('unread', 'booking_id');

        return [
            'bookings' => $page->getCollection()
                ->map(fn (Booking $booking) => [
                    ...$this->presentListItem($booking),
                    'chat_unread_count' => (int) ($unreadByBooking[$booking->id] ?? 0),
                ])
                ->values()
                ->all(),
            'plan_types' => Booking::where('professional_id', $professional->id)
                ->whereNotNull('plan_type')
                ->where('plan_type', '!=', '')
                ->distinct()
                ->orderBy('plan_type')
                ->pluck('plan_type')
                ->values()
                ->all(),
            'statuses' => ['pending', 'completed'],
            'has_any_bookings' => Booking::where('professional_id', $professional->id)->exists(),
            'counts' => $this->dashboard->for($professional)['counts'],
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ];
    }

    public function filteredQuery(Request $request, Professional $professional)
    {
        $query = Booking::with('timedates')->where('professional_id', $professional->id);

        if ($request->filled('search_name')) {
            $search = (string) $request->input('search_name');
            $query->where(function ($inner) use ($search) {
                $inner->where('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('service_name', 'like', '%'.$search.'%')
                    ->orWhere('remarks', 'like', '%'.$search.'%');
            });
        }
        if ($request->filled('search_date_from') && $request->filled('search_date_to')) {
            $query->whereBetween('booking_date', [$request->input('search_date_from'), $request->input('search_date_to')]);
        } elseif ($request->filled('search_date_from')) {
            $query->where('booking_date', '>=', $request->input('search_date_from'));
        } elseif ($request->filled('search_date_to')) {
            $query->where('booking_date', '<=', $request->input('search_date_to'));
        }
        if ($request->filled('plan_type')) {
            $query->where('plan_type', $request->input('plan_type'));
        }
        if ($request->filled('status')) {
            if ($request->input('status') === 'completed') {
                $query->whereHas('timedates', function ($inner) {
                    $inner->where('status', 'completed');
                }, '=', \Illuminate\Support\Facades\DB::raw('(select count(*) from booking_timedates where booking_timedates.booking_id = bookings.id)'));
            } elseif ($request->input('status') === 'pending') {
                $query->whereHas('timedates', function ($inner) {
                    $inner->where('status', 'pending')->orWhereNull('status');
                });
            }
        }

        return $query;
    }

    public function findOwned(Professional $professional, int $bookingId): Booking
    {
        $booking = Booking::with(['timedates', 'customer', 'service', 'subService'])
            ->where('professional_id', $professional->id)
            ->where('id', $bookingId)
            ->first();
        if (! $booking) {
            throw new ProfessionalModuleException('Booking not found.', 404);
        }

        return $booking;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentListItem(Booking $booking): array
    {
        $timedates = $booking->timedates ?? collect();
        $today = Carbon::today();
        $next = $timedates
            ->filter(fn ($timedate) => strtolower((string) $timedate->status) !== 'completed'
                && ! BookingTimedate::isReleasedStatus($timedate->status)
                && Carbon::parse($timedate->date)->startOfDay()->gte($today))
            ->sortBy('date')
            ->first();
        $status = $this->displayStatus($booking);

        return [
            'id' => $booking->id,
            'customer_name' => $booking->customer_name,
            'customer_email' => $booking->customer_email,
            'service_name' => $booking->service_name,
            'sub_service_name' => $booking->sub_service_name,
            'plan_type' => $booking->plan_type,
            'session_type' => $booking->session_type,
            'booking_date' => $booking->booking_date,
            'time_slot' => $booking->time_slot,
            'next_session_date' => $next?->date,
            'next_session_slot' => $next?->time_slot,
            'amount' => $booking->amount !== null ? (float) $booking->amount : null,
            'payment_status' => $booking->payment_status,
            'is_mock_payment' => (bool) $booking->is_mock_payment,
            'status' => $status,
            'status_label' => $this->statusLabel($status),
            'sessions_total' => $timedates->count(),
            'sessions_completed' => $timedates->filter(fn ($timedate) => $timedate->status === 'completed')->count(),
            'meeting_link' => $this->meetingLink($booking),
            'remarks' => $booking->remarks,
            'professional_document' => $this->documentMeta($booking->professional_documents),
            'customer_documents' => $this->customerDocumentMeta($booking),
            'chat_available' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentDetails(Booking $booking): array
    {
        $booking->loadMissing(['timedates', 'customer', 'service', 'subService']);
        $bookingLocked = in_array(strtolower((string) $booking->status), ['cancelled', 'canceled', 'refunded', 'failed'], true);

        return [
            ...$this->presentListItem($booking),
            'customer_phone' => $booking->customer_phone,
            'booking_status' => $booking->status,
            'payment' => [
                'amount' => $booking->amount !== null ? (float) $booking->amount : null,
                'base_amount' => $booking->base_amount !== null ? (float) $booking->base_amount : null,
                'cgst_amount' => $booking->cgst_amount !== null ? (float) $booking->cgst_amount : null,
                'sgst_amount' => $booking->sgst_amount !== null ? (float) $booking->sgst_amount : null,
                'igst_amount' => $booking->igst_amount !== null ? (float) $booking->igst_amount : null,
                'paid_amount' => $booking->paid_amount !== null ? (float) $booking->paid_amount : null,
                'payment_status' => $booking->payment_status,
                'paid_status' => $booking->paid_status,
                'payment_method' => $booking->payment_method,
                'transaction_id' => $booking->transaction_id,
                'payment_id' => $booking->payment_id,
            ],
            'history' => [
                'reschedule_count' => (int) ($booking->reschedule_count ?? 0),
                'original_date' => $booking->original_date,
                'original_time_slot' => $booking->original_time_slot,
                'reschedule_reason' => $booking->reschedule_reason,
                'reschedule_requested_at' => $booking->reschedule_requested_at,
                'reschedule_approved_at' => $booking->reschedule_approved_at,
                'remarks_for_professional' => $booking->remarks_for_professional,
            ],
            'can_update_sessions' => ! $bookingLocked,
            'sessions' => $booking->timedates->sortBy('date')->map(function (BookingTimedate $timedate) use ($bookingLocked) {
                $slots = array_values(array_filter(array_map('trim', explode(',', (string) $timedate->time_slot))));

                return [
                    'id' => $timedate->id,
                    'date' => $timedate->date,
                    'time_slot' => $slots,
                    'status' => $timedate->status ?: 'pending',
                    'remarks' => $timedate->remarks,
                    'meeting_link' => $timedate->meeting_link,
                    'can_update' => ! $bookingLocked && ! BookingTimedate::isReleasedStatus($timedate->status),
                ];
            })->values()->all(),
            'allowed_session_statuses' => ['pending', 'completed'],
            'prepaid' => $this->prepaidLifecyclePayload($booking),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function prepaidLifecyclePayload(Booking $booking): array
    {
        $entitlements = app(\App\Services\Booking\PrepaidSessionEntitlementService::class);
        $enabled = \App\Support\Booking\PrepaidEntitlementPolicy::proAdminEnabled();
        $slot = $booking->timedates?->sortBy('date')->first();
        $windowEnded = $slot
            ? now(\App\Support\Booking\PrepaidEntitlementPolicy::timezone())->gte(
                $entitlements->sessionEndsAt((string) $slot->date, (string) $slot->time_slot)
            )
            : false;
        $processed = filled($booking->plan_cancel_outcome) || $booking->plan_no_show_recorded_at !== null;

        return [
            'enabled' => $enabled,
            'is_plan_session' => (bool) $booking->session_plan_purchase_id,
            'session_plan_index' => $booking->session_plan_index,
            'entitlement' => $entitlements->entitlementPresentation($booking),
            'can_cancel_session' => $enabled && $booking->session_plan_purchase_id && ! $processed
                && $slot && ! \App\Models\BookingTimedate::isReleasedStatus($slot->status),
            'can_record_no_show' => $enabled && $booking->session_plan_purchase_id && ! $processed
                && $slot && ! \App\Models\BookingTimedate::isReleasedStatus($slot->status) && $windowEnded,
        ];
    }

    /**
     * Website details modal payload.
     *
     * @return list<array<string, mixed>>
     */
    public function websiteDates(Booking $booking): array
    {
        return $booking->timedates->map(function (BookingTimedate $timedate) {
            return [
                'date' => $timedate->date,
                'time_slot' => explode(',', (string) $timedate->time_slot),
                'status' => $timedate->status ?? 'Pending',
                'remarks' => $timedate->remarks,
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function questionnaire(Professional $professional, int $bookingId): array
    {
        $booking = $this->findOwned($professional, $bookingId);
        $answers = McqAnswer::with('serviceMcq')
            ->where('booking_id', $booking->id)
            ->where('user_id', $booking->user_id)
            ->get();

        if ($answers->isEmpty() && $booking->service_id) {
            $answers = McqAnswer::with('serviceMcq')
                ->where('user_id', $booking->user_id)
                ->where('service_id', $booking->service_id)
                ->whereNull('booking_id')
                ->orderByDesc('created_at')
                ->get();
        }

        if ($answers->isEmpty()) {
            return [
                'success' => false,
                'message' => 'No MCQ questionnaire answers found for this booking. The customer may not have filled out the questionnaire yet.',
                'answers' => [],
                'booking_details' => $this->questionnaireBookingDetails($booking, 0),
            ];
        }

        $formatted = $answers->map(function (McqAnswer $answer) {
            $questionText = $answer->serviceMcq?->question ?: ($answer->question ?: 'Question not found');
            $answerText = $answer->selected_answer ?: ($answer->other_answer ?: ($answer->answer ?: 'No answer provided'));

            return [
                'question' => $questionText,
                'answer' => $answerText,
                'question_type' => $answer->serviceMcq?->question_type ?: 'text',
                'service_id' => $answer->service_id,
                'user_id' => $answer->user_id,
                'booking_id' => $answer->booking_id,
                'created_at' => $answer->created_at?->format('Y-m-d H:i:s'),
            ];
        })->values();

        return [
            'success' => true,
            'answers' => $formatted->all(),
            'booking_details' => $this->questionnaireBookingDetails($booking, $formatted->count()),
        ];
    }

    public function uploadDocument(Request $request, Professional $professional, int $bookingId): array
    {
        $request->validate([
            'document' => 'required|mimes:pdf|max:2048',
        ]);

        $booking = $this->findOwned($professional, $bookingId);
        $file = $request->file('document');
        if (! $file instanceof UploadedFile) {
            throw new ProfessionalModuleException('No document was uploaded.', 422);
        }

        $oldPath = $booking->professional_documents;
        $wasUpdate = filled($oldPath);
        $filename = time().'_'.uniqid().'_'.str_replace(' ', '_', $file->getClientOriginalName());
        $filePath = $file->storeAs('uploads/documents', $filename, 'public');
        if (! $filePath) {
            throw new ProfessionalModuleException('The document could not be stored. Your existing document was kept.', 500);
        }

        try {
            $booking->professional_documents = $filePath;
            $booking->save();
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($filePath);
            throw new ProfessionalModuleException('The document could not be saved. Your existing document was kept.', 500);
        }

        if ($wasUpdate && $oldPath !== $filePath && ! str_contains((string) $oldPath, '..')) {
            Storage::disk('public')->delete($oldPath);
        }

        return [
            'success' => true,
            'message' => 'Document '.($wasUpdate ? 'updated' : 'uploaded').' successfully!',
            'file_path' => $filePath,
            'booking' => $this->presentDetails($booking->fresh(['timedates'])),
        ];
    }

    public function downloadDocument(Professional $professional, int $bookingId, string $kind, ?int $index = null): BinaryFileResponse|Response
    {
        $booking = $this->findOwned($professional, $bookingId);
        $path = null;
        if ($kind === 'professional') {
            $path = $booking->professional_documents;
        } elseif ($kind === 'customer') {
            $documents = $this->customerPaths($booking);
            $path = $documents[$index ?? 0] ?? null;
        }

        if (! is_string($path) || $path === '' || str_contains($path, '..')) {
            throw new ProfessionalModuleException('Document not found.', 404);
        }
        if (! Storage::disk('public')->exists($path)) {
            throw new ProfessionalModuleException('Document not found.', 404);
        }

        return Storage::disk('public')->download($path, basename($path));
    }

    /**
     * @return array<string, mixed>
     */
    public function updateStatus(Request $request, Professional $professional): array
    {
        $validated = $request->validate([
            'booking_id' => 'required|integer',
            'date' => 'required|date',
            'slot' => 'required|string',
            'remarks' => 'nullable|string',
            'status' => 'required|in:completed,pending',
        ]);

        $booking = $this->findOwned($professional, (int) $validated['booking_id']);
        if (in_array(strtolower((string) $booking->status), ['cancelled', 'canceled', 'refunded', 'failed'], true)) {
            throw new ProfessionalModuleException('This booking can no longer be updated.', 422);
        }

        $timedate = BookingTimedate::where('booking_id', $booking->id)
            ->where('date', $validated['date'])
            ->first();
        if (! $timedate) {
            throw new ProfessionalModuleException('Time slot not found.', 404);
        }
        if (BookingTimedate::isReleasedStatus($timedate->status)) {
            throw new ProfessionalModuleException('Cancelled sessions cannot be updated.', 422);
        }

        $slots = array_map('trim', explode(',', (string) $timedate->time_slot));
        if (! in_array(trim($validated['slot']), $slots, true)) {
            throw new ProfessionalModuleException('Slot not found in booking.', 422);
        }

        $alreadyCompleted = strtolower((string) $timedate->status) === 'completed';
        $timedate->status = $validated['status'];
        $timedate->remarks = $validated['remarks'] ?? null;
        $timedate->save();

        $booking = $booking->fresh(['timedates']);
        $newlyCompleted = $validated['status'] === 'completed' && ! $alreadyCompleted;
        if ($newlyCompleted) {
            $mcqAnswers = McqAnswer::where('user_id', $booking->user_id)
                ->where('service_id', $booking->service_id)
                ->whereNull('booking_id')
                ->get();
            foreach ($mcqAnswers as $answer) {
                $answer->booking_id = $booking->id;
                $answer->save();
            }
        }

        $allCompleted = $booking->timedates->isNotEmpty()
            && $booking->timedates->every(fn ($td) => strtolower((string) $td->status) === 'completed');
        $entitlements = app(\App\Services\Booking\PrepaidSessionEntitlementService::class);
        if ($newlyCompleted && $allCompleted && (string) $booking->payment_status === 'paid'
            && ! $entitlements->shouldSkipCompletionRewards($booking)) {
            try {
                $this->rewards->onExpertBookingFullyCompleted((int) $booking->id);
            } catch (\Throwable $exception) {
                Log::error('Expert referral hook failed after session completion.', [
                    'booking_id' => $booking->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
            try {
                $this->referrals->recordCompletedBooking((int) $booking->id);
            } catch (\Throwable $exception) {
                Log::warning('Refer & Earn booking completion evidence could not be recorded.', [
                    'booking_id' => $booking->id,
                    'exception_type' => $exception::class,
                ]);
            }
        }

        return [
            'success' => true,
            'message' => 'Booking status updated successfully.',
            'booking' => $this->presentDetails($booking->fresh(['timedates'])),
            'counts' => $this->dashboard->for($professional->fresh(['profile']))['counts'],
        ];
    }

    public function displayStatus(Booking $booking): string
    {
        $bookingStatus = strtolower((string) $booking->status);
        if (in_array($bookingStatus, ['cancelled', 'canceled', 'refunded', 'failed'], true)) {
            return $bookingStatus === 'canceled' ? 'cancelled' : $bookingStatus;
        }

        $timedates = $booking->timedates ?? collect();
        if ($timedates->isNotEmpty() && $timedates->every(fn ($timedate) => strtolower((string) $timedate->status) === 'completed')) {
            return 'completed';
        }
        if ($timedates->contains(fn ($timedate) => BookingTimedate::isReleasedStatus($timedate->status))
            && $timedates->every(fn ($timedate) => BookingTimedate::isReleasedStatus($timedate->status) || strtolower((string) $timedate->status) === 'completed')) {
            return 'cancelled';
        }

        $hasUpcoming = $timedates->contains(function ($timedate) {
            $pending = in_array(strtolower((string) ($timedate->status ?: 'pending')), ['pending', ''], true);

            return $pending && Carbon::parse($timedate->date)->startOfDay()->gte(Carbon::today());
        });

        return $hasUpcoming ? 'upcoming' : 'pending';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'completed' => 'Completed',
            'upcoming' => 'Upcoming',
            'cancelled' => 'Cancelled',
            'refunded' => 'Refunded',
            'failed' => 'Failed',
            default => 'Pending',
        };
    }

    private function meetingLink(Booking $booking): ?string
    {
        if (filled($booking->meeting_link)) {
            return (string) $booking->meeting_link;
        }
        $fromSlot = $booking->timedates?->first(fn ($timedate) => filled($timedate->meeting_link));

        return $fromSlot?->meeting_link;
    }

    /**
     * @return array{name: string, available: bool}|null
     */
    private function documentMeta(?string $path): ?array
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        return [
            'name' => basename($path),
            'available' => Storage::disk('public')->exists($path),
        ];
    }

    /**
     * @return list<array{index: int, name: string, available: bool}>
     */
    private function customerDocumentMeta(Booking $booking): array
    {
        return collect($this->customerPaths($booking))->values()->map(fn (string $path, int $index) => [
            'index' => $index,
            'name' => basename($path),
            'available' => Storage::disk('public')->exists($path),
        ])->all();
    }

    /**
     * @return list<string>
     */
    private function customerPaths(Booking $booking): array
    {
        return collect(explode(',', (string) $booking->customer_document))
            ->map(fn ($path) => trim($path))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function questionnaireBookingDetails(Booking $booking, int $count): array
    {
        return [
            'service_name' => $booking->service_name ?? ($booking->service?->name ?? 'Unknown Service'),
            'sub_service_name' => $booking->sub_service_name ?? $booking->subService?->name,
            'customer_name' => $booking->customer_name ?? ($booking->customer?->name ?? 'Unknown Customer'),
            'booking_date' => $booking->booking_date,
            'answers_count' => $count,
        ];
    }
}
