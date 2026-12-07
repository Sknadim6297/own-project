/**
 * Phase 4C — Gratitude Journal guided steps (native JS).
 * Preserves all three answer fields in the DOM; shows one step at a time.
 */
(function () {
    'use strict';

    function initComposer() {
        var form = document.querySelector('[data-gratitude-composer]');
        if (!form) return;

        var notes = Array.prototype.slice.call(form.querySelectorAll('[data-gratitude-note]'));
        var saveButton = document.querySelector('[data-gratitude-save]');
        var progress = document.querySelector('[data-gratitude-progress]');
        var error = form.querySelector('[data-gratitude-error]');
        var feelingPicker = form.querySelector('[data-gratitude-feelings]');
        var feelingButtons = feelingPicker
            ? Array.prototype.slice.call(feelingPicker.querySelectorAll('[data-feeling]'))
            : [];
        var feelingInputs = form.querySelector('[data-gratitude-feeling-inputs]');
        var selectedFeelings = feelingButtons.filter(function (button) {
            return button.getAttribute('aria-pressed') === 'true';
        }).map(function (button) {
            return button.getAttribute('data-feeling');
        });
        var maxLength = Number(form.getAttribute('data-answer-max') || 1000);
        var minAnswered = Number(form.getAttribute('data-min-answered') || 1);
        var questionPrompts = {
            'something-good-today': [
                'What was one good thing about your day?',
                'What is something good that happened today?',
                'What made you smile today?',
                'What was the best part of your day?',
                'What small thing went right today?'
            ],
            'someone-i-appreciate': [
                'Who is someone you appreciate?',
                'Who helped you recently?',
                'Who made your day better?',
                'Who are you thankful to have in your life?'
            ],
            'something-about-myself': [
                'What is something you appreciate about yourself?',
                'What did you do well today?',
                'What effort are you proud of?',
                'What strength helped you today?'
            ]
        };
        var suggestions = {
            'something-good-today': [
                'Family time', 'Good food', 'Work went well', 'Good sleep', 'A good laugh',
                'Some rest', 'A cup of chai', 'A walk or exercise', 'Prayer / pooja', 'Good music',
                'A kind message', 'Learned something new', 'Nice weather', 'Time in nature',
                'A good movie or show', 'A small win', 'Good health', 'A celebration'
            ],
            'someone-i-appreciate': [
                'Mom', 'Dad', 'Partner', 'A friend', 'My child', 'A colleague',
                'Brother / sister', 'Grandparents', 'In-laws', 'My boss',
                'A teacher or mentor', 'My doctor', 'A neighbour', 'Help at home',
                'A delivery person', 'A driver', 'A stranger', 'My pet'
            ],
            'something-about-myself': [
                'I stayed patient', 'I worked hard', 'I helped someone', 'I took care of myself',
                'I kept going', 'I stayed calm', 'I made someone smile', 'I asked for help',
                'I said no when needed', 'I finished what I started', 'I tried something new',
                'I learned something', 'I ate well', 'I exercised', 'I saved money',
                'I spent time with family', 'I forgave someone', 'I was honest'
            ]
        };

        function segments(field) {
            return field.value.split(',').map(function (value) {
                return value.trim();
            }).filter(Boolean);
        }

        function syncFeelings() {
            if (feelingInputs) {
                feelingInputs.textContent = '';
                selectedFeelings.forEach(function (key) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'feelings[]';
                    input.value = key;
                    feelingInputs.appendChild(input);
                });
            }
            feelingButtons.forEach(function (button) {
                var selected = selectedFeelings.indexOf(button.getAttribute('data-feeling')) !== -1;
                button.setAttribute('aria-pressed', selected ? 'true' : 'false');
                button.disabled = !selected && selectedFeelings.length >= 3;
            });
        }

        function update() {
            var count = 0;
            notes.forEach(function (note) {
                var field = note.querySelector('[data-gratitude-answer]');
                var counter = note.querySelector('[data-gratitude-count]');
                var hasAnswer = !!(field && field.value.trim());
                if (field && field.value.length > maxLength) {
                    field.value = field.value.slice(0, maxLength);
                }
                if (field && counter) counter.textContent = String(field.value.length);
                note.classList.toggle('is-complete', hasAnswer);
                if (hasAnswer) count += 1;
            });

            if (progress) {
                progress.textContent = count
                    ? count + ' of ' + notes.length + ' filled. ' + (count < notes.length ? 'Add more, or save now.' : 'Lovely!')
                    : 'Fill any one card. That is enough.';
            }
            if (saveButton) saveButton.disabled = count < minAnswered;
        }

        notes.forEach(function (note) {
            var field = note.querySelector('[data-gratitude-answer]');
            var suggestionBox = note.querySelector('[data-gratitude-suggestions]');
            var moreButton = note.querySelector('[data-gratitude-more]');
            var options = suggestions[note.getAttribute('data-card-key')] || [];
            var questionText = note.querySelector('[data-gratitude-question-text]');
            var questionRefresh = note.querySelector('[data-gratitude-question-refresh]');
            var prompts = questionPrompts[note.getAttribute('data-card-key')] || [];
            var expanded = false;

            if (questionText && questionRefresh && prompts.length > 1) {
                questionRefresh.addEventListener('click', function () {
                    var currentIndex = prompts.indexOf(questionText.textContent);
                    questionText.textContent = prompts[(currentIndex + 1) % prompts.length];
                });
            }

            function renderSuggestions() {
                if (!suggestionBox) return;
                var selected = segments(field);
                suggestionBox.textContent = '';
                options.forEach(function (option, index) {
                    if (!expanded && index >= 6 && selected.indexOf(option) === -1) return;
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'yk-gratitude-note__chip';
                    button.textContent = option;
                    button.setAttribute('aria-pressed', selected.indexOf(option) !== -1 ? 'true' : 'false');
                    button.addEventListener('click', function () {
                        var current = segments(field);
                        var position = current.indexOf(option);
                        if (position === -1) current.push(option);
                        else current.splice(position, 1);
                        field.value = current.join(', ').slice(0, maxLength);
                        renderSuggestions();
                        update();
                    });
                    suggestionBox.appendChild(button);
                });
                if (moreButton) {
                    moreButton.hidden = options.length <= 6;
                    moreButton.textContent = expanded ? 'Show less' : 'Show more';
                }
            }

            if (moreButton) {
                moreButton.addEventListener('click', function () {
                    expanded = !expanded;
                    renderSuggestions();
                });
            }
            if (field) {
                field.addEventListener('input', function () {
                    renderSuggestions();
                    update();
                });
                renderSuggestions();
            }
        });

        feelingButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                var key = button.getAttribute('data-feeling');
                var index = selectedFeelings.indexOf(key);
                if (index === -1) {
                    if (selectedFeelings.length >= 3) return;
                    selectedFeelings.push(key);
                } else {
                    selectedFeelings.splice(index, 1);
                }
                syncFeelings();
            });
        });

        form.addEventListener('submit', function (event) {
            var answered = notes.filter(function (note) {
                var field = note.querySelector('[data-gratitude-answer]');
                return !!(field && field.value.trim());
            }).length;
            if (answered >= minAnswered) {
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
                error.focus();
            }
        });

        syncFeelings();
        update();
        window.addEventListener('pageshow', update);
    }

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
        var openButtons = document.querySelectorAll('[data-gratitude-delete-open]');
        if (!dialog || !openButtons.length) return;

        var confirmBtn = dialog.querySelector('[data-gratitude-delete-confirm]');
        var deleteForm = dialog.querySelector('form');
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

        openButtons.forEach(function (openBtn) {
            openBtn.addEventListener('click', function () {
                var action = openBtn.getAttribute('data-delete-action');
                if (action && deleteForm) deleteForm.action = action;
                open();
            });
        });
        dialog.querySelectorAll('[data-gratitude-delete-cancel]').forEach(function (node) {
            node.addEventListener('click', close);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !dialog.hidden) close();
        });
    }

    initComposer();
    initGuidedSteps();
    initDeleteDialog();
})();
