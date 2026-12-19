<?php

namespace App\Services\Dashboard;

use App\Models\Availability;
use App\Models\Booking;
use App\Models\Professional;
use App\Models\ProfessionalOtherInformation;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Support\Experts\ExpertEligibility;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Professional website dashboard figures. API summary uses the same queries
 * and OperationalDashboard calculations so mobile and website stay in parity.
 */
class ProfessionalDashboardStats
{
    public function __construct(
        private readonly OperationalDashboard $dashboard,
        private readonly ExpertEligibility $eligibility,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function for(Professional $professional, ?string $origin = null): array
    {
        $professional->loadMissing('profile');
        $professionalId = (int) $professional->id;
        $today = Carbon::today();
        $yesterday = Carbon::now()->subDay();

        $bookingsQuery = Booking::where('professional_id', $professionalId);
        $totalBookings = (clone $bookingsQuery)->count();
        $newBookings = (clone $bookingsQuery)->where('created_at', '>=', $yesterday)->count();
        $activeClients = (clone $bookingsQuery)->distinct('user_id')->count('user_id');

        $marginRate = (float) ($professional->margin ?? 20);
        $actualEarnings = $this->dashboard->capturedAmount($professionalId) * ((100 - $marginRate) / 100);
        $earningsChange = $this->dashboard->earningsChangePercent($professionalId, $marginRate);

        $pendingAppointments = Booking::where('professional_id', $professionalId)
            ->whereHas('timedates', fn ($query) => $query->where('status', 'pending'))
            ->with(['timedates' => fn ($query) => $query->where('status', 'pending')->orderBy('date')])
            ->get();
        $pendingCount = $pendingAppointments->sum(fn ($booking) => $booking->timedates->count());

        $todayPendingAppointments = Booking::where('professional_id', $professionalId)
            ->whereHas('timedates', fn ($query) => $query->where('status', 'pending')->where('date', $today->format('Y-m-d')))
            ->with(['timedates' => fn ($query) => $query->where('status', 'pending')->where('date', $today->format('Y-m-d'))])
            ->get();
        $todayPendingCount = $todayPendingAppointments->sum(fn ($booking) => $booking->timedates->count());

        $futurePendingAppointments = Booking::where('professional_id', $professionalId)
            ->whereHas('timedates', fn ($query) => $query->where('status', 'pending')->where('date', '>', $today->format('Y-m-d')))
            ->with(['timedates' => fn ($query) => $query->where('status', 'pending')->where('date', '>', $today->format('Y-m-d'))])
            ->get();
        $futurePendingCount = $futurePendingAppointments->sum(fn ($booking) => $booking->timedates->count());

        $hasServices = ProfessionalService::where('professional_id', $professionalId)->exists();
        $hasRates = Rate::where('professional_id', $professionalId)->exists();
        $hasAvailability = Availability::where('professional_id', $professionalId)->exists();
        $hasRequestedServices = ProfessionalOtherInformation::where('professional_id', $professionalId)->exists();

        $serviceRequestMargin = (float) ($professional->service_request_margin ?? 10);
        $negotiationOffset = (float) ($professional->service_request_offset ?? 20);

        $status = strtolower(trim((string) $professional->status));
        $active = (bool) $professional->active;
        $bookingEligible = $this->eligibility->isPubliclyVisible($professional)
            && $this->eligibility->bookingBlockReason($professional) === null;
        $bookingBlockReason = $this->eligibility->bookingBlockReason($professional);
        $previewBanner = $this->eligibility->previewBanner($professional);

        $approvalLabel = match (true) {
            $status === 'accepted' && $active => 'Profile approved',
            $status === 'accepted' && ! $active => 'Account suspended',
            $status === 'rejected' => 'Profile rejected',
            $status === 'pending' => 'Pending approval',
            default => 'Application status unavailable',
        };

        $photoPath = $professional->profile?->photo;
        $photoUrl = $this->photoUrl(is_string($photoPath) ? $photoPath : null, $origin);

        return [
            'professional' => [
                'id' => $professionalId,
                'name' => (string) $professional->name,
                'email' => (string) $professional->email,
                'status' => $status,
                'active' => $active,
                'approval_label' => $approvalLabel,
                'photo' => $photoPath,
                'photo_url' => $photoUrl,
            ],
            'eligibility' => [
                'approved' => $status === 'accepted',
                'active' => $active,
                'booking_eligible' => $bookingEligible,
                'publicly_visible' => $this->eligibility->isPubliclyVisible($professional),
                'booking_block_reason' => $bookingBlockReason,
                'preview_label' => $previewBanner['label'] ?? null,
                'preview_detail' => $previewBanner['detail'] ?? null,
            ],
            'counts' => [
                'total_bookings' => $totalBookings,
                'new_bookings_24h' => $newBookings,
                'active_clients' => $activeClients,
                'pending_sessions' => $pendingCount,
                'pending_sessions_today' => $todayPendingCount,
                'pending_sessions_upcoming' => $futurePendingCount,
            ],
            'earnings' => [
                'amount' => $actualEarnings,
                'currency' => 'INR',
                'current_month' => $earningsChange['current'],
                'previous_month' => $earningsChange['previous'],
                'change_percent' => $earningsChange['change'],
                'has_previous_month' => $earningsChange['previous'] > 0,
            ],
            'setup' => [
                'has_services' => $hasServices,
                'has_rates' => $hasRates,
                'has_availability' => $hasAvailability,
                'has_requested_services' => $hasRequestedServices,
                'complete' => $hasServices && $hasRates && $hasAvailability && $hasRequestedServices,
            ],
            'margins' => [
                'main' => $marginRate,
                'service_request' => $serviceRequestMargin,
                'negotiation_offset' => $negotiationOffset,
            ],
        ];
    }

    public function pruneExpiredNotifications(Professional $professional): void
    {
        $professional->notifications()
            ->where('created_at', '<', Carbon::now()->subDays(30))
            ->delete();
    }

    private function photoUrl(?string $path, ?string $origin): ?string
    {
        $path = ltrim((string) $path, '/');
        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $relative = str_starts_with($path, 'storage/') ? substr($path, strlen('storage/')) : $path;
        $exists = file_exists(public_path('storage/'.$relative))
            || Storage::disk('public')->exists($relative)
            || file_exists(public_path($relative));

        if (! $exists) {
            return null;
        }

        $assetPath = file_exists(public_path('storage/'.$relative)) || Storage::disk('public')->exists($relative)
            ? 'storage/'.$relative
            : $relative;

        if ($origin) {
            return rtrim($origin, '/').'/'.$assetPath;
        }

        return asset($assetPath);
    }
}
