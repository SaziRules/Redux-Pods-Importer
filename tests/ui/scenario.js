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
  const adminMenu = document.querySelector('#adminmenuwrap');
  assert(getComputedStyle(document.querySelector('#adminmenumain')).display !== 'none', 'Importer hid the WordPress sidebar');
  if (measureLayout) {
    const wpwrap = document.querySelector('#wpwrap');
    if (innerWidth > 782) {
      const sideBySide = () => root.getBoundingClientRect().left >= adminMenu.getBoundingClientRect().right - 1;
      assert(adminMenu.offsetWidth > 0 && sideBySide(), 'Importer overlaps the native menu');
      document.body.classList.add('folded');
      assert(adminMenu.offsetWidth === 36 && sideBySide(), 'WordPress collapsed sidebar is obstructed');
      document.body.classList.remove('folded');
    } else {
      assert(getComputedStyle(adminMenu).display === 'none', 'Mobile sidebar should start closed');
      wpwrap.classList.add('wp-responsive-open');
      const menuLink = adminMenu.querySelector('#adminmenu a');
      const linkBounds = menuLink.getBoundingClientRect();
      assert(linkBounds.width > 0 && linkBounds.height > 0, 'WordPress mobile menu link was suppressed');
      if (section === 'import') await observe('wordpress-menu');
      wpwrap.classList.remove('wp-responsive-open');
    }
  }
  if (measureLayout) {
    const placements=['#wpbody-content','#wpbody','#wpcontent','#wpwrap','body'];
    for (const selector of placements) {
      const promo=document.createElement('aside');
      promo.textContent='Unrelated plugin banner';
      document.querySelector(selector).appendChild(promo);
      assert(getComputedStyle(promo).display==='none','Unrelated markup is visible in '+selector);
      promo.remove();
    }
    const notice=document.createElement('div');
    notice.className='notice notice-warning';
    root.appendChild(notice);
    assert(getComputedStyle(notice).display==='none','A dynamically inserted WordPress notice is visible');
    notice.remove();
    const feedback=document.createElement('p');
    feedback.setAttribute('role','alert');
    root.appendChild(feedback);
    assert(getComputedStyle(feedback).display!=='none','Importer validation was suppressed');
    feedback.remove();
    for (const id of ['wp-auth-check-wrap','wp-responsive-overlay']) {
      const helper=document.createElement('div');
      helper.id=id;
      document.body.appendChild(helper);
      helper.style.display='block';
      assert(getComputedStyle(helper).display==='block','Native session or navigation helper was suppressed');
      helper.remove();
    }
  }
  const activate = async (control) => {
    assert(control && !control.disabled, 'Keyboard target is missing or disabled');
    control.focus();
    assert(document.activeElement === control, 'Control did not receive keyboard focus');
    if (measureLayout) await window.activateFocusedButton();
    else control.click();
    await new Promise((resolve) => setTimeout(resolve, 20));
  };
  const headerAction = root.querySelector('.rpi-header-action');
  const target = section === 'import' ? 'history' : 'import';
  assert(headerAction?.href === RPI_CONFIG.urls[target], 'Wrong contextual header action');
  if (measureLayout) {
    const hero = root.querySelector('.rpi-hero');
    assert(getComputedStyle(hero).backgroundImage.includes('linear-gradient'), 'Redux gradient missing');
    const rail = root.querySelector('.rpi-links');
    const primary = innerWidth > 1100 ? rail.querySelector('a[aria-current]') : headerAction;
    assert(rail.querySelectorAll('a').length === 6 && primary, 'Missing workspace destinations');
    if (innerWidth > 1100) {
      assert(new URL(primary.href).href === RPI_CONFIG.urls[section], 'Wrong current section');
      assert(rail.getBoundingClientRect().right <= hero.getBoundingClientRect().left, 'Product rail overlaps content');
    }
    primary.focus();
    assert(document.activeElement === primary && primary.offsetWidth > 0, 'Workspace navigation is inaccessible');
    primary.blur();
  }
  if (section === 'dashboard') {
    await wait(
      () => calls.some((c) => c.route === 'schema') && calls.some((c) => c.route === 'history'),
      'real data requests'
    );
    await wait(() => nav('import') && nav('explorer'), 'module links');
    assert(nav('history'), 'Missing history link');
    const metrics = [
      [/pods/i, '10'],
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
    await observe('dashboard');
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
    const csvLimits = root.querySelector('table[aria-label="CSV limits"]');
    assert(csvLimits && [8388608,20000,500000].every(n=>csvLimits.textContent.includes(n.toLocaleString())), 'Status omitted the effective CSV limits');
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
    root.querySelector('summary').click();
    const chunks=[];
    let completed=false;
    window.showSaveFilePicker=async()=>({createWritable:async()=>({
      write:blob=>new Promise((resolve,reject)=>{
        const reader=new FileReader();
        reader.onload=()=>{chunks.push(reader.result);resolve();};
        reader.onerror=reject;
        reader.readAsText(blob);
      }),close:async()=>{completed=true;},abort:async()=>{}
    })});
    await wait(()=>byLabel('Import run')?.querySelector('option[value="job-fixture"]'),'import runs loaded');
    await choose('Import run','job-fixture');
    await choose('Post status','draft');
    await choose('Additional field','heading');
    await click('Add column');
    await choose('Label for post_name','Headline');
    [...root.querySelectorAll('summary')].find(el=>el.textContent==='Saved export presets').click();
    await wait(()=>calls.some(c=>c.route==='export-presets' && c.json.action==='list') && !byLabel('Export preset name').matches(':disabled'),'export preset library ready');
    await choose('Export preset name','Daily drafts');
    await click('Save export preset');
    await wait(()=>root.textContent.includes('Export preset saved.'),'saved export selection');
    await choose('Import run','');
    await choose('Post status','pending');
    await choose('File format','tsv');
    await click('Apply export preset');
    await wait(()=>byLabel('Import run')?.value==='job-fixture' && byLabel('Post status')?.value==='draft' && byLabel('File format')?.value==='csv','restored export filters and format');
    await check('Confirm removal of this export preset');
    await click('Remove export preset');
    await wait(()=>root.textContent.includes('Export preset removed.'),'removed saved export');
    await click('Download records');
    await wait(()=>completed && root.textContent.includes('Exported 2 records.'),'two-page export download');
    const csv=chunks.join('');
    assert(csv.split('Headline').length===2 && csv.includes(`"'=example, ""quoted"""`),'Export repeated headers or failed spreadsheet quoting');
    for (const format of ['json','xml']) {
      completed=false;
      chunks.length=0;
      await choose('File format',format);
      await click('Download records');
      await wait(()=>completed && root.textContent.includes('Exported 2 records.'),'streamed '+format+' document');
      const file=chunks.join('');
      const count=format==='json' ? JSON.parse(file).length : new DOMParser().parseFromString(file,'application/xml').querySelectorAll('records > record').length;
      assert(count===2,'Download lost an export page');
    }
    root.querySelector('summary').click();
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
    const editHref=root.querySelector('a[href*="edit_import="]')?.href;
    assert(editHref && new URL(editHref).searchParams.get('edit_import')==='job-fixture','History missing the selected import editor');
    const historyActions=root.querySelector('[role="group"][aria-label^="Actions for "]');
    if (measureLayout) {
      const name=root.querySelector('table[aria-label="Import history"] td:first-child > strong');
      assert(name && name.getBoundingClientRect().bottom<=name.nextElementSibling.getBoundingClientRect().top+1,
        'The import name overlaps its destination');
    }
    const expectedIcons=[['Preview import','Preview','BUTTON'],['Edit import','Edit','A'],['Download Pods package','Download','BUTTON'],['Delete import','Delete','BUTTON']];
    assert(historyActions?.children.length===4,'Expected four history actions');
    for (const [index,[name,tooltip,tag]] of expectedIcons.entries()) {
      const control=historyActions.children[index];
      assert(control.tagName===tag && control.getAttribute('aria-label')===name &&
        control.dataset.tooltip===tooltip && !control.textContent.trim(),name+' action or label is missing');
      const icon=control.querySelector('svg[aria-hidden="true"] path');
      assert(icon?.getAttribute('d'),name+' glyph is missing');
      if (measureLayout) {
        control.focus();
        const labelStyle=()=>getComputedStyle(control,'::after');
        assert(labelStyle().visibility==='visible' && labelStyle().content.includes(tooltip),name+' focus label is missing ('+labelStyle().visibility+', '+labelStyle().content+', focused '+control.matches(':focus')+', disabled '+control.disabled+')');
        control.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));
        assert(labelStyle().visibility==='hidden',name+' label stayed open after Escape');
        const box=control.getBoundingClientRect();
        assert(box.width>=36 && box.height>=36,name+' icon target collapsed');
        if (innerWidth<=625) assert(box.width>=44 && box.height>=44, name+' touch target is too small');
      }
    }
    if (measureLayout && innerWidth<=625) {
      const savedRow=historyActions.closest('tr');
      assert(savedRow.getBoundingClientRect().height<200,'Mobile History split its labels across narrow table columns');
      assert(historyActions.getBoundingClientRect().right<=innerWidth,'Mobile History actions scrolled off the screen');
    }
    const downloadAction=historyActions.children[2];
    const untouchedReceipts=root.querySelectorAll('table[aria-label="Import history"] tbody tr').length;
    let reportFile='';
    let reportCSV='';
    window.showSaveFilePicker=async ({suggestedName})=>{
      reportFile=suggestedName;
      return {createWritable:async()=>({
        write:part=>new Promise((resolve,reject)=>{
          const reader=new FileReader();
          reader.onload=()=>{reportCSV+=reader.result;resolve();};
          reader.onerror=reject;
          reader.readAsText(part);
        }),
        close:async()=>{},abort:async()=>{}
      })};
    };
    downloadAction.click();
    await wait(()=>reportCSV.startsWith('PK') && !downloadAction.disabled,'selected import report download');
    assert(reportFile==='lab_course.pods.zip' && untouchedReceipts===root.querySelectorAll('table[aria-label="Import history"] tbody tr').length,
      'A report download opened a different view or changed history');
    await observe('history');
    await click('Preview import');
    if (window.fixtureRollbackPage) {
      await click('Review entire import for rollback');
      await wait(()=>root.querySelector('[aria-label="Entire import rollback"]'),'entire import review');
      assert(button('Start background rollback')?.disabled,'Sensitive rows were selected by default');
      await check('Include the 1 published');
      await check('Restore 1 selected row');
      await check('Move the 1 eligible imported draft');
      assert(button('Start background rollback')?.disabled,'Changing whole-import scope kept old consent');
      await check('Include the 1 published');
      await check('Restore 1 selected row');
      await click('Start background rollback');
      await wait(()=>button('Stop background rollback'),'durable rollback status');
      assert(!button('Review rollback for this page'),'Competing rollback action remained enabled');
      await click('Stop background rollback');
      await wait(()=>button('Review rollback for this page'),'stopped background rollback');
      await click('Review rollback for this page');
      await wait(()=>root.textContent.includes('Mapped values changed since import.'),'conflicting record');
      assert(byLabel('Move imported draft on row 4 to Trash')?.checked===false,'A new draft was selected for Trash by default');
      await check('Move imported draft on row 4 to Trash');
      await check('Apply the selected changes');
      await check('Move imported draft on row 4 to Trash');
      assert(!byLabel('Restore the selected rows').checked,'Changing the selection retained consent');
      await check('Restore 2 mapped fields on row 2');
      assert(button('Restore selected rows')?.disabled,'Empty selection allowed');
      await check('Restore 2 mapped fields on row 2');
      await check('Restore the selected rows');
      assert(button('Restore selected rows')?.disabled,'Bulk live restore missed separate consent');
      await check('Allow changes to published');
      await click('Restore selected rows');
      await wait(()=>root.textContent.includes('Restored') && !root.querySelector('[aria-label="Review rollback"]'),'confirmed bulk result');
      assert(calls.filter(c=>c.route==='rollback').length===1,'Retried or restored a conflicting row');
      await click('Review rollback for this page');
      await check('Move imported draft on row 4 to Trash');
      assert(button('Restore selected rows')?.disabled,'Draft was enabled before consent');
      await check('Apply the selected changes');
      await click('Restore selected rows');
      await wait(()=>root.textContent.includes('Moved to Trash'),'native Trash receipt');
      const draftCall=calls.filter(c=>c.route==='rollback').at(-1);
      assert(draftCall.json.trash_draft && !draftCall.json.allow_live,'Lost the draft-specific recovery consent');
      return;
    }
    await click('Inspect row 2');
    await wait(() => root.textContent.includes('Original heading'), 'saved snapshot');
    await check('Restore this row');
    assert(button('Restore row')?.disabled, 'Live rollback lacks separate approval');
    await check('Allow changes to published');
    await click('Restore row');
    await wait(() => root.textContent.includes('Restored'), 'restored status');
    await click('Back to history');
    const pending=await wait(()=>[...root.querySelectorAll('tr')].find(el=>/interrupted/i.test(el.textContent)),'interrupted update');
    pending.querySelector('button').click();
    await click('Inspect pending row');
    await check('Verify this existing update');
    assert(button('Verify updated row')?.disabled,'Missing live-record consent for verification');
    await check('Allow changes to published');
    await click('Verify updated row');
    await wait(()=>root.textContent.includes('Mapped values verified after interruption.'),'verified update receipt');
    await click('Back to history');
    const mixed=await wait(()=>[...root.querySelectorAll('tr')].find(el=>el.textContent.includes('Partial native update')),'mixed update');
    mixed.querySelector('[aria-label="Preview import"]').click();
    await click('Inspect pending row');
    await click('Review interrupted fields');
    await wait(()=>root.textContent.includes('At original value') && root.textContent.includes('At reviewed import value'),'field comparison');
    assert(button('Confirm field recovery')?.disabled,'Partial restore skipped individual approval');
    await check('Restore this row and stop the remaining import');
    assert(button('Confirm field recovery')?.disabled,'Partial restore skipped live consent');
    await check('Allow changes to this live record');
    await click('Confirm field recovery');
    await wait(()=>root.textContent.includes('Interrupted row restored to its original mapped values.'),'restored interrupted row');
    await click('Back to history');
    const failed=await wait(()=>[...root.querySelectorAll('tr')].find(el=>el.textContent.includes('Failed native update')),'failed update');
    failed.querySelector('[aria-label="Preview import"]').click();
    await click('Inspect row 2');
    await click('Review failed update');
    await check('Restore the mapped fields from this failed update');
    assert(button('Confirm field recovery')?.disabled,'Failed update recovery skipped live consent');
    await check('Allow changes to this live record');
    await click('Confirm field recovery');
    await wait(()=>root.textContent.includes('Site save hook failed. Mapped fields restored to their original values.'),'original failure retained');
    await click('Back to history');
    const draft=await wait(()=>[...root.querySelectorAll('tr')].find(el=>el.textContent.includes('Pending created draft')),'interrupted creation');
    draft.querySelector('[aria-label="Preview import"]').click();
    await click('Inspect pending row');
    await wait(()=>root.textContent.includes('WordPress draft ID 26'),'original draft ID');
    assert(button('Verify created draft')?.disabled,'Draft verification bypassed confirmation');
    assert(!byLabel('Allow changes to published'),'Draft verification displayed a live update approval');
    await check('Verify this created draft');
    await click('Verify created draft');
    await wait(()=>root.textContent.includes('Created draft verified after interruption.'),'verified creation receipt');
    assert(button('Continue remaining rows')?.disabled,'Verification automatically approved remaining rows');
    await check('Continue the remaining approved row');
    assert(button('Continue remaining rows')?.disabled,'Continuation reused a previous live approval');
    await check('Allow changes to published');
    await click('Continue remaining rows');
    await wait(()=>root.textContent.includes('Background job · queued'),'explicitly resumed background queue');
    await click('Back to history');
    await click('Delete import');
    assert(button('Confirm delete')?.disabled,'Deleting bypassed confirmation');
    await click('Cancel deletion');
    await click('Delete import');
    await check('Permanently delete this import');
    await click('Confirm delete');
    await wait(()=>!root.querySelector('a[href*="edit_import=job-fixture"]'),'deleted import left history');
    return;
  }

  if (window.fixtureNativePackage) {
    const input=await wait(()=>root.querySelector('input[type=file]'),'definition upload');
    function selectDefinitions(size) {
      Object.defineProperty(input,'files',{configurable:true,value:[new File(['\uFEFF',' '.repeat(size),'{}'],'native.json',{type:'application/json'})]});
      input.dispatchEvent(new Event('change',{bubbles:true}));
    }
    selectDefinitions(4194304);
    await click('Upload and preview');
    await wait(()=>root.textContent.includes('native Pods JSON definition must fit'),'reject oversized definitions');
    assert(!calls.some(c=>['upload','upload-begin'].includes(c.route)),'Oversized definitions were sent to WordPress');
    selectDefinitions(270000);
    await click('Upload and preview');
    await wait(()=>root.textContent.includes('This file contains Pod definitions only.'),'definition preview');
    assert(root.textContent.includes('unused_field') && !calls.some(c=>c.route==='prepare-package'),'Incomplete preview or unconfirmed setup');
    await observe('native-package-review');
    await click('Create 1 missing Pod and continue');
    await wait(()=>root.textContent.includes('Pod definitions are ready.'),'native definitions ready');
    assert(!button('Review lab_course records'),'Empty package offered records to import');
    await click('Choose another file');
    await wait(()=>root.querySelector('input[type=file]'),'next file');
    return;
  }
  if (window.fixturePackageMedia) {
    const input=await wait(()=>root.querySelector('input[type=file]'),'package upload');
    Object.defineProperty(input,'files',{configurable:true,value:[new File(['PK'],'album.pods.zip')]});
    input.dispatchEvent(new Event('change',{bubbles:true}));
    await click('Upload and preview');
    await click('Create 1 missing Pod and continue');
    await choose('Fallback parent post ID','37');
    await click('Review Media Library changes');
    await wait(()=>root.textContent.includes('Reuse cover.png') && root.textContent.includes('Add photo.png'),'reviewed media');
    await choose('Fallback parent post ID','99');
    assert(!button('Confirm Media Library changes'),'Media confirmation remained available for a different parent');
    await choose('Fallback parent post ID','37');
    await click('Confirm Media Library changes');
    await wait(()=>root.textContent.includes('2 verified Media Library items ready.'),'confirmed media');
    assert(calls.filter(c=>c.route==='package-media' && c.json.action==='apply').map(c=>c.json.cursor).join(',')==='0,1','Wrong media cursor order');
    await observe('package-media');
    return;
  }
  if (window.fixtureCycles) {
    const input=await wait(()=>root.querySelector('input[type=file]'),'package upload');
    Object.defineProperty(input,'files',{configurable:true,value:[new File(['PK'],'circular.pods.zip')]});
    input.dispatchEvent(new Event('change',{bubbles:true}));
    await click('Upload and preview');
    await wait(()=>root.textContent.includes('Restore circular relationships'),'ordered package steps');
    await click('Create 1 missing Pod and continue');
    await click('Review lab_course relationships');
    const field=await wait(()=>{const el=byLabel('parent');return el?.checked && el;},'original relationship mapping');
    field.click();
    assert(button('Run validation').disabled,'A relationship pass could proceed with no relationships');
    field.click();
    await click('Run validation');
    const request=await wait(()=>calls.find(c=>c.route==='preflight' && c.json.source==='cycle-source'),'relationship-only preflight');
    assert(request.json.pod==='lab_course' && request.json.options.mode==='update' && request.json.options.match_by==='post_name' &&
      request.json.options.preserve_blank===true && request.json.mapping.parent==='parent' && Object.keys(request.json.mapping).length===2,
      'Package relationship review did not preserve the reviewed update scope');
    return;
  }

  if (RPI_CONFIG.editImport) {
    await wait(()=>byLabel('Import name')?.value==='Original import','reopen existing import');
    await choose('Import name','Changed import name');
    await click('Save name');
    await wait(()=>root.textContent.includes('Import name saved.'),'saved existing import name');
    await click('Continue to mapping');
    await click('Save import settings');
    await wait(()=>root.textContent.includes('Import settings saved.'),'saved changed mapping');
    if (window.fixtureReviewStream) {
      await click('Run validation');
      await wait(()=>root.textContent.includes('25 of 27 rows are retained'),'retained validation checkpoint');
      assert(!button('Continue to import'),'Truncated review was actionable');
      await click('Resume validation');
      await wait(()=>root.textContent.includes('incomplete validation row'),'out-of-order row rejection');
      await click('Run validation');
      await click('Resume validation');
      await wait(()=>button('Continue to import'),'complete resumed review');
      await choose('Filter validation','warnings');
      const comparison=await wait(()=>root.querySelector('table[aria-label="Validation results"] details'),'filtered comparison');
      comparison.querySelector('summary').click();
      await wait(()=>comparison.textContent.includes('Après 26') && comparison.textContent.includes('Original 26'),'last-page UTF-8 field values');
      assert(!calls.some(call=>call.route==='execute' || call.route==='preflight'),'Review unexpectedly admitted a job');
      return;
    }
    if (window.fixtureEditHeaders) {
      assert(button('Run validation')?.disabled,'Missing input did not block validation');
      await click('Attach source file');
      await wait(()=>root.querySelector('input[type=file]'),'reattach a source');
    }
    assert(!calls.some(c=>['execute','preflight'].includes(c.route)),'Editing dispatched an execution or staged an approval');
    return;
  }
  await wait(() => root.querySelector('input[type=file]'), 'CSV input');
  const feedSummary=[...root.querySelectorAll('summary')].find(el=>el.textContent==='Fetch a connected feed');
  feedSummary.click();
  await choose('Source connection','inventory');
  await click('Fetch and preview');
  await wait(()=>root.textContent.includes('inventory.json'),'connected source preview');
  await click('Replace file');
  await wait(()=>root.querySelector('input[type=file]'),'fresh local upload');
  await check('Easy');
  await wait(() => calls.some((c) => c.route === 'preferences' && c.json.advanced === false), 'save Easy mode');
  const parsingOptions = await wait(
    () => [...root.querySelectorAll('summary')].find((el) => el.textContent.startsWith('CSV options')),
    'Easy parsing controls'
  );
  assert(
    !parsingOptions.parentElement.open && /comma/i.test(parsingOptions.textContent),
    'Easy mode did not disclose its effective delimiter'
  );
  await observe('upload-easy');
  parsingOptions.click();
  await choose('CSV delimiter', ';');
  assert(/semicolon/i.test(parsingOptions.textContent), 'Easy mode did not report the selected delimiter');
  await check('Advanced');
  await wait(
    () => calls.some((c) => c.route === 'preferences' && c.json.advanced === true),
    'restore Advanced mode'
  );
  await wait(
    () => byLabel('CSV delimiter')?.value === ';' && !byLabel('CSV delimiter').closest('details'),
    'inline Advanced delimiter preserved'
  );
  await choose('CSV delimiter', ',');
  const requirements = [...root.querySelectorAll('summary')].find(
    (el) => el.textContent.trim() === 'File requirements'
  );
  assert(requirements, 'Upload format help is missing');
  requirements.click();
  assert(
    requirements.parentElement.open && /UTF-8/i.test(requirements.parentElement.textContent),
    'Missing file encoding help'
  );
  requirements.click();
  const sampleLink = [...root.querySelectorAll('a[download]')].find((el) => /sample CSV/i.test(el.textContent));
  assert(sampleLink?.getAttribute('download') === 'redux-pods-sample.csv', 'Sample CSV download unavailable');
  const sampleCSV = () => decodeURIComponent(sampleLink.href.slice(sampleLink.href.indexOf(',') + 1));
  assert(
    sampleLink.href.startsWith('data:text/csv') &&
      sampleCSV().startsWith('\uFEFFpost_name,post_title,post_excerpt\r\n'),
    'Sample CSV must have a local UTF-8 payload and usable core field headers'
  );
  await choose('CSV delimiter', ';');
  assert(
    sampleCSV().startsWith('\uFEFFpost_name;post_title;post_excerpt\r\n'),
    'Sample ignored selected delimiter'
  );
  await choose('CSV delimiter', ',');
  await observe('upload');
  const file = new File(
    [
      'slug,headline,alternative\ncourse-one,Introduction to ceramics,<em>Studio practice</em>\ncourse-two,Advanced ceramics,Wheel techniques\n'
    ],
    'courses.csv',
    { type: 'text/csv' }
  );
  const setFile = (selected) => {
    const input = root.querySelector('input[type=file]');
    Object.defineProperty(input, 'files', { configurable: true, value: [selected] });
    input.dispatchEvent(new Event('change', { bubbles: true }));
  };
  const large = new Uint8Array(4194305);
  setFile(new File([large], 'large.csv'));
  await wait(() => !button('Upload and preview').disabled && root.textContent.includes('large.csv'), 'large CSV accepted');
  setFile(new File([large], 'large.xlsx'));
  await wait(() => button('Upload and preview').disabled && root.querySelector('[role=alert]')?.textContent.includes('4 MiB'), 'structured upload cap');
  setFile(file);
  await wait(() => !button('Upload and preview').disabled, 'valid file accepted');
  setFile(new File(['slug\ttitle\nrecord\tTitle'], 'records.tsv', { type:'text/tab-separated-values' }));
  await wait(() => byLabel('CSV delimiter')?.disabled && byLabel('CSV delimiter').value === '\t', 'TSV enforces tab delimiter');
  setFile(new File(['ignored'], 'invalid.pdf', { type: 'text/plain' }));
  await wait(
    () => button('Upload and preview').disabled && root.querySelector('[role=alert]'),
    'invalid replacement rejected'
  );
  assert(!calls.some((c) => c.route === 'upload'), 'Invalid replacement submitted a prior file');
  setFile(new File(['local worksheet fixture'],'catalog.xlsx'));
  await wait(()=>byLabel('Header row'),'workbook header control');
  await click('Upload and preview');
  await wait(()=>byLabel('Worksheet'),'workbook sheet selection');
  await choose('Worksheet','Catalog');
  await choose('Header row','2');
  await click('Upload and preview');
  await wait(()=>root.textContent.includes('catalog.xlsx') && root.textContent.includes('Header row 2'),'selected sheet preview');
  await click('Replace file');
  await wait(()=>root.querySelector('input[type=file]'),'new source after sheet preview');
  setFile(file);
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
  const radio = (value) => root.querySelector('input[type="radio"][value="' + value + '"]');
  for (const value of ['create', 'update', 'upsert']) assert(radio(value), 'Missing import strategy ' + value);
  assert(
    !radio('lab_course').checked && !radio('lab_campus').checked,
    'Destination was chosen without operator input'
  );
  radio('create').click();
  assert(radio('create').checked, 'Create strategy could not be selected');
  radio('update').click();
  assert(radio('update').checked && !radio('upsert').checked, 'Update-only strategy could not be selected');
  await observe('configure-choices');
  await choose('Search Pods', 'lab_course');
  assert(!radio('lab_campus'), 'Pod search retained an unrelated destination');
  const course = radio('lab_course');
  assert(
    course &&
      [...course.labels].some((label) => /Courses/.test(label.textContent) && /lab_course/.test(label.textContent)),
    'Destination card needs both the human label and machine name'
  );
  course.click();
  await wait(
    () => calls.some((c) => c.route === 'schema' && c.query.source === 'source-fixture'),
    'source-scoped schema'
  );
  await observe('configure');
  await click('Continue to mapping');
  await wait(() => button('Assign CSV column to heading'), 'visual mapping is the initial view');
  await choose('Sample record', '1');
  assert(
    button('Select CSV column alternative').textContent.includes('Wheel techniques'),
    'Source palette sample did not change'
  );
  await choose('Sample record', '0');
  await observe('visual-mapping');
  await choose('Search CSV columns', 'alter');
  const sourceButton = button('Select CSV column alternative');
  assert(sourceButton?.draggable && !button('Select CSV column headline'), 'CSV source search failed');
  const destination = button('Assign CSV column to heading');

  // Browser engines provide the native data store. JSDOM exercises the same receivers with an in-memory store.
  function transfer() {
    if (typeof DataTransfer === 'function') return new DataTransfer();
    assert(!measureLayout, 'Browser lacks a native drag data store');
    const data = new Map();
    return {
      get types() {
        return [...data.keys()];
      },
      setData: (k, v) => data.set(k, v),
      getData: (k) => data.get(k) || ''
    };
  }
  function dragEvent(node, type, data) {
    const event =
      typeof DragEvent === 'function'
        ? new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: data })
        : new Event(type, { bubbles: true, cancelable: true });
    if (!event.dataTransfer) Object.defineProperty(event, 'dataTransfer', { value: data });
    node.dispatchEvent(event);
  }
  const data = transfer();
  const columnMime = 'application/x-redux-pods-column';
  dragEvent(sourceButton, 'dragstart', data);
  assert(data.getData(columnMime) === 'alternative', 'Drag must originate from the selected CSV header');
  dragEvent(destination, 'dragover', data);
  dragEvent(destination, 'drop', data);
  dragEvent(sourceButton, 'dragend', data);
  const external = transfer();
  external.setData(columnMime, 'unknown-header');
  dragEvent(destination, 'dragover', external);
  dragEvent(destination, 'drop', external);
  external.setData(columnMime, 'headline');
  dragEvent(destination, 'drop', external);
  await click('Compact table');
  assert(
    byLabel('CSV column for heading').value === 'alternative',
    'Legitimate drop lost or unknown header accepted'
  );
  await click('Visual mapping');
  await click('Exclude heading');
  await click('Compact table');
  assert(byLabel('CSV column for heading').value === '', 'Visual exclusion did not reach the table');
  await click('Visual mapping');
  await choose('Search CSV columns', '');
  await click('Select CSV column headline');
  await click('Assign CSV column to heading');
  await wait(() => button('Assign CSV column to heading').textContent.includes('headline'), 'click assignment');
  await activate(button('Select CSV column alternative'));
  await wait(
    () => button('Select CSV column alternative').getAttribute('aria-pressed') === 'true',
    'keyboard source selection'
  );
  await activate(button('Assign CSV column to heading'));
  await click('Compact table');
  await wait(() => byLabel('CSV column for heading'), 'mapping table');
  assert(
    byLabel('CSV column for heading').value === 'alternative',
    'Keyboard assignment lost after switching layouts'
  );
  const templateLink = root.querySelector('a[download$="-mapping.json"]');
  const template = JSON.parse(decodeURIComponent(templateLink.href.split(',').slice(1).join(',')));
  const assignment = template.fields.find(field => field.key === 'heading');
  assert(assignment.column === 'alternative' && !templateLink.href.includes('ceramics') &&
    !templateLink.href.includes('source-fixture'), 'Template must preserve assignments without record samples or tokens');
  const disclosure = name => [...root.querySelectorAll('summary')].find(el => el.textContent === name);
  disclosure('Field rules').click();
  await click('Add rule');
  await choose('Column for rule 1','alternative');
  await choose('Operation for rule 1','date_format');
  await choose('Input date format for rule 1','m/d/Y');
  await choose('Output date format for rule 1','Ymd');
  await choose('Operation for rule 1','join_column');
  await choose('Other column for rule 1','headline');
  await choose('Join separator for rule 1',' / ');
  disclosure('Saved presets').click();
  await wait(() => calls.some(call=>call.route==='presets' && call.json.action==='list'), 'owner presets listed');
  await choose('Preset name','Repeat import');
  await click('Save new preset');
  await click('Remove rule');
  await click('Apply preset');
  await wait(() => byLabel('Column for rule 1')?.value === 'alternative', 'preset restored rule and source column');
  assert(byLabel('Other column for rule 1')?.value==='headline' && byLabel('Join separator for rule 1')?.value===' / ','Preset lost its second source column or join separator');
  await click('Remove preset');
  await click('Confirm removal');
  await click('Remove rule');
  disclosure('Field rules').click();
  disclosure('Saved presets').click();
  const templateInput = byLabel('Mapping template file');
  const loadTemplate = (value) => {
    const file = new File([JSON.stringify(value)], 'mapping.json', {type: 'application/json'});
    Object.defineProperty(templateInput, 'files', {configurable:true, value:[file]});
    templateInput.dispatchEvent(new Event('change', {bubbles:true}));
  };
  loadTemplate({...template, pod:'different-pod'});
  await wait(() => root.textContent.includes('different destination Pod'), 'wrong destination rejected');
  loadTemplate({...template, fields:[{...assignment, destination:['Pods','boolean','',false]}]});
  await wait(() => root.textContent.includes('has changed type'), 'schema drift rejected');
  loadTemplate({...template, fields:[{...assignment, column:'missing-column'}]});
  await wait(() => root.textContent.includes('missing source column'), 'unknown column rejected');
  assert(byLabel('CSV column for heading').value === 'alternative', 'Rejected template changed the working mapping');
  loadTemplate({...template, fields:template.fields.map(f => f.key === 'heading' ? {...f, column:''} : f)});
  await wait(() => byLabel('CSV column for heading').value === '', 'explicit exclusion in imported template');
  const excludedTemplate = root.querySelector('a[download$="-mapping.json"]').href;
  assert(JSON.parse(decodeURIComponent(excludedTemplate.split(',').slice(1).join(','))).fields
    .some(f => f.key === 'heading' && f.column === ''), 'Template download lost an explicit exclusion');
  loadTemplate(template);
  await wait(() => byLabel('CSV column for heading').value === 'alternative', 'original mapping restored from file');
  assert(!calls.some(call => call.route === 'execute'), 'Loading a mapping executed an import');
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
  await observe('table-mapping');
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
  if (window.fixtureSchedule) {
    [...root.querySelectorAll('summary')].find(el=>el.textContent==='Schedule this import').click();
    await choose('Earliest start','2037-01-15T12:30');
    await click('Schedule import');
    await wait(()=>root.textContent.includes('Synthetic queue transport interruption.'),'interrupted scheduled admission');
    assert(!button('Retry from saved cursor'),'Scheduled import offered immediate execution');
    await click('Retry background request');
    await wait(()=>calls.filter(c=>c.route==='queue').length===2,'retry original schedule');
    const attempts=calls.filter(c=>c.route==='queue');
    assert(JSON.stringify(attempts[0].json)===JSON.stringify(attempts[1].json) && !calls.some(c=>c.route==='execute'),'Scheduled retry changed its approved request');
    return;
  }
  await click('Start import');
  await wait(
    () => window.finishSecondBatch && root.textContent.includes('1 of 2 records processed'),
    'live cursor feedback'
  );
  assert(root.querySelector('progress')?.value === 1, 'Import progress is not server-reported');
  const receiptCount = (label) =>
    [...root.querySelectorAll('dt')].find((dt) => dt.textContent === label)?.nextElementSibling?.textContent;
  assert(
    receiptCount('Processed') === '1' && receiptCount('Updated') === '1' && receiptCount('Errors') === '0',
    'Interim receipt counts do not match the first acknowledged batch'
  );
  const activity = root.querySelector('[aria-label="Recent row activity"]');
  assert(
    activity?.textContent.includes('course-one') && !activity.textContent.includes('course-two'),
    'Recent activity must show only acknowledged work'
  );
  await observe('import-progress');
  window.finishSecondBatch();
  await wait(() => root.textContent.includes('Temporary transport interruption.'), 'interrupted cursor preserved');
  await click('Retry from saved cursor');
  await wait(() => root.textContent.includes('Import complete'), 'execution results');
  const cursorRequests = calls.filter((c) => c.route === 'execute');
  assert(cursorRequests.map((c) => c.json.cursor).join(',') === '0,1,1', 'Cursor sequence incorrect');
  const acquired = calls.find((c) => c.route === 'preflight' && c.json.review_hash);
  assert(
    acquired?.json.mapping.heading === 'alternative' && acquired.json.options.mode === 'update',
    'Manual mapping or strategy lost at approval'
  );
  assert(root.querySelector('a[href*="post=24"]'), 'Result link missing');
  assert(
    receiptCount('Processed') === '2' &&
      receiptCount('Updated') === '2' &&
      root.querySelector('progress')?.value === 2,
    'Completed receipt counts do not match the acknowledged rows'
  );
  await choose('Filter results', 'error');
  assert(!root.querySelector('a[href*="post=24"]'), 'Error filter retained an updated record');
  await choose('Filter results', 'updated');
  assert(
    root.querySelector('a[href*="post=24"]') && root.querySelector('a[href*="post=25"]'),
    'Updated filter lost server acknowledgements'
  );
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
