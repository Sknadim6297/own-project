<?php

namespace App\Services\Professional;

use App\Models\Admin;
use App\Models\AdminProfessionalChat;
use App\Models\AdminProfessionalChatAttachment;
use App\Models\AdminProfessionalChatMessage;
use App\Models\Professional;
use App\Notifications\NewChatMessage;
use App\Support\Chat\ChatPersonalInfoGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfessionalAdminChatManager
{
    private const ATTACHMENT_MIMES = 'pdf,doc,docx,xls,xlsx,txt,jpg,jpeg,png,gif';

    public function unreadCount(Professional $professional): int
    {
        return AdminProfessionalChat::where('professional_id', $professional->id)
            ->where('chat_type', 'admin_professional')
            ->get()
            ->sum(fn (AdminProfessionalChat $chat) => $chat->getUnreadCountForUser('professional', $professional->id));
    }

    /**
     * @return array<string, mixed>
     */
    public function conversation(Request $request, Professional $professional): array
    {
        $chat = $this->chatFor($professional);
        $perPage = min(max((int) $request->input('per_page', 40), 1), 80);
        $beforeId = (int) $request->input('before_id', 0);

        $query = AdminProfessionalChatMessage::query()
            ->with(['sender', 'attachments'])
            ->where('chat_id', $chat->id)
            ->orderByDesc('id');

        if ($beforeId > 0) {
            $query->where('id', '<', $beforeId);
        }

        $rows = $query->limit($perPage + 1)->get();
        $hasMore = $rows->count() > $perPage;
        $page = $rows->take($perPage)->sortBy('id')->values();

        if ($beforeId === 0) {
            $chat->markAsReadForUser('professional', $professional->id);
        }

        return [
            'chat' => [
                'id' => (int) $chat->id,
                'chat_type' => $chat->chat_type,
                'last_message_at' => optional($chat->last_message_at)?->toIso8601String(),
            ],
            'messages' => $page->map(fn (AdminProfessionalChatMessage $message) => $this->presentMessage($message, $professional))->all(),
            'has_more' => $hasMore,
            'unread_count' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(Professional $professional): array
    {
        $chat = AdminProfessionalChat::query()
            ->where('professional_id', $professional->id)
            ->where('chat_type', 'admin_professional')
            ->first();

        $latest = $chat
            ? AdminProfessionalChatMessage::query()->where('chat_id', $chat->id)->orderByDesc('id')->first()
            : null;

        return [
            'chat_id' => $chat?->id,
            'title' => 'YuktiOne Admin',
            'last_message' => $latest ? [
                'id' => (int) $latest->id,
                'message' => $latest->message,
                'sender_name' => $latest->sender_name,
                'created_at' => optional($latest->created_at)?->toIso8601String(),
            ] : null,
            'unread_count' => $this->unreadCount($professional),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(Request $request, Professional $professional): array
    {
        $request->validate([
            'message' => 'nullable|string|max:5000',
            'attachment' => 'nullable|file|max:10240|mimes:'.self::ATTACHMENT_MIMES,
        ]);

        $text = trim((string) $request->input('message', ''));
        if ($text === '' && ! $request->hasFile('attachment')) {
            throw new ProfessionalModuleException('Either a message or an attachment is required.');
        }

        if ($text !== '') {
            $personal = ChatPersonalInfoGuard::detect($text);
            if ($personal['detected']) {
                throw new ProfessionalModuleException($personal['message']);
            }
        }

        $chat = $this->chatFor($professional);

        $duplicate = AdminProfessionalChatMessage::query()
            ->with(['sender', 'attachments'])
            ->where('chat_id', $chat->id)
            ->where('sender_type', Professional::class)
            ->where('sender_id', $professional->id)
            ->where('created_at', '>=', now()->subSeconds(4))
            ->orderByDesc('id')
            ->first();

        if (
            $duplicate
            && trim((string) $duplicate->message) === $text
            && $duplicate->attachments()->exists() === $request->hasFile('attachment')
            && ! $request->hasFile('attachment')
        ) {
            return [
                'duplicate' => true,
                'message' => $this->presentMessage($duplicate, $professional),
            ];
        }

        $message = AdminProfessionalChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => Professional::class,
            'sender_id' => $professional->id,
            'message' => $text !== '' ? $text : null,
        ]);

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $originalName = $file->getClientOriginalName();
            $extension = $file->getClientOriginalExtension();
            $fileName = time().'_'.uniqid().'.'.$extension;
            $filePath = $file->storeAs('chat_attachments', $fileName, 'public');
            $mimeType = $file->getMimeType();
            $fileType = 'document';
            if (str_starts_with((string) $mimeType, 'image/')) {
                $fileType = 'image';
            } elseif (str_starts_with((string) $mimeType, 'video/')) {
                $fileType = 'video';
            }

            AdminProfessionalChatAttachment::create([
                'message_id' => $message->id,
                'original_name' => $originalName,
                'file_name' => $fileName,
                'file_path' => $filePath,
                'file_type' => $fileType,
                'mime_type' => $mimeType,
                'file_size' => $file->getSize(),
            ]);
        }

        $chat->update([
            'last_message_at' => now(),
            'last_message_by' => $professional->id,
        ]);

        try {
            $adminUser = Admin::first();
            if ($adminUser) {
                $adminUser->notify(new NewChatMessage($message, $professional->name));
            }
        } catch (\Exception $e) {
            Log::warning('Failed to send chat notification: '.$e->getMessage());
        }

        $message->load(['sender', 'attachments']);

        return [
            'duplicate' => false,
            'message' => $this->presentMessage($message, $professional),
        ];
    }

    public function download(Professional $professional, int $attachmentId): BinaryFileResponse
    {
        $attachment = AdminProfessionalChatAttachment::with('message.chat')->find($attachmentId);
        if (! $attachment || ! $attachment->message || ! $attachment->message->chat) {
            throw new ProfessionalModuleException('Attachment not found.', 404);
        }

        $chat = $attachment->message->chat;
        if ((int) $chat->professional_id !== (int) $professional->id || $chat->chat_type !== 'admin_professional') {
            throw new ProfessionalModuleException('Unauthorized', 403);
        }

        $filePath = storage_path('app/public/'.$attachment->file_path);
        if (! is_file($filePath)) {
            throw new ProfessionalModuleException('File not found', 404);
        }

        return response()->download($filePath, $attachment->original_name);
    }

    public function chatFor(Professional $professional): AdminProfessionalChat
    {
        if (! Admin::query()->exists()) {
            throw new ProfessionalModuleException('No admin available for chat', 404);
        }

        return AdminProfessionalChat::firstOrCreate([
            'professional_id' => $professional->id,
            'chat_type' => 'admin_professional',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMessage(AdminProfessionalChatMessage $message, Professional $professional): array
    {
        $mine = $message->sender_type === Professional::class && (int) $message->sender_id === (int) $professional->id;

        return [
            'id' => (int) $message->id,
            'chat_id' => (int) $message->chat_id,
            'message' => $message->message,
            'sender_id' => (int) $message->sender_id,
            'sender_type' => $mine ? 'professional' : 'admin',
            'sender_name' => $message->sender_name,
            'is_read' => (bool) $message->is_read,
            'is_system_message' => false,
            'created_at' => optional($message->created_at)?->toIso8601String(),
            'formatted_time' => optional($message->created_at)?->format('h:i A'),
            'formatted_date' => optional($message->created_at)?->format('M d, Y'),
            'attachments' => $message->attachments->map(function (AdminProfessionalChatAttachment $attachment) {
                return [
                    'id' => (int) $attachment->id,
                    'original_name' => $attachment->original_name,
                    'file_type' => $attachment->file_type,
                    'mime_type' => $attachment->mime_type,
                    'file_size' => (int) $attachment->file_size,
                    'human_file_size' => $attachment->human_file_size,
                    'is_image' => $attachment->isImage(),
                    'download_path' => '/professional/chats/admin/attachments/'.$attachment->id,
                ];
            })->values()->all(),
        ];
    }
}
