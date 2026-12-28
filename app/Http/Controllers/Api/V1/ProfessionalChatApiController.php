<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\ImageHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminProfessionalChat;
use App\Models\AdminProfessionalChatAttachment;
use App\Models\AdminProfessionalChatMessage;
use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\Professional;
use App\Notifications\NewChatMessage;
use App\Support\Chat\ChatPersonalInfoGuard;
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
                    'sender_type' => $latest->sender_type === Professional::class ? 'professional' : 'admin',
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
        $hasChats = Schema::hasTable('booking_chats');
        $unreadOnly = $request->query('filter') === 'unread';
        $notSystem = fn ($q) => $q->where('is_system_message', false)->orWhereNull('is_system_message');

        $query = Booking::query()
            ->select('bookings.*')
            ->with(['service', 'user.customerProfile'])
            ->where('professional_id', $professional->id);

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('service_name', 'like', "%{$search}%");
                if (preg_match('/^#?(\d+)$/', $search, $match)) {
                    $inner->orWhere('id', (int) $match[1]);
                }
            });
        }

        if ($hasChats) {
            $query->addSelect([
                'last_chat_at' => BookingChat::query()
                    ->selectRaw('max(created_at)')
                    ->whereColumn('booking_id', 'bookings.id')
                    ->where($notSystem),
            ]);
            if ($unreadOnly) {
                $query->whereExists(fn ($exists) => $exists->selectRaw('1')
                    ->from('booking_chats')
                    ->whereColumn('booking_chats.booking_id', 'bookings.id')
                    ->where('sender_type', 'customer')
                    ->where('is_read', false));
            }
            $query->orderByRaw('last_chat_at IS NULL')->orderByDesc('last_chat_at');
        } elseif ($unreadOnly) {
            $query->whereRaw('1 = 0');
        }

        $page = $query->orderByDesc('bookings.id')->paginate(20);
        $bookingIds = collect($page->items())->pluck('id');

        $lastMessages = collect();
        $unreadByBooking = collect();
        if ($hasChats && $bookingIds->isNotEmpty()) {
            $lastIds = BookingChat::query()
                ->whereIn('booking_id', $bookingIds)
                ->where($notSystem)
                ->selectRaw('max(id) as id')
                ->groupBy('booking_id')
                ->pluck('id');
            $lastMessages = BookingChat::query()->whereIn('id', $lastIds)->get()->keyBy('booking_id');
            $unreadByBooking = BookingChat::query()
                ->whereIn('booking_id', $bookingIds)
                ->where('sender_type', 'customer')
                ->where('is_read', false)
                ->selectRaw('booking_id, count(*) as unread')
                ->groupBy('booking_id')
                ->pluck('unread', 'booking_id');
        }

        $host = $request->getSchemeAndHttpHost();
        $conversations = collect($page->items())->map(function (Booking $booking) use ($lastMessages, $unreadByBooking, $host) {
            $last = $lastMessages->get($booking->id);
            $attachment = $last && filled($last->attachment) ? basename((string) $last->attachment) : null;

            return [
                'booking_id' => $booking->id,
                'customer_name' => $booking->customer_name ?: $booking->user?->name,
                'customer_avatar_url' => $this->customerAvatarUrl($booking, $host),
                'service_name' => $booking->service_name ?: $booking->service?->name,
                'status' => $booking->status,
                'last_message' => $last ? [
                    'id' => $last->id,
                    'message' => $last->message,
                    'sender_type' => $last->sender_type,
                    'has_attachment' => $attachment !== null,
                    'attachment_name' => $attachment,
                    'attachment_is_image' => $attachment !== null
                        && in_array(strtolower(pathinfo($attachment, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true),
                    'created_at' => $last->created_at?->toIso8601String(),
                ] : null,
                'unread_count' => (int) ($unreadByBooking->get($booking->id) ?? 0),
            ];
        })->values();

        $totalUnread = $hasChats
            ? BookingChat::query()
                ->whereIn('booking_id', Booking::query()->select('id')->where('professional_id', $professional->id))
                ->where('sender_type', 'customer')
                ->where('is_read', false)
                ->count()
            : 0;

        return response()->json([
            'status' => 'success',
            'total_unread' => $totalUnread,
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
                'customer_name' => $booking->customer_name ?: $booking->user?->name,
                'customer_avatar_url' => $this->customerAvatarUrl($booking, $request->getSchemeAndHttpHost()),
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
        $check = ChatPersonalInfoGuard::detect($text);

        return ($check['detected'] ?? false) ? (string) $check['message'] : null;
    }

    private function customerAvatarUrl(Booking $booking, string $host): ?string
    {
        $user = $booking->user;
        if (! $user) {
            return null;
        }
        $url = ImageHelper::customerAvatarUrl($user, $user->customerProfile);
        if ($url === ImageHelper::publicUrl('frontend/assets/img/avatar.jpg')) {
            return null;
        }

        return str_starts_with($url, 'http') ? $url : $host.$url;
    }
}
