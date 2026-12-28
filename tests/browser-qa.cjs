'use strict';

const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const origin = process.env.WP_ORIGIN;
assert.equal(new URL(origin).hostname, '127.0.0.1', 'Only the disposable loopback WordPress site is allowed');
const fixture = JSON.parse(fs.readFileSync(process.env.FIXTURE_PATH, 'utf8'));
const artifacts = process.env.QA_ARTIFACTS;
fs.mkdirSync(artifacts, { recursive: true });
const viewports = [{ width: 1440, height: 1000 }, { width: 768, height: 1024 }, { width: 390, height: 844 }];
const slug = process.env.PLUGIN_SLUG;
const assetPrefix = '/wp-content/plugins/' + slug + '/';
const safeUrl = value => {
  try { const parsed = new URL(value); return parsed.origin + parsed.pathname; }
  catch { return String(value); }
};
const local = value => { try { return new URL(value).origin === origin; } catch { return false; }};
function wpEval(code) {
  return JSON.parse(execFileSync('wp', ['--path=' + process.env.WP_SITE, '--context=cli', 'eval', code], { encoding: 'utf8' }));
}
async function createPage(browser, size, label) {
  const context = await browser.newContext({ viewport: size, acceptDownloads: true, serviceWorkers: 'block' });
  await context.route('**/*', route => {
    const url = route.request().url();
    return local(url) || /^(data:|blob:|about:)/.test(url) ? route.continue() : route.abort('blockedbyclient');
  });
  await context.tracing.start({ screenshots: true, snapshots: true, sources: false });
  const page = await context.newPage();
  page.setDefaultTimeout(15000);
  const errors = [], warnings = [], requests = [], blocked = [], timings = [], audit = [];
  const cdp = await context.newCDPSession(page);
  const network = new Map();
  await Promise.all([cdp.send('Network.enable'), cdp.send('Runtime.enable'), cdp.send('Log.enable')]);
  cdp.on('Network.requestWillBeSent', e => {
    network.set(e.requestId, { url: e.request.url, type: e.type });
    requests.push({ url: safeUrl(e.request.url), type: e.type });
    if (!local(e.request.url) && !/^(data:|blob:|about:)/.test(e.request.url)) {
      blocked.push(safeUrl(e.request.url));
      const stack = e.initiator?.stack?.callFrames || [];
      if (stack.some(frame => frame.url.includes(assetPrefix))) errors.push('Plugin initiated external request: ' + safeUrl(e.request.url));
    }
  });
  cdp.on('Network.responseReceived', e => {
    if (local(e.response.url) && e.response.status >= 400) errors.push('HTTP ' + e.response.status + ' ' + safeUrl(e.response.url));
  });
  cdp.on('Network.loadingFailed', e => {
    const req = network.get(e.requestId);
    if (!req || !local(req.url)) return; // Explicitly blocked third parties are listed separately.
    if (e.canceled && !req.url.includes(assetPrefix)) { warnings.push('Navigation cancelled ' + safeUrl(req.url)); return; }
    errors.push('Network ' + e.errorText + ' ' + safeUrl(req.url));
  });
  cdp.on('Log.entryAdded', ({ entry }) => {
    if (entry.level === 'warning') warnings.push(entry.text);
    if (entry.level !== 'error') return;
    if (entry.source === 'network' && entry.url && !local(entry.url)) return;
    if (entry.source === 'network' && /ERR_ABORTED/.test(entry.text)) return;
    errors.push('DevTools ' + entry.text);
  });
  cdp.on('Runtime.exceptionThrown', e => errors.push('Runtime exception ' + (e.exceptionDetails.exception?.description || e.exceptionDetails.text)));
  page.on('pageerror', error => errors.push('Page error ' + error.message));
  page.on('crash', () => errors.push('Page crashed'));
  page.on('console', msg => {
    if (msg.type() === 'warning') warnings.push(msg.text());
    if (msg.type() === 'error' && !(!local(msg.location().url) && /ERR_BLOCKED_BY_CLIENT/.test(msg.text()))) errors.push('Console ' + msg.text());
  });
  async function inspect(selector, shot) {
    const root = page.locator(selector).first();
    await root.waitFor({ state: 'visible' });
    await page.waitForLoadState('load');
    const layout = await root.evaluate(el => {
      const rect = el.getBoundingClientRect();
      // The order header deliberately meets the metabox edges with negative 12px margins.
      const header = el.matches('.sefw') && el.querySelector('.sefw-header');
      const headerRect = header && header.getBoundingClientRect();
      const bleed = headerRect ? Math.max(0, Math.min(12, headerRect.right - rect.right)) : 0;
      return { width: el.clientWidth, scrollWidth: el.scrollWidth, viewport: innerWidth, right: Math.max(rect.right, headerRect?.right ?? rect.right), left: Math.min(rect.left, headerRect?.left ?? rect.left), bleed };
    });
    assert.ok(layout.width > 0 && layout.scrollWidth <= layout.width + layout.bleed + 3 && layout.right <= layout.viewport + 3 && layout.left >= -3,
      'Plugin layout overflows viewport: ' + JSON.stringify(layout));
    await page.addScriptTag({ path: require.resolve('axe-core/axe.min.js') });
    const result = await page.evaluate(async selector => {
      const out = await window.axe.run(selector, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } });
      return out.violations.map(v => ({ id: v.id, impact: v.impact, nodes: v.nodes.map(n => n.target) }));
    }, selector);
    audit.push({ shot, layout, violations: result });
    const perf = await page.evaluate(() => {
      const n = performance.getEntriesByType('navigation')[0];
      return n && { url: location.pathname, ttfbMs: n.responseStart, domMs: n.domContentLoadedEventEnd, loadMs: n.loadEventEnd, resources: performance.getEntriesByType('resource').length };
    });
    timings.push({ shot, ...perf });
    // Broad timeout budget catches broken/hanging pages without benchmarking a shared runner.
    assert.ok(perf && perf.loadMs > 0 && perf.loadMs < 15000, 'Page load exceeded 15s: ' + JSON.stringify(perf));
    await page.screenshot({ path: path.join(artifacts, label + '-' + shot + '.png'), fullPage: true });
    assert.deepEqual(result.filter(x => x.impact === 'critical' || x.impact === 'serious'), [], 'Serious accessibility violations');
  }
  async function finish() {
    await page.waitForTimeout(300);
    const report = { errors: [...new Set(errors)], warnings: [...new Set(warnings)], requests, intentionallyBlockedThirdParty: [...new Set(blocked)], timings, audit };
    fs.writeFileSync(path.join(artifacts, label + '.json'), JSON.stringify(report, null, 2));
    try { if (errors.length) await page.screenshot({ path: path.join(artifacts, label + '-error.png'), fullPage: true }); }
    finally {
      await context.tracing.stop({ path: path.join(artifacts, label + '-trace.zip') });
      await context.close();
    }
    assert.deepEqual([...new Set(errors)], [], 'Chromium DevTools failures: ' + label);
  }
  return { page, context, inspect, finish, requests };
}
async function login(page, username) {
  await page.goto(origin + '/wp-login.php');
  await page.locator('#user_login').fill(username);
  await page.locator('#user_pass').fill('ci-only-local-password');
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('#wp-submit').click()]);
  assert.ok(!page.url().includes('/wp-login.php'), 'Fixture login failed for ' + username);
}
async function goto(page, url) {
  const response = await page.goto(url, { waitUntil: 'load' });
  assert.ok(response && response.ok(), 'Unable to load ' + safeUrl(url));
}
async function checkSubscriber(browser, url, selector) {
  const ctx = await browser.newContext();
  await ctx.route('**/*', route => local(route.request().url()) ? route.continue() : route.abort('blockedbyclient'));
  try {
    const page = await ctx.newPage();
    await login(page, 'ci-subscriber');
    const response = await page.goto(url);
    assert.ok(response && [200, 403].includes(response.status()), 'Unexpected subscriber denial status');
    assert.equal(await page.locator(selector).count(), 0, 'Subscriber can see merchant-only content');
  } finally { await ctx.close(); }
}

