@push('head')
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@push('styles')
    <style>
        body main.yk-pfm.yk-pfm--retirement-planner {
            min-height: 0;
            padding: 0;
        }

        body main.yk-pfm.yk-pfm--retirement-planner + #tazen-public-footer {
            background: transparent !important;
        }

        body main.yk-pfm.yk-pfm--retirement-planner + #tazen-public-footer .tazen-footer__wave-art {
            display: none;
        }

        body main.yk-pfm.yk-pfm--retirement-planner + #tazen-public-footer .tazen-footer__main {
            padding-top: 16px;
        }

        #yk-retirement-planner {
            --rt-bg: #f4f5f7;
            --rt-card: #fff;
            --rt-ink: #1f2228;
            --rt-soft: #7b818c;
            --rt-line: #e3e5ea;
            --rt-sil: #c3c8d0;
            --rt-sil2: #e8eaee;
            --rt-sil3: #8f96a1;
            --rt-mag: #b0185e;
            background: var(--rt-bg);
            color-scheme: light;
            color: var(--rt-ink);
            font: 15px/1.5 "DM Sans", system-ui, sans-serif;
            width: 100%;
        }

        #yk-retirement-planner *,
        #yk-retirement-planner *::before,
        #yk-retirement-planner *::after {
            box-sizing: border-box;
            min-width: 0;
        }

        #yk-retirement-planner button {
            color: inherit;
            cursor: pointer;
            font: inherit;
        }

        #yk-retirement-planner :focus-visible {
            outline: 3px solid var(--rt-mag);
            outline-offset: 2px;
        }

        #yk-retirement-planner .num,
        #yk-retirement-planner h1 {
            font-family: Outfit, system-ui, sans-serif;
            letter-spacing: -.01em;
            line-height: 1.15;
            margin: 0;
        }

        #yk-retirement-planner .wrap {
            max-width: 724px;
            margin: 0 auto;
            padding: 10px 12px 10px;
        }

        #yk-retirement-planner .card {
            background: linear-gradient(160deg, var(--rt-card) 55%, var(--rt-sil2));
            border: 1px solid var(--rt-line);
            border-radius: 18px;
            box-shadow: 0 10px 30px rgba(40, 44, 52, .07);
            padding: 14px 18px 8px;
        }

        #yk-retirement-planner .slide {
            animation: yk-retirement-in .3s ease;
            display: none;
        }

        #yk-retirement-planner .slide.on {
            display: block;
        }

        @keyframes yk-retirement-in {
            from { opacity: 0; transform: translateY(6px); }
        }

        #yk-retirement-planner .hd {
            align-items: center;
            display: flex;
            gap: 10px;
            justify-content: space-between;
            margin-bottom: 6px;
        }

        #yk-retirement-planner .hd h1 { font-size: 19px; }

        #yk-retirement-planner .link {
            align-items: center;
            background: none;
            border: 0;
            color: var(--rt-mag);
            display: inline-flex;
            font-weight: 600;
            gap: 6px;
            min-height: 40px;
            padding: 0;
        }

        #yk-retirement-planner .link svg,
        #yk-retirement-planner .tb svg {
            fill: none;
            height: 17px;
            stroke: currentColor;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-width: 2;
            width: 17px;
        }

        #yk-retirement-planner .lead {
            color: var(--rt-soft);
            font-size: 14px;
            margin: 0 0 10px;
        }

        #yk-retirement-planner .tl { padding: 4px 0 2px; }
        #yk-retirement-planner .tlb {
            border-radius: 9px;
            display: flex;
            gap: 2px;
            height: 12px;
            overflow: hidden;
        }

        #yk-retirement-planner .tlb i {
            display: block;
            height: 100%;
            transition: width .3s;
        }

        #yk-retirement-planner #tlW { background: var(--rt-sil3); }
        #yk-retirement-planner #tlR { background: var(--rt-mag); }
        #yk-retirement-planner .tll {
            color: var(--rt-soft);
            display: flex;
            font-size: 12px;
            gap: 8px;
            justify-content: space-between;
            margin-top: 5px;
        }

        #yk-retirement-planner .tll b {
            color: var(--rt-ink);
            font-family: Outfit, sans-serif;
        }

        #yk-retirement-planner .panel {
            background: linear-gradient(160deg, var(--rt-sil2), #f5f6f8);
            border: 1px solid var(--rt-line);
            border-radius: 16px;
            margin-top: 10px;
            padding: 0 14px 2px;
        }

        #yk-retirement-planner .panel .tl { padding: 8px 0 2px; }
        #yk-retirement-planner .pt {
            align-items: center;
            border-bottom: 1px solid #d5d8de;
            display: flex;
            gap: 10px;
            padding: 9px 0 4px;
        }

        #yk-retirement-planner .pn {
            align-items: center;
            background: var(--rt-mag);
            border-radius: 50%;
            color: #fff;
            display: grid;
            flex: none;
            font: 700 13px Outfit, sans-serif;
            height: 24px;
            justify-items: center;
            width: 24px;
        }

        #yk-retirement-planner .pn.sm { background: var(--rt-sil3); }
        #yk-retirement-planner .pt b {
            display: block;
            font: 600 15px Outfit, sans-serif;
        }

        #yk-retirement-planner .pt small {
            color: var(--rt-soft);
            display: block;
            font-size: 12px;
        }

        #yk-retirement-planner .f {
            border-bottom: 1px solid #d9dce1;
            padding: 7px 0;
        }

        #yk-retirement-planner .f.last,
        #yk-retirement-planner .row3 .f { border: 0; }

        #yk-retirement-planner .fh {
            align-items: baseline;
            display: flex;
            gap: 8px;
            justify-content: space-between;
        }

        #yk-retirement-planner .fh label {
            font-size: 14px;
            font-weight: 600;
        }

        #yk-retirement-planner .v {
            font: 700 17px Outfit, sans-serif;
            white-space: nowrap;
        }

        #yk-retirement-planner .hint {
            color: var(--rt-soft);
            font-size: 12px;
        }

        #yk-retirement-planner input[type="range"] {
            appearance: none;
            background: transparent;
            cursor: pointer;
            height: 26px;
            margin: 2px 0 0;
            width: 100%;
            --p: 50%;
        }

        #yk-retirement-planner input[type="range"]::-webkit-slider-runnable-track {
            background: linear-gradient(90deg, var(--rt-mag) var(--p), var(--rt-card) var(--p));
            border-radius: 9px;
            height: 6px;
        }

        #yk-retirement-planner input[type="range"]::-moz-range-track {
            background: linear-gradient(90deg, var(--rt-mag) var(--p), var(--rt-card) var(--p));
            border-radius: 9px;
            height: 6px;
        }

        #yk-retirement-planner input[type="range"]::-webkit-slider-thumb {
            appearance: none;
            background: linear-gradient(145deg, #fff, #cfd3da);
            border: 1px solid #b9bec7;
            border-radius: 50%;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .18);
            height: 22px;
            margin-top: -8px;
            width: 22px;
        }

        #yk-retirement-planner input[type="range"]::-moz-range-thumb {
            background: linear-gradient(145deg, #fff, #cfd3da);
            border: 1px solid #b9bec7;
            border-radius: 50%;
            height: 20px;
            width: 20px;
        }

        #yk-retirement-planner .row3 {
            border-bottom: 1px solid #d9dce1;
            display: grid;
            gap: 16px;
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        #yk-retirement-planner .row3.nb { border: 0; }
        #yk-retirement-planner .two {
            background: transparent;
            display: grid;
            gap: 16px;
            grid-template-columns: 1fr 1fr;
        }

        #yk-retirement-planner .adv summary {
            border: 0;
            cursor: pointer;
            list-style: none;
        }

        #yk-retirement-planner .adv summary::-webkit-details-marker { display: none; }
        #yk-retirement-planner .adv[open] summary { border-bottom-color: #d5d8de; }
        #yk-retirement-planner .chg {
            color: var(--rt-mag);
            font-size: 13px;
            font-weight: 600;
            margin-left: auto;
        }

        #yk-retirement-planner .adv[open] .chg { visibility: hidden; }
        #yk-retirement-planner .live {
            align-items: center;
            background: var(--rt-card);
            border: 1.5px solid var(--rt-mag);
            border-radius: 16px;
            display: grid;
            gap: 14px;
            grid-template-columns: auto minmax(0, 1fr);
            margin-top: 10px;
            padding: 9px 14px;
        }

        #yk-retirement-planner .live span {
            color: var(--rt-soft);
            font-size: 13px;
            font-weight: 600;
        }

        #yk-retirement-planner .live > div > b {
            color: var(--rt-mag);
            display: block;
            font: 700 21px Outfit, sans-serif;
            white-space: nowrap;
        }

        #yk-retirement-planner .lbar {
            background: var(--rt-sil2);
            border-radius: 9px;
            display: flex;
            gap: 2px;
            height: 10px;
            overflow: hidden;
        }

        #yk-retirement-planner .lbar i {
            display: block;
            height: 100%;
            transition: width .3s;
        }

        #yk-retirement-planner .lk {
            color: var(--rt-soft);
            display: flex;
            flex-wrap: wrap;
            font-size: 12px;
            gap: 8px;
            justify-content: space-between;
            margin-top: 5px;
        }

        #yk-retirement-planner .lk b {
            color: var(--rt-ink);
            font-family: Outfit, sans-serif;
            white-space: nowrap;
        }

        #yk-retirement-planner .btn {
            background: var(--rt-mag);
            border: 0;
            border-radius: 999px;
            color: #fff;
            font-size: 15px;
            font-weight: 600;
            margin-top: 12px;
            min-height: 42px;
            width: 100%;
        }

        #yk-retirement-planner .sheet {
            background: var(--rt-sil2);
            border-radius: 14px;
            display: none;
            gap: 8px;
            margin-top: 8px;
            padding: 10px;
        }

        #yk-retirement-planner .sheet.on { display: flex; flex-wrap: wrap; }
        #yk-retirement-planner .sheet a,
        #yk-retirement-planner .sheet button {
            align-items: center;
            background: var(--rt-card);
            border: 0;
            border-radius: 999px;
            color: var(--rt-ink);
            display: flex;
            flex: 1;
            font-size: 14px;
            font-weight: 600;
            justify-content: center;
            min-height: 38px;
            padding: 0 12px;
            text-decoration: none;
            white-space: nowrap;
        }

        #yk-retirement-planner .big {
            color: var(--rt-mag);
            font-size: clamp(28px, 5vw, 36px);
            font-weight: 700;
            white-space: nowrap;
        }

        #yk-retirement-planner .hero2 {
            align-items: center;
            background: linear-gradient(135deg, #6e1039, #a3175a 65%, #c2457f);
            border-radius: 18px;
            color: #fff;
            display: grid;
            gap: 18px;
            grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
            margin-top: 4px;
            padding: 18px 20px;
        }

        #yk-retirement-planner .hero2 span {
            color: rgba(255, 255, 255, .8);
            display: block;
            font-size: 13px;
            font-weight: 400;
        }

        #yk-retirement-planner .hero2 b {
            display: block;
            font: 500 19px Outfit, sans-serif;
            letter-spacing: -.01em;
            white-space: nowrap;
        }

        #yk-retirement-planner .hero2 > div > b {
            font-size: clamp(30px, 5vw, 38px);
            margin: 2px 0;
        }

        #yk-retirement-planner .hero2 small {
            color: rgba(255, 255, 255, .8);
            display: block;
            font-size: 13px;
        }

        #yk-retirement-planner .hs {
            border-left: 1px solid rgba(255, 255, 255, .25);
            display: grid;
            gap: 10px;
            padding-left: 18px;
        }

        #yk-retirement-planner .box {
            background: var(--rt-card);
            border: 1px solid var(--rt-line);
            border-radius: 16px;
            margin-top: 12px;
            padding: 10px 12px;
        }

        #yk-retirement-planner .box h2 {
            color: var(--rt-soft);
            font: 600 14px "DM Sans", sans-serif;
            margin: 0 0 6px;
        }

        #yk-retirement-planner .rdg {
            align-items: center;
            display: grid;
            gap: 16px;
            grid-template-columns: 96px minmax(0, 1fr);
        }

        #yk-retirement-planner .rdg svg,
        #yk-retirement-planner .ring svg {
            height: 96px;
            width: 96px;
        }

        #yk-retirement-planner .rdg .c1 {
            fill: var(--rt-ink);
            font: 600 20px Outfit, sans-serif;
        }

        #yk-retirement-planner .rdg .c2 {
            fill: var(--rt-soft);
            font: 11px "DM Sans", sans-serif;
        }

        #yk-retirement-planner .rbar {
            background: var(--rt-sil2);
            border-radius: 9px;
            height: 14px;
            overflow: hidden;
        }

        #yk-retirement-planner .rbar i {
            background: var(--rt-mag);
            border-radius: 9px;
            display: block;
            height: 100%;
            transition: width .6s;
        }

        #yk-retirement-planner .rk {
            color: var(--rt-soft);
            display: flex;
            flex-wrap: wrap;
            font-size: 13px;
            gap: 10px;
            justify-content: space-between;
            margin-top: 6px;
        }

        #yk-retirement-planner .rk b {
            color: var(--rt-ink);
            font-family: Outfit, sans-serif;
            white-space: nowrap;
        }

        #yk-retirement-planner .rk i {
            background: var(--rt-sil2);
            border-radius: 3px;
            display: inline-block;
            height: 10px;
            margin-right: 5px;
            width: 10px;
        }

        #yk-retirement-planner .rk i.m { background: var(--rt-mag); }
        #yk-retirement-planner .wait {
            color: var(--rt-mag);
            font-size: 13px;
            font-weight: 600;
            margin: 8px 0 0;
        }

        #yk-retirement-planner .pro {
            align-items: center;
            background: linear-gradient(135deg, var(--rt-sil2), var(--rt-card));
            border: 1px solid var(--rt-line);
            border-radius: 16px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: space-between;
            margin-top: 12px;
            padding: 10px 14px;
        }

        #yk-retirement-planner .pro p { font-weight: 600; margin: 0; }
        #yk-retirement-planner .pro p span {
            color: var(--rt-soft);
            display: block;
            font-size: 13px;
            font-weight: 400;
        }

        #yk-retirement-planner .pro a {
            align-items: center;
            background: var(--rt-mag);
            border-radius: 999px;
            color: #fff;
            display: inline-flex;
            font-weight: 600;
            min-height: 40px;
            padding: 0 16px;
            text-decoration: none;
            white-space: nowrap;
        }

        #yk-retirement-planner .note {
            color: var(--rt-soft);
            font-size: 12px;
            margin: 8px 0 0;
            text-align: center;
        }

        #yk-retirement-planner .cta {
            backdrop-filter: blur(8px);
            background: rgba(255, 255, 255, .92);
            border: 1px solid var(--rt-line);
            border-radius: 18px;
            bottom: 8px;
            box-shadow: 0 8px 24px rgba(40, 44, 52, .12);
            display: grid;
            gap: 8px;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            margin-top: 12px;
            padding: 6px;
            position: sticky;
            z-index: 3;
        }

        #yk-retirement-planner .tb {
            align-items: center;
            background: var(--rt-card);
            border: 1px solid var(--rt-line);
            border-radius: 12px;
            display: flex;
            font-size: 13px;
            font-weight: 600;
            gap: 6px;
            justify-content: center;
            min-height: 40px;
            white-space: nowrap;
        }

        #yk-retirement-planner .tb:hover { border-color: var(--rt-mag); color: var(--rt-mag); }
        #yk-retirement-planner .tb.pri { background: var(--rt-mag); border-color: var(--rt-mag); color: #fff; }
        #yk-retirement-planner .sum {
            align-items: end;
            background: linear-gradient(135deg, var(--rt-sil2), var(--rt-card));
            border: 1px solid var(--rt-line);
            border-radius: 16px;
            display: grid;
            gap: 6px 18px;
            grid-template-columns: auto minmax(0, 1fr);
            margin-bottom: 10px;
            padding: 12px 14px;
        }

        #yk-retirement-planner .sum .k { color: var(--rt-soft); font-size: 13px; font-weight: 600; }
        #yk-retirement-planner .sum .n { font: 700 22px Outfit, sans-serif; white-space: nowrap; }
        #yk-retirement-planner .sum .n.m { color: var(--rt-mag); text-align: right; }
        #yk-retirement-planner .hl { display: grid; gap: 8px; }
        #yk-retirement-planner .hi {
            align-items: center;
            background: var(--rt-card);
            border: 1px solid var(--rt-line);
            border-radius: 16px;
            display: grid;
            gap: 4px 12px;
            grid-template-columns: 38px minmax(0, 1fr) auto;
            padding: 10px 12px;
        }

        #yk-retirement-planner .hi .ic {
            align-items: center;
            border-radius: 12px;
            color: #fff;
            display: grid;
            font: 700 13px Outfit, sans-serif;
            grid-row: span 2;
            height: 38px;
            justify-items: center;
            width: 38px;
        }

        #yk-retirement-planner .hi b { font: 600 15px Outfit, sans-serif; }
        #yk-retirement-planner .hi .amt {
            color: var(--rt-mag);
            font: 700 17px Outfit, sans-serif;
            text-align: right;
            white-space: nowrap;
        }

        #yk-retirement-planner .hi .amt small { color: var(--rt-soft); font-size: 12px; font-weight: 600; }
        #yk-retirement-planner .hi .meta {
            color: var(--rt-soft);
            font-size: 13px;
            grid-column: 2 / -1;
        }

        #yk-retirement-planner .hi .act {
            align-items: center;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            grid-column: 2 / -1;
            justify-content: flex-end;
            margin-top: 4px;
        }

        #yk-retirement-planner .hi .act button {
            align-items: center;
            background: var(--rt-card);
            border: 1px solid var(--rt-line);
            border-radius: 12px;
            display: inline-flex;
            font-size: 13px;
            font-weight: 600;
            gap: 6px;
            min-height: 34px;
            padding: 0 12px;
        }

        #yk-retirement-planner .hi .act svg {
            fill: none;
            height: 15px;
            stroke: currentColor;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-width: 2;
            width: 15px;
        }

        #yk-retirement-planner .hi .act .op { border-color: var(--rt-mag); color: var(--rt-mag); }
        #yk-retirement-planner .hi .act .del { color: var(--rt-soft); }
        #yk-retirement-planner .hi .act .yes { background: #c0392b; border-color: #c0392b; color: #fff; }
        #yk-retirement-planner .hi .act .ask { font-size: 13px; font-weight: 600; margin-right: auto; }
        #yk-retirement-planner .empty { color: var(--rt-soft); padding: 30px 10px; text-align: center; }
        #yk-retirement-planner .newb {
            background: transparent;
            border: 1px dashed var(--rt-sil);
            border-radius: 14px;
            color: var(--rt-mag);
            font-weight: 600;
            margin-top: 10px;
            min-height: 40px;
            width: 100%;
        }

        @media (prefers-reduced-motion: reduce) {
            #yk-retirement-planner *,
            #yk-retirement-planner *::before,
            #yk-retirement-planner *::after {
                animation: none !important;
                transition: none !important;
            }
        }

        @media (max-width: 640px) {
            #yk-retirement-planner .row3 { grid-template-columns: 1fr; gap: 0; }
            #yk-retirement-planner .row3 .f { border-bottom: 1px solid #d9dce1; }
        }

        @media (max-width: 560px) {
            #yk-retirement-planner .two { grid-template-columns: 1fr; gap: 0; }
            #yk-retirement-planner .live { grid-template-columns: 1fr; gap: 6px; }
        }

        @media (max-width: 520px) {
            #yk-retirement-planner .hero2 { grid-template-columns: 1fr; }
            #yk-retirement-planner .hs {
                border-left: 0;
                border-top: 1px solid rgba(255, 255, 255, .25);
                grid-template-columns: 1fr 1fr;
                padding: 10px 0 0;
            }

            #yk-retirement-planner .rdg { grid-template-columns: 80px minmax(0, 1fr); gap: 12px; }
            #yk-retirement-planner .rdg svg { height: 80px; width: 80px; }
            #yk-retirement-planner .cta { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @media (max-width: 480px) {
            #yk-retirement-planner .hi .amt { grid-column: 2; text-align: left; }
        }
    </style>
