<?php

namespace App\Services\Professional;

use App\Models\Admin;
use App\Models\Professional;
use App\Notifications\ProfessionalApplicationPendingReview;
use Illuminate\Notifications\DatabaseNotification;

final class ProfessionalApplicationPendingReviewNotifier
{
    public const NOTIFICATION_CLASS = ProfessionalApplicationPendingReview::class;

    /**
     * Notify authorized admins once per pending submission (register or resubmit).
     */
    public function notifySubmission(Professional $professional, bool $isResubmission = false): void
    {
        $professional->loadMissing(['profile.expertCategory']);

        if (strtolower((string) $professional->status) !== 'pending') {
            return;
        }

        $professional = $professional->fresh(['profile.expertCategory']);

        $fingerprint = $this->submissionFingerprint($professional);

        if ($this->alreadyNotified($fingerprint)) {
            return;
        }

        if ($isResubmission) {
            $this->supersedeStaleUnread((int) $professional->id);
        }

        $categoryLabel = $this->categoryLabel($professional);
        $reviewUrl = route('admin.manage-professional.show', [
            'manage_professional' => $professional->id,
        ]);

        $notification = new ProfessionalApplicationPendingReview(
            $professional,
            $categoryLabel,
            $reviewUrl,
            $fingerprint,
            $isResubmission,
        );

        foreach ($this->authorizedAdmins() as $admin) {
            $admin->notify($notification);
        }
    }

    public function markReadForAdminReview(Admin $admin, int $professionalId): void
    {
        $this->markReadByIds(
            $this->matchingPendingReviewIds($admin->id, $professionalId, unreadOnly: true),
        );
    }

    public function supersedeStaleUnread(int $professionalId): void
    {
        $this->markReadByIds(
            $this->matchingPendingReviewIds(null, $professionalId, unreadOnly: true),
        );
    }

    /**
     * @return list<string>
     */
    private function matchingPendingReviewIds(?int $adminId, int $professionalId, bool $unreadOnly): array
    {
        $query = DatabaseNotification::query()
            ->where('type', self::NOTIFICATION_CLASS)
            ->when($adminId !== null, fn ($builder) => $builder->where('notifiable_id', $adminId))
            ->when($unreadOnly, fn ($builder) => $builder->whereNull('read_at'));

        return $query->get()
            ->filter(fn (DatabaseNotification $row) => (int) ($row->data['professional_id'] ?? 0) === $professionalId)
            ->pluck('id')
            ->all();
    }

    /**
     * @param  list<string>  $ids
     */
    private function markReadByIds(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        DatabaseNotification::query()
            ->whereIn('id', $ids)
            ->update(['read_at' => now()]);
    }

    /**
     * @return iterable<int, Admin>
     */
    private function authorizedAdmins(): iterable
    {
        return Admin::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (Admin $admin) => $admin->isSuperAdmin() || $admin->hasMenuAccess('professional.requests'));
    }

    private function submissionFingerprint(Professional $professional): string
    {
        $at = $professional->updated_at?->getTimestamp() ?? now()->getTimestamp();
        $email = strtolower(trim((string) $professional->email));

        return hash('sha256', $professional->id.'|'.$email.'|'.$at);
    }

    private function alreadyNotified(string $fingerprint): bool
    {
        return DatabaseNotification::query()
            ->where('type', self::NOTIFICATION_CLASS)
            ->where('data->submission_fingerprint', $fingerprint)
            ->exists();
    }

    private function categoryLabel(Professional $professional): string
    {
        $category = $professional->profile?->expertCategory?->name;
        if (is_string($category) && trim($category) !== '') {
            return trim($category);
        }

        $spec = trim((string) ($professional->profile?->specialization ?? ''));

        return $spec !== '' ? $spec : 'Not specified';
    }
}