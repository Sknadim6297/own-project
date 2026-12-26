@extends('customer.layout.booking')
@push('modal-styles')
    <style>
        @verbatim
        @scope (#mcqModal, .modal-backdrop) {
        @endverbatim
            {!! str_replace(':root', ':scope', file_get_contents(public_path('frontend/assets/css/bootstrap.min.css'))) !!}
        }
    </style>
@endpush

@section('title', config('yuktione.name', 'YuktiOne') . ' | Booking Confirmed')

@section('content')
@php
    $successPayload = (array) session('booking_success');
    $successBookings = session('booking_success.bookings');
    $successPayload['bookings'] = is_array($successBookings) ? $successBookings : [];
    $confirmedBooking = !empty($successPayload['booking_id'])
        ? \App\Models\Booking::query()
            ->where('id', $successPayload['booking_id'])
            ->where('user_id', auth('user')->id())
            ->first()
        : null;
@endphp

@include('customer.booking.partials.booking-confirmed', [
    'confirmation' => \App\Support\BookingConfirmation::fromSuccessSession($successPayload, $confirmedBooking),
])

<!-- MCQ Modal -->
@if(isset($mcqQuestions) && $mcqQuestions->count() > 0)
@php
    $mcqTotal = $mcqQuestions->count();
@endphp
<div class="modal fade" id="mcqModal" tabindex="-1" aria-labelledby="mcqModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered ykq-dialog">
        <div class="modal-content ykq">
            <div class="modal-header ykq-header">
                <div class="ykq-header__copy">
                    <h2 class="modal-title" id="mcqModalLabel">Consultation Questionnaire</h2>
                    <p class="ykq-progress-label" id="mcqProgressLabel" aria-live="polite">1 of {{ $mcqTotal }}</p>
                </div>
                <button type="button" class="ykq-close" data-bs-dismiss="modal" aria-label="Skip questionnaire">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="ykq-progress" role="progressbar" aria-labelledby="mcqProgressLabel" aria-valuemin="1" aria-valuemax="{{ $mcqTotal }}" aria-valuenow="1" id="mcqProgressTrack">
                <span class="ykq-progress__bar" id="mcqProgressBar" style="width: {{ $mcqTotal > 0 ? round(100 / $mcqTotal) : 0 }}%"></span>
            </div>
            <div class="modal-body ykq-body">
                <form id="mcqForm">
                    @csrf
                    <input type="hidden" id="service_id" name="service_id" value="{{ $serviceId }}">
                    <input type="hidden" id="booking_id" name="booking_id" value="{{ $bookingId }}">

                    @foreach($mcqQuestions as $index => $question)
                        @php
                            $options = $question->formatted_options;
                            $isText = ($question->question_type ?? 'mcq') === 'text';
                            $cleanQuestion = preg_replace('/^\s*\d+[\.\:\)]\s*/u', '', (string) $question->question) ?: $question->question;
                            $hasChoices = false;
                            foreach ($options as $optionValue) {
                                if ($optionValue !== null && $optionValue !== '' && ! ($question->has_other_option && strcasecmp(trim((string) $optionValue), 'Other') === 0)) {
                                    $hasChoices = true;
                                    break;
                                }
                            }
                            $isRequired = $isText || $hasChoices || $question->has_other_option;
                        @endphp
                        <fieldset class="ykq-step{{ $index === 0 ? ' is-active' : '' }}" data-ykq-step="{{ $index }}" data-required="{{ $isRequired ? '1' : '0' }}" @if($index !== 0) hidden @endif>
                            <legend class="ykq-question">{{ $cleanQuestion }}</legend>

                            @if($isText)
                                <label class="ykq-sr" for="question_{{ $question->id }}_text">Your answer</label>
                                <textarea class="ykq-textarea"
                                          id="question_{{ $question->id }}_text"
                                          name="answers[{{ $index }}][selected_answer]"
                                          rows="3"
                                          placeholder="Type your answer"
                                          @if($isRequired) required @endif></textarea>
                            @else
                                <div class="ykq-options" role="radiogroup" aria-label="{{ $cleanQuestion }}">
                                    @foreach($options as $optionKey => $optionValue)
                                        @if($optionValue !== null && $optionValue !== '' && ! ($question->has_other_option && strcasecmp(trim((string) $optionValue), 'Other') === 0))
                                            @php
                                                $optionLabel = preg_replace('/^\s*(?:\d+|[A-Za-z])[\.\:\)]\s*/u', '', (string) $optionValue) ?: $optionValue;
                                            @endphp
                                            <label class="ykq-option" for="question_{{ $question->id }}_option_{{ $optionKey }}">
                                                <input class="ykq-option__input" type="radio"
                                                       name="answers[{{ $index }}][selected_answer]"
                                                       id="question_{{ $question->id }}_option_{{ $optionKey }}"
                                                       value="{{ $optionValue }}">
                                                <span class="ykq-option__radio" aria-hidden="true"></span>
                                                <span class="ykq-option__text">{{ $optionLabel }}</span>
                                            </label>
                                        @endif
                                    @endforeach

                                    @if($question->has_other_option)
                                        <label class="ykq-option" for="question_{{ $question->id }}_option_other">
                                            <input class="ykq-option__input" type="radio"
                                                   name="answers[{{ $index }}][selected_answer]"
                                                   id="question_{{ $question->id }}_option_other"
                                                   value="Other">
                                            <span class="ykq-option__radio" aria-hidden="true"></span>
                                            <span class="ykq-option__text">Other</span>
                                        </label>
                                        <input type="text" class="ykq-other other-input"
                                               name="answers[{{ $index }}][other_answer]"
                                               placeholder="Please specify"
                                               hidden>
                                    @endif
                                </div>
                            @endif

                            <p class="ykq-error" data-ykq-error hidden>Please answer this question to continue.</p>

                            <input type="hidden" name="answers[{{ $index }}][mcq_id]" value="{{ $question->id }}">
                            <input type="hidden" name="answers[{{ $index }}][question]" value="{{ $question->question }}">
                        </fieldset>
                    @endforeach
                </form>
            </div>
            <div class="modal-footer ykq-footer">
                <button type="button" class="ykq-btn ykq-btn--ghost" data-bs-dismiss="modal">Skip for Now</button>
                <div class="ykq-nav">
                    <button type="button" class="ykq-btn ykq-btn--outline" id="mcqBackBtn" disabled>Back</button>
                    <button type="button" class="ykq-btn ykq-btn--primary" id="mcqNextBtn">Next</button>
                    <button type="button" class="ykq-btn ykq-btn--primary" id="submitMCQ" hidden>Submit</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
