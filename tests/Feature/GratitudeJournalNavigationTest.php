<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Tests\TestCase;

class GratitudeJournalNavigationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckActiveSession::class,
            \App\Http\Middleware\TrackUserSession::class,
        ]);
    }

    public function test_compose_keeps_save_disabled_until_a_card_has_an_answer(): void
    {
        $response = $this->get(route('tools.psychology.gratitude'));

        $response->assertOk()
            ->assertSee('data-gratitude-composer', false)
            ->assertSee('data-gratitude-save', false)
            ->assertSee('yuktione-gratitude.js', false);

        $html = $response->getContent();

        $this->assertMatchesRegularExpression(
            '/data-gratitude-save[^>]*\bdisabled\b/i',
            $html,
            'Save should render disabled before an answer is entered.'
        );
    }

    public function test_week_strip_shows_the_latest_seven_days_with_today_last(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', 'Asia/Kolkata'));

        try {
            $html = $this->get(route('tools.psychology.gratitude'))
                ->assertOk()
                ->getContent();

            $positions = array_map(
                fn (string $day) => strpos($html, '<small>'.$day.'</small>'),
                ['Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun', 'Mon']
            );

            $this->assertNotContains(false, $positions);
            $this->assertSame($positions, array_values($positions));
            $this->assertSame($positions, collect($positions)->sort()->values()->all());
            $this->assertMatchesRegularExpression('/<span class="[^"]*\bis-today\b[^"]*">\s*7\s*<\/span>/', $html);
            $this->assertSame(1, preg_match_all('/class="[^"]*\bis-today\b[^"]*"/', $html));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_gratitude_script_updates_suggestions_and_save_state(): void
    {
        $path = public_path('frontend/assets/js/yuktione-gratitude.js');
        $this->assertFileExists($path);
        $js = file_get_contents($path);

        $this->assertStringContainsString('function initComposer()', $js);
        $this->assertStringContainsString("addEventListener('input'", $js);
        $this->assertStringContainsString('renderSuggestions()', $js);
        $this->assertStringContainsString("setAttribute('aria-pressed'", $js);
        $this->assertStringContainsString("input.name = 'feelings[]'", $js);
        $this->assertStringContainsString('selectedFeelings.length >= 3', $js);
        $this->assertStringContainsString('saveButton.disabled = count < minAnswered', $js);
        $this->assertStringContainsString('Please fill in at least one card before saving.', $js);
    }

    public function test_gratitude_css_styles_inline_cards_and_fixed_save_bar(): void
    {
        $path = public_path('frontend/assets/css/yuktione-gratitude.css');
        $this->assertFileExists($path);
        $css = file_get_contents($path);

        $this->assertStringContainsString('.yk-gratitude__cards', $css);
        $this->assertStringContainsString('grid-template-columns: repeat(3, minmax(0, 1fr))', $css);
        $this->assertStringContainsString('.yk-gratitude__cta', $css);
        $this->assertStringContainsString('.yk-gratitude__mood', $css);
        $this->assertStringContainsString('.yk-gratitude__badges', $css);
        $this->assertStringContainsString('position: fixed', $css);
        $this->assertStringContainsString('.yk-gratitude__save--dock:disabled', $css);
        $this->assertMatchesRegularExpression('/\.yk-gratitude__week-day > span\.is-written:not\(\.is-today\)\s*\{\s*background:\s*#fafafa;/', $css);
        $this->assertMatchesRegularExpression('/\.yk-gratitude__week-day > span\.is-today\s*\{\s*background:\s*#a3175a;/', $css);
        $this->assertStringNotContainsString('--yk-lavender', $css);
    }

    public function test_legacy_guided_journal_script_remains_compatible(): void
    {
        $path = public_path('frontend/assets/js/yuktione-gratitude.js');
        $js = file_get_contents($path);

        $this->assertStringContainsString("addEventListener('input'", $js);
        $this->assertStringContainsString("addEventListener('change'", $js);
        $this->assertStringContainsString("addEventListener('compositionend'", $js);
        $this->assertStringContainsString('nextBtn.disabled = !hasAnswer', $js);
        $this->assertStringContainsString('ensureNavVisible', $js);
        $this->assertStringContainsString('scrollIntoView', $js);
        $this->assertStringContainsString('syncNavToVisualViewport', $js);
        $this->assertStringContainsString('visualViewport', $js);
        $this->assertStringContainsString('navLockUntil', $js);
        $this->assertStringContainsString("addEventListener('pageshow'", $js);
        $this->assertStringContainsString('yk-gratitude-nav--docked', $js);
        $this->assertStringContainsString('is-keyboard-open', $js);
        $this->assertStringContainsString('keyboardLikelyOpen', $js);
        $this->assertStringContainsString("addEventListener('focus'", $js);
        $this->assertStringContainsString("addEventListener('blur'", $js);
    }
}
