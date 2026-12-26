<?php

namespace App\Services\Payments;

use App\Models\Professional;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

/**
 * When Cashfree runs in sandbox, only explicitly allow-listed identities may start new checkouts.
 */
final class CashfreeSandboxCheckoutGuard
{
    public const PUBLIC_MESSAGE = 'Online payment is not available for your account right now. Please contact YuktiOne support if you need help.';

    /**
     * @param  array<string, mixed>  $customerDetails
     */
    public function assertMayCreateOrder(array $customerDetails): void
    {
        if (! PaymentGatewaySupport::isSandboxEnvironment()) {
            return;
        }

        if ($this->isAuthorized($customerDetails)) {
            return;
        }

        throw new CashfreeSandboxCheckoutDeniedException(self::PUBLIC_MESSAGE);
    }

    /**
     * @param  array<string, mixed>  $customerDetails
     */
    public function isAuthorized(array $customerDetails): bool
    {
        if (! PaymentGatewaySupport::isSandboxEnvironment()) {
            return true;
        }

        if ($this->sandboxAllowAllAuthenticated()) {
            return true;
        }

        $email = $this->normalizeEmail((string) ($customerDetails['customer_email'] ?? ''));
        if ($email !== '' && $this->emailAllowlisted($email)) {
            return true;
        }

        $customerId = $this->parseCustomerId((string) ($customerDetails['customer_id'] ?? ''));
        if ($customerId > 0 && $this->userIdAllowlisted($customerId)) {
            return true;
        }

        /** @var User|null $customer */
        $customer = Auth::guard('user')->user();
        if ($customer instanceof User && $this->userAllowlisted($customer)) {
            return true;
        }

        $professional = Auth::guard('professional')->user();
        if ($professional instanceof Professional && $this->professionalAllowlisted($professional)) {
            return true;
        }

        $admin = Auth::guard('admin')->user();
        if ($admin instanceof Authenticatable && $this->actorEmailAllowlisted($admin)) {
            return true;
        }

        return false;
    }

    private function sandboxAllowAllAuthenticated(): bool
    {
        if (! config('services.cashfree.sandbox_allow_all_users', false)) {
            return false;
        }

        return Auth::guard('user')->check()
            || Auth::guard('professional')->check()
            || Auth::guard('admin')->check()
            || Auth::check();
    }

    private function userAllowlisted(User $user): bool
    {
        return $this->userIdAllowlisted((int) $user->id)
            || $this->emailAllowlisted($this->normalizeEmail((string) $user->email));
    }

    private function professionalAllowlisted(Professional $professional): bool
    {
        $ids = config('services.cashfree.sandbox_checkout_allowed_professional_ids', []);

        return in_array((int) $professional->id, $ids, true)
            || $this->emailAllowlisted($this->normalizeEmail((string) $professional->email));
    }

    private function actorEmailAllowlisted(Authenticatable $actor): bool
    {
        if (! method_exists($actor, 'getAttribute')) {
            return false;
        }

        $email = $this->normalizeEmail((string) $actor->getAttribute('email'));

        return $email !== '' && $this->emailAllowlisted($email);
    }

    private function emailAllowlisted(string $normalizedEmail): bool
    {
        if ($normalizedEmail === '') {
            return false;
        }

        /** @var list<string> $allowlist */
        $allowlist = config('services.cashfree.sandbox_checkout_allowed_emails', []);

        return in_array($normalizedEmail, $allowlist, true);
    }

    private function userIdAllowlisted(int $userId): bool
    {
        if ($userId < 1) {
            return false;
        }

        /** @var list<int> $allowlist */
        $allowlist = config('services.cashfree.sandbox_checkout_allowed_user_ids', []);

        return in_array($userId, $allowlist, true);
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function parseCustomerId(string $customerId): int
    {
        if (preg_match('/^user_(\d+)$/', trim($customerId), $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }
}