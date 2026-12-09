import { expect, Page, test } from '@playwright/test';
import { Role, signIn, watch } from './helpers';

/**
 * Rendered readability audit. For every route and role this measures what the
 * browser actually paints: the face Montserrat resolves to, each text run's
 * colour after opacity is applied, the surface behind it (sampled from a
 * screenshot, so images, gradients and pseudo-elements count) and the WCAG
 * contrast between them. It also lists cards and panels that do not separate
 * from the surface they sit on.
 *
 * Each page prints one `READABILITY {...}` line so a run's log doubles as the
 * audit report. It fails when text drops below WCAG AA or Montserrat does
 * not load; set READABILITY_REPORT_ONLY=1 to collect the report without failing.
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

/**
 * Every admin screen, for the separate "Readability (all admin pages)" job
 * (READABILITY_SCOPE=admin). "@first:<list>" opens the first record linked
 * from that list page, such as one identity check.
 */
const ALL_ADMIN = [
  '/admin/dashboard', '/admin/event-builder', '/admin/choose-event-type', '/admin/event-management/events', '/admin/event-management/categories',
  '/admin/event-booking', '/admin/event-booking/report', '/admin/event-booking/exports', '/admin/event-cancellations', '/admin/event-cancellation-exports',
  '/admin/guest-checkout', '/admin/registration-forms', '/admin/ticket-management', '/admin/ticket-management/export', '/admin/ticket/setting',
  '/admin/transcation', '/admin/transcation/exports', '/admin/monthly-earning', '/admin/monthly-profit', '/admin/tax-commission',
  '/admin/payment-reconciliation', '/admin/settlement-reconciliation', '/admin/reconciliation-exports',
  '/admin/withdraw/withdraw-request', '/admin/withdraw/withdraw-request/exports', '/admin/withdraw/payment-methods', '/admin/payout-accounts',
  '/admin/payment-gateways/online-gateways', '/admin/payment-gateways/offline-gateways',
  '/admin/organizer-management/registered-organizers', '/admin/organizer-management/add-organzer', '/admin/organizer-management/kyc',
  '/admin/organizer-management/upgrade-requests', '/admin/organizer-management/duplicate-accounts', '/admin/organizer-management/settings',
  '/admin/customer-management/registered-customer', '/admin/customer-management/add-customer', '/admin/customer-management/privacy-requests',
  '/admin/admin-management/registered-admins', '/admin/admin-management/role-permissions', '/admin/directory-exports',
  '/admin/advertise/tica-promotions', '/admin/advertise/advertisements', '/admin/advertise/settings', '/admin/coupons', '/admin/announcement-popups',
  '/admin/audience', '/admin/subscribers', '/admin/mail-for-subscribers', '/admin/push-notification/settings', '/admin/push-notification/notification-for-visitors',
  '/admin/analytics/funnel', '/admin/support/tickets', '/admin/operations/audit-logs', '/admin/operations/exports', '/admin/operations/incidents', '/admin/operations/webhooks',
  '/admin/website?tab=home', '/admin/menu-builder', '/admin/custom-pages', '/admin/faq-management', '/admin/blog-management/blogs', '/admin/blog-management/categories',
  '/admin/home-page/hero-section', '/admin/home-page/partner', '/admin/home-page/section-customization', '/admin/footer/content', '/admin/footer/quick-links',
  '/admin/shop-management/products', '/admin/shop-management/orders', '/admin/shop-management/category', '/admin/shop-management/coupon', '/admin/shop-management/shipping',
  '/admin/shop-management/product-order/report', '/admin/product/setting',
  '/admin/platform-settings', '/admin/settings', '/admin/integrations', '/admin/basic-settings/general-settings', '/admin/basic-settings/mail-templates',
  '/admin/basic-settings/mail-from-admin', '/admin/basic-settings/appearance', '/admin/basic-settings/currency', '/admin/basic-settings/seo',
  '/admin/basic-settings/plugins', '/admin/basic-settings/maintenance-mode', '/admin/basic-settings/social-medias', '/admin/basic-settings/cookie-alert',
  '/admin/language-management', '/admin/edit-profile', '/admin/change-password',
  '@first:/admin/organizer-management/kyc', '@first:/admin/organizer-management/registered-organizers', '@first:/admin/customer-management/registered-customer',
  '@first:/admin/event-management/events', '@first:/admin/event-booking', '@first:/admin/support/tickets', '@first:/admin/withdraw/withdraw-request',
  '@first:/admin/advertise/tica-promotions',
];
if (process.env.READABILITY_SCOPE === 'admin') {
  for (const role of Object.keys(ROUTES) as Role[]) ROUTES[role] = role === 'admin' ? ALL_ADMIN : [];
}

