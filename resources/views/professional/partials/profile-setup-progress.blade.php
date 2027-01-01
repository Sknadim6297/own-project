@php
    $professionalId = Auth::guard('professional')->id();
    $setupProfile = $profile ?? ($setupProfile ?? \App\Models\Profile::where('professional_id', $professionalId)->first());
    $profileDone = $setupProfile
        && filled($setupProfile->professional?->name ?? $setupProfile->name)
        && filled($setupProfile->photo)
        && filled($setupProfile->experience)
        && filled($setupProfile->languages)
        && filled($setupProfile->bio);
    $servicesDone = \App\Models\ProfessionalService::where('professional_id', $professionalId)->exists();
    $ratesDone = \App\Models\Rate::where('professional_id', $professionalId)->exists();
    $availabilityDone = \App\Models\Availability::where('professional_id', $professionalId)->exists();
    $otherDone = \App\Models\ProfessionalOtherInformation::where('professional_id', $professionalId)->exists()
        || ($setupProfile && $setupProfile->qualification_document && $setupProfile->id_proof_document && $setupProfile->account_number);
    $setupSteps = [
        ['Profile', 'About you', route('professional.profile.index'), $profileDone, request()->routeIs('professional.profile.*')],
        ['Services', 'What you offer', route('professional.service.index'), $servicesDone, request()->routeIs('professional.service.*')],
        ['Rates', 'Your prices', route('professional.rate.index'), $ratesDone, request()->routeIs('professional.rate.*')],
        ['Availability', 'When you work', route('professional.availability.index'), $availabilityDone, request()->routeIs('professional.availability.*')],
        ['Other information', 'Documents & payout', route('professional.requested_services.index'), $otherDone, request()->routeIs('professional.requested_services.*')],
    ];
    $doneCount = collect($setupSteps)->where(3, true)->count();
    $allDone = $doneCount === 5;
@endphp
<div class="yk-ps">
    @if ($allDone)
        <div class="live">
            <span style="font-size:24px">🎉</span>
            <div>
                <b>Your profile is live</b><br>
                <span style="font-size:14px">Customers can now find and book you.</span>
            </div>
            <span style="margin-left:auto;display:flex;gap:8px">
                <a class="btn o sm" href="{{ route('professionals.details', ['id' => $professionalId, 'professional_name' => \Illuminate\Support\Str::slug(Auth::guard('professional')->user()->name)]) }}">View profile</a>
            </span>
        </div>
    @endif
    <div class="prog">
        <div class="ptop">
            <h2>{{ $allDone ? 'Your profile is complete' : 'Set up your profile to go live' }}</h2>
            <span>{{ $allDone ? 'All done' : $doneCount.' of 5 done' }}</span>
        </div>
        <div class="bar"><i style="width:{{ ($doneCount / 5) * 100 }}%"></i></div>
        <div class="steps">
            @foreach ($setupSteps as $i => $step)
                <a class="stp {{ $step[3] ? 'done' : '' }} {{ $step[4] ? 'on' : '' }}" href="{{ $step[2] }}">
                    <span class="n">{{ $step[3] ? '✓' : $i + 1 }}</span>
                    <span>
                        <b>{{ $step[0] }}</b>
                        <small>{{ $step[3] ? 'Done' : $step[1] }}</small>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
</div>
