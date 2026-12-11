/* Runs the same scenario in JSDOM and browser engines. Uses DOM events on the shipped controls. */
window.testSection = async function testSection(section, calls, capture, measureLayout) {
  const root = document.getElementById('rpi-app');
  const assert = (condition, message) => {
    if (!condition) throw Error(message);
  };
  const wait = async (condition, description) => {
    for (let i = 0; i < 450; i++) {
      const result = condition();
      if (result) return result;
      await new Promise((resolve) => setTimeout(resolve, 15));
    }
    throw Error('Timed out at ' + description + '. ' + root.textContent.slice(-650));
  };
  const button = (text) =>
    [...root.querySelectorAll('button')].find(
      (el) => el.textContent.trim() === text || el.getAttribute('aria-label') === text
    );
  const click = async (text) => {
    const el = await wait(() => {
      const b = button(text);
      return b && !b.disabled && b;
    }, text);
    el.click();
    await new Promise((resolve) => setTimeout(resolve, 15));
  };
  const byLabel = (label) => {
    const el = [...root.querySelectorAll('input,select')].find(
      (el) =>
        el.getAttribute('aria-label') === label ||
        (el.labels && [...el.labels].some((node) => node.textContent.trim().startsWith(label)))
    );
    return el;
  };
  const choose = async (label, value) => {
    const el = await wait(() => byLabel(label), 'control ' + label);
    const proto = el.tagName === 'SELECT' ? HTMLSelectElement.prototype : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, value);
    el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
    await new Promise((resolve) => setTimeout(resolve, 20));
  };
  const check = async (label) => {
    const el = await wait(() => byLabel(label), 'checkbox ' + label);
    el.click();
    await new Promise((resolve) => setTimeout(resolve, 15));
  };
  const observe = async (name) => {
    if (measureLayout) {
      assert(document.documentElement.scrollWidth <= innerWidth + 1, 'Horizontal viewport overflow at ' + name);
      window.scrollTo(0, 0);
      await new Promise((resolve) => setTimeout(resolve, 180));
      // An offscreen WebKit view can pause short UI transitions. Capture their actual final values.
      for (const animation of document.getAnimations?.() || []) {
        if (animation.effect?.getTiming().iterations !== Infinity) animation.finish();
      }
    }
    await capture(name);
  };
  const nav = (name) => root.querySelector('a[href="' + RPI_CONFIG.urls[name] + '"]');

  await wait(() => root.querySelector('h1, h2'), 'screen mount');
  assert(root.querySelectorAll('h1').length === 1, 'Screen needs a single page heading');
  if (measureLayout && innerWidth < 400) {
    const headerItems = [...root.querySelectorAll('header a, header [aria-current=page], header .rpi-version')]
      .map((el) => el.getBoundingClientRect())
      .filter((rect) => rect.width && rect.height);
    for (let i = 0; i < headerItems.length; i++) {
      const a = headerItems[i];
      for (const b of headerItems.slice(i + 1)) {
        assert(
          a.right <= b.left + 1 || b.right <= a.left + 1 || a.bottom <= b.top + 1 || b.bottom <= a.top + 1,
          'Mobile header items overlap'
        );
      }
    }
  }
  if (section === 'dashboard') {
    await wait(
      () => calls.some((c) => c.route === 'schema') && calls.some((c) => c.route === 'history'),
      'real data requests'
    );
    await wait(() => nav('import') && nav('explorer'), 'module links');
    assert(nav('history'), 'Missing history link');
    const metrics = [
      [/pods/i, '2'],
      [/fields/i, '132'],
      [/imports/i, '1']
    ];
    await wait(
      () =>
        metrics.every(([label, count]) =>
          [...root.querySelectorAll('dt')].some(
            (dt) => label.test(dt.textContent) && dt.nextElementSibling?.textContent.trim() === count
          )
        ),
      'labelled summary from discovered schemas and import history'
    );
    if (measureLayout) {
      const start = [...root.querySelectorAll('main a')].find(
        (link) => link.href === RPI_CONFIG.urls.import && /start import/i.test(link.textContent)
      );
      assert(start, 'Missing dashboard import action');
      start.focus();
      assert(
        document.activeElement === start && start.getBoundingClientRect().width > 0,
        'Start import link must be visible and focusable'
      );
      start.blur();
      const feature = start.closest('section');
      const surfaceRect = feature.getBoundingClientRect();
      const actionRect = start.getBoundingClientRect();
      assert(
        actionRect.right <= surfaceRect.right + 1 && actionRect.left >= surfaceRect.left - 1,
        'Import action is clipped within the dashboard feature'
      );
      if (innerWidth < 400) {
        const summary = root.querySelector('dl').closest('section').getBoundingClientRect();
        assert(summary.top >= surfaceRect.bottom - 1, 'Dashboard summary squeezes the import feature on mobile');
      }
      const heading = getComputedStyle(root.querySelector('h1'));
      const family = heading.fontFamily.split(',')[0].trim();
      assert(/geist/i.test(family), 'Dashboard heading did not use the bundled Geist typeface');
      const faces = await document.fonts.load(heading.fontWeight + ' 20px ' + family);
      assert(
        faces.some((face) => face.status === 'loaded'),
        'Bundled heading font failed to load'
      );
      if (innerWidth >= 1000) {
        // The artwork may live on a surface or one of its pseudo-elements.
        let source;
        for (const surface of [feature, ...feature.querySelectorAll('*')]) {
          if (!surface.getBoundingClientRect().width) continue;
          for (const pseudo of [null, '::before', '::after']) {
            const background = getComputedStyle(surface, pseudo).backgroundImage;
            source = background.match(/url\(["']?(data:image\/jpeg;base64,[A-Za-z0-9+/=]+)["']?\)/)?.[1];
            if (source) break;
          }
          if (source) break;
        }
        assert(source, 'Dashboard artwork is missing at desktop width');
        const art = new Image();
        art.src = source;
        await art.decode();
        assert(art.naturalWidth > 0, 'Dashboard artwork could not be decoded');
      }
    }
    await observe('dashboard');
    await check('Easy');
    await wait(() => calls.some((c) => c.route === 'preferences' && c.json.advanced === false), 'save Easy mode');
    return;
  }
  if (section === 'status') {
    await wait(
      () => root.textContent.includes('8.2.29') && root.textContent.includes('3.3.9.2'),
      'compatibility values'
    );
    await wait(
      () => calls.some((c) => c.route === 'pods') && root.textContent.includes('Connected'),
      'REST connection'
    );
    await observe('system-status');
    await click('Run connection check');
    await wait(() => calls.filter((c) => c.route === 'pods').length === 2, 'repeat REST check');
    return;
  }
  if (section === 'settings') {
    await wait(() => button('Save changes'), 'settings form');
    await click('Import defaults');
    await choose('Import strategy', 'update');
    await observe('settings');
    await click('Save changes');
    await wait(() => root.textContent.includes('Changes saved.'), 'saved defaults');
    assert(
      calls.some((c) => c.route === 'preferences' && c.json.mode === 'update'),
      'Saved strategy missing'
    );
    await click('General');
    await choose('Interface mode', 'easy');
    await click('Save changes');
    await click('Import defaults');
    assert(!byLabel('Relationship delimiter'), 'Easy mode exposed advanced defaults');
    return;
  }
  if (section === 'explorer') {
    await wait(() => root.textContent.includes('Courses'), 'discovered Pod');
    await choose('Destination Pod', 'lab_course');
    await wait(() => root.textContent.includes('Course detail 129'), 'schema populated');
    assert(root.querySelector('a[href*="target=lab_course"]'), 'Missing destination-specific import link');
    await observe('explorer');
    await choose('Field group', 'Programme links');
    await choose('Search fields', 'parent');
    await wait(() => root.textContent.includes('1 of 136 fields'), 'schema group and search filters');
    return;
  }
  if (section === 'history') {
    await wait(
      () => root.textContent.includes('lab_course') || root.textContent.includes('Courses'),
      'history records'
    );
    await observe('history');
    await click('Inspect import');
    await click('Inspect row 2');
    await wait(() => root.textContent.includes('Original heading'), 'saved snapshot');
    await check('Restore this row');
    assert(button('Restore row')?.disabled, 'Live rollback lacks separate approval');
    await check('Allow changes to published');
    await click('Restore row');
    await wait(() => root.textContent.includes('Restored'), 'restored status');
    return;
  }

  await wait(() => root.querySelector('input[type=file]'), 'CSV input');
  await observe('upload');
  const file = new File(
    [
      'slug,headline,alternative\ncourse-one,Introduction to ceramics,<em>Studio practice</em>\ncourse-two,Advanced ceramics,Wheel techniques\n'
    ],
    'courses.csv',
    { type: 'text/csv' }
  );
  const input = root.querySelector('input[type=file]');
  Object.defineProperty(input, 'files', { configurable: true, value: [file] });
  input.dispatchEvent(new Event('change', { bubbles: true }));
  await click('Upload and preview');
  await wait(() => root.textContent.includes('Introduction to ceramics'), 'CSV sample');
  await observe('upload-preview');
  assert(
    root.querySelector('table[aria-label="CSV preview"]').textContent.includes('<em>Studio practice</em>'),
    'Rich-text preview lost the original markup'
  );
  assert(
    !root.querySelector('em') ||
      ![...root.querySelectorAll('em')].some((el) => el.textContent === 'Studio practice'),
    'Source sample became markup'
  );
  await click('Continue to configuration');
  assert(byLabel('Destination Pod')?.value === '', 'Destination was selected without operator input');
  await choose('Destination Pod', 'lab_course');
  await wait(
    () => calls.some((c) => c.route === 'schema' && c.query.source === 'source-fixture'),
    'source-scoped schema'
  );
  await observe('configure');
  await click('Continue to mapping');
  await wait(() => byLabel('CSV column for heading'), 'mapping table');
  assert(root.textContent.includes('Recognized alias.'), 'Missing server mapping rationale');
  if (measureLayout) {
    const currentStep = root.querySelector('[aria-current="step"]');
    assert(
      currentStep?.textContent.toLowerCase().includes('mapping'),
      'Navigation must identify the active mapping step'
    );
    assert(
      document.activeElement !== document.body && root.contains(document.activeElement),
      'Step change dropped keyboard focus outside the workflow'
    );
    const region = root.querySelector('[role=region][aria-label="Field mappings"]');
    assert(region.tabIndex === 0, 'Scrollable mapping table needs keyboard access');
    region.focus();
    assert(document.activeElement === region, 'Mapping table region could not receive keyboard focus');
    if (innerWidth < 400) {
      region.scrollLeft = 80;
      assert(region.scrollLeft > 0, 'Wide mobile mapping table cannot be scrolled');
      region.scrollLeft = 0;
    }
    region.blur();
    assert(getComputedStyle(region.querySelector('thead th')).position === 'sticky', 'Missing sticky headers');
  }
  await observe('mapping');
  await click('Next');
  assert(!byLabel('CSV column for heading'), 'Next field page retained rows from the first page');
  await click('Previous');
  await wait(() => byLabel('CSV column for heading'), 'previous mapping page');
  const filter = byLabel('Filter fields');
  assert(filter, 'Missing mapping filter');
  const filterValues = Array.from(filter.options, (o) => o.value);
  for (const value of ['all', 'mapped', 'unmapped', 'required', 'relationships', 'errors', 'ambiguous'])
    assert(filterValues.includes(value), 'Missing field filter ' + value);
  await choose('Filter fields', 'relationships');
  await wait(() => byLabel('CSV column for parent'), 'relationship filter');
  assert(!byLabel('CSV column for heading'), 'Relationship filter retained text field');
  await choose('Filter fields', 'required');
  await wait(() => byLabel('CSV column for heading'), 'required filter');
  await choose('Filter fields', 'ambiguous');
  await wait(() => byLabel('CSV column for ambiguous'), 'ambiguous filter');
  await choose('Filter fields', 'all');
  await choose('Search fields', 'Restricted field');
  assert(byLabel('CSV column for locked')?.disabled, 'Unsupported field accepted mappings');
  await choose('Search fields', 'Course detail 129');
  await wait(() => byLabel('CSV column for detail_129'), 'search final custom field');
  await choose('Search fields', '');
  await choose('CSV column for heading', 'alternative');
  await choose('Filter fields', 'relationships');
  await choose('CSV column for parent', 'headline');
  await click('Run validation');
  await wait(
    () => root.textContent.includes('Relationship target could not be resolved'),
    'unresolved relationship'
  );
  assert(button('Continue to import').disabled, 'Unresolved relationship did not block import');
  await observe('blocked-validation');
  await click('Edit mappings');
  await choose('Filter fields', 'errors');
  await wait(() => byLabel('CSV column for parent'), 'server error associated with field');
  await choose('CSV column for parent', '');
  await click('Run validation');
  await wait(() => button('Continue to import'), 'validation results');
  assert(
    calls.filter((c) => c.route === 'preflight').every((c) => c.json.preview_only === true),
    'Preview acquired execution authority'
  );
  assert(!calls.some((c) => c.route === 'execute'), 'Execution called before confirmation');
  const change = root.querySelector('[aria-label="Validation results"] td details');
  change.open = true;
  assert(
    change.textContent.includes('Original heading') && change.textContent.includes('<em>Studio practice</em>'),
    'Validation field comparison missing'
  );
  await observe('validation');
  await click('Continue to import');
  await wait(() => button('Start import'), 'confirmation step');
  await check('I have reviewed the validation results');
  assert(button('Start import').disabled, 'Existing published update missed separate approval');
  await check('Allow changes to published');
  await observe('import-confirmation');
  await click('Start import');
  await wait(() => root.textContent.includes('A reviewed value changed.'), 'stale plan invalidated');
  assert(!calls.some((c) => c.route === 'execute'), 'Stale plan reached execution');
  await click('Run validation');
  await click('Continue to import');
  assert(!root.querySelector('input[type=checkbox]:checked'), 'Approval carried into a new review');
  await check('I have reviewed the validation results');
  await check('Allow changes to published');
  await click('Start import');
  await wait(
    () => window.finishSecondBatch && root.textContent.includes('1 of 2 records processed'),
    'live cursor feedback'
  );
  assert(root.querySelector('progress')?.value === 1, 'Import progress is not server-reported');
  await observe('import-progress');
  window.finishSecondBatch();
  await wait(() => root.textContent.includes('Temporary transport interruption.'), 'interrupted cursor preserved');
  await click('Retry from saved cursor');
  await wait(() => root.textContent.includes('Import complete'), 'execution results');
  const cursorRequests = calls.filter((c) => c.route === 'execute');
  assert(cursorRequests.map((c) => c.json.cursor).join(',') === '0,1,1', 'Cursor sequence incorrect');
  const acquired = calls.find((c) => c.route === 'preflight' && c.json.review_hash);
  assert(acquired?.json.mapping.heading === 'alternative', 'Manual mapping lost at approval');
  assert(root.querySelector('a[href*="post=24"]'), 'Result link missing');
  await observe('results');
  let blob;
  URL.createObjectURL = (value) => {
    blob = value;
    return 'blob:test-report';
  };
  URL.revokeObjectURL = () => {};
  HTMLAnchorElement.prototype.click = function () {};
  await click('Download report');
  const csv = await new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = reject;
    reader.readAsText(blob);
  });
  assert(csv.includes(`"'+2 ""credits"""`), 'Spreadsheet-safe quoting missing from report');
  await click('Start another import');
  await wait(() => root.textContent.includes('Temporary cleanup failure'), 'cleanup retry notice');
  assert(!root.querySelector('input[type=file]'), 'Session cleared before cleanup succeeded');
  await click('Start another import');
  await wait(() => root.querySelector('input[type=file]'), 'new import after successful cleanup');
};
