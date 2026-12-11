// Runs inside the disposable WordPress network namespace with a generated lab session.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {chromium} = require('playwright-core');

async function check() {
  const cookies = JSON.parse(fs.readFileSync(0, 'utf8'));
  const browser = await chromium.launch({headless: true});
  try {
    for (const width of [1280, 375]) {
      const context = await browser.newContext({viewport: {width, height: 850}, reducedMotion: 'reduce'});
      await context.addCookies(cookies);
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.goto('http://127.0.0.1/wp-admin/admin.php?page=redux-pods-importer');
      const workspace = page.locator('#rpi-app');
      const input = workspace.getByRole('combobox', {name: 'Destination Pod'});
      await input.selectOption('lab_campus');
      const proposed = 'Browser review ' + width;
      await workspace.locator('input[type=file]').setInputFiles({
        name: 'review.csv', mimeType: 'text/csv',
        buffer: Buffer.from('slug,attribute_02\ncampus-1,' + proposed + '\n'),
      });
      await workspace.getByRole('button', {name: 'Continue to mapping'}).click();
      await workspace.getByRole('combobox', {name: 'Import strategy'}).selectOption('update');
      await workspace.getByRole('button', {name: 'Run preflight'}).click();
      await workspace.getByRole('heading', {name: 'Review planned changes'}).waitFor();
      const execute = workspace.getByRole('button', {name: 'Execute import'});
      assert(await execute.isDisabled(), 'Confirmation gate');
      await workspace.locator('details summary').first().click();
      await workspace.getByText(proposed, {exact: true}).waitFor();
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Viewport overflow');
      const approved = workspace.getByRole('checkbox', {name: /I have reviewed/});
      await approved.focus();
      await page.keyboard.press('Space');
      await execute.click();
      await workspace.getByRole('heading', {name: 'Import complete'}).waitFor();
      await workspace.getByRole('cell', {name: 'updated', exact: true}).waitFor();
      const download = page.waitForEvent('download');
      await workspace.getByRole('button', {name: 'Download report'}).click();
      const report = await download;
      assert.equal(report.suggestedFilename(), 'redux-import-report.csv');
      assert.match(fs.readFileSync(await report.path(), 'utf8'), /"campus-1".*"updated"/);
      assert.deepEqual(errors, [], 'Browser runtime errors');
      await context.close();
      console.log('PASS live WordPress admin upload, mapping, diff, keyboard approval, verified update and report at ' + width + 'px');
    }
  } finally {
    await browser.close();
  }
}
check().catch(error => { console.error(error.message); process.exitCode = 1; });
