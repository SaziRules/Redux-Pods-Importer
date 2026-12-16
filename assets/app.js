/* The plugin uses the React runtime bundled with WordPress. */
(function () {
  'use strict';

  const {createElement: h, Fragment, useState, useEffect, useRef} = wp.element;
  const config = window.RPI_CONFIG;

  async function api(route, {query = {}, body, receive} = {}) {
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
      else if (body instanceof Blob) {
        options.body = body;
        options.headers['Content-Type'] = 'application/octet-stream';
      }
      else {
        options.body = JSON.stringify(body);
        options.headers['Content-Type'] = 'application/json';
      }
    }
    const response = await fetch(url, options);
    if (response.ok && receive) {
      if (!response.headers.get('Content-Type')?.includes('application/x-ndjson')) throw new Error('WordPress did not return a validation stream.');
      const reader = response.body?.getReader();
      if (!reader) throw new Error('The browser could not read the validation stream.');
      const decoder = new TextDecoder('utf-8',{fatal:true});
      let pending = '';
      try {
        for (;;) {
          const {value,done} = await reader.read();
          pending += decoder.decode(value,{stream:!done});
          let start = 0;
          for (let end=pending.indexOf('\n'); end>=0; end=pending.indexOf('\n',start)) {
            receive(JSON.parse(pending.slice(start,end)));
            start=end+1;
          }
          pending=pending.slice(start);
          if (done) break;
        }
        if (pending.length) throw new Error('The validation stream ended inside a record.');
      } catch (problem) {
        await reader.cancel().catch(()=>{});
        throw problem;
      } finally {reader.releaseLock();}
      return;
    }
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

  function spreadsheetCell(value) {
    let text = String(value ?? '');
    if (/^\s*[=+@\-]|^[\t\r\n]/u.test(text)) text = "'" + text;
    return '"' + text.replace(/"/g, '""') + '"';
  }

  async function saveChunks(filename,mime,parts,maxBytes=32*1024*1024) {
    let sink,bytes=0;
    const chunks=[];
    try {
      if (typeof window.showSaveFilePicker==='function') {
        const file=await window.showSaveFilePicker({suggestedName:filename});
        sink=await file.createWritable();
      }
      for await (const part of parts) {
        const blob=new Blob([part],{type:mime==='application/zip' ? mime : mime+';charset=utf-8'});
        if (sink) await sink.write(blob);
        else {
          bytes+=blob.size;
          if (bytes>maxBytes) throw new Error('Browser download limit reached. Use a browser with direct file saving.');
          chunks.push(blob);
        }
      }
      if (sink) await sink.close();
      else {
        const url=URL.createObjectURL(new Blob(chunks,{type:mime==='application/zip' ? mime : mime+';charset=utf-8'}));
        const link=document.createElement('a');
        link.href=url; link.download=filename; link.click();
        window.setTimeout(()=>URL.revokeObjectURL(url),1000);
      }
    } catch (error) {
      if (sink) await sink.abort().catch(()=>{});
      throw error;
    }
  }

  function downloadReport(rows) {
    const columns = ['row', 'slug', 'id', 'status', 'message'];
    const csv = [columns.join(','), ...rows.map(row => columns.map(key => spreadsheetCell(row[key])).join(','))].join('\r\n');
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

  const historyPaths = {
    preview: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
    edit: 'M15.5 4.5l4 4 M4 20l4.5-1 12-12a2.8 2.8 0 0 0-4-4l-12 12L4 20z',
    delete: 'M4 7h16 M9 7V4h6v3 M6 7l1 13h10l1-13 M10 10.5v6 M14 10.5v6',
    download: 'M12 3v12 M7 10l5 5 5-5 M4 16v4h16v-4'
  };

  function historyIcon(name, glyph, props, tooltip = name) {
    const tag = props.href ? 'a' : 'button';
    return h(tag, {
      ...props, type: tag === 'button' ? 'button' : undefined,
      className: 'rpi-btn rpi-secondary rpi-history-icon', 'data-icon': glyph,
      'aria-label': name, 'data-tooltip': tooltip,
      onKeyDown: e => { if (e.key === 'Escape') e.currentTarget.dataset.tooltipHidden = 'true'; },
      onFocus: e => {
        e.currentTarget.dataset.tooltipFocused = 'true';
        delete e.currentTarget.dataset.tooltipHidden;
      },
      onBlur: e => { delete e.currentTarget.dataset.tooltipFocused; },
      onPointerEnter: e => { delete e.currentTarget.dataset.tooltipHidden; }
    }, h('svg', {viewBox:'0 0 24 24', width:20, height:20, fill:'none', stroke:'currentColor',
      strokeWidth:1.75, strokeLinecap:'round', strokeLinejoin:'round', 'aria-hidden':true, focusable:'false'},
      h('path', {d:historyPaths[glyph]})));
  }

  function History({busy, run}) {
    const [jobs, setJobs] = useState(null);
    const [detail, setDetail] = useState(null);
    const [selectedRow, setSelectedRow] = useState(null);
    const [deleting,setDeleting] = useState(false);
    const [batch,setBatch] = useState(null);
    const [whole,setWhole] = useState(null);
    const [trashDrafts,setTrashDrafts] = useState(false);
    const [chosen,setChosen] = useState([]);
    const [partial,setPartial] = useState(null);
    const [allowLive, setAllowLive] = useState(false);
    const [confirmed, setConfirmed] = useState(false);

    function resetSelection() {
      setSelectedRow(null);
      setPartial(null);
      setBatch(null);
      setChosen([]);
      setWhole(null);
      setTrashDrafts(false);
      setDeleting(false);
      setConfirmed(false);
      setAllowLive(false);
    }
    async function refresh(token,offset=0) {
      const list = await api('history');
      const job = token ? await api('history', {query: {token,offset,limit:50}}) : null;
      setJobs(list.jobs);
      setDetail(job);
      resetSelection();
    }
    useEffect(() => { run('Loading import history…', () => refresh()); }, []);
    function inspect(token) {
      run('Reading import…', () => refresh(token));
    }
    function page(offset) {
      run('Reading import receipts…',()=>refresh(detail.token,offset));
    }
    function exportHistory({token,cursor}) {
      const columns=['row','slug','id','status','message'];
      async function* parts() {
        yield columns.join(',')+'\r\n';
        for (let offset=0;offset<cursor;) {
          const limit=Math.min(100,cursor-offset);
          const data=await api('history',{query:{token,offset,limit}});
          if (data.result_offset!==offset || data.results.length!==limit) throw new Error('Incomplete report page. Refresh history and retry.');
          yield data.results.map(r=>columns.map(key=>spreadsheetCell(r[key])).join(',')).join('\r\n')+'\r\n';
          offset+=limit;
        }
      }
      run('Downloading report…',()=>saveChunks('redux-import-report.csv','text/csv',parts()));
    }
    function downloadPackage(job) {
      async function* bytes() {
        const response=await fetch(config.packageUrl,{method:'POST',credentials:'same-origin',
          body:new URLSearchParams({action:'rpi_download_package',nonce:config.packageNonce,token:job.token})});
        if (!response.ok || !response.headers.get('content-type')?.includes('application/zip')) {
          const problem=await response.json().catch(()=>({}));
          throw new Error(problem.message || 'WordPress could not create the Pods package.');
        }
        const reader=response.body.getReader();
        try {
          for (;;) {const part=await reader.read();if (part.done) break;yield part.value;}
        } finally {await reader.cancel().catch(()=>{});reader.releaseLock();}
      }
      run('Downloading Pods package…',()=>saveChunks(job.pod+'.pods.zip','application/zip',bytes(),72*1024*1024));
    }
    function inspectRow(number) {
      run('Reading recovery snapshot…', async () => {
        resetSelection();
        const job = await api('history', {query: {token: detail.token, row: number}});
        setSelectedRow({...job, selected_row: number});
      });
    }
    function rollback(number, verifyRestored = false, retryTrash = false) {
      run(verifyRestored ? 'Verifying restored fields…' : 'Restoring row…', async () => {
        await api('rollback', {body: {token: detail.token, row: number, confirm: true, allow_live: allowLive, verify_restored: verifyRestored, trash_draft: createdRow, retry_trash: retryTrash}});
        await refresh(detail.token);
      });
    }
    function reviewPartial() {
      run('Comparing interrupted fields…', async () => {
        setConfirmed(false);
        setAllowLive(false);
        setPartial(await api('partial-review', {body:{token:detail.token, row:number}}));
      });
    }
    function restorePartial() {
      run('Restoring interrupted row…', async () => {
        try {
          await api('partial-restore', {body:{token:detail.token, row:number, confirm:true, allow_live:allowLive,
            approval:partial.approval, expires:partial.expires}});
          await refresh(detail.token);
        } finally {
          setPartial(null);
          setConfirmed(false);
          setAllowLive(false);
        }
      });
    }
    function reviewRollback() {
      run('Reviewing rollback…',async()=>{
        const result=await api('rollback-review',{body:{token:detail.token,offset:detail.result_offset || 0,limit:50}});
        resetSelection();
        setBatch(result);
        setChosen(result.rows.filter(row=>row.approval && row.status!=='created').map(row=>row.row));
      });
    }
    function reviewWholeImport() {
      run('Reviewing all import receipts…', async () => {
        resetSelection();
        const pages = [];
        const counts = {U:0,L:0,D:0,I:0,S:0};
        let offset = 0;
        while (offset < detail.cursor) {
          const review = await api('rollback-run',{body:{token:detail.token,action:'review',offset}});
          if (review.total !== detail.cursor || review.page.offset !== offset || review.next <= offset ||
              review.next !== offset+review.page.kinds.length) throw new Error('The review changed. Refresh this import.');
          pages.push(review.page);
          for (const kind of review.page.kinds) counts[kind]++;
          offset = review.next;
        }
        setWhole({pages,counts});
      });
    }
    function controlWholeImport(action) {
      run(action === 'start' ? 'Queuing rollback…' : 'Stopping rollback…', async () => {
        await api('rollback-run',{body:{token:detail.token,action,confirm:true,
          ...(action === 'start' ? {pages:whole.pages,allow_live:allowLive,trash_drafts:trashDrafts} : {id:detail.rollback_run.id})}});
        await refresh(detail.token,detail.result_offset || 0);
      });
    }
    function restoreChosen() {
      run('Restoring selected rows…',async()=>{
        let restored=0;
        try {
          for (const row of batch.rows) {
            if (!chosen.includes(row.row)) continue;
            const result=await api('rollback',{body:{token:detail.token,row:row.row,confirm:true,allow_live:allowLive,
              expires:batch.expires,approval:row.approval,trash_draft:row.status==='created'}});
            if (!result.rolled_back || result.row!==row.row) throw new Error('The server did not confirm this row.');
            restored++;
          }
        } catch (problem) {
          throw new Error(restored+' confirmed before the batch stopped. '+problem.message+' Inspect history before retrying.');
        } finally {
          await refresh(detail.token,detail.result_offset || 0);
        }
      });
    }
    function resume() {
      run('Resuming import…', async () => {
        let cursor = detail.cursor;
        while (true) {
          const state = await api('execute', {body: {token: detail.token, cursor, latest_only:true, confirm: true, allow_live: allowLive}});
          setDetail(current => ({...current, cursor: state.cursor, results: state.results}));
          if (state.done || state.stopped) break;
          if (!Number.isInteger(state.cursor) || state.cursor <= cursor) throw new Error('WordPress did not advance the import. Refresh its history before retrying.');
          cursor = state.cursor;
        }
        await refresh(detail.token);
      });
    }
    function editLink(job) {
      if (job.status==='forgetting') return historyIcon('Edit import', 'edit', {disabled:true}, 'Edit');
      const url=new URL(config.urls.import,window.location.href);
      url.searchParams.set('edit_import',job.token);
      return historyIcon('Edit import', 'edit', {href:url.href}, 'Edit');
    }
    function mobileLabel(text) {
      return h('span', {className:'rpi-mobile-label', 'aria-hidden':true}, text+' ');
    }
    function historyActions(job, showInspect) {
      return h('div', {className:'rpi-history-actions', role:'group', 'aria-label':'Actions for '+(job.name || job.pod)},
        showInspect && historyIcon('Preview import', 'preview', {onClick:()=>inspect(job.token), disabled:busy}, 'Preview'),
        editLink(job),
        showInspect && historyIcon('Download Pods package', 'download', {
          onClick:()=>downloadPackage(job), disabled:busy || !job.cursor || !['completed','stopped'].includes(job.status)
        }, 'Download'),
        historyIcon('Delete import', 'delete', {onClick:()=>confirmDeletion(job.token), disabled:busy}, 'Delete'));
    }
    function confirmDeletion(token) {
      if (detail?.token === token) {
        setConfirmed(false);
        setDeleting(true);
        return;
      }
      run('Reading import…',async()=>{
        await refresh(token);
        setDeleting(true);
      });
    }
    function forget() {
      run('Removing history…', async () => {
        let result;
        do {
          result = await api('forget', {body: {token: detail.token, confirm: true, stop_running:detail.status==='running'}});
        } while (result.forgotten === false);
        await refresh();
      });
    }
    const rollbackRun = detail?.rollback_run;
    const rollingBack = rollbackRun?.state === 'queued';
    const wholeSelected = whole ? whole.counts.U+(allowLive ? whole.counts.L : 0)+(trashDrafts ? whole.counts.D : 0) : 0;
    const terminal = ['completed', 'stopped'].includes(detail?.status);
    const mayResume = !detail?.background && detail?.status === 'running' && detail.cursor < detail.total && !detail.pending;
    const snapshot = selectedRow?.snapshot;
    const number = selectedRow?.selected_row;
    const record = detail?.results?.find(item => item.row === number);
    const failedUpdate = terminal && record?.status === 'error' && record.may_review_recovery;
    const pending = detail?.pending;
    const mayReviewFields = failedUpdate || (pending && pending.row === number && ['import','rollback','failed_update'].includes(pending.operation));
    const createdRow = record?.status === 'created' || !!detail?.pending?.trash_draft;
    const selectedDraft = batch?.rows.some(row=>row.status==='created' && chosen.includes(row.row));
    const needsLive = !!detail?.live;
    const bulkLive = batch?.rows.some(row=>row.live && chosen.includes(row.row));
    const recovering = detail?.queue_state==='recovery';
    const mayStop = detail?.status==='running' || (detail?.background && detail?.status==='interrupted' &&
      detail.pending?.operation==='import' && detail.cursor+1<detail.total && ['queued','paused','recovery'].includes(detail.queue_state));
    const queueAction = {foreground:['start','Start background job'],queued:['pause','Pause background job'],scheduled:['pause','Pause scheduled job'],paused:['resume','Resume background job'],recovery:['continue','Continue remaining rows']}[detail?.queue_state];
    const approveLive = needsLive && checkbox('Allow changes to published, private or scheduled records.', allowLive, setAllowLive, busy);
    return h(Fragment, null,
      h('div', {className: 'rpi-line'}, h('h2', null, detail ? 'Import details' : 'Saved imports'),
        button('Refresh history', () => inspect(detail?.token), busy, true)),
      !jobs?.length && !busy && note(jobs ? 'Your import history is empty.' : 'History could not be loaded.'),
      !detail && jobs?.length > 0 && table('Import history', ['Import', 'Started', 'Progress', 'Status', 'Actions'], jobs.map(job =>
        row(job.token, h(Fragment,null,job.name && h('strong',null,job.name),code(job.pod)),
          h(Fragment,null,mobileLabel('Started'),h(StartedAt, {seconds:job.started})),
          h(Fragment,null,mobileLabel('Progress'),job.cursor + ' / ' + job.total),
          h(ImportStatus, {value:job.status}), historyActions(job, true)))),
      detail && h(Fragment, null, detail.name && h('h3',null,detail.name), h('p', null, detail.pod + ' · ' + detail.status + ' · ' + detail.cursor + ' / ' + detail.total + ' records'),
        h('details',{className:'rpi-details'},h('summary',null,detail.feed ? 'Import ID and source' : 'Import ID'),code(detail.token),
          detail.feed && h('p',null,'Source connection ',code(detail.feed.connection)),
          detail.feed && h('p',null,'Source SHA-256 ',code(detail.feed.sha256)),
          detail.revision_of && h('p',null,'Original import ',jobs?.some(job=>job.token===detail.revision_of)
            ? historyIcon('Inspect original import', 'preview', {onClick:()=>inspect(detail.revision_of), disabled:busy}) : code(detail.revision_of))),
        (detail.pending || detail.status === 'interrupted') && note('A row may have been partially written. Check its record and snapshot before taking further action.'),
        detail.pending && h('p', null, 'Pending row ', detail.pending.row, ' ', code(detail.pending.slug)),
        detail.pending?.row && historyIcon('Inspect pending row', 'preview', {onClick:()=>inspectRow(detail.pending.row), disabled:busy}),
        detail.results?.length > 0 && table('History records', ['Row', 'Record', 'Result', 'Review'], detail.results.map(item =>
          row(item.row, item.row, code(item.slug), h(Fragment, null, item.rolled_back ? (item.status==='created' ? 'Moved to Trash' : 'Restored') : item.status, h('small', null, item.message)),
            item.status === 'skipped' ? '—' : historyIcon('Inspect row ' + item.row, 'preview', {onClick:()=>inspectRow(item.row), disabled:busy})))),
        !selectedRow && detail.status !== 'forgetting' && detail.cursor>50 && actions(
          button('Previous receipts',()=>page(detail.result_offset-50),busy || !detail.result_offset,true),
          h('span',null,(detail.result_offset+1)+'–'+(detail.result_offset+detail.results.length)+' of '+detail.cursor),
          button('Next receipts',()=>page(detail.result_offset+50),busy || detail.result_offset+50>=detail.cursor,true)),
        rollbackRun && !selectedRow && h('section',{className:'rpi-section','aria-label':'Background rollback'},
          h('h3',null,'Background rollback'),
          h('p',{role:'status'},rollbackRun.restored+' of '+rollbackRun.selected+' selected rows restored · '+rollbackRun.state),
          rollbackRun.inspection>0 && note(rollbackRun.inspection+' receipts required individual inspection at review.'),
          rollbackRun.message && note((rollbackRun.stopped_row ? 'Row '+rollbackRun.stopped_row+' · ' : '')+rollbackRun.message),
          rollingBack && actions(button('Stop background rollback',()=>controlWholeImport('stop'),busy,true))),
        terminal && detail.cursor>0 && !rollingBack && !selectedRow && !deleting && !batch && !whole &&
          button('Review entire import for rollback',reviewWholeImport,busy,true),
        whole && h('section',{className:'rpi-section','aria-label':'Entire import rollback'},
          h('h3',null,'Rollback for the entire import'),
          h('p',null,whole.counts.U+' draft or pending updates · '+whole.counts.L+' live updates · '+whole.counts.D+' created drafts'),
          note(whole.counts.I+' require individual inspection. '+whole.counts.S+' have no remaining change.'),
          whole.counts.L>0 && checkbox('Include the '+whole.counts.L+' published, private or scheduled updates.',allowLive,value=>{setAllowLive(value); setConfirmed(false);},busy),
          whole.counts.D>0 && checkbox('Move the '+whole.counts.D+' eligible imported draft'+(whole.counts.D===1?'':'s')+' to WordPress Trash.',trashDrafts,value=>{setTrashDrafts(value); setConfirmed(false);},busy),
          wholeSelected>0 && checkbox('Restore '+wholeSelected+' selected row'+(wholeSelected===1?'':'s')+' in reverse source order. Stop if a record changes.',confirmed,setConfirmed,busy),
          actions(button('Start background rollback',()=>controlWholeImport('start'),busy || !confirmed || !wholeSelected),
            button('Cancel review',resetSelection,busy,true))),
        terminal && !rollingBack && !whole && !selectedRow && !deleting && !batch && detail.results?.some(row=>row.can_rollback && !row.rolled_back) &&
          button('Review rollback for this page',reviewRollback,busy,true),
        batch && h('section',{className:'rpi-section','aria-label':'Review rollback'},
          h('h3',null,'Review rollback'),
          table('Rollback review',['Row','Record','Recovery'],batch.rows.map(item=>row(item.row,item.row,code(item.slug),
            item.approval ? checkbox(item.status==='created' ? 'Move imported draft on row '+item.row+' to Trash' : 'Restore '+item.fields+' mapped field'+(item.fields===1?'':'s')+' on row '+item.row+
              (item.live?' (live record)':''),chosen.includes(item.row),checked=>{
                setChosen(current=>checked ? [...current,item.row] : current.filter(n=>n!==item.row));
                setConfirmed(false);setAllowLive(false);
              },busy) : item.message))),
          chosen.length>0 && checkbox(selectedDraft ? 'Apply the selected changes, including moving the selected drafts to WordPress Trash.' : 'Restore the selected rows to their recorded values.',confirmed,setConfirmed,busy),
          bulkLive && checkbox('Allow changes to published, private or scheduled records.',allowLive,setAllowLive,busy),
          actions(button('Restore selected rows',restoreChosen,busy || !chosen.length || !confirmed || (bulkLive && !allowLive)),
            button('Cancel rollback review',resetSelection,busy,true))),
        selectedRow && h('section', {className: 'rpi-section'}, h('h3', null, 'Recovery for row ' + number),
          snapshot ? table('Recovery snapshot', ['Field', 'Before import', 'Intended', 'After import'],
            [...new Set([...Object.keys(snapshot.before || {}), ...Object.keys(snapshot.intended || {}), ...Object.keys(snapshot.after || {})])].map(key =>
              row(key, code(key), format(snapshot.before?.[key]), format(snapshot.intended?.[key]), format(snapshot.after?.[key]))))
            : note('There is no saved field snapshot for this row.'),
          !partial && !detail.pending?.partial_restore_started && detail.pending?.operation === 'import' && detail.pending.row === number && (snapshot?.id>0 || snapshot?.can_verify_creation) && snapshot.expected_after && h(Fragment,null,
            snapshot.can_verify_creation && h('p',null,'WordPress draft ID ',code(snapshot.record_id)),
            checkbox(snapshot.can_verify_creation ? 'Verify this created draft against every reviewed field.' : 'Verify this existing update against every reviewed field.',confirmed,setConfirmed,busy), !snapshot.can_verify_creation && approveLive,
            button(snapshot.can_verify_creation ? 'Verify created draft' : 'Verify updated row',()=>run('Verifying imported fields…',async()=>{
              await api('reconcile',{body:{token:detail.token,row:number,confirm:true,allow_live:allowLive}});
              await refresh(detail.token);
            }),busy || !confirmed || (!snapshot.can_verify_creation && needsLive && !allowLive))),
          !partial && !detail.pending?.partial_restore_started && detail.pending?.operation === 'rollback' && detail.pending.row === number && h(Fragment, null,
            checkbox(createdRow ? 'Check this draft against the saved import.' : 'Compare the saved record with its before-import values.', confirmed, setConfirmed, busy), !createdRow && approveLive,
            createdRow && button('Retry moving unchanged draft to Trash', () => rollback(number, false, true), busy || !confirmed),
            button(createdRow ? 'Verify draft in Trash' : 'Verify restored row', () => rollback(number, true), busy || !confirmed || (!createdRow && needsLive && !allowLive))),
          snapshot?.id > 0 && mayReviewFields &&
            (partial ? h(Fragment,null,
              table('Interrupted field comparison',['Field','Current value','Recovery'],Object.entries(partial.fields).map(([key,state])=>
                row(key, code(key), format(partial.current[key]), {original:'At original value',restore:'At reviewed import value',conflict:'Conflicting change',manual:'Requires individual inspection'}[state]))),
              partial.approval ? h(Fragment,null,
                checkbox(({import:'Restore this row and stop the remaining import.',failed_update:'Restore the mapped fields from this failed update.'})[partial.operation] || 'Finish restoring this row.',confirmed,setConfirmed,busy),
                partial.live && checkbox('Allow changes to this live record.',allowLive,setAllowLive,busy),
                button('Confirm field recovery',restorePartial,busy || !confirmed || (partial.live && !allowLive)))
                : note('This row requires individual inspection before it can be restored.'),
              actions(button('Refresh field comparison',reviewPartial,busy,true),
                button('Close field comparison',()=>{setPartial(null); setConfirmed(false); setAllowLive(false);},busy,true)))
            : button(failedUpdate ? 'Review failed update' : 'Review interrupted fields',reviewPartial,busy,true)),
          terminal && !rollingBack && record?.can_rollback && !record.rolled_back && h(Fragment, null,
            checkbox(createdRow ? 'Move this imported draft to WordPress Trash.' : 'Restore this row to its recorded values.', confirmed, setConfirmed, busy), !createdRow && approveLive,
            button(createdRow ? 'Move draft to Trash' : 'Restore row', () => rollback(number), busy || !confirmed || (!createdRow && needsLive && !allowLive)))),
        detail.background && detail.status === 'running' && !selectedRow && h(Fragment, null,
          h('p', null, recovering ? 'Background job paused after verification.' : 'Background job · ' + detail.queue_state),
          !!detail.scheduled_for && h('p',null,'Earliest start · '+new Date(detail.scheduled_for*1000).toLocaleString()),
          detail.queue_error && note(detail.queue_error),
          recovering && checkbox(detail.total-detail.cursor===1 ? 'Continue the remaining approved row.' : 'Continue the '+(detail.total-detail.cursor)+' remaining approved rows.',confirmed,setConfirmed,busy),
          queueAction?.[0] !== 'pause' && approveLive,
          queueAction && button(queueAction[1],
            () => run('Updating background job…', async () => {
              await api('queue', {body:{token:detail.token, action:queueAction[0], confirm:true, allow_live:allowLive,...(recovering ? {cursor:detail.cursor} : {})}});
              await refresh(detail.token);
            }), busy || (recovering && !confirmed) || (queueAction?.[0] !== 'pause' && needsLive && !allowLive))),
        mayResume && !selectedRow && h(Fragment, null, checkbox('Continue this approved import from its saved position.', confirmed, setConfirmed, busy),
          approveLive, button('Continue import', resume, busy || !confirmed || (needsLive && !allowLive))),
        !selectedRow && !deleting && !batch && historyActions(detail, false),
        deleting && h('section',{className:'rpi-section','aria-label':'Confirm import deletion'},
          h('h3',null,'Delete this import?'),
          h('p',null,(detail.status==='running'?'Remaining work will stop. ':'')+
            'Deleting removes the job, its receipts and all recovery snapshots. WordPress records stay on the site.'),
          checkbox('Permanently delete this import and its recovery information.',confirmed,setConfirmed,busy),
          actions(button('Confirm delete',forget,busy || !confirmed),button('Cancel deletion',()=>{setConfirmed(false);setDeleting(false);},busy,true))),
        mayStop && !selectedRow && h('details', {className: 'rpi-details'}, h('summary', null, 'Stop remaining rows'),
          button('Stop import and keep history', () => run('Stopping import…', async () => {
            await api('discard', {body: {token: detail.token}}); await refresh(detail.token);
          }), busy, true)),
        actions(detail.results?.length > 0 && button('Download report', ()=>exportHistory(detail), busy, true),
          button('Back to history', () => inspect(null), busy, true))));
  }


  const titles = {dashboard:'Dashboard', import:'Import / Update', explorer:'Pods Explorer', history:'Import History', settings:'Settings', status:'System Status'};
  const icon = name => h('span', {className:'rpi-glyph rpi-glyph-' + name, 'aria-hidden':true}, h('i'), h('i'), h('i'));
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

  function PageHeading({title, description, children, compact = false, illustration = false}) {
    return h('header', {className:'rpi-hero', 'data-compact':compact, 'data-illustrated':illustration},
      h('div', {className:'rpi-hero-copy'}, h('h1', null, title), description && h('p', null, description),
        children && h('div', {className:'rpi-hero-action'}, children)));
  }

  function ImportStatus({value}) {
    const tone = {completed: 'success', running: 'active', interrupted: 'warning', stopped: 'warning'}[value] || 'neutral';
    return h('span', {className: 'rpi-status', 'data-tone': tone}, String(value || 'Unknown'));
  }

  function StartedAt({seconds}) {
    const date = new Date(seconds * 1000);
    if (seconds == null || !Number.isFinite(date.getTime())) return '—';
    return h('time', {className: 'rpi-time', dateTime: date.toISOString()},
      date.toLocaleDateString(undefined, {month:'short', day:'numeric', year:'numeric'}),
      h('small', null, date.toLocaleTimeString(undefined, {hour:'2-digit', minute:'2-digit'})));
  }

  function ModeControl({advanced, save, busy}) {
    return h('fieldset', {className:'rpi-mode',disabled:busy},
      h('legend', null, 'Interface mode'),
      h('div', null, ...[[false,'Easy mode'],[true,'Advanced mode']].map(([value, text]) =>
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
      ['Detected Pods', pods.data?.length, 'explorer'],
      ['Supported custom fields', schemas.data, 'explorer'],
      ['Saved imports', history.data?.jobs.length, 'history'],
    ];
    return h(Fragment, null,
      h(PageHeading, {title:'Workspace overview', illustration:true, description:'Manage imports and explore the structure of your content.'},
        h(ModeControl, {advanced: preferences.advanced, save, busy})),
      !config.system.pods && h('p', {className:'rpi-warning', role:'status'}, 'Pods is inactive. Activate Pods to discover destinations.'),
      problem(pods), problem(schemas), problem(history),
        h('section', {className:'rpi-index'},
          h('h2', null, 'At a glance'),
          h('dl', {className:'rpi-metrics'}, stats.map(([name, value, destination]) =>
            h('div', {key:name},
              h('dt', null, link(name, config.urls[destination])),
              h('dd', null, value == null ? '—' : count(value))))),
          (pods.loading || history.loading || schemas.loading) && busyText('Reading workspace data…')),
      h('section', {className:'rpi-recent'},
          h('div', {className:'rpi-line'}, h('h2', null, 'Recent imports'),
            link('View history', config.urls.history, 'rpi-text-link')),
          history.loading ? busyText('Loading imports…') : history.error ? hint('Import history is unavailable.') :
            history.data.jobs.length ? table('Recent imports', ['Destination','Started','Processed','Status'],
              history.data.jobs.slice(0,5).map(job => row(job.token, code(job.pod), h(StartedAt, {seconds:job.started}),
                count(job.cursor) + ' / ' + count(job.total), h(ImportStatus, {value:job.status})))) :
              h('div', {className:'rpi-empty'}, h('h3', null, 'No imports yet'),
                hint('Your first import will appear here once execution begins.'))));
  }

  function ContentExport({target, fields}) {
    const history = useRead(() => api('history'), [target]);
    const supported = fields.filter(f => f.supported !== false);
    const [columns, setColumns] = useState(() => supported.filter(f => ['post_name','post_title'].includes(f.key)).map(f => ({key:f.key,label:f.key})));
    const [add, setAdd] = useState('');
    const [filter,setFilter] = useState({});
    const [format,setFormat] = useState('csv');
    const [busy,setBusy] = useState(false);
    const [message,setMessage] = useState('');
    const [presets,setPresets] = useState([]);
    const [presetId,setPresetId] = useState('');
    const [presetName,setPresetName] = useState('');
    const [confirmDelete,setConfirmDelete] = useState(false);
    const selectedPreset = presets.find(item=>item.id===presetId);
    const mounted = useRef(true);
    useEffect(() => { mounted.current = true; return () => { mounted.current = false; }; }, []);
    const available = supported.filter(f => !columns.some(c => c.key === f.key));
    function move(index,offset) {
      const changed = [...columns];
      changed.splice(index+offset,0,changed.splice(index,1)[0]);
      setColumns(changed);
    }
    function selectPreset(id) {
      setPresetId(id);
      setPresetName(presets.find(item=>item.id===id)?.name || '');
      setConfirmDelete(false);
    }
    async function presetAction(action) {
      if (busy) return;
      setBusy(true);
      setMessage('');
      try {
        const body={action,pod:target};
        if (action!=='list') Object.assign(body,{id:presetId,revision:selectedPreset?.revision});
        if (action==='save') Object.assign(body,{name:presetName,columns,filter,format});
        if (action==='delete') body.confirm=confirmDelete;
        const result=await api('export-presets',{body});
        if (!mounted.current) return;
        if (action==='load') {
          setColumns(result.columns);
          setFilter(result.filter);
          setFormat(result.format);
          setAdd('');
          setMessage('Export preset applied.');
        } else {
          setPresets(result.presets);
          const id=action==='save' ? result.id : action==='list' ? presetId : '';
          const selected=result.presets.find(item=>item.id===id);
          setPresetId(selected?.id || '');
          if (action!=='list' || (id && !selected)) setPresetName(selected?.name || '');
          if (action!=='list') setMessage(action==='save' ? 'Export preset saved.' : 'Export preset removed.');
        }
        setConfirmDelete(false);
      } catch (error) {
        if (mounted.current) setMessage(error.message);
      } finally { if (mounted.current) setBusy(false); }
    }
    async function download() {
      if (busy) return;
      setBusy(true);
      setMessage('Preparing export…');
      const mime = {csv:'text/csv',tsv:'text/tab-separated-values',ndjson:'application/x-ndjson',json:'application/json',xml:'application/xml'}[format];
      const filename = target + '.' + format;
      let cursor='',total=0;
      async function* parts() {
        do {
          const page = await api('export', {body:{pod:target,columns,filter,cursor,download_format:format}});
          if (!mounted.current) throw new Error('Export closed.');
          if (typeof page.chunk!=='string' || !Number.isInteger(page.count) || page.count<0) throw new Error('Incomplete export page.');
          if (page.chunk) yield page.chunk;
          total += page.count;
          cursor = page.cursor;
          setMessage('Exported '+total+' records…');
        } while (cursor);
      }
      try {
        await saveChunks(filename,mime,parts());
        setMessage('Exported '+total+' records.');
      } catch (error) {
        if (mounted.current) setMessage(error.name === 'AbortError' ? 'Export cancelled.' : error.message);
      } finally { if (mounted.current) setBusy(false); }
    }
    const updateFilter = (key,value) => setFilter(old => ({...old,[key]:value}));
    return h('details',null,h('summary',null,'Export records'),
      h('fieldset',{disabled:busy},
        h('details',{onToggle:e=>{if (e.currentTarget.open) presetAction('list');}},
          h('summary',null,'Saved export presets'),
          label('Export preset',select('Export preset',presetId,selectPreset,[['','New export preset'],...presets.map(p=>[p.id,p.name])])),
          label('Export preset name',h('input',{'aria-label':'Export preset name',value:presetName,maxLength:120,onChange:e=>setPresetName(e.target.value)})),
          actions(button('Save export preset',()=>presetAction('save'),!presetName.trim() || !columns.length),
            button('Apply export preset',()=>presetAction('load'),!selectedPreset,true),
            button('Refresh export presets',()=>presetAction('list'),false,true)),
          selectedPreset && checkbox('Confirm removal of this export preset.',confirmDelete,setConfirmDelete,busy),
          selectedPreset && button('Remove export preset',()=>presetAction('delete'),!confirmDelete,true)),
        columns.length > 0 && table('Export columns',['Field','Column label','Order'],columns.map((c,i) =>
          row(c.key,code(c.key),h('input',{'aria-label':'Label for '+c.key,value:c.label,maxLength:200,
            onChange:e=>setColumns(columns.map((item,j)=>j===i?{...item,label:e.target.value}:item))}),
            actions(button('Up',()=>move(i,-1),i===0,true),button('Down',()=>move(i,1),i===columns.length-1,true),
              button('Remove',()=>setColumns(columns.filter(item=>item.key!==c.key)),false,true))))),
        label('Additional field',select('Additional field',add,setAdd,[['','Choose a field'],...available.map(f=>[f.key,f.label+' · '+f.key])])),
        button('Add column',()=>{setColumns([...columns,{key:add,label:add}]);setAdd('');},!add,true),
        label('Import run',select('Import run',filter.import || '',value=>updateFilter('import',value),
          [['','All records'],...(history.data?.jobs || []).filter(job=>job.pod===target && ['completed','stopped'].includes(job.status))
            .map(job=>[job.token,(job.name || job.pod)+' · '+new Date(job.started*1000).toLocaleString()+' · '+job.token.slice(-6)])])),
        history.error && note('Import history is unavailable. Refresh to select a run.'),
        label('Post status',select('Post status',filter.status || '',v=>updateFilter('status',v),
          [['','All eligible statuses'],...['draft','pending','publish','private','future'].map(v=>[v,v])])),
        [['search','Title contains','search'],['author','Author ID','number'],['after','From date','date'],['before','Through date','date']].map(([key,title,type])=>
          h('label',{key,className:'rpi-label'},h('span',null,title),h('input',{type,value:filter[key] || '',onChange:e=>updateFilter(key,e.target.value)}))),
        label('File format',select('File format',format,setFormat,[['csv','CSV'],['tsv','TSV'],['ndjson','JSON Lines'],['json','JSON'],['xml','XML']])),
        button('Download records',download,!columns.length || columns.some(c=>!c.label.trim()))),
      message && h('p',{role:'status'},message));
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
      h(ContentExport, {key:target,target, fields}),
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
    const selected = pods.data?.find(pod => pod.name === target);
    return h(Fragment, null,
      h(PageHeading, {title:'Pods Explorer', description:'Browse field groups, requirements and relationship targets.'}),
      h('div', {className:'rpi-explorer'},
        h('section', {className:'rpi-catalog'},
          h('h2', null, 'Pod directory'), problem(pods),
          pods.loading ? busyText('Loading Pods…') : pods.data?.length
            ? label('Destination Pod', select('Destination Pod', target, setTarget,
                [['', 'Select a Pod'], ...pods.data.map(pod => [pod.name, pod.label + ' · ' + pod.name])]))
            : !pods.error && hint('No supported Pods are available to your account.'),
          selected && h('dl', {className:'rpi-pod-spec'},
            h('div', null, h('dt', null, 'Machine name'), h('dd', null, code(selected.name))),
            selected.storage && h('div', null, h('dt', null, 'Storage'), h('dd', null, code(selected.storage))))),
        target ? panel(h(ExplorerFields, {key:target, target, advanced})) :
          !!pods.data?.length && h('section', {className:'rpi-schema-empty'},
            icon('layers'), h('h2', null, 'Select a Pod to explore its fields'),
            hint('The directory lists the destinations available to your account.'))));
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
    return h(Fragment,null,h(PageHeading, {title:'Settings', description:'Set the defaults for your imports on this site.'}),
      h('div',{className:'rpi-settings'},
        h('nav',{'aria-label':'Settings sections'},...[
          ['general','sliders','General'],['defaults','sheet','Import defaults']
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
    return h(Fragment,null,h(PageHeading, {title:'System Status', description:'Check the services and limits available to this installation.'}),
      h('div', {className:'rpi-system-grid'},
      panel(h('h2',null,'Environment'),table('Environment',['Component','Detected value'],[
        row('plugin','Redux Pods Importer',config.version),row('wordpress','WordPress',sys.wordpress),row('php','PHP',sys.php),
        row('pods','Pods Framework',sys.pods || 'Inactive · required for imports'),row('yoast','Yoast SEO',sys.yoast || 'Inactive · optional'),
        row('rest','Authorized Pods discovery',pods.loading?'Checking…':pods.error?'Check failed':'Connected'),
      ]),problem(pods),button('Run connection check',pods.retry,pods.loading,true)),
      panel(h('h2',null,'CSV limits'),table('CSV limits',['Limit','Effective value'],[
        row('bytes','File size',count(sys.streamUploadBytes ?? sys.maxUploadBytes)+' bytes'),row('rows','Data rows',count(sys.streamRows ?? sys.maxRows)),
        row('cols','Columns',count(sys.maxColumns)),row('cells','Data cells',count(sys.streamCells ?? sys.maxCells)),row('utf','Encoding','UTF-8, with or without BOM'),
      ]))));
  }

  function WorkspaceNavigation({section}) {
    const entries = [['dashboard','screenoptions'], ['explorer','networking'], ['history','backup'],
      ['settings','admin-settings'], ['status','dashboard']];
    const importing = section === 'import';
    return h('aside', {className:'rpi-sidebar', 'aria-label':'Redux Pods Importer'},
      h('div', {className:'rpi-sidebar-inner'},
        h('a', {href:'#rpi-workspace', className:'rpi-skip'}, 'Skip to workspace'),
        h('div', {className:'rpi-brand-row'},
          link(h(Fragment, null, h('img', {src:config.logo, width:38, height:38, alt:''}),
            h('span', null, h('strong', null, 'Redux Pods Importer'), h('small', null, 'Redux Labs'))),
            config.urls.dashboard, 'rpi-brand'),
          h('a', {href:importing ? config.urls.history : config.urls.import, className:'rpi-header-action'},
            menuIcon(importing ? 'backup' : 'plus-alt2'), importing ? 'Import history' : 'Import / Update')),
        h('nav', {className:'rpi-links', 'aria-label':'Importer navigation'},
          h('a', {className:'rpi-start', href:config.urls.import, 'aria-current':importing ? 'page' : undefined},
            menuIcon('plus-alt2'), 'Import / Update'),
          ...entries.map(([key, icon]) => h('a', {key, className:'rpi-section-link', href:config.urls[key],
            'aria-current':section === key ? 'page' : undefined}, menuIcon(icon), titles[key]))),
        h('span', {className:'rpi-sidebar-version'}, 'v' + config.version)));
  }

  function menuIcon(name) {
    return h('span', {className:'dashicons dashicons-' + name, 'aria-hidden':true});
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
      history:()=>h(Fragment,null,h(PageHeading, {title:'Import History', description:'Inspect records, resume an import or recover a supported change.'}),
        panel(h(History,{busy:!!busy,run}))),
      status:()=>h(SystemStatus,{pods}),
      import:()=>h(Fragment,null,problem(pods),
        h(window.RPIWizard,{Heading:PageHeading,pods:pods.data || [],advanced:preferences.advanced,preferences,
          modeControl:h(ModeControl, {advanced:preferences.advanced, save, busy:!!busy}), initialPod:config.initialPod,refreshPods:pods.retry,api,downloadReport,historyUrl:config.urls.history,editUrl:config.adminEdit})),
    };
    return h('div', {className:'rpi-shell'},
      h(WorkspaceNavigation, {section}),
      h('main', {id:'rpi-workspace', tabIndex:-1, className:'rpi-main', 'data-section':section}, error && h('div',{className:'rpi-error',role:'alert'},error),
        busy && busyText(busy),sections[section]()));
  }

  const root = document.getElementById('rpi-app');
  if (root) {
    if (wp.element.createRoot) wp.element.createRoot(root).render(h(App));
    else wp.element.render(h(App),root);
  }
})();
