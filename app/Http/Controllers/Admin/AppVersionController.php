<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppPlatformVersion;
use App\Services\AppUpdateUrlValidator;
use App\Services\AppVersionComparer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AppVersionController extends Controller
{
    public function edit()
    {
        $rows = AppPlatformVersion::query()
            ->whereIn('platform', AppPlatformVersion::PLATFORMS)
            ->get()
            ->keyBy('platform');

        foreach (AppPlatformVersion::PLATFORMS as $platform) {
            if (! $rows->has($platform)) {
                $rows[$platform] = AppPlatformVersion::query()->create([
                    'platform' => $platform,
                    'notification_enabled' => false,
                    'latest_version' => '1.0.0',
                    'latest_build' => 1,
                    'minimum_version' => '1.0.0',
                    'minimum_build' => 1,
                    'update_title' => 'Update Available',
                    'update_message' => 'A newer version of YuktiOne is available. Update to keep enjoying the latest features and improvements.',
                    'update_policy' => 'optional',
                ]);
            }
        }

        return view('admin.app-versions.edit', [
            'android' => $rows->get('android'),
            'ios' => $rows->get('ios'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'platforms' => ['required', 'array'],
            'platforms.android' => ['required', 'array'],
            'platforms.ios' => ['required', 'array'],
            'platforms.*.notification_enabled' => ['nullable', 'boolean'],
            'platforms.*.latest_version' => ['required', 'string', 'max:32', 'regex:/^[0-9]+(\.[0-9]+){0,3}$/'],
            'platforms.*.latest_build' => ['required', 'integer', 'min:1', 'max:999999999'],
            'platforms.*.minimum_version' => ['required', 'string', 'max:32', 'regex:/^[0-9]+(\.[0-9]+){0,3}$/'],
            'platforms.*.minimum_build' => ['required', 'integer', 'min:1', 'max:999999999'],
            'platforms.*.update_title' => ['nullable', 'string', 'max:120'],
            'platforms.*.update_message' => ['nullable', 'string', 'max:2000'],
            'platforms.*.release_notes' => ['nullable', 'string', 'max:5000'],
            'platforms.*.store_url' => ['nullable', 'string', 'max:500'],
            'platforms.*.update_policy' => ['required', Rule::in(AppPlatformVersion::POLICIES)],
        ]);

        foreach (AppPlatformVersion::PLATFORMS as $platform) {
            $row = $data['platforms'][$platform];
            $this->assertVersionOrdering($platform, $row);

            $urlCheck = AppUpdateUrlValidator::validate($row['store_url'] ?? null);
            if (! $urlCheck['ok']) {
                throw ValidationException::withMessages([
                    "platforms.{$platform}.store_url" => $urlCheck['message'] ?? 'Invalid update URL.',
                ]);
            }

            if (! empty($row['notification_enabled']) && empty($urlCheck['url'])) {
                throw ValidationException::withMessages([
                    "platforms.{$platform}.store_url" => 'A trusted HTTPS update URL is required when notifications are enabled.',
                ]);
            }
        }

        DB::transaction(function () use ($data) {
            foreach (AppPlatformVersion::PLATFORMS as $platform) {
                $row = $data['platforms'][$platform];
                $urlCheck = AppUpdateUrlValidator::validate($row['store_url'] ?? null);

                AppPlatformVersion::query()->updateOrCreate(
                    ['platform' => $platform],
                    [
                        'notification_enabled' => (bool) ($row['notification_enabled'] ?? false),
                        'latest_version' => $row['latest_version'],
                        'latest_build' => (int) $row['latest_build'],
                        'minimum_version' => $row['minimum_version'],
                        'minimum_build' => (int) $row['minimum_build'],
                        'update_title' => $row['update_title'] ?: null,
                        'update_message' => $row['update_message'] ?: null,
                        'release_notes' => $row['release_notes'] ?: null,
                        'store_url' => $urlCheck['url'],
                        'update_policy' => $row['update_policy'],
                    ],
                );
            }
        });

        return redirect()
            ->route('admin.app-versions.edit')
            ->with('success', 'App version settings saved. Notifications stay off until you enable them per platform.');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function assertVersionOrdering(string $platform, array $row): void
    {
        $minVsLatest = AppVersionComparer::compareVersions($row['minimum_version'], $row['latest_version']);
        if ($minVsLatest > 0) {
            throw ValidationException::withMessages([
                "platforms.{$platform}.minimum_version" => 'Minimum version cannot be higher than the latest version.',
            ]);
        }

        if ($minVsLatest === 0 && (int) $row['minimum_build'] > (int) $row['latest_build']) {
            throw ValidationException::withMessages([
                "platforms.{$platform}.minimum_build" => 'Minimum build cannot exceed the latest build for the same version.',
            ]);
        }
    }
}
