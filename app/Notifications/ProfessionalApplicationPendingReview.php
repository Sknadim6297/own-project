<?php

namespace App\Notifications;

use App\Models\Professional;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ProfessionalApplicationPendingReview extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Professional $professional,
        private readonly string $categoryLabel,
        private readonly string $reviewUrl,
        private readonly string $submissionFingerprint,
        private readonly bool $isResubmission,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $submittedAt = $this->professional->updated_at ?? now();
        $name = trim((string) $this->professional->name) ?: 'Professional';

        $title = $this->isResubmission
            ? 'Professional application resubmitted'
            : 'New professional application pending review';

        $message = sprintf(
            '%s (%s) — %s. Submitted %s.',
            $name,
            $this->professional->email,
            $this->categoryLabel,
            $submittedAt->timezone(config('app.timezone'))->format('d M Y, h:i A'),
        );

        return [
            'type' => 'professional_application_pending_review',
            'title' => $title,
            'message' => $message,
            'professional_id' => (int) $this->professional->id,
            'professional_name' => $name,
            'professional_email' => $this->professional->email,
            'category' => $this->categoryLabel,
            'submitted_at' => $submittedAt->toIso8601String(),
            'is_resubmission' => $this->isResubmission,
            'review_url' => $this->reviewUrl,
            'submission_fingerprint' => $this->submissionFingerprint,
            'icon' => 'ri-user-follow-line',
            'color' => 'warning',
            'priority' => 'high',
        ];
    }
}