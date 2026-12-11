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
    if (!response.ok) throw new Error(data.message || 'WordPress could not complete this request.');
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

  function SourcePreview({source}) {
    if (!source.sample?.length) return null;
    return h('details', {className: 'rpi-details'}, h('summary', null, 'Preview source rows'),
      table('CSV preview', source.headers, source.sample.map((record, index) =>
        row(index, ...source.headers.map(header => format(record[header]))))));
  }

  function Fields({fields, mapping, setField, headers, suggestions, details, busy}) {
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const matches = fields.filter(field => {
      if (!String(field.label + ' ' + field.key).toLowerCase().includes(search.toLowerCase())) return false;
      if (filter === 'pending') return !mapping[field.key] && field.supported !== false;
      if (filter === 'unsupported') return field.supported === false;
      return filter === 'all' || field.group === filter;
    });
    return h(Fragment, null,
      h('div', {className: 'rpi-formgrid'},
        label('Search fields', h('input', {type: 'search', value: search, onChange: e => setSearch(e.target.value)})),
        label('Filter fields', select('Filter fields', filter, setFilter, [
          ['all', 'All fields'], ['pending', 'Unmapped'], ['unsupported', 'Unsupported'],
          ['Core', 'WordPress'], ['Identity', 'Record identity'], ['Pods', 'Pods'], ['SEO', 'Yoast SEO']
        ]))),
      !matches.length ? note('No fields match these filters.') :
        table('Field mappings', ['Destination', 'Type', 'CSV column', 'Match'], matches.map(field => {
          const detail = details[field.key] || {};
          const value = Object.hasOwn(mapping, field.key) ? mapping[field.key] : '';
          const suggested = Object.hasOwn(suggestions, field.key) ? suggestions[field.key] : '';
          const unsupported = field.supported === false;
          const reason = unsupported ? (field.reason || 'Unsupported field configuration') :
            (value !== suggested ? (value ? 'Manual selection' : 'Manually skipped') : detail.reason || 'No match');
          return row(field.key,
            h(Fragment, null, h('strong', null, field.label), field.required && ' (required)', code(field.key)),
            h(Fragment, null, field.type, field.target && code(field.target + (field.multiple ? ' · multiple' : ' · single'))),
            select('CSV column for ' + field.key, value, next => setField(field.key, next),
              [['', 'Skip field'], ...headers.map(name => [name, name])], busy || unsupported),
            h(Fragment, null, reason, !unsupported && value && value === suggested && detail.confidence != null &&
              h('small', null, 'Confidence · ' + detail.confidence)));
        })));
  }

  function Changes({changes}) {
    const entries = Object.entries(changes || {});
    if (!entries.length) return '—';
    return h('details', null, h('summary', null, entries.length + (entries.length === 1 ? ' field' : ' fields')),
      h('dl', {className: 'rpi-diffs'}, entries.map(([key, change]) => h('div', {key},
        h('dt', null, code(key)), h('dd', null, h('small', null, 'Before'), format(change.before)),
        h('dd', null, h('small', null, 'After'), format(change.after))))));
  }

  function Preflight({plan, busy, onEdit, onExecute}) {
    const [allowLive, setAllowLive] = useState(false);
    const [confirmed, setConfirmed] = useState(false);
    const [page, setPage] = useState(0);
    const size = 25;
    const pages = Math.ceil(plan.rows.length / size);
    return h(Fragment, null,
      h('h2', null, plan.blocked ? 'Resolve validation errors' : 'Review planned changes'),
      h('p', null, 'Preflight is a read-only preview. Expand a field count to review its values.'),
      h('dl', {className: 'rpi-stats'}, [
        ['Create', plan.counts.create], ['Update', plan.counts.update], ['Skip', plan.counts.skip],
        ['Blocked', plan.blocked], ['Live updates', plan.live]
      ].map(([name, count]) => h('div', {key: name}, h('dt', null, name), h('dd', null, count)))),
      table('Preflight records', ['Row', 'Record', 'Action', 'Changes', 'Validation'], plan.rows.slice(page * size, (page + 1) * size).map(item =>
        row(item.row, item.row, h(Fragment, null, code(item.slug), item.id ? '#' + item.id : null),
          item.action || 'Blocked', h(Changes, {changes: item.changes}),
          h('span', {className: item.errors.length ? 'rpi-bad' : item.warnings.length ? 'rpi-warn' : 'rpi-good'},
            [...item.errors, ...item.warnings].join(' · ') || 'Ready')))),
      pages > 1 && actions(button('Previous records', () => setPage(page - 1), page === 0, true),
        h('span', null, (page + 1) + ' / ' + pages), button('Next records', () => setPage(page + 1), page + 1 === pages, true)),
      plan.live > 0 && checkbox('Allow updates to ' + plan.live + ' published, private or scheduled records.', allowLive, setAllowLive, busy),
      checkbox('I have reviewed this import and have a database backup.', confirmed, setConfirmed, busy || !!plan.blocked),
      actions(button('Edit mapping', onEdit, busy, true),
        button('Execute import', () => onExecute(allowLive), busy || !!plan.blocked || !confirmed || (!!plan.live && !allowLive))));
  }

  function Explorer({pods, busy, browse, selected, fields, usePod, canChoose}) {
    return h(Fragment, null, h('h2', null, 'Installed Pods'), h('p', null, 'Inspect the fields available on each supported post type.'),
      ...pods.map(pod => h('div', {className: 'rpi-podrow', key: pod.name},
        h('div', null, h('strong', null, pod.label), code(pod.name)), button('Inspect ' + pod.label, () => browse(pod.name), busy, true))),
      !pods.length && !busy && note('No supported Pods post types were found.'),
      selected && h('section', {className: 'rpi-section'},
        h('h3', null, 'Fields in ' + selected), table('Pod fields', ['Field', 'Group', 'Type', 'Configuration'], fields.map(field =>
          row(field.key, h(Fragment, null, h('strong', null, field.label), code(field.key)), field.group_label || field.group,
            field.type, [field.supported === false ? 'Unsupported' : 'Supported', field.required && 'Required',
              field.target && (field.multiple ? 'Multiple · ' : 'Single · ') + field.target,
              field.default != null && field.default !== '' && 'Default · ' + format(field.default)].filter(Boolean).join(' / ')))),
        canChoose && actions(button('Import to ' + selected, () => usePod(selected), busy))));
  }

  function History({busy, run, currentPlan, onChanged}) {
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
          onChanged(detail.token, state);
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
      h('div', {className: 'rpi-line'}, h('h2', null, detail ? 'Import details' : 'Recent imports'),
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
        (terminal || detail.status === 'interrupted') && !selectedRow && currentPlan !== detail.token && h('details', {className: 'rpi-details'},
          h('summary', null, 'Remove recovery information'), checkbox('Permanently remove the history and recovery snapshots for this import.', confirmed, setConfirmed, busy),
          button('Remove import history', forget, busy || !confirmed)),
        mayResume && !selectedRow && h('details', {className: 'rpi-details'}, h('summary', null, 'Stop remaining rows'),
          button('Stop import and keep history', () => run('Stopping import…', async () => {
            await api('discard', {body: {token: detail.token}}); await refresh(detail.token);
          }), busy, true)),
        actions(detail.results?.length > 0 && button('Download report', () => downloadReport(detail.results), busy, true),
          button('Back to history', () => inspect(null), busy, true))));
  }

  function App() {
    const [pods, setPods] = useState([]);
    const [loaded, setLoaded] = useState(false);
    const [pod, setPod] = useState('');
    const [file, setFile] = useState(null);
    const [separator, setSeparator] = useState(',');
    const [mode, setMode] = useState('upsert');
    const [preserve, setPreserve] = useState(true);
    const [relationshipSeparator, setRelationshipSeparator] = useState('|');
    const [matchBy, setMatchBy] = useState('post_name');
    const [source, setSource] = useState(null);
    const [schema, setSchema] = useState(null);
    const [mapping, setMapping] = useState({});
    const [plan, setPlan] = useState(null);
    const [results, setResults] = useState(null);
    const [executionFault, setExecutionFault] = useState('');
    const [step, setStep] = useState(0);
    const [view, setView] = useState('Import workspace');
    const [explored, setExplored] = useState(null);
    const [busy, setBusy] = useState('');
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [light, setLight] = useState(() => {
      try { return localStorage.getItem('redux-importer-theme') === 'light'; } catch { return false; }
    });
    const running = useRef(false);
    const panel = useRef(null);

    async function run(status, work) {
      if (running.current) return;
      running.current = true;
      setBusy(status);
      setError('');
      setNotice('');
      try { await work(); }
      catch (err) { setError(err.message || String(err)); }
      finally { running.current = false; setBusy(''); }
    }
    function loadPods() {
      return run('Loading Pods…', async () => { setPods(await api('pods')); setLoaded(true); });
    }
    useEffect(() => { loadPods(); }, []);
    useEffect(() => {
      if (!notice) return;
      const timer = window.setTimeout(() => setNotice(''), 5000);
      return () => window.clearTimeout(timer);
    }, [notice]);
    const didMount = useRef(false);
    useEffect(() => {
      if (didMount.current) panel.current?.focus();
      didMount.current = true;
    }, [step, view]);

    function toggleTheme() {
      try { localStorage.setItem('redux-importer-theme', light ? 'dark' : 'light'); } catch { /* Session-only theme. */ }
      setLight(!light);
    }
    async function clearPlan() {
      if (plan) await api('discard', {body: {token: plan.token}});
      setPlan(null);
      setResults(null);
    }
    function backToMapping() {
      run('Closing preflight…', async () => { await clearPlan(); setStep(1); });
    }
    function backToSource() {
      run('Closing source…', async () => {
        // The server closes the source and its active plan together.
        if (source) await api('discard', {body: {token: source.token}});
        setPlan(null);
        setResults(null);
        setExecutionFault('');
        setSource(null);
        setSchema(null);
        setMapping({});
        setMatchBy('post_name');
        setFile(null);
        setStep(0);
      });
    }
    function prepare() {
      if (!file || !pod) return;
      run('Reading source and schema…', async () => {
        const data = new FormData();
        data.append('file', file);
        data.append('delimiter', separator);
        const csv = await api('upload', {body: data});
        let discovered;
        try {
          discovered = await api('schema', {query: {pod, source: csv.token}});
          if (!(discovered.fields || discovered.schema) || !discovered.mapping) throw new Error('The server could not supply a field mapping.');
        } catch (err) {
          await api('discard', {body: {token: csv.token}}).catch(() => {});
          throw err;
        }
        const descriptors = discovered.fields || discovered.schema;
        setSource(csv);
        setSchema({fields: Object.values(descriptors), mapping: discovered.mapping, details: discovered.mapping_details || {}});
        setMapping(discovered.mapping);
        setStep(1);
      });
    }
    function validate() {
      run('Validating records…', async () => {
        const included = Object.fromEntries(Object.entries(mapping).filter(([, header]) => header !== ''));
        const options = {mode, preserve_blank: preserve, relationship_delimiter: relationshipSeparator, match_by: matchBy};
        setPlan(await api('preflight', {body: {pod, source: source.token, mapping: included, options}}));
        setStep(2);
      });
    }
    function execute(allowLive) {
      run('Import running…', async () => {
        setStep(3);
        let cursor = 0;
        setExecutionFault('');
        try {
          while (true) {
            const state = await api('execute', {body: {token: plan.token, cursor, confirm: true, allow_live: allowLive}});
            setResults(state);
            if (state.done || state.stopped) break;
            if (!Number.isInteger(state.cursor) || state.cursor <= cursor) throw new Error('The server did not advance the import. Inspect the import before retrying.');
            cursor = state.cursor;
          }
        } catch (err) {
          setExecutionFault(err.message || String(err));
        }
      });
    }
    function browse(name) {
      run('Reading field definitions…', async () => {
        const fields = await api('schema', {query: {pod: name}});
        setExplored({pod: name, fields: Object.values(fields.fields || fields.schema || fields)});
      });
    }

    const steps = ['Source', 'Mapping', 'Preflight', 'Execute'];
    const fields = schema?.fields || [];
    const matching = fields.filter(f => f.supported !== false && (['post_name', 'post_id'].includes(f.key) || f.unique === true));
    const names = pods.map(item => [item.name, item.label + ' · ' + item.name]);
    const sourcePanel = h(Fragment, null,
      h('h2', null, 'Select a source'), h('p', null, 'Choose a UTF-8 CSV and the Pod it should update. New records are created as drafts.'),
      h('label', {className: 'rpi-drop'}, h('span', null, 'Source CSV'), h('small', null, '4 MiB · 1,000 rows · 200 columns · 50,000 cells per file'),
        h('input', {type: 'file', accept: '.csv,text/csv', disabled: !!busy, onChange: e => setFile(e.target.files[0] || null)})),
      h('div', {className: 'rpi-formgrid'},
        label('Destination Pod', select('Destination Pod', pod, setPod, [['', 'Choose a Pod'], ...names], !!busy)),
        label('CSV delimiter', select('CSV delimiter', separator, setSeparator, [[',', 'Comma'], [';', 'Semicolon'], ['\t', 'Tab']], !!busy))),
      loaded && !pods.length && note('No supported Pods post types were found. Check that Pods is active and has a meta-backed post type.'),
      !loaded && !busy && button('Reload Pods', loadPods, false, true),
      actions(button('Continue to mapping', prepare, !!busy || !file || !pod)));
    const mappingPanel = source && schema && h(Fragment, null,
      h('div', {className: 'rpi-line'}, h('div', null, h('h2', null, 'Map fields'), h('p', null, source.name + ' → ' + pod)),
        button('Reset suggestions', () => { setMapping(schema.mapping); setNotice('Automatic suggestions restored.'); }, !!busy, true)),
      h(SourcePreview, {source}),
      h('div', {className: 'rpi-formgrid'},
        label('Import strategy', select('Import strategy', mode, setMode, [
          ['upsert', 'Update or create'], ['update', 'Update existing only'], ['create', 'Create new only']], !!busy)),
        label('Match records by', select('Match records by', matchBy, setMatchBy, matching.map(f => [f.key, f.label]), !!busy)),
        label('Relationship delimiter', select('Relationship delimiter', relationshipSeparator, setRelationshipSeparator,
          [['|', 'Pipe (|)'], [',', 'Comma'], [';', 'Semicolon']], !!busy))),
      checkbox('Preserve existing values when CSV cells are blank', preserve, setPreserve, !!busy),
      h(Fields, {fields, mapping, suggestions: schema.mapping, details: schema.details, headers: source.headers, busy: !!busy,
        setField: (key, value) => setMapping(current => ({...current, [key]: value}))}),
      actions(button('Change source', backToSource, !!busy, true), button('Run preflight', validate, !!busy || !mapping[matchBy])));
    const finished = results?.done && !results?.stopped;
    const resultPanel = plan && h(Fragment, null,
      h('h2', null, busy ? 'Import running' : results?.stopped || executionFault ? 'Import interrupted' : finished ? 'Import complete' : 'Awaiting results'),
      h('progress', {value: results?.cursor || 0, max: plan.rows.length || 1, 'aria-label': 'Import progress'}),
      h('p', {role: 'status'}, (results?.cursor || 0) + ' of ' + plan.rows.length + ' records processed'),
      results?.results?.length > 0 && table('Import results', ['Row', 'Record', 'ID', 'Result', 'Message'],
        results.results.map(result => row(result.row, result.row, code(result.slug), result.id || '—', result.status, result.message))),
      executionFault && h('div', {className: 'rpi-alert', role: 'alert'}, executionFault),
      (executionFault || results?.stopped) && note('Open Import history to check the last recorded row before starting another import.'),
      actions(button('Download report', () => downloadReport(results.results), !!busy || !results?.results?.length, true),
        button('Clear session', backToSource, !!busy)));

    return h('div', {className: 'rpi-shell' + (light ? ' rpi-light' : '')},
      h('aside', {className: 'rpi-sidebar'}, h('div', {className: 'rpi-brand'},
        h('img', {src: config.logo, width: 40, height: 40, alt: ''}),
        h('div', null, h('strong', null, 'Redux Pods Importer'), h('small', null, 'Redux Labs'))),
        h('nav', {'aria-label': 'Importer navigation'}, ['Import workspace', 'Pods explorer', 'Import history'].map(name =>
          h('button', {key: name, type: 'button', className: 'rpi-nav', 'aria-current': view === name ? 'page' : undefined,
            disabled: !!busy, onClick: () => { setError(''); setView(name); }}, name))),
        h('div', {className: 'rpi-sidefoot'}, button(light ? 'Dark theme' : 'Light theme', toggleTheme, false, true))),
      h('div', {className: 'rpi-main'}, h('header', {className: 'rpi-top'}, h('h1', null, view), code(config.version)),
        h('div', {role: 'status', className: notice ? 'rpi-toast' : 'rpi-sr'}, notice),
        busy && h('div', {className: 'rpi-loading', role: 'status'}, busy),
        error && h('div', {className: 'rpi-alert', role: 'alert'}, error),
        view === 'Import workspace' && h('ol', {className: 'rpi-steps', 'aria-label': 'Import steps'},
          steps.map((text, index) => h('li', {key: text, 'aria-current': index === step ? 'step' : undefined}, text))),
        h('section', {className: 'rpi-panel', ref: panel, tabIndex: -1, 'aria-busy': !!busy, 'aria-label': view === 'Import workspace' ? steps[step] : view},
          view === 'Import history' ? h(History, {busy: !!busy, run, currentPlan: plan?.token,
            onChanged: (token, state) => { if (token === plan?.token) { setExecutionFault(''); setResults(state); setStep(3); } }}) :
          view === 'Pods explorer' ? h(Explorer, {pods, busy: !!busy, browse, selected: explored?.pod,
            fields: explored?.fields || [], canChoose: !source, usePod: name => { setPod(name); setView('Import workspace'); }}) :
            [sourcePanel, mappingPanel, plan && h(Preflight, {key: plan.token, plan, busy: !!busy, onEdit: backToMapping, onExecute: execute}), resultPanel][step])));
  }

  const root = document.getElementById('rpi-app');
  if (wp.element.createRoot) wp.element.createRoot(root).render(h(App));
  else wp.element.render(h(App), root);
})();
