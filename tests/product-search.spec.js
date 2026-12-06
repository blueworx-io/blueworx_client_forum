const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { loginAsAdmin } = require('./helpers');

// Forum's customers search by product code, and most product names don't
// contain the code, so a code search came back empty even for products on
// the shop. The site search now also matches the SKU, ignoring spaces, since
// some SKUs arrive from ePim with a stray space in them ("VSC-45577- SBRS").
//
// The harness has no WooCommerce, so a test-only mu-plugin gives it a bare
// product post type and a way to make a product with a SKU.

const SUPPORT = path.resolve(__dirname, 'support', 'epi-test-sku-search.php');
const MU_DIR = path.resolve(__dirname, '..', '.wp-test', 'wp', 'wp-content', 'mu-plugins');

test.beforeAll(() => {
  fs.mkdirSync(MU_DIR, { recursive: true });
  fs.copyFileSync(SUPPORT, path.join(MU_DIR, path.basename(SUPPORT)));
});

// Other specs count the products on the site, so take these away afterwards.
test.afterAll(async ({ browser }) => {
  const context = await browser.newContext();
  const page = await context.newPage();
  await loginAsAdmin(page);
  const nonce = await page.evaluate(() =>
    fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' }).then((r) =>
      r.text()
    )
  );
  const res = await page.request.post('/wp-json/epi-test/v1/sku-products-clear', {
    headers: { 'X-WP-Nonce': nonce },
  });
  expect(res.ok()).toBeTruthy();
  await context.close();
});

async function makeProduct(page, title, sku, password = '', parent = 0, extra = {}) {
  const nonce = await page.evaluate(() =>
    fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' }).then((r) =>
      r.text()
    )
  );
  const res = await page.request.post('/wp-json/epi-test/v1/sku-product', {
    headers: { 'X-WP-Nonce': nonce },
    data: { title, sku, password, parent, ...extra },
  });
  expect(res.ok()).toBeTruthy();
  return (await res.json()).id;
}

async function searchFor(page, term) {
  await page.goto(`/?s=${encodeURIComponent(term)}`, { waitUntil: 'domcontentloaded' });
  return page.locator('body');
}

test('site search finds a product by its SKU, ignoring stray spaces', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const code = `TST-${stamp}`;
  const plain = `Kinetic grid switch ${stamp}`;
  const spaced = `Hugo diner pendant ${stamp}`;

  await makeProduct(page, plain, code);
  await makeProduct(page, spaced, `${code}- SBRS`);

  // The code alone finds both: the name holds no code at all.
  let body = await searchFor(page, code);
  await expect(body).toContainText(plain);
  await expect(body).toContainText(spaced);

  // Typed as it should read, the full code still finds the one with a space in it,
  // and only that one.
  body = await searchFor(page, `${code}-SBRS`);
  await expect(body).toContainText(spaced);
  await expect(body).not.toContainText(plain);

  // Searching by name still works as before.
  body = await searchFor(page, plain);
  await expect(body).toContainText(plain);

  // A code nothing has finds nothing.
  body = await searchFor(page, `NOPE-${stamp}`);
  await expect(body).not.toContainText(plain);
  await expect(body).not.toContainText(spaced);
});

// The product-code search used to compare every product's SKU, spaces stripped,
// inside the text search itself, so no index could be used and every search read
// every product (130-333 s on the live shop). It now finds the matching product
// ids first, from WooCommerce's indexed SKU table, and the text search only
// carries that short list. The harness is too small to show the time, so these
// check the query WordPress ran.
async function searchSql(page, term) {
  const res = await page.goto(`/?s=${encodeURIComponent(term)}`, { waitUntil: 'domcontentloaded' });
  return {
    sql: res.headers()['x-epi-test-search-sql'] || '',
    scans: Number(res.headers()['x-epi-test-sku-scans']),
    lookupIndexed: Number(res.headers()['x-epi-test-lookup-indexed']),
    lookupUnindexed: Number(res.headers()['x-epi-test-lookup-unindexed']),
    body: page.locator('body'),
  };
}