const denied = ['SyntheticGiven', 'SyntheticFamily', '927 Fictional Street', 'fictional@example.test', '5035550109', '97299'];
const settings = origin + '/wp-admin/admin.php?page=wc-settings&tab=shipping_evidence';
function orderUrl(id) {
  return origin + (fixture.storage === 'hpos' ? '/wp-admin/admin.php?page=wc-orders&action=edit&id=' : '/wp-admin/post.php?action=edit&post=') + id;
}
function assertPrivacy(report) {
  denied.forEach(value => assert.ok(!report.includes(value), 'Private fixture value leaked: ' + value));
}
async function download(page, selector) {
  const [file] = await Promise.all([page.waitForEvent('download'), page.locator(selector).click()]);
  assert.equal(await file.failure(), null);
  return fs.readFileSync(await file.path(), 'utf8');
}
async function run(browser) {
  // WooCommerce's own HPOS editor can return a 500 denial for users with no order capability.
  // Verify the plugin's actual capability guard directly, and its browser settings permission separately.
  await checkSubscriber(browser, settings, '.sefw-settings');
  const deniedPanel = wpEval('$u=get_user_by("login","ci-subscriber"); wp_set_current_user($u->ID); ob_start(); SEFW_Admin::render_box(wc_get_order(' + fixture.orderId + ')); echo wp_json_encode(ob_get_clean());');
  assert.equal(deniedPanel, '', 'Subscriber received order evidence');
  for (const size of viewports) {
    const test = await createPage(browser, size, String(size.width));
    const { page, context, inspect, requests } = test;
    try {
      await context.grantPermissions(['clipboard-read', 'clipboard-write']);
      await login(page, 'ci-manager');
      await goto(page, settings);
      await inspect('.sefw-settings', 'settings');
      await page.selectOption('#sefw_postcode_preview', '2');
      await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('button[name=save]').click()]);
      assert.equal(await page.locator('#sefw_postcode_preview').inputValue(), '2', 'Settings save did not persist');
      await goto(page, orderUrl(fixture.orderId));
      await inspect('.sefw', 'order');
      assert.equal(await page.locator('.sefw h3').filter({ hasText: 'Fixture flat rate' }).count(), 1);
      const txt = await download(page, '.sefw-download-txt');
      assertPrivacy(txt);
      assert.ok(txt.includes('Fixture flat rate') && txt.includes('97***'));
      const json = await download(page, '.sefw-download-json');
      assertPrivacy(json);
      const report = JSON.parse(json);
      assert.equal(report.order_id, fixture.orderId);
      assert.equal(report.shipping_lines.length, 2);
      assert.equal(report.destination.postcode_preview.value, '97***');
      assert.ok(!('other_stored_data' in report));
      await page.locator('.sefw-include-other').check();
      const included = await download(page, '.sefw-download-json');
      assertPrivacy(included);
      assert.ok(Array.isArray(JSON.parse(included).other_stored_data));
      await page.locator('.sefw-copy-report').click();
      await page.locator('.sefw-report-status').filter({ hasText: 'Report copied.' }).waitFor();
      assertPrivacy(await page.evaluate(() => navigator.clipboard.readText()));
      await goto(page, orderUrl(fixture.emptyId));
      await page.locator('.sefw-empty').waitFor({ state: 'visible' });
      await inspect('.sefw', 'empty-order');
      requests.length = 0;
      await goto(page, origin + '/');
      assert.ok(!requests.some(req => req.url.includes(assetPrefix)), 'Shipping assets loaded on unrelated frontend');
      const after = wpEval('echo wp_json_encode(wc_get_order(' + fixture.orderId + ')->get_data());');
      // WooCommerce itself sets _edit_lock when a manager opens the HPOS editor.
      // Compare all business fields and every other metadata key; the CLI report check is fully strict.
      const businessData = order => ({ ...order, meta_data: order.meta_data.filter(meta => meta.key !== '_edit_lock') });
      assert.deepEqual(businessData(after), businessData(fixture.before), 'Read-only report changed the order');
    } catch (e) {
      await page.screenshot({ path: path.join(artifacts, size.width + '-failure.png'), fullPage: true }).catch(() => {});
      throw e;
    } finally { await test.finish(); }
  }
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  try { await run(browser); }
  finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
