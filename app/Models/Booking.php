<?php

namespace App\Models;

use App\Services\Payments\PaymentEnvironment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Booking extends Model
{
    use HasFactory;

    public function scopeRealFinancial(Builder $query): Builder
    {
        if (Schema::hasColumn($this->getTable(), 'payment_environment')) {
            return PaymentEnvironment::scopeLiveFinancial($query, 'payment_environment');
        }

        return $query->where($this->qualifyColumn('is_mock_payment'), false)
            ->where($this->qualifyColumn('is_sandbox_payment'), false);
    }

    // Define the fillable fields for mass assignment
    protected $fillable = [
        'user_id',
        'professional_id',
        'service_id',
        'sub_service_id',
        'plan_type',
        'session_plan_purchase_id',
        'session_plan_index',
        'is_prepaid_session',
        'plan_entitlement_released_at',
        'plan_cancel_outcome',
        'plan_cancel_actor',
        'plan_cancel_reason',
        'plan_no_show_recorded_at',
        'plan_no_show_actor',
        'customer_phone',
        'service_name',
        'sub_service_name',
        'session_type',
        'customer_name',
        'customer_email',
        'month',
        'booking_date',
        'booking_time',
        'days',
        'time_slot',
        'amount',
        'base_amount',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'payment_id',
        'payment_status',
        'paid_status', // Add paid_status field
        'transaction_id', // Payment transaction ID
        'payment_method', // Payment method (bank transfer, UPI, etc.)
        'payment_screenshot', // Payment screenshot path
        'payment_notes', // Additional payment notes
        'status',
        'created_by',
        'razorpay_payment_id',
        'razorpay_order_id',
        'remarks',
        'remarks_for_professional',
        'customer_document',
        'professional_documents',
        // Reschedule fields
        'reschedule_count',
        'original_date',
        'original_time_slot',
        'reschedule_reason',
        'reschedule_requested_at',
        'reschedule_approved_at',
        'max_reschedules_allowed'
    ];

    /**
     * Get the customer that owns the booking.
     */
    public function customer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the professional that owns the booking.
     */
    public function professional()
    {
        return $this->belongsTo(Professional::class, 'professional_id');
    }

    public function timedates()
    {
        return $this->hasMany(BookingTimedate::class, 'booking_id');
    }

    public function sessionPlanPurchase()
    {
        return $this->belongsTo(SessionPlanPurchase::class, 'session_plan_purchase_id');
    }
    public function customerProfile()
    {
        return $this->belongsTo(CustomerProfile::class, 'user_id');
    }
    
    /**
     * Get the questionnaire answers associated with this booking
     */
    public function mcqAnswers()
    {
        return $this->hasMany(McqAnswer::class, 'booking_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    /**
     * Get the service for this booking
     */
    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id');
    }
    
    /**
     * Get the sub-service for this booking
     */
    public function subService()
    {
        return $this->belongsTo(SubService::class, 'sub_service_id');
    }
    public function additionalServices()
    {
        return $this->hasMany(AdditionalService::class);
    }
    
    /**
     * Check if this booking can be rescheduled
     */
    protected $casts = [
        'plan_entitlement_released_at' => 'datetime',
        'plan_no_show_recorded_at' => 'datetime',
    ];

    public function canBeRescheduled()
    {
        return $this->reschedule_count < $this->max_reschedules_allowed;
    }
    
    /**
     * Get remaining reschedule attempts
     */
    public function getRemainingReschedules()
    {
        return max(0, $this->max_reschedules_allowed - $this->reschedule_count);
    }
    
    /**
     * Check if booking has been rescheduled
     */
    public function hasBeenRescheduled()
    {
        return $this->reschedule_count > 0;
    }
    
    /**
     * Get reschedule history summary
     */
    public function getRescheduleHistory()
    {
        return [
            'count' => $this->reschedule_count,
            'remaining' => $this->getRemainingReschedules(),
            'original_date' => $this->original_date,
            'original_time_slot' => $this->original_time_slot,
            'last_reason' => $this->reschedule_reason,
            'last_rescheduled_at' => $this->reschedule_approved_at
        ];
    }
}
