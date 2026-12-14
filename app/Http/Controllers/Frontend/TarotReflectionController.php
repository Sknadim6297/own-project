<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\TarotReading;
use App\Services\ExpertsDiscovery;
use App\Services\TarotDraft;
use App\Services\TarotDrawService;
use App\Services\TarotInterpretationService;
use App\Services\TarotReadingRecorder;
use App\Support\Tarot\TarotCatalog;
use App\Support\Tarot\TarotJourneyReadingContent;
use App\Support\Tarot\TarotJourneyReflection;
use App\Support\Tarot\TarotLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class TarotReflectionController extends Controller
{
    public function intro(TarotDraft $draft)
    {
        $this->assertCustomer();

        // Journey HTML opens on focus (s1). No separate welcome for new readings.
        // Resume unfinished drafts / saved readings; otherwise start fresh → category.
        if ($draft->readable() === null) {
            $draft->startFresh();

            return redirect()->route('tools.tarot.category');
        }

        $savedId = $draft->savedReadingId();
        if ($savedId !== null) {
            return redirect()->route('tools.tarot.history.show', $savedId);
        }

        return redirect()->route($this->resumeRouteName($draft));
    }

    public function start(Request $request, TarotDraft $draft)
    {
        $this->assertCustomer();

        // Explicit restart always clears; otherwise resume an unfinished draft (Career Interest pattern).
        if ($request->boolean('restart') || $draft->readable() === null) {
            $draft->startFresh();

            return redirect()->route('tools.tarot.category');
        }

        $savedId = $draft->savedReadingId();
        if ($savedId !== null) {
            return redirect()->route('tools.tarot.history.show', $savedId);
        }

        return redirect()->route($this->resumeRouteName($draft));
    }

    public function category(TarotDraft $draft)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        return view('frontend.sections.tarot.category', [
            'categories' => TarotCatalog::categories(),
            'selected' => $draft->category(),
            'disclaimer' => TarotCatalog::disclaimer(),
        ]);
    }

    public function storeCategory(Request $request, TarotDraft $draft)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        $data = $request->validate([
            'category' => ['required', 'string', Rule::in(TarotCatalog::categoryKeys())],
        ]);

        $draft->rememberCategory($data['category']);

        return redirect()->route('tools.tarot.question');
    }

    public function question(TarotDraft $draft)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        $category = $draft->category();
        if ($category === null) {
            return redirect()->route('tools.tarot.category');
        }

        $meta = TarotCatalog::categories()[$category];

        return view('frontend.sections.tarot.question', [
            'categoryKey' => $category,
            'categoryLabel' => $meta['label'],
            'examples' => $meta['examples'],
            'question' => $draft->question() ?? '',
            'max' => TarotCatalog::QUESTION_MAX,
            'min' => TarotCatalog::QUESTION_MIN,
        ]);
    }

    public function storeQuestion(Request $request, TarotDraft $draft)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        if ($draft->category() === null) {
            return redirect()->route('tools.tarot.category');
        }

        // Journey HTML: question is optional; Skip clears it; Continue allows empty.
        if ($request->boolean('skip')) {
            $draft->rememberQuestion('');

            return redirect()->route('tools.tarot.spread');
        }

        $data = $request->validate([
            'question' => ['nullable', 'string', 'max:'.TarotCatalog::QUESTION_MAX],
        ]);

        $question = $this->sanitizeQuestion((string) ($data['question'] ?? ''));
        if (mb_strlen($question) > TarotCatalog::QUESTION_MAX) {
            return back()->withErrors(['question' => 'Keep your question under '.TarotCatalog::QUESTION_MAX.' characters.'])->withInput();
        }

        $draft->rememberQuestion($question);

        return redirect()->route('tools.tarot.spread');
    }

    public function spread(TarotDraft $draft)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        if ($draft->category() === null) {
            return redirect()->route('tools.tarot.category');
        }
        if ($draft->question() === null) {
            return redirect()->route('tools.tarot.question');
        }

        // Journey HTML: three-card is selected by default for a new reading.
        $selected = $draft->spreadType() ?? TarotCatalog::SPREAD_THREE;

        return view('frontend.sections.tarot.spread', [
            'spreads' => TarotCatalog::spreads(),
            'selected' => $selected,
            'reversedEnabled' => $draft->reversedEnabled(),
            'cardBackUrl' => asset('frontend/assets/img/tarot/card-back.svg'),
        ]);
    }

    public function storeSpread(Request $request, TarotDraft $draft)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        if ($draft->category() === null || $draft->question() === null) {
            return redirect()->route('tools.tarot.category');
        }

        $data = $request->validate([
            'spread_type' => ['required', 'string', Rule::in(TarotCatalog::spreadKeys())],
            'reversed_enabled' => ['sometimes', 'boolean'],
        ]);

        // Default OFF unless explicitly enabled.
        $reversed = $request->boolean('reversed_enabled');
        $draft->rememberSpread($data['spread_type'], $reversed);

        return redirect()->route('tools.tarot.draw');
    }

    public function draw(TarotDraft $draft, TarotDrawService $draw)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        if ($draft->spreadType() === null) {
            return redirect()->route('tools.tarot.spread');
        }

        try {
            $fan = $draw->ensureFan();
        } catch (RuntimeException $e) {
            return redirect()->route('tools.tarot.spread')->withErrors(['spread_type' => $e->getMessage()]);
        }

        $category = $draft->category();
        $spreadType = $draft->spreadType();
        $needed = (int) $fan['needed'];
        $picked = (int) $fan['picked'];
        $complete = $picked >= $needed;
        $question = $draft->question() ?? '';

        return view('frontend.sections.tarot.draw', [
            'fan' => $fan,
            'question' => $question,
            'categoryLabel' => TarotCatalog::categories()[$category]['label'] ?? '',
            'spreadLabel' => TarotCatalog::spreads()[$spreadType]['label'] ?? '',
            'spreadType' => $spreadType,
            'needed' => $needed,
            'picked' => $picked,
            'complete' => $complete,
            'nextPosition' => $complete
                ? ''
                : ($fan['positions'][$picked]['label'] ?? 'Card'),
            'drawHeading' => $needed === 1 ? 'Pick one card' : 'Pick three cards',
            'drawSub' => filled($question)
                ? '“'.$question.'”'
                : 'Focus on what you want guidance about.',
            'cardBackUrl' => asset('frontend/assets/img/tarot/card-back.svg'),
        ]);
    }

    public function pick(Request $request, TarotDraft $draft, TarotDrawService $draw)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        $data = $request->validate([
            'slot_token' => ['required', 'string', 'max:64'],
            'draw_nonce' => ['required', 'string', 'max:80'],
        ]);

        try {
            $updated = $draw->pick($data['slot_token'], $data['draw_nonce']);
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('tools.tarot.draw')
                ->withErrors(['slot_token' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('tools.tarot.intro')
                ->withErrors(['session' => $e->getMessage()]);
        }

        // Journey HTML: stay on the fan until the user taps "Reveal my cards".
        return redirect()->route('tools.tarot.draw');
    }

    public function reveal(TarotDraft $draft, TarotInterpretationService $interpretation, ExpertsDiscovery $experts)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        try {
            $payload = $this->resolvedReveal($draft, $interpretation);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()
                ->route('tools.tarot.draw')
                ->withErrors(['slot_token' => $e->getMessage()]);
        }

        return view('frontend.sections.tarot.reveal', [
            'reading' => $payload,
            'disclaimer' => TarotCatalog::disclaimer(),
            'discovery' => $experts->forTarotCategory($payload['category'] ?? null),
        ]);
    }

    public function reading(TarotDraft $draft, TarotInterpretationService $interpretation, ExpertsDiscovery $experts)
    {
        $this->assertCustomer();
        $this->ensureDraft($draft);

        try {
            $payload = $this->resolvedReveal($draft, $interpretation);
            $draft->rememberFullReading();
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()
                ->route('tools.tarot.draw')
                ->withErrors(['slot_token' => $e->getMessage()]);
        }

        $discovery = $experts->forTarotCategory($payload['category'] ?? null);
        $savedId = $draft->savedReadingId();
        $payload['share_text'] = $this->shareTextForPayload($payload);

        return view('frontend.sections.tarot.reading', [
            'reading' => $payload,
            'disclaimer' => TarotCatalog::disclaimer(),
            'reflectionPrompt' => TarotCatalog::reflectionPrompt($payload['spread_type'] ?? TarotCatalog::SPREAD_ONE),
            'discovery' => $discovery,
            'savedReadingId' => $savedId,
        ]);
    }

    public function save(Request $request, TarotDraft $draft, TarotReadingRecorder $recorder)
    {
        $this->assertCustomer();

        if ($draft->readable() === null || $draft->revealed() === null) {
            return redirect()
                ->route('tools.tarot.intro')
                ->withErrors(['session' => 'Your reading session expired before it could be saved.']);
        }

        $note = $request->input('user_note');
        if (is_string($note)) {
            $draft->rememberUserNote($note);
        }

        try {
            $reading = $recorder->saveFromDraft();
        } catch (InvalidArgumentException|RuntimeException $e) {
            if (request()->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()
                ->route('tools.tarot.reading')
                ->withErrors(['save' => $e->getMessage()]);
        }

        if (request()->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Reading saved',
                'reading_id' => $reading->id,
                'history_url' => route('tools.tarot.history.show', $reading),
            ]);
        }

        return redirect()
            ->route('tools.tarot.history.show', $reading)
            ->with('status', 'Reading saved');
    }

    public function library()
    {
        $this->assertCustomer();

        return view('frontend.sections.tarot.library', [
            'cards' => TarotLibrary::cards(),
            'filters' => TarotLibrary::FILTERS,
            'backUrl' => url()->previous() !== url()->current()
                ? url()->previous()
                : route('tools.tarot.category'),
        ]);
    }

    public function history()
    {
        $this->assertCustomer();

        $readings = TarotReading::query()
            ->where('user_id', Auth::guard('user')->id())
            ->withCount('cards')
            ->orderByDesc('created_at')
            ->paginate(8)
            ->withQueryString();

        return view('frontend.sections.tarot.history', [
            'readings' => $readings,
        ]);
    }

    public function show(TarotReading $reading)
    {
        $this->assertCustomer();
        $this->assertReadingOwner($reading);

        $reading->load(['cards.card']);

        $cards = $reading->cards->map(function ($row) use ($reading) {
            $isReversed = (bool) $row->is_reversed;
            $cardId = (string) ($row->card?->card_id ?? '');
            $journeyCard = $cardId !== '' ? TarotJourneyReadingContent::forCard($cardId) : null;
            $keywords = $journeyCard
                ? implode(', ', $journeyCard['keywords'])
                : ($isReversed
                    ? (string) ($row->card?->reversed_keywords ?? '')
                    : (string) ($row->card?->upright_keywords ?? ''));
            $line = $journeyCard['line']
                ?? ($isReversed
                    ? (string) ($row->card?->reversed_meaning ?? '')
                    : (string) ($row->card?->upright_meaning ?? ''));
            $action = $journeyCard['action'] ?? '';
            $positionLabel = $this->positionLabel($reading->spread_type, $row->position);
            $imagePath = $row->card?->image_path
                ?: ($cardId !== '' ? 'frontend/assets/img/tarot/cards/'.$cardId.'.webp' : null);

            return [
                'card_id' => $cardId !== '' ? $cardId : null,
                'card_name' => $journeyCard['name'] ?? ($row->card?->card_name ?? 'Card'),
                'arcana' => $row->card?->arcana,
                'suit' => $journeyCard['suit'] ?? $row->card?->suit,
                'number' => $journeyCard['number'] ?? $row->card?->number,
                'position' => $row->position,
                'position_label' => $positionLabel,
                'position_order' => $row->position_order,
                'is_reversed' => $isReversed,
                'orientation_label' => $isReversed ? 'Reversed' : 'Upright',
                'keywords' => $keywords,
                'insight' => $row->insight_text,
                'core_meaning' => $line,
                'journey_line' => $line,
                'journey_action' => $action,
                'suggested_action' => $action,
                'image_path' => $imagePath,
            ];
        })->values()->all();

        $storedJourney = is_array($reading->journey_json) ? $reading->journey_json : null;
        if ($storedJourney !== null) {
            $journey = $storedJourney;
        } else {
            $journey = TarotJourneyReflection::build(
                (string) $reading->category,
                (string) $reading->spread_type,
                $cards
            );
            // Prefer snapshotted story when catalog recomposition would diverge.
            if (is_string($reading->overall_reflection) && $reading->overall_reflection !== '') {
                $journey['story'] = $reading->overall_reflection;
            }
        }

        $payload = [
            'id' => $reading->id,
            'completion_key' => $reading->completion_key,
            'cards' => $cards,
            'overall_reflection' => $reading->overall_reflection ?? ($journey['story'] ?? null),
            'journey' => $journey,
            'user_note' => $reading->user_note ?? null,
            'category' => $reading->category,
            'category_label' => TarotCatalog::categoryLabel($reading->category),
            'question' => $reading->question,
            'spread_type' => $reading->spread_type,
            'reversed_enabled' => (bool) $reading->reversed_enabled,
            'saved_at' => $reading->created_at,
            'share_text' => TarotLibrary::shareText(
                TarotCatalog::categoryLabel($reading->category),
                array_map(static fn (array $c) => (string) ($c['card_name'] ?? ''), $cards),
                (string) ($journey['one_line'] ?? '')
            ),
        ];

        return view('frontend.sections.tarot.show', [
            'reading' => $payload,
            'model' => $reading,
            'disclaimer' => TarotCatalog::disclaimer(),
            'reflectionPrompt' => TarotCatalog::reflectionPrompt($reading->spread_type),
            'discovery' => app(ExpertsDiscovery::class)->forTarotCategory($reading->category),
        ]);
    }

    private function resolvedReveal(TarotDraft $draft, TarotInterpretationService $interpretation): array
    {
        $existing = $draft->readable();
        if (is_array($existing)
            && in_array($existing['step'] ?? null, ['reveal', 'reading'], true)
            && is_array($existing['revealed'] ?? null)) {
            $revealed = $existing['revealed'];
            // Step 8: hydrate journey composition for drafts revealed before this payload existed.
            if (! is_array($revealed['journey'] ?? null) && is_array($revealed['cards'] ?? null)) {
                $revealed['journey'] = \App\Support\Tarot\TarotJourneyReflection::build(
                    (string) ($revealed['category'] ?? 'general-guidance'),
                    (string) ($revealed['spread_type'] ?? \App\Support\Tarot\TarotCatalog::SPREAD_ONE),
                    $revealed['cards']
                );
                $revealed['overall_reflection'] = $revealed['journey']['story'] ?? ($revealed['overall_reflection'] ?? null);
                $draft->rememberReveal($revealed);
            }

            return $revealed;
        }

        return $interpretation->revealFromDraft();
    }

    private function assertReadingOwner(TarotReading $reading): void
    {
        if ((int) $reading->user_id !== (int) Auth::guard('user')->id()) {
            abort(403);
        }
    }

    private function positionLabel(string $spreadType, string $position): string
    {
        foreach (TarotCatalog::spreads()[$spreadType]['positions'] ?? [] as $meta) {
            if ($meta['key'] === $position) {
                return $meta['label'];
            }
        }

        return ucwords(str_replace('_', ' ', $position));
    }

    private function positionPrompt(string $spreadType, string $position): string
    {
        foreach (TarotCatalog::spreads()[$spreadType]['positions'] ?? [] as $meta) {
            if ($meta['key'] === $position) {
                return $meta['prompt'];
            }
        }

        return 'What may be useful to notice here?';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function shareTextForPayload(array $payload): string
    {
        $journey = is_array($payload['journey'] ?? null) ? $payload['journey'] : [];
        $focus = (string) ($journey['focus_label'] ?? ($payload['category_label'] ?? TarotCatalog::categoryLabel((string) ($payload['category'] ?? 'general-guidance'))));
        $cards = is_array($payload['cards'] ?? null) ? $payload['cards'] : [];
        $names = [];
        foreach ($cards as $card) {
            if (is_array($card) && isset($card['card_name'])) {
                $names[] = (string) $card['card_name'];
            }
        }

        return TarotLibrary::shareText($focus, $names, (string) ($journey['one_line'] ?? ''));
    }

    private function assertCustomer(): void
    {
        if (! Auth::guard('user')->check()) {
            abort(403);
        }
    }

    private function ensureDraft(TarotDraft $draft): void
    {
        if ($draft->readable() === null) {
            $draft->startFresh();
        }
    }

    private function sanitizeQuestion(string $raw): string
    {
        $text = str_replace("\0", '', $raw);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Resume to the earliest incomplete step for an unfinished session draft.
     */
    private function resumeRouteName(TarotDraft $draft): string
    {
        $state = $draft->readable();
        if ($state === null) {
            return 'tools.tarot.category';
        }

        if (($state['step'] ?? null) === 'reading' && is_array($state['revealed'] ?? null)) {
            return 'tools.tarot.reading';
        }

        if (is_array($state['revealed'] ?? null) || ($state['step'] ?? null) === 'reveal') {
            return 'tools.tarot.reveal';
        }

        if (is_string($state['spread_type'] ?? null)) {
            return 'tools.tarot.draw';
        }

        if (is_string($state['question'] ?? null)) {
            return 'tools.tarot.spread';
        }

        if (is_string($state['category'] ?? null)) {
            return 'tools.tarot.question';
        }

        return 'tools.tarot.category';
    }
}
