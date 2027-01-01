<?php

namespace App\Services\Dashboard;

use App\Models\AdditionalService;
use App\Models\AllEvent;
use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Support\Professional\ProfessionalLifecycle;
use App\Models\Tool;
use App\Models\User;
use App\Services\Catalogue\CatalogueAdminDashboardMetrics;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Live dashboard counts. A booking row is counted once.
 * Session counts are separate and only used where the label says sessions.
 * Captured revenue is payment_status=paid, or paid_status=paid from admin/legacy
 * billing. payment_status=failed is never captured, even if paid_status was marked paid.
 * Unpaid pending rows (paid_status unpaid/null and payment_status pending) stay out.
 */
class OperationalDashboard
{
    public function capturedBookings(?int $professionalId = null): Builder
    {
        $query = Booking::query()->realFinancial();
        if ($professionalId !== null) {
            $query->where('professional_id', $professionalId);
        }

        $query->where(function (Builder $payment) {
            $payment->where('payment_status', 'paid')
                ->orWhere(function (Builder $legacy) {
                    $legacy->where('paid_status', 'paid')
                        ->where(function (Builder $status) {
                            $status->whereNull('payment_status')
                                ->orWhere('payment_status', '!=', 'failed');
                        });
                });
        });

        if (\Illuminate\Support\Facades\Schema::hasColumn($query->getModel()->getTable(), 'is_prepaid_session')) {
            $query->where(function (Builder $inner) use ($query) {
                $inner->where($query->qualifyColumn('is_prepaid_session'), false)
                    ->orWhereNull($query->qualifyColumn('is_prepaid_session'));
            });
        }

        return $query;
    }

    public function capturedAmount(?int $professionalId = null, ?Carbon $from = null, ?Carbon $to = null): float
    {
        $query = $this->capturedBookings($professionalId);
        if ($from && $to) {
            $query->where(function (Builder $dates) use ($from, $to) {
                $dates->whereBetween('paid_date', [$from->toDateString(), $to->toDateString()])
                    ->orWhere(function (Builder $fallback) use ($from, $to) {
                        $fallback->whereNull('paid_date')
                            ->whereBetween('created_at', [$from, $to]);
                    });
            });
        }

        return round((float) $query->sum('amount'), 2);
    }

    public function earningsChangePercent(int $professionalId, float $marginRate, ?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $currentStart = $now->copy()->startOfMonth();
        $currentEnd = $now->copy()->endOfMonth();
        $previousStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $previousEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();
        $share = (100 - $marginRate) / 100;

        $current = round($this->capturedAmount($professionalId, $currentStart, $currentEnd) * $share, 2);
        $previous = round($this->capturedAmount($professionalId, $previousStart, $previousEnd) * $share, 2);
        $change = $previous > 0 ? (($current - $previous) / $previous) * 100 : 0;

        return [
            'current' => $current,
            'previous' => $previous,
            'change' => $change,
        ];
    }

    public function adminCards(): array
    {
        $today = Carbon::today()->toDateString();
        $bookings = Booking::query();
        $sessions = BookingTimedate::query();
        $catalogue = app(CatalogueAdminDashboardMetrics::class)->counts();

        return [
            $this->card('Customers', User::query()->count(), 'Registered customer accounts', route('admin.manage-customer.index')),
            $this->card('Professionals', Professional::query()->count(), 'All professional accounts', route('admin.manage-professional.index')),
            $this->card(
                'Approved professionals',
                Professional::query()->where('status', 'accepted')->where('active', true)->count(),
                'Accepted and active',
                route('admin.manage-professional.index', ['status' => 'accepted', 'active' => '1']),
            ),
            $this->card('Pending approvals', Professional::query()->where('status', 'pending')->count(), 'Waiting for review', route('admin.professional.requests')),
            $this->card(
                'Active professionals',
                Professional::query()->where('status', 'accepted')->where('active', true)->count(),
                'Same as approved (accepted + active)',
                route('admin.manage-professional.index', ['status' => 'accepted', 'active' => '1']),
            ),
            $this->card(
                'Inactive professionals',
                Professional::query()->where(function (Builder $query) {
                    ProfessionalLifecycle::scopeDashboardInactive($query);
                })->count(),
                'Active flag off (pending, rejected, or deactivated)',
                route('admin.manage-professional.index', ['active' => '0']),
            ),
            $this->card(
                'Rejected professionals',
                Professional::query()->where('status', 'rejected')->count(),
                'Application rejected',
                route('admin.manage-professional.index', ['status' => 'rejected']),
            ),
            $this->card(
                'Deactivated professionals',
                Professional::query()->where('status', 'accepted')->where(function (Builder $query) {
                    $query->where('active', false)->orWhereNull('active');
                })->count(),
                'Accepted but inactive',
                route('admin.manage-professional.index', ['status' => 'accepted', 'active' => '0']),
            ),
            $this->card('Bookings', (clone $bookings)->count(), 'One count per booking, including series', route('admin.onetime')),
            $this->card('Series bookings', Booking::query()->has('timedates', '>', 1)->count(), 'Bookings with more than one session', route('admin.monthly')),
            $this->card('Upcoming sessions', (clone $sessions)->whereDate('date', '>=', $today)->whereIn('status', ['pending', 'confirmed'])->count(), 'Individual upcoming sessions', route('admin.onetime')),
            $this->card('Completed sessions', (clone $sessions)->where('status', 'completed')->count(), 'Individual completed sessions', route('admin.onetime')),
            $this->card('Cancelled sessions', (clone $sessions)->whereIn('status', ['cancelled', 'canceled'])->count(), 'Individual cancelled sessions', route('admin.onetime')),
            $this->card('Additional services', AdditionalService::query()->count(), 'Requests on existing bookings', route('admin.additional-services.index')),
            $this->capturedRevenueCard(),
            $this->card('Events', AllEvent::query()->count(), 'Programme events', route('admin.allevents.index')),
            $this->card('Tools', Tool::query()->count(), 'Tool registry', route('admin.tools.index')),
            $this->card(
                'Catalogue categories',
                $catalogue['categories'],
                'Active expert categories in the 9×45 catalogue',
                route('admin.expert-categories.index'),
            ),
            $this->card(
                'Catalogue subcategories',
                $catalogue['subcategories'],
                'Active subcategories matching the canonical 45',
                route('admin.sub-service.index'),
            ),
            $this->card(
                'Consultation offerings',
                $catalogue['consultation_offerings'],
                'Bookable offerings (excludes category hubs & legacy hub slugs)',
                route('admin.service.index', ['bookable' => 1, 'role' => 'consultation_offering']),
            ),
            $this->card(
                'All service records',
                $catalogue['all_service_rows'],
                'Every row in services (includes legacy & hubs)',
                route('admin.service.index'),
            ),
        ];
    }

    private function capturedRevenueCard(): array
    {
        $revenue = app(AdminCapturedRevenueMetrics::class)->summary();

        return $this->card(
            'Captured revenue',
            $revenue['formatted'],
            $revenue['period_label'].'. '.$revenue['hint'],
            $revenue['href'],
        );
    }

    private function card(string $label, int|string $value, string $hint, string $href): array
    {
        return compact('label', 'value', 'hint', 'href');
    }
}
