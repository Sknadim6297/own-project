<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ActiveSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'session_id',
        'device_info',
        'ip_address',
        'last_active_at'
    ];

    protected $casts = [
        'last_active_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function hasLiveForUser(User $user): bool
    {
        $hasLiveSession = false;

        foreach (static::query()->where('user_id', $user->id)->get() as $session) {
            if ($session->isLiveFor($user)) {
                $hasLiveSession = true;
                continue;
            }

            $session->delete();
        }

        return $hasLiveSession;
    }

    private function isLiveFor(User $user): bool
    {
        $sessionId = (string) $this->session_id;

        if (str_starts_with($sessionId, 'sanctum:')) {
            $tokenId = substr($sessionId, strlen('sanctum:'));
            if (! ctype_digit($tokenId)) {
                return false;
            }

            $token = $user->tokens()->whereKey((int) $tokenId)->first();
            if (! $token || ($token->expires_at && $token->expires_at->isPast())) {
                return false;
            }

            $expiration = (int) config('sanctum.expiration', 0);

            return ! $expiration || $token->created_at->gt(now()->subMinutes($expiration));
        }

        $lastActiveAt = $this->last_active_at;
        $lifetime = max(1, (int) config('session.lifetime', 120));
        $cutoff = now()->subMinutes($lifetime);
        if (! $lastActiveAt || $lastActiveAt->lte($cutoff)) {
            return false;
        }

        $driver = config('session.driver');
        if ($driver === 'file') {
            if (! preg_match('/\A[a-zA-Z0-9]+\z/', $sessionId)) {
                return false;
            }

            $sessionPath = rtrim((string) config('session.files'), DIRECTORY_SEPARATOR)
                .DIRECTORY_SEPARATOR.$sessionId;

            return is_file($sessionPath) && filemtime($sessionPath) >= $cutoff->getTimestamp();
        }

        if ($driver === 'database') {
            return DB::table(config('session.table', 'sessions'))
                ->where('id', $sessionId)
                ->where('last_activity', '>=', $cutoff->getTimestamp())
                ->exists();
        }

        return true;
    }
}