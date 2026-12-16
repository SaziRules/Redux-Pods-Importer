/* Test assets and fixtures are excluded from the WordPress plugin ZIP. */
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const assets = process.env.RPI_UI_ASSETS || path.resolve(__dirname, '../../assets');
const wizardAssets = process.env.RPI_WIZARD_ASSETS || assets;
const wp = process.env.RPI_WP_ROOT;
const shots = process.env.RPI_SCREENSHOTS;
const allSections = ['dashboard', 'import', 'explorer', 'history', 'settings', 'status'];
const sectionFilter = process.env.RPI_TEST_SECTION;
if (sectionFilter && !allSections.includes(sectionFilter)) throw Error('Unknown admin screen: ' + sectionFilter);
const sections = sectionFilter ? [sectionFilter] : allSections;
const origin = 'https://fixture.invalid';
const roots = [origin + '/site/wp-json/redux-importer/v1/', origin + '/site/?rest_route=%2Fredux-importer%2Fv1%2F'];
const screens = [
  { width: 1280, root: roots[0] },
  { width: 820, root: roots[0] },
  { width: 375, root: roots[1] }
];
const read = (file) => fs.readFileSync(file, 'utf8');
const script = (contents) => '<script>' + contents.replace(/<\/script/gi, '<\\/script') + '</script>';
if (!wp) throw Error('Set RPI_WP_ROOT to an installed WordPress public directory.');

const assetTypes = {
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.png': 'image/png',
  '.gif': 'image/gif',
  '.woff2': 'font/woff2',
  '.woff': 'font/woff',
  '.ttf': 'font/ttf',
  '.eot': 'application/vnd.ms-fontobject'
};

