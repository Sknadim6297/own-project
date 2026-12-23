<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContactForm;
use App\Models\Help;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public FAQ / legal / contact content for native Profile screens.
 * FAQ and contact reuse the same Help + ContactForm records as the website.
 */
class SiteContentController extends Controller
{
    public function faq(Request $request): JsonResponse
    {
        if (! Schema::hasTable('helps')) {
            return response()->json(['status' => 'success', 'items' => [], 'categories' => []]);
        }

        $query = Help::query()->where('status', 'active');
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('question', 'like', "%{$search}%")
                    ->orWhere('answer', 'like', "%{$search}%");
            });
        }
        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        $items = $query->orderBy('category')->orderByDesc('created_at')->get();

        return response()->json([
            'status' => 'success',
            'categories' => $items->pluck('category')->filter()->unique()->values(),
            'items' => $items->map(fn (Help $row) => [
                'id' => (int) $row->id,
                'category' => (string) ($row->category ?: 'General'),
                'question' => (string) $row->question,
                'answer' => trim(html_entity_decode(strip_tags((string) $row->answer))),
            ])->values(),
        ]);
    }

    public function terms(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'slug' => 'terms',
            'title' => 'Terms and Conditions',
            'lead' => 'Please read our terms of service carefully before using the platform.',
            'sections' => $this->sectionsFromBlade('frontend/sections/terms.blade.php'),
        ]);
    }

    public function privacy(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'slug' => 'privacy',
            'title' => 'Privacy Policy',
            'lead' => 'Your privacy is important to us. Please read how personal information is collected and used.',
            'sections' => $this->sectionsFromBlade('frontend/sections/privacy.blade.php'),
        ]);
    }

    public function professionalTerms(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'slug' => 'professional-terms',
            'version' => (string) config('terms.professional_current_version', '1.0'),
            'title' => 'Professional Terms and Conditions',
            'lead' => 'Please scroll to the end of the agreement before accepting.',
            'sections' => Cache::remember(
                'content.professional-terms.sections.v'.config('terms.professional_current_version', '1.0'),
                now()->addDay(),
                fn () => $this->sectionsFromHtml(view('professional.terms_agreement')->render()),
            ),
        ]);
    }

    public function contact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'digits:10'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'verify' => ['required', 'in:4'],
        ], [
            'verify.in' => 'Please answer the verification question correctly.',
        ]);

        $message = trim($validated['message']);
        if (filled($validated['subject'] ?? null)) {
            $message = 'Subject: '.trim((string) $validated['subject'])."\n\n".$message;
        }

        ContactForm::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?: null,
            'message' => $message,
            'verification_answer' => $validated['verify'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Thank you for your message. We will get back to you soon!',
        ]);
    }

    /**
     * @return list<array{heading: ?string, paragraphs: list<string>}>
     */
    private function sectionsFromBlade(string $relative): array
    {
        $path = resource_path('views/'.$relative);
        if (! is_file($path)) {
            return [['heading' => null, 'paragraphs' => ['Content is temporarily unavailable.']]];
        }

        return $this->sectionsFromHtml((string) file_get_contents($path));
    }

    /**
     * @return list<array{heading: ?string, paragraphs: list<string>}>
     */
    private function sectionsFromHtml(string $raw): array
    {
        if (preg_match('/<article\b[^>]*>(.*)<\/article>/is', $raw, $match)) {
            $raw = $match[1];
        }

        $raw = preg_replace('/@\w+(\([^)]*\))?/', '', $raw) ?? $raw;
        $raw = preg_replace('/\{\{.*?\}\}/s', '', $raw) ?? $raw;
        $raw = preg_replace('/\{!!.*?!!\}/s', '', $raw) ?? $raw;

        $parts = preg_split('/<(h[2-5]|p)\b[^>]*>/i', $raw, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $sections = [];
        $current = ['heading' => null, 'paragraphs' => []];

        for ($i = 0; $i < count($parts); $i++) {
            $token = strtolower(trim($parts[$i]));
            if (in_array($token, ['h2', 'h3', 'h4', 'h5'], true)) {
                $text = $this->plain(preg_replace('/<\/h[2-5]>.*$/is', '', $parts[++$i] ?? '') ?? '');
                if ($text === '') {
                    continue;
                }
                if ($current['heading'] !== null || $current['paragraphs'] !== []) {
                    $sections[] = $current;
                }
                $current = ['heading' => $text, 'paragraphs' => []];
                continue;
            }
            if ($token === 'p') {
                $text = $this->plain(preg_replace('/<\/p>.*$/is', '', $parts[++$i] ?? '') ?? '');
                if ($text !== '') {
                    $current['paragraphs'][] = $text;
                }
            }
        }

        if ($current['heading'] !== null || $current['paragraphs'] !== []) {
            $sections[] = $current;
        }

        return $sections !== []
            ? $sections
            : [['heading' => null, 'paragraphs' => ['Content is temporarily unavailable.']]];
    }

    private function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags($html));
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