test('a code search does not scan every product SKU', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const code = `SQL-${stamp}`;
  const name = `Indexed lookup lamp ${stamp}`;
  const id = await makeProduct(page, name, code);

  const { sql, body } = await searchSql(page, code);
  await expect(body).toContainText(name);

  // The query ran, and carries the product id itself, not a sub-query over all SKUs.
  expect(sql).not.toBe('');
  expect(sql).not.toMatch(/REPLACE\s*\(/i);
  expect(sql).not.toMatch(/_sku/);
  expect(sql).not.toMatch(/SELECT\s+IF\s*\(/i);
  expect(sql).toMatch(new RegExp(`ID IN \\(\\s*${id}\\s*\\)`));
});

test('a code search finds the start of a code first, then the middle, then one with a stray space', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8); // names must not hold the code
  const start = `${stamp}-AAA`;
  const middle = `ZN-${stamp}-BBB`;
  const spaced = `SP-${stamp}- CCC`;
  const startName = `Starts-with lamp q${tag}`;
  const middleName = `Contains lamp q${tag}`;
  const spacedName = `Spaced lamp q${tag}`;
  await makeProduct(page, startName, start);
  await makeProduct(page, middleName, middle);
  await makeProduct(page, spacedName, spaced);

  // A code that starts with the search is the answer; products that only hold
  // it in the middle are not mixed in.
  let { body } = await searchSql(page, String(stamp));
  await expect(body).toContainText(startName);
  await expect(body).not.toContainText(middleName);

  // Nothing starts with it, so look inside the codes.
  ({ body } = await searchSql(page, `N-${stamp}-BBB`));
  await expect(body).toContainText(middleName);

  // The typed code has no space, the stored one does.
  ({ body } = await searchSql(page, `SP-${stamp}-CCC`));
  await expect(body).toContainText(spacedName);
});

// Cloudways' slow-pages report (1-2 Dec) showed "Cul-45729" and "ZN-29179-BLK"
// taking 320 s and up to 60 s. Those are letters-digits-dashes codes, typed in
// a different case from the stored code. They must take the same indexed path
// as any other code, and find their product.
test('a mixed-case letters-digits-dashes code search uses the indexed lookup and finds the product', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = String(Date.now()).slice(-8);
  const tag = Math.random().toString(36).slice(2, 8);
  const plainName = `Culinary pendant q${tag}`;
  const fullName = `Zinc wall light q${tag}`;
  const plainId = await makeProduct(page, plainName, `CUL-${stamp}`);
  const fullId = await makeProduct(page, fullName, `ZN-${stamp}-BLK`);

  let { sql, scans, lookupIndexed, lookupUnindexed, body } = await searchSql(page, `Cul-${stamp}`);
  await expect(body).toContainText(plainName);
  expect(scans).toBe(0); // the indexed lookup answered; the products' own SKUs were not scanned
  // The lookup was read, and only by the start of the code, which its sku index can serve.
  expect(lookupIndexed).toBeGreaterThan(0);
  expect(lookupUnindexed).toBe(0);
  expect(sql).toMatch(new RegExp(`ID IN \\(\\s*${plainId}\\s*\\)`));
  expect(sql).not.toMatch(/REPLACE\s*\(|_sku/i);

  ({ sql, scans, lookupIndexed, lookupUnindexed, body } = await searchSql(page, `zn-${stamp}-blk`));
  await expect(body).toContainText(fullName);
  expect(scans).toBe(0);
  expect(lookupIndexed).toBeGreaterThan(0);
  expect(lookupUnindexed).toBe(0);
  expect(sql).toMatch(new RegExp(`ID IN \\(\\s*${fullId}\\s*\\)`));
  expect(sql).not.toMatch(/REPLACE\s*\(|_sku/i);
});

test('a variation SKU finds its parent product', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const name = `Parent lamp ${stamp}`;
  const parent = await makeProduct(page, name, `PAR-${stamp}`);
  await makeProduct(page, `Variation ${stamp}`, `VAR-${stamp}`, '', parent);

  const { body } = await searchSql(page, `VAR-${stamp}`);
  await expect(body).toContainText(name);
});

