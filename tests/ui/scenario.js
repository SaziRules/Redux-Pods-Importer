/* Synthetic same-origin REST fixture for browser and DOM regression tests. */
window.rpiTest = function installFixture(root) {
  const calls = [];
  const fields = [
    {key: 'post_name', label: 'Post slug', type: 'slug', group: 'Core'},
    {key: 'post_id', label: 'Post ID', type: 'id', group: 'Identity'},
    {key: 'heading', label: 'Heading', type: 'text', group: 'Pods'},
    {key: 'restricted', label: 'Restricted field', type: 'file', group: 'Pods', supported: false, reason: 'Unsupported type'}
  ];
  const suggestions = {post_name: 'slug', heading: 'headline'};
  const record = {row: 2, slug: 'sample', id: 12, status: 'updated', message: '+2 "credits"', can_rollback: true};
  const existing = {row: 2, slug: 'sample', id: 12, action: 'update', warnings: ['Live record'], errors: [], changes: {heading: {before: 'Earlier', after: 'Updated'}}};
  let trips = 0;
  let rejectDiscard = true;
  window.RPI_CONFIG = {nonce: 'local-fixture', root, version: 'test', logo: 'data:,'};
  window.fetch = async (url, options) => {
    const route = (url.searchParams.get('rest_route') || url.pathname).split('/').pop();
    const json = typeof options.body === 'string' ? JSON.parse(options.body) : {};
    calls.push({route, json});
    const assert = (value, message) => { if (!value) throw Error(message); };
    assert(options.headers['X-WP-Nonce'] === 'local-fixture' && options.credentials === 'same-origin', 'Missing nonce or credential scope');
    assert(url.origin === location.origin, 'Unexpected request origin');
    let payload;
    if (route === 'pods') payload = [{name:'lab_book', label:'Books'}];
    else if (route === 'schema') {
      assert(url.searchParams.get('pod') === 'lab_book', 'Destination missing from query');
      payload = url.searchParams.has('source') ? {schema: fields, mapping: suggestions, mapping_details: {
        post_name: {confidence: 'high', reason: 'Recognized alias'}, heading: {confidence:'high', reason:'Exact label'},
        post_id: {reason:'No suggestion'}
      }} : fields;
    } else if (route === 'upload') {
      assert(options.body.get('file').name === 'sample.csv', 'Expected CSV multipart upload');
      payload = {name:'sample.csv', token:'source', count:2, headers:['slug','headline','alternate'],
        sample:[{slug:'sample',headline:'Updated',alternate:'<em>preview</em>'}]};
    } else if (route === 'preflight') {
      assert(json.mapping.heading === 'alternate' && json.options.match_by === 'post_name', 'Manual override or matching option lost');
      payload = {token:'plan' + (++trips), rows:[existing,{...existing,row:3,slug:'second',warnings:[]}],live:1,
        blocked:0,counts:{create:0,update:2,skip:0}};
    } else if (route === 'execute') {
      assert(json.confirm === true && json.allow_live === true && [0,1].includes(json.cursor), 'Missing explicit consent or cursor');
      payload = {cursor:json.cursor + 1,done:json.cursor === 1,stopped:false,total:2,
        results:json.cursor ? [record,{...record,row:3}] : [record]};
    } else if (route === 'history') {
      const job = {token:'saved',pod:'lab_book',status:'completed',live:1,cursor:1,total:1,started:1,updated:2,results:[record]};
      payload = url.searchParams.get('token') ? job : {jobs:[job]};
      if (url.searchParams.get('row')) payload.snapshot = {before:{heading:'Earlier'},intended:{heading:'Updated'},after:{heading:'Updated'}};
    } else if (route === 'rollback') {
      assert(json.token === 'saved' && json.row === 2 && json.confirm === true && json.allow_live === true, 'Invalid recovery approval');
      record.rolled_back = true; record.can_rollback = false;
      payload = {};
    } else if (route === 'discard') {
      if (json.token === 'source' && rejectDiscard) {
        rejectDiscard = false;
        return {ok:false,json:async () => ({message:'Temporary cleanup failure'})};
      }
      payload = {discarded:true};
    }
    else throw new Error('Unexpected endpoint ' + route);
    return {ok:true,json:async () => payload};
  };
  return calls;
};

