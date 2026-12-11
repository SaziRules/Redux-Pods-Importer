// Run from the Redux Labs Site Shell with the test-only @playwright/test dependency available.
const assert = require('node:assert/strict');
const { randomUUID } = require('node:crypto');
const { chromium } = require('@playwright/test');
const origin = 'http://redux-labs.local';
const admin = origin + '/wp-admin/admin.php?page=';
const vendorPage = 'com.smackcoders.csvimporternew.menu';

async function inspectReference(page) {
  await page.goto(admin + vendorPage);
  await page.locator('#wpcontent').waitFor();
  const terms = ['Upload', 'Desktop', 'Local', 'Browse', 'URL', 'FTP', 'SFTP', 'Google Sheets',
    'Dropbox', 'OneDrive', 'Database', 'Import', 'Update', 'Export', 'Mapping', 'Templates',
    'Schedule', 'History', 'Manager', 'Settings', 'Support', 'Pro'];
  const content = page.locator('#wpbody-content');
  await content.getByText(/Upload|Import\/Update|Select a file/i).first().waitFor({timeout:20000});
  const links = await page.locator('#adminmenu li.wp-has-current-submenu .wp-submenu a').evaluateAll(nodes =>
    nodes.map(node => node.href).filter(href => {
      const url = new URL(href);
      return url.origin === location.origin && url.pathname.endsWith('/wp-admin/admin.php') &&
        [...url.searchParams.keys()].every(key => key === 'page') && /smackcoders|ultimate.csv.importer/i.test(url.searchParams.get('page') || '');
    }));
  const observed = [];
  for (const url of [...new Set([admin + vendorPage, ...links])].slice(0, 10)) {
    if (page.url() !== url) await page.goto(url);
    await page.locator('#wpbody-content').waitFor();
    const words = await content.innerText();
    observed.push({page: new URL(url).searchParams.get('page'),
      controls: terms.filter(term => new RegExp('\\b' + term + '\\b', 'i').test(words))});
  }
  return observed;
}

async function inspectRedux(page) {
  await page.goto(admin + 'redux-pods-importer-import');
  const app = page.locator('#rpi-app');
  await app.getByRole('heading', {name:'Import & update data'}).waitFor();
  const route = await page.evaluate(() => {
    const base = new URL(window.RPI_CONFIG.root);
    if (base.origin !== location.origin) throw new Error('Unexpected REST origin');
    return base.href;
  });
  function endpoint(path) {
    const url = new URL(route);
    if (url.searchParams.has('rest_route')) url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/$/, '') + '/' + path);
    else url.pathname = url.pathname.replace(/\/$/, '') + '/' + path;
    return url.href;
  }
  const auth = await page.evaluate(async url => {
    const denied = await fetch(url, {headers:{'X-WP-Nonce':'invalid'}});
    const allowed = await fetch(url, {headers:{'X-WP-Nonce':window.RPI_CONFIG.nonce}});
    if (!allowed.ok) throw new Error('Authorized discovery failed');
    return {denied:denied.status, pods:(await allowed.json()).map(p => p.name)};
  }, endpoint('pods'));
  assert([401,403].includes(auth.denied) && auth.pods.length > 0, 'REST permissions or discovery failed');
  const requestFor = path => page.waitForResponse(r => r.url() === endpoint(path) && r.request().method() === 'POST');
  const file = {name:'synthetic.tsv',mimeType:'text/tab-separated-values',
    buffer:Buffer.from('post_name\tpost_title\nrpi-preview-' + randomUUID() + '\tSynthetic workflow check\n')};
  await app.locator('input[type=file]').setInputFiles(file);
  const uploaded = requestFor('upload');
  await app.getByRole('button',{name:'Upload and preview'}).click();
  const source = await (await uploaded).json();
  assert(source.token && source.format === 'tsv' && source.count === 1, 'Live multipart TSV upload failed');
  try {
    await app.getByRole('button',{name:'Continue to configuration'}).click();
    await app.locator('input[type=radio][value=update]').check();
    await app.locator('input[type=radio][value=' + JSON.stringify(auth.pods[0]) + ']').check();
    await app.getByRole('button',{name:'Continue to mapping'}).click();
    await app.getByRole('button',{name:'Compact table'}).click();
    const validation = requestFor('preflight');
    await app.getByRole('button',{name:'Run validation'}).click();
    const review = await (await validation).json();
    assert(review.review_hash && !review.token && review.counts.skip === 1 && !review.blocked, 'Expected one read-only skip');
    return {discovered:auth.pods.length, invalid_nonce_status:auth.denied,
      uploaded_rows:source.count, reviewed_skips:review.counts.skip};
  } finally {
    const discarded = await page.evaluate(async ({url,token}) => (await fetch(url, {method:'POST',
      headers:{'X-WP-Nonce':window.RPI_CONFIG.nonce, 'Content-Type':'application/json'},
      body:JSON.stringify({token})})).ok, {url:endpoint('discard'),token:source.token});
    assert(discarded, 'Source session cleanup failed');
  }
}

(async () => {
  const browser = await chromium.launch({channel:process.env.RPI_BROWSER_CHANNEL || 'chrome',headless:false});
  try {
    const context = await browser.newContext({serviceWorkers:'block'});
    await context.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
    const page = await context.newPage();
    console.log('Sign in to Redux Labs in the opened Chrome window. The check uses one synthetic TSV and stops after validation.');
    await page.goto(admin + 'redux-pods-importer-import');
    await page.locator('#rpi-app h1').waitFor({timeout:180000});
    console.log('Redux', JSON.stringify(await inspectRedux(page)));
    console.log('Ultimate CSV Importer', JSON.stringify(await inspectReference(page)));
  } finally { await browser.close(); }
})().catch(error => { console.error(error.message); process.exitCode=1; });
