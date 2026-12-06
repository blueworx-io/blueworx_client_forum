const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { loginAsAdmin, LAB_SCREEN } = require('./helpers');

// Small speed fixes: waste removed from every page without a customer seeing a difference.
//  - the two debug features are off unless somebody switches them on, and off on
//    sites an older release left them on
//  - the plugin's feature switches are one autoloaded setting
//  - the fitting-instructions check asks the DAM once a day per SKU, not once a view
//  - the image-worker script is answered before the rest of WordPress starts

const SUPPORT = path.resolve(__dirname, 'support', 'epi-test-speed-fixes.php');
const MU_DIR = path.resolve(__dirname, '..', '.wp-test', 'wp', 'wp-content', 'mu-plugins');
const MU_FILE = path.join(MU_DIR, path.basename(SUPPORT));

test.beforeAll(() => {
  fs.mkdirSync(MU_DIR, { recursive: true });
  fs.copyFileSync(SUPPORT, MU_FILE);
});

test.afterAll(() => {
  fs.rmSync(MU_FILE, { force: true });
});

async function api(page, method, route, params) {
  const nonce = await page.evaluate(() =>
    fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' }).then((r) =>
      r.text()
    )
  );
  const url = `/wp-json/epi-test/v1/${route}`;
  const res =
    method === 'POST'
      ? await page.request.post(url, { headers: { 'X-WP-Nonce': nonce }, data: params })
      : await page.request.get(url, { headers: { 'X-WP-Nonce': nonce }, params });
  expect(res.ok(), `${route}: ${res.status()}`).toBeTruthy();
  return res.json();
}

async function checked(page, id) {
  await page.goto(LAB_SCREEN);
  return page
    .locator(`#epi-lab-form input[name="epi_features[]"][value="${id}"]`)
    .isChecked();
}

test.describe('debug features', () => {
  test('are off on a site that never chose', async ({ page }) => {
    await loginAsAdmin(page);
    await api(page, 'POST', 'flags', {});

    expect(await checked(page, 'debug-log-user-role')).toBe(false);
    expect(await checked(page, 'debug-log-pricing')).toBe(false);
    // Other features keep their default of on.
    expect(await checked(page, 'epim-image-cache')).toBe(true);

    const html = await (await page.request.get('/')).text();
    expect(html).not.toContain('WordPress User Type');
  });

  test('are switched off on a site an older release left them on, once', async ({ page }) => {
    await loginAsAdmin(page);
    await api(page, 'POST', 'flags', {
      flags: JSON.stringify({ 'debug-log-user-role': true, 'debug-log-pricing': true, 'epim-image-cache': true }),
    });

    // The first page after the update switches them off...
    const html = await (await page.request.get('/')).text();
    expect(html).not.toContain('WordPress User Type');
    expect(await checked(page, 'debug-log-user-role')).toBe(false);
    expect(await checked(page, 'debug-log-pricing')).toBe(false);
    expect(await checked(page, 'epim-image-cache')).toBe(true);

    // ...and somebody who switches one back on keeps it.
    await page
      .locator('#epi-lab-form input[name="epi_features[]"][value="debug-log-user-role"]')
      .evaluate((box) => {
        box.checked = true;
      });
    await page.locator('.bw-savebar button[type="submit"]').click();
    await page.waitForURL(/updated=true/);
    expect(await checked(page, 'debug-log-user-role')).toBe(true);
    expect(await (await page.request.get('/')).text()).toContain('WordPress User Type');

    await api(page, 'POST', 'flags', {});
  });
});

test('the feature switches are stored as one autoloaded setting', async ({ page }) => {
  await loginAsAdmin(page);
  // As an older release stored it: not autoloaded. The next request after the
  // update moves it into the single autoload read.
  await api(page, 'POST', 'flags', { flags: JSON.stringify({ 'epim-image-cache': true }) });
  expect((await api(page, 'GET', 'flags-stored')).autoload).toMatch(/^(yes|on|auto-on)$/);

  // Saving keeps it that way.
  await page.goto(LAB_SCREEN);
  await page.locator('.bw-savebar button[type="submit"]').click();
  await page.waitForURL(/updated=true/);
  expect((await api(page, 'GET', 'flags-stored')).autoload).toMatch(/^(yes|on|auto-on)$/);

  await api(page, 'POST', 'flags', {});
});

test('a fitting-instructions sheet is looked up once, then remembered', async ({ page }) => {
  await loginAsAdmin(page);

  const found = await api(page, 'GET', 'fitting', { sku: 'good-1' });
  expect(found).toEqual({ first: true, second: true, asks: 1 });

  // A missing sheet is remembered too: no sheet is the usual answer.
  const missing = await api(page, 'GET', 'fitting', { sku: 'none-1' });
  expect(missing).toEqual({ first: false, second: false, asks: 1 });
});

test('the image worker script is answered before the rest of WordPress starts', async ({ request }) => {
  // The test support adds a header once WordPress's own start-up ("init") is
  // reached; a worker answered first never carries it.
  const other = await request.get('/wp-admin/admin-ajax.php?action=heartbeat');
  expect(other.headers()['x-epi-woke']).toBe('1');

  const res = await request.get('/wp-admin/admin-ajax.php?action=epi_image_cache_sw');
  expect(res.status()).toBe(200);
  expect(res.headers()['content-type']).toContain('javascript');
  expect(res.headers()['x-epi-woke']).toBeUndefined();
});