#mcqModal.modal{position:fixed;inset:0;z-index:1055;display:none;width:100%;height:100%;overflow:hidden;outline:0}
#mcqModal.modal.show{display:flex!important;align-items:center;justify-content:center;padding:12px}
.modal-backdrop.show{position:fixed;inset:0;z-index:1050;background:rgb(42 10 28 / .42);opacity:1}
#mcqModal .ykq-dialog{width:min(100%,420px);max-width:420px;margin:0}
#mcqModal .ykq{display:flex;flex-direction:column;max-height:min(88dvh,640px);border:0;border-radius:20px;overflow:hidden;background:#fff;color:#1F1F1F;font-family:"DM Sans",sans-serif;box-shadow:0 30px 70px -28px rgb(90 9 50 / .45)}
#mcqModal .ykq-header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:16px 16px 10px;border:0;background:#fff}
.ykq-header__copy{min-width:0}
.ykq-header .modal-title{margin:0;font-size:18px;font-weight:700;line-height:1.3;color:#1F1F1F}
#mcqModal .ykq-progress-label{margin:4px 0 0;font-size:13px;font-weight:600;color:#8A0F4D}
#mcqModal .ykq-close{flex:none;width:36px;height:36px;border:0;border-radius:999px;background:#F8EAF1;color:#8A0F4D;display:grid;place-items:center;cursor:pointer}
#mcqModal .ykq-close:focus-visible,#mcqModal .ykq-btn:focus-visible,#mcqModal .ykq-option:focus-within,#mcqModal .ykq-textarea:focus-visible,#mcqModal .ykq-other:focus-visible{outline:3px solid rgb(138 15 77 / .35);outline-offset:2px}
#mcqModal .ykq-progress{height:4px;margin:0 16px;border-radius:999px;background:#F3E4EC;overflow:hidden}
#mcqModal .ykq-progress__bar{display:block;height:100%;background:#8A0F4D;border-radius:inherit;transition:width .2s ease}
#mcqModal .ykq-body{flex:1 1 auto;min-height:0;padding:14px 16px 8px;overflow:auto;overflow-x:hidden;background:#fff}
.ykq-step{margin:0;padding:0;border:0;min-width:0}
.ykq-question{display:block;width:100%;margin:0 0 12px;padding:0;font-size:16px;font-weight:700;line-height:1.4;color:#1F1F1F;overflow-wrap:anywhere}
.ykq-options{display:grid;gap:8px}
.ykq-option{display:flex;align-items:flex-start;gap:10px;width:100%;margin:0;padding:11px 12px;border:1px solid #EFE7EC;border-radius:14px;background:#fff;cursor:pointer}
.ykq-option:hover{background:#FFF8FB}
.ykq-option:has(.ykq-option__input:checked){border-color:#8A0F4D;background:#F8EAF1}
.ykq-option__input{position:absolute;width:1px;height:1px;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0}
.ykq-option__radio{flex:none;width:18px;height:18px;margin-top:1px;border:1.5px solid #C9B3BE;border-radius:999px;background:#fff;box-shadow:inset 0 0 0 0 #8A0F4D}
.ykq-option:has(.ykq-option__input:checked) .ykq-option__radio{border-color:#8A0F4D;box-shadow:inset 0 0 0 5px #8A0F4D}
.ykq-option__text{min-width:0;font-size:14px;font-weight:600;line-height:1.4;color:#1F1F1F;overflow-wrap:anywhere}
.ykq-textarea,.ykq-other{width:100%;margin:0;padding:11px 12px;border:1px solid #EFE7EC;border-radius:14px;background:#fff;color:#1F1F1F;font:500 14px/1.45 "DM Sans",sans-serif;resize:vertical}
.ykq-other{margin-top:2px}
.ykq-error{margin:10px 0 0;font-size:13px;font-weight:600;color:#B42318}
#mcqModal .ykq-footer{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:10px 16px 14px;border:0;background:#fff}
.ykq-nav{display:flex;align-items:center;gap:8px;margin-left:auto}
.ykq-btn{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:10px 16px;border-radius:999px;border:1px solid transparent;font:600 14px/1.2 "DM Sans",sans-serif;cursor:pointer}
.ykq-btn--primary{background:#8A0F4D;border-color:#8A0F4D;color:#FFFFFF}
.ykq-btn--primary:hover,.ykq-btn--primary:active,.ykq-btn--primary:focus,.ykq-btn--primary:focus-visible{background:#6E0B3C;border-color:#6E0B3C;color:#FFFFFF}
.ykq-btn--primary:disabled,.ykq-btn--primary[aria-busy="true"]{background:#8A0F4D;border-color:#8A0F4D;color:#FFFFFF;opacity:.7;cursor:wait}
.ykq-btn--outline{background:#fff;border-color:#8A0F4D;color:#8A0F4D}
.ykq-btn--outline:disabled{opacity:.45;cursor:not-allowed}
.ykq-btn--ghost{background:transparent;border-color:transparent;color:#6B6B7A;padding-left:0;padding-right:0}
.ykq-sr{position:absolute;width:1px;height:1px;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
@media (max-width:420px){#mcqModal .ykq-dialog{width:100%}#mcqModal .ykq-header,#mcqModal .ykq-body,#mcqModal .ykq-footer{padding-left:14px;padding-right:14px}#mcqModal .ykq-progress{margin:0 14px}#mcqModal .ykq-question{font-size:15px}}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    @if(isset($mcqQuestions) && $mcqQuestions->count() > 0)
        setTimeout(function() {
            var mcqModal = new bootstrap.Modal(document.getElementById('mcqModal'));
            mcqModal.show();
        }, 1500);
    @endif

    const form = document.getElementById('mcqForm');
    const steps = Array.from(form.querySelectorAll('[data-ykq-step]'));
    const total = steps.length;
    const backBtn = document.getElementById('mcqBackBtn');
    const nextBtn = document.getElementById('mcqNextBtn');
    const submitBtn = document.getElementById('submitMCQ');
    const progressLabel = document.getElementById('mcqProgressLabel');
    const progressBar = document.getElementById('mcqProgressBar');
    const progressTrack = document.getElementById('mcqProgressTrack');
    let current = 0;

    function showStep(index) {
        current = index;
        steps.forEach(function(step, i) {
            const active = i === current;
            step.classList.toggle('is-active', active);
            step.hidden = !active;
        });
        const human = current + 1;
        progressLabel.textContent = human + ' of ' + total;
        progressTrack.setAttribute('aria-valuenow', String(human));
        progressBar.style.width = ((human / total) * 100) + '%';
        backBtn.disabled = current === 0;
        const last = current === total - 1;
        nextBtn.hidden = last;
        submitBtn.hidden = !last;
        const firstControl = steps[current].querySelector('input:not([type="hidden"]), textarea');
        if (firstControl) firstControl.focus({ preventScroll: true });
    }

    function selectedAnswer(step) {
        const text = step.querySelector('textarea');
        if (text) return text.value.trim();
        const checked = step.querySelector('input[type="radio"]:checked');
        return checked ? checked.value : '';
    }

    function validateStep(step) {
        const required = step.getAttribute('data-required') === '1';
        const error = step.querySelector('[data-ykq-error]');
        const answer = selectedAnswer(step);
        const other = step.querySelector('.other-input');
        let valid = true;
        let message = 'Please answer this question to continue.';

        if (required && !answer) {
            valid = false;
        } else if (answer === 'Other') {
            if (!other || !other.value.trim()) {
                valid = false;
                message = 'Please specify your answer.';
            }
        }

        if (error) {
            error.hidden = valid;
            error.textContent = message;
        }
        return valid;
    }

    form.addEventListener('change', function(e) {
        if (e.target.matches('input[type="radio"]')) {
            const step = e.target.closest('[data-ykq-step]');
            const other = step.querySelector('.other-input');
            if (!other) return;
            const isOther = e.target.value === 'Other';
            other.hidden = !isOther;
            other.required = isOther;
            if (isOther) other.focus();
            else other.value = '';
        }
    });

    backBtn.addEventListener('click', function() {
        if (current > 0) showStep(current - 1);
    });

    nextBtn.addEventListener('click', function() {
        if (!validateStep(steps[current])) return;
        if (current < total - 1) showStep(current + 1);
    });

    submitBtn.addEventListener('click', function() {
        const formData = new FormData(form);
        let firstInvalid = -1;

        steps.forEach(function(step, index) {
            if (!validateStep(step) && firstInvalid < 0) firstInvalid = index;
        });

        if (firstInvalid >= 0) {
            showStep(firstInvalid);
            validateStep(steps[firstInvalid]);
            return;
        }

        submitBtn.disabled = true;
        submitBtn.setAttribute('aria-busy', 'true');
        submitBtn.textContent = 'Submitting...';

        const answers = [];
        const serviceId = formData.get('service_id');
        const bookingId = formData.get('booking_id');

        @foreach($mcqQuestions as $index => $question)
            const answer{{ $index }} = {
                mcq_id: formData.get('answers[{{ $index }}][mcq_id]'),
                question: formData.get('answers[{{ $index }}][question]'),
                answer: formData.get('answers[{{ $index }}][selected_answer]'),
                other_answer: formData.get('answers[{{ $index }}][other_answer]') || null
            };
            if (answer{{ $index }}.answer) answers.push(answer{{ $index }});
        @endforeach

        fetch('{{ route("user.mcq.submit") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                service_id: serviceId,
                booking_id: bookingId,
                answers: answers
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                alert(data.message);
                bootstrap.Modal.getInstance(document.getElementById('mcqModal')).hide();
            } else {
                throw new Error(data.message || 'Failed to submit answers');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to submit your answers. Please try again.');
        })
        .finally(() => {
            submitBtn.disabled = false;
            submitBtn.removeAttribute('aria-busy');
            submitBtn.textContent = 'Submit';
        });
    });

    showStep(0);
});
</script>
@endif
@endsection
