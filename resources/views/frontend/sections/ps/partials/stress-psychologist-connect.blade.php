@include('frontend.sections.partials.psychology-connect', [
    'heading' => 'Connect with a Psychologist',
    'copy' => 'If you are feeling overwhelmed or need support in handling parenting issues, you may connect with our verified experts for guidance.',
    'cta' => 'Connect with a Psychologist',
    'url' => app(\App\Services\PsychologyHome::class)->psychologistsUrl(),
    'headingId' => 'ps-stress-psych-connect-heading',
])