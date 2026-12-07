<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\PsychologyGuidedMeditationSession;
use App\Models\Tool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class GuidedMeditationsController extends Controller
{
    private const MEDITATIONS = ['stress', 'focus', 'sleep', 'restless', 'low', 'pause'];

    public function create(): View
    {
        $this->requireAvailable();

        $userId = Auth::guard('user')->id();
        if (! $userId) {
            session(['url.intended' => route('tools.guided-meditations')]);
        }
        $history = $userId
            ? PsychologyGuidedMeditationSession::query()
                ->where('user_id', $userId)
                ->orderByDesc('completed_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (PsychologyGuidedMeditationSession $session) => $this->present($session))
                ->all()
            : [];

        return view('frontend.sections.guided-meditations', [
            'authenticated' => $userId !== null,
            'history' => $history,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireAvailable();

        $userId = Auth::guard('user')->id();
        if (! $userId) {
            session(['url.intended' => route('tools.guided-meditations')]);

            return response()->json([
                'message' => 'Sign in to save meditation sessions to your account.',
                'login_url' => route('login'),
            ], 401);
        }

        $data = $request->validate([
            'id' => ['required', 'string', Rule::in(self::MEDITATIONS)],
            'min' => ['required', 'integer', 'between:1,60'],
            'after' => ['nullable', 'integer', 'between:0,4'],
            'lang' => ['required', 'string', Rule::in(['en', 'hi'])],
            'j' => ['nullable', 'array', 'max:4'],
            'j.*.c' => ['nullable', 'array', 'max:6'],
            'j.*.c.*' => ['integer', 'between:0,10', 'distinct'],
            'j.*.t' => ['nullable', 'string', 'max:200'],
        ]);

        $reflections = collect($data['j'] ?? [])
            ->map(fn (array $answer) => [
                'c' => array_values(array_unique($answer['c'] ?? [])),
                't' => trim(str_replace("\0", '', (string) ($answer['t'] ?? ''))),
            ])
            ->values()
            ->all();

        $session = PsychologyGuidedMeditationSession::query()->create([
            'user_id' => $userId,
            'meditation_key' => $data['id'],
            'duration_minutes' => $data['min'],
            'mood_after' => $data['after'] ?? null,
            'language' => $data['lang'],
            'reflections' => $reflections,
            'completed_at' => now(),
        ]);

        return response()->json(['entry' => $this->present($session)], 201);
    }

    public function destroy(int $session): JsonResponse
    {
        $this->requireAvailable();

        $userId = Auth::guard('user')->id();
        if (! $userId) {
            return response()->json(['message' => 'Sign in to manage saved sessions.'], 401);
        }

        $record = PsychologyGuidedMeditationSession::query()
            ->where('user_id', $userId)
            ->findOrFail($session);
        $record->delete();

        return response()->json(['deleted' => true]);
    }

    private function present(PsychologyGuidedMeditationSession $session): array
    {
        return [
            'entry' => $session->id,
            't' => $session->completed_at->getTimestamp() * 1000,
            'id' => $session->meditation_key,
            'min' => $session->duration_minutes,
            'after' => $session->mood_after,
            'lang' => $session->language,
            'j' => $session->reflections ?? [],
        ];
    }

    private function requireAvailable(): void
    {
        $tool = Tool::query()->where('slug', 'guided-meditations')->first();
        abort_unless($tool && $tool->canLaunch(), 404);
    }
}
