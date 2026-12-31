<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Dashboard\AdminCapturedRevenueMetrics;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerBillingController extends Controller
{
    public function index(Request $request)
    {
        $liveCapturedLedger = null;

        $serviceOptions = Booking::select('service_name')
            ->distinct()
            ->whereNotNull('service_name')
            ->where('service_name', '!=', '')
            ->orderBy('service_name')
            ->pluck('service_name');

        $query = Booking::with(['professional', 'user'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('customer_name', 'like', "%{$search}%")
                        ->orWhere('service_name', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('start_date') && $request->filled('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [
                    Carbon::parse($request->start_date)->startOfDay(),
                    Carbon::parse($request->end_date)->endOfDay()
                ]);
            })
            ->when($request->filled('plan_type'), function ($query) use ($request) {
                $query->where('plan_type', $request->plan_type);
            })
            ->when($request->filled('sms_status'), function ($query) use ($request) {
                $query->where('sms_status', $request->sms_status);
            })
            ->when($request->filled('service'), function ($query) use ($request) {
                $query->where('service_name', $request->service);
            })
            ->when($request->boolean('live_captured'), function ($query) {
                app(AdminCapturedRevenueMetrics::class)->scopeLiveCapturedBookings($query);
            });

        try {
            if ($request->boolean('live_captured')) {
                $metrics = app(AdminCapturedRevenueMetrics::class);
                $liveCapturedLedger = $metrics->transactionLedger();
                $billings = new LengthAwarePaginator([], 0, 10, 1, [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]);
            } else {
                $billings = $query->latest()->paginate(10);
            }
        } catch (\Exception $e) {
            $billings = collect();

            return view('admin.billing.customer-billing', compact('billings', 'serviceOptions', 'liveCapturedLedger'))
                ->with('error', 'An error occurred while loading the billing data.');
        }

        return view('admin.billing.customer-billing', compact('billings', 'serviceOptions', 'liveCapturedLedger'));
    }
}
