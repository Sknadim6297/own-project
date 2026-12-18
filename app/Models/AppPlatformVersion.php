<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppPlatformVersion extends Model
{
    public const PLATFORMS = ['android', 'ios'];

    public const POLICIES = ['optional', 'mandatory'];

    protected $table = 'app_platform_versions';

    protected $fillable = [
        'platform',
        'notification_enabled',
        'latest_version',
        'latest_build',
        'minimum_version',
        'minimum_build',
        'update_title',
        'update_message',
        'release_notes',
        'store_url',
        'update_policy',
    ];

    protected $casts = [
        'notification_enabled' => 'boolean',
        'latest_build' => 'integer',
        'minimum_build' => 'integer',
    ];
}