window.rpiScenario = async function scenario(calls, measureLayout) {
  function assert(ok, msg) { if (!ok) throw Error(msg); }
  const wait = async (test, description) => {
    for (let i = 0; i < 200; i++) {
      if (test()) return;
      await new Promise(resolve => setTimeout(resolve, 10));
    }
    throw Error('Timed out waiting for ' + description + ' · ' + document.querySelector('#rpi-app').textContent.slice(-500));
  };
  const find = name => [...document.querySelectorAll('button')].find(el => el.textContent === name);
  const click = async name => { await wait(() => find(name) && !find(name).disabled, name); find(name).click(); await new Promise(r => setTimeout(r, 10)); };
  const choose = (name,value) => {
    const node = document.querySelector('select[aria-label="' + name + '"]');
    node.value = value;
    node.dispatchEvent(new Event('change', {bubbles:true}));
  };
  const check = text => {
    const el = [...document.querySelectorAll('label')].find(e => e.textContent.startsWith(text))?.querySelector('input[type=checkbox]');
    assert(el, 'Missing checkbox ' + text); el.click();
  };
  await wait(() => !document.querySelector('select[aria-label="Destination Pod"]')?.disabled && calls.some(c=>c.route==='pods'), 'discovery');
  assert(document.querySelector('select[aria-label="Destination Pod"]').value === '', 'First Pod should require explicit choice');
  await click('Light theme');
  assert(document.querySelector('.rpi-light'), 'Light theme missing');
  await click('Pods explorer');
  await click('Inspect Books');
  await wait(() => document.querySelector('table[aria-label="Pod fields"]'), 'Explorer field list');
  await click('Import to lab_book');
  const input = document.querySelector('input[type=file]');
  const file = new File(['slug,headline,alternate\nsample,Updated,safe'], 'sample.csv', {type:'text/csv'});
  Object.defineProperty(input,'files',{configurable:true,value:[file]});
  input.dispatchEvent(new Event('change',{bubbles:true}));
  await click('Continue to mapping');
  await wait(() => document.querySelector('table[aria-label="Field mappings"]'), 'field mapping');
  assert(document.querySelector('table[aria-label="CSV preview"]').textContent.includes('<em>preview</em>'), 'Source preview did not preserve text literally');
  assert(!document.querySelector('table[aria-label="CSV preview"] em'), 'Source preview interpreted HTML');
  assert(document.body.textContent.includes('Recognized alias'), 'Missing server mapping rationale');
  assert(document.querySelector('select[aria-label="CSV column for restricted"]').disabled, 'Unsupported field accepts mappings');
  choose('CSV column for heading','alternate');
  await click('Run preflight');
  await wait(() => find('Execute import'), 'preflight');
  assert(document.body.textContent.includes('Earlier') && document.body.textContent.includes('Updated'), 'Diff missing values');
  check('I have reviewed');
  await new Promise(r=>setTimeout(r,10));
  assert(find('Execute import').disabled, 'Live import lacks separate approval');
  await click('Edit mapping');
  assert(calls.some(c=>c.route==='discard' && c.json.token==='plan1'), 'Edited mapping retained approved plan');
  await click('Run preflight');
  await wait(() => find('Execute import'), 'fresh preflight');
  assert(!document.querySelector('input[type=checkbox]:checked'), 'Prior approvals carried over');
  check('Allow updates'); check('I have reviewed');
  await click('Execute import');
  await wait(() => document.body.textContent.includes('Import complete'), 'execution');
  assert(calls.filter(c=>c.route==='execute').map(c=>c.json.cursor).join(',') === '0,1','Incorrect execution cursor sequence');
  let reportBlob;
  URL.createObjectURL = blob => { reportBlob = blob; return 'blob:synthetic-report'; };
  URL.revokeObjectURL = () => {};
  HTMLAnchorElement.prototype.click = function () {};
  await click('Download report');
  const csv = await new Promise(resolve => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.readAsText(reportBlob);
  });
  assert(csv.includes(`"'+2 ""credits"""`), 'Spreadsheet prefix and embedded quotes must be escaped');
  await click('Import history');
  await click('Inspect import');
  await click('Inspect row 2');
  await wait(() => document.querySelector('table[aria-label="Recovery snapshot"]'), 'recovery snapshot');
  check('Restore this row');
  await new Promise(r=>setTimeout(r,10));
  assert(find('Restore row').disabled,'Live rollback lacks separate approval');
  check('Allow changes to published');
  await click('Restore row');
  await wait(() => document.body.textContent.includes('Restored'),'restored result');
  await click('Import workspace');
  await click('Clear session');
  await wait(() => document.body.textContent.includes('Temporary cleanup failure'), 'recoverable cleanup failure');
  assert(find('Download report') && !find('Download report').disabled, 'Failed cleanup lost the report');
  await click('Clear session');
  await wait(() => find('Continue to mapping'), 'new import');
  if(measureLayout) assert(document.documentElement.scrollWidth <= window.innerWidth, 'Viewport overflows horizontally');
  return 'PASS explicit destination, Explorer, theme, multipart source, escaped preview, mapping rationale and override, invalidation, field diff, live consent, sequential cursor, history and recovery';
};
