<?php

namespace App\Support\ReferAndEarn;

use App\Models\User;
use App\Services\Terms\TermsAcceptanceService;
use Illuminate\Http\Request;

final class InvitationPreview
{
    public static function enabled(Request $request): bool
    {
        return app()->isLocal()
            && config('refer-and-earn.preview_enabled')
            && config('refer-and-earn.invitation_preview_enabled')
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['127.0.0.1', 'localhost', '::1', '[::1]'], true);
    }

    public static function customer(Request $request): ?User
    {
        if (! self::enabled($request)) {
            return null;
        }

        $user = $request->user('user');
        if (! $user instanceof User || ! $user->registration_completed) {
            return null;
        }

        $terms = app(TermsAcceptanceService::class);

        return $terms->hasAcceptedCurrent($user) ? $user : null;
    }
}
