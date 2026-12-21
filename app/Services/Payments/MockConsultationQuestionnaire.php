<?php

namespace App\Services\Payments;

use App\Models\Booking;
use App\Models\McqAnswer;
use App\Models\ServiceMCQ;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class MockConsultationQuestionnaire
{
    public function questions(int $serviceId): Collection
    {
        $query = ServiceMCQ::query()->where('service_id', $serviceId)->orderBy('id');

        if (Schema::hasColumn((new ServiceMCQ)->getTable(), 'question_type')) {
            $query->whereIn('question_type', ['mcq', 'text']);
        }

        return $query->get();
    }

    public function validateAnswers(Collection $questions, array $answers, array $other): array
    {
        $validated = [];
        foreach ($questions as $question) {
            $id = $question->id;
            $answer = trim($answers[$id] ?? '');
            $otherAnswer = null;
            $options = array_map('strval', array_values($question->formatted_options));

            if ($question->question_type === 'text') {
                $valid = $answer !== '';
            } elseif ($answer === '__other__' && $question->has_other_option) {
                $otherAnswer = trim($other[$id] ?? '');
                $valid = $otherAnswer !== '';
            } else {
                $valid = $answer !== '' && in_array($answer, $options, true);
            }

            if (! $valid) {
                throw ValidationException::withMessages(["answers.$id" => 'Enter a valid answer for this question.']);
            }

            $validated[$id] = ['answer' => $answer, 'other' => $otherAnswer];
        }

        return $validated;
    }

    public function attach(Booking $booking, int $serviceId, array $saved): void
    {
        $questions = $this->questions($serviceId);
        $answers = $this->validateAnswers(
            $questions,
            array_map(fn (array $entry) => $entry['answer'], $saved),
            array_map(fn (array $entry) => $entry['other'], $saved),
        );

        foreach ($questions as $question) {
            $answer = $answers[$question->id];
            McqAnswer::create([
                'user_id' => $booking->user_id,
                'booking_id' => $booking->id,
                'service_id' => $serviceId,
                'service_mcq_id' => $question->id,
                'question' => strip_tags($question->question),
                'selected_answer' => $answer['other'] ?? $answer['answer'],
                'other_answer' => $answer['other'],
            ]);
        }
    }
}
