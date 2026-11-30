<?php

namespace App\Services\Ps;

use App\Models\PsToolResult;
use App\Support\ParentingSpirituality\PsCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class PsRecorder
{
    public function store(string $toolKey, PsDraft $draft, bool $asDraft = false): PsToolResult
    {
        $userId = Auth::guard('user')->id();
        $key = $draft->completionKey($toolKey);
        $result = $draft->result($toolKey);
        $normalized = $draft->normalized($toolKey);

        if (! $userId || ! is_string($key) || ! is_array($result) || ! is_array($normalized)) {
            throw new InvalidArgumentException('The tool draft is incomplete.');
        }

        return $this->storePayload((int) $userId, $toolKey, $key, $result, $normalized, $asDraft);
    }

    /**
     * Persist a server-computed payload (used by the mobile Sanctum API).
     * Callers must pass outputs from PsCalculator::calculate — never client-authored scores.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $normalized
     */
    public function storePayload(
        int $userId,
        string $toolKey,
        string $completionKey,
        array $result,
        array $normalized,
        bool $asDraft = false
    ): PsToolResult {
        try {
            return $this->persist($userId, $toolKey, $completionKey, $result, $normalized, $asDraft);
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                return $this->existingForUser($completionKey, $userId, $toolKey);
            }
            throw $exception;
        }
    }

    private function persist(
        int $userId,
        string $toolKey,
        string $key,
        array $result,
        array $normalized,
        bool $asDraft
    ): PsToolResult {
        return DB::transaction(function () use ($userId, $toolKey, $key, $result, $normalized, $asDraft) {
            $existing = PsToolResult::query()->where('completion_key', $key)->lockForUpdate()->first();
            if ($existing) {
                $owned = $this->owned($existing, $userId);
                // Never rewrite another tool's row if a completion key were ever reused.
                if ($owned->tool_key !== $toolKey) {
                    abort(403);
                }
                // Same completion key = update the intended record (edit → save), not a duplicate.
                // tool_key and user_id stay unchanged.
                $owned->fill([
                    'inputs' => $normalized,
                    'outputs' => $result,
                    'summary' => (string) ($result['summary'] ?? ''),
                    'content_version' => (string) ($result['content_version'] ?? PsCatalog::CONTENT_VERSION),
                    'is_draft' => $asDraft,
                ]);
                $owned->save();

                return $owned;
            }

            $meta = PsCatalog::tool($toolKey);
            $title = is_array($meta) ? ($meta['name'] ?? $toolKey) : $toolKey;

            $record = new PsToolResult([
                'tool_key' => $toolKey,
                'title' => $title,
                'inputs' => $normalized,
                'outputs' => $result,
                'summary' => (string) ($result['summary'] ?? ''),
                'content_version' => (string) ($result['content_version'] ?? PsCatalog::CONTENT_VERSION),
                'completion_key' => $key,
                'is_draft' => $asDraft,
            ]);
            $record->user_id = $userId;
            $record->save();

            return $record;
        });
    }

    private function existingForUser(string $key, int $userId, string $toolKey): PsToolResult
    {
        $existing = PsToolResult::query()->where('completion_key', $key)->first();
        if (! $existing) {
            throw new RuntimeException('The result could not be saved.');
        }

        $owned = $this->owned($existing, $userId);
        if ($owned->tool_key !== $toolKey) {
            abort(403);
        }

        return $owned;
    }

    private function owned(PsToolResult $record, int $userId): PsToolResult
    {
        if ((int) $record->user_id !== $userId) {
            abort(403);
        }

        return $record;
    }
}
