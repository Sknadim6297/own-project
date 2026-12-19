<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Professional\EventDetailController;
use App\Http\Controllers\Professional\ProfessionalEventController;
use App\Models\AllEvent;
use App\Models\EventDetail;
use App\Models\Professional;
use App\Services\Professional\ProfessionalEventManager;
use App\Services\Professional\ProfessionalModuleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ProfessionalEventsController extends Controller
{
    public function index(Request $request, ProfessionalEventManager $events): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$events->listPayload($request, $this->professional($request)),
        ]);
    }

    public function store(Request $request, ProfessionalEventManager $events): JsonResponse
    {
        $professional = $this->professional($request);
        $duplicate = $events->recentDuplicate($professional, $request);
        if ($duplicate) {
            return response()->json([
                'status' => 'success',
                'duplicate' => true,
                'message' => 'Event created successfully! Add the detailed information next.',
                'event' => $events->presentDetails($events->findOwned($professional, (int) $duplicate->id)),
            ]);
        }

        try {
            $response = $this->eventWebsite($request, $professional)->store($request);
        } catch (ValidationException $exception) {
            return $this->validationError($exception);
        }

        $eventId = $this->redirectEventId($response) ?? $this->latestEventId($professional, $request);
        if (! $eventId) {
            return $this->websiteFailure($response, 'Unable to create this event.');
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Event created successfully! Add the detailed information next.',
            'event' => $events->presentDetails($events->findOwned($professional, $eventId)),
        ]);
    }

    public function show(Request $request, int $event, ProfessionalEventManager $events): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'event' => $events->presentDetails($events->findOwned($this->professional($request), $event)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function update(Request $request, int $event, ProfessionalEventManager $events): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $row = $events->findOwned($professional, $event);
            $events->assertEditable($row);
            $response = $this->eventWebsite($request, $professional)->update($request, $row);
            if ($failed = $this->redirectFailure($response)) {
                return $failed;
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Event updated successfully! It will be reviewed by admin again.',
                'event' => $events->presentDetails($events->findOwned($professional, $event)),
            ]);
        } catch (ValidationException $exception) {
            return $this->validationError($exception);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function destroy(Request $request, int $event, ProfessionalEventManager $events): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $row = $events->findOwned($professional, $event);
            $events->assertDeletable($row);
            $response = $this->eventWebsite($request, $professional)->destroy($row);
            if ($failed = $this->redirectFailure($response)) {
                return $failed;
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Event deleted successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function detailsIndex(Request $request, ProfessionalEventManager $events): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            ...$events->detailsIndex($request, $this->professional($request)),
        ]);
    }

    public function detailsOptions(Request $request, ProfessionalEventManager $events): JsonResponse
    {
        $payload = $events->detailsIndex($request, $this->professional($request));

        return response()->json([
            'status' => 'success',
            'events' => $payload['events_without_details'],
        ]);
    }

    public function detailsStore(Request $request, ProfessionalEventManager $events): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $eventId = (int) $request->input('event_id');
            $events->findOwned($professional, $eventId);
            $existing = $events->existingDetailForEvent($professional, $eventId);
            if ($existing) {
                return response()->json([
                    'status' => 'success',
                    'duplicate' => true,
                    'message' => 'Event details created successfully.',
                    'detail' => $events->presentEventDetail($existing),
                    'event' => $events->presentDetails($events->findOwned($professional, $eventId)),
                ]);
            }

            $response = $this->detailWebsite($request, $professional)->store($request);
            if ($failed = $this->redirectFailure($response)) {
                return $failed;
            }

            $detail = EventDetail::query()->where('event_id', $eventId)->latest('id')->first();
            if (! $detail) {
                return $this->websiteFailure($response, 'Unable to save event details.');
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Event details created successfully.',
                'detail' => $events->presentEventDetail($detail),
                'event' => $events->presentDetails($events->findOwned($professional, $eventId)),
            ]);
        } catch (ValidationException $exception) {
            return $this->validationError($exception);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function detailsShow(Request $request, int $detail, ProfessionalEventManager $events): JsonResponse
    {
        try {
            $row = $events->findOwnedDetail($this->professional($request), $detail);

            return response()->json([
                'status' => 'success',
                'detail' => $events->presentEventDetail($row),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function detailsUpdate(Request $request, int $detail, ProfessionalEventManager $events): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $row = $events->findOwnedDetail($professional, $detail);
            $request->merge(['event_id' => $row->event_id]);
            $response = $this->detailWebsite($request, $professional)->update($request, $row);
            if ($failed = $this->redirectFailure($response)) {
                return $failed;
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Event details updated successfully.',
                'detail' => $events->presentEventDetail($events->findOwnedDetail($professional, $detail)),
                'event' => $events->presentDetails($events->findOwned($professional, (int) $row->event_id)),
            ]);
        } catch (ValidationException $exception) {
            return $this->validationError($exception);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function detailsDestroy(Request $request, int $detail, ProfessionalEventManager $events): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $row = $events->findOwnedDetail($professional, $detail);
            $events->assertDetailDeletable($row);
            $response = $this->detailWebsite($request, $professional)->destroy($row);
            if ($failed = $this->redirectFailure($response)) {
                return $failed;
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Event details deleted successfully.',
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function bookingsIndex(Request $request, ProfessionalEventManager $events): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                ...$events->bookingsPayload($request, $this->professional($request)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function bookingsShow(Request $request, int $booking, ProfessionalEventManager $events): JsonResponse
    {
        try {
            return response()->json([
                'status' => 'success',
                'booking' => $events->presentBooking($events->findOwnedBooking($this->professional($request), $booking)),
            ]);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    public function bookingsUpdate(Request $request, int $booking, ProfessionalEventManager $events): JsonResponse
    {
        $professional = $this->professional($request);
        try {
            $events->findOwnedBooking($professional, $booking);
            if ($request->filled('payment_status')) {
                throw new ProfessionalModuleException('Professionals cannot mark event payments as paid or change payment status.', 422);
            }
            if ($request->filled('status')) {
                throw new ProfessionalModuleException('Event booking status cannot be updated because the website booking record does not store a status field.', 422);
            }

            throw new ProfessionalModuleException('No supported booking update was provided.', 422);
        } catch (ProfessionalModuleException $exception) {
            return $this->error($exception);
        }
    }

    private function eventWebsite(Request $request, Professional $professional): ProfessionalEventController
    {
        Auth::guard('professional')->setUser($professional);
        $request->headers->set('Accept', 'application/json');

        return app(ProfessionalEventController::class);
    }

    private function detailWebsite(Request $request, Professional $professional): EventDetailController
    {
        Auth::guard('professional')->setUser($professional);
        $request->headers->set('Accept', 'application/json');

        return app(EventDetailController::class);
    }

    private function redirectEventId(mixed $response): ?int
    {
        if (! $response instanceof RedirectResponse) {
            return null;
        }
        $query = [];
        parse_str((string) parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);

        return isset($query['event_id']) && is_numeric($query['event_id']) ? (int) $query['event_id'] : null;
    }

    private function latestEventId(Professional $professional, Request $request): ?int
    {
        $event = AllEvent::query()
            ->where('professional_id', $professional->id)
            ->where('created_by_type', 'professional')
            ->where('heading', trim((string) $request->input('heading', '')))
            ->latest('id')
            ->first();

        return $event?->id;
    }

    private function redirectFailure(mixed $response): ?JsonResponse
    {
        if ($response instanceof JsonResponse && $response->getStatusCode() >= 400) {
            $payload = $response->getData(true);

            return response()->json([
                'status' => 'error',
                'message' => $payload['message'] ?? 'Unable to update this event.',
                'errors' => $payload['errors'] ?? null,
            ], $response->getStatusCode());
        }

        if ($response instanceof RedirectResponse) {
            $errors = $response->getSession()?->get('errors');
            if ($errors) {
                return response()->json([
                    'status' => 'error',
                    'message' => $errors->first(),
                    'errors' => $errors->getMessages(),
                ], 422);
            }
            $error = $response->getSession()?->get('error');
            if (is_string($error) && $error !== '') {
                return response()->json([
                    'status' => 'error',
                    'message' => $error,
                ], 422);
            }
        }

        return null;
    }

    private function websiteFailure(mixed $response, string $fallback): JsonResponse
    {
        return $this->redirectFailure($response) ?? response()->json([
            'status' => 'error',
            'message' => $fallback,
        ], 422);
    }

    private function validationError(ValidationException $exception): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $exception->validator->errors()->first(),
            'errors' => $exception->errors(),
        ], 422);
    }

    private function professional(Request $request): Professional
    {
        $professional = $request->user();
        if (! $professional instanceof Professional) {
            abort(403, 'Professional account required.');
        }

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
