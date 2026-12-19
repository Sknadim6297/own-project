<?php

namespace App\Services\Professional;

use App\Models\Booking;
use App\Models\BookingChat;
use App\Models\Professional;
use App\Support\Chat\ChatPersonalInfoGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfessionalBookingChatManager
{
    public function unreadCount(Professional $professional): int
    {
        $bookingIds = Booking::where('professional_id', $professional->id)->pluck('id');

        return BookingChat::whereIn('booking_id', $bookingIds)
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->where('is_system_message', false)
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function conversations(Request $request, Professional $professional): array
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 20), 1), 50);

        $query = Booking::query()
            ->with(['user', 'service'])
            ->where('professional_id', $professional->id);

        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                if (ctype_digit($search)) {
                    $inner->orWhere('id', (int) $search);
                }
                $inner->orWhere('service_name', 'like', '%'.$search.'%')
                    ->orWhere('customer_name', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($user) use ($search) {
                        $user->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    })
                    ->orWhereIn('id', BookingChat::query()->where('message', 'like', '%'.$search.'%')->select('booking_id'));
            });
        }

        $latestIds = BookingChat::query()
            ->selectRaw('MAX(id) as id')
            ->whereIn('booking_id', (clone $query)->select('id'))
            ->groupBy('booking_id')
            ->pluck('id');

        $latest = BookingChat::query()->whereIn('id', $latestIds)->get()->keyBy('booking_id');
        $unread = BookingChat::query()
            ->whereIn('booking_id', (clone $query)->select('id'))
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->where('is_system_message', false)
            ->selectRaw('booking_id, COUNT(*) as unread_count')
            ->groupBy('booking_id')
            ->pluck('unread_count', 'booking_id');

        $page = $query
            ->orderByRaw('(select max(created_at) from booking_chats where booking_chats.booking_id = bookings.id) desc')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'total_unread' => $this->unreadCount($professional),
            'conversations' => $page->getCollection()->map(function (Booking $booking) use ($latest, $unread) {
                $last = $latest->get($booking->id);

                return [
                    'booking_id' => (int) $booking->id,
                    'customer_name' => $booking->user?->name,
                    'service_name' => $booking->service_name ?? $booking->service?->name,
                    'status' => $booking->status,
                    'last_message' => $last ? [
                        'id' => (int) $last->id,
                        'message' => $last->message,
                        'sender_type' => $last->sender_type,
                        'has_attachment' => filled($last->attachment),
                        'created_at' => optional($last->created_at)?->toIso8601String(),
                    ] : null,
                    'unread_count' => (int) ($unread[$booking->id] ?? 0),
                ];
            })->values()->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function messages(Request $request, Professional $professional, int $bookingId): array
    {
        $booking = $this->ownedBooking($professional, $bookingId);
        $this->ensureWelcome($booking);

        $perPage = min(max((int) $request->input('per_page', 40), 1), 80);
        $beforeId = (int) $request->input('before_id', 0);

        $query = BookingChat::query()
            ->where('booking_id', $booking->id)
            ->orderByDesc('id');

        if ($beforeId > 0) {
            $query->where('id', '<', $beforeId);
        }

        $rows = $query->limit($perPage + 1)->get();
        $hasMore = $rows->count() > $perPage;
        $page = $rows->take($perPage)->sortBy('id')->values();

        if ($beforeId === 0) {
            BookingChat::where('booking_id', $booking->id)
                ->where('sender_type', 'customer')
                ->where('is_read', false)
                ->update(['is_read' => true]);
        }

        return [
            'booking' => [
                'id' => (int) $booking->id,
                'customer_name' => $booking->user?->name,
                'service_name' => $booking->service_name ?? $booking->service?->name,
                'status' => $booking->status,
            ],
            'messages' => $page->map(fn (BookingChat $message) => $this->presentMessage($message, $booking))->all(),
            'has_more' => $hasMore,
            'unread_count' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(Request $request, Professional $professional, int $bookingId): array
    {
        $booking = $this->ownedBooking($professional, $bookingId);

        $request->validate([
            'message' => 'required_without:attachment|nullable|string|max:5000',
            'attachment' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,pdf,doc,docx',
        ]);

        $text = trim((string) $request->input('message', ''));
        if ($text === '' && ! $request->hasFile('attachment')) {
            throw new ProfessionalModuleException('Enter a message or attach an allowed file.');
        }

        if ($text !== '') {
            $personal = ChatPersonalInfoGuard::detect($text);
            if ($personal['detected']) {
                throw new ProfessionalModuleException($personal['message']);
            }
        }

        $duplicate = BookingChat::query()
            ->where('booking_id', $booking->id)
            ->where('sender_type', 'professional')
            ->where('sender_id', $professional->id)
            ->where('created_at', '>=', now()->subSeconds(4))
            ->orderByDesc('id')
            ->first();

        if (
            $duplicate
            && trim((string) $duplicate->message) === $text
            && ((bool) $duplicate->attachment) === $request->hasFile('attachment')
            && ! $request->hasFile('attachment')
        ) {
            return [
                'duplicate' => true,
                'message' => $this->presentMessage($duplicate, $booking->loadMissing(['user', 'professional', 'service'])),
            ];
        }

        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store('chat-attachments', 'public');
        }

        $chat = BookingChat::create([
            'booking_id' => $booking->id,
            'sender_id' => $professional->id,
            'sender_type' => 'professional',
            'message' => $text !== '' ? $text : null,
            'attachment' => $attachmentPath,
            'is_read' => false,
        ]);

        $booking->loadMissing(['user', 'professional', 'service']);

        return [
            'duplicate' => false,
            'message' => $this->presentMessage($chat, $booking),
        ];
    }

    public function download(Professional $professional, int $bookingId, int $messageId): BinaryFileResponse
    {
        $booking = $this->ownedBooking($professional, $bookingId);
        $message = BookingChat::query()
            ->where('booking_id', $booking->id)
            ->where('id', $messageId)
            ->first();

        if (! $message || ! $message->attachment) {
            throw new ProfessionalModuleException('Attachment not found.', 404);
        }

        $relative = ltrim(str_replace('\\', '/', (string) $message->attachment), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            throw new ProfessionalModuleException('Attachment not found.', 404);
        }

        $path = Storage::disk('public')->path($relative);
        if (! is_file($path)) {
            throw new ProfessionalModuleException('Attachment not found.', 404);
        }

        return response()->download($path, basename($relative));
    }

    public function ownedBooking(Professional $professional, int $bookingId): Booking
    {
        $booking = Booking::with(['user', 'professional', 'service'])->find($bookingId);
        if (! $booking) {
            throw new ProfessionalModuleException('Booking not found.', 404);
        }
        if ((int) $booking->professional_id !== (int) $professional->id) {
            throw new ProfessionalModuleException('You cannot access this chat.', 403);
        }

        return $booking;
    }

    public function ensureWelcome(Booking $booking): void
    {
        if (BookingChat::where('booking_id', $booking->id)->exists()) {
            return;
        }

        $professionalName = $booking->professional ? $booking->professional->name : 'Professional';
        $customerName = $booking->user ? $booking->user->name : 'Customer';
        $serviceName = $booking->service_name ?? ($booking->service->name ?? 'Service');

        BookingChat::create([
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
    private function presentMessage(BookingChat $message, Booking $booking): array
    {
        if ($message->is_system_message) {
            $senderName = 'System';
        } elseif ($message->sender_type === 'customer') {
            $senderName = $booking->user ? $booking->user->name : 'Customer';
        } else {
            $senderName = $booking->professional ? $booking->professional->name : 'Professional';
        }

        $attachment = null;
        if ($message->attachment) {
            $name = basename((string) $message->attachment);
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $attachment = [
                'name' => $name,
                'extension' => $extension,
                'is_image' => in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true),
                'download_path' => '/professional/chats/bookings/'.$booking->id.'/messages/'.$message->id.'/attachment',
            ];
        }

        return [
            'id' => (int) $message->id,
            'booking_id' => (int) $message->booking_id,
            'message' => $message->message,
            'attachment' => $attachment,
            'sender_id' => (int) $message->sender_id,
            'sender_type' => $message->sender_type,
            'sender_name' => $senderName,
            'is_read' => (bool) $message->is_read,
            'is_system_message' => (bool) $message->is_system_message,
            'created_at' => optional($message->created_at)?->toIso8601String(),
            'formatted_time' => optional($message->created_at)?->format('h:i A'),
            'formatted_date' => optional($message->created_at)?->format('M d, Y'),
        ];
    }
}
