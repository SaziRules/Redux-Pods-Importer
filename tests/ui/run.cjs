/* NODE_PATH can point at a separate test toolchain. Release assets have no npm dependency.
 * DOM: node tests/ui/run.cjs (requires jsdom, react, react-dom).
 * Browser: RPI_WP_ROOT=/path/to/wordpress node tests/ui/run.cjs --browser
 * (requires @playwright/test and installed Chromium; RPI_BROWSER_CHANNEL can select chrome).
 */
const fs = require('node:fs');
const path = require('node:path');
const app = fs.readFileSync(path.join(__dirname, '../../assets/app.js'), 'utf8');
const styles = fs.readFileSync(path.join(__dirname, '../../assets/app.css'), 'utf8');
const fixture = fs.readFileSync(path.join(__dirname, 'scenario.js'), 'utf8');
const site = 'https://rpi.test/';
const roots = [site + 'site/wp-json/redux-importer/v1/', site + 'site/?rest_route=%2Fredux-importer%2Fv1%2F'];
const html = '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><div id="rpi-app"></div>';

async function dom() {
  const {JSDOM} = require('jsdom');
  for (const root of roots) {
    const d = new JSDOM(html, {url: site, runScripts: 'outside-only', pretendToBeVisual: true});
    global.window = d.window;
    global.document = d.window.document;
    try {
      d.window.wp = {element: {...require('react'), ...require('react-dom/client')}};
      d.window.eval(fixture);
      const calls = d.window.rpiTest(root);
      d.window.eval(app);
      console.log('DOM', root, await d.window.rpiScenario(calls, false));
    } finally { d.window.close(); }
  }
}

async function browser() {
  const {chromium} = require('@playwright/test');
  const b = await chromium.launch({channel: process.env.RPI_BROWSER_CHANNEL});
  try {
    const vendor = path.join(process.env.RPI_WP_ROOT, 'wp-includes/js/dist/vendor');
    for (const [i, root] of roots.entries()) {
      const page = await b.newPage({viewport: {width: i ? 375 : 1280, height: 850}, reducedMotion: 'reduce'});
      await page.route('**/*', route => route.request().url() === site ? route.fulfill({contentType:'text/html',body:html}) : route.abort());
      await page.goto(site);
      await page.addStyleTag({content: styles});
      for (const name of ['react.min.js', 'react-dom.min.js']) await page.addScriptTag({path: path.join(vendor,name)});
      await page.evaluate(() => { window.wp = {element: {...window.React, ...window.ReactDOM}}; });
      await page.addScriptTag({content: fixture});
      await page.evaluate(root => {window.rpiCalls = window.rpiTest(root);}, root);
      await page.addScriptTag({content: app});
      console.log('Chromium', root, await page.evaluate(() => window.rpiScenario(window.rpiCalls, true)));
      await page.close();
    }
  } finally { await b.close(); }
}
(process.argv.includes('--browser') ? browser() : dom()).catch(error => { console.error(error); process.exitCode = 1; });
