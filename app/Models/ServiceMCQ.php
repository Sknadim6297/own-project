<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceMCQ extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'service_id',
        'question',
        'question_type',
        'options',
        'has_other_option'
    ];

    protected $casts = [
        'options' => 'array',
        'has_other_option' => 'boolean'
    ];

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Get formatted options for display
     */
    public function getFormattedOptionsAttribute()
    {
        if (is_array($this->options)) {
            return $this->options;
        }
        
        // Fallback to answer1-4 format if options is empty
        return array_filter([
            'A' => $this->answer1,
            'B' => $this->answer2,
            'C' => $this->answer3,
            'D' => $this->answer4
        ]);
    }

    /**
     * Get all MCQ questions for a specific service
     */
    public static function getQuestionsForService($serviceId)
    {
        return self::where('service_id', $serviceId)
                   ->whereIn('question_type', ['mcq', 'text'])
                   ->orderBy('id', 'asc')
                   ->get();
    }

    /**
     * Questions still needed for this booking. Completed booking answers stay hidden on refresh.
     */
    public static function pendingForBooking(int $serviceId, int $bookingId, int $userId)
    {
        $questions = self::getQuestionsForService($serviceId);
        if ($serviceId < 1 || $bookingId < 1 || $userId < 1 || $questions->isEmpty()) {
            return $questions;
        }

        $answeredIds = McqAnswer::query()
            ->where('user_id', $userId)
            ->where('booking_id', $bookingId)
            ->whereIn('service_mcq_id', $questions->pluck('id'))
            ->pluck('service_mcq_id')
            ->unique();

        if ($questions->pluck('id')->diff($answeredIds)->isEmpty()) {
            return collect();
        }

        return $questions;
    }
}