@endpush

<div id="yk-retirement-planner" data-authenticated="{{ auth('user')->check() ? '1' : '0' }}" data-save-url="{{ route($tool['route'].'.save-result') }}" data-history-url="{{ route($tool['route'].'.history') }}">
    <form id="yk-retirement-save-form" action="{{ route($tool['route'].'.save-result') }}" method="post" hidden>
        @csrf
        <input type="hidden" name="current_age">
        <input type="hidden" name="retirement_age">
        <input type="hidden" name="life_expectancy">
        <input type="hidden" name="current_monthly_expenses">
        <input type="hidden" name="current_assets">
        <input type="hidden" name="planned_monthly_investment">
        <input type="hidden" name="inflation_percent">
        <input type="hidden" name="pre_retirement_return_percent">
        <input type="hidden" name="post_retirement_return_percent">
    </form>
    <div class="wrap">
        <div class="card">
            <section class="slide on" id="s1">
                <div class="hd">
                    <a class="link" href="{{ $toolsCatalogBackUrl ?? \App\Support\Tools\ToolsCatalogReturn::backHref(request()) }}">← Back</a>
                    <h1>Retirement planner</h1>
                    <button class="link" type="button" data-hist aria-label="View saved plans">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>History
                    </button>
                </div>
                <p class="lead">Answer four quick questions to see how much to invest each month for retirement.</p>

                <div class="panel">
                    <div class="pt"><span class="pn">1</span><div><b>When</b><small>Your age today and when you want to stop working</small></div></div>
                    <div class="two">
                        <div class="f last"><div class="fh"><label for="age">Age today</label><span class="v" id="ageV"></span></div><input type="range" id="age" min="18" max="65" aria-label="Age today"></div>
                        <div class="f last"><div class="fh"><label for="ret">Retire at</label><span class="v" id="retV"></span></div><input type="range" id="ret" min="40" max="75" aria-label="Retirement age"></div>
                    </div>
                    <div class="tl"><div class="tlb"><i id="tlW"></i><i id="tlR"></i></div><div class="tll"><span>Now <b id="tA"></b></span><span>Retire <b id="tR"></b></span><span>Money lasts till <b id="tL"></b></span></div></div>
                </div>

                <div class="panel">
                    <div class="pt"><span class="pn">2</span><div><b>Money</b><small>What you spend and what you've already saved</small></div></div>
                    <div class="two">
                        <div class="f last"><div class="fh"><label for="exp">Spend per month</label><span class="v" id="expV"></span></div><div class="hint">Household spending today</div><input type="range" id="exp" min="0" max="1000" aria-label="Monthly household spending"></div>
                        <div class="f last"><div class="fh"><label for="sav">Saved so far</label><span class="v" id="savV"></span></div><div class="hint">PF, PPF, NPS, mutual funds</div><input type="range" id="sav" min="0" max="1000" aria-label="Retirement savings so far"></div>
                    </div>
                </div>

                <details class="panel adv">
                    <summary class="pt"><span class="pn sm">+</span><div><b>More options</b><small id="asm"></small></div><span class="chg">Change</span></summary>
                    <div class="two">
                        <div class="f"><div class="fh"><label for="le">Money should last till</label><span class="v" id="leV"></span></div><input type="range" id="le" min="60" max="100"></div>
                        <div class="f"><div class="fh"><label for="sip0">SIP already running</label><span class="v" id="sip0V"></span></div><input type="range" id="sip0" min="0" max="1000"></div>
                    </div>
                    <div class="row3 nb">
                        <div class="f"><div class="fh"><label for="inf">Price rise</label><span class="v" id="infV"></span></div><input type="range" id="inf" min="2" max="12" step="0.5"></div>
                        <div class="f"><div class="fh"><label for="pre">Return till retiring</label><span class="v" id="preV"></span></div><input type="range" id="pre" min="4" max="16" step="0.5"></div>
                        <div class="f"><div class="fh"><label for="post">Return after</label><span class="v" id="postV"></span></div><input type="range" id="post" min="3" max="12" step="0.5"></div>
                    </div>
                </details>

                <div class="live">
                    <div><span>Invest monthly</span><b id="liveS"></b></div>
                    <div><div class="lbar"><i id="lbA" style="background:var(--rt-mag)"></i></div><div class="lk"><span>Fund needed at <b id="lkR"></b>: <b id="lkF"></b></span><span>Ready today <b id="lkP"></b></span></div></div>
                </div>
                <button class="btn" type="button" id="see">See my plan</button>
            </section>

            <section class="slide" id="s2" aria-live="polite">
                <div class="hd">
                    <h1>Your retirement plan</h1>
                    <button class="link" type="button" id="share">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 10.5l6.8-4M8.6 13.5l6.8 4"/></svg>Share
                    </button>
                </div>
                <div class="sheet" id="sheet"><button type="button" id="copy">Copy text</button><a id="wa" target="_blank" rel="noopener">WhatsApp</a><a id="mail" target="_blank" rel="noopener">Email</a></div>
                <div class="hero2">
                    <div><span>Invest every month</span><b class="num" id="big"></b><small id="k2s"></small></div>
                    <div class="hs"><div><span id="k1l">Fund needed at 60</span><b id="k1"></b></div><div><span>Monthly spend then</span><b id="k1s"></b></div></div>
                </div>
                <div class="box rd">
                    <h2>Retirement readiness</h2>
                    <div class="rdg"><svg viewBox="0 0 120 120" id="ring" role="img" aria-label="Retirement readiness"></svg>
                        <div><div class="rbar"><i id="rb"></i></div><div class="rk"><span><i class="m"></i>On track for <b id="rk1"></b></span><span><i></i>Still to build <b id="rk2"></b></span></div><p class="wait" id="wait"></p></div>
                    </div>
                </div>
                <div class="pro"><p>Plan a retirement you look forward to<span>Book a session with our AMFI-registered mutual fund distributor.</span></p><a href="https://yuktione.in/" target="_blank" rel="noopener">Book a session</a></div>
                <p class="note">Estimate only, not financial advice. Returns are not guaranteed.</p>
                <div class="cta">
                    <button class="tb pri" type="button" id="save"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/></svg>Save</button>
                    <button class="tb" type="button" id="edit2"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>Edit</button>
                    <button class="tb" type="button" data-hist><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>View history</button>
                    <button class="tb" type="button" id="new"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>New</button>
                </div>
            </section>

            <section class="slide" id="s3">
                <div class="hd"><button class="link" type="button" id="hback">&larr; Back</button><h1>Saved plans</h1></div>
                <div id="sum"></div>
                <div class="hl" id="hl"></div>
                <button class="newb" type="button" id="new2">+ Plan again</button>
                <p class="note">Saved on this device.</p>
            </section>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        (() => {
            const root = document.getElementById('yk-retirement-planner');
            if (!root) return;
            const $ = id => root.querySelector(`#${id}`);
            const el = { age: $('age'), ret: $('ret'), le: $('le'), exp: $('exp'), sav: $('sav'), sip0: $('sip0'), inf: $('inf'), pre: $('pre'), post: $('post') };
            const year = new Date().getFullYear();
            const key = 'yk_ret_history';
            const defaults = { age: 35, ret: 60, le: 85, exp: 50000, sav: 500000, sip0: 0, inf: 6, pre: 10, post: 6 };
            let plan = null;
            let shown = 0;
            let animation = 0;
            let deleteRequest = null;

            const nice = value => {
                const step = value < 1e5 ? 1000 : value < 1e6 ? 10000 : value < 1e7 ? 50000 : value < 5e7 ? 100000 : 500000;
                return Math.round(value / step) * step;
            };
            const logPos = (value, low, high) => Math.round((Math.log10(Math.max(value, 10 ** low)) - low) / (high - low) * 1000);
            const scales = { sav: [4, 8], sip0: [3, 5.7] };
            const expOf = position => nice(10 ** (3.7 + position / 1000 * 2.3));
            const amountOf = (position, type) => position <= 0 ? 0 : nice(10 ** (scales[type][0] + position / 1000 * (scales[type][1] - scales[type][0])));
            const amountPosition = (value, type) => value <= 0 ? 0 : Math.max(1, logPos(value, scales[type][0], scales[type][1]));
            const inr = value => '₹' + Math.round(value).toLocaleString('en-IN');
            const shortInr = value => {
                value = Math.round(value);
                if (value >= 1e7) return '₹' + (+(value / 1e7).toFixed(2)) + ' Cr';
                if (value >= 1e5) return '₹' + (+(value / 1e5).toFixed(1)) + 'L';
                if (value >= 1e3) return '₹' + (+(value / 1e3).toFixed(1)) + 'K';
                return '₹' + value;
            };
            const escapeHtml = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
            const paint = range => range.style.setProperty('--p', ((range.value - range.min) / (range.max - range.min) * 100) + '%');
            const values = () => ({
                a: +el.age.value,
                R: +el.ret.value,
                L: +el.le.value,
                E: expOf(+el.exp.value),
                S: amountOf(+el.sav.value, 'sav'),
                P: amountOf(+el.sip0.value, 'sip0'),
                i: +el.inf.value,
                pre: +el.pre.value,
                post: +el.post.value
            });
            const futureSip = (payment, rate, months) => payment && months > 0 ? (rate ? payment * ((1 + rate) ** months - 1) / rate : payment * months) : 0;

            function calculate(input, lateBy) {
                const years = input.R - input.a;
                const monthlySpend = input.E * (1 + input.i / 100) ** years;
                const postRate = input.post / 1200;
                const retirementMonths = (input.L - input.R) * 12;
                const corpus = postRate ? monthlySpend * (1 - (1 + postRate) ** -retirementMonths) / postRate : monthlySpend * retirementMonths;
                const savedAtRetirement = input.S * (1 + input.pre / 100) ** years;
                const monthlyRate = input.pre / 1200;
                const gap = Math.max(0, corpus - savedAtRetirement);
                const investmentMonths = (years - (lateBy || 0)) * 12;
                const sip = gap <= 0 ? 0 : investmentMonths < 1 ? gap : gap * monthlyRate / ((1 + monthlyRate) ** investmentMonths - 1);
                const projectedFunds = savedAtRetirement + futureSip(input.P, monthlyRate, years * 12);
                return {
                    ...input,
                    years,
                    monthlySpend,
                    corpus,
                    savedAtRetirement,
                    gap,
                    sip,
                    ready: Math.min(1, projectedFunds / corpus),
                    projectedFunds
                };
            }

            function toast(message, title = 'Success', type = 'success') {
                const notify = window.YuktioneToast?.[type];
                if (typeof notify !== 'function') {
                    console.error('YuktioneToast is unavailable; retirement planner feedback could not be shown.');
                    return;
                }
                notify(message, { title });
            }

            function setAll(data) {
                el.age.value = data.age;
                el.ret.value = data.ret;
                el.le.value = data.le;
                el.exp.value = logPos(data.exp, 3.7, 6);
                el.sav.value = amountPosition(data.sav, 'sav');
                el.sip0.value = amountPosition(data.sip0, 'sip0');
                el.inf.value = data.inf;
                el.pre.value = data.pre;
                el.post.value = data.post;
                refresh();
            }

            function fix(source) {
                let age = +el.age.value;
                let retire = +el.ret.value;
                let last = +el.le.value;
                if (retire <= age) {
                    if (source === 'ret') {
                        age = Math.max(18, retire - 1);
                        el.age.value = age;
                    } else {
                        retire = Math.min(75, age + 1);
                        el.ret.value = retire;
                    }
                }
                if (last <= retire) {
                    if (source === 'le') {
                        retire = Math.max(age + 1, Math.min(retire, last - 1));
                        el.ret.value = retire;
                        if (last <= retire) {
                            last = Math.min(100, retire + 1);
                            el.le.value = last;
                        }
                    } else {
                        last = Math.min(100, retire + 1);
                        el.le.value = last;
                    }
                }
            }

            function refresh() {
                Object.values(el).forEach(paint);
                const input = values();
                const result = calculate(input);
                const span = input.L - input.a;
                $('ageV').textContent = input.a;
                $('retV').textContent = input.R;
                $('leV').textContent = input.L;
                $('tA').textContent = input.a;
                $('tR').textContent = input.R + ' (' + (year + input.R - input.a) + ')';
                $('tL').textContent = input.L;
                $('tlW').style.width = (input.R - input.a) / span * 100 + '%';
                $('tlR').style.width = (input.L - input.R) / span * 100 + '%';
                $('expV').textContent = shortInr(input.E);
                $('savV').textContent = input.S ? shortInr(input.S) : '₹0';
                $('sip0V').textContent = input.P ? shortInr(input.P) : 'None';
                $('asm').textContent = `Money lasts till ${input.L} · ${input.P ? shortInr(input.P) + ' SIP running' : 'no SIP yet'} · ${input.i}% price rise · ${input.pre}% return`;
                $('infV').textContent = input.i + '%';
                $('preV').textContent = input.pre + '%';
                $('postV').textContent = input.post + '%';
                $('liveS').textContent = result.gap <= 0 ? 'Covered' : inr(result.sip) + ' /mo';
                $('lkR').textContent = input.R;
                $('lkF').textContent = shortInr(result.corpus);
                $('lkP').textContent = Math.round(result.ready * 100) + '%';
                $('lbA').style.width = Math.max(1, result.ready * 100) + '%';
            }

            function show(number) {
                ['s1', 's2', 's3'].forEach((id, index) => $(id).classList.toggle('on', index + 1 === number));
                $('sheet').classList.remove('on');
                if (number === 2) {
                    shown = 0;
                    renderResult();
                }
                if (number === 3) renderHistory();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            function countTo(value) {
                cancelAnimationFrame(animation);
                const from = shown;
                const start = performance.now();
                const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
                const frame = timestamp => {
                    const progress = reduceMotion ? 1 : Math.min(1, (timestamp - start) / 600);
                    shown = from + (value - from) * (1 - (1 - progress) ** 3);
                    $('big').textContent = inr(shown);
                    if (progress < 1) animation = requestAnimationFrame(frame);
                };
                animation = requestAnimationFrame(frame);
            }

            function renderReadiness(result) {
                const circumference = 2 * Math.PI * 48;
                const length = result.ready * circumference;
                $('ring').innerHTML = `<circle cx="60" cy="60" r="48" fill="none" stroke="var(--rt-sil2)" stroke-width="14"/>${length > .5 ? `<circle cx="60" cy="60" r="48" fill="none" stroke="var(--rt-mag)" stroke-width="14" stroke-dasharray="${length} ${circumference}" transform="rotate(-90 60 60)" stroke-linecap="round"/>` : ''}<text class="c1" x="60" y="64" text-anchor="middle">${Math.round(result.ready * 100)}%</text><text class="c2" x="60" y="80" text-anchor="middle">ready</text>`;
                $('rb').style.width = Math.max(1, result.ready * 100) + '%';
                $('rk1').textContent = shortInr(Math.min(result.projectedFunds, result.corpus));
                $('rk2').textContent = shortInr(Math.max(0, result.corpus - result.projectedFunds));
                const laterSip = result.years > 5 && result.gap > 0 ? calculate(result, 5).sip : null;
                $('wait').textContent = laterSip ? `Start 5 years later and you'd need ${inr(laterSip)} a month` : '';
            }

            function shareText() {
                return `My retirement plan: retire at ${plan.R}, fund needed ${shortInr(plan.corpus)}. Monthly SIP: ${inr(plan.sip)} for ${plan.years} years at ${plan.pre}% return, ${plan.i}% price rise. Planned with YuktiOne Retirement Planner.`;
            }

            function renderResult() {
                plan = calculate(values());
                $('k1l').textContent = 'Fund needed at ' + plan.R;
                $('k1').textContent = shortInr(plan.corpus);
                $('k1s').textContent = shortInr(plan.monthlySpend) + '/month';
                $('k2s').textContent = plan.gap <= 0 ? 'Your savings already cover it' : `for ${plan.years} years, at ${plan.pre}% a year`;
                countTo(plan.sip);
                renderReadiness(plan);
                const text = encodeURIComponent(shareText());
                $('wa').href = 'https://wa.me/?text=' + text;
                $('mail').href = 'mailto:?subject=' + encodeURIComponent('My retirement plan') + '&body=' + text;
            }

            function loadHistory() {
                try {
                    const saved = JSON.parse(localStorage.getItem(key) || '[]');
                    if (!Array.isArray(saved)) return [];
                    return saved.filter(item => item && Number.isFinite(Number(item.t)) &&
                        ['age', 'ret', 'le', 'exp', 'sav', 'sip0', 'inf', 'pre', 'post', 'sip', 'corpus'].every(field => Number.isFinite(Number(item[field]))));
                } catch (error) {
                    return [];
                }
            }

            function storeHistory(items) {
                try {
                    localStorage.setItem(key, JSON.stringify(items));
                    return true;
                } catch (error) {
                    return false;
                }
            }

            const palette = ['#b0185e', '#8f96a1', '#d9709d', '#5b6270', '#e7a83a', '#b9bec7', '#7a1240'];
            const openIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
            const binIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>';

            function renderHistory() {
                const items = loadHistory();
                if (!items.length) {
                    $('sum').innerHTML = '';
                    $('hl').innerHTML = '<div class="empty">No saved plans yet.<br>Make a plan and tap Save.</div>';
                    return;
                }
                $('sum').innerHTML = `<div class="sum"><div><div class="k">Saved plans</div><div class="n">${items.length}</div></div><div><div class="k" style="text-align:right">Latest monthly SIP</div><div class="n m">${inr(items[0].sip)}</div></div></div>`;
                $('hl').innerHTML = items.map((item, index) => {
                    const savedDate = new Date(Number(item.t)).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
                    const retire = escapeHtml(item.ret);
                    const actions = String(deleteRequest) === String(item.t)
                        ? `<span class="ask">Delete this plan?</span><button type="button" data-no>Keep</button><button type="button" class="yes" data-yes="${escapeHtml(item.t)}">Delete</button>`
                        : `<button type="button" class="del" data-del="${escapeHtml(item.t)}">${binIcon}Delete</button><button type="button" class="op" data-open="${escapeHtml(item.t)}">Open${openIcon}</button>`;
                    return `<div class="hi"><div class="ic" style="background:${palette[index % palette.length]}">${retire}</div><b>Retire at ${retire} · ${escapeHtml(shortInr(item.corpus))}</b><div class="amt">${escapeHtml(inr(item.sip))}<small> /mo</small></div><div class="meta">Age ${escapeHtml(item.age)} · spends ${escapeHtml(shortInr(item.exp))}/mo · saved ${escapeHtml(shortInr(item.sav))} · ${escapeHtml(item.pre)}% return · ${escapeHtml(savedDate)}</div><div class="act">${actions}</div></div>`;
                }).join('');
            }

            $('save').addEventListener('click', () => {
                if (root.dataset.authenticated === '1') {
                    const form = $('yk-retirement-save-form');
                    const input = values();
                    const fields = {
                        current_age: input.a,
                        retirement_age: input.R,
                        life_expectancy: input.L,
                        current_monthly_expenses: input.E,
                        current_assets: input.S,
                        planned_monthly_investment: input.P,
                        inflation_percent: input.i,
                        pre_retirement_return_percent: input.pre,
                        post_retirement_return_percent: input.post
                    };
                    Object.entries(fields).forEach(([name, value]) => {
                        form.elements[name].value = String(value);
                    });
                    form.action = root.dataset.saveUrl;
                    form.requestSubmit();
                    return;
                }

                const input = values();
                const history = loadHistory();
                const alreadySaved = history.some(item =>
                    item.age === input.a &&
                    item.ret === input.R &&
                    item.le === input.L &&
                    item.exp === input.E &&
                    item.sav === input.S &&
                    item.sip0 === input.P &&
                    item.inf === input.i &&
                    item.pre === input.pre &&
                    item.post === input.post
                );
                if (alreadySaved) {
                    toast('This retirement plan is already saved on this device.', 'Already saved');
                    return;
                }
                history.unshift({ t: Date.now(), age: input.a, ret: input.R, le: input.L, exp: input.E, sav: input.S, sip0: input.P, inf: input.i, pre: input.pre, post: input.post, sip: plan.sip, corpus: plan.corpus });
                if (!storeHistory(history.slice(0, 50))) {
                    toast('Could not save your retirement plan on this device. Please try again.', 'Save failed', 'error');
                    return;
                }
                toast('Your retirement plan has been saved on this device.', 'Plan saved');
            });
            $('share').addEventListener('click', () => $('sheet').classList.toggle('on'));
            $('copy').addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(shareText());
                    toast('The plan details have been copied to your clipboard.', 'Copied');
                } catch (error) {
                    toast('Clipboard access is unavailable. Please copy the plan details manually.', 'Could not copy', 'error');
                }
            });
            $('hl').addEventListener('click', event => {
                const button = event.target.closest('button');
                if (!button) return;
                const items = loadHistory();
                if (button.dataset.open) {
                    const selected = items.find(item => String(item.t) === button.dataset.open);
                    if (selected) {
                        setAll(selected);
                        show(2);
                    }
                } else if (button.dataset.del) {
                    deleteRequest = button.dataset.del;
                    renderHistory();
                } else if (button.hasAttribute('data-no')) {
                    deleteRequest = null;
                    renderHistory();
                } else if (button.dataset.yes) {
                    const updated = items.filter(item => String(item.t) !== button.dataset.yes);
                    if (!storeHistory(updated)) {
                        toast('Could not update your saved plans on this device. Please try again.', 'Update failed', 'error');
                        return;
                    }
                    deleteRequest = null;
                    renderHistory();
                    toast('The saved retirement plan has been deleted.', 'Plan deleted');
                }
            });
            root.addEventListener('click', event => {
                if (event.target.closest('[data-hist]')) {
                    if (root.dataset.authenticated === '1') {
                        window.location.assign(root.dataset.historyUrl);
                    } else {
                        show(3);
                    }
                }
            });
            $('see').addEventListener('click', () => show(2));
            $('edit2').addEventListener('click', () => show(1));
            $('new').addEventListener('click', () => { setAll(defaults); show(1); });
            $('new2').addEventListener('click', () => { setAll(defaults); show(1); });
            $('hback').addEventListener('click', () => show(plan ? 2 : 1));
            Object.entries(el).forEach(([name, range]) => range.addEventListener('input', () => { fix(name); refresh(); }));
            setAll(defaults);
        })();
    </script>
@endpush
