<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Professional\ProfessionalAdminChatManager;
use App\Services\Professional\ProfessionalBookingChatManager;
use App\Services\Professional\ProfessionalModuleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfessionalChatsController extends Controller
{
    public function unread(
        Request $request,
        ProfessionalBookingChatManager $bookingChats,
        ProfessionalAdminChatManager $adminChats,
    ): JsonResponse {
        $professional = $this->professional($request);
        $bookingUnread = $bookingChats->unreadCount($professional);
        $adminUnread = $adminChats->unreadCount($professional);

        return response()->json([
            'status' => 'success',
            'booking_unread' => $bookingUnread,
            'admin_unread' => $adminUnread,
            'total_unread' => $bookingUnread + $adminUnread,
            'admin' => $adminChats->preview($professional),
        ]);
    }

    public function bookingIndex(Request $request, ProfessionalBookingChatManager $chats): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$chats->conversations($request, $this->professional($request)),
        ]);
    }

    public function bookingMessages(Request $request, int $booking, ProfessionalBookingChatManager $chats): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                ...$chats->messages($request, $this->professional($request), $booking),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function bookingSend(Request $request, int $booking, ProfessionalBookingChatManager $chats): JsonResponse
    {
        try {
            $result = $chats->send($request, $this->professional($request), $booking);

            return response()->json([
                'status' => 'success',
                ...$result,
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function bookingDownload(
        Request $request,
        int $booking,
        int $message,
        ProfessionalBookingChatManager $chats,
    ): BinaryFileResponse|JsonResponse {
        try {
            return $chats->download($this->professional($request), $booking, $message);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function adminShow(Request $request, ProfessionalAdminChatManager $chats): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                ...$chats->conversation($request, $this->professional($request)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function adminSend(Request $request, ProfessionalAdminChatManager $chats): JsonResponse
    {
        try {
            $result = $chats->send($request, $this->professional($request));

            return response()->json([
                'status' => 'success',
                ...$result,
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function adminDownload(Request $request, int $attachment, ProfessionalAdminChatManager $chats): BinaryFileResponse|JsonResponse
    {
        try {
            return $chats->download($this->professional($request), $attachment);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    private function professional(Request $request): Professional
    {
        $professional = $request->user();
        if (! $professional instanceof Professional) {
            abort(403, 'Professional account required.');
        }
        $professional->loadMissing('profile');

        return $professional;
    }

    private function error(ProfessionalModuleException $exception): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $exception->getMessage(),
        ], $exception->status);
    }
}