test('a code search ignores spaces even when other codes start with what was typed', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const plainName = `Plain lamp q${tag}`;
  const spacedName = `Stray space lamp q${tag}`;
  await makeProduct(page, plainName, `MIX-${stamp}-SWH`);
  await makeProduct(page, spacedName, `MIX-${stamp}- SBRS`);

  // One code starts with the search as typed, the other only once its space is ignored.
  const { body } = await searchSql(page, `MIX-${stamp}-S`);
  await expect(body).toContainText(plainName);
  await expect(body).toContainText(spacedName);
});

test('products that are trashed or drafts do not take a place in the code lookup', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const code = `STA-${stamp}`;
  const live = await makeProduct(page, `Live lamp ${stamp}`, `${code}-1`);
  await makeProduct(page, `Trashed lamp ${stamp}`, `${code}-2`, '', 0, { status: 'trash' });
  await makeProduct(page, `Draft lamp ${stamp}`, `${code}-3`, '', 0, { status: 'draft' });

  // The list holds only the live product, so the trashed and draft ones are out.
  const { sql } = await searchSql(page, code);
  expect(sql).toMatch(new RegExp(`ID IN \\(\\s*${live}\\s*\\)`));
});

test('a code with a leading space is found by a start-of-code search', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const plainName = `Tight code lamp q${tag}`;
  const spacedName = `Leading space lamp q${tag}`;
  await makeProduct(page, plainName, `LEAD${stamp}-1`);
  await makeProduct(page, spacedName, ` LEAD${stamp}-2`);

  const { body } = await searchSql(page, `LEAD${stamp}`);
  await expect(body).toContainText(plainName);
  await expect(body).toContainText(spacedName);
});

test('a code with many leading spaces is found by a start-of-code search', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const plainName = `Plain start lamp q${tag}`;
  const spacedName = `Three spaces lamp q${tag}`;
  await makeProduct(page, plainName, `MANY${stamp}-1`);
  await makeProduct(page, spacedName, `   MANY${stamp}-2`);

  const { body } = await searchSql(page, `MANY${stamp}`);
  await expect(body).toContainText(plainName);
  await expect(body).toContainText(spacedName);
});

test('a product hidden from search in the catalog does not hide products that contain the code', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const shownName = `Catalog shown lamp q${tag}`;
  await makeProduct(page, `Catalog hidden lamp q${tag}`, `CAT-${stamp}-1`, '', 0, { hidden_from_search: true });
  const shown = await makeProduct(page, shownName, `X-CAT-${stamp}`);

  const { sql, body } = await searchSql(page, `CAT-${stamp}`);
  await expect(body).toContainText(shownName);
  expect(sql).toMatch(new RegExp(`ID IN \\(\\s*${shown}\\s*\\)`));
});

test('an out-of-stock product the shop hides does not hide products that contain the code', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const shownName = `In stock lamp q${tag}`;
  await makeProduct(page, `Sold out lamp q${tag}`, `STK-${stamp}-1`, '', 0, { out_of_stock: true, hide_out_of_stock: true, change_visibility_slug: true });
  const shown = await makeProduct(page, shownName, `X-STK-${stamp}`);

  const { sql, body } = await searchSql(page, `STK-${stamp}`);
  await expect(body).toContainText(shownName);
  expect(sql).toMatch(new RegExp(`ID IN \\(\\s*${shown}\\s*\\)`));
});

test('an author can find their own private product by its code', async ({ page, browser }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const login = `epiauthor${stamp}`;
  const nonce = await page.evaluate(() =>
    fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' }).then((r) =>
      r.text()
    )
  );
  const res = await page.request.post('/wp-json/epi-test/v1/sku-author', {
    headers: { 'X-WP-Nonce': nonce },
    data: { login, password: 'author-pw-' + stamp },
  });
  expect(res.ok()).toBeTruthy();
  const authorId = (await res.json()).id;

  const mine = `My private lamp ${stamp}`;
  await makeProduct(page, mine, `OWN-${stamp}`, '', 0, { status: 'private', author: authorId });

  const context = await browser.newContext();
  const authorPage = await context.newPage();
  await authorPage.goto('/wp-login.php');
  await authorPage.fill('#user_login', login);
  await authorPage.fill('#user_pass', 'author-pw-' + stamp);
  await authorPage.click('#wp-submit');
  await authorPage.waitForURL(/wp-admin/);

  const { body } = await searchSql(authorPage, `OWN-${stamp}`);
  await expect(body).toContainText(mine);
  await context.close();
});

