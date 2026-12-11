// Runs after disposable WP + native Pods verification, using the generated lab session.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright-core');

async function check() {
  const cookies = JSON.parse(fs.readFileSync(0, 'utf8'));
  const browser = await chromium.launch({ headless: true });
  try {
    for (const width of [1280, 375]) {
      const context = await browser.newContext({ viewport: { width, height: 850 }, reducedMotion: 'reduce' });
      await context.addCookies(cookies);
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));
      await page.goto('http://127.0.0.1/wp-admin/admin.php?page=redux-pods-importer');
      const importUrl = await page.evaluate(() => window.RPI_CONFIG.urls.import);
      assert.equal(new URL(importUrl).origin, 'http://127.0.0.1');
      await page.goto(importUrl);
      const workspace = page.locator('#rpi-app');
      const proposed = 'Browser review ' + width;
      await workspace.locator('input[type=file]').setInputFiles({
        name: 'review.csv',
        mimeType: 'text/csv',
        buffer: Buffer.from('slug,attribute_02\ncampus-1,' + proposed + '\n')
      });
      await workspace.getByRole('button', { name: 'Upload and preview' }).click();
      await workspace.getByRole('button', { name: 'Continue to configuration' }).click();
      await workspace.getByLabel('Destination Pod', { exact: true }).selectOption('lab_campus');
      await workspace.getByLabel('Import strategy', { exact: true }).selectOption('update');
      await workspace.getByRole('button', { name: 'Continue to mapping' }).click();
      await workspace.getByRole('button', { name: 'Run validation' }).click();
      await workspace.getByRole('button', { name: 'Continue to import' }).waitFor();
      await workspace.getByRole('button', { name: 'Continue to import' }).click();
      const execute = workspace.getByRole('button', { name: 'Start import' });
      assert(await execute.isDisabled(), 'Confirmation gate');
      assert(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
        'Viewport overflow'
      );
      const approved = workspace.getByRole('checkbox', { name: /I have reviewed the validation results/ });
      await approved.focus();
      await page.keyboard.press('Space');
      await execute.click();
      await workspace.getByRole('heading', { name: 'Import complete' }).waitFor();
      await workspace.getByRole('link', { name: /campus-1/ }).waitFor();
      const pendingDownload = page.waitForEvent('download');
      await workspace.getByRole('button', { name: 'Download report' }).click();
      const report = await pendingDownload;
      assert.equal(report.suggestedFilename(), 'redux-import-report.csv');
      assert.match(fs.readFileSync(await report.path(), 'utf8'), /"campus-1".*"updated"/);
      assert.deepEqual(errors, [], 'Browser runtime errors');
      await context.close();
      console.log('PASS live WordPress six-step import, keyboard consent, update and report at ' + width + 'px');
    }
  } finally {
    await browser.close();
  }
}
check().catch((error) => {
  console.error(error.message);
  process.exitCode = 1;
});
