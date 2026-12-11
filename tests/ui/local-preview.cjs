/* Capture a signed-in LocalWP admin preview. The operator signs in in a fresh browser context. */
const { chromium } = require('@playwright/test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const origin = 'http://redux-labs.local';
const folder = process.env.RPI_SCREENSHOTS;
async function main() {
  if (!folder) throw Error('Set RPI_SCREENSHOTS to a local output directory.');
  fs.mkdirSync(folder, { recursive: true });
  const browser = await chromium.launch({ channel: process.env.RPI_BROWSER_CHANNEL, headless: false });
  try {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await context.route('**/*', (route) => {
      const url = new URL(route.request().url());
      return url.hostname === 'redux-labs.local' ? route.continue() : route.abort();
    });
    const page = await context.newPage();
    console.log('Sign in to Redux Labs in the opened browser. The test opens the six importer admin screens.');
    await page.goto(origin + '/wp-admin/admin.php?page=redux-pods-importer');
    await page.locator('#rpi-app').getByRole('heading', { level: 1 }).first().waitFor({ timeout: 180000 });
    const urls = await page.evaluate(() => window.RPI_CONFIG.urls);
    const menuLinks = await page
      .locator('#toplevel_page_redux-pods-importer .wp-submenu a')
      .evaluateAll((links) => links.map((a) => a.href));
    for (const url of Object.values(urls)) assert(menuLinks.includes(url), 'WordPress submenu missing ' + url);
    for (const width of [1280, 375]) {
      await page.setViewportSize({ width, height: 900 });
      for (const key of ['dashboard', 'import', 'explorer', 'history', 'settings', 'status']) {
        const href = new URL(urls[key], origin);
        if (href.hostname !== 'redux-labs.local') throw Error('Unexpected destination');
        await page.goto(href.href);
        await page.locator('#rpi-app').getByRole('heading', { level: 1 }).first().waitFor();
        const nativeMenu = page.locator('#adminmenuwrap');
        if (width > 782) {
          assert(await nativeMenu.isVisible(), 'Native WordPress sidebar is hidden');
          const menu = await nativeMenu.boundingBox();
          const app = await page.locator('#rpi-app').boundingBox();
          assert(app.x >= menu.x + menu.width - 1, 'Importer overlaps WordPress sidebar');
        } else {
          await page.locator('#wp-admin-bar-menu-toggle a').click();
          assert(await nativeMenu.isVisible(), 'WordPress mobile drawer is inaccessible');
          await page.locator('#wp-admin-bar-menu-toggle a').click();
        }
        if (key === 'import') {
          await page.getByRole('link', { name: 'Sample CSV' }).waitFor();
        }
        if (key === 'dashboard') {
          await page.waitForFunction(
            () =>
              document.querySelectorAll('#rpi-app dd').length === 3 &&
              [...document.querySelectorAll('#rpi-app dd')].every((el) => /^\d/.test(el.textContent))
          );
        }
        if (key === 'status') await page.locator('#rpi-app').getByText('Connected', { exact: true }).waitFor();
        assert(
          await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          'Viewport overflow'
        );
        await page.screenshot({ path: path.join(folder, 'localwp-' + width + '-' + key + '.png') });
      }
    }
    console.log('PASS signed-in LocalWP navigation, REST connection and responsive screens.');
  } finally {
    await browser.close();
  }
}
main().catch((err) => {
  console.error(err.message);
  process.exitCode = 1;
});
