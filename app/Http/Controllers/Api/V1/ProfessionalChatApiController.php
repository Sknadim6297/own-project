<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminProfessionalChat;
use App\Models\AdminProfessionalChatAttachment;
use App\Models\AdminProfessionalChatMessage;
use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\Professional;
use App\Notifications\NewChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfessionalChatApiController extends Controller
{
    public function unread(Request $request): JsonResponse
    {
        $professional = $this->professional($request);

        $bookingUnread = 0;
        if (Schema::hasTable('booking_chats')) {
            $bookingIds = Booking::query()->where('professional_id', $professional->id)->pluck('id');
            $bookingUnread = BookingChat::query()
                ->whereIn('booking_id', $bookingIds)
                ->where('sender_type', 'customer')
                ->where('is_read', false)
                ->count();
        }

        $adminChat = null;
        $adminUnread = 0;
        if (Schema::hasTable('admin_professional_chats')) {
            $adminChat = AdminProfessionalChat::query()
                ->with('latestMessage')
                ->where('professional_id', $professional->id)
                ->where('chat_type', 'admin_professional')
                ->orderByDesc('last_message_at')
                ->first();
            $adminUnread = AdminProfessionalChat::query()
                ->where('professional_id', $professional->id)
                ->where('chat_type', 'admin_professional')
                ->get()
                ->sum(fn (AdminProfessionalChat $chat) => $chat->getUnreadCountForUser('professional', $professional->id));
        }

        $latest = $adminChat?->latestMessage;

        return response()->json([
            'status' => 'success',
            'booking_unread' => $bookingUnread,
            'admin_unread' => $adminUnread,
            'total_unread' => $bookingUnread + $adminUnread,
            'admin' => [
                'chat_id' => $adminChat?->id,
                'title' => 'Admin Support',
                'last_message' => $latest ? [
                    'id' => $latest->id,
                    'message' => $latest->message,
                    'sender_name' => $latest->sender_name,
                    'created_at' => $latest->created_at?->toIso8601String(),
                ] : null,
                'unread_count' => $adminUnread,
            ],
        ]);
    }

    public function bookings(Request $request): JsonResponse
    {
        $professional = $this->professional($request);

        $query = Booking::query()
            ->with(['timedates', 'service'])
            ->where('professional_id', $professional->id)
            ->orderByDesc('id');

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search) {
                $inner->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('service_name', 'like', "%{$search}%")
                    ->orWhere('id', $search);
            });
        }

        $page = $query->paginate(20);
        $conversations = collect($page->items())->map(function (Booking $booking) {
            $last = null;
            $unread = 0;
            if (Schema::hasTable('booking_chats')) {
                $last = BookingChat::query()->where('booking_id', $booking->id)->orderByDesc('id')->first();
                $unread = BookingChat::query()
                    ->where('booking_id', $booking->id)
                    ->where('sender_type', 'customer')
                    ->where('is_read', false)
                    ->count();
            }

            return [
                'booking_id' => $booking->id,
                'customer_name' => $booking->customer_name,
                'service_name' => $booking->service_name ?: $booking->service?->name,
                'status' => $booking->status,
                'last_message' => $last ? [
                    'id' => $last->id,
                    'message' => $last->message,
                    'sender_type' => $last->sender_type,
                    'has_attachment' => filled($last->attachment),
                    'created_at' => $last->created_at?->toIso8601String(),
                ] : null,
                'unread_count' => $unread,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'total_unread' => $conversations->sum('unread_count'),
            'conversations' => $conversations,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function bookingThread(Request $request, int $bookingId): JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $bookingId);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $this->ensureWelcomeMessage($booking);

        $query = BookingChat::query()->where('booking_id', $booking->id)->orderByDesc('id');
        if ($request->filled('before_id')) {
            $query->where('id', '<', (int) $request->query('before_id'));
        }

        $rows = $query->limit(51)->get();
        $hasMore = $rows->count() > 50;
        $messages = $rows->take(50)->sortBy('id')->values()->map(
            fn (BookingChat $message) => $this->presentBookingMessage($message, $booking, $professional)
        );

        $unread = BookingChat::query()
            ->where('booking_id', $booking->id)
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->count();

        BookingChat::query()
            ->where('booking_id', $booking->id)
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json([
            'status' => 'success',
            'booking' => [
                'id' => $booking->id,
                'customer_name' => $booking->customer_name,
                'service_name' => $booking->service_name ?: $booking->service?->name,
                'status' => $booking->status,
            ],
            'messages' => $messages,
            'has_more' => $hasMore,
            'unread_count' => $unread,
        ]);
    }

    public function sendBookingMessage(Request $request, int $bookingId): JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $bookingId);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $request->validate([
            'message' => 'nullable|string|max:5000',
            'attachment' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,pdf,doc,docx',
        ]);

        $text = trim((string) $request->input('message', ''));
        if ($text === '' && ! $request->hasFile('attachment')) {
            return response()->json(['status' => 'error', 'message' => 'Enter a message or attach an allowed file.'], 422);
        }

        if ($text !== '') {
            $blocked = $this->personalInfoError($text);
            if ($blocked) {
                return response()->json(['status' => 'error', 'message' => $blocked], 422);
            }
        }

        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store('chat-attachments', 'public');
        }

        $chat = BookingChat::query()->create([
            'booking_id' => $booking->id,
            'sender_id' => $professional->id,
            'sender_type' => 'professional',
            'message' => $text !== '' ? $text : null,
            'attachment' => $attachmentPath,
            'is_read' => false,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => $this->presentBookingMessage($chat, $booking, $professional),
        ]);
    }

    public function downloadBookingAttachment(Request $request, int $bookingId, int $messageId): StreamedResponse|JsonResponse
    {
        $professional = $this->professional($request);
        $booking = $this->ownedBooking($professional, $bookingId);
        if (! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found.'], 404);
        }

        $message = BookingChat::query()
            ->where('booking_id', $booking->id)
            ->where('id', $messageId)
            ->first();

        if (! $message || ! filled($message->attachment) || ! Storage::disk('public')->exists($message->attachment)) {
            return response()->json(['status' => 'error', 'message' => 'Attachment not found.'], 404);
        }

        return Storage::disk('public')->download($message->attachment, basename((string) $message->attachment));
    }

    public function adminThread(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        if (! Admin::query()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Admin support is unavailable right now.'], 503);
        }

        $chat = AdminProfessionalChat::query()->firstOrCreate([
            'professional_id' => $professional->id,
            'chat_type' => 'admin_professional',
        ]);

        $query = AdminProfessionalChatMessage::query()
            ->with('attachments')
            ->where('chat_id', $chat->id)
            ->orderByDesc('id');
        if ($request->filled('before_id')) {
            $query->where('id', '<', (int) $request->query('before_id'));
        }

        $rows = $query->limit(51)->get();
        $hasMore = $rows->count() > 50;
        $messages = $rows->take(50)->sortBy('id')->values()->map(
            fn (AdminProfessionalChatMessage $message) => $this->presentAdminMessage($message)
        );
        $unread = $chat->getUnreadCountForUser('professional', $professional->id);
        $chat->markAsReadForUser('professional', $professional->id);

        return response()->json([
            'status' => 'success',
            'chat' => [
                'id' => $chat->id,
                'chat_type' => $chat->chat_type,
                'last_message_at' => $chat->last_message_at?->toIso8601String(),
            ],
            'messages' => $messages,
            'has_more' => $hasMore,
            'unread_count' => $unread,
        ]);
    }

    public function sendAdminMessage(Request $request): JsonResponse
    {
        $professional = $this->professional($request);
        $request->validate([
            'message' => 'nullable|string|max:5000',
            'attachment' => 'nullable|file|max:10240',
        ]);

        $text = trim((string) $request->input('message', ''));
        if ($text === '' && ! $request->hasFile('attachment')) {
            return response()->json(['status' => 'error', 'message' => 'Enter a message or attach a file.'], 422);
        }
        if ($text !== '') {
            $blocked = $this->personalInfoError($text);
            if ($blocked) {
                return response()->json(['status' => 'error', 'message' => $blocked], 422);
            }
        }
        if (! Admin::query()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Admin support is unavailable right now.'], 503);
        }

        $chat = AdminProfessionalChat::query()->firstOrCreate([
            'professional_id' => $professional->id,
            'chat_type' => 'admin_professional',
        ]);

        $message = AdminProfessionalChatMessage::query()->create([
            'chat_id' => $chat->id,
            'sender_type' => Professional::class,
            'sender_id' => $professional->id,
            'message' => $text !== '' ? $text : null,
            'is_read' => false,
        ]);

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $extension = $file->getClientOriginalExtension();
            $fileName = time().'_'.uniqid().'.'.$extension;
            $filePath = $file->storeAs('chat_attachments', $fileName, 'public');
            $mimeType = (string) $file->getMimeType();
            $fileType = str_starts_with($mimeType, 'image/') ? 'image' : (str_starts_with($mimeType, 'video/') ? 'video' : 'document');

            AdminProfessionalChatAttachment::query()->create([
                'message_id' => $message->id,
                'original_name' => $file->getClientOriginalName(),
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
            $admin = Admin::query()->first();
            if ($admin) {
                $admin->notify(new NewChatMessage($message, $professional->name));
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to send chat notification: '.$e->getMessage());
        }

        $message->load('attachments');

        return response()->json([
            'status' => 'success',
            'message' => $this->presentAdminMessage($message),
        ]);
    }

    public function downloadAdminAttachment(Request $request, int $attachmentId): StreamedResponse|JsonResponse
    {
        $professional = $this->professional($request);
        $attachment = AdminProfessionalChatAttachment::query()->with('message.chat')->find($attachmentId);
        $chat = $attachment?->message?->chat;
        if (! $attachment || ! $chat || (int) $chat->professional_id !== (int) $professional->id) {
            return response()->json(['status' => 'error', 'message' => 'Attachment not found.'], 404);
        }
        if (! Storage::disk('public')->exists($attachment->file_path)) {
            return response()->json(['status' => 'error', 'message' => 'Attachment not found.'], 404);
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->original_name);
    }

    private function professional(Request $request): Professional
    {
        $professional = $request->user();
        if (! $professional instanceof Professional) {
            abort(403, 'Professional account required.');
        }

        return $professional;
    }

    private function ownedBooking(Professional $professional, int $bookingId): ?Booking
    {
        return Booking::query()
            ->with(['user', 'professional', 'service'])
            ->where('professional_id', $professional->id)
            ->where('id', $bookingId)
            ->first();
    }

    private function ensureWelcomeMessage(Booking $booking): void
    {
        if (! Schema::hasTable('booking_chats') || BookingChat::query()->where('booking_id', $booking->id)->exists()) {
            return;
        }

        $professionalName = $booking->professional?->name ?: 'Professional';
        $customerName = $booking->user?->name ?: ($booking->customer_name ?: 'Customer');
        $serviceName = $booking->service_name ?: ($booking->service?->name ?: 'Service');

        BookingChat::query()->create([
            'booking_id' => $booking->id,
            'sender_id' => 0,
            'sender_type' => 'system',
            'message' => "Hi! You are chatting regarding Booking #{$booking->id} for {$serviceName} between {$customerName} and {$professionalName}.",
            'is_system_message' => true,
            'is_read' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBookingMessage(BookingChat $message, Booking $booking, Professional $professional): array
    {
        if ($message->is_system_message) {
            $senderName = 'System';
        } elseif ($message->sender_type === 'customer') {
            $senderName = $booking->user?->name ?: ($booking->customer_name ?: 'Customer');
        } else {
            $senderName = $professional->name ?: 'Professional';
        }

        $attachment = null;
        if (filled($message->attachment)) {
            $name = basename((string) $message->attachment);
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $attachment = [
                'name' => $name,
                'original_name' => $name,
                'extension' => $extension,
                'is_image' => in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true),
                'download_path' => '/professional/chats/bookings/'.$booking->id.'/attachments/'.$message->id,
            ];
        }

        return [
            'id' => $message->id,
            'booking_id' => $booking->id,
            'message' => $message->message,
            'attachment' => $attachment,
            'sender_id' => (int) $message->sender_id,
            'sender_type' => $message->sender_type,
            'sender_name' => $senderName,
            'is_read' => (bool) $message->is_read,
            'is_system_message' => (bool) $message->is_system_message,
            'created_at' => $message->created_at?->toIso8601String(),
            'formatted_time' => $message->created_at?->format('h:i A'),
            'formatted_date' => $message->created_at?->format('M d, Y'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentAdminMessage(AdminProfessionalChatMessage $message): array
    {
        $senderType = $message->sender_type === Professional::class ? 'professional' : 'admin';

        return [
            'id' => $message->id,
            'chat_id' => $message->chat_id,
            'message' => $message->message,
            'attachments' => collect($message->attachments ?? [])->map(fn (AdminProfessionalChatAttachment $file) => [
                'id' => $file->id,
                'name' => $file->original_name,
                'original_name' => $file->original_name,
                'extension' => pathinfo((string) $file->original_name, PATHINFO_EXTENSION),
                'is_image' => $file->isImage(),
                'human_file_size' => $file->human_file_size,
                'download_path' => '/professional/chats/admin/attachments/'.$file->id,
            ])->values(),
            'sender_id' => (int) $message->sender_id,
            'sender_type' => $senderType,
            'sender_name' => $message->sender_name,
            'is_read' => (bool) $message->is_read,
            'is_system_message' => false,
            'created_at' => $message->created_at?->toIso8601String(),
            'formatted_time' => $message->created_at?->format('h:i A'),
            'formatted_date' => $message->created_at?->format('M d, Y'),
        ];
    }

    private function personalInfoError(string $text): ?string
    {
        if (preg_match('/(\+91|0091|91)[\s\-]?[6-9]\d{9}/', $text) || preg_match('/(?<!\d)[6-9]\d{9}(?!\d)/', $text)) {
            return 'Phone numbers are not allowed in messages. Please use the platform\'s communication features only.';
        }
        if (preg_match('/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/', $text)) {
            return 'Email addresses are not allowed in messages. Please use the platform\'s communication features only.';
        }
        if (preg_match('/(?:instagram|insta|facebook|fb|twitter|x\.com|telegram|tg)\s*[:@]?\s*[A-Za-z0-9._]+/i', $text)) {
            return 'Social media handles are not allowed in messages. Please use the platform\'s communication features only.';
        }

        return null;
    }
}
