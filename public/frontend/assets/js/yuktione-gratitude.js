/**
 * Phase 4C — Gratitude Journal guided steps (native JS).
 * Preserves all three answer fields in the DOM; shows one step at a time.
 */
(function () {
    'use strict';

    function initGuidedSteps() {
        var form = document.querySelector('[data-gratitude-form]');
        var root = document.querySelector('[data-gratitude-steps], [data-gratitude-carousel]');
        if (!form || !root) return;

        var cards = Array.prototype.slice.call(root.querySelectorAll('[data-gratitude-card]'));
        var dots = Array.prototype.slice.call(root.querySelectorAll('[data-gratitude-dot]'));
        var status = root.querySelector('[data-gratitude-status]');
        var prevBtn = root.querySelector('[data-gratitude-prev]');
        var nextBtn = root.querySelector('[data-gratitude-next]');
        var skipBtn = root.querySelector('[data-gratitude-skip]');
        var nav = root.querySelector('.yk-gratitude-nav');
        var error = form.querySelector('[data-gratitude-error]');
        var progressBar = root.querySelector('[data-gratitude-progress]');
        var minAnswered = Number(form.getAttribute('data-min-answered') || 1);
        var answerMax = Number(form.getAttribute('data-answer-max') || 1000);
        var index = 0;
        var navLockUntil = 0;
        var blurTimer = null;
        var mobileQuery = window.matchMedia ? window.matchMedia('(max-width: 640px)') : null;

        var answerOf = function (card) {
            var field = card.querySelector('[data-gratitude-answer]');
            return field ? field.value.trim() : '';
        };

        var answeredCount = function () {
            return cards.reduce(function (total, card) {
                return total + (answerOf(card) ? 1 : 0);
            }, 0);
        };

        var viewportHeight = function () {
            if (window.visualViewport && window.visualViewport.height) {
                return window.visualViewport.height;
            }
            return window.innerHeight || document.documentElement.clientHeight || 0;
        };

        var isMobileNav = function () {
            return !mobileQuery || mobileQuery.matches;
        };

        var activeAnswerField = function () {
            var active = document.activeElement;
            if (!active || !active.matches) return null;
            return active.matches('[data-gratitude-answer]') ? active : null;
        };

        var keyboardLikelyOpen = function () {
            if (activeAnswerField()) return true;
            if (!window.visualViewport || !window.visualViewport.height) return false;
            var layoutH = window.innerHeight || document.documentElement.clientHeight || 0;
            if (layoutH <= 0) return false;
            // Soft keyboards usually shrink the visual viewport well below the layout height.
            return window.visualViewport.height < (layoutH * 0.75);
        };

        var setNavDocked = function (docked) {
            if (!nav) return;
            nav.classList.toggle('yk-gratitude-nav--docked', !!docked);
            if (!docked) {
                nav.style.bottom = '';
            }
        };

        var setKeyboardOpen = function (open) {
            if (!nav) return;
            nav.classList.toggle('is-keyboard-open', !!open);
            if (open) {
                nav.style.bottom = '';
            }
        };

        var syncNavToVisualViewport = function () {
            if (!nav) return;

            var keyboardOpen = keyboardLikelyOpen();
            setKeyboardOpen(keyboardOpen);

            // While typing, keep the nav in normal flow so it cannot cover the textarea.
            if (!isMobileNav() || keyboardOpen || activeAnswerField()) {
                setNavDocked(false);
                nav.style.bottom = '';
                return;
            }

            setNavDocked(true);

            if (!window.visualViewport) {
                nav.style.bottom = '';
                return;
            }

            // Docked only: lift above residual browser chrome if the visual viewport shrinks.
            var vv = window.visualViewport;
            var inset = Math.max(0, Math.round(window.innerHeight - vv.height - vv.offsetTop));
            nav.style.bottom = inset > 0 ? inset + 'px' : '';
        };

        var ensureNavVisible = function () {
            syncNavToVisualViewport();
            if (!nextBtn || nextBtn.hidden || nextBtn.disabled) return;
            // Never scroll a docked/fixed bar into the middle of the field while typing.
            if (keyboardLikelyOpen() || activeAnswerField()) return;
            var target = nav || nextBtn;
            var rect = target.getBoundingClientRect();
            var viewH = viewportHeight();
            if (rect.bottom > viewH - 12 || rect.top < 0) {
                target.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        };

        var keepFocusedAnswerVisible = function (field) {
            if (!field) return;
            window.requestAnimationFrame(function () {
                try {
                    field.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'smooth' });
                } catch (err) {
                    field.scrollIntoView(true);
                }
            });
        };

        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', syncNavToVisualViewport);
            window.visualViewport.addEventListener('scroll', syncNavToVisualViewport);
        }
        window.addEventListener('resize', syncNavToVisualViewport);
        if (mobileQuery) {
            if (typeof mobileQuery.addEventListener === 'function') {
                mobileQuery.addEventListener('change', syncNavToVisualViewport);
            } else if (typeof mobileQuery.addListener === 'function') {
                mobileQuery.addListener(syncNavToVisualViewport);
            }
        }

        var syncCounts = function () {
            cards.forEach(function (card) {
                var field = card.querySelector('[data-gratitude-answer]');
                var count = card.querySelector('[data-gratitude-count]');
                if (field && count) count.textContent = String(field.value.length);
            });
        };

        var show = function (nextIndex, opts) {
            opts = opts || {};
            index = Math.max(0, Math.min(cards.length - 1, nextIndex));
            cards.forEach(function (card, i) {
                var active = i === index;
                card.classList.toggle('is-active', active);
                card.setAttribute('aria-hidden', active ? 'false' : 'true');
                if (active) card.removeAttribute('hidden');
                else card.setAttribute('hidden', 'hidden');
            });
            dots.forEach(function (dot, i) {
                var active = i === index;
                dot.classList.toggle('is-active', active);
                dot.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            if (status) status.textContent = 'Card ' + (index + 1) + ' of ' + cards.length;
            if (progressBar) {
                var pct = Math.round(((index + 1) / Math.max(1, cards.length)) * 100);
                progressBar.style.width = pct + '%';
                progressBar.setAttribute('aria-valuenow', String(pct));
            }

            var isLast = index >= cards.length - 1;
            var hasAnswer = answerOf(cards[index]) !== '';

            if (prevBtn) prevBtn.hidden = index === 0;

            // Keep Next visible (disabled when empty) so users always see navigation.
            if (nextBtn) {
                nextBtn.hidden = isLast;
                nextBtn.disabled = !hasAnswer;
                nextBtn.setAttribute('aria-disabled', hasAnswer ? 'false' : 'true');
            }

            if (skipBtn) skipBtn.hidden = hasAnswer || isLast;

            syncNavToVisualViewport();

            if (opts.revealNav && hasAnswer && !isLast) {
                ensureNavVisible();
            }
        };

        var go = function (delta) {
            show(index + delta);
            var field = cards[index] && cards[index].querySelector('[data-gratitude-answer]');
            if (field) field.focus();
        };

        var onAnswerEdit = function (field) {
            if (field.value.length > answerMax) {
                field.value = field.value.slice(0, answerMax);
            }
            syncCounts();
            show(index, { revealNav: true });
        };

        cards.forEach(function (card) {
            var field = card.querySelector('[data-gratitude-answer]');
            if (!field) return;
            field.addEventListener('input', function () { onAnswerEdit(field); });
            field.addEventListener('change', function () { onAnswerEdit(field); });
            field.addEventListener('compositionend', function () { onAnswerEdit(field); });
            field.addEventListener('focus', function () {
                if (blurTimer) {
                    window.clearTimeout(blurTimer);
                    blurTimer = null;
                }
                setNavDocked(false);
                setKeyboardOpen(true);
                keepFocusedAnswerVisible(field);
                syncNavToVisualViewport();
            });
            field.addEventListener('blur', function () {
                if (blurTimer) window.clearTimeout(blurTimer);
                // Delay redock so a tap on Next/Skip/Previous still registers.
                blurTimer = window.setTimeout(function () {
                    blurTimer = null;
                    syncNavToVisualViewport();
                }, 220);
            });
        });

        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                if (Date.now() < navLockUntil) return;
                navLockUntil = Date.now() + 350;
                go(-1);
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                if (Date.now() < navLockUntil) return;
                if (nextBtn.disabled || nextBtn.hidden || !answerOf(cards[index])) return;
                navLockUntil = Date.now() + 350;
                go(1);
            });
        }
        if (skipBtn) {
            skipBtn.addEventListener('click', function () {
                if (Date.now() < navLockUntil) return;
                navLockUntil = Date.now() + 350;
                go(1);
            });
        }
        dots.forEach(function (dot) {
            dot.addEventListener('click', function () {
                show(Number(dot.getAttribute('data-card-index') || 0));
                var field = cards[index] && cards[index].querySelector('[data-gratitude-answer]');
                if (field) field.focus();
            });
        });

        form.addEventListener('submit', function (event) {
            if (answeredCount() >= minAnswered) {
                if (error) {
                    error.hidden = true;
                    error.textContent = '';
                }
                return;
            }
            event.preventDefault();
            if (error) {
                error.hidden = false;
                error.textContent = 'Please fill in at least one card before saving.';
            }
            show(0, { revealNav: true });
            var first = cards[0] && cards[0].querySelector('[data-gratitude-answer]');
            if (first) first.focus();
        });

        // Browser-restored / draft values should enable navigation immediately.
        syncCounts();
        show(0, { revealNav: answeredCount() > 0 });
        syncNavToVisualViewport();

        // Re-sync after bfcache restore or delayed autofill.
        window.addEventListener('pageshow', function () {
            syncCounts();
            show(index, { revealNav: answerOf(cards[index]) !== '' });
            syncNavToVisualViewport();
        });
    }

    function initDeleteDialog() {
        var dialog = document.querySelector('[data-gratitude-delete-dialog]');
        var openBtn = document.querySelector('[data-gratitude-delete-open]');
        if (!dialog || !openBtn) return;

        var confirmBtn = dialog.querySelector('[data-gratitude-delete-confirm]');
        var lastFocus = null;

        var open = function () {
            lastFocus = document.activeElement;
            dialog.hidden = false;
            document.body.classList.add('yk-gratitude-dialog-open');
            if (confirmBtn) confirmBtn.focus();
        };

        var close = function () {
            dialog.hidden = true;
            document.body.classList.remove('yk-gratitude-dialog-open');
            if (lastFocus && lastFocus.focus) lastFocus.focus();
        };

        openBtn.addEventListener('click', open);
        dialog.querySelectorAll('[data-gratitude-delete-cancel]').forEach(function (node) {
            node.addEventListener('click', close);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !dialog.hidden) close();
        });
    }

    initGuidedSteps();
    initDeleteDialog();
})();
