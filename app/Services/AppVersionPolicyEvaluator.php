<?php

namespace App\Services;

use App\Models\AppPlatformVersion;

class AppVersionPolicyEvaluator
{
    /**
     * @return array<string, mixed>
     */
    public static function evaluate(
        AppPlatformVersion $config,
        string $installedVersion,
        int $installedBuild,
    ): array {
        $storeUrl = AppUpdateUrlValidator::isTrustedDestination($config->store_url)
            ? trim((string) $config->store_url)
            : null;

        $enabled = (bool) $config->notification_enabled;
        $policy = in_array($config->update_policy, AppPlatformVersion::POLICIES, true)
            ? $config->update_policy
            : 'optional';

        $belowLatest = AppVersionComparer::isOlderThan(
            $installedVersion,
            $installedBuild,
            (string) $config->latest_version,
            (int) $config->latest_build,
        );

        $belowMinimum = AppVersionComparer::isOlderThan(
            $installedVersion,
            $installedBuild,
            (string) $config->minimum_version,
            (int) $config->minimum_build,
        );

        $updateAvailable = false;
        $updateRequired = false;

        // Never lock or prompt without a verified config + trusted HTTPS destination.
        if ($enabled && $storeUrl && $belowLatest) {
            if ($belowMinimum || $policy === 'mandatory') {
                $updateRequired = true;
            } else {
                $updateAvailable = true;
            }
        }

        $title = trim((string) ($config->update_title ?: ''));
        if ($title === '') {
            $title = $updateRequired ? 'Update Required' : 'Update Available';
        }

        $message = trim((string) ($config->update_message ?: ''));
        if ($message === '') {
            $message = $updateRequired
                ? 'This version of YuktiOne is no longer supported. Please update to continue.'
                : 'A newer version of YuktiOne is available.';
        }

        return [
            'platform' => $config->platform,
            'notification_enabled' => $enabled,
            'latest_version' => (string) $config->latest_version,
            'latest_build' => (int) $config->latest_build,
            'minimum_version' => (string) $config->minimum_version,
            'minimum_build' => (int) $config->minimum_build,
            'update_title' => $title,
            'update_message' => $message,
            'release_notes' => $config->release_notes ? (string) $config->release_notes : null,
            'store_url' => $storeUrl,
            'update_policy' => $policy,
            'update_available' => $updateAvailable,
            'update_required' => $updateRequired,
            'can_open_store' => $storeUrl !== null,
            'installed_version' => $installedVersion,
            'installed_build' => $installedBuild,
        ];
    }
}
