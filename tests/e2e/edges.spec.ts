import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { noSidewaysScroll, signIn, watch } from './helpers';

test.describe('edge cases (owner)', () => {
  test.beforeEach(async ({ page }) => { await signIn(page, 'owner'); });

  test('publishing an event returns a real event and shows a durable success confirmation', async ({ page }) => {
    const problems = watch(page);
    const name = `QA publish ${Date.now()}`;
    const future = new Date();
    future.setDate(future.getDate() + 14);
    const date = future.toISOString().slice(0, 10);

    await page.addInitScript(() => {
      if (window.top !== window) return;
      localStorage.setItem('tica_consent_v1', JSON.stringify({ v: 1, at: new Date().toISOString(), p: false, a: false, m: false }));
    });
    await page.goto('/create', { waitUntil: 'networkidle' });
    await page.fill('#c-name', name);
    await page.click('#ce-next');

    await page.fill('#c-date', date);
    await page.fill('#c-time', '18:00');
    await page.fill('#c-venue', 'QA Test Hall');
    await page.selectOption('#c-state-sel', 'Lagos');
    await page.selectOption('#c-city-sel', 'Lagos');
    await page.click('#ce-next');

    await page.fill('#c-price', '500');
    await page.fill('#c-qty', '20');
    await page.check('.ce-early-on');
    await page.fill('.ce-teb', '600');
    const earlyEnd = new Date(future);
    earlyEnd.setDate(earlyEnd.getDate() - 2);
    await page.fill('.ce-tebe', earlyEnd.toISOString().slice(0, 16));
    await page.click('#ce-next');
    await expect(page.locator('.ce-field-error')).toContainText('below');
    await expect(page.locator('.ce-teb')).toHaveAttribute('aria-invalid', 'true');
    await page.fill('.ce-teb', '400');
    await expect(page.locator('.ce-field-error')).toBeHidden();
    await page.uncheck('.ce-early-on');
    await page.fill('#c-price', '0');
    await page.click('#ce-next');

    // A programme is optional and sits beside ticketing rather than replacing it.
    await page.check('#c-programme');
    await page.fill('.ce-person-name', 'Ada Test Speaker');
    await page.fill('.ce-person-role', 'Product lead');
    await page.fill('.ce-person-topic', 'Building welcoming event experiences');
    await page.click('#ce-add-agenda');
    await page.fill('.ce-agenda-title', 'Opening keynote');
    await page.selectOption('.ce-agenda-person', { label: 'Ada Test Speaker' });
    await page.fill('.ce-agenda-location', 'Main hall');

    // A flyer is optional: an organiser can publish now and add artwork later.
    await page.click('#ce-next');

    const responsePromise = page.waitForResponse((response) => response.url().endsWith('/tica-api/events') && response.request().method() === 'POST');
    await page.click('#ce-publish');
    const response = await responsePromise;
    const body = await response.json();
    expect(response.status(), JSON.stringify(body)).toBe(200);
    expect(body.event_id).toBeTruthy();
    expect(body.name).toBe(name);
    await expect(page.locator('#ce-success')).toBeVisible();
    await expect(page.locator('#ce-success-title')).toContainText(name);
    await expect(page.locator('#ce-success-manage')).toHaveAttribute('href', /\/dashboard\/events/);
    await page.goto(body.url, { waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { name: 'Featured speakers' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Ada Test Speaker' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Agenda' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Opening keynote' })).toBeVisible();
    await noSidewaysScroll(page);
    const publicPath = new URL(body.url, page.url()).pathname;
    const preview = await page.goto('/organizer' + publicPath + '/preview', { waitUntil: 'networkidle' });
    expect(preview?.status()).toBe(200);
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    await expect(page.getByText('Private preview', { exact: true })).toBeVisible();
    expect(problems).toEqual([]);
  });

  test('the city is picked from the chosen state, with a fallback for unlisted towns', async ({ page }) => {
    const problems = watch(page);
    await page.addInitScript(() => {
      if (window.top !== window) return;
      localStorage.setItem('tica_consent_v1', JSON.stringify({ v: 1, at: new Date().toISOString(), p: false, a: false, m: false }));
    });
    await page.goto('/create', { waitUntil: 'networkidle' });
    const fresh = page.locator('#ce-resume-no');
    if (await fresh.isVisible()) await fresh.click();
    await page.fill('#c-name', `QA city ${Date.now()}`);
    await page.click('#ce-next');

    await expect(page.locator('#c-city')).toBeHidden();
    await expect(page.locator('#c-city-sel')).toBeDisabled();
    await page.selectOption('#c-state-sel', 'Imo');
    await expect(page.locator('#c-city-sel option')).toContainText(['Choose a city', 'Owerri', 'Orlu']);
    await page.selectOption('#c-city-sel', 'Owerri');
    await expect(page.locator('#c-city')).toHaveValue('Owerri');
    await expect(page.locator('#c-state')).toHaveValue('Imo');

    await page.selectOption('#c-city-sel', '__other');
    await expect(page.locator('#c-city-other')).toBeVisible();
    await page.fill('#c-city-other', 'Nkwerre');
    await expect(page.locator('#c-city')).toHaveValue('Nkwerre');

    await page.selectOption('#c-country', 'Other');
    await expect(page.locator('#c-state-sel')).toBeHidden();
    await expect(page.locator('#c-city')).toBeVisible();
    await expect(page.locator('#c-state')).toBeVisible();
    expect(problems).toEqual([]);
  });

  test('an unfinished event is kept in the browser and comes back after a reload', async ({ page }) => {
    const problems = watch(page);
    const name = `QA unfinished ${Date.now()}`;
    await page.addInitScript(() => {
      if (window.top !== window) return;
      localStorage.setItem('tica_consent_v1', JSON.stringify({ v: 1, at: new Date().toISOString(), p: false, a: false, m: false }));
    });
    await page.goto('/create', { waitUntil: 'networkidle' });
    const fresh = page.locator('#ce-resume-no');
    if (await fresh.isVisible()) await fresh.click();

    await page.fill('#c-name', name);
    await page.click('#ce-next');
    const future = new Date();
    future.setDate(future.getDate() + 21);
    await page.fill('#c-date', future.toISOString().slice(0, 10));
    await page.fill('#c-time', '19:00');
    await page.fill('#c-venue', 'QA Draft Hall');
    await page.selectOption('#c-state-sel', 'Lagos');
    await page.selectOption('#c-city-sel', 'Lagos');
    await page.click('#ce-next');
    await page.fill('#c-price', '2500');
    await page.click('#ce-add');
    await page.locator('#ce-tiers > .ce-tier').nth(1).locator('input').first().fill('VIP');
    await page.waitForFunction(() => Object.keys(localStorage).some((k) => k.startsWith('tica_event_draft:')
      && (localStorage.getItem(k) || '').includes('VIP')));

    await page.reload({ waitUntil: 'networkidle' });
    await expect(page.locator('#ce-resume')).toContainText(name);
    await page.click('#ce-resume-go');
    await expect(page.locator('#ce-resume')).toHaveCount(0);
    await expect(page.locator('#ce-tix')).toBeVisible();
    await expect(page.locator('#c-price')).toHaveValue('2500');
    await expect(page.locator('#ce-tiers > .ce-tier')).toHaveCount(2);
    await expect(page.locator('#ce-tiers > .ce-tier').nth(1).locator('input').first()).toHaveValue('VIP');
    await page.click('#ce-back');
    await expect(page.locator('#c-venue')).toHaveValue('QA Draft Hall');
    await expect(page.locator('#c-city-sel')).toHaveValue('Lagos');
    await expect(page.locator('#c-time')).toHaveValue('19:00');
    await page.click('#ce-back');
    await expect(page.locator('#c-name')).toHaveValue(name);

    // Leaving with unsaved changes asks first.
    const asked = new Promise<string>((resolve) => page.once('dialog', (d) => { resolve(d.type()); d.dismiss(); }));
    await page.fill('#c-name', `${name} edited`);
    await page.close({ runBeforeUnload: true });
    expect(await asked).toBe('beforeunload');
    expect(problems).toEqual([]);
  });

  test('saving a draft clears the kept copy', async ({ page }) => {
    await page.addInitScript(() => {
      if (window.top !== window) return;
      localStorage.setItem('tica_consent_v1', JSON.stringify({ v: 1, at: new Date().toISOString(), p: false, a: false, m: false }));
    });
    await page.goto('/create', { waitUntil: 'networkidle' });
    const fresh = page.locator('#ce-resume-no');
    if (await fresh.isVisible()) await fresh.click();
    await page.fill('#c-name', `QA kept draft ${Date.now()}`);
    await page.waitForFunction(() => Object.keys(localStorage).some((k) => k.startsWith('tica_event_draft:')));
    await page.click('#ce-draft');
    await expect(page.locator('#ce-success')).toBeVisible({ timeout: 20_000 });
    expect(await page.evaluate(() => Object.keys(localStorage).filter((k) => k.startsWith('tica_event_draft:')).length)).toBe(0);
    await page.goto('/create', { waitUntil: 'networkidle' });
    await expect(page.locator('#ce-resume')).toHaveCount(0);
  });

  test('large event artwork is optimized before the request reaches hosting', async ({ page }) => {
    const sourceFlyer = fs.readFileSync(path.resolve('public/assets/front/images/favicon.png'));
    const largeFlyer = Buffer.concat([sourceFlyer, Buffer.alloc(6 * 1024 * 1024)]);
    let requestBytes = Number.POSITIVE_INFINITY;

    await page.addInitScript(() => {
      localStorage.setItem('tica_consent_v1', JSON.stringify({ v: 1, at: new Date().toISOString(), p: false, a: false, m: false }));
    });

    await page.route('**/tica-api/events', async (route) => {
      requestBytes = route.request().postDataBuffer()?.length ?? Number.POSITIVE_INFINITY;
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ event_id: 999999, name: 'QA large flyer', status: 'draft', redirect_url: '/dashboard/events' }),
      });
    });

    await page.goto('/create', { waitUntil: 'networkidle' });
    await page.fill('#c-name', 'QA large flyer');
    await page.locator('#c-flyer').setInputFiles({
      name: 'large-event-flyer.png',
      mimeType: 'image/png',
      buffer: largeFlyer,
    });
    await page.click('#ce-draft');

    await expect(page.locator('#ce-success')).toBeVisible();
    expect(requestBytes).toBeLessThan(4 * 1024 * 1024);
  });

  test('event action menu escapes the scrolling event card and stays on screen', async ({ page }) => {
    await page.goto('/dashboard/events');
    await page.evaluate(() => {
      const dashboard = (window as any).TICA_DATA.dashboard;
      dashboard.events = [{
        id: 999,
        name: 'QA action menu event',
        state: 'up',
        status: 'On sale',
        ts: Date.now() + 86_400_000,
        day: '16',
        mon: 'Nov',
        time: '6:00 PM',
        city: 'Lagos',
        venue: 'QA venue',
        mode: 'In person',
        payer: 'buyer',
        regMode: 'ticket',
        sold: 2,
        cap: 50,
        revenue: 5000,
        cur: { code: 'NGN', symbol: '₦', position: 'left' },
        slug: 'qa-action-menu-event/999',
        editUrl: '/create?event=999',
        registrationUrl: '',
        art: '',
      }];
    });
    await page.locator('#ev-q').fill('QA action menu event');
    const trigger = page.locator('#od-evlist .t-menu summary').first();
    await expect(trigger).toBeVisible();
    await trigger.click();

    const menu = page.locator('body > .t-menu__list.is-floating');
    await expect(menu).toBeVisible();
    await expect(menu.getByText('Manage sales and settings')).toBeVisible();
    const box = await menu.boundingBox();
    const viewport = page.viewportSize();
    expect(box).not.toBeNull();
    expect(viewport).not.toBeNull();
    expect(box!.x).toBeGreaterThanOrEqual(8);
    expect(box!.y).toBeGreaterThanOrEqual(8);
    expect(box!.x + box!.width).toBeLessThanOrEqual(viewport!.width - 8);
    expect(box!.y + box!.height).toBeLessThanOrEqual(viewport!.height - 8);

    await page.keyboard.press('Escape');
    await expect(menu).toHaveCount(0);
    await expect(trigger).toBeFocused();
  });

  test('a setting saves once on double-click and survives a reload', async ({ page }) => {
    await page.goto('/dashboard/settings');
    const sw = page.locator('[data-pref="daily_summary"]');
    const before = await sw.isChecked();
    const saves: number[] = [];
    page.on('request', (r) => { if (r.url().includes('/tica-api/organizer/prefs')) saves.push(1); });
    await sw.dblclick();
    await page.waitForTimeout(1500);
    expect(saves.length, 'each click saves at most once').toBeLessThanOrEqual(2);
    await page.reload();
    expect(await page.locator('[data-pref="daily_summary"]').isChecked()).toBe(before);
  });

  test('a photo over 3 MB is refused with an inline message', async ({ page }) => {
    await page.goto('/dashboard/settings');
    const big = path.join(os.tmpdir(), 'qa-big.jpg');
    fs.writeFileSync(big, Buffer.concat([Buffer.from([0xff, 0xd8, 0xff, 0xe0]), Buffer.alloc(3.5 * 1024 * 1024)]));
    await page.setInputFiles('#od-photo', big);
    await page.click('#od-prof [type="submit"]');
    await expect(page.locator('#od-prof')).toContainText(/3 MB|too large|smaller/i);
  });

  test('the wrong file type is refused before upload', async ({ page }) => {
    await page.goto('/dashboard/settings');
    await page.setInputFiles('#od-photo', { name: 'qa.txt', mimeType: 'text/plain', buffer: Buffer.from('nope') });
    await expect(page.locator('#od-prof')).toContainText(/JPG, PNG, WebP or GIF/);
  });

  test('an expired session sends you to log in instead of failing', async ({ page, context }) => {
    await page.goto('/dashboard/settings');
    await context.clearCookies();
    // Signed-out visitors to the dashboard land on log in or sign up (which links to log in).
    const problems = watch(page);
    const res = await page.goto('/dashboard/settings');
    expect(res?.status() ?? 0).toBeLessThan(500);
    expect(page.url()).toMatch(/login|signup/);
    expect(problems).toEqual([]);
  });

  test('pages stay usable on a slow network', async ({ page, context }) => {
    await context.route('**/tica-api/organizer/**', async (route) => { await new Promise((r) => setTimeout(r, 1500)); await route.continue(); });
    const problems = watch(page);
    await page.goto('/dashboard/orders');
    await expect(page.locator('#od-att')).toBeVisible();
    await page.waitForTimeout(2500);
    expect(problems).toEqual([]);
  });
});

test('a ₦100,000,000 balance and a very long name fit', async ({ page }) => {
  await signIn(page, 'rich');
  await page.goto('/dashboard/payouts');
  await expect(page.locator('#od-avail')).toContainText('100,000,000');
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(1);
});

test('"Continue with Google" stays hidden while Google sign-in is off', async ({ page }) => {
  await page.goto('/login');
  await expect(page.locator('[data-page="login"] [data-demo]')).toBeHidden();
});