test('a lookup row for an old SKU is checked against the product current SKU', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const staleName = `Renumbered lamp q${tag}`;
  const currentName = `Current owner lamp q${tag}`;
  // The lookup table still says OLD for the first product, whose SKU is now NEW.
  await makeProduct(page, staleName, `NEW-${stamp}`, '', 0, { lookup_sku: `OLD-${stamp}` });
  await makeProduct(page, currentName, `OLD-${stamp}`);

  const { body } = await searchSql(page, `OLD-${stamp}`);
  await expect(body).toContainText(currentName);
  await expect(body).not.toContainText(staleName);
});

test('a hidden product that starts with the code does not hide products that contain it', async ({ page, browser }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const hiddenName = `Locked lamp q${tag}`;
  const shownName = `Shown lamp q${tag}`;
  await makeProduct(page, hiddenName, `HID-${stamp}-1`, 'secret');
  await makeProduct(page, shownName, `X-HID-${stamp}`);

  const visitor = await browser.newContext();
  const visitorPage = await visitor.newPage();
  const { body } = await searchSql(visitorPage, `HID-${stamp}`);
  await expect(body).toContainText(shownName);
  await expect(body).not.toContainText(hiddenName);
  await visitor.close();
});

test('a code search still finds products when the shop lookup table is missing', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const name = `No lookup table lamp ${stamp}`;
  await makeProduct(page, name, `NLT-${stamp}`, '', 0, { without_lookup_table: true });

  // The page does not fail, and the SKU is found from the product's own data.
  const { body } = await searchSql(page, `NLT-${stamp}`);
  await expect(body).toContainText(name);
});

test('a code search still finds a product the shop lookup table has not caught up with', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const name = `Stale lookup lamp ${stamp}`;
  const code = `STL-${stamp}`;
  // The lookup table exists but has no row for this product, as after an import
  // that wrote the product's data without updating the table.
  await makeProduct(page, name, code, '', 0, { skip_lookup_row: true });

  // The lookup finds nothing, so the search falls back to the product's own SKU.
  const { body } = await searchSql(page, code);
  await expect(body).toContainText(name);
});

// A search must not read through the products more than once, and a search that
// finds nothing is the case that used to read them twice (the lookup table, then
// the products' own SKUs). That doubled the slowness this fix is about.
test('a search that finds nothing scans the products only once', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  await makeProduct(page, `Scan count lamp ${stamp}`, `SCN-${stamp}`);

  const res = await page.goto(`/?s=${encodeURIComponent(`NOPE-${stamp}`)}`, { waitUntil: 'domcontentloaded' });
  expect(Number(res.headers()['x-epi-test-sku-scans'])).toBe(1);
});

// The lookup table can be out of date. A product it has no row for, whose own
// SKU starts with the search, must win over one that merely contains it.
test('a partial match is not accepted before the products current SKUs are checked', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const code = `PRT-${stamp}`;
  const startsName = `Starts but not in lookup lamp q${tag}`;
  const containsName = `Contains and in lookup lamp q${tag}`;
  await makeProduct(page, containsName, `X-${code}`);
  await makeProduct(page, startsName, `${code}-1`, '', 0, { skip_lookup_row: true });

  const { body } = await searchSql(page, code);
  await expect(body).toContainText(startsName);
  await expect(body).not.toContainText(containsName);
});

// WooCommerce has its own lookup for the ids of its visibility terms, which the
// search must use rather than finding the terms by name itself.
test('the code search asks WooCommerce for its product visibility term ids', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  await makeProduct(page, `Visibility ids lamp ${stamp}`, `VIS-${stamp}`);

  const res = await page.goto(`/?s=${encodeURIComponent(`VIS-${stamp}`)}`, { waitUntil: 'domcontentloaded' });
  expect(Number(res.headers()['x-epi-test-visibility-calls'])).toBeGreaterThanOrEqual(1);
});

