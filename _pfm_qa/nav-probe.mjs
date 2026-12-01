import { chromium } from 'playwright';
const base = 'http://127.0.0.1:8000';
const tag = process.argv[2] || 'before';
const browser = await chromium.launch();
const widths = [1024, 1100, 1180, 1200, 1280, 1366, 1440, 1600];
for (const w of widths) {
  const ctx = await browser.newContext({ viewport: { width: w, height: 500 } });
  await ctx.addCookies([{ name: 'cb-enabled', value: 'accepted', url: base }]);
  const page = await ctx.newPage();
  await page.goto(base + '/tools/pfm', { waitUntil: 'networkidle' });
  const res = await page.evaluate(() => {
    const auth = document.querySelector('.yk-navbar__auth');
    if (!auth.querySelector('.yk-navbar__dashboard')) {
      auth.innerHTML = `<a class="yk-navbar__dashboard" href="#">Go to Dashboard</a>
      <div class="yk-navbar__account"><button class="yk-navbar__account-toggle" type="button"><span class="yk-navbar__avatar-fallback">NH</span>
      <span class="yk-navbar__account-copy"><span class="yk-navbar__account-name">Nadeem Hossain</span><span class="yk-navbar__account-role">Customer</span></span>
      <svg class="yk-navbar__chevron" viewBox="0 0 24 24" width="16" height="16"><path d="m6 9 6 6 6-6"></path></svg></button></div>`;
    }
    const r = (el) => el ? el.getBoundingClientRect() : null;
    const brand = r(document.querySelector('.yk-navbar__brand img'));
    const items = [...document.querySelectorAll('.yk-navbar__list > li:not(.yk-navbar__item--home)')].map((li) => r(li));
    const first = items[0], last = items[items.length - 1];
    const search = r(document.querySelector('.yk-navbar__search-toggle'));
    const dash = r(document.querySelector('.yk-navbar__dashboard'));
    const acc = r(document.querySelector('.yk-navbar__account-toggle'));
    const bar = r(document.querySelector('.yk-navbar__bar'));
    return {
      brandToFirst: Math.round(first.left - brand.right),
      lastToSearch: Math.round(search.left - last.right),
      searchToDash: Math.round(dash.left - search.right),
      accRightGap: Math.round(window.innerWidth - acc.right),
      docOverflow: document.documentElement.scrollWidth - window.innerWidth,
      barH: Math.round(bar.height),
    };
  });
  console.log(w, JSON.stringify(res));
  await page.screenshot({ path: `_pfm_qa/nav-${tag}-${w}.png`, clip: { x: 0, y: 0, width: w, height: 100 } });
  await ctx.close();
}
await browser.close();
