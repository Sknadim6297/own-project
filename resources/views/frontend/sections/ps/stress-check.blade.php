@extends('layouts.layout')

@section('title', 'Parenting Stress Check | YuktiOne')
@section('meta_description', 'A private, one-minute parenting stress check-in for self-reflection.')
@section('body_class', 'yk-psc-page')

@push('head')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
@endpush

@push('styles')
<style>

/* VOICE warm, non-judgemental, short ("there is no right or wrong")
   IDEA a one-minute check-in that turns into a small plan, not just a score
   PICTURE one question card at a time with 5 faces; result = ring + pressure map
   COLOUR silver-white ground, YuktiOne magenta; pressure levels green / amber / rose
   TYPE Outfit headings, DM Sans body
   LAYOUT 3 screens: check (cards) -> result -> history; bottom action bar */
.yk-psc{color-scheme:light;--bg:#f4f2f5;--card:#fff;--ink:#2a1b26;--soft:#857480;--line:#ece4ea;--mag:#a3175a;--lil:#f4e8f0;--lil2:#fbf6f9;--glow:#f0c4d8;
 --lo:#2e9e6e;--md:#e3a03a;--hi:#d24b6e;--lo2:#e3f4ea;--md2:#fdf1dc;--hi2:#fbe6ec}
.yk-psc, .yk-psc *{box-sizing:border-box;min-width:0}
.yk-psc{margin:0}
.yk-psc{background:var(--bg);color:var(--ink);font:15px/1.5 "DM Sans",system-ui,sans-serif;overflow-x:clip}
.yk-psc h1, .yk-psc h2, .yk-psc h3{font-family:Outfit,sans-serif;font-weight:500;letter-spacing:-.01em;margin:0;line-height:1.25}
.yk-psc button{font:inherit;color:inherit;cursor:pointer}
.yk-psc :focus-visible{outline:3px solid var(--mag);outline-offset:2px}
.yk-psc .wrap{max-width:860px;margin:0 auto;padding:12px 12px 24px}
.yk-psc .card{background:var(--card);border:1px solid var(--line);border-radius:22px;padding:18px 20px;box-shadow:0 10px 30px rgba(120,40,80,.06)}
.yk-psc .screen{display:none;animation:fade .35s ease}.yk-psc .screen.on{display:block}
@keyframes fade{from{opacity:0;transform:translateY(6px)}}
.yk-psc .hd{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}
.yk-psc .brand{display:flex;align-items:center;gap:12px}
.yk-psc .logo{width:42px;height:42px;border-radius:13px;background:linear-gradient(135deg,#c2246f,#7d0f45);display:grid;place-items:center;box-shadow:0 6px 16px rgba(163,23,90,.28)}
.yk-psc .logo svg{width:22px;height:22px;stroke:#fff;fill:none;stroke-width:2;stroke-linecap:round}
.yk-psc .brand h1{font-size:20px;color:var(--ink)}.yk-psc .brand p{margin:0;font-size:13px;color:var(--soft)}
.yk-psc .link{border:0;background:none;color:var(--mag);font-weight:600;min-height:40px;padding:0;display:inline-flex;align-items:center;gap:6px}
.yk-psc .link svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round}
.yk-psc .note{font-size:12px;color:var(--soft);text-align:center;margin:12px 0 0}
.yk-psc .toast{position:fixed;left:50%;bottom:86px;transform:translate(-50%,20px);opacity:0;padding:10px 18px;border-radius:999px;background:var(--ink);color:var(--bg);font-weight:600;transition:.3s;pointer-events:none;z-index:9}
.yk-psc .toast.on{opacity:1;transform:translate(-50%,0)}
.yk-psc .cta{position:static;margin-top:14px;border-top:1px solid var(--line)}
.yk-psc .cta[hidden]{display:none}
.yk-psc .cta .in{max-width:860px;margin:0 auto;padding:12px 0 0;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.yk-psc .b{min-height:46px;padding:0 14px;border-radius:14px;border:1.5px solid var(--line);background:var(--card);font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap}
.yk-psc .b svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.yk-psc .b:hover{border-color:var(--mag);color:var(--mag)}
.yk-psc .b.pri{background:linear-gradient(135deg,#c2246f,#8a1050);border-color:transparent;color:#fff;box-shadow:0 6px 16px rgba(163,23,90,.28)}
.yk-psc .b:disabled{opacity:.5;cursor:default}
@media(max-width:560px){.yk-psc .cta .in{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (prefers-reduced-motion:reduce){.yk-psc, .yk-psc *, .yk-psc *::before, .yk-psc *::after{animation:none!important;transition:none!important}}


/* check screen */
.yk-psc .start{display:grid;grid-template-columns:minmax(0,1fr) 190px;gap:18px;align-items:center;padding:20px 22px;border-radius:20px;color:#fff;background:linear-gradient(135deg,#6e1039,#a3175a 65%,#c2457f)}
.yk-psc .start h2{font-size:24px;color:#fff}.yk-psc .start p{margin:6px 0 0;color:rgba(255,255,255,.85)}
.yk-psc .start .pills{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.yk-psc .start .pills span{padding:4px 12px;border-radius:999px;background:rgba(255,255,255,.16);font-size:13px;font-weight:600}
.yk-psc .start svg{width:100%;height:auto}
.yk-psc .ctx{margin-top:14px;padding:14px 16px;border-radius:16px;background:var(--lil2);border:1px solid var(--line)}
.yk-psc .ctx b{display:block;font:500 15px Outfit,sans-serif;margin-bottom:8px}.yk-psc .ctx b span{font:400 12px "DM Sans",sans-serif;color:var(--soft);margin-left:6px}
.yk-psc .chips{display:flex;gap:6px;flex-wrap:wrap}
.yk-psc .chip{min-height:36px;padding:0 14px;border-radius:999px;border:1.5px solid var(--line);background:var(--card);font-size:14px;font-weight:500}
.yk-psc .chip[aria-pressed=true]{border-color:var(--mag);background:var(--mag);color:#fff}
.yk-psc .go{width:100%;min-height:50px;margin-top:14px;border:0;border-radius:16px;background:linear-gradient(135deg,#c2246f,#8a1050);color:#fff;font:600 16px "DM Sans",sans-serif;box-shadow:0 8px 20px rgba(163,23,90,.28)}
.yk-psc .prog{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.yk-psc .prog .dots{flex:1;display:grid;grid-template-columns:repeat(8,1fr);gap:5px}
.yk-psc .prog .dots i{height:6px;border-radius:9px;background:var(--lil);transition:background .3s}
.yk-psc .prog .dots i.on{background:var(--mag)}.yk-psc .prog .dots i.cur{background:var(--glow)}
.yk-psc .prog span{font-size:13px;color:var(--soft);font-weight:600;white-space:nowrap}
.yk-psc .qc{position:relative;padding:26px 24px 22px;border-radius:22px;background:linear-gradient(160deg,var(--lil),var(--lil2));border:1px solid var(--line);text-align:center;animation:qin .35s ease}
@keyframes qin{from{opacity:0;transform:translateX(24px)}}
.yk-psc .qc .tag{display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;background:var(--card);color:var(--mag);font-weight:600;font-size:13px}
.yk-psc .qc .tag svg{width:16px;height:16px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.yk-psc .qc h2{font-size:clamp(20px,3vw,25px);margin:14px auto 6px;max-width:30ch}
.yk-psc .qc .sub{margin:0;color:var(--soft);font-size:14px}
.yk-psc .faces{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin-top:20px}
.yk-psc .fc{display:flex;flex-direction:column;align-items:center;gap:6px;padding:12px 4px 10px;border-radius:16px;border:1.5px solid var(--line);background:var(--card);font-size:13px;font-weight:500;color:var(--soft);transition:transform .15s,border-color .15s}
.yk-psc .fc:hover{transform:translateY(-2px);border-color:var(--glow)}
.yk-psc .fc svg{width:44px;height:44px}
.yk-psc .fc[aria-pressed=true]{border-color:var(--mag);color:var(--mag);background:var(--lil2);transform:scale(1.04)}
.yk-psc .qnav{display:flex;justify-content:space-between;align-items:center;margin-top:12px;min-height:40px}
.yk-psc .qnav .hint{font-size:12px;color:var(--soft)}
@media(max-width:600px){.yk-psc .start{grid-template-columns:1fr}.yk-psc .start svg{display:none}.yk-psc .faces{gap:5px}.yk-psc .fc{font-size:11px;padding:10px 2px 8px}.yk-psc .fc svg{width:36px;height:36px}}


/* result */
.yk-psc .hero{display:grid;grid-template-columns:150px minmax(0,1fr);gap:20px;align-items:center;padding:20px 22px;border-radius:20px;background:var(--tint);border:1px solid var(--line)}
.yk-psc .ring{position:relative;width:150px;height:150px}
.yk-psc .ring svg{width:100%;height:100%;transform:rotate(-90deg)}
.yk-psc .ring .n{position:absolute;inset:0;display:grid;place-content:center;text-align:center}
.yk-psc .ring .n b{font:600 42px Outfit,sans-serif;line-height:1}.yk-psc .ring .n span{font-size:12px;color:var(--soft)}
.yk-psc .lvl{display:inline-flex;align-items:center;gap:8px;padding:5px 14px;border-radius:999px;background:var(--card);font:600 18px Outfit,sans-serif;color:var(--col)}
.yk-psc .lvl i{width:10px;height:10px;border-radius:50%;background:var(--col)}
.yk-psc .hero h2{font-size:22px;margin:10px 0 4px}.yk-psc .hero p{margin:0;color:var(--soft)}
.yk-psc .trend{display:inline-flex;align-items:center;gap:6px;margin-top:10px;padding:4px 12px;border-radius:999px;background:var(--card);font-size:13px;font-weight:600}
.yk-psc .trend[hidden]{display:none}
.yk-psc .sec{margin-top:14px;padding:16px 18px;border-radius:18px;border:1px solid var(--line);background:var(--card)}
.yk-psc .sec>h3{font-size:16px;display:flex;justify-content:space-between;align-items:baseline;gap:10px;margin-bottom:12px}
.yk-psc .sec>h3 small{font:400 12px "DM Sans",sans-serif;color:var(--soft)}
.yk-psc .map{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 22px}
.yk-psc .mr{display:grid;grid-template-columns:28px minmax(0,1fr) auto;gap:4px 10px;align-items:center}
.yk-psc .mr .ic{grid-row:span 2;width:28px;height:28px;border-radius:9px;display:grid;place-items:center;background:var(--bg2);color:var(--col)}
.yk-psc .mr .ic svg{width:16px;height:16px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.yk-psc .mr b{font-weight:600;font-size:14px}
.yk-psc .mr em{font-style:normal;font-size:12px;font-weight:600;color:var(--col);text-align:right}
.yk-psc .mr .blk{grid-column:2/-1;display:grid;grid-template-columns:repeat(5,1fr);gap:3px}
.yk-psc .mr .blk i{height:8px;border-radius:3px;background:var(--lil)}
.yk-psc .mr .blk i.on{background:var(--col)}
.yk-psc .keys{display:flex;gap:14px;flex-wrap:wrap;margin-top:12px;font-size:12px;color:var(--soft)}
.yk-psc .keys span{display:inline-flex;align-items:center;gap:5px}.yk-psc .keys i{width:10px;height:10px;border-radius:3px}
.yk-psc .good{display:flex;gap:8px;flex-wrap:wrap}
.yk-psc .good span{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:var(--lo2);color:var(--lo);font-weight:600;font-size:14px}
.yk-psc .focus{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.yk-psc .fo{display:flex;flex-direction:column;gap:6px;padding:14px 16px;border-radius:16px;background:var(--lil2);border:1px solid var(--line)}
.yk-psc .fo small{font-weight:700;font-size:11px;letter-spacing:.06em;color:var(--hi)}
.yk-psc .fo b{font:500 17px Outfit,sans-serif}
.yk-psc .fo p{margin:0;font-size:14px;color:var(--soft)}
.yk-psc .fo a{display:none;margin-top:auto;align-self:flex-start;display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;border:1.5px solid var(--glow);color:var(--mag);font-weight:600;font-size:13px;text-decoration:none;background:var(--card)}
.yk-psc .pro{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:14px;padding:16px 18px;border-radius:18px;background:linear-gradient(135deg,var(--lil),var(--lil2));border:1px solid var(--line)}
.yk-psc .pro p{margin:0;font-weight:600;font:500 17px Outfit,sans-serif}.yk-psc .pro p span{display:block;font:400 14px "DM Sans",sans-serif;color:var(--soft);margin-top:2px}
.yk-psc .pro a{min-height:44px;padding:0 18px;border-radius:999px;background:var(--mag);color:#fff;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;white-space:nowrap}
.yk-psc .help{margin-top:10px;padding:12px 16px;border-radius:14px;background:var(--hi2);font-size:14px}
.yk-psc .help[hidden]{display:none}.yk-psc .help b{color:var(--hi)}
@media(max-width:640px){.yk-psc .hero{grid-template-columns:1fr;justify-items:center;text-align:center}.yk-psc .map, .yk-psc .focus{grid-template-columns:1fr}}


.yk-psc .sum{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:12px}
.yk-psc .st{padding:12px;border-radius:16px;background:var(--lil2);border:1px solid var(--line);text-align:center}
.yk-psc .st b{display:block;font:600 24px Outfit,sans-serif;color:var(--mag)}.yk-psc .st span{font-size:12px;color:var(--soft)}
.yk-psc .tl{padding:12px 14px;border-radius:16px;border:1px solid var(--line);margin-bottom:12px}
.yk-psc .tl b{font:500 15px Outfit,sans-serif}.yk-psc .tl svg{display:block;width:100%;height:110px;margin-top:6px}
.yk-psc .nudge{padding:10px 14px;border-radius:14px;background:var(--lil);color:var(--mag);font-weight:600;font-size:14px;margin-bottom:12px;text-align:center}
.yk-psc .hl{display:grid;gap:8px}
.yk-psc .hi{display:grid;grid-template-columns:46px minmax(0,1fr) auto;gap:2px 12px;align-items:center;padding:10px 12px;border-radius:16px;border:1px solid var(--line);background:var(--card)}
.yk-psc .hi .sc{grid-row:span 2;width:46px;height:46px;border-radius:14px;display:grid;place-items:center;color:#fff;font:600 17px Outfit,sans-serif}
.yk-psc .hi b{font:500 16px Outfit,sans-serif}.yk-psc .hi .dt{font-size:12px;color:var(--soft);text-align:right}
.yk-psc .hi .m{font-size:13px;color:var(--soft)}
.yk-psc .hi .act{grid-column:2/-1;display:flex;gap:8px;justify-content:flex-end;align-items:center;margin-top:4px}
.yk-psc .hi .act button{min-height:34px;padding:0 12px;border-radius:12px;border:1px solid var(--line);background:var(--card);font-weight:600;font-size:13px}
.yk-psc .hi .act .op{border-color:var(--mag);color:var(--mag)}.yk-psc .hi .act .yes{background:#c0392b;border-color:#c0392b;color:#fff}
.yk-psc .hi .act .ask{font-size:13px;font-weight:600;margin-right:auto}
.yk-psc .empty{text-align:center;color:var(--soft);padding:30px 10px;border:1.5px dashed var(--line);border-radius:16px}

</style>
@endpush

@section('content')
<main class="yk-psc" data-authenticated="{{ $authenticated ? '1' : '0' }}" data-save-url="{{ route($tool['route'].'.save-result') }}" data-history-url="{{ route($tool['route'].'.history') }}">
<form id="yk-psc-save-form" action="{{ route($tool['route'].'.save-result') }}" method="post" hidden>
  @csrf
  @for ($question = 1; $question <= 8; $question++)
    <input type="hidden" name="q{{ $question }}">
  @endfor
</form>
<div class="wrap"><div class="card">


<section class="screen on" id="s1">
  <div class="hd"><div class="brand"><div class="logo"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><circle cx="17" cy="10" r="2.2"/><path d="M3 20c.6-3.6 3-5.5 6-5.5s5.4 1.9 6 5.5M14.5 20c.4-2.4 1.8-3.8 3.6-3.8 1.6 0 2.8 1.1 3.4 3"/></svg></div><div><h1>Parenting stress check</h1><p>1 minute · private · no right or wrong</p></div></div>
  <button class="link" type="button" data-go="s3"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>History</button></div>
  <div id="intro">
    <div class="start"><div><h2>How are you doing as a parent?</h2><p>8 quick questions about the everyday pressures of parenting. You get a simple picture and two small things to try.</p><div class="pills"><span>8 questions</span><span>1 minute</span><span>Private</span></div></div>
      <svg viewBox="0 0 200 150" aria-hidden="true"><circle cx="100" cy="78" r="66" fill="rgba(255,255,255,.12)"/><circle cx="78" cy="58" r="16" fill="#f2c9a8"/><path d="M62 54q2-18 16-18t16 18q-6-8-16-8t-16 8z" fill="#3b2433"/><path d="M50 128q2-44 28-44t28 44z" fill="#fff" opacity=".92"/><circle cx="128" cy="80" r="12" fill="#f2c9a8"/><path d="M116 76q2-14 12-14t12 14q-5-6-12-6t-12 6z" fill="#5a3b2a"/><path d="M106 128q2-34 22-34t22 34z" fill="#ffd27a"/><path d="M98 104q12-6 22 2" stroke="#f2c9a8" stroke-width="7" stroke-linecap="round" fill="none"/><path d="M150 40c-4-7-14-3-10 4l10 8 10-8c4-7-6-11-10-4z" fill="#ffb3cf"/></svg></div>
    <div class="ctx"><b>My child is<span>optional, for better tips</span></b><div class="chips" id="age"></div></div>
    <div class="ctx"><b>I am a<span>optional, pick any</span></b><div class="chips" id="who"></div></div>
    <button class="go" type="button" id="startB">Start the check &rarr;</button>
  </div>
  <div id="quiz" hidden>
    <div class="prog"><div class="dots" id="dots"></div><span id="pn"></span></div>
    <div id="qwrap"></div>
    <div class="qnav"><button class="link" type="button" id="qBack">&larr; Back</button><span class="hint">Tap a face to continue</span></div>
  </div>
</section>


<section class="screen" id="s2">
  <div class="hd"><div class="brand"><div><h1>Your parenting check</h1><p id="rDate"></p></div></div><button class="link" type="button" data-go="s3"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>History</button></div>
  <div class="hero" id="hero"></div>
  <div class="sec"><h3>Your pressure map <small>highest first</small></h3><div class="map" id="map"></div>
    <div class="keys"><span><i style="background:var(--lo)"></i>Low</span><span><i style="background:var(--md)"></i>Medium</span><span><i style="background:var(--hi)"></i>High</span></div></div>
  <div class="sec" id="goodS"><h3>What is going well</h3><div class="good" id="good"></div></div>
  <div class="sec"><h3 id="fH">Small things to try this week</h3><div class="focus" id="focus"></div></div>
  <div class="pro"><p id="proT"></p><a href="https://yuktione.in/" target="_blank" rel="noopener">Book a session &rarr;</a></div>
  <div class="help" id="help" hidden>If things ever feel too heavy, you can talk to someone right now: <b>Tele-MANAS 14416</b> (free, 24×7, many Indian languages).</div>
  <p class="note">A self-reflection tool for parents, not a medical or psychological diagnosis.</p>
</section>


<section class="screen" id="s3">
  <div class="hd"><button class="link" type="button" id="hBack">&larr; Back</button><h1 style="font-size:20px">Your check-ins</h1></div>
  <div id="hTop"></div>
  <div class="hl" id="hl"></div>
  <p class="note">Saved on this device. After sign-in, check-ins save to your account.</p>
</section>

<div class="cta" id="cta" hidden><div class="in">
  <button class="b pri" type="button" id="bSave"><svg viewBox="0 0 24 24"><path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/></svg>Save</button>
  <button class="b" type="button" id="bRetake"><svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>Edit answers</button>
  <button class="b" type="button" data-go="s3"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>History</button>
  <button class="b" type="button" id="bNew"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>New check</button>
</div>
</div></div>
</div>
<div class="toast" id="toast" role="status"></div>
</main>
@endsection

@push('scripts')
<script>

{
const $=id=>document.getElementById(id);
const KEY='yk_psc_history',BOOK='https://yuktione.in/';
const IC={overload:'<path d="M4 6h16M4 12h16M4 18h10"/>',tired:'<path d="M3 12a9 9 0 1 0 9-9 7 7 0 0 1 0 18"/>',guilt:'<path d="M12 21s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 11c0 5.6-7 10-7 10z"/>',patience:'<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M10 2h4"/>',support:'<path d="M7 11l3-3 3 2 4-4M3 15l4 4h6l7-7"/>',rest:'<path d="M3 18h18M5 18V9h14v9M8 9V6h8v3"/>',load:'<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V4h8v3"/>',alone:'<circle cx="12" cy="8" r="4"/><path d="M5 21c1-4 3.5-6 7-6s6 2 7 6"/>'};
const Q=[
 {k:'Overload',ic:'overload',q:'I feel overwhelmed by everything I have to manage as a parent.'},
 {k:'Exhaustion',ic:'tired',q:'I feel physically or mentally drained by parenting.'},
 {k:'Guilt',ic:'guilt',q:'I feel guilty that I am not doing enough for my child.'},
 {k:'Patience',ic:'patience',q:'I find it hard to stay patient when my child is upset or not listening.'},
 {k:'Support',ic:'support',q:'I have no one I can easily ask for help when parenting gets hard.'},
 {k:'Rest',ic:'rest',q:'I hardly get time to rest or do something just for me.'},
 {k:'Work & home',ic:'load',q:'Work, home and parenting all pull at me at the same time.'},
 {k:'Feeling alone',ic:'alone',q:'I feel I am handling parenting challenges on my own.'}];
const SCALE=['Never','Rarely','Sometimes','Often','Almost always'];
const AGES=['0 to 5 years','6 to 12 years','Teenager'],WHO=['Working parent','Single parent','Stay-at-home parent','Parent of more than one'];
const face=k=>{const m=['<path d="M16 30q8 8 16 0"/>','<path d="M17 31q7 4 14 0"/>','<path d="M17 33h14"/>','<path d="M17 34q7-3 14 0"/>','<path d="M16 35q8-7 16 0"/>'][k],e=k===0?'<path d="M14 24q4-3 8 0M26 24q4-3 8 0"/>':k===4?'<path d="M14 21l6-2M34 21l-6-2"/><circle cx="18" cy="25" r="1.6" fill="currentColor"/><circle cx="30" cy="25" r="1.6" fill="currentColor"/>':'<circle cx="18" cy="24" r="1.6" fill="currentColor"/><circle cx="30" cy="24" r="1.6" fill="currentColor"/>',bg=['#e3f4ea','#eef6e4','#fdf1dc','#fde8de','#fbe1e8'][k];
 return `<svg viewBox="0 0 48 48"><circle cx="24" cy="25" r="20" fill="${bg}"/><g fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">${e}${m}</g></svg>`};
/* tips: [title, action]; Patience varies by child age, Work & home varies for single parents */
const TIP={
 Overload:['Pick 3 must-dos a day','Each morning, choose the 3 things that truly matter. Let the rest wait without guilt.'],
 Exhaustion:['Protect 15 minutes for you','Block one small window a day to rest, walk or breathe, and guard it like a meeting.'],
 Guilt:['Be a good-enough parent','At night, note one thing you did well for your child today. It adds up.'],
 Patience:['Pause before you respond','Take one slow breath and name the feeling: "You are upset." Then respond.'],
 Support:['Ask for one small favour','Choose one person, a partner, family member or friend, and ask for one specific help this week.'],
 Rest:['Plan one recharge slot','Put one thing you enjoy in the calendar this week, even 30 minutes.','Try the sleep meditation','meditation'],
 'Work & home':['Share the load','Write down every home task and hand over one, fully, to someone else this week.'],
 'Feeling alone':['Reach out once this week','Message one parent friend or join one parents group. You are not the only one.']};
const GOOD={Overload:'On top of things',Exhaustion:'Energy is okay',Guilt:'At peace with your parenting',Patience:'Staying patient','Support':'You have support',Rest:'You get time to rest','Work & home':'Work and home in balance','Feeling alone':'You do not feel alone'};
const AGETIP={'0 to 5 years':'Little ones copy calm. Get to their eye level, breathe, and use few words.','6 to 12 years':'Give two choices instead of an order. It cuts arguments.','Teenager':'Listen first, advise later. Ask "Do you want help or just someone to listen?"'};
const lvlOf=s=>s<35?['Low','var(--lo)','var(--lo2)','You are coping well right now.','Parenting feels mostly manageable. Keep doing what works.']:s<65?['Moderate','var(--md)','var(--md2)','Some areas are weighing on you.','Small, specific changes in one or two areas can make a real difference.']:['High','var(--hi)','var(--hi2)','You are carrying a heavy load.','This is a lot to hold. You deserve support, and small changes can still help.'];
const aLvl=v=>v<=2?['Low','var(--lo)','var(--lo2)']:v===3?['Medium','var(--md)','var(--md2)']:['High','var(--hi)','var(--hi2)'];
const score=a=>Math.round((a.reduce((s,x)=>s+x,0)-8)/32*100);
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const load=()=>{try{return JSON.parse(localStorage.getItem(KEY))||[]}catch(e){return[]}};
const store=l=>{try{localStorage.setItem(KEY,JSON.stringify(l));return true}catch(e){return false}};
function toast(t){const e=$('toast');e.textContent=t;e.classList.add('on');clearTimeout(e._t);e._t=setTimeout(()=>e.classList.remove('on'),1800)}
const dshort=t=>new Date(t).toLocaleDateString('en-IN',{day:'numeric',month:'short'});

/* ---------- check ---------- */
let ans=Array(8).fill(0),qi=0,age=null,who=[],R=null,savedT=null;
function renderCtx(){$('age').innerHTML=AGES.map(a=>`<button class="chip" type="button" data-a="${a}" aria-pressed="${age===a}">${a}</button>`).join('');$('who').innerHTML=WHO.map(a=>`<button class="chip" type="button" data-w="${a}" aria-pressed="${who.includes(a)}">${a}</button>`).join('')}
$('age').addEventListener('click',e=>{const b=e.target.closest('.chip');if(b){age=age===b.dataset.a?null:b.dataset.a;renderCtx()}});
$('who').addEventListener('click',e=>{const b=e.target.closest('.chip');if(!b)return;const i=who.indexOf(b.dataset.w);i<0?who.push(b.dataset.w):who.splice(i,1);renderCtx()});
$('startB').addEventListener('click',()=>{qi=0;showQuiz()});
function showQuiz(){$('intro').hidden=true;$('quiz').hidden=false;renderQ()}
function renderQ(){const q=Q[qi];
 $('dots').innerHTML=Q.map((_,i)=>`<i class="${ans[i]?'on':''} ${i===qi?'cur':''}"></i>`).join('');$('pn').textContent=`${qi+1} of 8`;
 $('qwrap').innerHTML=`<div class="qc"><span class="tag"><svg viewBox="0 0 24 24">${IC[q.ic]}</svg>${q.k}</span><h2>${q.q}</h2><p class="sub">How often does this feel true lately?</p><div class="faces">${SCALE.map((s,k)=>`<button class="fc" type="button" data-v="${k+1}" aria-pressed="${ans[qi]===k+1}">${face(k)}${s}</button>`).join('')}</div></div>`}
$('qwrap').addEventListener('click',e=>{const b=e.target.closest('.fc');if(!b)return;ans[qi]=+b.dataset.v;b.parentNode.querySelectorAll('.fc').forEach(x=>x.setAttribute('aria-pressed',x===b));
 setTimeout(()=>{if(qi<7){qi++;renderQ()}else{R={t:Date.now(),ans:[...ans],age,who:[...who]};savedT=null;renderResult();go('s2')}},320)});
$('qBack').addEventListener('click',()=>{if(qi>0){qi--;renderQ()}else{$('quiz').hidden=true;$('intro').hidden=false}});

/* ---------- result ---------- */
function renderResult(){const a=R.ans,s=score(a),L=lvlOf(s),C=2*Math.PI*62;
 $('rDate').textContent=new Date(R.t).toLocaleDateString('en-IN',{weekday:'long',day:'numeric',month:'long'});
 const prev=load().filter(h=>h.t<R.t&&h.t!==savedT)[0];let tr='';
 if(prev){const d=s-score(prev.ans);tr=`<span class="trend" style="color:${d>0?'var(--hi)':d<0?'var(--lo)':'var(--soft)'}">${d>0?'↑ '+d+' higher':d<0?'↓ '+(-d)+' lower':'Same as'}${d?' than':''} ${dshort(prev.t)} (${score(prev.ans)})</span>`}
 $('hero').style.setProperty('--tint',`linear-gradient(135deg,${L[2]},var(--card))`);
 $('hero').innerHTML=`<div class="ring"><svg viewBox="0 0 150 150"><circle cx="75" cy="75" r="62" fill="none" stroke="var(--lil)" stroke-width="14"/><circle cx="75" cy="75" r="62" fill="none" stroke="${L[1]}" stroke-width="14" stroke-linecap="round" stroke-dasharray="${C}" stroke-dashoffset="${C}" id="arc" style="transition:stroke-dashoffset 1s ease"/></svg><div class="n"><b>${s}</b><span>out of 100</span></div></div>
  <div><span class="lvl" style="--col:${L[1]}"><i></i>${L[0]} stress</span><h2>${L[3]}</h2><p>${L[4]}</p>${tr}</div>`;
 requestAnimationFrame(()=>requestAnimationFrame(()=>{const arc=$('arc');if(arc)arc.style.strokeDashoffset=C*(1-Math.max(s,2)/100)}));
 const order=Q.map((q,i)=>i).sort((x,y)=>a[y]-a[x]||x-y);
 $('map').innerHTML=order.map(i=>{const v=a[i],l=aLvl(v);return `<div class="mr" style="--col:${l[1]};--bg2:${l[2]}"><span class="ic"><svg viewBox="0 0 24 24">${IC[Q[i].ic]}</svg></span><b>${Q[i].k}</b><em>${l[0]}</em><div class="blk">${[1,2,3,4,5].map(n=>`<i class="${n<=v?'on':''}"></i>`).join('')}</div></div>`}).join('');
 const good=Q.filter((q,i)=>a[i]<=2);$('goodS').hidden=!good.length;
 $('good').innerHTML=good.map(q=>`<span>✓ ${GOOD[q.k]}</span>`).join('');
 const high=order.filter(i=>a[i]>=4),med=order.filter(i=>a[i]===3),pick=high.length?high:med.slice(0,2);
 $('fH').innerHTML='Small things to try this week <small>'+(high.length?`${high.length} high-pressure area${high.length>1?'s':''}`:med.length?`no high-pressure areas · ${Math.min(2,med.length)} to keep an eye on`:'')+'</small>';
 $('focus').innerHTML=pick.length?pick.map(i=>{const k=Q[i].k,t=TIP[k];let txt=t[1];if(k==='Patience'&&R.age)txt=AGETIP[R.age];if(k==='Work & home'&&R.who.includes('Single parent'))txt='List every task and drop or simplify one each week. Ask school or family for one regular hand-off.';
  return `<div class="fo"><small style="color:${aLvl(a[i])[1]}">${k.toUpperCase()} · ${aLvl(a[i])[0].toUpperCase()}</small><b>${t[0]}</b><p>${txt}</p></div>`}).join(''):'<div class="fo"><b>Nothing needs fixing right now</b><p>No area is under pressure. Keep doing what works, and check in again in two weeks.</p></div>';
 const heavy=s>=65||(a[4]>=4&&a[7]>=4);
 $('proT').innerHTML=heavy?'This sounds like a heavy load right now<span>A YuktiOne parenting expert can listen and help you plan small, doable changes.</span>':'Talk to a parenting expert<span>Get practical ideas that fit your child and your family.</span>';
 $('help').hidden=!heavy;
 $('bSave').disabled=!!savedT;$('bSave').lastChild.textContent=savedT?'Saved':'Save'}

/* ---------- history ---------- */
let ask=null,from='s1';
function renderHist(){const l=load();
 if(!l.length){$('hTop').innerHTML='';$('hl').innerHTML='<div class="empty">No check-ins yet.<br>Take your first one, it takes a minute.</div>';return}
 const sc=l.map(h=>score(h.ans)),last=sc[0],first=sc[sc.length-1];
 let top=`<div class="sum"><div class="st"><b>${l.length}</b><span>check-ins</span></div><div class="st"><b>${last}</b><span>latest score</span></div><div class="st"><b style="color:${last<first?'var(--lo)':last>first?'var(--hi)':'var(--mag)'}">${l.length>1?(last<first?'↓ '+(first-last):last>first?'↑ '+(last-first):'0'):'–'}</b><span>since first</span></div></div>`;
 if(l.length>1){const pts=[...l].reverse(),W=600,H=110,P=18,X=i=>P+i*(W-2*P)/Math.max(1,pts.length-1),Y=v=>H-P-(v/100)*(H-2*P);
  top+=`<div class="tl"><b>Your stress over time</b><svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" aria-hidden="true"><rect x="0" y="${Y(100)}" width="${W}" height="${Y(65)-Y(100)}" fill="var(--hi2)"/><rect x="0" y="${Y(65)}" width="${W}" height="${Y(35)-Y(65)}" fill="var(--md2)"/><rect x="0" y="${Y(35)}" width="${W}" height="${Y(0)-Y(35)}" fill="var(--lo2)"/><polyline fill="none" stroke="var(--mag)" stroke-width="3" stroke-linejoin="round" points="${pts.map((h,i)=>X(i)+','+Y(score(h.ans))).join(' ')}"/>${pts.map((h,i)=>`<circle cx="${X(i)}" cy="${Y(score(h.ans))}" r="5" fill="var(--card)" stroke="var(--mag)" stroke-width="3"/>`).join('')}</svg></div>`}
 const days=Math.floor((Date.now()-l[0].t)/864e5);top+=`<div class="nudge">${days>=14?'It has been '+days+' days. Time for a quick check-in?':'Check in again in about 2 weeks to see how things change.'}</div>`;
 $('hTop').innerHTML=top;
 $('hl').innerHTML=l.map(h=>{const s=score(h.ans),L=lvlOf(s),tp=Q.map((q,i)=>i).sort((x,y)=>h.ans[y]-h.ans[x]||x-y)[0];
  const act=ask==h.t?`<span class="ask">Delete this check-in?</span><button type="button" data-no>Keep</button><button type="button" class="yes" data-yes="${h.t}">Delete</button>`:`<button type="button" data-del="${h.t}">Delete</button><button type="button" class="op" data-open="${h.t}">Open →</button>`;
  return `<div class="hi"><div class="sc" style="background:${L[1]}">${s}</div><b>${L[0]} stress</b><span class="dt">${dshort(h.t)}</span><span class="m">Top pressure: ${Q[tp].k}${h.age?' · '+esc(h.age):''}</span><span></span><div class="act">${act}</div></div>`}).join('')}
$('hl').addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;const l=load();
 if(b.dataset.open){const h=l.find(x=>x.t==b.dataset.open);if(h){R=JSON.parse(JSON.stringify(h));ans=[...h.ans];age=h.age;who=[...(h.who||[])];savedT=h.t;renderResult();go('s2')}}
 if(b.dataset.del){ask=b.dataset.del;renderHist()}if(b.hasAttribute('data-no')){ask=null;renderHist()}
 if(b.dataset.yes){store(l.filter(x=>x.t!=b.dataset.yes));ask=null;renderHist();toast('Deleted')}});

/* ---------- actions + nav ---------- */
$('bSave').addEventListener('click',()=>{if(!R||savedT)return;const app=document.querySelector('.yk-psc');if(app.dataset.authenticated==='1'){const form=$('yk-psc-save-form');R.ans.forEach((value,index)=>{form.elements['q'+(index+1)].value=String(value)});form.action=app.dataset.saveUrl;form.requestSubmit();return}const l=load();l.unshift(R);l.sort((x,y)=>y.t-x.t);if(store(l.slice(0,100))){savedT=R.t;$('bSave').disabled=true;$('bSave').lastChild.textContent='Saved';toast('Saved')}else toast('Could not save on this device')});
$('bRetake').addEventListener('click',()=>{ans=[...R.ans];qi=0;go('s1');showQuiz()});
function fresh(){ans=Array(8).fill(0);qi=0;age=null;who=[];R=null;savedT=null;renderCtx();$('quiz').hidden=true;$('intro').hidden=false;go('s1')}
$('bNew').addEventListener('click',fresh);
function go(id){const now=document.querySelector('.screen.on').id;if(id==='s3'&&now!=='s3')from=now;['s1','s2','s3'].forEach(s=>$(s).classList.toggle('on',s===id));$('cta').hidden=id!=='s2';if(id==='s3'){ask=null;renderHist()}window.scrollTo({top:0,behavior:'smooth'})}
document.addEventListener('click',e=>{const b=e.target.closest('[data-go]');if(!b)return;const app=document.querySelector('.yk-psc');if(b.dataset.go==='s3'&&app.dataset.authenticated==='1'){window.location.assign(app.dataset.historyUrl);return}go(b.dataset.go)});
$('hBack').addEventListener('click',()=>go(from==='s2'&&R?'s2':'s1'));
renderCtx();
}

</script>
@endpush
