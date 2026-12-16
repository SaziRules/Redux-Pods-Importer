// Runs after disposable WP + native Pods verification, using the generated lab session.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright-core');

async function check() {
  const account = JSON.parse(fs.readFileSync(0, 'utf8'));
  const browser = await chromium.launch({ headless: true });
  try {
    for (const width of [1280, 375]) {
      const mobile = width < 400;
      const context = await browser.newContext({
        viewport: { width, height: 850 }, reducedMotion:'reduce', isMobile:mobile, hasTouch:mobile
      });
      const page = await context.newPage();
      const origin = 'http://127.0.0.1';
      await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
      await page.goto(origin + '/wp-login.php');
      await page.locator('#user_login').fill(account.login);
      await page.locator('#user_pass').fill(account.password);
      await page.locator('#wp-submit').click();
      assert((await context.cookies(origin)).some(cookie => cookie.name.startsWith('wordpress_logged_in_')),
        'WordPress did not set a logged-in cookie for the disposable administrator');
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));
      let releaseStartup;
      const holdStartup = new Promise(resolve => { releaseStartup = resolve; });
      await page.route(url => url.pathname.endsWith('/redux-pods-importer/assets/app.js'), async route => {
        await holdStartup;
        await route.continue();
      }, {times:1});
      const response = await page.goto(origin + '/wp-admin/admin.php?page=redux-pods-importer', {waitUntil:'commit'});
      const startup = page.locator('#rpi-app .rpi-startup');
      try {
        await startup.waitFor({state:'visible'});
        await page.waitForFunction(() => getComputedStyle(document.querySelector('.rpi-startup')).display === 'grid');
        const mark = startup.locator('.rpi-startup-mark');
        const box = await mark.boundingBox();
        const region = await startup.boundingBox();
        assert(Math.abs(box.x + box.width/2 - region.x - region.width/2) < 2 &&
          Math.abs(box.y + box.height/2 - region.y - region.height/2) < 2, 'Startup mark is off center');
        assert.equal(await startup.getAttribute('role'), 'status');
        assert.equal((await startup.locator('.screen-reader-text').boundingBox()).width, 1);
        const animation = () => mark.evaluate(el => getComputedStyle(el,'::before').animationName);
        assert.equal(await animation(), 'none');
        await page.emulateMedia({reducedMotion:'no-preference'});
        assert.equal(await animation(), 'rpi-startup-turn');
        await page.emulateMedia({reducedMotion:'reduce'});
      } finally {
        releaseStartup();
      }
      await startup.waitFor({state:'detached'});
      const destination = new URL(page.url());
      const pageLabel = destination.pathname + ' (HTTP ' + response?.status() + ', ' + await page.title() + ')';
      assert(response?.ok() && destination.pathname === '/wp-admin/admin.php', 'Could not open Redux dashboard: ' + pageLabel);
      const importUrl = await page.evaluate(() => window.RPI_CONFIG?.urls?.import);
      assert(importUrl, 'Redux dashboard configuration missing: ' + pageLabel);
      assert.equal(new URL(importUrl).origin, 'http://127.0.0.1');
      const nativeMenu = page.locator('#adminmenu');
      const productMenu = nativeMenu.locator('#toplevel_page_redux-pods-importer');
      const entry = productMenu.locator('.wp-submenu a').filter({hasText:'Import / Update'});
      if (mobile) {
        // Core attaches the toggle on DOM ready, after the admin markup and localized configuration exist.
        await page.waitForFunction(() => window.jQuery?.('#adminmenu').data('wp-responsive') === 1);
        const toggle = page.locator('#wp-admin-bar-menu-toggle a');
        if (await toggle.getAttribute('aria-expanded') !== 'true') await toggle.tap();
        await page.locator('#wpwrap.wp-responsive-open #adminmenu').waitFor({state:'visible'});
        if (!await entry.isVisible()) await productMenu.locator(':scope > a.menu-top').tap();
      }
      await nativeMenu.waitFor({state:'visible'});
      assert.equal(new URL(await entry.getAttribute('href'), page.url()).href, importUrl);
      await entry.click();
      const workspace = page.locator('#rpi-app');
      const proposed = 'Browser review ' + width;
      const file = {
        name: 'review.csv', mimeType: 'text/csv',
        buffer: Buffer.from(mobile ? 'slug,attribute_02\ncampus-1,'+proposed+'\n' :
          'slug,attribute_02,unmapped\ncampus-1,'+proposed+','+'a'.repeat(600000)+'\n')
      };
      const parts=[];
      if (!mobile) {
        await page.route(url=>(url.searchParams.get('rest_route') || url.pathname).endsWith('/upload-part'),async route=>{
          const part=Number(new URL(route.request().url()).searchParams.get('part'));
          parts.push(part);
          if (parts.length!==1) return route.continue();
          const ack=await route.fetch();
          assert.equal(ack.status(),200);
          await route.abort('connectionreset');
        });
      }
      await workspace.locator('input[type=file]').setInputFiles(file);
      await workspace.getByRole('button', { name: 'Upload and preview' }).click();
      if (!mobile) {
        await workspace.getByRole('alert').filter({hasText:'resume'}).waitFor();
        await page.reload();
        await workspace.locator('input[type=file]').setInputFiles(file);
        await workspace.getByRole('button', { name: 'Upload and preview' }).click();
        await workspace.getByRole('button', { name: 'Continue to configuration' }).waitFor();
        assert.deepEqual(parts,[0,1,2]);
      }
      await workspace.getByRole('button', { name: 'Continue to configuration' }).click();
      await workspace.locator('input[type="radio"][value="lab_campus"]').check();
      await workspace.locator('input[type="radio"][value="update"]').check();
      await workspace.getByRole('button', { name: 'Continue to mapping' }).click();
      const source = workspace.getByRole('button', { name: 'Select CSV column attribute_02', exact: true });
      const target = workspace.getByRole('button', { name: 'Assign CSV column to attribute_02', exact: true });
      await workspace.getByLabel('Search fields', { exact: true }).fill('attribute_02');
      await source.focus();
      await page.keyboard.press('Enter');
      await target.focus();
      await page.keyboard.press('Enter');
      await workspace.getByRole('button', { name: 'Compact table', exact: true }).click();
      assert.equal(
        await workspace.getByLabel('CSV column for attribute_02', { exact: true }).inputValue(),
        'attribute_02'
      );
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
      const historyUrl=await page.evaluate(()=>window.RPI_CONFIG.urls.history);
      await page.goto(historyUrl);
      const saved=workspace.getByRole('row').filter({hasText:'review.csv'}).first();
      const controls=saved.locator('.rpi-history-actions > *');
      const labels=['Preview','Edit','Download','Delete'];
      for (const [index,tooltip] of labels.entries()) {
        const control=controls.nth(index);
        assert.equal(await control.getAttribute('data-tooltip'),tooltip);
        assert(await control.locator('svg[aria-hidden="true"] path').isVisible());
        if (!mobile) {
          await control.hover();
          assert.equal(await control.evaluate(el=>getComputedStyle(el,'::after').visibility),'visible');
        }
      }
      const ink=control=>control.evaluate(el=>getComputedStyle(el).color);
      await page.mouse.move(0,0);
      assert.equal(await ink(controls.nth(3)),await ink(controls.nth(0)));
      await page.evaluate(()=>Object.defineProperty(window,'showSaveFilePicker',{value:undefined,configurable:true}));
      const historyDownload=page.waitForEvent('download');
      await saved.getByRole('button',{name:'Download Pods package'}).click();
      const archive=await historyDownload;
      assert.equal(archive.suggestedFilename(),'lab_campus.pods.zip');
      const packageBytes=fs.readFileSync(await archive.path());
      assert(packageBytes.subarray(0,2).equals(Buffer.from('PK')) && packageBytes.includes(Buffer.from('pods.json')) && packageBytes.includes(Buffer.from('records/lab_campus.jsonl')));
      await saved.getByRole('button',{name:'Preview import'}).press('Enter');
      await workspace.getByRole('heading',{name:'Import details'}).waitFor();
      await workspace.getByRole('button',{name:'Back to history'}).click();
      await saved.getByRole('link',{name:'Edit import'}).click();
      const revisedName='Browser saved import '+width;
      await workspace.getByRole('textbox',{name:'Import name'}).fill(revisedName);
      await workspace.getByRole('button',{name:'Save name'}).click();
      await workspace.getByText('Import name saved.',{exact:true}).waitFor();
      await workspace.getByRole('button',{name:'Continue to mapping'}).click();
      await workspace.getByRole('button',{name:'Save import settings'}).click();
      await workspace.getByText('Import settings saved.',{exact:true}).waitFor();
      await page.goto(historyUrl);
      const renamed=workspace.getByRole('row').filter({hasText:revisedName});
      await renamed.getByRole('button',{name:'Delete import'}).click();
      const confirm=workspace.getByRole('button',{name:'Confirm delete'});
      assert(await confirm.isDisabled(),'History deletion missed explicit confirmation');
      await workspace.getByRole('checkbox',{name:/Permanently delete this import/}).check();
      await confirm.click();
      await workspace.getByRole('heading',{name:'Saved imports'}).waitFor();
      assert.equal(await renamed.count(),0,'Deleted import remained in history');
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
