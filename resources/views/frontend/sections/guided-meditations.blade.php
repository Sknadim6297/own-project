<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Guided Meditations | YuktiOne</title>
<meta name="description" content="Short guided meditations with bilingual voice, calming music and private session history.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600&family=DM+Sans:wght@400;500;600&family=Noto+Sans+Devanagari:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-guided-meditations.css') }}?v={{ @filemtime(public_path('frontend/assets/css/yuktione-guided-meditations.css')) }}">
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-auth-gate.css') }}?v={{ @filemtime(public_path('frontend/assets/css/yuktione-auth-gate.css')) }}">
</head>
<body data-user-authenticated="{{ $authenticated ? '1' : '0' }}" data-login-url="{{ route('login') }}" data-register-url="{{ route('register') }}">

<div class="wrap" id="ykMedApp" data-cloud="{{ $authenticated ? '1' : '0' }}" data-save-url="{{ route('tools.guided-meditations.sessions.store') }}" data-delete-url="{{ route('tools.guided-meditations.sessions.destroy', ['session' => '__SESSION__']) }}" data-login-url="{{ route('login') }}"><div class="card"><div class="gm-back"><a href="{{ $toolsCatalogBackUrl ?? \App\Support\Tools\ToolsCatalogReturn::backHref(request()) }}">&larr; Back to Tools</a><a href="{{ route('login') }}" id="accountLink" hidden>Sign in to sync</a></div>


<section class="screen on" id="s1">
  <div class="hd"><h1 data-t="app"></h1><div class="right"><div class="lang" role="group" aria-label="Language"><button type="button" data-l="en">English</button><button type="button" data-l="hi" class="hi">हिंदी</button></div><button class="link" type="button" data-go="s4"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span data-t="hist"></span></button></div></div>
  <div class="hero"><div><h2 id="greet"></h2><p data-t="heroP"></p><div class="hrow"><span class="stk" id="stk" hidden></span><button class="link" id="remBtn" type="button"><svg viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 0 0 4 0"/></svg><span data-t="remind"></span></button></div><div class="rem" id="rem" hidden><span data-t="remindP"></span><input type="time" id="remT" value="07:00" aria-label="Time"><button class="btn pri" type="button" id="remGo" data-t="addCal"></button></div></div><button class="recb" type="button" id="rec"></button></div>
  <div class="lib" id="lib"></div>
  <p class="note" data-t="disc"></p>
</section>


<section class="screen" id="s2">
  <div class="pv" id="pv">
    <div class="scn" id="scn"></div>
    <div class="topb"><b id="pT"></b><button type="button" id="pBack">&larr; <span data-t="back"></span></button></div>
    <div class="sub"><span class="br" id="br"></span><p id="subT"></p></div>
    <button class="big" type="button" id="big" aria-label="Play"><span><svg viewBox="0 0 24 24"><path d="M7 5l13 7-13 7z"/></svg></span></button>
  </div>
  <div class="bar">
    <button class="pp" type="button" id="pp" aria-label="Play"><svg viewBox="0 0 24 24" id="ppI"></svg></button>
    <div class="prog"><span id="tNow">0:00</span><div class="track" id="track"><i id="tFill"></i><b id="tKnob"></b></div><span id="tTot">0:00</span></div>
    <div class="tools">
      <button class="ib" type="button" id="vBtn" aria-pressed="true" aria-label="Voice"><svg viewBox="0 0 24 24"><path d="M4 9v6h4l5 4V5L8 9z"/><path d="M16 9a4 4 0 0 1 0 6M18.5 6.5a8 8 0 0 1 0 11"/></svg></button>
      <div class="vol"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M9 18V5l11-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/></svg><input type="range" id="mVol" min="0" max="100" value="45" aria-label="Music volume"></div>
      <button class="ib" type="button" id="fs" aria-label="Full screen"><svg viewBox="0 0 24 24"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
    </div>
  </div>
  <p class="warn" id="warn" hidden></p>
  <p class="note" data-t="disc2"></p>
</section>


<section class="screen" id="s3">
  <div class="done"><div class="th" id="dTh"></div><h2 data-t="well"></h2><p id="dT"></p></div>
  <p class="q" data-t="feel"></p>
  <div class="scale" id="scale"></div>
  <div class="jr" id="jr"></div>
  <div class="acts"><button class="btn pri" type="button" id="save" data-t="save"></button><button class="btn" type="button" data-go="s1" data-t="another"></button><button class="btn" type="button" data-go="s4" data-t="hist"></button></div>
  <div class="pro"><p><span style="display:inline;color:var(--ink);font-size:15px;font-weight:500" data-t="talk"></span><span data-t="talk2"></span></p><a href="https://yuktione.in/" target="_blank" rel="noopener" data-t="book"></a></div>
</section>


<section class="screen" id="s4">
  <div class="hd"><button class="link" type="button" id="hBack">&larr; <span data-t="back"></span></button><h1 data-t="journey"></h1></div>
  <div class="stats" id="stats"></div>
  <div class="week" id="week"></div>
  <p class="ins" id="ins" hidden></p>
  <div class="hl" id="hl"></div>
  <p class="note" id="savedNote" data-t="saved"></p>
</section>

</div></div>
<div class="toast" id="toast" role="status"></div>

<script id="ykMedHistory" type="application/json">@json($history)</script>
<script src="{{ asset('frontend/assets/js/yuktione-guided-meditations.js') }}?v={{ @filemtime(public_path('frontend/assets/js/yuktione-guided-meditations.js')) }}" defer></script>
<script src="{{ asset('frontend/assets/js/yuktione-auth-gate.js') }}?v={{ @filemtime(public_path('frontend/assets/js/yuktione-auth-gate.js')) }}" defer></script>
</body>
</html>
