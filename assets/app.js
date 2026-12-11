/* The plugin uses the React runtime bundled with WordPress. */
(function () {
  'use strict';

  const {createElement: h, Fragment, useState, useEffect, useRef} = wp.element;
  const config = window.RPI_CONFIG;

  async function api(route, {query = {}, body} = {}) {
    const url = new URL(config.root, window.location.href);
    if (url.searchParams.has('rest_route')) {
      url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/$/, '') + '/' + route);
    } else {
      url.pathname = url.pathname.replace(/\/$/, '') + '/' + route;
    }
    for (const [name, value] of Object.entries(query)) url.searchParams.set(name, value);

    const options = {credentials: 'same-origin', headers: {'X-WP-Nonce': config.nonce}};
    if (body !== undefined) {
      options.method = 'POST';
      if (body instanceof FormData) options.body = body;
      else {
        options.body = JSON.stringify(body);
        options.headers['Content-Type'] = 'application/json';
      }
    }
    const response = await fetch(url, options);
    const data = await response.json().catch(() => {
      throw new Error('WordPress returned an unreadable response. Check REST access and the PHP error log.');
    });
    if (!response.ok) {
      const error = new Error(data.message || 'WordPress could not complete this request.');
      error.status = response.status;
      error.code = data.code;
      throw error;
    }
    return data;
  }

  function downloadReport(rows) {
    const cell = value => {
      let text = String(value ?? '');
      if (/^\s*[=+@\-]|^[\t\r\n]/u.test(text)) text = "'" + text;
      return '"' + text.replace(/"/g, '""') + '"';
    };
    const columns = ['row', 'slug', 'id', 'status', 'message'];
    const csv = [columns.join(','), ...rows.map(row => columns.map(key => cell(row[key])).join(','))].join('\r\n');
    const url = URL.createObjectURL(new Blob([csv], {type: 'text/csv;charset=utf-8'}));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'redux-import-report.csv';
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  const button = (text, action, disabled = false, secondary = false) =>
    h('button', {type: 'button', className: secondary ? 'rpi-btn rpi-secondary' : 'rpi-btn', disabled, onClick: action}, text);
  const actions = (...buttons) => h('div', {className: 'rpi-actions'}, ...buttons);
  const label = (text, control) => h('label', {className: 'rpi-label'}, h('span', null, text), control);
  const select = (name, value, update, items, disabled = false) =>
    h('select', {'aria-label': name, value, disabled, onChange: e => update(e.target.value)},
      items.map(([key, title]) => h('option', {key, value: key}, title)));
  const checkbox = (text, value, update, disabled) =>
    h('label', {className: 'rpi-check'}, h('input', {type: 'checkbox', checked: value, disabled, onChange: e => update(e.target.checked)}), text);
  const code = text => h('code', null, text);
  const format = value => Array.isArray(value) ? value.join(', ') : (value === '' || value == null ? '—' : String(value));
  const table = (name, headers, rows) => h('div', {className: 'rpi-tablewrap', role: 'region', 'aria-label': name, tabIndex: 0},
    h('table', {'aria-label': name},
      h('thead', null, h('tr', null, headers.map(text => h('th', {scope: 'col', key: text}, text)))),
      h('tbody', null, rows)));
  const row = (key, ...cells) => h('tr', {key}, cells.map((cell, i) => h('td', {key: i}, cell)));
  const note = text => h('p', {className: 'rpi-note'}, text);

  function History({busy, run}) {
    const [jobs, setJobs] = useState(null);
    const [detail, setDetail] = useState(null);
    const [selectedRow, setSelectedRow] = useState(null);
    const [allowLive, setAllowLive] = useState(false);
    const [confirmed, setConfirmed] = useState(false);

    function resetSelection() {
      setSelectedRow(null);
      setConfirmed(false);
      setAllowLive(false);
    }
    async function refresh(token) {
      const list = await api('history');
      const job = token ? await api('history', {query: {token}}) : null;
      setJobs(list.jobs);
      setDetail(job);
      resetSelection();
    }
    useEffect(() => { run('Loading import history…', () => refresh()); }, []);
    function inspect(token) {
      run('Reading import…', () => refresh(token));
    }
    function inspectRow(number) {
      run('Reading recovery snapshot…', async () => {
        resetSelection();
        const job = await api('history', {query: {token: detail.token, row: number}});
        setSelectedRow({...job, selected_row: number});
      });
    }
    function rollback(number) {
      run('Restoring row…', async () => {
        await api('rollback', {body: {token: detail.token, row: number, confirm: true, allow_live: allowLive}});
        await refresh(detail.token);
      });
    }
    function resume() {
      run('Resuming import…', async () => {
        let cursor = detail.cursor;
        while (true) {
          const state = await api('execute', {body: {token: detail.token, cursor, confirm: true, allow_live: allowLive}});
          setDetail(current => ({...current, cursor: state.cursor, results: state.results}));
          if (state.done || state.stopped) break;
          if (!Number.isInteger(state.cursor) || state.cursor <= cursor) throw new Error('WordPress did not advance the import. Refresh its history before retrying.');
          cursor = state.cursor;
        }
        await refresh(detail.token);
      });
    }
    function forget() {
      run('Removing history…', async () => {
        await api('forget', {body: {token: detail.token, confirm: true}});
        await refresh();
      });
    }
    const terminal = ['completed', 'stopped'].includes(detail?.status);
    const mayResume = detail?.status === 'running' && detail.cursor < detail.total && !detail.pending;
    const snapshot = selectedRow?.snapshot;
    const number = selectedRow?.selected_row;
    const record = detail?.results?.find(item => item.row === number);
    const needsLive = !!detail?.live;
    const approveLive = needsLive && checkbox('Allow changes to published, private or scheduled records.', allowLive, setAllowLive, busy);
    return h(Fragment, null,
      h('div', {className: 'rpi-line'}, h('h2', null, detail ? 'Import details' : 'Saved imports'),
        button('Refresh history', () => inspect(detail?.token), busy, true)),
      !jobs?.length && !busy && note(jobs ? 'Your import history is empty.' : 'History could not be loaded.'),
      !detail && jobs?.length > 0 && table('Import history', ['Destination', 'Started', 'Progress', 'Status', 'Review'], jobs.map(job =>
        row(job.token, code(job.pod), new Date(job.started * 1000).toLocaleString(), job.cursor + ' / ' + job.total,
          job.status, button('Inspect import', () => inspect(job.token), busy, true)))),
      detail && h(Fragment, null, h('p', null, detail.pod + ' · ' + detail.status + ' · ' + detail.cursor + ' / ' + detail.total + ' records'),
        (detail.pending || detail.status === 'interrupted') && note('A row may have been partially written. Check its record and snapshot before taking further action.'),
        detail.pending && h('p', null, 'Pending row ', detail.pending.row, ' ', code(detail.pending.slug)),
        detail.pending?.row && button('Inspect pending row', () => inspectRow(detail.pending.row), busy, true),
        detail.results?.length > 0 && table('History records', ['Row', 'Record', 'Result', 'Review'], detail.results.map(item =>
          row(item.row, item.row, code(item.slug), h(Fragment, null, item.rolled_back ? 'Restored' : item.status, h('small', null, item.message)),
            item.status === 'skipped' ? '—' : button('Inspect row ' + item.row, () => inspectRow(item.row), busy, true)))),
        selectedRow && h('section', {className: 'rpi-section'}, h('h3', null, 'Recovery for row ' + number),
          snapshot ? table('Recovery snapshot', ['Field', 'Before import', 'Intended', 'After import'],
            [...new Set([...Object.keys(snapshot.before || {}), ...Object.keys(snapshot.intended || {}), ...Object.keys(snapshot.after || {})])].map(key =>
              row(key, code(key), format(snapshot.before?.[key]), format(snapshot.intended?.[key]), format(snapshot.after?.[key]))))
            : note('There is no saved field snapshot for this row.'),
          terminal && record?.can_rollback && !record.rolled_back && h(Fragment, null,
            checkbox('Restore this row to its recorded values.', confirmed, setConfirmed, busy), approveLive,
            button('Restore row', () => rollback(number), busy || !confirmed || (needsLive && !allowLive)))),
        mayResume && !selectedRow && h(Fragment, null, checkbox('Continue this approved import from its saved position.', confirmed, setConfirmed, busy),
          approveLive, button('Continue import', resume, busy || !confirmed || (needsLive && !allowLive))),
        (terminal || detail.status === 'interrupted') && !selectedRow && h('details', {className: 'rpi-details'},
          h('summary', null, 'Remove recovery information'), checkbox('Permanently remove the history and recovery snapshots for this import.', confirmed, setConfirmed, busy),
          button('Remove import history', forget, busy || !confirmed)),
        mayResume && !selectedRow && h('details', {className: 'rpi-details'}, h('summary', null, 'Stop remaining rows'),
          button('Stop import and keep history', () => run('Stopping import…', async () => {
            await api('discard', {body: {token: detail.token}}); await refresh(detail.token);
          }), busy, true)),
        actions(detail.results?.length > 0 && button('Download report', () => downloadReport(detail.results), busy, true),
          button('Back to history', () => inspect(null), busy, true))));
  }


  const titles = {dashboard:'Dashboard', import:'Import', explorer:'Pods Explorer', history:'Import History', settings:'Settings', status:'System Status'};
  const icon = name => h('span', {className:'dashicons dashicons-' + name, 'aria-hidden':'true'});
  const link = (text, url, style='') => h('a', {href:url, className:style || undefined}, text);
  const panel = (...children) => h('section', {className:'rpi-panel'}, ...children);
  const hint = text => h('p', {className:'rpi-description'}, text);
  const busyText = message => h('p', {className:'rpi-muted', role:'status'}, message);
  const count = n => Number(n).toLocaleString();

  function useRead(load, deps) {
    const [state, setState] = useState({loading:true});
    const [attempt, setAttempt] = useState(0);
    useEffect(() => {
      let active = true;
      setState({loading:true});
      Promise.resolve().then(load).then(
        data => { if (active) setState({data, loading:false}); },
        error => { if (active) setState({error:error.message, loading:false}); }
      );
      return () => { active = false; };
    }, [...deps, attempt]);
    return {...state, retry:() => setAttempt(n => n + 1)};
  }

  function problem(resource) {
    if (!resource.error) return null;
    return h('div', {className:'rpi-error', role:'alert'}, h('span', null, resource.error), ' ',
      h('button', {type:'button',className:'rpi-link-button',onClick:resource.retry}, 'Retry'));
  }

  function overviewTabs(active) {
    return h('nav', {className:'rpi-tabs', 'aria-label':'Dashboard views'},
      ...[['dashboard','Overview'],['status','System Status']].map(([key, text]) =>
        h('a', {key,href:config.urls[key],'aria-current':active === key ? 'page' : undefined}, text)));
  }

  function ModeControl({advanced, save, busy}) {
    return h('fieldset', {className:'rpi-mode',disabled:busy},
      h('legend', null, 'Interface mode'),
      h('div', null, ...[[false,'Easy'],[true,'Advanced']].map(([value, text]) =>
        h('label', {key:text}, h('input', {type:'radio',name:'rpi-mode',checked:advanced === value,
          onChange:() => save({advanced:value})}), h('span', null, text)))));
  }

  async function countCustomFields(pods) {
    let total = 0;
    for (let i = 0; i < pods.length; i += 4) {
      const batch = await Promise.all(pods.slice(i, i + 4).map(p => api('schema', {query:{pod:p.name}})));
      for (const fields of batch) total += fields.filter(f => f.group === 'Pods' && f.supported !== false).length;
    }
    return total;
  }

  function Dashboard({pods, preferences, save, busy}) {
    const history = useRead(() => api('history'), []);
    const schemas = useRead(() => pods.data ? countCustomFields(pods.data) : null, [pods.data]);
    const stats = [
      ['Detected Pods', pods.data?.length], ['Supported custom fields', schemas.data],
      ['Saved imports', history.data?.jobs.length],
    ];
    return h(Fragment, null,
      h('div', {className:'rpi-page-title'}, h('div', null, h('h1', null, 'Dashboard'),
        hint('Manage CSV imports, inspect Pods fields and review changes to your content.')),
        h(ModeControl,{advanced:preferences.advanced, save, busy})),
      overviewTabs('dashboard'),
      !config.system.pods && h('p', {className:'rpi-warning',role:'status'}, 'Pods is inactive. Activate Pods to discover destinations.'),
      problem(pods), problem(schemas), problem(history),
      h('div', {className:'rpi-overview'},
        h('section', {className:'rpi-panel rpi-start'},
          h('div', {className:'rpi-icon-tile'}, icon('upload')),
          h('div', null, h('h2', null, 'Import a CSV'), hint('Upload a file, map its columns and review every change before importing.'),
            link('Start import', config.urls.import, 'rpi-btn'))),
        h('section', {className:'rpi-panel rpi-summary'}, h('h2', null, 'Workspace summary'),
          h('dl', {className:'rpi-metrics'}, ...stats.map(([name, value]) =>
            h('div', {key:name}, h('dt', null, name), h('dd', null, value == null ? '—' : count(value))))),
          (pods.loading || history.loading || schemas.loading) && busyText('Reading workspace data…'))),
      h('h2', {className:'rpi-section-title'}, 'Modules'),
      h('div', {className:'rpi-modules'}, ...[
        ['explorer','networking','Pods Explorer','Inspect field groups, requirements and relationship targets.','Explore Pods'],
        ['history','backup','Import History','Review processed rows, download reports and recover supported updates.','View history'],
        ['settings','admin-settings','Settings','Choose your interface mode and default import options.','Manage settings'],
      ].map(([key, glyph, title, body, action]) => h('section', {className:'rpi-panel rpi-module',key},
        h('div', {className:'rpi-module-title'}, icon(glyph), h('h3', null, title)), hint(body), link(action,config.urls[key],'rpi-module-link')))),
      h('section', {className:'rpi-panel rpi-recent'}, h('div', {className:'rpi-line'},
        h('h2', null, 'Recent imports'), link('View all imports', config.urls.history)),
        history.loading ? busyText('Loading imports…') : history.error ? hint('Import history is unavailable.') :
          history.data.jobs.length ? table('Recent imports', ['Destination','Started','Rows processed','Status'],
            history.data.jobs.slice(0,5).map(job=>row(job.token,code(job.pod),new Date(job.started*1000).toLocaleString(),
              count(job.cursor) + ' / ' + count(job.total), h('span',{className:'rpi-status'},job.status)))) :
            hint('Your first import will appear here after execution begins.')));
  }

  function ExplorerFields({target, advanced}) {
    const schema = useRead(() => api('schema',{query:{pod:target}}), [target]);
    const [search,setSearch] = useState('');
    const [group,setGroup] = useState('');
    if (schema.loading) return busyText('Loading field definitions…');
    if (schema.error) return problem(schema);
    const fields = schema.data;
    const groupName = f => f.group_label || f.group;
    const groups = Array.from(new Set(fields.map(groupName)));
    const term = search.trim().toLowerCase();
    const shown = fields.filter(f => (!group || groupName(f) === group) && [f.key,f.label,f.type,groupName(f)].join(' ').toLowerCase().includes(term));
    const url = new URL(config.urls.import, window.location.href);
    url.searchParams.set('target',target);
    return h(Fragment, null,
      h('div',{className:'rpi-line'},h('h2',null,'Field definitions'),link('Import to this Pod',url.href,'rpi-btn rpi-secondary')),
      h('div',{className:'rpi-filterbar'},
        label('Search fields',h('input',{type:'search',value:search,onChange:e=>setSearch(e.target.value)})),
        label('Field group',select('Field group',group,setGroup,[['','All groups'],...groups.map(g=>[g,g])]))),
      h('p',{className:'rpi-muted',role:'status'}, count(shown.length)+' of '+count(fields.length)+' fields'),
      shown.length ? table('Pod fields',['Destination field','Group','Field type','Configuration'],
        shown.map(f=>row(f.key,h(Fragment,null,h('strong',null,f.label),h('br'),code(f.key)),groupName(f),code(f.type),
          [f.supported === false ? (f.reason || 'Unsupported') : 'Supported',f.required && 'Required',
           f.target && (f.multiple ? 'Multiple' : 'Single')+' → '+f.target,
           advanced && f.unique && 'Eligible match key', advanced && f.default != null && 'Default: '+format(f.default)].filter(Boolean).join(' · ')))) : hint('No fields match these filters.'));
  }

  function Explorer({pods, advanced}) {
    const [target, setTarget] = useState('');
    return h(Fragment,null,h('h1',null,'Pods Explorer'),hint('Inspect the schema of each available meta-backed post type.'),
      panel(h('h2',null,'Choose a Pod'),problem(pods),pods.loading ? busyText('Loading Pods…') :
        pods.data?.length ? label('Destination Pod',select('Destination Pod',target,setTarget,[['','Select a Pod'],...pods.data.map(p=>[p.name,p.label+' · '+p.name])])) :
          !pods.error && hint('No supported Pods are available to your account.')),
      target && panel(h(ExplorerFields,{key:target,target,advanced})));
  }

  function Settings({preferences,save,busy}) {
    const [draft,setDraft] = useState(preferences);
    const [section,setSection] = useState('general');
    const [saved,setSaved] = useState(false);
    const update = (key,value) => {setDraft(current=>({...current,[key]:value}));setSaved(false);};
    const dirty = Object.keys(draft).some(key=>draft[key] !== preferences[key]);
    async function submit(e) {
      e.preventDefault();
      const patch = Object.fromEntries(Object.entries(draft).filter(([key,value])=>preferences[key] !== value));
      if (dirty && await save(patch)) setSaved(true);
    }
    return h(Fragment,null,h('h1',null,'Settings'),hint('These defaults apply to new imports for your account on this site.'),
      h('div',{className:'rpi-settings'},
        h('nav',{'aria-label':'Settings sections'},...[
          ['general','admin-settings','General'],['defaults','media-spreadsheet','Import defaults']
        ].map(([key,glyph,title])=>h('button',{type:'button',key,'aria-current':section===key?'true':undefined,
          onClick:()=>{setSection(key);setSaved(false);}},icon(glyph),title))),
        h('form',{className:'rpi-panel',onSubmit:submit},
          h('fieldset',{disabled:busy},h('legend',{className:'rpi-sr'},'Personal settings'),
            section==='general' ? h(Fragment,null,h('h2',null,'General'),h('div',{className:'rpi-setting-row'},
              label('Interface mode',select('Interface mode',draft.advanced?'advanced':'easy',v=>update('advanced',v==='advanced'),[['easy','Easy'],['advanced','Advanced']])),
              hint('Advanced mode adds record identity and CSV parsing options. Both modes require review and confirmation.'))) :
            h(Fragment,null,h('h2',null,'Import defaults'),
              h('div',{className:'rpi-setting-row'},label('Import strategy',select('Import strategy',draft.mode,v=>update('mode',v),[
                ['upsert','Update or create'],['update','Update existing only'],['create','Create new only']])),hint('You can change the strategy for each file.')),
              h('div',{className:'rpi-setting-row'},checkbox('Preserve existing values for blank CSV cells',draft.preserveBlank,v=>update('preserveBlank',v)),hint('Clearing this setting may overwrite an existing mapped value with an empty cell.')),
              draft.advanced && h(Fragment,null,
                h('div',{className:'rpi-setting-row'},label('CSV delimiter',select('CSV delimiter',draft.delimiter,v=>update('delimiter',v),[[',','Comma'],[';','Semicolon'],['\t','Tab']]))),
                h('div',{className:'rpi-setting-row'},label('Relationship delimiter',select('Relationship delimiter',draft.relationshipDelimiter,v=>update('relationshipDelimiter',v),[['|','Pipe (|)'],[',','Comma'],[';','Semicolon']])),
                  h('details',{className:'rpi-details'},h('summary',null,'When is this used?'),hint('Separates multiple related post references in a single CSV cell.')))))),
          h('div',{className:'rpi-settings-save'},h('button',{type:'submit',className:'rpi-btn',disabled:busy||!dirty},'Save changes'),
            h('span',{role:'status'},saved?'Changes saved.':dirty?'Unsaved changes':'')))));
  }

  function SystemStatus({pods}) {
    const sys = config.system;
    return h(Fragment,null,h('h1',null,'System Status'),hint('Review the components and limits used by this installation.'),overviewTabs('status'),
      panel(h('h2',null,'Environment'),table('Environment',['Component','Detected value'],[
        row('plugin','Redux Pods Importer',config.version),row('wordpress','WordPress',sys.wordpress),row('php','PHP',sys.php),
        row('pods','Pods Framework',sys.pods || 'Inactive · required for imports'),row('yoast','Yoast SEO',sys.yoast || 'Inactive · optional'),
        row('rest','Authorized Pods discovery',pods.loading?'Checking…':pods.error?'Check failed':'Connected'),
      ]),problem(pods),button('Run connection check',pods.retry,pods.loading,true)),
      panel(h('h2',null,'CSV limits'),table('CSV limits',['Limit','Effective value'],[
        row('bytes','File size',count(sys.maxUploadBytes)+' bytes'),row('rows','Data rows',count(sys.maxRows)),
        row('cols','Columns',count(sys.maxColumns)),row('cells','Data cells',count(sys.maxCells)),row('utf','Encoding','UTF-8, with or without BOM'),
      ])));
  }

  function App() {
    const section = Object.prototype.hasOwnProperty.call(titles, config.section) ? config.section : 'dashboard';
    const [preferences,setPreferences] = useState(config.preferences);
    const [busy,setBusy] = useState('');
    const [error,setError] = useState('');
    const lock = useRef(false);
    const needsPods = ['dashboard','explorer','import','status'].includes(section);
    const pods = useRead(()=>needsPods ? api('pods') : [],[needsPods]);
    async function run(message, work) {
      if (lock.current) return false;
      lock.current=true;setBusy(message);setError('');
      try {await work();return true;}
      catch (problem) {setError(problem.message || 'WordPress could not complete this request.');return false;}
      finally {lock.current=false;setBusy('');}
    }
    const save = patch => run('Saving preferences…',async()=>{setPreferences(await api('preferences',{body:patch}));});
    const sections = {
      dashboard:()=>h(Dashboard,{pods,preferences,save,busy:!!busy}),
      explorer:()=>h(Explorer,{pods,advanced:preferences.advanced}),
      settings:()=>h(Settings,{preferences,save,busy:!!busy}),
      history:()=>h(Fragment,null,h('h1',null,'Import History'),hint('Inspect your saved imports, resume an eligible job or review a recovery snapshot.'),
        panel(h(History,{busy:!!busy,run}))),
      status:()=>h(SystemStatus,{pods}),
      import:()=>h(Fragment,null,h('h1',null,'Import'),problem(pods),
        h(window.RPIWizard,{pods:pods.data || [],advanced:preferences.advanced,preferences,
          initialPod:config.initialPod,api,downloadReport,historyUrl:config.urls.history,editUrl:config.adminEdit})),
    };
    return h(Fragment,null,
      h('header',{className:'rpi-header'},link(h(Fragment,null,h('img',{src:config.logo,width:36,height:36,alt:''}),
        h('span',null,'Redux Pods Importer')),config.urls.dashboard,'rpi-brand'),
        h('div',{className:'rpi-header-tools'},h('span',{className:'rpi-version'},'v'+config.version),
          link(h(Fragment,null,icon('admin-generic'),'Settings'),config.urls.settings,'rpi-utility'))),
      h('main',{className:'rpi-main'},error && h('div',{className:'rpi-error',role:'alert'},error),
        busy && busyText(busy),sections[section]()));
  }

  const root = document.getElementById('rpi-app');
  if (root) {
    if (wp.element.createRoot) wp.element.createRoot(root).render(h(App));
    else wp.element.render(h(App),root);
  }
})();
