import { expect, Page, test } from '@playwright/test';
import { Role, signIn, watch } from './helpers';

/**
 * Rendered readability audit. For every route and role this measures what the
 * browser actually paints: the face Montserrat resolves to, each text run's
 * colour after opacity is applied, the surface behind it (alpha layers
 * composited up to the first opaque ancestor) and the WCAG contrast between
 * them. It also checks that cards and panels separate from the canvas.
 *
 * Each page prints one `READABILITY {...}` line so a run's log doubles as the
 * audit report, and fails when body text drops below WCAG AA.
 */

const ROUTES: Record<Role, string[]> = {
  guest: ['/', '/discover', '/login', '/signup', '/forgot', '/pricing', '/about', '/how', '/contact', '/blog', '/organizers', '/policies/privacy', '@event', '/admin'],
  owner: ['/dashboard', '/dashboard/events', '/dashboard/tickets', '/dashboard/orders', '/dashboard/payouts', '/dashboard/promote',
    '/dashboard/team', '/dashboard/settings', '/create', '/checkin', '/organizer/transaction', '/organizer/finance', '/organizer/kyc',
    '/organizer/support-tikcet/tickets', '/organizer/event-booking/report', '/organizer/forms'],
  admin: ['/admin/dashboard', '/admin/event-builder', '/admin/transcation', '/admin/website?tab=home', '/admin/integrations',
    '/admin/coupons', '/admin/organizer-management/registered-organizers', '/admin/customer-management/registered-customer',
    '/admin/organizer-management/kyc', '/admin/payout-accounts', '/admin/withdraw/withdraw-request',
    '/admin/basic-settings/mail-templates', '/admin/advertise/tica-promotions', '/admin/support/tickets'],
  customer: ['/account', '/account#orders', '/tickets', '@event', '@checkout'],
  manager: [], finance: [], gate: [], rich: [],
};

type Finding = { sel: string; text: string; fg: string; bg: string; ratio: number; size: number; weight: number; need: number; opacity: number };
type Report = {
  fonts: { ok: boolean; faces: string[]; rendered: string[] };
  smoothing: string[];
  findings: Finding[];
  faded: { sel: string; opacity: number }[];
  surfaces: { sel: string; bg: string; parent: string; ratio: number; border: string; borderRatio: number }[];
  texts: number;
};