// A spec that renames WooCommerce's out-of-stock term must leave it as it found it.
test('cleanup puts the out-of-stock term slug back', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  await makeProduct(page, `Slug restore lamp ${stamp}`, `SLG-${stamp}`, '', 0, { out_of_stock: true, change_visibility_slug: true });

  const nonce = await page.evaluate(() =>
    fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' }).then((r) =>
      r.text()
    )
  );
  const res = await page.request.post('/wp-json/epi-test/v1/sku-products-clear', {
    headers: { 'X-WP-Nonce': nonce },
  });
  expect(res.ok()).toBeTruthy();
  expect((await res.json()).outofstock_slug).toBe('outofstock');
});

// A category-filtered search (?s=code&epi_test_cat=slug) is narrowed by WordPress
// afterwards, so a product in another category that starts with the code must not
// push out a product inside the category that holds it.
test('a code search inside a category is not emptied by a product in another category', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const code = `CTG-${stamp}`;
  const slug = `cat-${stamp}`;
  const outsideName = `Outside category lamp q${tag}`;
  const insideName = `Inside category lamp q${tag}`;
  await makeProduct(page, outsideName, `${code}-1`, '', 0, { category: `other-${stamp}` });
  await makeProduct(page, insideName, `X-${code}`, '', 0, { category: slug });

  await page.goto(`/?s=${encodeURIComponent(code)}&epi_test_cat=${slug}`, { waitUntil: 'domcontentloaded' });
  const body = page.locator('body');
  await expect(body).toContainText(insideName);
  await expect(body).not.toContainText(outsideName);
});

// The same, when a theme or plugin adds the category while the query is being set up.
test('a code search is not emptied by a category filter added during query setup', async ({ page }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const tag = Math.random().toString(36).slice(2, 8);
  const code = `LTE-${stamp}`;
  const slug = `late-${stamp}`;
  const outsideName = `Late outside lamp q${tag}`;
  const insideName = `Late inside lamp q${tag}`;
  await makeProduct(page, outsideName, `${code}-1`, '', 0, { category: `late-other-${stamp}` });
  await makeProduct(page, insideName, `X-${code}`, '', 0, { category: slug });

  await page.goto(`/?s=${encodeURIComponent(code)}&epi_test_late_cat=${slug}`, { waitUntil: 'domcontentloaded' });
  const body = page.locator('body');
  await expect(body).toContainText(insideName);
  await expect(body).not.toContainText(outsideName);
});

test('a code search does not show password-protected products to visitors', async ({ page, browser }) => {
  await loginAsAdmin(page);

  const stamp = Date.now();
  const code = `PWD-${stamp}`;
  const name = `Private switch ${stamp}`;
  await makeProduct(page, name, code, 'secret');

  // WordPress hides password-protected posts from logged-out searches; a SKU
  // match must not get round that.
  const visitor = await browser.newContext();
  const guest = await visitor.newPage();
  await guest.goto(`/?s=${encodeURIComponent(code)}`, { waitUntil: 'domcontentloaded' });
  await expect(guest.locator('body')).not.toContainText(name);
  await visitor.close();
});

// The card markup each listing really uses on the live site: WooCommerce's loop
// on shop and category pages, and the theme's (UiCore) post cards on search.
const CARDS = {
  'shop and category': '<h2 class="woocommerce-loop-product__title">%s</h2>',
  search: '<h4 class="uicore-post-title"><span>%s</span></h4>',
};

for (const [where, markup] of Object.entries(CARDS)) {
  test(`long product names wrap inside their card on ${where} pages`, async ({ page }) => {
    await page.goto('/', { waitUntil: 'domcontentloaded' });

    // A card narrow like the real grid, holding a name with a long run of
    // letters and no spaces, as ePim sends some.
    const overflow = await page.evaluate((html) => {
      const card = document.createElement('div');
      card.style.width = '180px';
      card.innerHTML = html.replace('%s', '6Pin 12mm StriptoWiretoStripConnector/15cm 22 AWG wire');
      document.body.appendChild(card);
      const title = card.firstElementChild;
      return title.scrollWidth - title.clientWidth;
    }, markup);

    expect(overflow).toBeLessThanOrEqual(0);
  });
}
