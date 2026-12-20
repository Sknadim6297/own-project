<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppPlatformVersion;
use App\Services\AppVersionPolicyEvaluator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AppVersionController extends Controller
{
    /**
     * Public app version check — no auth. Used by the mobile client for update prompts.
     */
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['required', 'string', Rule::in(AppPlatformVersion::PLATFORMS)],
            'version' => ['required', 'string', 'max:32', 'regex:/^[0-9A-Za-z]+([._-][0-9A-Za-z]+)*$/'],
            'build' => ['required', 'integer', 'min:0', 'max:999999999'],
        ]);

        $config = Schema::hasTable('app_platform_versions')
            ? AppPlatformVersion::query()->where('platform', $data['platform'])->first()
            : null;

        if (! $config) {
            // Safe default: never lock clients when config is missing.
            return response()->json([
                'status' => 'success',
                'platform' => $data['platform'],
                'notification_enabled' => false,
                'latest_version' => $data['version'],
                'latest_build' => (int) $data['build'],
                'minimum_version' => $data['version'],
                'minimum_build' => (int) $data['build'],
                'update_title' => null,
                'update_message' => null,
                'release_notes' => null,
                'store_url' => null,
                'update_policy' => 'optional',
                'update_available' => false,
                'update_required' => false,
                'can_open_store' => false,
                'installed_version' => $data['version'],
                'installed_build' => (int) $data['build'],
            ]);
        }

        $payload = AppVersionPolicyEvaluator::evaluate(
            $config,
            (string) $data['version'],
            (int) $data['build'],
        );

        return response()->json(array_merge(['status' => 'success'], $payload));
    }
}
