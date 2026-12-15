/**
 * Phase 4F — Tarot Reflection interactions (native JS).
 * Selection UX + reveal presentation only. Card identities stay server-authoritative.
 */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function enhanceSelectForms() {
        document.querySelectorAll('[data-tarot-select-form]').forEach(function (form) {
            var button = form.querySelector('[data-tarot-continue]');
            var sync = function () {
                var chosen = form.querySelector('input[type="radio"]:checked');
                if (button) {
                    button.disabled = !chosen;
                    button.setAttribute('aria-disabled', chosen ? 'false' : 'true');
                }
                form.querySelectorAll('.yk-tarot__option').forEach(function (card) {
                    var input = card.querySelector('input[type="radio"]');
                    card.classList.toggle('is-selected', !!(input && input.checked));
                });
            };
            form.addEventListener('change', sync);
            // Some mobile browsers update radio state on click without a reliable change event order.
            form.querySelectorAll('.yk-tarot__option').forEach(function (card) {
                card.addEventListener('click', function () {
                    window.setTimeout(sync, 0);
                });
            });
            sync();
        });
    }

    function enhanceQuestion() {
        var area = document.getElementById('tarot-question');
        var count = document.querySelector('[data-tarot-count]');
        if (!area || !count) return;
        var sync = function () { count.textContent = String(area.value.length); };
        area.addEventListener('input', sync);
        sync();
        document.querySelectorAll('[data-tarot-example]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                area.value = btn.getAttribute('data-tarot-example') || '';
                sync();
                area.focus();
            });
        });
    }

    function enhanceSpreadForm() {
        document.querySelectorAll('[data-tarot-spread-form]').forEach(function (form) {
            var syncSelected = function () {
                form.querySelectorAll('.yk-tarot__so').forEach(function (card) {
                    var input = card.querySelector('input[type="radio"]');
                    card.classList.toggle('is-selected', !!(input && input.checked));
                });
            };
            form.addEventListener('change', syncSelected);
            form.querySelectorAll('.yk-tarot__so').forEach(function (card) {
                card.addEventListener('click', function () {
                    window.setTimeout(syncSelected, 0);
                });
            });
            syncSelected();

            var toggle = form.querySelector('[data-tarot-rev-toggle]');
            var input = form.querySelector('[data-tarot-rev-input]');
            if (!toggle || !input) return;
            toggle.addEventListener('click', function () {
                var on = toggle.getAttribute('aria-pressed') !== 'true';
                toggle.setAttribute('aria-pressed', on ? 'true' : 'false');
                input.value = on ? '1' : '0';
            });
        });
    }

    function markSubmitterBusy(btn, label) {
        if (!btn) return;
        // Never set disabled on the active submitter during submit — Chromium
        // aborts the native POST when the submitter is disabled mid-submit.
        btn.classList.add('is-busy');
        btn.setAttribute('aria-busy', 'true');
        if (label) {
            if (!btn.getAttribute('data-tarot-original-label')) {
                btn.setAttribute('data-tarot-original-label', btn.textContent.trim());
            }
            btn.textContent = label;
        }
    }

    function enhanceFocusForm() {
        // Journey HTML: tap a focus card → advance immediately (no Continue).
        document.querySelectorAll('[data-tarot-focus-form]').forEach(function (form) {
            form.querySelectorAll('.yk-tarot__ft').forEach(function (card) {
                card.addEventListener('click', function () {
                    form.querySelectorAll('.yk-tarot__ft').forEach(function (other) {
                        other.classList.toggle('is-selected', other === card);
                    });
                });
            });
        });
    }

    function preventDoubleSubmit() {
        document.querySelectorAll('[data-tarot-save-once], [data-tarot-once]').forEach(function (form) {
            // Fan draw forms use the dedicated handler below — binding both
            // would set data-tarot-submitted then immediately preventDefault.
            if (form.closest('.yk-tarot__fan')) return;

            form.addEventListener('submit', function (event) {
                if (form.getAttribute('data-tarot-submitted') === '1') {
                    event.preventDefault();
                    return;
                }
                form.setAttribute('data-tarot-submitted', '1');
                form.classList.add('is-submitting');

                var btn = event.submitter || form.querySelector('button[type="submit"]');
                var isFocus = form.hasAttribute('data-tarot-focus-form');
                if (isFocus) {
                    form.querySelectorAll('.yk-tarot__ft').forEach(function (other) {
                        if (other !== btn) {
                            other.disabled = true;
                            other.setAttribute('aria-disabled', 'true');
                        }
                    });
                    if (btn) {
                        btn.classList.add('is-selected', 'is-busy');
                        btn.setAttribute('aria-busy', 'true');
                    }
                    return;
                }

                var saving = btn && (
                    btn.getAttribute('data-tarot-cta') === 'save'
                    || /save/i.test(btn.textContent || '')
                );
                markSubmitterBusy(btn, saving ? 'Saving…' : null);
            });
        });

        document.querySelectorAll('.yk-tarot__fan form, [data-tarot-fan-form]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.getAttribute('data-tarot-submitted') === '1') {
                    event.preventDefault();
                    return;
                }
                form.setAttribute('data-tarot-submitted', '1');

                var btn = event.submitter || form.querySelector('button[type="submit"]');
                if (btn) {
                    btn.classList.add('is-picking', 'is-gone');
                    markSubmitterBusy(btn, null);
                }
                // Disable sibling cards; keep the active submitter enabled until navigation.
                form.querySelectorAll('button[type="submit"]').forEach(function (other) {
                    if (other !== btn) {
                        other.disabled = true;
                        other.setAttribute('aria-disabled', 'true');
                    }
                });
            });
        });

        // Restore controls if the user returns via bfcache after a cancelled navigation.
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) return;
            document.querySelectorAll('[data-tarot-submitted="1"]').forEach(function (form) {
                form.removeAttribute('data-tarot-submitted');
                form.classList.remove('is-submitting');
                form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
                    btn.disabled = false;
                    btn.removeAttribute('aria-disabled');
                    btn.removeAttribute('aria-busy');
                    btn.classList.remove('is-picking', 'is-busy');
                    var original = btn.getAttribute('data-tarot-original-label')
                        || btn.getAttribute('data-tarot-save-label');
                    if (original) btn.textContent = original;
                });
            });
        });
    }

    /**
     * Journey HTML s4 shuffle:
     *   5 cards; interval 300ms; 6 ticks (k 0→5 then stop when k>5);
     *   transform: translateX((k%2?1:-1)*(i%2?50:-50)px) rotate((i-2)*6deg);
     *   CSS transition transform .35s (browser default easing).
     * Visual only — deck order remains server-authoritative.
     */
    function enhanceShuffle() {
        var root = document.querySelector('[data-yk-tarot-draw]');
        if (!root) return;

        var shufflePhase = root.querySelector('[data-tarot-shuffle-phase]');
        var drawPhase = root.querySelector('[data-tarot-draw-phase]');
        var stack = root.querySelector('[data-tarot-stack]');
        var playOnce = root.getAttribute('data-yk-tarot-shuffle-once') === '1';
        var fanWrap = root.querySelector('.yk-tarot__fanwrap');
        var fanForm = root.querySelector('[data-tarot-fan-form]');
        // A pick posts to Laravel and replaces the fan DOM. Carry only the
        // horizontal offset across that navigation, never the slot tokens.
        var scrollKey = 'tarot-fan-scroll';
        if (fanForm && fanWrap) {
            fanForm.addEventListener('submit', function () {
                try { sessionStorage.setItem(scrollKey, String(fanWrap.scrollLeft)); } catch (_) {}
            });
        }

        function showDraw() {
            if (shufflePhase) shufflePhase.hidden = true;
            if (drawPhase) drawPhase.hidden = false;
            if (fanWrap) {
                try {
                    if (!playOnce) fanWrap.scrollLeft = Number(sessionStorage.getItem(scrollKey)) || 0;
                    sessionStorage.removeItem(scrollKey);
                } catch (_) {}
            }
            root.setAttribute('data-yk-tarot-shuffle-once', '0');
        }

        if (!playOnce || !shufflePhase || !stack) {
            showDraw();
            return;
        }

        var cards = stack.querySelectorAll('[data-tarot-stack-card]');
        if (!cards.length) {
            showDraw();
            return;
        }

        if (reduceMotion) {
            window.setTimeout(showDraw, 300);
            return;
        }

        var k = 0;
        var timer = window.setInterval(function () {
            var sign = (k % 2) ? 1 : -1;
            cards.forEach(function (card, i) {
                var x = sign * ((i % 2) ? 50 : -50);
                var rot = (i - 2) * 6;
                card.style.transform = 'translateX(' + x + 'px) rotate(' + rot + 'deg)';
            });
            k += 1;
            if (k > 5) {
                window.clearInterval(timer);
                // Journey HTML calls showFan() immediately when k>5 (no extra settle wait).
                showDraw();
            }
        }, 300);
    }

    /**
     * Journey HTML reveal:
     *   flip transition transform .8s
     *   sequential: setTimeout(..., 400 + i * 600)
     * Visual only — card identities already resolved server-side.
     */
    function revealMotion() {
        var root = document.querySelector('[data-tarot-reveal]');
        var cards = document.querySelectorAll('[data-tarot-reveal-card]');
        if (!cards.length) return;

        var startMs = 400;
        var staggerMs = 600;
        if (root) {
            startMs = parseInt(root.getAttribute('data-yk-tarot-flip-start') || '400', 10) || 400;
            staggerMs = parseInt(root.getAttribute('data-yk-tarot-flip-stagger') || '600', 10) || 600;
        }

        var status = document.querySelector('[data-tarot-reveal-status]');
        var names = [];
        var timers = [];

        cards.forEach(function (card, index) {
            var flip = card.querySelector('[data-tarot-flip]');
            var title = card.querySelector('.yk-tarot__cf-nm, h2, h3');
            if (title) names.push(title.textContent.trim());

            if (!flip) return;
            if (reduceMotion) {
                flip.classList.add('is-static', 'is-flipped', 'on');
                return;
            }
            timers.push(window.setTimeout(function () {
                flip.classList.add('is-flipped', 'on');
            }, startMs + (index * staggerMs)));
        });

        if (status && names.length) {
            status.textContent = names.length === 1
                ? ('Revealed: ' + names[0])
                : ('Revealed ' + names.length + ' cards: ' + names.join('; '));
        }

        // Cleanup if the page is torn down mid-sequence (bfcache / navigation).
        window.addEventListener('pagehide', function () {
            timers.forEach(function (id) { window.clearTimeout(id); });
        }, { once: true });
    }

    function markReady() {
        var root = document.querySelector('.yk-tarot');
        if (root) root.classList.add('is-ready');
    }

    /** Journey HTML todo checkboxes — persist per reading key in sessionStorage (demo also did not sync to server). */
    function enhanceTodoChecklist() {
        document.querySelectorAll('[data-tarot-todo]').forEach(function (box) {
            var key = 'yk_tarot_todo_' + (box.getAttribute('data-tarot-todo-key') || 'draft');
            var saved = [];
            try {
                saved = JSON.parse(sessionStorage.getItem(key) || '[]') || [];
            } catch (e) {
                saved = [];
            }
            box.querySelectorAll('[data-tarot-todo-item]').forEach(function (input, index) {
                if (saved.indexOf(index) !== -1) input.checked = true;
                input.addEventListener('change', function () {
                    var next = [];
                    box.querySelectorAll('[data-tarot-todo-item]').forEach(function (el, i) {
                        if (el.checked) next.push(i);
                    });
                    try {
                        sessionStorage.setItem(key, JSON.stringify(next));
                    } catch (err) { /* ignore quota */ }
                });
            });
        });

        document.querySelectorAll('[data-tarot-reflection-note]').forEach(function (area) {
            var todoEl = document.querySelector('[data-tarot-todo-key]');
            var key = 'yk_tarot_note_' + (todoEl ? (todoEl.getAttribute('data-tarot-todo-key') || 'draft') : 'draft');
            try {
                var prior = sessionStorage.getItem(key);
                if (prior) area.value = prior;
            } catch (e) { /* ignore */ }
            area.addEventListener('input', function () {
                try {
                    sessionStorage.setItem(key, area.value);
                } catch (err) { /* ignore */ }
            });
        });
    }

    function tarotToast(message) {
        var el = document.getElementById('tarot-toast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'tarot-toast';
            el.className = 'yk-tarot__toast';
            el.setAttribute('role', 'status');
            document.body.appendChild(el);
        }
        el.hidden = false;
        el.textContent = message;
        el.classList.add('is-on');
        window.clearTimeout(el._tarotToastTimer);
        el._tarotToastTimer = window.setTimeout(function () {
            el.classList.remove('is-on');
        }, 2200);
    }

    /** Journey HTML #bar — Share (Web Share / clipboard) + AJAX Save stay-on-page. */
    function enhanceActionBar() {
        var bar = document.querySelector('[data-tarot-action-bar]');
        if (!bar) return;

        var shareBtn = bar.querySelector('[data-tarot-share-btn]');
        if (shareBtn) {
            shareBtn.addEventListener('click', function () {
                var text = bar.getAttribute('data-tarot-share-text') || '';
                if (!text) return;
                if (navigator.share) {
                    navigator.share({ text: text }).catch(function () { /* cancelled */ });
                    return;
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function () {
                        tarotToast('Copied to share');
                    }).catch(function () {
                        tarotToast('Could not copy the reading');
                    });
                    return;
                }
                var copied = false;
                try {
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.left = '-9999px';
                    document.body.appendChild(ta);
                    ta.select();
                    copied = document.execCommand('copy');
                    document.body.removeChild(ta);
                } catch (e) { /* ignore */ }
                tarotToast(copied ? 'Copied to share' : 'Could not copy the reading');
            });
        }

        var saveForm = bar.querySelector('[data-tarot-bar-save]');
        if (saveForm && bar.getAttribute('data-tarot-saved') !== '1') {
            saveForm.addEventListener('submit', function (event) {
                if (!window.fetch) return;
                event.preventDefault();
                if (saveForm.getAttribute('data-busy') === '1') return;
                saveForm.setAttribute('data-busy', '1');
                var btn = saveForm.querySelector('[data-tarot-save-btn]');
                var noteField = saveForm.querySelector('[data-tarot-save-note]');
                var noteArea = document.querySelector('[data-tarot-reflection-note]');
                if (noteField && noteArea) noteField.value = noteArea.value || '';
                var fd = new FormData(saveForm);
                var token = fd.get('_token');
                fetch(saveForm.getAttribute('action'), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token || ''
                    },
                    body: fd,
                    credentials: 'same-origin'
                }).then(function (res) {
                    return res.json().then(function (body) {
                        return { ok: res.ok, body: body };
                    }).catch(function () {
                        return { ok: res.ok, body: null };
                    });
                }).then(function (result) {
                    saveForm.removeAttribute('data-busy');
                    if (!result.ok) {
                        var msg = (result.body && result.body.message) ? result.body.message : 'Could not save reading';
                        tarotToast(msg);
                        return;
                    }
                    bar.setAttribute('data-tarot-saved', '1');
                    if (btn) {
                        // Keep submitter enabled (Chromium abort guard); block via aria + busy flag.
                        btn.setAttribute('aria-disabled', 'true');
                        btn.classList.add('is-busy');
                        btn.textContent = 'Saved';
                        btn.type = 'button';
                    }
                    saveForm.setAttribute('data-tarot-submitted', '1');
                    tarotToast('Reading saved');
                }).catch(function () {
                    saveForm.removeAttribute('data-busy');
                    tarotToast('Could not save reading');
                });
            });
        }
    }

    /** Journey HTML s6 library filters + card modal. */
    function enhanceLibrary() {
        var root = document.querySelector('[data-tarot-library]');
        if (!root) return;

        var filt = document.getElementById('tarot-filt');
        var grid = document.getElementById('tarot-dgrid');
        var modal = document.getElementById('tarot-lib-modal');
        var modalCard = document.getElementById('tarot-lib-modal-card');
        var modalTitle = document.getElementById('tarot-lib-modal-title');
        var modalChips = document.getElementById('tarot-lib-modal-chips');
        var modalLine = document.getElementById('tarot-lib-modal-line');
        var modalSuit = document.getElementById('tarot-lib-modal-suit');
        var closeBtn = document.getElementById('tarot-lib-modal-close');
        var active = 'All';

        function applyFilter(name) {
            active = name;
            if (filt) {
                filt.querySelectorAll('[data-tarot-filter]').forEach(function (btn) {
                    btn.setAttribute('aria-pressed', btn.getAttribute('data-tarot-filter') === active ? 'true' : 'false');
                });
            }
            if (!grid) return;
            grid.querySelectorAll('[data-tarot-lib-card]').forEach(function (btn) {
                var suit = btn.getAttribute('data-suit') || '';
                var show = active === 'All' || suit === active;
                btn.hidden = !show;
            });
        }

        if (filt) {
            filt.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-tarot-filter]');
                if (!btn) return;
                applyFilter(btn.getAttribute('data-tarot-filter') || 'All');
            });
        }

        function openModal(btn) {
            if (!modal || !modalCard) return;
            var name = btn.getAttribute('data-name') || '';
            var line = btn.getAttribute('data-line') || '';
            var suitLabel = btn.getAttribute('data-suit-label') || '';
            var number = btn.getAttribute('data-number') || '·';
            var image = btn.getAttribute('data-image') || '';
            var keywords = (btn.getAttribute('data-keywords') || '').split('|').filter(Boolean);
            var frame = btn.querySelector('.yk-tarot__cf');
            modalCard.innerHTML = '';
            if (frame) {
                var clone = frame.cloneNode(true);
                clone.style.setProperty('--yk-cf-w', '220px');
                modalCard.appendChild(clone);
            } else {
                modalCard.innerHTML = '<div class="yk-tarot__cf" style="--yk-cf-w:220px"><div class="yk-tarot__cf-n">' +
                    number + '</div><div class="yk-tarot__cf-win">' +
                    (image ? '<img src="' + image + '" alt="">' : '') +
                    '</div><div class="yk-tarot__cf-nm">' + name + '</div></div>';
            }
            if (modalTitle) modalTitle.textContent = name;
            if (modalLine) modalLine.textContent = line;
            if (modalSuit) modalSuit.textContent = suitLabel;
            if (modalChips) {
                modalChips.innerHTML = keywords.map(function (k) {
                    return '<span>' + k.replace(/</g, '&lt;') + '</span>';
                }).join('');
            }
            modal.hidden = false;
        }

        function closeModal() {
            if (modal) modal.hidden = true;
        }

        if (grid) {
            grid.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-tarot-lib-card]');
                if (btn) openModal(btn);
            });
        }
        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeModal();
        });
    }

    function boot() {
        enhanceSelectForms();
        enhanceFocusForm();
        enhanceQuestion();
        enhanceSpreadForm();
        enhanceShuffle();
        preventDoubleSubmit();
        revealMotion();
        enhanceTodoChecklist();
        enhanceActionBar();
        enhanceLibrary();
        markReady();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
