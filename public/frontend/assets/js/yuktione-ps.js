/**
 * Parenting & Spirituality tools (native JS).
 * - Step wizard (progressive enhancement: without JS every step is visible and the form still submits).
 * - Inline validation, Enter-to-continue, character counter.
 * - Mindfulness timer with a progress ring (timestamp based, so it stays accurate in background tabs).
 */
(function () {
  'use strict';

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ------------------------------------------------------------------ Wizard */

  function clearErrors(scope) {
    scope.querySelectorAll('.has-error').forEach(function (el) { el.classList.remove('has-error'); });
    scope.querySelectorAll('.yk-ps__field-error').forEach(function (el) { el.remove(); });
    scope.querySelectorAll('[aria-invalid="true"]').forEach(function (el) { el.removeAttribute('aria-invalid'); });
  }

  function showError(container, message, control) {
    if (!container || container.classList.contains('has-error')) return;
    container.classList.add('has-error');
    var note = document.createElement('p');
    note.className = 'yk-ps__field-error';
    note.setAttribute('role', 'alert');
    note.textContent = message;
    container.appendChild(note);
    if (control) control.setAttribute('aria-invalid', 'true');
  }

  /** Returns the first invalid control in the step (and marks errors), or null. */
  function validateStep(step) {
    clearErrors(step);
    var firstInvalid = null;
    var seenRadios = {};

    step.querySelectorAll('input, select, textarea').forEach(function (el) {
      if (el.disabled || el.type === 'hidden' || !el.hasAttribute('required')) return;

      if (el.type === 'radio') {
        if (seenRadios[el.name]) return;
        seenRadios[el.name] = true;
        var group = step.querySelectorAll('input[type="radio"][name="' + el.name + '"]');
        var checked = Array.prototype.some.call(group, function (r) { return r.checked; });
        if (!checked) {
          showError(el.closest('[data-ps-required-group], fieldset'), 'Please choose an option to continue.', el);
          firstInvalid = firstInvalid || el;
        }
        return;
      }

      if (!el.checkValidity()) {
        var message = 'Please fill this in.';
        if (el.validity.tooShort) message = 'Please write at least ' + el.minLength + ' characters.';
        else if (el.validity.rangeUnderflow || el.validity.rangeOverflow) message = 'Enter a value between ' + el.min + ' and ' + el.max + '.';
        showError(el.closest('.yk-ps__field') || el.parentElement, message, el);
        firstInvalid = firstInvalid || el;
      }
    });

    return firstInvalid;
  }

  function initWizard(form) {
    var steps = Array.prototype.slice.call(form.querySelectorAll('[data-ps-step]'));
    if (!steps.length) return;

    var labels = Array.prototype.slice.call(form.querySelectorAll('[data-ps-step-label]'));
    var prevBtn = form.querySelector('[data-ps-prev]');
    var nextBtn = form.querySelector('[data-ps-next]');
    var submitBtn = form.querySelector('[data-ps-submit]');
    var bar = form.querySelector('[data-ps-progress]');
    var panel = form.closest('.yk-ps__panel') || form;
    var last = steps.length - 1;
    var index = 0;

    form.classList.add('is-wizard');

    function render(moved) {
      steps.forEach(function (step, i) {
        step.classList.toggle('is-active', i === index);
      });
      labels.forEach(function (label, i) {
        label.classList.toggle('is-active', i === index);
        label.classList.toggle('is-done', i < index);
        if (i === index) label.setAttribute('aria-current', 'step');
        else label.removeAttribute('aria-current');
      });
      if (bar) bar.style.width = ((index + 1) / steps.length * 100) + '%';
      if (prevBtn) prevBtn.hidden = index === 0;
      if (nextBtn) nextBtn.hidden = index >= last;
      if (submitBtn) submitBtn.hidden = index < last;

      if (moved) {
        var top = panel.getBoundingClientRect().top + window.pageYOffset - 90;
        window.scrollTo({ top: Math.max(0, top), behavior: reduceMotion ? 'auto' : 'smooth' });
      }
    }

    function focusInvalid(control) {
      if (!control) return;
      var target = control.type === 'radio' ? (control.closest('fieldset') || control) : control;
      target.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
      try { control.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
    }

    function goNext() {
      var invalid = validateStep(steps[index]);
      if (invalid) { focusInvalid(invalid); return; }
      index = Math.min(last, index + 1);
      render(true);
    }

    if (prevBtn) {
      prevBtn.addEventListener('click', function () {
        index = Math.max(0, index - 1);
        render(true);
      });
    }
    if (nextBtn) nextBtn.addEventListener('click', goNext);

    // Enter inside a text/number/time field moves forward instead of submitting early.
    form.addEventListener('keydown', function (event) {
      if (event.key !== 'Enter' || index >= last) return;
      var tag = event.target && event.target.tagName;
      if (tag === 'TEXTAREA' || tag === 'BUTTON' || tag === 'A') return;
      event.preventDefault();
      goNext();
    });

    // Clear a field's error as soon as the user fixes it.
    form.addEventListener('input', function (event) {
      var holder = event.target.closest && event.target.closest('.has-error');
      if (!holder) return;
      holder.classList.remove('has-error');
      var note = holder.querySelector('.yk-ps__field-error');
      if (note) note.remove();
      event.target.removeAttribute('aria-invalid');
    });
    form.addEventListener('change', function (event) {
      var holder = event.target.closest && event.target.closest('.has-error');
      if (!holder) return;
      holder.classList.remove('has-error');
      var note = holder.querySelector('.yk-ps__field-error');
      if (note) note.remove();
    });

    // On submit validate every step; jump to the first one that needs attention.
    form.addEventListener('submit', function (event) {
      for (var i = 0; i < steps.length; i += 1) {
        var invalid = validateStep(steps[i]);
        if (invalid) {
          event.preventDefault();
          index = i;
          render(true);
          setTimeout(function () { focusInvalid(invalid); }, reduceMotion ? 0 : 250);
          return;
        }
      }
    });

    render(false);
  }

  function initPlainForm(form) {
    // Single-page forms (no wizard): same inline validation on submit.
    form.addEventListener('submit', function (event) {
      var invalid = validateStep(form);
      if (invalid) {
        event.preventDefault();
        invalid.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
        try { invalid.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
      }
    });
  }

  function initCounters() {
    document.querySelectorAll('[data-ps-count-for]').forEach(function (out) {
      var field = document.getElementById(out.getAttribute('data-ps-count-for'));
      if (!field) return;
      var update = function () { out.textContent = String(field.value.length); };
      field.addEventListener('input', update);
      update();
    });
  }

  /* ------------------------------------------------------------------- Timer */

  function format(seconds) {
    var m = Math.floor(seconds / 60);
    var s = seconds % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
  }

  function initTimer(root, options) {
    options = options || {};
    var total = parseInt(root.getAttribute('data-seconds') || '180', 10);
    var elapsedStart = parseInt(root.getAttribute('data-elapsed-start') || '0', 10);
    if (elapsedStart < 0) elapsedStart = 0;
    if (elapsedStart > total) elapsedStart = total;
    var remainingMs = Math.max(0, (total - elapsedStart) * 1000);
    var endAt = 0;
    var timerId = null;
    var started = elapsedStart > 0;
    var completed = remainingMs <= 0 && elapsedStart > 0;

    var display = root.querySelector('[data-ps-timer-display]');
    var ring = root.querySelector('[data-ps-timer-ring]');
    var startBtn = root.querySelector('[data-ps-timer-start]');
    var pauseBtn = root.querySelector('[data-ps-timer-pause]');
    var resumeBtn = root.querySelector('[data-ps-timer-resume]');
    var finishBtn = root.querySelector('[data-ps-timer-finish]');
    var status = root.querySelector('[data-ps-timer-status]');
    var circumference = ring ? parseFloat(ring.getAttribute('stroke-dasharray')) : 0;

    function elapsedSeconds() {
      return Math.max(0, Math.min(total, total - Math.ceil(remainingMs / 1000)));
    }

    function render() {
      var seconds = Math.max(0, Math.ceil(remainingMs / 1000));
      if (display) display.textContent = format(seconds);
      if (ring && circumference) {
        var progress = 1 - Math.max(0, remainingMs) / (total * 1000 || 1);
        ring.setAttribute('stroke-dashoffset', String(circumference * (1 - progress)));
      }
    }

    function stop() {
      if (timerId) { clearInterval(timerId); timerId = null; }
    }

    function emit(name) {
      root.dispatchEvent(new CustomEvent(name, {
        bubbles: true,
        detail: { elapsed: elapsedSeconds(), remaining: Math.max(0, Math.ceil(remainingMs / 1000)), total: total }
      }));
    }

    function complete(fromUser) {
      stop();
      remainingMs = 0;
      completed = true;
      render();
      root.classList.add('is-complete');
      root.classList.remove('is-running');
      if (startBtn) startBtn.hidden = true;
      if (pauseBtn) pauseBtn.hidden = true;
      if (resumeBtn) resumeBtn.hidden = true;
      if (finishBtn) finishBtn.hidden = true;
      if (status) status.hidden = false;
      emit(fromUser ? 'ps-timer-ended' : 'ps-timer-complete');
      if (typeof options.onComplete === 'function') options.onComplete(elapsedSeconds());
    }

    function tick() {
      remainingMs = endAt - Date.now();
      if (remainingMs <= 0) { complete(false); return; }
      render();
      emit('ps-timer-tick');
    }

    function run() {
      if (timerId || remainingMs <= 0) return;
      started = true;
      endAt = Date.now() + remainingMs;
      root.classList.add('is-running');
      timerId = setInterval(tick, 250);
      emit('ps-timer-start');
    }

    function pause() {
      if (!timerId) return;
      remainingMs = Math.max(0, endAt - Date.now());
      stop();
      root.classList.remove('is-running');
      if (pauseBtn) pauseBtn.hidden = true;
      if (resumeBtn) resumeBtn.hidden = false;
      render();
      emit('ps-timer-pause');
    }

    function restart() {
      stop();
      remainingMs = total * 1000;
      completed = false;
      started = false;
      root.classList.remove('is-complete', 'is-running');
      if (startBtn) startBtn.hidden = false;
      if (pauseBtn) pauseBtn.hidden = true;
      if (resumeBtn) resumeBtn.hidden = true;
      if (finishBtn) finishBtn.hidden = false;
      if (status) status.hidden = true;
      render();
      emit('ps-timer-restart');
    }

    if (startBtn) {
      startBtn.addEventListener('click', function () {
        startBtn.hidden = true;
        if (pauseBtn) pauseBtn.hidden = false;
        if (resumeBtn) resumeBtn.hidden = true;
        run();
      });
    }

    if (pauseBtn) pauseBtn.addEventListener('click', pause);

    if (resumeBtn) {
      resumeBtn.addEventListener('click', function () {
        resumeBtn.hidden = true;
        if (pauseBtn) pauseBtn.hidden = false;
        run();
      });
    }

    if (finishBtn) {
      finishBtn.addEventListener('click', function () {
        complete(true);
      });
    }

    document.addEventListener('visibilitychange', function () {
      if (document.hidden || !timerId) return;
      remainingMs = Math.max(0, endAt - Date.now());
      if (remainingMs <= 0) complete(false);
      else render();
    });

    render();
    if (completed) {
      root.classList.add('is-complete');
      if (startBtn) startBtn.hidden = true;
      if (pauseBtn) pauseBtn.hidden = true;
      if (resumeBtn) resumeBtn.hidden = true;
      if (finishBtn) finishBtn.hidden = true;
    }

    return {
      elapsedSeconds: elapsedSeconds,
      remainingSeconds: function () { return Math.max(0, Math.ceil(remainingMs / 1000)); },
      totalSeconds: function () { return total; },
      isRunning: function () { return !!timerId; },
      pause: pause,
      restart: restart,
      complete: function () { complete(true); },
      start: run
    };
  }

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  function initMindfulnessPicker(form) {
    var grid = form.querySelector('[data-ps-mf-grid]');
    if (!grid) return;
    var cards = Array.prototype.slice.call(form.querySelectorAll('[data-ps-mf-card]'));
    var empty = form.querySelector('[data-ps-mf-empty]');
    var nameEl = form.querySelector('[data-ps-mf-selected-name]');
    var durationOptions = Array.prototype.slice.call(form.querySelectorAll('[data-ps-mf-duration-option]'));

    function syncDurations() {
      var selected = form.querySelector('[data-ps-mf-practice]:checked');
      var durations = [];
      if (selected) {
        try { durations = JSON.parse(selected.getAttribute('data-durations') || '[]'); } catch (e) { durations = []; }
        if (nameEl) {
          var title = selected.closest('[data-ps-mf-card]');
          var label = title ? title.querySelector('.yk-ps__mf-card-title') : null;
          nameEl.innerHTML = label ? ('Selected: <strong>' + label.textContent + '</strong>') : '';
        }
      }
      durationOptions.forEach(function (option) {
        var mins = parseInt(option.getAttribute('data-minutes') || '0', 10);
        var input = option.querySelector('input[type="radio"]');
        var allowed = !selected || durations.indexOf(mins) !== -1;
        option.hidden = !allowed;
        if (input) {
          input.disabled = !allowed;
          if (!allowed) input.checked = false;
          if (allowed) input.required = true;
          else input.required = false;
        }
      });
    }

    form.querySelectorAll('[data-ps-mf-filter]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var filter = btn.getAttribute('data-ps-mf-filter') || 'all';
        form.querySelectorAll('[data-ps-mf-filter]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
        var visible = 0;
        cards.forEach(function (card) {
          var show = filter === 'all' || card.getAttribute('data-category') === filter;
          card.hidden = !show;
          if (show) visible += 1;
        });
        if (empty) empty.hidden = visible > 0;
      });
    });

    form.querySelectorAll('[data-ps-mf-practice]').forEach(function (input) {
      input.addEventListener('change', function () {
        syncDurations();
        if (!form.classList.contains('is-wizard')) return;
        var activeStep = form.querySelector('[data-ps-step].is-active');
        if (!activeStep || activeStep.getAttribute('data-ps-step') !== '0') return;
        var nextBtn = form.querySelector('[data-ps-next]');
        if (nextBtn && !nextBtn.hidden) nextBtn.click();
      });
    });
    syncDurations();
  }

  function initMindfulnessPlayer(root) {
    var stepsNode = root.querySelector('[data-ps-mf-steps]');
    var steps = [];
    try { steps = JSON.parse(stepsNode ? stepsNode.textContent : '[]'); } catch (e) { steps = []; }
    if (!Array.isArray(steps) || !steps.length) return;

    var index = 0;
    var instruction = root.querySelector('[data-ps-mf-instruction]');
    var meta = root.querySelector('[data-ps-mf-step-meta]');
    var prevBtn = root.querySelector('[data-ps-mf-prev]');
    var nextBtn = root.querySelector('[data-ps-mf-next]');
    var voiceBtn = root.querySelector('[data-ps-mf-voice]');
    var guided = root.querySelector('[data-ps-mf-guided]');
    var all = root.querySelector('[data-ps-mf-all]');
    var auto = root.querySelector('[data-ps-mf-auto]');
    var reflection = root.querySelector('[data-ps-mf-reflection]');
    var endBtn = root.querySelector('[data-ps-mf-end]');
    var restartBtn = root.querySelector('[data-ps-mf-restart]');
    var timerRoot = root.querySelector('[data-ps-timer]');
    var mediaEl = root.querySelector('[data-ps-mf-av]');
    var autoTimer = null;
    var submitting = false;
    var voiceOn = false;
    var timerApi = timerRoot ? initTimer(timerRoot) : null;
    var canSpeak = typeof window !== 'undefined' && window.speechSynthesis && typeof window.SpeechSynthesisUtterance === 'function';

    function stopVoice() {
      if (canSpeak) {
        try { window.speechSynthesis.cancel(); } catch (e) {}
      }
    }

    function speakCurrent() {
      if (!canSpeak || !voiceOn) return;
      stopVoice();
      var text = String(steps[index] || '').trim();
      if (!text) return;
      try {
        var utter = new window.SpeechSynthesisUtterance(text);
        utter.rate = 0.95;
        window.speechSynthesis.speak(utter);
      } catch (e) {}
    }

    function syncMedia(play) {
      if (!mediaEl) return;
      try {
        if (play) {
          var p = mediaEl.play();
          if (p && typeof p.catch === 'function') p.catch(function () {});
        } else {
          mediaEl.pause();
        }
      } catch (e) {}
    }

    function renderStep() {
      if (instruction) instruction.textContent = steps[index] || '';
      if (meta) meta.textContent = 'Step ' + (index + 1) + ' of ' + steps.length;
      if (prevBtn) prevBtn.disabled = index <= 0;
      if (nextBtn) nextBtn.disabled = index >= steps.length - 1;
      root.querySelectorAll('[data-ps-mf-all-item]').forEach(function (item) {
        item.classList.toggle('is-current', parseInt(item.getAttribute('data-step-index') || '-1', 10) === index);
      });
      if (voiceOn) speakCurrent();
    }

    function setMode(mode) {
      root.querySelectorAll('[data-ps-mf-mode]').forEach(function (btn) {
        btn.classList.toggle('is-active', btn.getAttribute('data-ps-mf-mode') === mode);
      });
      if (guided) guided.hidden = mode !== 'guided';
      if (all) all.hidden = mode !== 'all';
    }

    function clearAuto() {
      if (autoTimer) { clearInterval(autoTimer); autoTimer = null; }
    }

    function scheduleAuto() {
      clearAuto();
      if (!auto || !auto.checked || !timerApi || !timerApi.isRunning()) return;
      var total = timerApi.totalSeconds();
      var perStep = Math.max(8000, Math.floor((total * 1000) / steps.length));
      autoTimer = setInterval(function () {
        if (index < steps.length - 1) {
          index += 1;
          renderStep();
        } else {
          clearAuto();
        }
      }, perStep);
    }

    function submitProgress(status) {
      if (submitting) return;
      if (root.getAttribute('data-editable') !== '1') return;
      var url = root.getAttribute('data-session-url');
      if (!url || !timerApi) return;
      submitting = true;
      var form = document.createElement('form');
      form.method = 'POST';
      form.action = url;
      form.style.display = 'none';
      function field(name, value) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
      }
      field('_token', csrfToken());
      field('completed_seconds', String(timerApi.elapsedSeconds()));
      field('completion_status', status);
      field('reflection', reflection ? reflection.value.trim() : '');
      document.body.appendChild(form);
      form.submit();
    }

    root.querySelectorAll('[data-ps-mf-mode]').forEach(function (btn) {
      btn.addEventListener('click', function () { setMode(btn.getAttribute('data-ps-mf-mode') || 'guided'); });
    });
    if (prevBtn) prevBtn.addEventListener('click', function () { if (index > 0) { index -= 1; renderStep(); } });
    if (nextBtn) nextBtn.addEventListener('click', function () { if (index < steps.length - 1) { index += 1; renderStep(); } });
    if (voiceBtn) {
      if (!canSpeak) {
        voiceBtn.disabled = true;
        voiceBtn.title = 'Voiceover is not available in this browser';
      }
      voiceBtn.addEventListener('click', function () {
        if (!canSpeak) return;
        voiceOn = !voiceOn;
        voiceBtn.classList.toggle('is-active', voiceOn);
        voiceBtn.setAttribute('aria-pressed', voiceOn ? 'true' : 'false');
        if (voiceOn) speakCurrent();
        else stopVoice();
      });
    }
    if (auto) auto.addEventListener('change', scheduleAuto);
    if (restartBtn) {
      restartBtn.addEventListener('click', function () {
        if (!window.confirm('Restart this practice from the beginning?')) return;
        index = 0;
        renderStep();
        clearAuto();
        stopVoice();
        if (mediaEl) {
          try { mediaEl.currentTime = 0; } catch (e) {}
        }
        if (timerApi) timerApi.restart();
      });
    }
    if (endBtn) {
      endBtn.addEventListener('click', function () {
        if (timerApi) timerApi.pause();
        clearAuto();
        stopVoice();
        syncMedia(false);
        var elapsed = timerApi ? timerApi.elapsedSeconds() : 0;
        var total = timerApi ? timerApi.totalSeconds() : 0;
        var status = elapsed >= Math.round(total * 0.9) ? 'completed' : 'ended_early';
        submitProgress(status);
      });
    }

    if (timerRoot) {
      timerRoot.addEventListener('ps-timer-start', function () {
        scheduleAuto();
        syncMedia(true);
        if (voiceOn) speakCurrent();
      });
      timerRoot.addEventListener('ps-timer-pause', function () {
        clearAuto();
        stopVoice();
        syncMedia(false);
      });
      timerRoot.addEventListener('ps-timer-resume', function () {
        scheduleAuto();
        syncMedia(true);
        if (voiceOn) speakCurrent();
      });
      timerRoot.addEventListener('ps-timer-restart', function () {
        index = 0;
        renderStep();
        clearAuto();
        stopVoice();
        if (mediaEl) {
          try { mediaEl.currentTime = 0; } catch (e) {}
        }
      });
      timerRoot.addEventListener('ps-timer-complete', function () {
        clearAuto();
        stopVoice();
        syncMedia(false);
        submitProgress('completed');
      });
      timerRoot.addEventListener('ps-timer-ended', function () {
        clearAuto();
        stopVoice();
        syncMedia(false);
        submitProgress('ended_early');
      });
    }

    renderStep();
    setMode('guided');
  }

  /* ---------------------------------------------------------- Routine planner */

  function parseMinutes(value) {
    var m = String(value || '').match(/^(\d{1,2}):(\d{2})$/);
    if (!m) return null;
    var h = parseInt(m[1], 10);
    var min = parseInt(m[2], 10);
    if (h > 23 || min > 59) return null;
    return h * 60 + min;
  }

  function formatMinutes(total) {
    total = ((total % 1440) + 1440) % 1440;
    var h = Math.floor(total / 60);
    var min = total % 60;
    return String(h).padStart(2, '0') + ':' + String(min).padStart(2, '0');
  }

  function initRoutinePlanner(root) {
    if (!root) return;
    var form = root.closest('form') || root;
    var ageGroupInput = form.querySelector('#age_group');
    var ageInput = form.querySelector('#child_age');
    var schoolFields = form.querySelectorAll('[data-ps-school-field]');
    var schoolInputs = form.querySelectorAll('[data-ps-school-input]');
    var extraInput = form.querySelector('[data-ps-extra-json]');
    var extraList = form.querySelector('[data-ps-extra-list]');
    var defaultDurations = {
      'Morning Hygiene': 20, Breakfast: 30, Lunch: 30, 'Rest Time': 15,
      Homework: 40, 'Outdoor Play': 45, 'Creative Activities': 45,
      'Family Time': 30, Dinner: 30, 'Bedtime Preparation': 20, 'Screen time': 30
    };

    function readExtras() {
      try {
        var parsed = JSON.parse(extraInput && extraInput.value ? extraInput.value : '[]');
        return Array.isArray(parsed) ? parsed : [];
      } catch (e) {
        return [];
      }
    }

    function writeExtras(items) {
      if (!extraInput) return;
      extraInput.value = JSON.stringify(items);
      if (!extraList) return;
      extraList.innerHTML = '';
      items.forEach(function (item, index) {
        var li = document.createElement('li');
        li.className = 'yk-ps__extra-item';
        li.innerHTML = '<strong>' + item.label + '</strong> <span>' + item.duration + ' min</span>';
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost';
        btn.textContent = 'Remove';
        btn.addEventListener('click', function () {
          var next = readExtras().filter(function (_row, i) { return i !== index; });
          writeExtras(next);
        });
        li.appendChild(btn);
        extraList.appendChild(li);
      });
    }

    function addExtra(label) {
      if (!label) return;
      var items = readExtras();
      var exists = items.some(function (row) {
        return String(row.label).toLowerCase() === label.toLowerCase();
      });
      if (exists) return;
      items.push({ label: label, duration: defaultDurations[label] || 30 });
      writeExtras(items);
    }

    writeExtras(readExtras());

    function setDayType(day) {
      schoolFields.forEach(function (field) {
        if (day === 'holiday') field.setAttribute('hidden', 'hidden');
        else field.removeAttribute('hidden');
      });
      schoolInputs.forEach(function (input) {
        if (day === 'holiday') input.removeAttribute('required');
        else input.setAttribute('required', 'required');
      });
    }

    function applyPreset(btn) {
      if (!btn) return;
      form.querySelectorAll('[data-ps-age-preset]').forEach(function (el) {
        el.classList.toggle('is-active', el === btn);
      });
      if (ageGroupInput) ageGroupInput.value = btn.getAttribute('data-ps-age-preset') || '';
      if (ageInput && !ageInput.value) {
        ageInput.value = String(btn.getAttribute('data-min') || '');
      }
      var map = { study: 'data-study', play: 'data-play', screen: 'data-screen', family: 'data-family' };
      Object.keys(map).forEach(function (key) {
        var field = form.querySelector('[data-ps-pref="' + key + '"]');
        if (field) field.value = btn.getAttribute(map[key]) || field.value;
      });
      var wake = form.querySelector('#wake_time');
      var bed = form.querySelector('#bed_time');
      var schoolStart = form.querySelector('#school_start');
      var schoolEnd = form.querySelector('#school_end');
      if (wake) wake.value = btn.getAttribute('data-wake') || wake.value;
      if (bed) bed.value = btn.getAttribute('data-bed') || bed.value;
      if (schoolStart) schoolStart.value = btn.getAttribute('data-school-start') || schoolStart.value;
      if (schoolEnd) schoolEnd.value = btn.getAttribute('data-school-end') || schoolEnd.value;
    }

    form.querySelectorAll('[data-ps-age-preset]').forEach(function (btn) {
      btn.addEventListener('click', function () { applyPreset(btn); });
    });

    form.querySelectorAll('[data-ps-day-type]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        if (radio.checked) setDayType(radio.value);
      });
      if (radio.checked) setDayType(radio.value);
    });

    form.querySelectorAll('[data-ps-suggest-activity]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        addExtra(btn.getAttribute('data-ps-suggest-activity') || '');
      });
    });

    if (ageInput) {
      ageInput.addEventListener('change', function () {
        var age = parseInt(ageInput.value, 10);
        if (!age) return;
        var match = null;
        form.querySelectorAll('[data-ps-age-preset]').forEach(function (btn) {
          var min = parseInt(btn.getAttribute('data-min'), 10);
          var max = parseInt(btn.getAttribute('data-max'), 10);
          if (age >= min && age <= max) match = btn;
        });
        if (match) {
          form.querySelectorAll('[data-ps-age-preset]').forEach(function (el) {
            el.classList.toggle('is-active', el === match);
          });
          if (ageGroupInput) ageGroupInput.value = match.getAttribute('data-ps-age-preset') || '';
        }
      });
    }
  }

  /* ---------------------------------------------------------- Routine editor */

  function initRoutineEditor(root) {
    if (!root) return;
    var list = root.querySelector('[data-ps-editor-list]');
    var form = root.querySelector('[data-ps-editor-form]');
    var jsonField = root.querySelector('[data-ps-blocks-json]');
    var preview = root.querySelector('[data-ps-editor-preview]');
    var errorBox = root.querySelector('[data-ps-editor-error]');
    var template = document.getElementById('ps-editor-row-template');
    var dirty = false;
    var durations = {};
    try { durations = JSON.parse(root.getAttribute('data-durations') || '{}'); } catch (e) { durations = {}; }
    var wake = parseMinutes(root.getAttribute('data-wake')) || 420;
    var bed = parseMinutes(root.getAttribute('data-bed')) || 1260;
    var dayType = root.getAttribute('data-day-type') || 'school';
    var schoolStart = parseMinutes(root.getAttribute('data-school-start'));
    var schoolEnd = parseMinutes(root.getAttribute('data-school-end'));

    function rows() {
      return Array.prototype.slice.call(list.querySelectorAll('[data-ps-editor-row]'));
    }

    function showError(message) {
      if (!errorBox) return;
      if (!message) {
        errorBox.hidden = true;
        errorBox.textContent = '';
        return;
      }
      errorBox.hidden = false;
      errorBox.textContent = message;
    }

    function syncEndFromDuration(row) {
      var startEl = row.querySelector('[data-ps-field="start"]');
      var durationEl = row.querySelector('[data-ps-field="duration"]');
      var endEl = row.querySelector('[data-ps-field="end"]');
      var start = parseMinutes(startEl && startEl.value);
      var duration = parseInt(durationEl && durationEl.value, 10);
      if (start === null || isNaN(duration) || duration < 0) return;
      endEl.value = formatMinutes(start + duration);
    }

    function syncDurationFromEnd(row) {
      var startEl = row.querySelector('[data-ps-field="start"]');
      var durationEl = row.querySelector('[data-ps-field="duration"]');
      var endEl = row.querySelector('[data-ps-field="end"]');
      var start = parseMinutes(startEl && startEl.value);
      var end = parseMinutes(endEl && endEl.value);
      if (start === null || end === null) return;
      durationEl.value = String(Math.max(0, end - start));
    }

    function collectBlocks() {
      return rows().map(function (row, index) {
        var start = parseMinutes(row.querySelector('[data-ps-field="start"]').value);
        var end = parseMinutes(row.querySelector('[data-ps-field="end"]').value);
        var duration = parseInt(row.querySelector('[data-ps-field="duration"]').value, 10);
        if (start !== null && !isNaN(duration) && duration >= 0) {
          end = start + duration;
        }
        return {
          id: row.getAttribute('data-id') || ('b' + (index + 1)),
          label: (row.querySelector('[data-ps-field="label"]').value || '').trim(),
          type: row.querySelector('[data-ps-field="type"]').value || 'flexible',
          start: start !== null ? formatMinutes(start) : '',
          end: end !== null ? formatMinutes(end) : '',
          start_minutes: start,
          end_minutes: end,
          duration: start !== null && end !== null ? Math.max(0, end - start) : 0
        };
      });
    }

    function validateClient(blocks) {
      if (!blocks.length) return 'Add at least one activity.';
      for (var i = 0; i < blocks.length; i += 1) {
        var b = blocks[i];
        if (!b.label) return 'Every activity needs a name.';
        if (b.start_minutes === null || b.end_minutes === null) return '"' + b.label + '" needs valid times.';
        if (b.end_minutes < b.start_minutes) return '"' + b.label + '": end must be after start.';
        if (b.end_minutes > b.start_minutes && (b.start_minutes < wake || b.end_minutes > bed) && b.label !== 'Wake Up' && b.label !== 'Sleep') {
          return '"' + b.label + '" must stay between wake and bedtime.';
        }
      }
      for (var a = 0; a < blocks.length; a += 1) {
        if (blocks[a].duration <= 0) continue;
        for (var c = a + 1; c < blocks.length; c += 1) {
          if (blocks[c].duration <= 0) continue;
          if (blocks[a].start_minutes < blocks[c].end_minutes && blocks[a].end_minutes > blocks[c].start_minutes) {
            return '"' + blocks[a].label + '" overlaps "' + blocks[c].label + '".';
          }
        }
      }
      if (dayType === 'school' && schoolStart !== null && schoolEnd !== null) {
        for (var s = 0; s < blocks.length; s += 1) {
          var block = blocks[s];
          if (block.duration <= 0) continue;
          var isSchool = block.label.indexOf('School Time') === 0
            || block.label === 'Commute to school'
            || block.label === 'Commute home'
            || block.label === 'School Preparation';
          if (isSchool) continue;
          if (block.start_minutes < schoolEnd && block.end_minutes > schoolStart) {
            return '"' + block.label + '" overlaps school hours. Move it outside school time.';
          }
        }
      }
      return '';
    }

    function renderPreview(blocks) {
      if (!preview) return;
      var sorted = blocks.slice().sort(function (a, b) {
        return (a.start_minutes || 0) - (b.start_minutes || 0);
      });
      preview.innerHTML = sorted.map(function (block) {
        var time = block.start + (block.end !== block.start ? '<small>– ' + block.end + '</small>' : '');
        return '<li class="yk-ps__tl-item yk-ps__tl-item--' + block.type + '">'
          + '<span class="yk-ps__time">' + time + '</span>'
          + '<span class="yk-ps__tl-dot" aria-hidden="true"></span>'
          + '<span class="yk-ps__tl-body"><strong>' + block.label + '</strong></span></li>';
      }).join('');
    }

    function markDirty() {
      dirty = true;
      var blocks = collectBlocks();
      var message = validateClient(blocks);
      showError(message);
      if (!message) renderPreview(blocks);
    }

    function nextSlot() {
      var blocks = collectBlocks().filter(function (b) { return b.end_minutes !== null; });
      if (!blocks.length) return wake;
      var latest = wake;
      blocks.forEach(function (b) {
        if (b.end_minutes > latest) latest = b.end_minutes;
      });
      if (dayType === 'school' && schoolEnd !== null && latest < schoolEnd) {
        latest = schoolEnd;
      }
      return Math.min(latest, bed - 30);
    }

    function bindRow(row) {
      row.querySelectorAll('[data-ps-field="start"], [data-ps-field="duration"]').forEach(function (el) {
        el.addEventListener('change', function () {
          syncEndFromDuration(row);
          markDirty();
        });
        el.addEventListener('input', function () {
          syncEndFromDuration(row);
          markDirty();
        });
      });
      var endEl = row.querySelector('[data-ps-field="end"]');
      if (endEl) {
        endEl.addEventListener('change', function () {
          syncDurationFromEnd(row);
          markDirty();
        });
      }
      var labelEl = row.querySelector('[data-ps-field="label"]');
      if (labelEl) labelEl.addEventListener('input', markDirty);
      var removeBtn = row.querySelector('[data-ps-remove]');
      if (removeBtn) {
        removeBtn.addEventListener('click', function () {
          row.remove();
          markDirty();
        });
      }
      var up = row.querySelector('[data-ps-move-up]');
      var down = row.querySelector('[data-ps-move-down]');
      if (up) {
        up.addEventListener('click', function () {
          if (row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
          markDirty();
        });
      }
      if (down) {
        down.addEventListener('click', function () {
          if (row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
          markDirty();
        });
      }
    }

    function addRow(label, durationMinutes) {
      if (!template) return;
      var node = template.content.firstElementChild.cloneNode(true);
      var id = 'b' + Date.now() + Math.floor(Math.random() * 1000);
      node.setAttribute('data-id', id);
      var start = nextSlot();
      var duration = typeof durationMinutes === 'number' ? durationMinutes : (durations[label] || 30);
      node.querySelector('[data-ps-field="label"]').value = label || '';
      node.querySelector('[data-ps-field="start"]').value = formatMinutes(start);
      node.querySelector('[data-ps-field="duration"]').value = String(duration);
      node.querySelector('[data-ps-field="end"]').value = formatMinutes(start + duration);
      list.appendChild(node);
      bindRow(node);
      markDirty();
      node.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
    }

    rows().forEach(bindRow);

    root.querySelectorAll('[data-ps-editor-add]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var name = btn.getAttribute('data-ps-editor-add') || '';
        addRow(name, durations[name] || 30);
      });
    });

    var customAdd = root.querySelector('[data-ps-custom-add]');
    if (customAdd) {
      customAdd.addEventListener('click', function () {
        var nameEl = root.querySelector('[data-ps-custom-name]');
        var durEl = root.querySelector('[data-ps-custom-duration]');
        var name = (nameEl && nameEl.value || '').trim();
        var duration = parseInt(durEl && durEl.value, 10);
        if (!name) {
          showError('Enter a custom activity name.');
          return;
        }
        addRow(name, isNaN(duration) ? 30 : duration);
        if (nameEl) nameEl.value = '';
      });
    }

    var sortBtn = root.querySelector('[data-ps-sort-chrono]');
    if (sortBtn) {
      sortBtn.addEventListener('click', function () {
        var items = rows().map(function (row) {
          return { row: row, start: parseMinutes(row.querySelector('[data-ps-field="start"]').value) || 0 };
        });
        items.sort(function (a, b) { return a.start - b.start; });
        items.forEach(function (item) { list.appendChild(item.row); });
        markDirty();
      });
    }

    if (form) {
      form.addEventListener('submit', function (event) {
        var blocks = collectBlocks();
        var message = validateClient(blocks);
        if (message) {
          event.preventDefault();
          showError(message);
          return;
        }
        jsonField.value = JSON.stringify(blocks);
        dirty = false;
      });
    }

    document.querySelectorAll('[data-ps-regenerate-form]').forEach(function (regenForm) {
      regenForm.addEventListener('submit', function (event) {
        if (!dirty) return;
        var ok = window.confirm('You have unsaved schedule edits. Regenerating will discard them and start from the input form. Continue?');
        if (!ok) event.preventDefault();
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-ps-form]').forEach(function (form) {
      if (form.getAttribute('data-ps-wizard') === '1') initWizard(form);
      else initPlainForm(form);
      initRoutinePlanner(form.querySelector('[data-ps-routine-root]'));
      initMindfulnessPicker(form);
    });
    initCounters();
    document.querySelectorAll('[data-ps-mf-player]').forEach(initMindfulnessPlayer);
    document.querySelectorAll('[data-ps-timer]').forEach(function (node) {
      if (node.closest('[data-ps-mf-player]')) return;
      initTimer(node);
    });
    document.querySelectorAll('[data-ps-routine-editor]').forEach(initRoutineEditor);
  });
})();