function inlineStylesheet(file) {
  // Inline file-relative plugin and WordPress media. Existing data URLs are already self-contained.
  const localUrl = /url\(\s*(['"]?)([.\w/-]+\.[\w]+)(?:[?#][^\s)'"]*)?\1\s*\)/gi;
  const css = read(file).replace(localUrl, (url, quote, relative) => {
    const mime = assetTypes[path.extname(relative).toLowerCase()];
    if (!mime || relative.startsWith('/')) return url;
    const data = fs.readFileSync(path.resolve(path.dirname(file), relative));
    return 'url("data:' + mime + ';base64,' + data.toString('base64') + '")';
  });
  return '<style>' + css + '</style>';
}

const adminScheme = path.join(wp, 'wp-includes/css/dist/base-styles/admin-schemes.min.css');
const styles = [
  ...(fs.existsSync(adminScheme) ? [adminScheme] : []),
  path.join(wp, 'wp-includes/css/dashicons.min.css'),
  path.join(wp, 'wp-includes/css/buttons.min.css'),
  path.join(wp, 'wp-admin/css/common.min.css'),
  path.join(wp, 'wp-admin/css/forms.min.css'),
  path.join(wp, 'wp-admin/css/admin-menu.min.css'),
  path.join(wp, 'wp-includes/css/admin-bar.min.css'),
  path.join(assets, 'app.css')
]
  .map(inlineStylesheet)
  .join('');
const wizardStyle = inlineStylesheet(path.join(wizardAssets, 'wizard.css'));
const version = read(path.resolve(assets, '../redux-pods-importer.php')).match(/^\s*\* Version:\s*(\S+)\s*$/m)[1];

// Native WordPress selectors and installed styles; navigation labels are synthetic fixture data.
function adminFrame(section) {
  const icon = fs.readFileSync(path.join(assets, 'plugin-icon.png')).toString('base64');
  function toolbarIcon(name) {
    const file = path.join(wp, 'wp-includes/images/icon-library', name + '.svg');
    return fs.existsSync(file) ? '<span aria-hidden="true" class="ab-icon svg-icon">' + read(file).replace('<svg ', '<svg width="24" height="24" focusable="false" aria-hidden="true" ') + '</span>' :
      '<span aria-hidden="true" class="ab-icon dashicons dashicons-' + name + '"></span>';
  }
  const items = [['Dashboard','dashboard'], ['Posts','admin-post'], ['Media','admin-media'], ['Pages','admin-page'],
    ['Comments','admin-comments'], ['Appearance','admin-appearance'], ['Plugins','admin-plugins'],
    ['Users','admin-users'], ['Tools','admin-tools'], ['Settings','admin-settings']];
  const menu = items.map(([name, glyph]) =>
    '<li class="menu-top"><a href="#wpbody" class="menu-top"><div class="wp-menu-image dashicons-before dashicons-' +
    glyph + '"></div><div class="wp-menu-name">' + name + '</div></a></li>').join('');
  const sections = ['Dashboard','Import / Update','Pods Explorer','Import History','Settings','System Status'];
  const submenu = allSections.map((key,i) => '<li' + (section === key ? ' class="current"' : '') +
    '><a href="admin.php?page=redux-pods-importer' + (key === 'dashboard' ? '' : '-' + key) + '">' + sections[i] + '</a></li>').join('');
  return '<div id="wpadminbar"><div id="wp-toolbar" class="quicklinks"><ul id="wp-admin-bar-root-default" class="ab-top-menu">' +
    '<li id="wp-admin-bar-menu-toggle"><a class="ab-item" aria-label="WordPress menu" href="#adminmenu">' + toolbarIcon('menu') + '</a></li>' +
    '<li id="wp-admin-bar-wp-logo"><a class="ab-item" aria-label="About WordPress" href="#wpbody">' + toolbarIcon('wordpress') + '</a></li>' +
    '<li><span class="ab-item">Importer test site</span></li></ul></div></div>' +
    '<div id="wpwrap"><div id="adminmenumain"><div id="adminmenuback"></div><div id="adminmenuwrap"><ul id="adminmenu">' +
    menu + '<li class="menu-top wp-has-current-submenu wp-menu-open"><a href="#rpi-app" class="menu-top wp-has-current-submenu">' +
    '<div class="wp-menu-image"><img alt="" src="data:image/png;base64,' + icon + '"></div><div class="wp-menu-name">Redux Pods Importer</div></a>' +
    '<ul class="wp-submenu wp-submenu-wrap">' + submenu + '</ul></li></ul></div></div>' +
    '<div id="wpcontent"><div id="wpbody"><div id="wpbody-content"><div class="wrap" id="rpi-app"></div></div></div></div></div>';
}

function html(section, root, bridge) {
  const dist = path.join(wp, 'wp-includes/js/dist');
  const sources = ['vendor/react.min.js', 'vendor/react-dom.min.js', 'escape-html.min.js', 'element.min.js'].map(
    (file) => script(read(path.join(dist, file)))
  );
  const logo = fs.readFileSync(path.join(assets, 'icon-128.png')).toString('base64');
  return (
    '<!doctype html><html lang="en" class="wp-toolbar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
    "<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src data:\">" +
    styles +
    (section === 'import' ? wizardStyle : '') +
    '</head><body class="wp-admin wp-core-ui admin-color-modern admin-bar auto-fold sticky-menu rpi-workspace-screen">' + adminFrame(section) +
    sources.join('') +
    script(
      'window.fixtureLogo="data:image/png;base64,' +
        logo +
        '";window.fixtureVersion=' +
        JSON.stringify(version) +
        ';window.fixtureEditImport='+JSON.stringify(section==='import' && ['1','headers','stream'].includes(process.env.RPI_TEST_EDIT))+
        ';window.fixtureNativePackage='+JSON.stringify(section==='import' && process.env.RPI_TEST_NATIVE_PACKAGE==='1')+
        ';window.fixturePackageMedia='+JSON.stringify(section==='import' && process.env.RPI_TEST_PACKAGE_MEDIA==='1')+
        ';window.fixtureCycles='+JSON.stringify(section==='import' && process.env.RPI_TEST_CYCLES==='1')+
        ';window.fixtureReviewStream='+JSON.stringify(process.env.RPI_TEST_EDIT==='stream')+
        ';window.fixtureEditHeaders='+JSON.stringify(process.env.RPI_TEST_EDIT==='headers')+
        ';window.fixtureRollbackPage='+JSON.stringify(section==='history' && process.env.RPI_TEST_ROLLBACK_PAGE==='1')+
        ';window.fixtureSchedule='+JSON.stringify(section==='import' && process.env.RPI_TEST_SCHEDULE==='1')+';'
    ) +
    script(read(path.join(__dirname, 'fixture.js'))) +
    script(read(path.join(__dirname, 'scenario.js'))) +
    script(
      'window.fixtureCalls=window.installFixture(' +
        JSON.stringify(root) +
        ',' +
        JSON.stringify(section) +
        ',true);'
    ) +
    (section === 'import' ? script(read(path.join(wizardAssets, 'wizard.js'))) : '') +
    script(read(path.join(assets, 'app.js'))) +
    (bridge ? script(bridge) : '') +
    '</body></html>'
  );
}

async function dom() {
  const { JSDOM, VirtualConsole } = require('jsdom');
  for (const root of roots) {
    for (const section of sections) {
      const errors = [];
      const vc = new VirtualConsole();
      vc.on('jsdomError', (err) => {
        if (err.type !== 'css-parsing') errors.push(err.message);
      });
      const d = new JSDOM(html(section, root), {
        url: origin + '/wp-admin/admin.php',
        runScripts: 'dangerously',
        pretendToBeVisual: true,
        virtualConsole: vc
      });
      try {
        await d.window.testSection(section, d.window.fixtureCalls, async () => {}, false);
        if (errors.length) throw Error(errors.join('\n'));
        console.log('PASS DOM', root, section);
      } finally {
        d.window.close();
      }
    }
  }
}

function setupScreenshots(engine) {
  if (!shots) return;
  fs.mkdirSync(shots, { recursive: true });
  fs.writeFileSync(
    path.join(shots, 'README.txt'),
    'Redux Pods Importer ' +
      version +
      ' · ' +
      engine +
      '\n' +
      '1280, 820 and 375 pixels. Navigation is synthetic fixture markup with installed WordPress menu and toolbar styles.\n' +
      'The browser ran the shipped interface with installed WordPress runtime assets and synthetic REST responses. ' +
      'The mapping fixture contains 133 custom fields. Validation, progress, results and recovery use generated records.\n'
  );
}

async function browser() {
  setupScreenshots('Chromium');
  const { chromium } = require('@playwright/test');
  const browser = await chromium.launch({ channel: process.env.RPI_BROWSER_CHANNEL });
  try {
    for (const { width, root } of screens) {
      for (const section of sections) {
        const page = await browser.newPage({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
        await page.route('**/*', (route) =>
          route.request().url() === origin + '/'
            ? route.fulfill({ contentType: 'text/html', body: html(section, root) })
            : route.abort()
        );
        await page.exposeFunction('takeFixtureShot', async (name) => {
          if (shots) await page.screenshot({ path: path.join(shots, 'fixture-' + width + '-' + name + '.png') });
        });
        await page.exposeFunction('activateFocusedButton', () => page.keyboard.press('Enter'));
        await page.goto(origin);
        await page.evaluate(
          (section) => window.testSection(section, window.fixtureCalls, window.takeFixtureShot, true),
          section
        );
        console.log('PASS Chromium', width, section);
        await page.close();
      }
    }
  } finally {
    await browser.close();
  }
}

function webkit() {
  setupScreenshots('Apple WebKit');
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'rpi-webkit-'));
  try {
    execFileSync('clang', [
      '-Wno-deprecated-declarations',
      '-framework',
      'Cocoa',
      '-framework',
      'WebKit',
      path.join(__dirname, 'webkit.m'),
      '-o',
      path.join(tmp, 'render')
    ]);
    const pages = [];
    for (const { width, root } of screens) {
      for (const section of sections) {
        const name = width + '-' + section;
        const bridge = `window.qaError='';
          window.addEventListener('error',e=>{window.qaError=e.message;});
          window.activateFocusedButton=()=>new Promise(resolve=>{window.qaKey=resolve;});
          window.testSection(${JSON.stringify(section)},window.fixtureCalls,name=>new Promise(resolve=>{window.qaShot=name;window.qaContinue=resolve;}),true)
            .then(()=>{window.qaDone=true;},e=>{window.qaError=e.message;});`;
        const file = path.join(tmp, name + '.html');
        fs.writeFileSync(file, html(section, root, bridge));
        pages.push({ name, width, file });
      }
    }
    fs.writeFileSync(path.join(tmp, 'manifest.json'), JSON.stringify(pages));
    execFileSync(path.join(tmp, 'render'), [path.join(tmp, 'manifest.json'), shots || ''], { stdio: 'inherit' });
  } finally {
    fs.rmSync(tmp, { recursive: true, force: true });
  }
}

Promise.resolve()
  .then(() =>
    process.argv.includes('--browser') ? browser() : process.argv.includes('--webkit') ? webkit() : dom()
  )
  .catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
  });