type Finding = { sel: string; text: string; fg: string; bg: string; ratio: number; size: number; weight: number; need: number; opacity: number };
type Report = {
  fonts: { ok: boolean; faces: string[]; rendered: string[] };
  smoothing: string[];
  findings: Finding[];
  faded: { sel: string; opacity: number }[];
  surfaces: { sel: string; bg: string; parent: string; ratio: number; border: string; borderRatio: number }[];
  texts: number;
  pairs: string[];
  greyCards: string[];
  paleButtons: string[];
  buttons: string[];
};

/** Lets scroll reveals finish and stops motion so every element is measured at rest. */
async function settle(page: Page): Promise<void> {
  await page.addStyleTag({ content: '*,*::before,*::after{animation-duration:0s!important;animation-delay:0s!important;transition:none!important}' });
  await page.evaluate(async () => {
    for (let y = 0; y < document.documentElement.scrollHeight; y += window.innerHeight * 0.6) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 60)); }
    window.scrollTo(0, 0);
    document.querySelectorAll('.rv,.reveal,[data-reveal]').forEach(el => el.classList.add('in', 'on', 'is-visible', 'shown'));
    await document.fonts.ready;
  });
  await page.waitForTimeout(300);
}

async function audit(page: Page): Promise<Report> {
  await settle(page);
  // The painted page, so surfaces from images, gradients and pseudo-elements count.
  const shot = (await page.screenshot({ fullPage: true, animations: 'disabled' })).toString('base64');
  return page.evaluate(async (png) => {
    const img = new Image();
    img.src = 'data:image/png;base64,' + png;
    await img.decode();
    const canvas = document.createElement('canvas');
    canvas.width = img.width; canvas.height = img.height;
    const ctx = canvas.getContext('2d', { willReadFrequently: true })!;
    ctx.drawImage(img, 0, 0);
    const scale = img.width / document.documentElement.clientWidth;
    // The most common colour in a ring just outside the text box is what the text sits on.
    const painted = (r: DOMRect): number[] | null => {
      const x0 = Math.max(0, Math.floor((r.left + window.scrollX - 3) * scale)), y0 = Math.max(0, Math.floor((r.top + window.scrollY - 2) * scale));
      const x1 = Math.min(img.width - 1, Math.ceil((r.right + window.scrollX + 3) * scale)), y1 = Math.min(img.height - 1, Math.ceil((r.bottom + window.scrollY + 2) * scale));
      if (x1 - x0 < 2 || y1 - y0 < 2) return null;
      const counts = new Map<string, number>();
      const add = (x: number, y: number) => { const d = ctx.getImageData(x, y, 1, 1).data; const k = `${d[0] >> 2},${d[1] >> 2},${d[2] >> 2}`; counts.set(k, (counts.get(k) || 0) + 1); };
      const step = Math.max(1, Math.floor((x1 - x0) / 24));
      for (let x = x0; x <= x1; x += step) { add(x, y0); add(x, y1); }
      const vstep = Math.max(1, Math.floor((y1 - y0) / 6));
      for (let y = y0; y <= y1; y += vstep) { add(x0, y); add(x1, y); }
      const total = [...counts.values()].reduce((a, b) => a + b, 0);
      const [key, n] = [...counts].sort((a, b) => b[1] - a[1])[0];
      if (n / total < 0.45) return null; // busy backdrop such as a photo
      return key.split(',').map(v => Number(v) * 4 + 2).concat(1);
    };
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
    const pairs = new Map<string, number>();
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
      if (el.closest('details:not([open]) > :not(summary)')) continue;
      if (el.closest('button:disabled,[aria-disabled="true"],.disabled,[disabled]')) continue;
      texts++;
      smoothing.add((cs as any).webkitFontSmoothing || 'n/a');
      rendered.add(`${cs.fontFamily.split(',')[0].replace(/"/g, '')} ${cs.fontWeight}`);
      const opacity = opacityOf(el);
      if (opacity < 0.98 && opacity > 0) faded.set(sel(el), Math.round(opacity * 100) / 100);
      if (opacity < 0.1) continue;
      const fg = parse(cs.color);
      const own = parse(cs.backgroundColor);
      const bg = own && own[3] >= 0.99 ? own : painted(r) || (overMedia(el) ? null : backdrop(el));
      if (!fg || !bg) continue;
      let ink = over(fg, bg);
      if (opacity < 1) ink = over([...ink.slice(0, 3), opacity], bg);
      const size = parseFloat(cs.fontSize);
      const weight = Number(cs.fontWeight);
      const large = size >= 24 || (size >= 18.66 && weight >= 700);
      const need = large ? 3 : 4.5;
      const cr = ratio(ink, bg);
      const key = `${hex(ink)}/${hex(bg)} ${Math.round(cr * 10) / 10} ${size}px ${weight}`;
      pairs.set(key, (pairs.get(key) || 0) + 1);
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

    // Washed-out surfaces: grey-tinted cards and pale or dimmed action buttons.
    const greyCards: string[] = [];
    const buttons = new Map<string, number>();
    const paleButtons: string[] = [];
    document.querySelectorAll('body *').forEach(el => {
      const cs = getComputedStyle(el);
      const r = el.getBoundingClientRect();
      if (r.width < 2 || cs.visibility !== 'visible') return;
      const c = parse(cs.backgroundColor);
      if (!c || c[3] < 0.99) return;
      const spread = Math.max(c[0], c[1], c[2]) - Math.min(c[0], c[1], c[2]);
      const L = lum(c);
      if (r.width >= 160 && r.height >= 60 && parseFloat(cs.borderTopLeftRadius) >= 6 && spread < 14 && L > 0.78 && L < 0.975
        && (el.textContent || '').trim().length > 20 && !el.closest('input,textarea,select,table,header,nav,aside,.sidebar')) {
        greyCards.push(`${sel(el)} ${hex(c)}`);
      }
      const isBtn = el.matches('button, [role="button"], input[type="submit"], a.btn, a[class*="btn"], a[class*="button"], a[class*="cta"]');
      if (isBtn && r.height >= 24 && !el.matches(':disabled,[aria-disabled="true"],.disabled')) {
        const fg = parse(cs.color);
        if (spread > 40) buttons.set(hex(c), (buttons.get(hex(c)) || 0) + 1);
        if (fg && lum(fg) > 0.8 && spread > 25 && L > 0.3) paleButtons.push(`${sel(el)} ${hex(c)} "${(el.textContent || '').trim().slice(0, 24)}"`);
        if (opacityOf(el) < 0.98) paleButtons.push(`${sel(el)} opacity ${opacityOf(el).toFixed(2)}`);
      }
    });

    const faces = [...document.fonts].filter(f => /montserrat/i.test(f.family)).map(f => `${f.weight} ${f.status}`);
    return {
      fonts: { ok: document.fonts.check('400 16px Montserrat') && document.fonts.check('600 16px Montserrat'), faces, rendered: [...rendered].slice(0, 12) },
      smoothing: [...smoothing],
      findings,
      faded: [...faded].map(([s, o]) => ({ sel: s, opacity: o })).slice(0, 25),
      surfaces: surfaces.slice(0, 25),
      greyCards: [...new Set(greyCards)].slice(0, 15),
      paleButtons: [...new Set(paleButtons)].slice(0, 15),
      buttons: [...buttons].sort((a, b) => b[1] - a[1]).slice(0, 8).map(([k, n]) => `${k} x${n}`),
      texts,
      pairs: [...pairs].sort((a, b) => b[1] - a[1]).slice(0, 14).map(([k, n]) => `${k} x${n}`),
    };
  }, shot);
}

