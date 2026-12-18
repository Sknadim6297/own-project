(() => {
  const root = document.getElementById('ykCalApp');
  if (!root) return;

  const $ = (id) => document.getElementById(id);
  const parseJson = (raw, fallback) => {
    try {
      return raw ? JSON.parse(raw) : fallback;
    } catch (e) {
      return fallback;
    }
  };
  const calcCfg = parseJson(root.dataset.calc, {});
  const serverProfile = parseJson(root.dataset.profile, null);
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  const cfg = {
    authenticated: root.dataset.authenticated === '1',
    catalogueCount: Number(root.dataset.catalogueCount || 0),
    cataloguePreview: root.dataset.cataloguePreview === '1',
    loginUrl: root.dataset.loginUrl || '/login?role=customer',
    nutritionistUrl: root.dataset.nutritionistUrl || '/',
    goalsUpdateUrl: root.dataset.goalsUpdateUrl || '/tools/nutrition/goals',
    profilePendingUrl: root.dataset.profilePendingUrl || '/tools/nutrition/profile/pending',
    dashboardUrl: root.dataset.dashboardUrl || '/tools/nutrition',
    apiSearch: root.dataset.apiSearchUrl || '/tools/nutrition/api/search',
    apiIdeas: root.dataset.apiIdeasUrl || '/tools/nutrition/api/ideas',
    apiFrequent: root.dataset.apiFrequentUrl || '/tools/nutrition/api/frequent',
    apiBrands: root.dataset.apiBrandsUrl || '/tools/nutrition/api/brands',
    apiFood: root.dataset.apiFoodUrl || '/tools/nutrition/api/foods',
    apiPortion: root.dataset.apiPortionUrl || '/tools/nutrition/api/portion',
    apiPacks: root.dataset.apiPacksUrl || '/tools/nutrition/api/packs',
    apiAddFood: root.dataset.apiAddFoodUrl || '/tools/nutrition/api/add-food',
    apiDay: root.dataset.apiDayUrl || '/tools/nutrition/api/day',
    apiHistory: root.dataset.apiHistoryUrl || '/tools/nutrition/api/history',
    apiSaveDay: root.dataset.apiSaveDayUrl || '/tools/nutrition/api/save-day',
    apiClearDay: root.dataset.apiClearDayUrl || '/tools/nutrition/api/clear-day',
    apiDeleteDay: root.dataset.apiDeleteDayUrl || '/tools/nutrition/api/delete-day',
    trackingToday: root.dataset.trackingToday || '',
  };
  const MEAL_API = { b: 'breakfast', l: 'lunch', s: 'snacks', d: 'dinner' };
  const MEAL_UI = { breakfast: 'b', lunch: 'l', snacks: 's', dinner: 'd' };
  let searchSeq = 0;
  let daySeq = 0;
  let histSeq = 0;
  let brandsCache = null;
  let historyCache = null;

  const MEALS = [
    ['b', 'Breakfast'],
    ['l', 'Lunch'],
    ['s', 'Snacks'],
    ['d', 'Dinner'],
  ];
  const ACT = calcCfg.activity_factors
    ? [0, 1, 2, 3].map((i) => Number(calcCfg.activity_factors[i]))
    : [1.2, 1.375, 1.55, 1.725];
  const ACTH = Array.isArray(calcCfg.activity_hints) && calcCfg.activity_hints.length === 4
    ? calcCfg.activity_hints
    : [
      'Desk job, little walking',
      'Some walking or light exercise most days',
      'Exercise or sport 3–5 days a week',
      'Hard exercise or physical work most days',
    ];
  const ACT_KEYS = Array.isArray(calcCfg.activity_keys) && calcCfg.activity_keys.length === 4
    ? calcCfg.activity_keys
    : ['sitting', 'light', 'active', 'very_active'];
  const FLOORS = calcCfg.floors || { f: 1200, m: 1500 };
  const CHIPS = ['All', 'Plates', 'Home-cooked', 'Non-veg', 'Packaged', 'My packs'];
  const COMMS = [
    'North Indian', 'Gujarati', 'Maharashtrian', 'South Indian', 'Bengali',
    'Italian', 'European', 'American', 'Chinese', 'Others',
  ];
  const NVC = ['Chicken', 'Fish & prawns', 'Egg', 'Mutton'];
  const CEMO = {
    Chicken: '🍗', 'Fish & prawns': '🦐', Egg: '🥚', Mutton: '🍖',
    'North Indian': '🫓', Gujarati: '🥘', Maharashtrian: '🌶️', 'South Indian': '🥥',
    Bengali: '🐟', Italian: '🍝', European: '🥧', American: '🍔', Chinese: '🥡', Others: '🥗',
  };

  // Today UI state mirrors server entries when authenticated; not localStorage persistence.
  let P = { sex: 'f', age: 30, ht: 160, wt: 62, act: 1, own: false, ck: 0 };
  let started = false;
  let DAYS = {};
  let PACK = [];
  let SH = { meal: 'b', cat: 'All', q: '', more: 0, brand: '', comm: 'North Indian' };

  const key = (d) => d.toLocaleDateString('en-CA');
  const todayKey = () => cfg.trackingToday || key(new Date());
  const dateFromKey = (k) => {
    const [y, m, d] = String(k).split('-').map(Number);
    return new Date(y, m - 1, d, 12, 0, 0);
  };
  let cur = cfg.trackingToday ? dateFromKey(cfg.trackingToday) : new Date();
  cur.setHours(12, 0, 0, 0);
  const r0 = (x) => Math.round(Number(x) || 0);
  const fmt = (x) => Math.round(Number(x) || 0).toLocaleString('en-IN');
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const numOr = (v, fallback = 0) => (v == null || Number.isNaN(Number(v)) ? fallback : Number(v));

  function toast(t) {
    const e = document.createElement('div');
    e.className = 'toast';
    e.textContent = t;
    root.appendChild(e);
    setTimeout(() => e.remove(), 1800);
  }

  function requireAuth(actionLabel) {
    if (cfg.authenticated) return true;
    if (window.YuktioneAuthGate && typeof window.YuktioneAuthGate.show === 'function') {
      window.YuktioneAuthGate.show({
        title: 'Sign in to continue',
        message: `${actionLabel} needs a customer account. We will bring you back here after you sign in.`,
        returnUrl: window.location.href,
      });
      return false;
    }
    toast(`${actionLabel} needs a customer account`);
    const loginBase = cfg.loginUrl || '/login';
    const joiner = loginBase.includes('?') ? '&' : '?';
    window.setTimeout(() => {
      window.location.assign(loginBase + joiner + 'return_to=' + encodeURIComponent(window.location.href));
    }, 700);
    return false;
  }

  function paint(i) {
    const p = ((i.value - i.min) / (i.max - i.min)) * 100;
    i.style.setProperty('--p', `${p}%`);
  }

  /**
   * Latest simplified client formula (identical to NutritionCalculator):
   * BMR → TDEE (= BMR × activity) → max(floor) → round to 10 → macros from selected target.
   * No weight-loss / weight-gain kcal adjustments.
   */
  function calcT(p) {
    const bmr = 10 * p.wt + 6.25 * p.ht - 5 * p.age + (p.sex === 'm' ? 5 : -161);
    const tdee = bmr * ACT[p.act];
    const floor = p.sex === 'm' ? (FLOORS.m || 1500) : (FLOORS.f || 1200);
    let auto = tdee;
    const floored = auto < floor;
    auto = Math.max(auto, floor);
    auto = Math.round(auto / 10) * 10;
    let t = auto;
    const own = !!(p.own && p.ck);
    if (own) t = p.ck;
    const pr = Math.round(p.wt * 1.0);
    const fa = Math.round((t * 0.25) / 9);
    const cb = Math.max(0, Math.round((t - pr * 4 - fa * 9) / 4));
    return { bmr, tdee, auto, floor, t, pr, fa, cb, floored, own };
  }

  function profilePayload() {
    const T = calcT(P);
    return {
      sex: P.sex,
      age: P.age,
      height_cm: P.ht,
      weight_kg: P.wt,
      activity_index: P.act,
      activity_level: ACT_KEYS[P.act],
      target_mode: P.own ? 'custom' : 'recommended',
      calories_kcal: P.own ? T.t : null,
    };
  }

  function applyServerProfile(prof) {
    if (!prof || !prof.complete) return false;
    P.sex = prof.sex === 'm' ? 'm' : 'f';
    P.age = Number(prof.age);
    P.ht = Math.round(Number(prof.height_cm));
    P.wt = Math.round(Number(prof.weight_kg));
    P.act = Number.isInteger(prof.activity_index)
      ? prof.activity_index
      : Math.max(0, ACT_KEYS.indexOf(prof.activity_level));
    P.own = prof.target_mode === 'custom';
    P.ck = P.own ? Number(prof.calories_kcal) : 0;
    started = true;
    return true;
  }

  async function postJson(url, body) {
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf,
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'same-origin',
      body: JSON.stringify(body),
    });
    let data = null;
    try {
      data = await res.json();
    } catch (e) {
      data = null;
    }
    return { res, data };
  }

  async function saveProfileToServer() {
    const payload = profilePayload();
    const { res, data } = await postJson(cfg.goalsUpdateUrl, payload);
    if (!res.ok) {
      const msg = data?.message
        || (data?.errors && Object.values(data.errors).flat()[0])
        || 'Could not save your target';
      throw new Error(msg);
    }
    if (data?.profile) applyServerProfile(data.profile);
    return data;
  }

  function setSeg(id, v) {
    document.querySelectorAll(`#${id} button`).forEach((b) => b.classList.toggle('on', b.dataset.v == String(v)));
  }

  let tkCur = null;
  let tkRaf = 0;
  function tween(to) {
    const el = $('tK');
    if (tkCur === null) {
      tkCur = to;
      el.innerHTML = `${fmt(to)}<small> kcal</small>`;
      return;
    }
    cancelAnimationFrame(tkRaf);
    const from = tkCur;
    const t0 = performance.now();
    const st = (n) => {
      const p = Math.min(1, (n - t0) / 350);
      const v = Math.round(from + (to - from) * (1 - Math.pow(1 - p, 3)));
      el.innerHTML = `${fmt(v)}<small> kcal</small>`;
      tkCur = v;
      if (p < 1) tkRaf = requestAnimationFrame(st);
    };
    tkRaf = requestAnimationFrame(st);
  }

  function drawT() {
    [['age', 'vAge', (v) => `${v} yrs`], ['ht', 'vH', (v) => `${v} cm`], ['wt', 'vW', (v) => `${v} kg`]].forEach(([i, o, f]) => {
      $(i).value = P[i];
      paint($(i));
      $(o).textContent = f(P[i]);
    });
    setSeg('sex', P.sex);
    setSeg('act', P.act);
    $('actHint').textContent = ACTH[P.act];
    const T = calcT(P);
    tween(T.t);
    $('tP').textContent = `${T.pr} g`;
    $('tC').textContent = `${T.cb} g`;
    $('tF').textContent = `${T.fa} g`;
    const act = T.tdee - T.bmr;
    const bmi = P.wt / Math.pow(P.ht / 100, 2);
    const bc = bmi < 18.5 ? ['Underweight', 'u'] : bmi < 23 ? ['Healthy', 'h'] : bmi < 25 ? ['Overweight', 'o'] : ['Obese', 'x'];
    const rp = Math.round((T.bmr / T.tdee) * 100);
    $('tWhy').innerHTML = `<div class="split"><i class="r" style="width:${rp}%"></i><i class="a" style="width:${100 - rp}%"></i></div>
 <div class="spl"><span><i class="r"></i>Resting <b>${fmt(T.bmr)}</b></span><span><i class="a"></i>Active <b>${fmt(act)}</b></span></div>
 <div class="tgt"><span class="bmi ${bc[1]}">BMI ${bmi.toFixed(1)} · ${bc[0]}</span></div>`;
    $('ownBox').hidden = !P.own;
    $('flK').textContent = fmt(T.floor);
    $('sgMark').textContent = `${P.own ? 'Suggested ' : 'Suggested ✓ '}${fmt(T.auto)}`;
    $('ck').value = T.t;
    paint($('ck'));
    $('ck').classList.toggle('own', !!P.own);
  }

  function unOwn() {
    if (P.own) {
      P.own = false;
      P.ck = 0;
      toast('Target updated for your new details');
    }
  }

  function day() {
    const k = key(cur);
    if (!DAYS[k]) DAYS[k] = { items: [], t: calcT(P).t, is_saved: false };
    return DAYS[k];
  }

  function dayTarget(D) {
    if (D && D.t > 0) return D.t;
    const live = calcT(P).t;
    return live > 0 ? live : 0;
  }

  function dayMacros(D) {
    if (D && D.macros) return D.macros;
    const T = calcT(P);
    return { pr: T.pr, cb: T.cb, fa: T.fa };
  }

  function tot(items) {
    const t = { k: 0, p: 0, cb: 0, f: 0, fb: 0 };
    items.forEach((i) => {
      Object.keys(t).forEach((z) => { t[z] += numOr(i[z], 0); });
    });
    return t;
  }

  function status(k, t) {
    const pc = t > 0 ? (k / t) * 100 : 0;
    if (!k) return ['Nothing logged', 'a', pc];
    if (t <= 0) return ['Logged', 'a', 0];
    if (pc >= 90 && pc <= 110) return ['On target', 'g', pc];
    if (pc > 110) return [pc > 125 ? 'Well over target' : 'A little over', 'r', pc];
    return [pc < 70 ? 'Well under target' : 'A little under', 'a', pc];
  }

  function tipFor(S, T) {
    const tk = T.t || 0;
    if (!S.k) return '<b>Start with breakfast</b>Tap “+ Add food” under any meal. Most home dishes are already listed.';
    if (tk <= 0) return '<b>Keep logging</b>Set your My Target to see remaining calories and progress tips.';
    if (S.k > tk * 1.1) return '<b>A little over today</b>That’s okay. A 20-minute walk helps, and tomorrow is a fresh start.';
    if (S.k > tk * 0.5 && S.p < (T.pr || 0) * 0.6) return '<b>Low on protein so far</b>Add dal, paneer, curd, eggs or sprouts at your next meal.';
    if (S.f > (T.fa || 0) * 1.3) return '<b>Fat is high today</b>Use 1 tsp less oil or ghee per dish. That saves about 45 kcal each time.';
    if (S.k >= tk * 0.9) return '<b>Right on target today</b>Well done. Keep it steady tomorrow.';
    return `<b>You have ${fmt(tk - S.k)} kcal left</b>A balanced plate of 2 roti + 1 katori dal + 1 katori sabzi is about 380 kcal.`;
  }

  function drawDay() {
    const live = calcT(P);
    const D = DAYS[key(cur)] || { items: [], t: live.t };
    const S = tot(D.items);
    const tk = dayTarget(D);
    const macros = dayMacros(D);
    const tipT = { t: tk, pr: macros.pr, cb: macros.cb, fa: macros.fa };
    const today = todayKey();
    $('dLabel').textContent = key(cur) === today ? 'Today' : cur.toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });
    $('dNext').disabled = key(cur) >= today;
    $('dNext').style.opacity = key(cur) >= today ? 0.35 : 1;
    $('eatK').textContent = fmt(S.k);
    $('ofK').textContent = tk > 0 ? `of ${fmt(tk)} kcal` : 'kcal logged';
    const pc = tk > 0 ? Math.min(S.k / tk, 1) : 0;
    $('rg').style.strokeDashoffset = 326.7 * (1 - pc);
    $('rg').setAttribute('stroke', tk > 0 && S.k > tk * 1.1 ? '#d68a1f' : '#2e9b5a');
    const left = tk - S.k;
    if (tk <= 0) {
      $('leftT').innerHTML = S.k ? `<span>${fmt(S.k)} kcal</span> logged` : '<span>0 kcal</span> logged';
    } else {
      $('leftT').innerHTML = left >= 0
        ? `<span>${fmt(left)} kcal</span> left today`
        : `<span>${fmt(-left)} kcal</span> over today`;
    }
    [['P', 'p', macros.pr], ['C', 'cb', macros.cb], ['F', 'f', macros.fa]].forEach(([a, z, g]) => {
      const goal = g > 0 ? g : 0;
      $(`m${a}`).textContent = goal > 0 ? `${r0(S[z])} / ${goal} g` : `${r0(S[z])} g`;
      $(`b${a}`).style.width = goal > 0 ? `${Math.min(100, (S[z] / goal) * 100)}%` : '0%';
    });
    $('mFib').textContent = `Fibre ${r0(S.fb)} g`;
    $('meals').innerHTML = MEALS.map(([m, n]) => {
      const its = D.items.map((x, i) => [x, i]).filter(([x]) => x.meal === m);
      const mk = its.reduce((a, [x]) => a + numOr(x.k, 0), 0);
      return `<div class="meal m-${m}"><div class="mh"><i class="mi">${{ b: '☀️', l: '🍛', s: '🍪', d: '🌙' }[m]}</i><b>${n}</b><span>${mk ? `${fmt(mk)} kcal` : ''}</span><button type="button" class="addh" data-add="${m}" aria-label="Add food to ${n}">＋ Add</button></div>${its.length ? '' : '<div class="emp">Nothing added yet</div>'}${its.map(([x, i]) => `<div class="it"><button type="button" class="nm ed" data-ed="${i}" title="Change amount">${esc(x.name)}<small>${esc(x.amt)} · <u>change</u></small></button><span class="kc">${fmt(x.k)}</span><button type="button" class="x" data-del="${i}" aria-label="Remove">×</button></div>`).join('')}</div>`;
    }).join('');
    $('tip').innerHTML = tipFor(S, tipT);
  }

  function renderHistFromData(data) {
    const live = calcT(P);
    const currentTarget = data.current_target?.calories_kcal != null
      ? Number(data.current_target.calories_kcal)
      : live.t;
    const week = Array.isArray(data.week) ? data.week : [];
    const histDays = Array.isArray(data.days) ? data.days : [];

    const chartDays = week.map((w) => {
      const kcal = w.has_entries ? numOr(w.calories, 0) : 0;
      const t = w.target_calories != null ? Number(w.target_calories) : currentTarget;
      return {
        d: dateFromKey(w.date),
        k: w.date,
        S: {
          k: kcal,
          p: numOr(w.protein_g, 0),
          cb: numOr(w.carbs_g, 0),
          f: numOr(w.fat_g, 0),
          fb: numOr(w.fibre_g, 0),
        },
        t,
        has: !!w.has_entries,
      };
    });

    // If week empty (guest), build blank 7-day frame from Asia/Kolkata today.
    if (!chartDays.length) {
      const base = dateFromKey(todayKey());
      for (let i = 6; i >= 0; i -= 1) {
        const d = new Date(base);
        d.setDate(base.getDate() - i);
        chartDays.push({ d, k: key(d), S: { k: 0, p: 0, cb: 0, f: 0, fb: 0 }, t: currentTarget, has: false });
      }
    }

    const logged = chartDays.filter((x) => x.has);
    $('hLead').textContent = logged.length
      ? `Last 7 days: average ${fmt(logged.reduce((a, x) => a + x.S.k, 0) / logged.length)} kcal on the ${logged.length} day${logged.length > 1 ? 's' : ''} you logged. Target ${fmt(currentTarget)} kcal.`
      : 'Nothing logged yet. Add food on the Today page.';

    const maxK = Math.max(currentTarget * 1.3, ...chartDays.map((x) => x.S.k), 1);
    const W = 700;
    const H = 220;
    const pad = 28;
    const bw = (W - pad * 2) / 7;
    let svg = `<line x1="${pad}" y1="${H - 40}" x2="${W - pad}" y2="${H - 40}" stroke="#ebebef" stroke-width="1"/>`;
    const ty = H - 40 - ((currentTarget / maxK) * (H - 80));
    svg += `<line x1="${pad}" y1="${ty}" x2="${W - pad}" y2="${ty}" stroke="#8c1d4f" stroke-dasharray="4 4" stroke-width="1.5"/>`;
    svg += `<text x="${pad}" y="${Math.max(14, ty - 6)}" font-size="12" fill="#8c1d4f">target ${fmt(currentTarget)}</text>`;
    chartDays.forEach((x, i) => {
      const h = (x.S.k / maxK) * (H - 80);
      const x0 = pad + i * bw + bw * 0.2;
      const y0 = H - 40 - h;
      const st = status(x.S.k, x.t);
      const color = st[1] === 'g' ? '#2e9b5a' : st[1] === 'r' ? '#c0392b' : '#d68a1f';
      svg += `<rect x="${x0}" y="${y0}" width="${bw * 0.6}" height="${Math.max(h, x.has ? 4 : 0)}" rx="6" fill="${x.has ? color : '#eceef1'}"/>`;
      if (x.has) {
        svg += `<text x="${x0 + bw * 0.3}" y="${y0 - 6}" text-anchor="middle" font-size="12" font-weight="700" fill="#1e1a22">${fmt(x.S.k)}</text>`;
      }
      svg += `<text x="${x0 + bw * 0.3}" y="${H - 18}" text-anchor="middle" font-size="12" fill="#62606b">${x.d.toLocaleDateString('en-IN', { weekday: 'short' })}</text>`;
    });
    $('hChart').innerHTML = svg;

    if (!histDays.length) {
      $('hList').innerHTML = '<div class="empty">Your saved days will show here.</div>';
      return;
    }

    $('hList').innerHTML = histDays.map((row) => {
      const S = {
        k: numOr(row.totals?.calories_kcal, 0),
        p: numOr(row.totals?.protein_g, 0),
        cb: numOr(row.totals?.carbs_g, 0),
        f: numOr(row.totals?.fat_g, 0),
        fb: numOr(row.totals?.fibre_g, 0),
      };
      const t = row.targets?.calories_kcal != null ? Number(row.targets.calories_kcal) : currentTarget;
      const st = status(S.k, t);
      const pct = t > 0 ? Math.round((S.k / t) * 100) : 0;
      const d = dateFromKey(row.date);
      return `<div class="nh" data-day="${row.date}">
        <div class="tile ${st[1]}">${pct}%</div>
        <div><div class="v">${fmt(S.k)} <small>of ${fmt(t)} kcal</small></div>
        <div class="hint">Protein ${r0(S.p)} g · Carbs ${r0(S.cb)} g · Fat ${r0(S.f)} g · ${row.item_count || 0} items</div>
        <span class="pill ${st[1]}">${st[0]}${row.is_saved ? '' : ''}</span></div>
        <div class="d">${d.toLocaleDateString('en-IN', { weekday: 'short' })}<br>${d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' })}</div>
        <div class="acts"><button type="button" class="del" data-wipe="${row.date}">Delete</button><button type="button" data-open="${row.date}">Open →</button></div>
      </div>`;
    }).join('');
  }

  async function drawHist() {
    if (!cfg.authenticated) {
      $('hLead').textContent = 'Sign in to view your nutrition history.';
      $('hChart').innerHTML = '';
      $('hList').innerHTML = '<div class="empty">Your saved days will show here after you sign in and log food.</div>';
      return;
    }
    const seq = ++histSeq;
    $('hList').innerHTML = '<div class="empty">Loading history…</div>';
    try {
      const { res, data } = await apiGet(cfg.apiHistory);
      if (seq !== histSeq) return;
      if (!res.ok) {
        $('hList').innerHTML = `<div class="empty">${esc(data?.message || 'Could not load history.')}</div>`;
        return;
      }
      if (data.today) cfg.trackingToday = data.today;
      historyCache = data;
      renderHistFromData(data);
    } catch (err) {
      if (seq !== histSeq) return;
      $('hList').innerHTML = `<div class="empty">Network error. ${esc(err.message || 'Try again.')}</div>`;
    }
  }

  function mealName(m) {
    return MEALS.find((x) => x[0] === m)[1];
  }

  function catalogueEmptyHtml() {
    if (cfg.cataloguePreview) {
      return `<p class="empty">No foods matched. Try a shorter word, or add it from the pack label below.</p>`;
    }
    if (cfg.catalogueCount > 0) {
      return `<p class="empty">No foods matched. Try a shorter word, or add it from the pack label below.</p>`;
    }
    if (!cfg.authenticated) {
      return `<p class="empty">Sign in to search the food catalogue and add meals.</p>`;
    }
    return `<p class="empty">The food catalogue is not available for this account yet. You can still add a food from its pack label.</p>`;
  }

  function dietMark(f) {
    if (f.is_vegetarian === true) return '<i class="vm v" title="Vegetarian"></i>';
    if (f.is_vegetarian === false) return '<i class="vm nv" title="Non-veg"></i>';
    return '<i class="vm" title="Dietary class not set" style="opacity:.35"></i>';
  }

  function typeTag(f) {
    const map = {
      complete_plate: ['tP', 'Plate'],
      home_dish: ['tH', 'Home'],
      raw_household: ['tR', 'Raw'],
      common_food: ['tR', 'Common'],
      brand_checked: ['tB', 'Brand'],
      packaged_off: ['tM', 'Pack'],
      raw_ifct_full: ['tR', 'IFCT'],
    };
    const t = map[f.catalogue_type] || ['tM', 'Food'];
    return `<span class="tag ${t[0]}">${t[1]}</span>`;
  }

  function foodRow(f) {
    const kcal = f.calories_hint != null ? `${fmt(f.calories_hint)} kcal` : 'kcal n/a';
    const brand = f.brand ? ` · ${esc(f.brand)}` : '';
    const draft = f.preview_draft ? ' · draft preview' : '';
    const used = f.use_count > 0 ? ` · <span class="used">added ${f.use_count}×</span>` : '';
    const serve = f.default_serving_label ? esc(f.default_serving_label) : '';
    return `<button type="button" class="fr" data-fid="${f.id}" data-pack="0">
      ${dietMark(f)}
      <div class="nm">${esc(f.name)}<small>${typeTag(f)}${serve}${brand}${used}${draft}</small></div>
      <span class="kc">${kcal}</span>
    </button>`;
  }

  function ideaCard(f, emo) {
    const nm = (f.name || '').replace(/\s*\(.*?\)\s*/g, ' ').trim();
    const serve = f.idea?.default_measure || f.default_serving_label || 'serving';
    const kcal = f.idea?.calories_kcal != null
      ? f.idea.calories_kcal
      : f.calories_hint;
    return `<button type="button" class="fc" data-fid="${f.id}">
      <span class="fe">${emo || ''}</span>
      <span class="fn2">${dietMark(f)}${esc(nm)}</span>
      <span class="fs">${esc(serve)}</span>
      <span class="fk"><b>${kcal != null ? fmt(kcal) : '—'}</b> kcal</span>
      <span class="fp">＋</span>
    </button>`;
  }

  async function apiGet(url) {
    const res = await fetch(url, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    let data = null;
    try { data = await res.json(); } catch (e) { data = null; }
    return { res, data };
  }

  function entryToUi(e, mealShort) {
    return {
      entry_id: e.id,
      meal: mealShort || MEAL_UI[e.meal_type] || 'b',
      name: e.name,
      amt: e.amount_label || `${e.quantity} ${e.unit}`,
      fid: e.food_id ? `F${e.food_id}` : `P${e.pack_id}`,
      food_id: e.food_id,
      pack_id: e.pack_id,
      serving_id: e.serving_id,
      u: e.unit,
      q: e.quantity,
      k: e.calories_kcal || 0,
      p: e.protein_g || 0,
      cb: e.carbs_g || 0,
      f: e.fat_g || 0,
      fb: e.fibre_g || 0,
      saved: !!e.saved,
      sides: (e.sides || []).map((s) => entryToUi(s, mealShort)),
    };
  }

  async function loadDayFromServer(dateKey) {
    if (!cfg.authenticated) return null;
    const seq = ++daySeq;
    const requested = dateKey;
    const { res, data } = await apiGet(`${cfg.apiDay}?date=${encodeURIComponent(dateKey)}`);
    if (seq !== daySeq || key(cur) !== requested) return null;
    if (res.status === 401) {
      toast('Please sign in again');
      window.setTimeout(() => { window.location.assign(cfg.loginUrl); }, 700);
      return null;
    }
    if (!res.ok || !data) return null;
    if (data.today) cfg.trackingToday = data.today;
    const items = [];
    (data.entries || []).forEach((e) => {
      const meal = MEAL_UI[e.meal_type] || 'b';
      const parent = entryToUi(e, meal);
      items.push(parent);
      // Flatten sides as their own meal rows (matches original client logging UX / totals).
      (e.sides || []).forEach((s) => {
        const side = entryToUi(s, meal);
        side.parent_entry_id = e.id;
        items.push(side);
      });
    });
    const targets = data.targets || {};
    const live = calcT(P);
    DAYS[dateKey] = {
      items,
      t: targets.calories_kcal != null ? Number(targets.calories_kcal) : live.t,
      macros: {
        pr: targets.protein_g != null ? Number(targets.protein_g) : live.pr,
        cb: targets.carbs_g != null ? Number(targets.carbs_g) : live.cb,
        fa: targets.fat_g != null ? Number(targets.fat_g) : live.fa,
      },
      is_saved: !!data.is_saved,
      target_source: targets.source || 'profile',
      synced: true,
    };
    historyCache = null;
    return DAYS[dateKey];
  }

  async function drawPick() {
    $('shT').textContent = `Add to ${mealName(SH.meal)}`;
    $('cats').innerHTML = CHIPS.map((c) => `<button type="button" data-c="${c}" class="${c === SH.cat ? 'on' : ''}">${c}</button>`).join('');
    $('brs').hidden = SH.cat !== 'Packaged';
    const chip = (c) => `<button type="button" data-cm="${c}" class="${c === SH.comm ? 'on' : ''}"><span>${CEMO[c] || ''}</span>${c}</button>`;
    const seq = ++searchSeq;
    $('shb').innerHTML = '<p class="empty">Loading…</p>';

    try {
      if (SH.cat === 'Packaged') {
        if (!brandsCache) {
          const br = await apiGet(cfg.apiBrands);
          brandsCache = br.data?.items || [];
        }
        $('brs').innerHTML = brandsCache.map((b) => `<button type="button" data-b="${esc(b)}" class="sm ${b === SH.brand ? 'on' : ''}">${esc(b)}</button>`).join('');
        $('brs').onclick = (e) => {
          const b = e.target.closest('[data-b]');
          if (!b) return;
          SH.brand = SH.brand === b.dataset.b ? '' : b.dataset.b;
          drawPick();
        };
      }

      let html = '';
      if (SH.q || (SH.cat !== 'All' && SH.cat !== 'My packs')) {
        const params = new URLSearchParams({
          q: SH.q || '',
          filter: SH.cat,
          offset: String(SH.more || 0),
          limit: '60',
        });
        if (SH.brand) params.set('brand', SH.brand);
        const { res, data } = await apiGet(`${cfg.apiSearch}?${params}`);
        if (seq !== searchSeq) return;
        if (!res.ok) {
          html = `<p class="empty">${esc(data?.message || 'Search failed. Try again.')}</p>`;
        } else {
          const items = data.items || [];
          const label = data.close ? 'No exact match. Closest foods:' : `${(data.total || 0).toLocaleString('en-IN')} match${data.total === 1 ? '' : 'es'}`;
          html = items.length
            ? `<div class="cnt">${label}</div>${items.map(foodRow).join('')}`
            : (SH.q ? `<p class="empty">No match for “${esc(SH.q)}”. Try a shorter word, or add it from the pack label below.</p>` : catalogueEmptyHtml());
          if ((data.total || 0) > (SH.more || 0) + items.length) {
            html += `<button type="button" class="more" id="more">Show more</button>`;
          }
        }
      } else if (SH.cat === 'My packs') {
        const { res, data } = await apiGet(cfg.apiPacks);
        if (seq !== searchSeq) return;
        PACK = data?.items || [];
        if (!cfg.authenticated) {
          html = '<p class="empty">Sign in to save and reuse personal pack foods.</p>';
        } else if (!PACK.length) {
          html = '<p class="empty">No custom pack foods yet.</p>';
        } else {
          html = `<div class="cnt">${PACK.length} items</div>` + PACK.map((p) => {
            const kcal = p.calories_kcal != null && p.serving_size
              ? fmt(p.calories_kcal * p.serving_size / 100)
              : '—';
            return `<button type="button" class="fr" data-pack-id="${p.id}" data-pack="1">
              <div class="nm"><span class="tag tM">My pack</span>${esc(p.name)}<small>${esc(p.brand || 'Pack label')}</small></div>
              <b>${kcal} kcal</b>
            </button>`;
          }).join('');
        }
      } else {
        // All + empty query: frequent + meal ideas
        const [fr, ideas] = await Promise.all([
          apiGet(cfg.apiFrequent),
          apiGet(`${cfg.apiIdeas}?meal=${encodeURIComponent(SH.meal)}&cuisine=${encodeURIComponent(SH.comm || 'North Indian')}`),
        ]);
        if (seq !== searchSeq) return;
        const frequent = fr.data?.items || [];
        const ideaItems = ideas.data?.items || [];
        html = '';
        html += '<div class="gh">⭐ Your usual</div>';
        html += frequent.length
          ? `<div class="frow">${frequent.map((f) => `<button type="button" class="fq" data-fid="${f.id}"><b>${esc((f.name || '').replace(/\s*\(.*?\)\s*/g, ' ').trim())}</b><small>${f.calories_hint != null ? `${fmt(f.calories_hint)} kcal` : '—'}</small></button>`).join('')}</div>`
          : '<p class="empty" style="padding:8px 0">Frequent foods appear here after you log meals on your account.</p>';
        html += `<div class="gh">${{ b: '☀️', l: '🍛', s: '🍪', d: '🌙' }[SH.meal]} ${mealName(SH.meal)} ideas</div>
          <div class="crow i"><span>Indian</span><div class="comm">${COMMS.slice(0, 5).map(chip).join('')}</div></div>
          <div class="crow w"><span>World</span><div class="comm">${COMMS.slice(5).map(chip).join('')}</div></div>
          <div class="crow n"><span>Non-veg</span><div class="comm">${NVC.map(chip).join('')}</div></div>`;
        html += ideaItems.length
          ? `<div class="fgrid m-${SH.meal}">${ideaItems.map((f) => ideaCard(f, CEMO[SH.comm] || '')).join('')}</div>`
          : catalogueEmptyHtml();
      }

      html += '<button type="button" class="addpk2" id="addPk">📦 Can\'t find it? <u>Add a food from its pack label</u></button>';
      $('shb').innerHTML = html;
      $('shb').scrollTop = 0;
      $('shb').querySelectorAll('[data-cm]').forEach((b) => {
        b.onclick = () => { SH.comm = b.dataset.cm; drawPick(); };
      });
      const more = $('more');
      if (more) more.onclick = () => { SH.more = (SH.more || 0) + 60; drawPick(); };
      const addPk = $('addPk');
      if (addPk) addPk.onclick = () => { $('pickHead').hidden = true; drawPack(); };
    } catch (err) {
      if (seq !== searchSeq) return;
      $('shb').innerHTML = `<p class="empty">Network error. ${esc(err.message || 'Try again.')}</p>
        <button type="button" class="addpk2" id="addPk">📦 Can\'t find it? <u>Add a food from its pack label</u></button>`;
      const addPk = $('addPk');
      if (addPk) addPk.onclick = () => { $('pickHead').hidden = true; drawPack(); };
    }
  }

  function drawPack() {
    $('shT').textContent = 'Add from pack label';
    const shb = $('shb');
    shb.innerHTML = `<div class="pk">
      <p class="info">Enter values exactly as printed on the pack. Do not invent nutrients. Pack foods are private to your account.</p>
      <label>Food name<input type="text" id="pkN" maxlength="120" required autocomplete="off"></label>
      <label>Brand (optional)<input type="text" id="pkB" maxlength="80" autocomplete="organization"></label>
      <div class="two">
        <label>Serving size<input type="number" id="pkG" min="1" max="1000" step="1" value="100" inputmode="decimal"></label>
        <label>Unit
          <select id="pkU" style="width:100%;border:1px solid var(--line);border-radius:12px;padding:9px 11px;margin-top:4px;font:inherit">
            <option value="g">g</option><option value="ml">ml</option>
          </select>
        </label>
      </div>
      <div class="two">
        <label>Energy (kcal / 100)<input type="number" id="pkK" min="0" max="900" step="0.1" inputmode="decimal"></label>
        <label>Protein (g / 100)<input type="number" id="pkP" min="0" max="100" step="0.1" inputmode="decimal"></label>
      </div>
      <div class="two">
        <label>Carbs (g / 100)<input type="number" id="pkC" min="0" max="100" step="0.1" inputmode="decimal"></label>
        <label>Fat (g / 100)<input type="number" id="pkF" min="0" max="100" step="0.1" inputmode="decimal"></label>
      </div>
      <label>Fibre (g / 100, optional)<input type="number" id="pkFb" min="0" max="100" step="0.1" inputmode="decimal"></label>
      <button type="button" class="btn" id="pkSave">Save pack food</button>
      <button type="button" class="btn2 edt" id="pkBack">Back to search</button>
    </div>`;
    shb.scrollTop = 0;
    $('pkBack').onclick = () => { $('pickHead').hidden = false; drawPick(); };
    $('pkSave').onclick = async () => {
      if (!requireAuth('Saving a pack food')) return;
      const n = $('pkN').value.trim();
      const g = Number($('pkG').value);
      const unit = $('pkU').value;
      const k = Number($('pkK').value);
      const p = Number($('pkP').value);
      const c = Number($('pkC').value);
      const fa = Number($('pkF').value);
      const fb = $('pkFb').value === '' ? null : Number($('pkFb').value);
      if (!n || !(g > 0) || [k, p, c, fa].some((v) => Number.isNaN(v) || v < 0)) {
        toast('Enter name and nutrition values from the pack');
        return;
      }
      const { res, data } = await postJson(cfg.apiPacks, {
        name: n,
        brand: $('pkB').value.trim() || null,
        serving_size: g,
        serving_size_unit: unit,
        label_basis: unit === 'ml' ? 'per_100ml' : 'per_100g',
        calories_kcal: k,
        protein_g: p,
        carbs_g: c,
        fat_g: fa,
        fibre_g: fb,
      });
      if (!res.ok) {
        toast(data?.message || 'Could not save pack');
        return;
      }
      toast('Pack food saved to your account');
      $('pickHead').hidden = false;
      SH.cat = 'My packs';
      drawPick();
    };
  }

  function livePortionFromDetail(detail, servingId, unit, qty) {
    const n = detail.nutrients_per_basis || {};
    const servings = detail.servings || [];
    const serving = servings.find((s) => s.id === servingId) || servings[0];
    if (detail.catalogue_type === 'complete_plate') {
      return {
        k: (n.calories_kcal || 0) * qty,
        p: (n.protein_g || 0) * qty,
        cb: (n.carbs_g || 0) * qty,
        f: (n.fat_g || 0) * qty,
        fb: (n.fibre_g || 0) * qty,
        amt: qty === 1 ? '1 plate' : `${qty} plates`,
        ok: true,
      };
    }
    if (unit === 'g' && detail.reference_basis === 'per_100g') {
      const m = qty / 100;
      return {
        k: (n.calories_kcal || 0) * m,
        p: (n.protein_g || 0) * m,
        cb: (n.carbs_g || 0) * m,
        f: (n.fat_g || 0) * m,
        fb: (n.fibre_g || 0) * m,
        amt: `${qty} g`,
        ok: n.calories_kcal != null,
      };
    }
    if (serving && serving.has_measure_nutrients && unit === 'serving') {
      return {
        k: (serving.calories_kcal || 0) * qty,
        p: (serving.protein_g || 0) * qty,
        cb: (serving.carbs_g || 0) * qty,
        f: (serving.fat_g || 0) * qty,
        fb: (serving.fibre_g || 0) * qty,
        amt: qty === 1 ? serving.label : `${qty} × ${serving.label}`,
        ok: serving.calories_kcal != null,
      };
    }
    if (serving && serving.supports_grams && unit === 'serving' && detail.reference_basis === 'per_100g') {
      const grams = qty * serving.equivalent_amount;
      const m = grams / 100;
      return {
        k: (n.calories_kcal || 0) * m,
        p: (n.protein_g || 0) * m,
        cb: (n.carbs_g || 0) * m,
        f: (n.fat_g || 0) * m,
        fb: (n.fibre_g || 0) * m,
        amt: qty === 1 ? serving.label : `${qty} × ${serving.label}`,
        ok: n.calories_kcal != null,
      };
    }
    return { k: 0, p: 0, cb: 0, f: 0, fb: 0, amt: '—', ok: false, error: 'This measure cannot be calculated reliably.' };
  }

  async function drawAmtFood(foodId, editIndex, packId) {
    $('pickHead').hidden = true;
    $('shT').textContent = editIndex != null ? 'Update food' : `Add to ${mealName(SH.meal)}`;
    $('shb').innerHTML = '<p class="empty">Loading food…</p>';

    if (packId) {
      const { res, data } = await apiGet(cfg.apiPacks);
      const pack = (data?.items || []).find((p) => Number(p.id) === Number(packId));
      if (!res.ok || !pack) {
        $('shb').innerHTML = '<p class="empty">Pack not found.</p><button type="button" class="btn2" id="amtBack">Back</button>';
        $('amtBack').onclick = () => { $('pickHead').hidden = false; drawPick(); };
        return;
      }
      const editItem = editIndex != null ? day().items[editIndex] : null;
      let u = editItem?.u === 'g' || editItem?.u === 'ml' ? (editItem.u || pack.serving_size_unit) : 'serving';
      let q = editItem?.q != null ? Number(editItem.q) : 1;
      const paintPrev = async () => {
        const body = { pack_id: pack.id, quantity: q, unit: u === 'serving' ? 'serving' : u };
        const { res: pr, data: pd } = await postJson(cfg.apiPortion, body);
        if (!pr.ok) {
          $('prevK').textContent = '—';
          $('addConfirm').disabled = true;
          $('addConfirm').textContent = pd?.message || 'Unsupported amount';
          return;
        }
        const N = pd.portion;
        $('prevK').textContent = N.calories_kcal != null ? fmt(N.calories_kcal) : '—';
        $('prevP').textContent = N.protein_g != null ? `${N.protein_g} g` : '—';
        $('prevC').textContent = N.carbs_g != null ? `${N.carbs_g} g` : '—';
        $('prevF').textContent = N.fat_g != null ? `${N.fat_g} g` : '—';
        $('addConfirm').disabled = false;
        $('addConfirm').textContent = editIndex != null ? 'Update' : 'Add food';
      };
      $('shb').innerHTML = `<div class="amt">
        <button type="button" class="btn2" id="amtBack" style="padding:6px 12px;font-size:13px">← Back</button>
        <div class="fn" style="margin-top:10px">${esc(pack.name)}</div>
        <div class="src">${esc(pack.brand || 'My pack')} · pack label (${esc(pack.label_basis)})</div>
        <div class="seg" id="uSeg">
          <button type="button" data-v="serving" data-u="serving" class="on">1 serving (${pack.serving_size} ${pack.serving_size_unit})</button>
          <button type="button" data-v="g" data-u="${pack.serving_size_unit}">${pack.serving_size_unit}</button>
        </div>
        <div class="fh" style="margin-top:12px"><b>Amount</b><span id="qLab">1</span></div>
        <input type="range" id="qAmt" min="0.5" max="6" step="0.5" value="1">
        <div class="prev">
          <div><b id="prevK"></b><small>kcal</small></div>
          <div><b id="prevP"></b><small>Protein</small></div>
          <div><b id="prevC"></b><small>Carbs</small></div>
          <div><b id="prevF"></b><small>Fat</small></div>
        </div>
        <button type="button" class="btn" id="addConfirm">${editIndex != null ? 'Update' : 'Add food'}</button>
      </div>`;
      if (u !== 'serving') {
        $('qAmt').min = 5; $('qAmt').max = 500; $('qAmt').step = 5;
        setSeg('uSeg', 'g');
      } else {
        setSeg('uSeg', 'serving');
      }
      $('qAmt').value = q;
      $('qLab').textContent = u === 'serving' ? String(q) : `${q} ${u}`;
      paint($('qAmt'));
      paintPrev();
      $('uSeg').onclick = (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        u = b.dataset.u === 'serving' ? 'serving' : b.dataset.u;
        setSeg('uSeg', b.dataset.v);
        if (u !== 'serving') {
          $('qAmt').min = 5; $('qAmt').max = 500; $('qAmt').step = 5; $('qAmt').value = pack.serving_size || 100;
        } else {
          $('qAmt').min = 0.5; $('qAmt').max = 6; $('qAmt').step = 0.5; $('qAmt').value = 1;
        }
        q = Number($('qAmt').value);
        $('qLab').textContent = u === 'serving' ? String(q) : `${q} ${u}`;
        paint($('qAmt'));
        paintPrev();
      };
      $('qAmt').oninput = (e) => {
        q = Number(e.target.value);
        $('qLab').textContent = u === 'serving' ? String(q) : `${q} ${u}`;
        paint(e.target);
        paintPrev();
      };
      $('amtBack').onclick = () => { $('pickHead').hidden = false; drawPick(); };
      $('addConfirm').onclick = async () => {
        if (!requireAuth('Adding food')) return;
        if ($('addConfirm').dataset.busy === '1') return;
        $('addConfirm').dataset.busy = '1';
        const body = {
          pack_id: pack.id,
          meal: SH.meal,
          quantity: q,
          unit: u === 'serving' ? 'serving' : u,
          tracking_date: key(cur),
          idempotency_key: `pack:${pack.id}:${Date.now()}`,
        };
        if (editIndex != null && day().items[editIndex]?.entry_id) body.entry_id = day().items[editIndex].entry_id;
        const { res: ar, data: ad } = await postJson(cfg.apiAddFood, body);
        $('addConfirm').dataset.busy = '0';
        if (!ar.ok || !ad?.saved) {
          toast(ad?.message || 'Could not save food');
          return;
        }
        await loadDayFromServer(key(cur));
        closeSheet();
        drawDay();
        toast(editIndex != null ? 'Updated' : 'Added');
      };
      return;
    }

    const { res, data } = await apiGet(`${cfg.apiFood}/${foodId}`);
    if (!res.ok || !data?.food) {
      $('shb').innerHTML = `<p class="empty">${esc(data?.message || 'Food is not available.')}</p>
        <button type="button" class="btn2" id="amtBack">Back</button>`;
      $('amtBack').onclick = () => { $('pickHead').hidden = false; drawPick(); };
      return;
    }
    const food = data.food;
    const sides = data.sides || [];
    const servings = food.servings || [];
    const editItem = editIndex != null ? day().items[editIndex] : null;
    let servingId = editItem?.serving_id
      || servings.find((s) => s.is_default)?.id
      || servings[0]?.id
      || null;
    let unitMode = editItem?.u === 'g' || editItem?.u === 'ml' ? 'g' : 'serving';
    let q = editItem?.q != null ? Number(editItem.q) : 1;
    const picked = new Map();
    if (editItem?.sides?.length) {
      editItem.sides.forEach((sideEntry) => {
        const side = sides.find((s) => Number(s.id) === Number(sideEntry.food_id));
        if (side && sideEntry.q > 0) picked.set(side, Number(sideEntry.q));
      });
    }

    const srcBits = [];
    if (food.attribution_line) srcBits.push(food.attribution_line);
    else if (food.source_name) srcBits.push(food.source_name);
    if (food.review_level_label) srcBits.push(food.review_level_label);
    if (food.nutrition_disclaimer) srcBits.push(food.nutrition_disclaimer);
    if (food.preview_draft) srcBits.push('draft preview');
    if (food.requires_deep_fry_review) srcBits.push('deep-fried estimate — needs review');
    if (food.is_flagged) srcBits.push('flagged for review');

    const what = food.catalogue_type === 'complete_plate' && food.components?.length
      ? `<div class="inc"><b>On this plate</b><ul>${food.components.map((c) => `<li>${esc(c.line_text || c.component_name || '')}${c.resolved ? '' : ' <small>(unresolved link)</small>'}</li>`).join('')}</ul></div>`
      : '';

    const sideHtml = sides.length
      ? `<div class="inc"><b>Not included: add the sides you ate</b><div class="sides">${sides.map((s) => {
        const def = s.servings?.[0];
        const kcal = def?.calories_kcal != null ? fmt(def.calories_kcal) : (s.calories_hint != null ? fmt(s.calories_hint) : '—');
        const n0 = picked.get(s) || 0;
        return `<div class="side${n0 ? ' on' : ''}" data-side="${s.id}" data-serving="${def?.id || ''}"><div><b>${esc((s.name || '').replace(/\s*\(.*\)$/, ''))}</b><small>${esc(def?.label || 'serving')} = ${kcal} kcal</small></div><div class="stp"><button type="button" data-dn aria-label="Less">−</button><i>${n0}</i><button type="button" data-up aria-label="More">+</button></div></div>`;
      }).join('')}</div><p class="hint">Had 3 spoons of chutney? Tap + three times.</p></div>`
      : '';

    const measureButtons = [];
    servings.forEach((s) => {
      measureButtons.push(`<button type="button" data-sid="${s.id}" data-mode="serving">${esc(s.label)}</button>`);
    });
    if (food.reference_basis === 'per_100g' && servings.some((s) => s.supports_grams)) {
      measureButtons.push('<button type="button" data-sid="" data-mode="g">grams</button>');
    }

    $('shb').innerHTML = `<div class="amt" style="padding-top:10px">
      <button type="button" class="btn2" id="amtBack" style="padding:6px 12px;font-size:13px">← Back</button>
      <div class="fn" style="margin-top:10px">${esc(food.name)}</div>
      <div class="src">${esc(srcBits.join(' · ') || 'Catalogue food')}${food.is_vegetarian == null ? ' · dietary class not set' : ''}</div>
      ${what}
      ${measureButtons.length > 1 ? `<div class="fld"><b>Measure</b><div class="seg" id="units" style="grid-auto-flow:row;grid-template-columns:repeat(${Math.min(measureButtons.length, 3)},1fr)">${measureButtons.join('')}</div></div>` : ''}
      <div class="fld"><div class="fh"><b>How much</b><span id="qv"></span></div><input type="range" id="qs"></div>
      <div class="prev"><div><b id="pk"></b><small>kcal</small></div><div><b id="pp"></b><small>protein</small></div><div><b id="pc"></b><small>carbs</small></div><div><b id="pf"></b><small>fat</small></div></div>
      <p class="hint" id="calcHint" hidden></p>
      ${sideHtml}
      <button type="button" class="btn" id="addIt"></button>
    </div>`;

    const qs = $('qs');
    function configureRange() {
      if (unitMode === 'g') {
        qs.min = 5; qs.max = 500; qs.step = 5; if (!q || q < 5) q = 100;
      } else if (food.catalogue_type === 'complete_plate') {
        qs.min = 0.5; qs.max = 6; qs.step = 0.5; if (!q) q = 1;
      } else {
        qs.min = 0.5; qs.max = 6; qs.step = 0.5; if (!q) q = 1;
      }
      qs.value = q;
      $('qv').textContent = unitMode === 'g' ? `${q} g` : String(q);
      paint(qs);
    }

    function paintLive() {
      const live = livePortionFromDetail(food, servingId, unitMode, q);
      let sideK = 0; let sideP = 0; let sideC = 0; let sideF = 0;
      picked.forEach((n, side) => {
        const def = (side.servings || [])[0];
        const one = livePortionFromDetail(side, def?.id, 'serving', n);
        sideK += one.k; sideP += one.p; sideC += one.cb; sideF += one.f;
      });
      if (!live.ok) {
        $('pk').textContent = '—';
        $('pp').textContent = '—';
        $('pc').textContent = '—';
        $('pf').textContent = '—';
        $('calcHint').hidden = false;
        $('calcHint').textContent = live.error || 'Unsupported measure';
        $('addIt').disabled = true;
        $('addIt').textContent = 'Cannot calculate this measure';
        return;
      }
      $('calcHint').hidden = true;
      $('pk').textContent = fmt(live.k + sideK);
      $('pp').textContent = `${r0(live.p + sideP)} g`;
      $('pc').textContent = `${r0(live.cb + sideC)} g`;
      $('pf').textContent = `${r0(live.f + sideF)} g`;
      $('addIt').disabled = false;
      const sideN = picked.size;
      $('addIt').textContent = (editIndex != null ? 'Update' : 'Add')
        + (sideN ? ` + ${sideN} side${sideN > 1 ? 's' : ''}` : '');
    }

    configureRange();
    const unitEl = $('units');
    if (unitEl) {
      const prefer = unitMode === 'g'
        ? unitEl.querySelector('[data-mode="g"]')
        : unitEl.querySelector(`[data-sid="${servingId}"]`) || unitEl.querySelector('button');
      if (prefer) {
        unitEl.querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === prefer));
      }
      unitEl.onclick = (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        unitEl.querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b));
        unitMode = b.dataset.mode;
        servingId = b.dataset.sid ? Number(b.dataset.sid) : servingId;
        q = unitMode === 'g' ? 100 : 1;
        configureRange();
        paintLive();
      };
    }
    qs.oninput = () => { q = Number(qs.value); $('qv').textContent = unitMode === 'g' ? `${q} g` : String(q); paint(qs); paintLive(); };
    $('shb').querySelectorAll('[data-side]').forEach((b) => {
      b.onclick = (e) => {
        const side = sides.find((s) => String(s.id) === b.dataset.side);
        if (!side) return;
        const bt = e.target.closest('button');
        let n = picked.get(side) || 0;
        if (bt && bt.hasAttribute('data-dn')) n = Math.max(0, n - (n === 1 ? 1 : 0.5));
        else n = Math.min(6, n + (n ? 1 : 1));
        if (n) picked.set(side, n); else picked.delete(side);
        b.querySelector('i').textContent = n;
        b.classList.toggle('on', n > 0);
        paintLive();
      };
    });
    $('amtBack').onclick = () => { $('pickHead').hidden = false; drawPick(); };
    paintLive();

    $('addIt').onclick = async () => {
      if (!requireAuth(editIndex != null ? 'Updating food' : 'Adding food')) return;
      if ($('addIt').dataset.busy === '1' || $('addIt').disabled) return;
      $('addIt').dataset.busy = '1';
      const body = {
        food_id: food.id,
        meal: SH.meal,
        quantity: q,
        unit: unitMode === 'g' ? 'g' : 'serving',
        serving_id: unitMode === 'g' ? null : servingId,
        tracking_date: key(cur),
        idempotency_key: `food:${food.id}:${Date.now()}`,
        sides: [...picked.entries()].map(([side, n]) => ({
          food_id: side.id,
          quantity: n,
          serving_id: side.servings?.[0]?.id || null,
          unit: 'serving',
        })),
      };
      if (editIndex != null && day().items[editIndex]?.entry_id) {
        body.entry_id = day().items[editIndex].entry_id;
        body.idempotency_key = `edit:${body.entry_id}:${Date.now()}`;
      }
      const { res: ar, data: ad } = await postJson(cfg.apiAddFood, body);
      $('addIt').dataset.busy = '0';
      if (!ar.ok || !ad?.saved) {
        toast(ad?.message || 'Could not save food');
        return;
      }
      await loadDayFromServer(key(cur));
      closeSheet();
      drawDay();
      toast(editIndex != null ? 'Updated' : 'Added');
    };
  }

  function openSheet(m) {
    if (!requireAuth('Adding food')) return;
    SH = { meal: m, cat: 'All', q: '', more: 0, brand: '', comm: SH.comm || 'North Indian' };
    $('q').value = '';
    const sheet = $('sheet');
    sheet.hidden = false;
    $('pickHead').hidden = false;
    document.documentElement.classList.add('yk-cal-sheet-open');
    requestAnimationFrame(() => sheet.classList.add('is-open'));
    drawPick();
  }

  function closeSheet() {
    const sheet = $('sheet');
    sheet.classList.remove('is-open');
    document.documentElement.classList.remove('yk-cal-sheet-open');
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.setTimeout(() => { sheet.hidden = true; }, reduce ? 0 : 200);
  }

  async function go(n) {
    ['s1', 's2', 's3'].forEach((id, i) => { $(id).hidden = i + 1 !== n; });
    document.querySelectorAll('.nav button').forEach((b) => b.classList.toggle('on', Number(b.dataset.go) === n));
    $('cta').hidden = n === 1;
    if (n === 1) drawT();
    if (n === 2) {
      if (cfg.authenticated) await loadDayFromServer(key(cur));
      drawDay();
    }
    if (n === 3) await drawHist();
    window.scrollTo(0, 0);
  }

  // Events
  $('resetT').onclick = () => { P.own = false; P.ck = 0; drawT(); };
  $('ck').addEventListener('input', (e) => {
    const v = +e.target.value;
    const sug = calcT({ ...P, own: false }).auto;
    if (Math.abs(v - sug) < 10) { P.own = false; P.ck = 0; }
    else { P.own = true; P.ck = v; }
    drawT();
  });
  ['age', 'ht', 'wt'].forEach((i) => $(i).addEventListener('input', (e) => {
    P[i] = +e.target.value;
    unOwn();
    drawT();
  }));
  [['sex', (v) => v], ['act', (v) => +v]].forEach(([id, f]) => {
    $(id).addEventListener('click', (e) => {
      const b = e.target.closest('button');
      if (!b) return;
      P[id] = f(b.dataset.v);
      unOwn();
      drawT();
    });
  });
  $('startBtn').onclick = async () => {
    const btn = $('startBtn');
    if (btn.dataset.busy === '1') return;
    btn.dataset.busy = '1';
    try {
      if (cfg.authenticated) {
        await saveProfileToServer();
        started = true;
        go(2);
        toast('Target saved');
      } else {
        const { res, data } = await postJson(cfg.profilePendingUrl, profilePayload());
        if (!res.ok) {
          throw new Error(data?.message || 'Could not prepare your target');
        }
        toast('Sign in to save your nutrition target');
        window.setTimeout(() => {
          window.location.assign(data?.login_url || cfg.loginUrl);
        }, 650);
      }
    } catch (err) {
      toast(err.message || 'Could not save target');
    } finally {
      btn.dataset.busy = '0';
    }
  };

  $('meals').addEventListener('click', async (e) => {
    const d = e.target.closest('[data-del]');
    const a = e.target.closest('[data-add]');
    const ed = e.target.closest('[data-ed]');
    if (ed) {
      if (!requireAuth('Editing food')) return;
      const D = day();
      const x = D.items[+ed.dataset.ed];
      if (!x) return;
      SH.meal = x.meal;
      const sheet = $('sheet');
      sheet.hidden = false;
      document.documentElement.classList.add('yk-cal-sheet-open');
      requestAnimationFrame(() => sheet.classList.add('is-open'));
      if (x.pack_id) drawAmtFood(null, +ed.dataset.ed, x.pack_id);
      else if (x.food_id) drawAmtFood(x.food_id, +ed.dataset.ed, null);
      else toast('This food is no longer available to edit here');
      return;
    }
    if (d) {
      if (!requireAuth('Removing food')) return;
      const item = day().items[+d.dataset.del];
      if (item?.entry_id) {
        const res = await fetch(`/tools/nutrition/entries/${item.entry_id}`, {
          method: 'DELETE',
          headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf,
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
        });
        if (!res.ok) {
          toast('Could not remove food');
          return;
        }
      }
      await loadDayFromServer(key(cur));
      drawDay();
    }
    if (a) openSheet(a.dataset.add);
  });

  $('shb').addEventListener('click', (e) => {
    const row = e.target.closest('[data-fid]');
    const pack = e.target.closest('[data-pack-id]');
    if (pack) {
      drawAmtFood(null, null, pack.dataset.packId);
      return;
    }
    if (row) drawAmtFood(row.dataset.fid, null, null);
  });
  $('dPrev').onclick = async () => {
    cur.setDate(cur.getDate() - 1);
    if (cfg.authenticated) await loadDayFromServer(key(cur));
    drawDay();
  };
  $('dNext').onclick = async () => {
    if (key(cur) < todayKey()) {
      cur.setDate(cur.getDate() + 1);
      if (cfg.authenticated) await loadDayFromServer(key(cur));
      drawDay();
    }
  };

  $('shX').onclick = closeSheet;
  $('sheet').addEventListener('click', (e) => { if (e.target.id === 'sheet') closeSheet(); });
  let qT;
  $('q').addEventListener('input', (e) => {
    clearTimeout(qT);
    qT = setTimeout(() => { SH.q = e.target.value.trim().toLowerCase(); SH.more = 0; drawPick(); }, 120);
  });
  $('cats').addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    SH.cat = b.dataset.c;
    SH.brand = '';
    SH.more = 0;
    drawPick();
  });

  $('hList').addEventListener('click', async (e) => {
    const open = e.target.closest('[data-open]');
    const wipe = e.target.closest('[data-wipe]');
    if (open) {
      cur = dateFromKey(open.dataset.open);
      await go(2);
      return;
    }
    if (wipe) {
      if (!requireAuth('Deleting a day')) return;
      if (!window.confirm('Delete this day?')) return;
      const date = wipe.dataset.wipe;
      const btn = wipe;
      if (btn.dataset.busy === '1') return;
      btn.dataset.busy = '1';
      try {
        const { res, data } = await postJson(cfg.apiDeleteDay, { tracking_date: date });
        if (!res.ok || !data?.deleted) {
          toast(data?.message || 'Could not delete day');
          return;
        }
        delete DAYS[date];
        historyCache = null;
        toast('Day deleted');
        await drawHist();
      } finally {
        btn.dataset.busy = '0';
      }
    }
  });

  document.querySelectorAll('.nav button').forEach((b) => {
    b.addEventListener('click', () => go(Number(b.dataset.go)));
  });
  $('bEdit').onclick = () => go(1);
  $('bHist').onclick = () => go(3);
  $('bSave').onclick = async () => {
    if (!requireAuth('Saving the day')) return;
    const D = day();
    if (!D.items.length) {
      toast('Add a food first');
      return;
    }
    const btn = $('bSave');
    if (btn.dataset.busy === '1') return;
    btn.dataset.busy = '1';
    try {
      const { res, data } = await postJson(cfg.apiSaveDay, { tracking_date: key(cur) });
      if (res.status === 401) {
        toast('Please sign in again');
        window.setTimeout(() => { window.location.assign(cfg.loginUrl); }, 700);
        return;
      }
      if (!res.ok || !data?.saved) {
        toast(data?.message || 'Could not save day');
        return;
      }
      D.t = data.targets?.calories_kcal != null ? Number(data.targets.calories_kcal) : calcT(P).t;
      D.macros = {
        pr: data.targets?.protein_g != null ? Number(data.targets.protein_g) : calcT(P).pr,
        cb: data.targets?.carbs_g != null ? Number(data.targets.carbs_g) : calcT(P).cb,
        fa: data.targets?.fat_g != null ? Number(data.targets.fat_g) : calcT(P).fa,
      };
      D.is_saved = true;
      historyCache = null;
      drawDay();
      toast(data.message || 'Day saved to history');
    } catch (err) {
      toast(err.message || 'Could not save day');
    } finally {
      btn.dataset.busy = '0';
    }
  };
  $('bNew').onclick = async () => {
    if (!requireAuth('Starting a new day')) return;
    const k = key(cur);
    const D = DAYS[k] || { items: [] };
    if (!D.items.length) {
      toast('This day is already empty');
      return;
    }
    if (!window.confirm('Clear all food for this day and start fresh?')) return;
    const btn = $('bNew');
    if (btn.dataset.busy === '1') return;
    btn.dataset.busy = '1';
    try {
      const { res, data } = await postJson(cfg.apiClearDay, { tracking_date: k });
      if (!res.ok) {
        toast(data?.message || 'Could not clear day');
        return;
      }
      if (data.already_empty) {
        toast(data.message || 'This day is already empty');
        return;
      }
      const live = calcT(P);
      DAYS[k] = { items: [], t: live.t, macros: { pr: live.pr, cb: live.cb, fa: live.fa }, is_saved: false, synced: true };
      historyCache = null;
      drawDay();
      toast('Day cleared');
    } catch (err) {
      toast(err.message || 'Could not clear day');
    } finally {
      btn.dataset.busy = '0';
    }
  };

  // Restore saved Laravel profile when present (refresh / returning users).
  const restored = applyServerProfile(serverProfile);

  // Initial screen: complete profiles open Today; new users enter My Target.
  const screen = (root.dataset.screen || '').toLowerCase();
  if (screen === 'history' || screen === '3') go(3);
  else if (screen === 'today' || screen === '2' || (restored && !screen)) go(2);
  else if (screen === 'target' || screen === '1') go(1);
  else go(restored ? 2 : 1);
})();
