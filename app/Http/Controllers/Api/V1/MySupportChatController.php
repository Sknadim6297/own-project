<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminProfessionalChat;
use App\Models\AdminProfessionalChatMessage;
use App\Models\User;
use App\Notifications\NewChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Customer ↔ YuktiOne support chat — same AdminProfessionalChat rows as /user/admin-chat.
 */
class MySupportChatController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        if (! Admin::query()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Support is unavailable right now.'], 503);
        }

        $chat = AdminProfessionalChat::query()->firstOrCreate([
            'customer_id' => $user->id,
            'chat_type' => 'admin_customer',
        ]);
        $chat->load(['messages' => fn ($q) => $q->orderBy('created_at')->orderBy('id'), 'messages.attachments']);
        $chat->markAsReadForUser('customer', $user->id);

        return response()->json([
            'status' => 'success',
            'chat_id' => (int) $chat->id,
            'messages' => $chat->messages->map(fn (AdminProfessionalChatMessage $message) => $this->present($message, $user))->values(),
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $text = trim($validated['message']);
        if ($text === '') {
            return response()->json(['status' => 'error', 'message' => 'Enter a message.'], 422);
        }

        if ($this->looksLikePersonalContact($text)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please do not share phone numbers, emails or social handles in support chat.',
            ], 422);
        }

        if (! Admin::query()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Support is unavailable right now.'], 503);
        }

        $chat = AdminProfessionalChat::query()->firstOrCreate([
            'customer_id' => $user->id,
            'chat_type' => 'admin_customer',
        ]);

        $message = AdminProfessionalChatMessage::query()->create([
            'chat_id' => $chat->id,
            'sender_type' => User::class,
            'sender_id' => $user->id,
            'message' => $text,
            'is_read' => false,
        ]);

        $chat->update([
            'last_message_at' => now(),
            'last_message_by' => $user->id,
        ]);

        try {
            $admin = Admin::query()->first();
            if ($admin) {
                $admin->notify(new NewChatMessage($message, $user->name ?? 'Customer'));
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to send support chat notification: '.$e->getMessage());
        }

        $message->load('attachments');

        return response()->json([
            'status' => 'success',
            'message' => $this->present($message, $user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AdminProfessionalChatMessage $message, User $user): array
    {
        $mine = $message->sender_type === User::class && (int) $message->sender_id === (int) $user->id;

        return [
            'id' => (int) $message->id,
            'body' => (string) $message->message,
            'from_customer' => $mine,
            'created_at' => optional($message->created_at)?->toIso8601String(),
            'attachments' => collect($message->attachments ?? [])->map(fn ($file) => [
                'id' => (int) $file->id,
                'name' => (string) $file->original_name,
                'type' => (string) ($file->file_type ?? ''),
            ])->values(),
        ];
    }

    private function looksLikePersonalContact(string $text): bool
    {
        return (bool) preg_match('/(\+?\d[\d\s\-]{8,}\d)|([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i', $text)
            || Str::contains(Str::lower($text), ['whatsapp', 'instagram', 'telegram', '@gmail', '@yahoo']);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