async function resolve(page: Page, path: string): Promise<string | null> {
  if (path.startsWith('@first:')) {
    const list = path.slice(7);
    await page.goto(list, { waitUntil: 'networkidle' });
    return page.evaluate((base) => {
      const section = base.split('/').slice(0, 3).join('/');
      const a = [...document.querySelectorAll<HTMLAnchorElement>('main a[href], .main-panel a[href], .page-inner a[href]')].find(l => {
        const u = new URL(l.href, location.href);
        return u.origin === location.origin && u.pathname.startsWith(section) && /\/\d+(\/[a-z-]+)?$/.test(u.pathname)
          && !/delete|destroy|remove|logout|export|download|document/.test(u.pathname);
      });
      return a ? new URL(a.href).pathname : null;
    }, list);
  }
  if (path === '@event' || path === '@checkout') {
    await page.goto('/discover', { waitUntil: 'networkidle' });
    const href = await page.evaluate(() => {
      const a = [...document.querySelectorAll<HTMLAnchorElement>('main a[href]')].find(l => /\/(event|events|e)\/[^/?#]+/.test(new URL(l.href).pathname) && !/discover/.test(l.href));
      return a ? new URL(a.href).pathname : null;
    });
    if (!href) return null;
    if (path === '@event') return href;
    await page.goto(href, { waitUntil: 'networkidle' });
    return page.evaluate(() => {
      const a = [...document.querySelectorAll<HTMLAnchorElement>('a[href]')].find(l => /checkout|\/buy/.test(l.href));
      return a ? new URL(a.href).pathname + new URL(a.href).search : null;
    });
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
        test.skip(res?.status() === 404, `${target} is not a page in this build`);
        const report = await audit(page);
        const project = test.info().project.name;
        console.log(`READABILITY ${JSON.stringify({ role, path, url: new URL(page.url()).pathname, project, ...report })}`);
        if (!process.env.READABILITY_REPORT_ONLY) {
          expect(report.fonts.ok, 'Montserrat 400 and 600 load').toBe(true);
          expect(report.findings.filter(f => f.ratio < f.need - 0.05), 'text meets WCAG AA contrast').toEqual([]);
          expect(report.paleButtons, 'action buttons use a solid, full-strength fill').toEqual([]);
        }
      });
    }
  });
}