async function audit(page: Page): Promise<Report> {
  await page.evaluate(() => document.fonts.ready);
  return page.evaluate(() => {
    const parse = (c: string): number[] | null => {
      const m = c.match(/rgba?\(([^)]+)\)/);
      if (!m) return null;
      const p = m[1].split(/[\s,/]+/).filter(Boolean).map(Number);
      return [p[0], p[1], p[2], p.length > 3 ? p[3] : 1];
    };
    const over = (top: number[], under: number[]) => {
      const a = top[3];
      return [0, 1, 2].map(i => top[i] * a + under[i] * (1 - a)).concat(1);
    };
    const lum = (c: number[]) => {
      const f = (v: number) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
      return 0.2126 * f(c[0]) + 0.7152 * f(c[1]) + 0.0722 * f(c[2]);
    };
    const ratio = (a: number[], b: number[]) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
    const hex = (c: number[]) => '#' + c.slice(0, 3).map(v => Math.round(v).toString(16).padStart(2, '0')).join('');
    const sel = (el: Element) => {
      const parts: string[] = [];
      for (let n: Element | null = el, i = 0; n && n !== document.body && i < 4; n = n.parentElement, i++) {
        const cls = [...n.classList].filter(c => !/^(active|show|on|open|d-|col-|mb-|mt-|p[xy]?-|m[xy]?-)/.test(c)).slice(0, 2).join('.');
        parts.unshift(n.tagName.toLowerCase() + (n.id ? '#' + n.id : '') + (cls ? '.' + cls : ''));
      }
      return parts.join(' > ');
    };
    const bgCache = new Map<Element, number[] | null>();
    // Composites every background between the element and the first opaque one.
    const backdrop = (el: Element): number[] | null => {
      if (bgCache.has(el)) return bgCache.get(el)!;
      const layers: number[][] = [];
      let result: number[] | null = [255, 255, 255, 1];
      for (let n: Element | null = el; n; n = n.parentElement) {
        const cs = getComputedStyle(n);
        if (cs.backgroundImage !== 'none' && !/^url\(/.test(cs.backgroundImage) && /gradient/.test(cs.backgroundImage)) {
          const stops = (cs.backgroundImage.match(/rgba?\([^)]+\)/g) || []).map(s => parse(s)!).filter(Boolean);
          if (stops.length) {
            const avg = [0, 1, 2].map(i => stops.reduce((s, c) => s + c[i], 0) / stops.length).concat(Math.min(...stops.map(s => s[3])));
            layers.push(avg);
            if (avg[3] >= 0.99) break;
            continue;
          }
        }
        if (/url\(/.test(cs.backgroundImage) || n.tagName === 'IMG' || n.tagName === 'VIDEO') { result = null; break; }
        const c = parse(cs.backgroundColor);
        if (c && c[3] > 0) { layers.push(c); if (c[3] >= 0.99) break; }
      }
      if (result) {
        let base = layers.length && layers[layers.length - 1][3] >= 0.99 ? layers.pop()! : [255, 255, 255, 1];
        for (let i = layers.length - 1; i >= 0; i--) base = over(layers[i], base);
        result = base;
      }
      bgCache.set(el, result);
      return result;
    };
    // An image or media element positioned under the text (hero overlays) makes contrast unknowable.
    const overMedia = (el: Element) => {
      for (let n: Element | null = el; n; n = n.parentElement) {
        if (n.querySelector(':scope > img, :scope > picture, :scope > video, :scope > .h-photo')) {
          const pos = getComputedStyle(el).position;
          return pos !== 'static' || n !== el;
        }
      }
      return false;
    };
    const opacityOf = (el: Element) => { let o = 1; for (let n: Element | null = el; n; n = n.parentElement) o *= Number(getComputedStyle(n).opacity); return o; };

    const findings: Finding[] = [];
    const faded = new Map<string, number>();
    let texts = 0;
    const rendered = new Set<string>();
    const smoothing = new Set<string>();
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const seen = new Set<Element>();
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
      const el = node.parentElement;
      if (!el || seen.has(el) || !node.textContent || !node.textContent.trim()) continue;
      if (el.closest('script,style,noscript,svg,[aria-hidden="true"],.sr-only,.visually-hidden,[hidden]')) continue;
      seen.add(el);
      const r = el.getBoundingClientRect();
      if (r.width < 2 || r.height < 2) continue;
      const cs = getComputedStyle(el);
      if (cs.visibility !== 'visible' || cs.display === 'none') continue;
      if (el.closest('input,textarea,select,option')) continue;
      if (el.closest('button:disabled,[aria-disabled="true"],.disabled,[disabled]')) continue;
      texts++;
      smoothing.add((cs as any).webkitFontSmoothing || 'n/a');
      rendered.add(`${cs.fontFamily.split(',')[0].replace(/"/g, '')} ${cs.fontWeight}`);
      const opacity = opacityOf(el);
      if (opacity < 0.98 && opacity > 0) faded.set(sel(el), Math.round(opacity * 100) / 100);
      const fg = parse(cs.color);
      const bg = backdrop(el);
      if (!fg || !bg || overMedia(el)) continue;
      let ink = over(fg, bg);
      if (opacity < 1) ink = over([...ink.slice(0, 3), opacity], bg);
      const size = parseFloat(cs.fontSize);
      const weight = Number(cs.fontWeight);
      const large = size >= 24 || (size >= 18.66 && weight >= 700);
      const need = large ? 3 : 4.5;
      const cr = ratio(ink, bg);
      if (cr < need) findings.push({ sel: sel(el), text: node.textContent.trim().slice(0, 40), fg: hex(ink), bg: hex(bg), ratio: Math.round(cr * 100) / 100, size, weight, need, opacity });
    }

    // Cards and panels: a surface must stand apart from what it sits on.
    const surfaces: Report['surfaces'] = [];
    document.querySelectorAll('main *, .page-inner *, #tica-shell ~ * *').forEach(el => {
      const cs = getComputedStyle(el);
      const r = el.getBoundingClientRect();
      if (r.width < 200 || r.height < 80 || parseFloat(cs.borderTopLeftRadius) < 6) return;
      const c = parse(cs.backgroundColor);
      if (!c || c[3] < 0.99 || !el.parentElement) return;
      const under = backdrop(el.parentElement);
      if (!under) return;
      const b = parse(cs.borderTopColor);
      const bw = parseFloat(cs.borderTopWidth);
      const shadow = cs.boxShadow !== 'none';
      const sr = ratio(c, under);
      const br = b && bw > 0 ? ratio(over(b, c), under) : 1;
      if (sr < 1.04 && br < 1.25 && !shadow) surfaces.push({ sel: sel(el), bg: hex(c), parent: hex(under), ratio: Math.round(sr * 100) / 100, border: b ? hex(b) : '', borderRatio: Math.round(br * 100) / 100 });
    });

    const faces = [...document.fonts].filter(f => /montserrat/i.test(f.family)).map(f => `${f.weight} ${f.status}`);
    return {
      fonts: { ok: document.fonts.check('400 16px Montserrat') && document.fonts.check('600 16px Montserrat'), faces, rendered: [...rendered].slice(0, 12) },
      smoothing: [...smoothing],
      findings,
      faded: [...faded].map(([s, o]) => ({ sel: s, opacity: o })).slice(0, 25),
      surfaces: surfaces.slice(0, 25),
      texts,
    };
  });
}

async function resolve(page: Page, path: string): Promise<string | null> {
  if (path === '@event' || path === '@checkout') {
    await page.goto('/discover', { waitUntil: 'networkidle' });
    const href = await page.locator('a[href*="/event/"], a[href*="/e/"]').first().getAttribute('href').catch(() => null);
    if (!href) return null;
    if (path === '@event') return href;
    await page.goto(href, { waitUntil: 'networkidle' });
    const buy = page.locator('a[href*="checkout"], a[href*="/buy"]').first();
    return (await buy.count()) ? buy.getAttribute('href') : null;
  }
  return path;
}

for (const [role, paths] of Object.entries(ROUTES) as [Role, string[]][]) {
  if (!paths.length) continue;
  test.describe(`readability ${role}`, () => {
    test.beforeEach(async ({ page }) => { await signIn(page, role); });
    for (const path of paths) {
      test(path, async ({ page }) => {
        watch(page);
        const target = await resolve(page, path);
        test.skip(!target, `${path} has no target in the QA data`);
        const res = await page.goto(target!, { waitUntil: 'networkidle' });
        expect(res?.status() ?? 0).toBeLessThan(500);
        const report = await audit(page);
        const project = test.info().project.name;
        console.log(`READABILITY ${JSON.stringify({ role, path, url: new URL(page.url()).pathname, project, ...report })}`);
        if (process.env.READABILITY_ENFORCE) {
          expect(report.fonts.ok, 'Montserrat 400 and 600 load').toBe(true);
          expect(report.findings.filter(f => f.ratio < f.need - 0.05), 'text meets WCAG AA contrast').toEqual([]);
        }
      });
    }
  });
}
