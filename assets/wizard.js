/* Import workflow for the WordPress administration screen. */
(function () {
  'use strict';

  const { createElement: h, Fragment, useState, useEffect, useMemo, useRef } = wp.element;
  const sourceFormats = () => window.RPI_CONFIG.system.sourceFormats || ['csv'];
  const stages = ['Upload', 'Configure', 'Field mapping', 'Validation', 'Import', 'Results'];
  const strategies = [
    ['create', 'Create new only', 'Add unmatched rows as drafts.'],
    ['update', 'Update existing only', 'Change matching records and skip new rows.'],
    ['upsert', 'Update or create', 'Update matches and create drafts for new rows.']
  ];
  const separators = [
    [',', 'Comma'],
    [';', 'Semicolon'],
    ['\t', 'Tab']
  ];
  const pageSize = 25;

  function Button({ children, onClick, disabled = false, primary = false }) {
    return h(
      'button',
      { type: 'button', onClick, disabled, className: primary ? 'rpi-btn' : 'rpi-btn rpi-secondary' },
      children
    );
  }
  function Select({ name, value, options, onChange, disabled = false }) {
    return h(
      'select',
      { 'aria-label': name, value, disabled, onChange: (e) => onChange(e.target.value) },
      options.map(([key, label]) => h('option', { key, value: key }, label))
    );
  }
  function Field({ name, help, children }) {
    return h('div', { className: 'rw-field' }, h('label', null, h('span', null, name), children), help && h('p', null, help));
  }
  function Actions({ children }) {
    return h('div', { className: 'rpi-actions rw-actions' }, children);
  }
  function Note({ children, warning = false }) {
    return h('p', { className: 'rw-note' + (warning ? ' rw-warning' : '') }, children);
  }
  function Table({ name, headers, children, className = '' }) {
    return h(
      'div',
      { className: 'rw-tablewrap ' + className, role: 'region', 'aria-label': name, tabIndex: 0 },
      h(
        'table',
        { className: 'rw-table', 'aria-label': name },
        h(
          'thead',
          null,
          h(
            'tr',
            null,
            headers.map((header, i) => h('th', { scope: 'col', key: i }, header))
          )
        ),
        children
      )
    );
  }
  function Pagination({ total, page, change }) {
    if (total <= pageSize) return null;
    const pages = Math.ceil(total / pageSize);
    return h(
      'div',
      { className: 'rw-pagination' },
      h('span', null, page * pageSize + 1 + '–' + Math.min(total, (page + 1) * pageSize) + ' of ' + total),
      h(Button, { onClick: () => change(page - 1), disabled: !page }, 'Previous'),
      h(Button, { onClick: () => change(page + 1), disabled: page + 1 >= pages }, 'Next')
    );
  }
  function Stats({ items }) {
    return h(
      'dl',
      { className: 'rw-stats' },
      items.map(([label, value]) => h('div', { key: label }, h('dt', null, label), h('dd', null, value)))
    );
  }
  function display(value) {
    if (value == null) return '—';
    if (value === '') return '(empty)';
    if (Array.isArray(value)) return value.length ? value.join(', ') : '(empty)';
    return String(value);
  }
  function groupTitle(field) {
    if (field.group === 'Core' || field.group === 'Identity') return 'WordPress';
    if (field.group === 'SEO') return 'Yoast SEO';
    return field.group_label || field.group || 'Pods';
  }

  function SourceContext({ source, destination }) {
    return h(
      'dl',
      { className: 'rw-context', 'aria-label': 'Import configuration' },
      h('div', null, h('dt', null, source.schema_only ? 'Configuration' : 'Source file'), h('dd', null, h('code', null, source.name), source.member && h('code', null, source.member), source.worksheet && h('span',null,source.worksheet+' · Header row '+source.header_row))),
      destination &&
        h('div', null, h('dt', null, 'Destination Pod'), h('dd', null, destination.label, h('code', null, destination.name))),
      h(
        'div',
        { className: 'rw-volume' },
        h('dt', { className: 'rpi-sr' }, 'Source dimensions'),
        h('dd', null, (source.schema_only ? '' : source.count + (source.count === 1 ? ' row' : ' rows') + ' · ') + source.headers.length + ' columns')
      )
    );
  }

  const hexBytes = bytes => Array.from(bytes,byte=>byte.toString(16).padStart(2,'0')).join('');

  // Local WordPress HTTP origins can lack SubtleCrypto. Hash one bounded file part at a time.
  async function partDigest(buffer) {
    if (window.crypto?.subtle) return hexBytes(new Uint8Array(await crypto.subtle.digest('SHA-256',buffer)));
    const initial = [0x6a09e667,0xbb67ae85,0x3c6ef372,0xa54ff53a,0x510e527f,0x9b05688c,0x1f83d9ab,0x5be0cd19];
    const constants = [
      0x428a2f98,0x71374491,0xb5c0fbcf,0xe9b5dba5,0x3956c25b,0x59f111f1,0x923f82a4,0xab1c5ed5,
      0xd807aa98,0x12835b01,0x243185be,0x550c7dc3,0x72be5d74,0x80deb1fe,0x9bdc06a7,0xc19bf174,
      0xe49b69c1,0xefbe4786,0x0fc19dc6,0x240ca1cc,0x2de92c6f,0x4a7484aa,0x5cb0a9dc,0x76f988da,
      0x983e5152,0xa831c66d,0xb00327c8,0xbf597fc7,0xc6e00bf3,0xd5a79147,0x06ca6351,0x14292967,
      0x27b70a85,0x2e1b2138,0x4d2c6dfc,0x53380d13,0x650a7354,0x766a0abb,0x81c2c92e,0x92722c85,
      0xa2bfe8a1,0xa81a664b,0xc24b8b70,0xc76c51a3,0xd192e819,0xd6990624,0xf40e3585,0x106aa070,
      0x19a4c116,0x1e376c08,0x2748774c,0x34b0bcb5,0x391c0cb3,0x4ed8aa4a,0x5b9cca4f,0x682e6ff3,
      0x748f82ee,0x78a5636f,0x84c87814,0x8cc70208,0x90befffa,0xa4506ceb,0xbef9a3f7,0xc67178f2
    ];
    const rotate = (n,k) => (n>>>k) | (n<<(32-k));
    const message = new Uint8Array(Math.ceil((buffer.byteLength+9)/64)*64);
    message.set(new Uint8Array(buffer));
    message[buffer.byteLength]=128;
    const view=new DataView(message.buffer);
    view.setUint32(message.length-4,buffer.byteLength*8);
    const words=new Uint32Array(64);
    const state=initial.slice();
    for (let pos=0;pos<message.length;pos+=64) {
      for (let t=0;t<16;t++) words[t]=view.getUint32(pos+4*t);
      for (let t=16;t<64;t++) {
        const x=words[t-15], y=words[t-2];
        words[t]=words[t-16]+(rotate(x,7)^rotate(x,18)^(x>>>3))+words[t-7]+(rotate(y,17)^rotate(y,19)^(y>>>10));
      }
      let [a,b,c,d,e,f,g,h]=state;
      for (let t=0;t<64;t++) {
        const temp1=(h+(rotate(e,6)^rotate(e,11)^rotate(e,25))+((e&f)^(~e&g))+constants[t]+words[t])>>>0;
        const temp2=((rotate(a,2)^rotate(a,13)^rotate(a,22))+((a&b)^(a&c)^(b&c)))>>>0;
        h=g; g=f; f=e; e=(d+temp1)>>>0; d=c; c=b; b=a; a=(temp1+temp2)>>>0;
      }
      [a,b,c,d,e,f,g,h].forEach((n,i)=>{state[i]=(state[i]+n)>>>0;});
    }
    return state.map(n=>n.toString(16).padStart(8,'0')).join('');
  }

  function bytesLabel(bytes) {
    return bytes >= 1048576
      ? (bytes / 1048576).toLocaleString(undefined, { maximumFractionDigits: 2 }) + ' MiB'
      : bytes.toLocaleString() + ' bytes';
  }

  function Upload({ source, busy, file, chooseFile, delimiter, setDelimiter, workbook, setWorkbook, upload, fetchFeed, replace, next, limits, advanced, modeControl }) {
    const [over, setOver] = useState(false);
    const [connection,setConnection] = useState('');
    const feeds = window.RPI_CONFIG.system.remoteSources || [];
    const chooser = useRef(null);
    const structured = /\.(jsonl?|ndjson|xml|xlsx)$/i.test(file?.name || '');
    const isTsv = /\.tsv$/i.test(file?.name || '');
    const effectiveDelimiter = isTsv ? '\t' : delimiter;
    const delimiterLabel = separators.find(([value]) => value === effectiveDelimiter)?.[1] || effectiveDelimiter;
    const delimiterControl = !structured && h(Field, { name: 'CSV delimiter' },
      h(Select, { name: 'CSV delimiter', value: effectiveDelimiter, options: separators, onChange: setDelimiter, disabled: busy || isTsv }));
    const sampleCsv = [
      ['post_name', 'post_title', 'post_excerpt'],
      ['sample-field-notes', 'Sample field notes', 'Observations from a morning walk.'],
      ['sample-studio-visit', 'Sample studio visit', 'Notes from an afternoon in the studio.']
    ].map((cells) => cells.join(effectiveDelimiter)).join('\r\n') + '\r\n';

    const sampleLink = h('a', {
      className: 'rw-sample-link', href: 'data:text/csv;charset=utf-8,' + encodeURIComponent('\uFEFF' + sampleCsv),
      download: 'redux-pods-sample.csv'
    }, h('span', {className:'dashicons dashicons-media-spreadsheet', 'aria-hidden':true}), 'Sample CSV');
    return h(Fragment, null,
      h('div', {className:'rw-upload-utilities'},
        !source && h('div', {className:'rw-mode-switch'}, modeControl), sampleLink),
      h('div', {className:'rw-local-source'},
      h('div', {className:'rw-source-bar'},
        h('h2', {className:'rw-source-heading'},
          h('span', {className:'dashicons dashicons-upload','aria-hidden':true}), 'Upload from this device'),
        h('details', { className: 'rw-format-help' },
          h('summary', null, 'File requirements'),
          h('div', { className: 'rw-format-body' },
            h('p', null, 'Use a UTF-8 CSV, tab-separated TSV or delimited TXT with one unique header per column. Quote cells containing a delimiter or a line break. A native Pods JSON export contains Pod definitions and has a 4 MiB limit.' + (sourceFormats().includes('zip') ? ' A Pods package (.pods.zip) contains definitions and records. Other ZIP files contain one delimited table.' : '')),
            h('p', null, 'JSON accepts an array of flat records. JSON Lines accepts one object per line. Every record needs the same fields.' + (sourceFormats().includes('xml') ? ' XML uses a records root with record children and one element per field.' : '')),
            sourceFormats().includes('xlsx') && h('p',null,'XLSX imports one visible worksheet. Choose the header row and use literal values for formulas, formatted numbers and dates.'),
            limits.streamFormats.length > 0 && h('p', null, limits.streamFormats.map(ext => ext.toUpperCase()).join(', ') +
              ' accept up to ' + bytesLabel(limits.stream) + ', ' + limits.streamRows.toLocaleString() + ' rows and ' +
              limits.streamCells.toLocaleString() + ' data cells. Limits for other formats follow.'),
            h('dl', null, [
              ['File size', bytesLabel(limits.inline)], ['Rows', (limits.maxRows || 1000).toLocaleString()], ['Columns', (limits.maxColumns || 200).toLocaleString()], ['Data cells', (limits.maxCells || 50000).toLocaleString()]
            ].map(([name, limit]) => h('div', { key: name }, h('dt', null, name), h('dd', null, limit + ' max.')))),
            h('p', null, 'The sample uses the selected delimiter and two example records. Select a Pod and validate the rows before importing. New records start as drafts.')
          )
        )
      ),
      source ? h(Fragment, null,
        h('div', { className: 'rw-preview-head' },
          h('h3', null, 'Source preview'),
          h('span', null, source.sample.length + ' of ' + source.count + (source.count === 1 ? ' row' : ' rows'))
        ),
        h(Table, { name: 'CSV preview', headers: source.headers, className: 'rw-source' },
          h('tbody', null, source.sample.map((row, i) => h('tr', { key: i },
            source.headers.map(name => h('td', { key: name }, h('span', { className: 'rw-source-value' }, display(row[name])))))))),
        source.sample_truncated && h('p', null, 'Long values are shortened in this sample. Validation uses the complete values.'),
        h(Actions, null, h(Button, { onClick: replace, disabled: busy }, 'Replace file'),
          h(Button, { onClick: next, primary: true, disabled: busy }, 'Continue to configuration'))
      ) : h(Fragment, null,
        h('div', {
          className: 'rw-drop rw-device-drop' + (over ? ' rw-dragging' : ''),
          onDragOver: (event) => {
            event.preventDefault();
            if (!busy) setOver(true);
          },
          onDragLeave: (event) => {
            if (!event.currentTarget.contains(event.relatedTarget)) setOver(false);
          },
          onDrop: (event) => {
            event.preventDefault();
            setOver(false);
            if (!busy) chooseFile(event.dataTransfer.files);
          }
        },
        h('span', { className: 'rw-file-art', 'aria-hidden': true }, h('span', {className:'rw-file-page'}, h('b', null, 'CSV'))),
        h('strong', { className: 'rw-drop-title' }, file ? file.name : 'Drop a data file here'),
        h('small', null, file ? file.size.toLocaleString() + ' bytes selected' : sourceFormats().map(ext => ext.toUpperCase()).join(' / ') + ' · Up to ' + bytesLabel(limits.stream)),
        h('input', {
          type: 'file', accept: sourceFormats().map(ext => '.' + ext).join(','), ref: chooser, hidden: true, disabled: busy, 'aria-label': 'CSV file',
          onChange: (event) => {
            chooseFile(event.target.files);
            event.target.value = '';
          }
        }),
        h(Button, { onClick: () => chooser.current.click(), disabled: busy, primary: true }, 'Browse files')
        ),
        h('div', { className: 'rw-upload-controls' },
          /\.xlsx$/i.test(file?.name || '') && h(Fragment,null,
            workbook.sheets.length > 0 && h(Field,{name:'Worksheet'},h(Select,{name:'Worksheet',value:workbook.sheet,
              options:[['','Choose worksheet'],...workbook.sheets.map(name=>[name,name])],disabled:busy,
              onChange:sheet=>setWorkbook({...workbook,sheet})})),
            h(Field,{name:'Header row'},h('input',{type:'number',min:1,max:1048576,'aria-label':'Header row',value:workbook.header,disabled:busy,
              onChange:e=>setWorkbook({...workbook,header:e.target.value})}))),
          !structured && (advanced ? delimiterControl : h('details', { className: 'rw-file-options' },
            h('summary', null, 'CSV options · ' + delimiterLabel), delimiterControl)),
          h(Button, { primary: true, onClick: upload, disabled: !file || busy || (workbook.sheets.length>0 && !workbook.sheet) }, 'Upload and preview')
        ),
        feeds.length > 0 && h('details',{className:'rw-file-options'},
          h('summary',null,'Fetch a connected feed'),
          h(Field,{name:'Source connection'},h(Select,{name:'Source connection',value:connection,onChange:setConnection,disabled:busy,
            options:[['','Choose a connection'],...feeds.map(feed=>[feed.id,feed.label+' · '+feed.format.toUpperCase()])]})),
          h(Button,{onClick:()=>fetchFeed(connection),disabled:busy || !connection},'Fetch and preview'))
      )
    ));
  }

  function PackageReview({bundle, busy, prepare, select, close, reviewMedia, applyMedia}) {
    const [parent,setParent]=useState(String(bundle.mediaReview?.parent || ''));
    const missing=bundle.definitions.filter(def=>!def.exists);
    const ready=bundle.ready;
    const circular=bundle.datasets.filter(set=>set.deferred?.length);
    return h('section',{className:'rpi-section','aria-label':'Pods package'},
      h('h2',null,'Pods package'),
      bundle.definitions.map(def=>h('details',{key:def.name,className:'rpi-details'},
        h('summary',null,def.label+' ('+def.name+') · '+def.fields.length+' fields · '+
          (ready ? 'Ready' : def.exists ? 'Compatible existing Pod' : 'New Pod')),
        h('p',null,def.fields.join(', ') || 'No custom fields'))),
      !ready && h('p',null,bundle.datasets.length ? 'Review the definitions before continuing. Record changes have a separate review.' : 'This file contains Pod definitions only. Review the fields before creating them.'),
      ready && !bundle.datasets.length && h('p',{role:'status'},'Pod definitions are ready. You can now upload records for these Pods.'),
      bundle.media?.length>0 && h('section',{'aria-label':'Package media'},
        h('h3',null,'Media Library files'),
        h('details',null,h('summary',null,bundle.media.length+' packaged '+(bundle.media.length===1?'file':'files')),
          h('ul',null,bundle.media.map((asset,i)=>h('li',{key:i},asset.name+' · '+bytesLabel(asset.bytes))))),
        ready && h(Fragment,null,
          h(Field,{name:'Fallback parent post ID',help:'New media uses its original parent when available. For a missing parent, enter an existing destination post ID.'},
            h('input',{type:'number',min:1,step:1,value:parent,disabled:busy,'aria-label':'Fallback parent post ID',
              onChange:e=>setParent(e.target.value)})),
          h(Button,{disabled:busy,onClick:()=>reviewMedia(Number(parent)||0)},'Review Media Library changes')),
        bundle.mediaReview && (Number(parent)||0)===bundle.mediaReview.parent && h(Fragment,null,h('ol',null,bundle.mediaReview.rows.map(row=>h('li',{key:row.key},
          (row.action==='create'?'Add ':'Reuse ')+row.name+' · '+row.parent_title+' (#'+row.parent+')'))),
          bundle.mediaReview.done ? h('p',{role:'status'},bundle.mediaReview.results.length+' verified Media Library items ready.') :
          h(Fragment,null,h('p',null,'New files stay in the Media Library when an import is rolled back.'),
            h(Button,{primary:true,disabled:busy,onClick:applyMedia},bundle.mediaReview.cursor?'Continue restoring media':'Confirm Media Library changes')))),
      bundle.datasets.map(set=>h('div',{key:set.pod,className:'rpi-line'},
        h('p',null,set.pod+' · '+set.count+' records'+(set.requires.length ? ' · Requires '+set.requires.join(', ') : '')),
        set.requires_existing?.length>0 && h('p',null,'Required circular relationships need existing targets: '+set.requires_existing.join(', ')),
        ready && h(Button,{disabled:busy,onClick:()=>select(set.pod,'records')},'Review '+set.pod+' records'),
        ready && set.deferred?.length>0 && h('details',null,h('summary',null,'Targets already exist'),
          h(Button,{disabled:busy,onClick:()=>select(set.pod,'full')},'Review complete '+set.pod+' rows')))),
      circular.length>0 && h(Fragment,null,h('h3',null,'Restore circular relationships'),
        h('p',null,'Import the records above first, then restore these fields using the destination record IDs.'),
        circular.map(set=>h('div',{key:set.pod,className:'rpi-line'},h('p',null,set.pod+' · '+set.deferred.join(', ')),
          ready && h(Button,{disabled:busy,onClick:()=>select(set.pod,'relationships')},'Review '+set.pod+' relationships')))),
      ready && bundle.datasets.length>0 && h('p',null,'Review parent records first. In Mapping, choose any canonical URL or conflicting Pods and Yoast fields explicitly.'),
      h(Actions,null,!ready && h(Button,{primary:true,disabled:busy,onClick:prepare},
        missing.length?'Create '+missing.length+' missing '+(missing.length===1?'Pod':'Pods')+' and continue':'Use existing definitions'),
        h(Button,{disabled:busy,onClick:close},'Choose another file')));
  }

  function ChoiceCard({name, value, checked, onChange, title, detail}) {
    return h('label', {className:'rw-choice', 'data-selected':checked},
      h('input', {type:'radio', name, value, checked, onChange:() => onChange(value)}),
      h('span', null, h('strong', null, title), h('small', null, detail)));
  }

  function PodChooser({pods, value, onChange, busy}) {
    const [query, setQuery] = useState('');
    const [limit, setLimit] = useState(8);
    const term = query.trim().toLowerCase();
    const matches = pods.filter(item => (item.label + ' ' + item.name).toLowerCase().includes(term));
    const visible = matches.slice(0, limit);
    const selected = pods.find(item => item.name === value);
    if (!term && selected && !visible.includes(selected)) visible.push(selected);
    return h('fieldset', {className:'rw-choice-set', disabled:busy},
      h('legend', null, 'Destination Pod'),
      h('p', {className:'rw-choice-help'}, 'Choose the content type that owns these records.'),
      pods.length > 8 && h('label', {className:'rw-pod-search'}, 'Search Pods',
        h('input', {type:'search', value:query, onChange:e=>{setQuery(e.target.value);setLimit(8);}})),
      h('div', {className:'rw-choice-grid rw-pod-choices'}, visible.map(item =>
        h(ChoiceCard, {key:item.name, name:'rpi-destination', value:item.name, checked:value===item.name,
          onChange, title:item.label, detail:item.name}))),
      !!pods.length && !matches.length && h('p', {role:'status'}, 'No Pods match your search.'),
      visible.length < matches.length && h(Button, {onClick:()=>setLimit(limit + 8)}, 'Show more Pods'));
  }

  function Configure({
    pods,
    pod,
    choosePod,
    packageScope,
    schema,
    loading,
    retry,
    mode,
    setMode,
    match,
    setMatch,
    preserve,
    setPreserve,
    separator,
    setSeparator,
    advanced,
    next,
    back,
    busy
  }) {
    const fields = schema?.schema || [];
    const identities = fields.filter(
      (f) => f.supported !== false && (f.key === 'post_name' || f.key === 'post_id' || f.unique)
    );
    return h(
      Fragment,
      null,
      h('h2', null, 'Configure import'),
      h('fieldset', {className:'rw-choice-set', disabled:busy},
        h('legend', null, 'Import strategy'),
        h('div', {className:'rw-choice-grid'}, strategies.map(([value, title, detail]) =>
          h(ChoiceCard, {key:value, name:'rpi-strategy', value, checked:mode===value, onChange:setMode, title, detail})))),
      h(PodChooser, {pods:packageScope?pods.filter(item=>item.name===pod):pods,value:pod,onChange:choosePod,busy}),
      packageScope && h(Note,null,'The relationship review will restore these fields after the records exist: '+Object.keys(packageScope.fields).join(', ')),
      h(
        'div',
        { className: 'rw-grid' },
        h(
          Field,
          { name: 'Match records by', help: 'Matching is limited to the destination post type.' },
          h(Select, {
            name: 'Match records by',
            value: identities.length ? match : '',
            onChange: setMatch,
            disabled: !schema || loading || !!packageScope,
            options: identities.length ? identities.map((f) => [f.key, f.label]) : [['', 'Select a destination first']]
          })
        ),
        h(
          Field,
          { name: 'Blank cells', help: 'This applies only to columns you map.' },
          h(Select, {
            name: 'Blank cells',
            value: preserve ? 'preserve' : 'clear',
            onChange: (value) => setPreserve(value === 'preserve'),
            options: [
              ['preserve', 'Keep existing values'],
              ['clear', 'Clear mapped values']
            ]
          })
        ),
        advanced &&
          h(
            Field,
            { name: 'Relationship delimiter', help: 'Separates entries inside a multiple-relationship cell.' },
            h(Select, {
              name: 'Relationship delimiter',
              value: separator,
              onChange: setSeparator,
              options: [
                ['|', 'Pipe (|)'],
                [',', 'Comma (,)'],
                [';', 'Semicolon (;)']
              ]
            })
          )
      ),
      !preserve &&
        h(
          Note,
          { warning: true },
          'Blank cells will clear existing values in mapped columns. Review these changes during validation.'
        ),
      !advanced &&
        separator !== '|' &&
        h(
          Note,
          null,
          'Multiple relationship values use the ' +
            (separator === ',' ? 'comma' : 'semicolon') +
            ' delimiter selected in Settings.'
        ),
      h(
        Note,
        null,
        h('strong', null, 'Publication status. '),
        'New records are drafts. Existing records keep their status and permalink. Live updates require separate approval.'
      ),
      !pod &&
        !pods.length &&
        h(Note, { warning: true }, 'No available meta-backed Pods were found. Check Pods Explorer and System Status.'),
      loading && h('p', { role: 'status' }, 'Reading field definitions…'),
      pod && !loading && !schema && h(Button, { onClick: retry }, 'Retry field discovery'),
      h(
        Actions,
        null,
        h(Button, { onClick: back, disabled: busy }, 'Back to upload'),
        h(Button, { onClick: next, disabled: busy || !schema || !pod, primary: true }, 'Continue to mapping')
      )
    );
  }

  function fieldState(field, mapping, schema, match, issues) {
    const detail = schema.mapping_details?.[field.key] || {};
    const value = Object.hasOwn(mapping, field.key) ? mapping[field.key] : '';
    const suggested = Object.hasOwn(schema.mapping, field.key) ? schema.mapping[field.key] : '';
    const ambiguous = !value && /ambiguous/i.test(detail.reason || '') && !Object.hasOwn(mapping, field.key);
    const absentIdentity = !value && field.key === match;
    const error = Object.hasOwn(issues, field.key) ? issues[field.key] : absentIdentity ? 'Map the matching field.' : '';
    if (field.supported === false) return { value, status: 'Unavailable', reason: field.reason, error, ambiguous };
    if (error) return { value, status: 'Needs attention', reason: error, error, ambiguous };
    if (ambiguous) return { value, status: 'Ambiguous', reason: detail.reason, ambiguous };
    if (!value)
      return {
        value,
        status: Object.hasOwn(mapping, field.key) ? 'Excluded' : 'Unmapped',
        reason: detail.reason && !Object.hasOwn(mapping, field.key) ? detail.reason : ''
      };
    if (suggested !== value) return { value, status: 'Manual', reason: 'Selected by you.' };
    return {
      value,
      status: detail.confidence === 'exact' ? 'Exact match' : 'Suggested',
      reason: detail.reason || 'Matched by the server.'
    };
  }

  // Keep the view choice while this source is open, including trips back from validation.
  const mappingViews = new WeakMap();
  const csvColumnTransfer = 'application/x-redux-pods-column';

  function MappingStatus({ state }) {
    const type = state.error ? 'error' : state.ambiguous ? 'ambiguous' : state.value ? 'mapped' : 'unmapped';
    return h(
      Fragment,
      null,
      h('strong', { className: 'rw-state', 'data-state': type }, state.status),
      state.reason && h('small', { className: 'rw-mapping-reason' }, state.reason)
    );
  }

  function MappingGroup({ name, size, open, toggle }) {
    return h(
      'button',
      { type: 'button', 'aria-expanded': open, onClick: toggle },
      h('span', { className: 'dashicons dashicons-arrow-' + (open ? 'down' : 'right') + '-alt2', 'aria-hidden': true }),
      name,
      h('small', { className: 'rw-group-count' }, size + (size === 1 ? ' field' : ' fields'))
    );
  }

  function SampleRecord({ source, sample, setSample }) {
    if (source.sample.length < 2) return null;
    return h(
      Field,
      { name: 'Sample record' },
      h(Select, {
        name: 'Sample record',
        value: String(sample),
        onChange: (value) => setSample(Number(value)),
        options: source.sample.map((_, i) => [String(i), 'CSV row ' + (i + 2)])
      })
    );
  }

  function VisualMappings({ source, sample, setSample, groups, groupSizes, closed, toggle, mapping, setField, busy }) {
    const [sourceSearch, setSourceSearch] = useState('');
    const [selected, setSelected] = useState('');
    const [hovered, setHovered] = useState('');
    const [feedback, setFeedback] = useState('');
    const drag = useRef('');
    const searchInput = useRef(null);
    const destinationHeading = useRef(null);
    const usage = new Map();
    for (const header of Object.values(mapping)) if (header) usage.set(header, (usage.get(header) || 0) + 1);
    const needle = sourceSearch.trim().toLowerCase();
    const headers = source.headers
      .map((name, index) => ({ name, index }))
      .filter((header) => header.name.toLowerCase().includes(needle));
    const row = source.sample[sample] || {};

    function clearSelection() {
      setSelected('');
      setFeedback('Source selection cleared.');
      searchInput.current?.focus();
    }

    function selectHeader(header) {
      if (selected === header) {
        clearSelection();
        return;
      }
      setSelected(header);
      setFeedback(header + ' selected. Choose a destination field.');
      destinationHeading.current?.focus();
    }

    function assign(field, header, returnToSource = false) {
      if (busy || field.supported === false || !source.headers.includes(header)) return;
      setField(field.key, header);
      setSelected('');
      setFeedback(header + ' mapped to ' + field.label + '.');
      if (returnToSource) searchInput.current?.focus();
    }

    function drop(event, field) {
      event.preventDefault();
      const value = event.dataTransfer.getData(csvColumnTransfer);
      if (drag.current && value === drag.current) assign(field, value);
      drag.current = '';
      setHovered('');
    }

    function destination({ f, state, required }) {
      const disabled = busy || f.supported === false;
      const description = 'rw-destination-' + f.key;
      return h(
        'li',
        { key: f.key, className: 'rw-destination' },
        h(
          'div',
          { className: 'rw-dest-label' },
          h('strong', null, f.label),
          required && h('small', { className: 'rw-dest-required' }, 'Required'),
          h('code', null, f.key + ' · ' + f.type),
          f.target && h('small', null, (f.multiple ? 'Multiple' : 'Single') + ' · ' + f.target)
        ),
        h(
          'div',
          { className: 'rw-bind' },
          h(
            'button',
            {
              type: 'button',
              className: 'rw-drop-column',
              disabled,
              'data-bound': !!state.value,
              'data-over': hovered === f.key,
              'aria-label': 'Assign CSV column to ' + f.key,
              'aria-describedby': description,
              onClick: (event) => {
                if (selected) assign(f, selected, event.detail === 0);
                else {
                  setFeedback('Select a CSV column to map to ' + f.label + '.');
                  searchInput.current?.focus();
                }
              },
              onDragOver: (event) => {
                event.preventDefault();
                if (!disabled && drag.current) {
                  event.dataTransfer.dropEffect = 'copy';
                  setHovered(f.key);
                }
              },
              onDragLeave: () => setHovered(''),
              onDrop: (event) => drop(event, f)
            },
            h('span', {
              className: 'dashicons ' + (state.value ? 'dashicons-admin-links' : 'dashicons-plus-alt2'),
              'aria-hidden': true
            }),
            state.value ? h('code', null, state.value) : disabled ? 'Unavailable' : 'Assign column'
          ),
          !disabled &&
            (state.value || state.ambiguous) &&
            h(
              'button',
              {
                type: 'button',
                className: 'rw-unbind',
                'aria-label': 'Exclude ' + f.key,
                title: 'Exclude ' + f.label,
                onClick: () => {
                  destinationHeading.current?.focus();
                  setField(f.key, '');
                  setFeedback(f.label + ' excluded.');
                }
              },
              h('span', { className: 'dashicons dashicons-no-alt', 'aria-hidden': true })
            )
        ),
        h(
          'div',
          { id: description, className: 'rw-binding-status' },
          state.value && h('span', { className: 'rpi-sr' }, 'Current source ' + state.value + '. '),
          h(MappingStatus, { state })
        )
      );
    }

    return h(
      'div',
      {
        className: 'rw-visual-map',
        onKeyDown: (event) => {
          if (event.key === 'Escape' && selected) {
            clearSelection();
          }
        }
      },
      h(
        'div',
        { className: 'rw-map-panes' },
        h(
          'aside',
          { className: 'rw-palette', 'aria-label': 'CSV columns' },
          h(
            'div',
            { className: 'rw-side-title' },
            h('h3', null, 'CSV columns'),
            h('span', null, usage.size + ' of ' + source.headers.length + ' used')
          ),
          h(
            'div',
            { className: 'rw-palette-tools' },
            h(
              Field,
              { name: 'Search CSV columns' },
              h('input', {
                type: 'search',
                ref: searchInput,
                value: sourceSearch,
                'aria-label': 'Search CSV columns',
                placeholder: 'Find a header',
                onChange: (event) => setSourceSearch(event.target.value)
              })
            ),
            h(SampleRecord, { source, sample, setSample })
          ),
          h(
            'ul',
            { className: 'rw-column-list', 'aria-label': 'Source columns' },
            headers.map(({ name: header, index }) => {
              const value = display(row[header]);
              const count = usage.get(header) || 0;
              return h(
                'li',
                { key: header },
                h(
                  'button',
                  {
                    type: 'button',
                    draggable: !busy,
                    disabled: busy,
                    'aria-label': 'Select CSV column ' + header,
                    'aria-pressed': selected === header,
                    'aria-describedby': 'rw-column-info-' + index,
                    onClick: () => selectHeader(header),
                    onDragStart: (event) => {
                      if (busy) return;
                      drag.current = header;
                      event.dataTransfer.setData(csvColumnTransfer, header);
                      event.dataTransfer.effectAllowed = 'copy';
                    },
                    onDragEnd: () => {
                      drag.current = '';
                      setHovered('');
                    }
                  },
                  h('span', { className: 'rw-grip dashicons dashicons-move', 'aria-hidden': true }),
                  h(
                    'span',
                    { className: 'rw-column-copy' },
                    h('code', null, header),
                    h('span', { className: 'rw-column-sample', title: value }, value)
                  ),
                  h('small', { className: 'rw-use-count' }, count ? 'Used ×' + count : 'Unused')
                ),
                h('span', { className: 'rpi-sr', id: 'rw-column-info-' + index }, value + '. ' + count + ' assigned fields.')
              );
            }),
            !headers.length && h('li', { className: 'rw-map-empty' }, 'No CSV columns match this search.')
          ),
          selected &&
            h(
              'div',
              { className: 'rw-picked' },
              h('span', null, 'Selected ', h('code', null, selected)),
              h('button', { type: 'button', onClick: clearSelection }, 'Clear selection')
            )
        ),
        h(
          'div',
          { className: 'rw-destinations' },
          h('div', { className: 'rw-side-title' }, h('h3', { ref: destinationHeading, tabIndex: -1 }, 'Destination fields')),
          h(
            'p',
            { className: 'rw-map-instruction' },
            selected
              ? h(Fragment, null, 'Choose a destination for ', h('code', null, selected), '.')
              : 'Drag a CSV column onto a field, or select a column and then choose its field.'
          ),
          h(
            'div',
            { className: 'rw-destination-list', 'aria-label': 'Destination field groups', role: 'region', tabIndex: 0 },
            [...groups.entries()].map(([id, items]) =>
              h(
                'div',
                { key: id, className: 'rw-destination-group' },
                h(
                  'div',
                  { className: 'rw-group' },
                  h(MappingGroup, {
                    name: items[0].group,
                    size: groupSizes.get(id),
                    open: !closed[id],
                    toggle: () => toggle(id)
                  })
                ),
                !closed[id] && h('ul', null, items.map(destination))
              )
            ),
            !groups.size && h('p', { className: 'rw-map-empty' }, 'No fields match these filters.')
          )
        )
      ),
      h('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': true, className: 'rw-assignment-feedback' }, feedback)
    );
  }

  // A template contains column assignments only. Every use gets a new server-side review.
  function MappingTemplate({ pod, fields, headers, mapping, apply, run, busy }) {
    const chooser = useRef(null);
    const [notice, setNotice] = useState('');
    const destination = (field) => [field.group, field.type, field.target || '', !!field.multiple];
    const limit = 1024 * 1024;
    const contents = useMemo(() => JSON.stringify({
      format: 'redux-pods-mapping', version: 1, pod,
      fields: fields.filter(f => f.supported !== false && Object.hasOwn(mapping, f.key))
        .map(f => ({ key: f.key, destination: destination(f), column: mapping[f.key] }))
    }, null, 2), [pod, fields, mapping]);
    const canDownload = new Blob([contents]).size <= limit;

    function loadFile(file) {
      if (!file) return;
      setNotice('');
      run('Checking mapping template…', async () => {
        if (!file.size || file.size > limit) throw new Error('Choose a mapping template up to 1 MiB.');
        const text = await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(reader.result);
          reader.onerror = () => reject(new Error('The mapping template could not be read.'));
          reader.readAsText(file, 'UTF-8');
        });
        let template;
        try { template = JSON.parse(text); } catch { throw new Error('Choose a valid Redux JSON mapping template.'); }
        if (template?.format !== 'redux-pods-mapping' || template.version !== 1 || !Array.isArray(template.fields))
          throw new Error('Choose a supported Redux mapping template.');
        if (template.pod !== pod) throw new Error('This template belongs to a different destination Pod.');
        const current = new Map(fields.map(field => [field.key, field]));
        const assignments = new Map();
        for (const entry of template.fields) {
          const field = current.get(entry?.key);
          if (!field || field.supported === false || JSON.stringify(entry.destination) !== JSON.stringify(destination(field)))
            throw new Error('A template destination is missing, has changed type or is unavailable. Check the current Pod schema.');
          if (assignments.has(field.key) || typeof entry.column !== 'string' || (entry.column && !headers.includes(entry.column)))
            throw new Error('The template repeats a destination or references a missing source column.');
          assignments.set(field.key, entry.column);
        }
        apply(Object.fromEntries(assignments));
        setNotice('Mapping loaded. Review the assignments before validation.');
      });
    }
    return h('details', { className: 'rw-format-help' },
      h('summary', null, 'Mapping templates'),
      h('div', { className: 'rw-format-body' },
        h('p', null, 'Save column assignments and exclusions for this Pod. Loading a template replaces the current assignments.'),
        h(Actions, null,
          canDownload && h('a', { className: 'rw-sample-link', download: pod + '-mapping.json',
            href: 'data:application/json;charset=utf-8,' + encodeURIComponent(contents) }, 'Download mapping'),
          h(Button, { disabled: busy, onClick: () => chooser.current.click() }, 'Load mapping'),
          h('input', { type: 'file', accept: '.json,application/json', hidden: true, ref: chooser,
            'aria-label': 'Mapping template file', onChange: event => {
              const file = event.target.files[0];
              event.target.value = '';
              loadFile(file);
            } })),
        !canDownload && h('p', null, 'The current mapping exceeds the 1 MiB template limit.'),
        h('span', { role: 'status' }, notice)));
  }

  function ColumnRules({headers, rules, change, busy}) {
    const operations = [
      ['trim','Trim surrounding spaces'], ['upper','Uppercase'], ['lower','Lowercase'], ['prefix','Add prefix'], ['suffix','Add suffix'],
      ['replace','Replace literal text'], ['date_format','Format calendar date'], ['fill_column','Fill blank from another column'],
      ['join_column','Join another column'], ['equals','Include if equal'], ['not_equals','Include if different'],
      ['contains','Include if containing'], ['not_empty','Include if populated']
    ];
    const formats=[['Y-m-d','YYYY-MM-DD'],['Y/m/d','YYYY/MM/DD'],['d/m/Y','DD/MM/YYYY'],['m/d/Y','MM/DD/YYYY'],['d.m.Y','DD.MM.YYYY'],['Ymd','YYYYMMDD']];
    const edit = (index, patch) => change(rules.map((rule,i) => i === index ? {...rule,...patch} : rule));
    return h('details', {className:'rw-format-help'}, h('summary',null,'Field rules'),
      h('div',{className:'rw-format-body'},
        h('p',null,'Apply rules in order. Validation shows the resulting values and any excluded rows.'),
        rules.map((rule,i) => h('fieldset',{key:i,disabled:busy},
          h('legend',null,'Rule ' + (i+1)),
          h(Field,{name:'Source column'},h(Select,{name:'Column for rule ' + (i+1),value:rule.column,options:headers.map(x=>[x,x]),onChange:column=>edit(i,{column,...(['fill_column','join_column'].includes(rule.op) && column===rule.value ? {value:''}:{})})})),
          h(Field,{name:'Operation'},h(Select,{name:'Operation for rule ' + (i+1),value:rule.op,options:operations,onChange:op=>edit(i,{op,
            value:op==='date_format'?'d/m/Y':(['fill_column','join_column'].includes(op)?headers.find(key=>key!==rule.column) || '':''),
            replacement:op==='date_format'?'Y-m-d':(op==='join_column'?' ':'')})})),
          rule.op==='date_format' && h(Field,{name:'Input format'},h(Select,{name:'Input date format for rule '+(i+1),value:rule.value,options:formats,onChange:value=>edit(i,{value})})),
          rule.op==='date_format' && h(Field,{name:'Output format'},h(Select,{name:'Output date format for rule '+(i+1),value:rule.replacement,options:formats,onChange:replacement=>edit(i,{replacement})})),
          ['fill_column','join_column'].includes(rule.op) && h(Field,{name:'Other source column'},h(Select,{name:'Other column for rule '+(i+1),value:rule.value,options:[['','Choose a column'],...headers.filter(key=>key!==rule.column).map(key=>[key,key])],onChange:value=>edit(i,{value})})),
          rule.op==='join_column' && h(Field,{name:'Separator'},h('input',{'aria-label':'Join separator for rule '+(i+1),value:rule.replacement,maxLength:512,onChange:e=>edit(i,{replacement:e.target.value})})),
          !['trim','upper','lower','not_empty','date_format','fill_column','join_column'].includes(rule.op) && h(Field,{name:'Value'},h('input',{value:rule.value,maxLength:512,onChange:e=>edit(i,{value:e.target.value})})),
          rule.op === 'replace' && h(Field,{name:'Replacement'},h('input',{value:rule.replacement,maxLength:512,onChange:e=>edit(i,{replacement:e.target.value})})),
          h(Button,{onClick:()=>change(rules.filter((_,j)=>j!==i))},'Remove rule'))),
        h(Button,{disabled:busy || rules.length>=32,onClick:()=>change([...rules,{column:headers[0],op:'trim',value:'',replacement:''}])},'Add rule')));
  }

  function SavedPresets({pod, source, mapping, options, apply, run, busy, api}) {
    const [items,setItems] = useState([]);
    const [id,setId] = useState('');
    const [name,setName] = useState('');
    const [deleting,setDeleting] = useState(false);
    const [notice,setNotice] = useState('');
    const selected = items.find(item => item.id===id);
    const selectPreset = value => {
      setId(value);
      setDeleting(false);
      setName(items.find(item=>item.id===value)?.name || '');
      setNotice('');
    };
    const request = (action,extra={}) => api('presets',{body:{action,pod,source:source.token,...extra}});
    function refresh() {
      run('Reading presets…',async () => {
        const result = await request('list');
        setItems(result.presets);
        selectPreset('');
      });
    }
    function save() {
      run('Saving preset…',async () => {
        const result = await request('save',{id,revision:selected?.revision,name,mapping,options});
        setItems(result.presets);
        setId(result.id);
        setNotice('Preset saved.');
      });
    }
    function load() {
      run('Loading preset…',async () => {
        const result = await request('load',{id});
        apply(result.mapping,result.options);
        setNotice('Preset applied. Validate the current source before importing.');
      });
    }
    function remove() {
      run('Removing preset…',async () => {
        const result = await request('delete',{id,revision:selected.revision,confirm:true});
        setItems(result.presets);
        selectPreset('');
        setNotice('Preset removed.');
      });
    }
    return h('details',{className:'rw-format-help',onToggle:e=>{if(e.currentTarget.open) refresh();}},
      h('summary',null,'Saved presets'),h('div',{className:'rw-format-body'},
        h(Field,{name:'Preset'},h(Select,{name:'Saved preset',value:id,onChange:selectPreset,disabled:busy,
          options:[['','New preset'],...items.map(item=>[item.id,item.name])]})),
        h(Field,{name:'Preset name'},h('input',{value:name,maxLength:120,disabled:busy,onChange:e=>setName(e.target.value)})),
        h(Actions,null,h(Button,{disabled:busy || !name.trim(),onClick:save},selected?'Replace selected preset':'Save new preset'),
          selected && h(Button,{disabled:busy,onClick:load},'Apply preset'),
          selected && h(Button,{disabled:busy,onClick:()=>setDeleting(!deleting)},'Remove preset'),
          deleting && h(Button,{disabled:busy,onClick:remove},'Confirm removal')),
        h('span',{role:'status'},notice)));
  }

  function Mapping({ pod, options, changeRules, applyPreset, api, schema, source, mapping, setField, applyTemplate, run, reset, match, issues, busy, validate, validationLabel, back }) {
    const [view, setView] = useState(() => mappingViews.get(source) || 'visual');
    const changeView = (value) => {
      mappingViews.set(source, value);
      setView(value);
    };
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const [page, setPage] = useState(0);
    const [closed, setClosed] = useState({});
    const [sample, setSample] = useState(0);
    const entries = useMemo(() => {
      const groups = new Map();
      const needle = search.toLowerCase().trim();
      for (const f of schema.schema) {
        const state = fieldState(f, mapping, schema, match, issues);
        const required = f.key === match || !!f.required;
        const group = groupTitle(f);
        if (![f.label, f.key, f.type, group, state.value].some((v) => String(v).toLowerCase().includes(needle))) continue;
        if (
          (filter === 'mapped' && !state.value) ||
          (filter === 'unmapped' && (state.value || f.supported === false)) ||
          (filter === 'required' && !required) ||
          (filter === 'relationships' && !['pick','file'].includes(f.type)) ||
          (filter === 'errors' && !state.error) ||
          (filter === 'ambiguous' && !state.ambiguous)
        )
          continue;
        const groupId = f.group === 'Pods' ? 'pod/' + group : 'system/' + group;
        if (!groups.has(groupId)) groups.set(groupId, []);
        groups.get(groupId).push({ f, group, groupId, state, required });
      }
      return [...groups.values()].flat();
    }, [search, filter, match, mapping, schema, issues]);
    const current = Math.min(page, Math.max(0, Math.ceil(entries.length / pageSize) - 1));
    const groupSizes = new Map();
    for (const item of entries) groupSizes.set(item.groupId, (groupSizes.get(item.groupId) || 0) + 1);
    const visible = entries.slice(current * pageSize, (current + 1) * pageSize);
    const groups = new Map();
    for (const item of visible) {
      if (!groups.has(item.groupId)) groups.set(item.groupId, []);
      groups.get(item.groupId).push(item);
    }
    const toggleGroup = (id) => setClosed((previous) => ({ ...previous, [id]: !previous[id] }));
    const hasIdentity = Object.hasOwn(mapping, match) && !!mapping[match];
    const supported = schema.schema.filter((f) => f.supported !== false).length;
    const mapped = Object.values(mapping).filter(Boolean).length;
    return h(
      Fragment,
      null,
      h(
        'div',
        { className: 'rw-map-heading' },
        h(
          'div',
          null,
          h('h2', null, 'Field mapping'),
          h('p', { className: 'rw-intro' }, 'Choose a CSV column for each destination field you want to write.')
        ),
        h(
          'div',
          { className: 'rw-map-coverage' },
          h('span', null, mapped + ' of ' + supported + ' supported fields mapped'),
          h('meter', { min: 0, max: Math.max(supported, 1), value: mapped, 'aria-label': 'Supported fields mapped' })
        )
      ),
      h(
        'div',
        { className: 'rw-view-switch', role: 'group', 'aria-label': 'Mapping view' },
        [
          ['visual', 'Visual mapping'],
          ['table', 'Compact table']
        ].map(([key, name]) =>
          h(
            'button',
            {
              key,
              type: 'button',
              'aria-pressed': view === key,
              onClick: (event) => {
                event.currentTarget.focus();
                changeView(key);
              }
            },
            name
          )
        )
      ),
      h(
        'div',
        { className: 'rw-tools' },
        h(
          Field,
          { name: 'Search fields' },
          h('input', {
            type: 'search',
            value: search,
            placeholder: 'Name, key or group',
            'aria-label': 'Search fields',
            onChange: (e) => {
              setSearch(e.target.value);
              setPage(0);
            }
          })
        ),
        h(
          Field,
          { name: 'Filter fields' },
          h(Select, {
            name: 'Filter fields',
            value: filter,
            onChange: (v) => {
              setFilter(v);
              setPage(0);
            },
            options: [
              ['all', 'All fields'],
              ['mapped', 'Mapped'],
              ['unmapped', 'Unmapped'],
              ['required', 'Required'],
              ['relationships', 'Relationships'],
              ['ambiguous', 'Ambiguous'],
              ['errors', 'Errors']
            ]
          })
        ),
        view === 'table' && h(SampleRecord, { source, sample, setSample }),
        h(Button, { onClick: reset, disabled: busy }, 'Reset suggestions')
      ),
      h(ColumnRules,{headers:source.headers,rules:options.rules,change:changeRules,busy}),
      h(SavedPresets,{key:pod,pod,source,mapping,options,apply:applyPreset,run,busy,api}),
      h(MappingTemplate, { pod, fields: schema.schema, headers: source.headers, mapping, apply: applyTemplate, run, busy }),
      view === 'visual'
        ? h(VisualMappings, {
            source,
            sample,
            setSample,
            groups,
            groupSizes,
            closed,
            toggle: toggleGroup,
            mapping,
            setField,
            busy
          })
        : h(
            Fragment,
            null,
            h('p', { className: 'rw-scroll-help' }, 'Scroll across the table to see samples and mapping status.'),
            h(
              Table,
              {
                name: 'Field mappings',
                headers: ['Destination field', 'Field type', 'CSV source column', 'Sample value', 'Mapping status'],
                className: 'rw-mappings'
              },
              [...groups.entries()].map(([groupId, items]) =>
                h(
                  'tbody',
                  { key: groupId },
                  h(
                    'tr',
                    { className: 'rw-group' },
                    h(
                      'th',
                      { colSpan: 5, scope: 'rowgroup' },
                      h(MappingGroup, {
                        name: items[0].group,
                        size: groupSizes.get(groupId),
                        open: !closed[groupId],
                        toggle: () => toggleGroup(groupId)
                      })
                    )
                  ),
                  !closed[groupId] &&
                    items.map(({ f, state, required }) =>
                      h(
                        'tr',
                        { key: f.key },
                        h(
                          'th',
                          { scope: 'row' },
                          f.label,
                          required && h('small', { className: 'rw-required' }, 'Required'),
                          h('code', null, f.key)
                        ),
                        h(
                          'td',
                          null,
                          h('code', { className: 'rw-type' }, f.type),
                          f.target && h('small', null, (f.multiple ? 'Multiple' : 'Single') + ' · ' + f.target)
                        ),
                        h(
                          'td',
                          null,
                          h(Select, {
                            name: 'CSV column for ' + f.key,
                            value: state.value,
                            disabled: busy || f.supported === false,
                            options: [['', 'Exclude field'], ...source.headers.map((name) => [name, name])],
                            onChange: (v) => setField(f.key, v)
                          })
                        ),
                        h(
                          'td',
                          null,
                          h(
                            'span',
                            {
                              className: 'rw-sample',
                              title: state.value ? display(source.sample[sample]?.[state.value]) : undefined
                            },
                            state.value ? display(source.sample[sample]?.[state.value]) : '—'
                          )
                        ),
                        h('td', null, h(MappingStatus, { state }))
                      )
                    )
                )
              ),
              !entries.length && h('tbody', null, h('tr', null, h('td', { colSpan: 5 }, 'No fields match these filters.')))
            )
          ),
      h(Pagination, { total: entries.length, page: current, change: setPage }),
      !hasIdentity && h(Note, { warning: true }, 'Choose a source column for ' + match + ' to validate these rows.'),
      h(
        Actions,
        null,
        h(Button, { onClick: back, disabled: busy }, 'Back to configuration'),
        h(Button, { onClick: validate, disabled: busy || !hasIdentity || source.schema_only, primary: true }, validationLabel)
      )
    );
  }

  function Changes({ changes }) {
    const entries = Object.entries(changes || {});
    if (!entries.length) return '—';
    return h(
      'details',
      { className: 'rw-changes' },
      h('summary', null, entries.length + (entries.length === 1 ? ' field' : ' fields')),
      entries.map(([key, value]) =>
        h(
          'div',
          { key },
          h('code', null, key),
          h(
            'dl',
            null,
            h('dt', null, 'Before'),
            h('dd', null, display(value.before)),
            h('dt', null, 'After'),
            h('dd', null, display(value.after))
          )
        )
      )
    );
  }
  function Validation({ plan, fields, edit, next }) {
    const [page, setPage] = useState(0);
    const [filter, setFilter] = useState('all');
    const rows = useMemo(()=>plan.rows.filter(
      row=>filter==='all' || (filter==='errors' ? row.errors?.length : row.warnings?.length)
    ),[plan.rows,filter]);
    const visible = useMemo(()=>{
      const decoded=new Map();
      return rows.slice(page*pageSize,(page+1)*pageSize).map(row=>{
        if (!row.comparison) return row;
        const {block,index}=row.comparison;
        if (!decoded.has(block)) decoded.set(block,JSON.parse(new TextDecoder().decode(block.bytes)));
        return {...row,changes:decoded.get(block)[index]};
      });
    },[rows,page]);
    const unavailable = fields.filter((field) => field.supported === false);
    return h(
      Fragment,
      null,
      h('h2', null, 'Validation'),
      h(
        'p',
        { className: 'rw-intro' },
        'Review planned writes and open a field comparison to inspect existing and incoming values.'
      ),
      h(Stats, {
        items: [
          ['Create', plan.counts.create],
          ['Update', plan.counts.update],
          ['Skip', plan.counts.skip],
          ['Blocked', plan.blocked],
          ['Live updates', plan.live]
        ]
      }),
      plan.blocked > 0 &&
        h(
          Note,
          { warning: true },
          'Resolve the blocked rows and validate again. Correct source values by replacing the CSV or adjust the field mappings.'
        ),
      unavailable.length > 0 &&
        h(
          'details',
          { className: 'rw-unsupported' },
          h('summary', null, 'Unavailable destination fields (' + unavailable.length + ')'),
          h(
            'ul',
            null,
            unavailable.map((f) => h('li', { key: f.key }, f.label + ' (' + f.key + ') · ' + (f.reason || f.type)))
          )
        ),
      h(
        Field,
        { name: 'Filter validation' },
        h(Select, {
          name: 'Filter validation',
          value: filter,
          onChange: (v) => {
            setFilter(v);
            setPage(0);
          },
          options: [
            ['all', 'All rows'],
            ['errors', 'Errors'],
            ['warnings', 'Warnings']
          ]
        })
      ),
      h(
        Table,
        { name: 'Validation results', headers: ['CSV row', 'Record', 'Planned action', 'Field changes', 'Validation'] },
        h(
          'tbody',
          null,
          visible.map((row) =>
              h(
                'tr',
                { key: row.row },
                h('th', { scope: 'row' }, row.row),
                h(
                  'td',
                  null,
                  row.slug || '—',
                  row.id > 0 && h('small', null, '#' + row.id),
                  row.status && h('small', null, row.status)
                ),
                h('td', null, row.action || 'Blocked'),
                h('td', null, h(Changes, { changes: row.changes })),
                h(
                  'td',
                  null,
                  ...(row.errors || []).map((m, i) => h('p', { className: 'rw-invalid', key: 'e' + i }, 'Error · ' + m)),
                  ...(row.warnings || []).map((m, i) =>
                    h('p', { className: 'rw-attention', key: 'w' + i }, 'Warning · ' + m)
                  ),
                  !row.errors?.length && !row.warnings?.length && 'Ready'
                )
              )
            ),
          !rows.length && h('tr', null, h('td', { colSpan: 5 }, 'No rows match this filter.'))
        )
      ),
      h(Pagination, { total: rows.length, page, change: setPage }),
      h(
        Actions,
        null,
        h(Button, { onClick: edit }, 'Edit mappings'),
        h(Button, { primary: true, onClick: next, disabled: !!plan.blocked }, 'Continue to import')
      )
    );
  }

  function Results({ state, editUrl, downloadReport, historyUrl, reset, busy, packageOpen }) {
    const [page, setPage] = useState(0);
    const [filter, setFilter] = useState('all');
    const rows = (state.results || []).slice();
    if (state.pending)
      rows.push({
        ...state.pending,
        status: 'uncertain',
        message: 'Inspect the record and the saved snapshot before retrying.'
      });
    const visibleRows = filter === 'all' ? rows : rows.filter((receipt) => receipt.status === filter);
    function link(id) {
      const url = new URL(editUrl, window.location.href);
      url.searchParams.set('post', String(id));
      url.searchParams.set('action', 'edit');
      return url.href;
    }
    return h(
      Fragment,
      null,
      h('h2', null, state.done && !state.stopped ? 'Import complete' : 'Import stopped'),
      h(ExecutionSummary, { state, total: state.total, showActivity: false }),
      state.pending &&
        h(
          Note,
          { warning: true },
          'The outcome of row ' +
            state.pending.row +
            ' is uncertain. Review the saved snapshot and the record before retrying.'
        ),
      h('div', { className: 'rw-receipt-tools' },
        h('h3', null, 'Row results'),
        h(Field, { name: 'Filter results' }, h(Select, {
          name: 'Filter results', value: filter,
          onChange: (next) => { setFilter(next); setPage(0); },
          options: [
            ['all', 'All results'], ['created', 'Created'], ['updated', 'Updated'], ['skipped', 'Skipped'],
            ['error', 'Errors'], ...(state.pending ? [['uncertain', 'Uncertain']] : [])
          ]
        }))),
      h(
        Table,
        { name: 'Import results', headers: ['CSV row', 'Record', 'Result', 'Details'] },
        h(
          'tbody',
          null,
          visibleRows
            .slice(page * pageSize, (page + 1) * pageSize)
            .map((r) =>
              h(
                'tr',
                { key: r.row },
                h('th', { scope: 'row' }, r.row),
                h(
                  'td',
                  null,
                  editUrl && Number(r.id) > 0 && ['updated', 'created'].includes(r.status)
                    ? h('a', { href: link(r.id) }, r.slug || 'Record #' + r.id)
                    : r.slug || '—'
                ),
                h('td', null, h('span', { className: 'rw-receipt-status', 'data-status': r.status }, r.status)),
                h('td', null, r.message || (r.can_rollback ? 'Restore available in history' : '—'))
              )
            ),
          !visibleRows.length && h('tr', null, h('td', { colSpan: 4 }, 'No records match this filter.'))
        )
      ),
      h(Pagination, { total: visibleRows.length, page, change: setPage }),
      h(
        Note,
        null,
        'Import History keeps the recorded outcomes and available recovery snapshots. ',
        h('a', { href: historyUrl }, 'Open Import History')
      ),
      h(
        Actions,
        null,
        h(Button, { onClick: () => downloadReport(rows), disabled: !rows.length }, 'Download report'),
        h(Button, { onClick: reset, primary: true, disabled: busy }, packageOpen ? 'Return to package records' : 'Start another import')
      )
    );
  }

  function ExecutionSummary({ state, total, showActivity = true }) {
    const receipts = state?.results || [];
    const processed = state?.cursor || 0;
    const counts = { created: 0, updated: 0, skipped: 0, error: 0 };
    for (const receipt of receipts) {
      if (Object.hasOwn(counts, receipt.status)) counts[receipt.status]++;
    }
    const percent = total ? Math.floor(processed / total * 100) : 0;
    return h(Fragment, null,
      h('div', { className: 'rw-run-summary' },
        h('div', { className: 'rw-run-line' },
          h('strong', null, percent + '%'),
          h('p', { role: 'status' }, processed + ' of ' + total + ' records processed')
        ),
        h('progress', { className: 'rw-progress', 'aria-label': 'Import progress', max: Math.max(1, total), value: processed }),
        h(Stats, { items: [['Processed', processed], ['Created', counts.created], ['Updated', counts.updated],
          ['Skipped', counts.skipped], ['Errors', counts.error]] })
      ),
      showActivity && h('section', { className: 'rw-activity', 'aria-label': 'Recent row activity' },
        h('h3', null, 'Recent row activity'),
        receipts.length ? h('ol', null, receipts.slice(-5).reverse().map((receipt) =>
          h('li', { key: receipt.row },
            h('span', { className: 'rw-receipt-row' }, 'Row ' + receipt.row),
            h('span', { className: 'rw-receipt-status', 'data-status': receipt.status }, receipt.status),
            h('span', null, receipt.slug || (receipt.id ? 'Record #' + receipt.id : '—')),
            receipt.message && h('small', null, receipt.message)
          ))) : h('p', null, 'Waiting for the first row result from WordPress.')
      )
    );
  }

  // Associate server-reported field errors with their mapping rows. General record errors stay in validation.
  function collectFieldErrors(rows, fields) {
    const errors = Object.create(null);
    const keys = new Set(fields.map((f) => f.key));
    for (const row of rows)
      for (const message of row.errors || []) {
        const separator = message.indexOf(': ');
        const prefix = separator > -1 ? message.slice(0, separator) : '';
        const suffix = /field (?:is empty|cannot be blank): ([\w:]+)\.?$|required field: ([\w:]+)\.?$/i.exec(message);
        const key = keys.has(prefix) ? prefix : suffix && (suffix[1] || suffix[2]);
        if (key && keys.has(key) && !errors[key]) errors[key] = 'Row ' + row.row + ' · ' + message;
      }
    return errors;
  }

  function Wizard({
    Heading,
    pods = [],
    advanced = false,
    preferences = {},
    initialPod = '',
    refreshPods,
    modeControl,
    api,
    downloadReport,
    historyUrl,
    editUrl
  }) {
    const system = window.RPI_CONFIG?.system || {};
    const inline = Math.min(4194304, system.maxUploadBytes ?? 4194304);
    const limits = { ...system, inline, stream: Math.min(67108864, system.streamUploadBytes ?? inline), streamFormats: system.streamFormats || [] };
    const [step, setStep] = useState(0);
    const [busy, setBusy] = useState('');
    const [error, setError] = useState('');
    const editToken = window.RPI_CONFIG.editImport || '';
    const [editor,setEditor] = useState(null);
    const [importName,setImportName] = useState('');
    const [editMessage,setEditMessage] = useState('');
    const savedMapping = useRef(null);
    const uploadAttempts=useRef(new Map());
    const [file, setFile] = useState(null);
    const [bundle,setBundle] = useState(null);
    const [source, setSource] = useState(null);
    const [delimiter, setDelimiter] = useState(preferences.delimiter || ',');
    const [workbook,setWorkbook] = useState({sheets:[],sheet:'',header:'1'});
    const [pod, setPod] = useState(initialPod || '');
    const [schema, setSchema] = useState(null);
    const [schemaLoading, setSchemaLoading] = useState(false);
    const [schemaAttempt, setSchemaAttempt] = useState(0);
    const [mode, setMode] = useState(preferences.mode || 'upsert');
    const [match, setMatch] = useState('post_name');
    const [preserve, setPreserve] = useState(preferences.preserveBlank !== false);
    const [separator, setSeparator] = useState(preferences.relationshipDelimiter || '|');
    const [mapping, setMapping] = useState({});
    const [rules, setRules] = useState([]);
    const [fieldErrors, setFieldErrors] = useState({});
    const [review, setReview] = useState(null);
    const reviewCheckpoint = useRef(null);
    const [approval, setApproval] = useState(false);
    const [allowLive, setAllowLive] = useState(false);
    const [token, setToken] = useState('');
    const [progress, setProgress] = useState(null);
    const [scheduleTime,setScheduleTime] = useState('');
    const [queueIntent,setQueueIntent] = useState(null);
    const working = useRef(false);
    const mounted = useRef(true);
    const panel = useRef(null);
    const previousStep = useRef(0);

    useEffect(() => {
      mounted.current = true;
      return () => {
        mounted.current = false;
      };
    }, []);
    async function openEditor() {
      const saved=await api('edit-import',{body:{action:'open',token:editToken}});
      if (!mounted.current) return;
      setEditor(saved);
      setImportName(saved.name || '');
      setPod(saved.pod);
      savedMapping.current=saved.configuration ? {pod:saved.pod,...saved.configuration} : null;
      const opts=saved.configuration?.options || {mode:'update'};
      setMode(opts.mode); setMatch(opts.match_by || 'post_name');
      setPreserve(opts.preserve_blank!==false); setSeparator(opts.relationship_delimiter || '|');
      setRules(opts.rules || []);
      if (saved.source) { setSource(saved.source); go(1); }
      setEditMessage(saved.status==='running' ? 'Stop the active job to change its configuration.' :
        !saved.configuration ? 'This earlier import has no saved assignments. Review the mappings for the replacement run.' :
        saved.source?.schema_only ? 'Edit the saved columns here. Attach a source file before running a new review.' :
        !saved.source ? 'Attach a source file to edit the saved mapping.' : 'Review the saved configuration before running a revision.');
    }
    useEffect(()=>{
      if (editToken) run('Opening saved import…',openEditor);
    },[editToken]);
    function saveEdit(action) {
      run('Saving import changes…',async()=>{
        const result=await api('edit-import',{body:{...(action==='save'?configuration():{}),
          action,token:editToken,revision:editor.revision,name:importName.trim()}});
        const nextPod=action==='save' ? pod : editor.pod;
        if (action==='save') savedMapping.current={pod:nextPod,...result.configuration};
        setEditor({...editor,pod:nextPod,configuration:result.configuration,revision:result.revision,name:result.name});
        setImportName(result.name);
        setEditMessage(action==='save'?'Import settings saved.':'Import name saved.');
        clearReview();
      });
    }
    useEffect(() => {
      if (step !== previousStep.current) panel.current?.focus();
      previousStep.current = step;
    }, [step]);
    useEffect(() => {
      if (!source || !pod) return;
      let active = true;
      setSchemaLoading(true);
      setError('');
      api('schema', { query: { pod, source: source.token } })
        .then((response) => {
          if (!active) return;
          if (!Array.isArray(response.schema) || !response.mapping) throw new Error('Field definitions could not be read.');
          setSchema(response);
          const saved=savedMapping.current;
          if (saved && saved.pod===pod) {
            const fields=new Map(response.schema.map(f=>[f.key,f]));
            const assignments={};
            let unavailable=false;
            for (const [key,value] of Object.entries(saved.mapping)) {
              const f=fields.get(key);
              const shape=f && [f.group,f.type,f.target || '',!!f.multiple];
              if (f && f.supported!==false && (!value || source.headers.includes(value)) &&
                  JSON.stringify(shape)===JSON.stringify(saved.types[key])) assignments[key]=value;
              else unavailable=true;
            }
            setMapping(assignments);
            if (unavailable) setEditMessage('Some saved fields or source columns changed. Review their assignments.');
          } else setMapping({ ...response.mapping });
        })
        .catch((problem) => {
          if (active) setError(problem.message || 'Field discovery failed.');
        })
        .finally(() => {
          if (active) setSchemaLoading(false);
        });
      return () => {
        active = false;
      };
    }, [api, pod, source, schemaAttempt]);

    function run(label, work) {
      if (working.current) return;
      working.current = true;
      setError('');
      setBusy(label);
      Promise.resolve()
        .then(work)
        .catch((problem) => {
          if (mounted.current) setError(problem.message || 'WordPress could not finish this request.');
        })
        .finally(() => {
          working.current = false;
          if (mounted.current) setBusy('');
        });
    }
    function clearReview() {
      reviewCheckpoint.current=null;
      setReview(null);
      setApproval(false);
      setAllowLive(false);
    }
    function go(to) {
      setError('');
      setStep(to);
    }
    function chooseFile(files) {
      setWorkbook({sheets:[],sheet:'',header:'1'});
      if (!files?.length) return;
      setFile(null);
      let issue = '';
      const extension = /\.([a-z0-9]+)$/i.exec(files[0].name)?.[1].toLowerCase();
      const maxBytes = limits.streamFormats.includes(extension) || /\.pods\.zip$/i.test(files[0].name) ? limits.stream : limits.inline;
      if (files.length !== 1 || !sourceFormats().includes(extension)) issue = 'Choose one supported data file.';
      else if (!files[0].size) issue = 'The file is empty. Choose a file containing headers and records.';
      else if (files[0].size > maxBytes)
        issue = 'This file exceeds ' + bytesLabel(maxBytes) + ' for this format. Split the data into smaller files.';
      setError(issue);
      if (!issue) setFile(files[0]);
    }
    function acceptSource(csv) {
      if (!csv.token || !Array.isArray(csv.headers) || !Array.isArray(csv.sample))
        throw new Error('The server did not return a valid source preview.');
      if (!editToken) setRules([]);
      setSource(csv);
      setFile(null);
    }
    function fetchFeed(connection) {
      run('Reading connected feed…', async () => {
        acceptSource(await api('remote',{body:{connection,delimiter}}));
      });
    }
    async function transferFile(partBytes) {
      const parts=[];
      for (let start=0;start<file.size;start+=partBytes) {
        if (!mounted.current) return;
        parts.push(await partDigest(await file.slice(start,start+partBytes).arrayBuffer()));
      }
      const {handle,next}=await api('upload-begin',{body:{name:file.name,bytes:file.size,delimiter,parts}});
      if (!/^[a-f0-9]{40}$/.test(handle) || !Number.isInteger(next) || next<0 || next>parts.length) throw new Error('WordPress returned invalid upload progress.');
      const key='redux-importer/transfer/'+handle;
      let attempt=uploadAttempts.current.get(key);
      try { attempt=attempt || sessionStorage.getItem(key); } catch (_) {}
      if (!/^[a-f0-9]{32}$/.test(attempt || '')) attempt=hexBytes(crypto.getRandomValues(new Uint8Array(16)));
      uploadAttempts.current.set(key,attempt);
      try { sessionStorage.setItem(key,attempt); } catch (_) {}
      let part=next;
      while (part<parts.length) {
        if (!mounted.current) return;
        setBusy('Uploading part '+(part+1)+' of '+parts.length+'…');
        const reply=await api('upload-part',{query:{handle,part},body:file.slice(part*partBytes,(part+1)*partBytes)});
        if (!Number.isInteger(reply.next) || reply.next<=part || reply.next>parts.length) throw new Error('WordPress did not acknowledge the uploaded part.');
        part=reply.next;
      }
      if (!mounted.current) return;
      setBusy('Verifying uploaded file…');
      const preview=await api('upload-finish',{body:{handle,attempt}});
      if (!mounted.current) return;
      acceptSource(preview);
      uploadAttempts.current.delete(key);
      try { sessionStorage.removeItem(key); } catch (_) {}
    }
    async function isDefinitionFile(file) {
      for (let offset=0;offset<file.size;offset+=65536) {
        const bytes=new Uint8Array(await file.slice(offset,offset+65536).arrayBuffer());
        const start=offset===0 && bytes[0]===239 && bytes[1]===187 && bytes[2]===191 ? 3 : 0;
        for (let i=start;i<bytes.length;i++) {
          if (![9,10,13,32].includes(bytes[i])) return bytes[i]===123;
        }
      }
      return false;
    }
    function upload() {
      run('Reading source file…', async () => {
        const extension=file.name.split('.').pop().toLowerCase();
        const canTransfer=system.uploadPartBytes>0 && file.size>system.uploadPartBytes && limits.streamFormats.includes(extension);
        const definition=canTransfer && extension==='json' && await isDefinitionFile(file);
        if (definition && file.size>limits.inline) throw new Error('A native Pods JSON definition must fit within '+bytesLabel(limits.inline)+'.');
        if (canTransfer && !definition) {
          try { await transferFile(system.uploadPartBytes); }
          catch (problem) {
            if (problem.status===400 || problem.status===403) throw problem;
            throw new Error((problem.message || 'Upload interrupted.')+' Select the same file and choose Upload and preview to resume.');
          }
          return;
        }
        const body = new FormData();
        body.append('file', file);
        body.append('delimiter', delimiter);
        if (/\.xlsx$/i.test(file.name)) {
          body.append('worksheet',workbook.sheet);
          body.append('header_row',workbook.header);
        }
        const csv = await api('upload', { body });
        if (csv.package) {
          setBundle(csv);setFile(null);setSource(null);
        } else if (Array.isArray(csv.worksheets) && csv.worksheets.length) {
          setWorkbook({...workbook,sheets:csv.worksheets,sheet:''});
        } else acceptSource(csv);
      });
    }
    function preparePackage() {
      run('Preparing Pod definitions…',async()=>{
        const prepared=await api('prepare-package',{body:{package:bundle.package,confirm:true}});
        setBundle({...bundle,ready:prepared.ready});
        refreshPods?.();
      });
    }
    function reviewPackageMedia(parent) {
      run('Checking Media Library files…',async()=>{
        const mediaReview=await api('package-media',{body:{package:bundle.package,action:'review',parent}});
        setBundle(previous=>({...previous,mediaReview}));
      });
    }
    function applyPackageMedia() {
      run('Restoring verified media…',async()=>{
        let progress=bundle.mediaReview;
        while (!progress.done && mounted.current) {
          const result=await api('package-media',{body:{package:bundle.package,action:'apply',review:progress.review,cursor:progress.cursor,confirm:true}});
          if (result.review!==progress.review || !Number.isInteger(result.cursor) || result.cursor<=progress.cursor || result.cursor>progress.rows.length) {
            throw new Error('WordPress returned invalid media progress. Review the Media Library changes again.');
          }
          progress=result;
          setBundle(previous=>({...previous,mediaReview:result}));
          setBusy('Verified '+result.cursor+' of '+result.rows.length+' media files…');
        }
      });
    }
    function selectPackageRecords(type,phase) {
      run('Opening package records…',async()=>{
        const selected=await api('package-source',{body:{package:bundle.package,pod:type,phase}});
        setToken('');setProgress(null);setRules([]);setSeparator('|');setPreserve(true);
        choosePod(type);
        acceptSource(selected);
        if (phase==='relationships') setMode('update');
        go(phase==='relationships'?2:1);
      });
    }
    function resetSource() {
      run('Closing import session…', async () => {
        if (source) await api('discard', { body: { token: source.token } });
        setSource(null);
        setFile(null);
        setPod(editor?.pod || '');
        setSchema(null);
        setSchemaLoading(false);
        setMapping({});
        setFieldErrors({});
        clearReview();
        setProgress(null);
        setToken('');
        setMode(editor?.configuration?.options?.mode || (editToken?'update':preferences.mode || 'upsert'));
        const opts=editor?.configuration?.options || {};
        setMatch(opts.match_by || 'post_name');
        setPreserve(opts.preserve_blank ?? (preferences.preserveBlank !== false));
        setSeparator(opts.relationship_delimiter || preferences.relationshipDelimiter || '|');
        setRules(opts.rules || []);
        setDelimiter(preferences.delimiter || ',');
        go(0);
      });
    }
    function choosePod(value) {
      setSchema(null);
      setSchemaLoading(!!value);
      setPod(value);
      setMatch('post_name');
      setMapping({});
      setFieldErrors({});
      clearReview();
      setError('');
    }
    function setField(key, value) {
      setMapping((previous) => ({ ...previous, [key]: value }));
      setFieldErrors((previous) => {
        const next = { ...previous };
        delete next[key];
        return next;
      });
      clearReview();
    }
    function configuration() {
      return {
        pod,
        ...(editToken && editor ? {revision_of:editToken,setup_revision:editor.revision} : {}),
        source: source.token,
        mapping: Object.fromEntries(Object.entries(mapping).filter(([, v]) => v !== '')),
        options: { mode, match_by: match, preserve_blank: preserve, relationship_delimiter: separator, rules }
      };
    }
    async function streamReview(config) {
      const key=JSON.stringify(config);
      if (reviewCheckpoint.current?.key!==key) reviewCheckpoint.current=null;
      const retained=reviewCheckpoint.current;
      const rows=retained?.rows || [];
      function invalidate(message) {
        reviewCheckpoint.current=null;
        throw new Error(message);
      }
      let values=[], page={}, summary=null;
      function sealPage() {
        if (!values.length) return;
        page.bytes=new TextEncoder().encode(JSON.stringify(values));
        page={};
        values=[];
      }
      try {
        const body={...config,preview_only:true,checkpoints:true};
        if (retained) body.resume=retained.checkpoint;
        await api('preflight-stream',{body,receive:record=>{
          if (record.kind==='error') invalidate(record.message || 'Validation stopped.');
          if (summary) invalidate('Validation continued after its summary.');
          if (record.kind==='summary') {
            summary=record.summary;
            return;
          }
          const data=record.row;
          if (record.kind!=='row' || data?.row!==rows.length+2 || !data.changes) invalidate('WordPress returned an incomplete validation row.');
          const {changes,...row}=data;
          row.comparison={block:page,index:values.length};
          values.push(changes);
          rows.push(row);
          if (record.checkpoint) {
            const {cursor,proof}=record.checkpoint;
            if (cursor!==rows.length || typeof proof!=='string' || !/^[0-9a-f]{64}$/.test(proof)) invalidate('Invalid validation checkpoint.');
            sealPage();
            reviewCheckpoint.current={key,rows,checkpoint:{cursor,proof}};
          }
          if (values.length===pageSize) sealPage();
          if (rows.length%pageSize===0) setBusy('Validated '+rows.length+' of '+source.count+' source rows…');
        }});
        if (!summary) throw new Error('WordPress did not finish validating this source. Validate again.');
        if (!summary.review_hash || summary.total!==rows.length || rows.length!==source.count) invalidate('The validation summary does not match the received rows. Validate again.');
        sealPage();
      } catch (error) {
        if ([400,403,404,409,410].includes(error.status)) reviewCheckpoint.current=null;
        if (reviewCheckpoint.current) {
          const cursor=reviewCheckpoint.current.checkpoint.cursor;
          rows.length=cursor;
          throw new Error('Validation stopped. '+cursor+' of '+source.count+' rows are retained in this tab. Resume validation to recheck them and continue.');
        }
        throw error;
      }
      reviewCheckpoint.current=null;
      return {...summary,rows};
    }
    function validate() {
      run('Validating rows…', async () => {
        setReview(null);setApproval(false);setAllowLive(false);
        const config = configuration();
        const stream = (source.streamed_source || source.count>pageSize) && typeof ReadableStream==='function' && typeof TextDecoder==='function' && typeof TextEncoder==='function';
        if (source.streamed_source && !stream) throw new Error('Review this file in a browser with streaming support, or split it into smaller files.');
        const plan = stream ? await streamReview(config) : await api('preflight', { body: { ...config, preview_only: true } });
        if (!plan.review_hash || !Array.isArray(plan.rows) || !plan.counts)
          throw new Error('Validation did not return a reviewable plan. Reload the importer and validate again.');
        setReview({ config, plan });
        setFieldErrors(collectFieldErrors(plan.rows, schema.schema));
        setApproval(false);
        setAllowLive(false);
        go(3);
      });
    }
    async function execute(job, start, total) {
      let cursor = start;
      let receipts = (progress?.results || []).slice(0,start);
      while (mounted.current) {
        const state = await api('execute', { body: { token: job, cursor, latest_only:true, confirm: true, allow_live: allowLive } });
        if (!mounted.current) return;
        if (
          !Array.isArray(state.results) ||
          !Number.isInteger(state.cursor) ||
          state.cursor < cursor ||
          state.cursor > total ||
          state.total !== total ||
          (state.done && state.cursor !== total)
        )
          throw new Error('WordPress returned inconsistent progress. Inspect Import History before continuing.');
        if (!state.done && !state.stopped && state.cursor === cursor)
          throw new Error('The next row has not been acknowledged. Check Import History before retrying.');
        if (Number.isInteger(state.result_offset)) {
          while (receipts.length<state.result_offset) {
            const offset=receipts.length,limit=Math.min(100,state.result_offset-offset);
            const page=await api('history',{query:{token:job,offset,limit}});
            if (page.result_offset!==offset || page.results.length!==limit) throw new Error('A receipt is unavailable. Inspect Import History.');
            receipts=receipts.concat(page.results);
          }
          receipts=receipts.slice(0,state.result_offset).concat(state.results);
          if (receipts.length!==state.cursor) throw new Error('Incomplete row receipts. Inspect Import History.');
          state.results=receipts;
        }
        setProgress(state);
        if (state.done || state.stopped) {
          go(5);
          return;
        }
        cursor = state.cursor;
      }
    }
    async function admitBackground(intent) {
      await api('queue',{body:intent});
      window.location.assign(historyUrl);
    }
    function start(background = false,runAt = null) {
      if (!review || !approval || (review.plan.live && !allowLive) || review.plan.blocked || token) return;
      run('Import running…', async () => {
        let confirmed;
        try {
          confirmed = await api('preflight', { body: { ...review.config, review_hash: review.plan.review_hash, summary_only:true } });
          if (!confirmed.token || confirmed.blocked || confirmed.live !== review.plan.live)
            throw new Error('The reviewed plan is no longer executable.');
        } catch (problem) {
          clearReview();
          setStep(2);
          throw new Error((problem.message || 'Confirmation failed.') + ' Run validation again before importing.');
        }
        setToken(confirmed.token);
        if (background) {
          const intent={token:confirmed.token,action:'start',confirm:true,allow_live:allowLive,...(runAt?{run_at:runAt}:{})};
          setQueueIntent(intent);
          await admitBackground(intent);
        } else {
          await execute(confirmed.token, 0, review.plan.rows.length);
        }
      });
    }
    const status = !!busy;
    const settingsChanged = (set) => (value) => {
      set(value);
      clearReview();
      setFieldErrors({});
    };
    const confirmation =
      review &&
      h(
        Fragment,
        null,
        h('h2', null, token ? 'Import progress' : 'Confirm import'),
        token
          ? h(
              Fragment,
              null,
              queueIntent ? h(Fragment,null,
                h('p',null,queueIntent.run_at ? 'Earliest start · '+new Date(queueIntent.run_at*1000).toLocaleString() : 'Background execution requested.'),
                !busy && h(Actions,null,
                  h(Button,{onClick:()=>run('Checking background job…',()=>admitBackground(queueIntent))},'Retry background request'),
                  h('a',{href:historyUrl},'Check Import History'),
                  h(Button,{onClick:()=>run('Stopping this request…',async()=>{
                    await api('discard',{body:{token}});
                    setToken(''); setQueueIntent(null); clearReview(); go(2);
                  })},'Stop request and review again'))) : h(Fragment,null,
              h(ExecutionSummary, { state: progress, total: review.plan.rows.length }),
              !busy &&
                h(
                  Note,
                  { warning: true },
                  'The last request may have reached WordPress. Retrying uses the same job and saved cursor. ',
                  h('a', { href: historyUrl }, 'Check Import History')
                ),
              h(
                Actions,
                null,
                progress?.results?.length > 0 &&
                  h(Button, { onClick: () => downloadReport(progress.results) }, 'Download report'),
                !busy &&
                  h(
                    Button,
                    {
                      onClick: () =>
                        run('Resuming import…', () => execute(token, progress?.cursor || 0, review.plan.rows.length)),
                      primary: true
                    },
                    'Retry from saved cursor'
                  )
              )
            ))
          : h(
              Fragment,
              null,
              h(Stats, {
                items: [
                  ['Create', review.plan.counts.create],
                  ['Update', review.plan.counts.update],
                  ['Skip', review.plan.counts.skip]
                ]
              }),
              h(
                'label',
                { className: 'rw-check' },
                h('input', {
                  type: 'checkbox',
                  checked: approval,
                  disabled: status,
                  onChange: (e) => setApproval(e.target.checked)
                }),
                'I have reviewed the validation results.'
              ),
              review.plan.live > 0 &&
                h(
                  'div',
                  { className: 'rw-consent' },
                  h(
                    'p',
                    null,
                    review.plan.live +
                      (review.plan.live === 1 ? ' live record requires' : ' live records require') +
                      ' explicit approval.'
                  ),
                  h(
                    'label',
                    { className: 'rw-check' },
                    h('input', {
                      type: 'checkbox',
                      checked: allowLive,
                      disabled: status,
                      onChange: (e) => setAllowLive(e.target.checked)
                    }),
                    'Allow changes to published, private or scheduled records.'
                  )
                ),
              h(
                Actions,
                null,
                h(
                  Button,
                  {
                    onClick: () => {
                      setApproval(false);
                      setAllowLive(false);
                      go(3);
                    },
                    disabled: status
                  },
                  'Back to validation'
                ),
                h(
                  Button,
                  { primary: true, onClick: () => start(), disabled: status || !approval || (review.plan.live > 0 && !allowLive) },
                  'Start import'
                ),
                h(Button, {onClick: () => start(true), disabled: status || !approval || (review.plan.live > 0 && !allowLive)}, 'Run in background')
              ),
              h('details',{className:'rpi-details'},
                h('summary',null,'Schedule this import'),
                h(Field,{name:'Earliest start',help:'Times use '+Intl.DateTimeFormat().resolvedOptions().timeZone+'. WordPress starts the job on the next available cron run.'},
                  h('input',{type:'datetime-local','aria-label':'Earliest start',value:scheduleTime,disabled:status,onChange:e=>setScheduleTime(e.target.value)})),
                h(Button,{onClick:()=>start(true,Math.floor(new Date(scheduleTime).getTime()/1000)),
                  disabled:status || !approval || (review.plan.live>0 && !allowLive) || !(new Date(scheduleTime).getTime()>Date.now())},'Schedule import'))
            )
      );
    let content;
    switch (step) {
      case 0:
        content = bundle && !source ? h(PackageReview,{bundle,busy:status,prepare:preparePackage,select:selectPackageRecords,reviewMedia:reviewPackageMedia,applyMedia:applyPackageMedia,
          close:()=>{setBundle(null);setFile(null);setError('');}}) : h(Upload, {
          modeControl,
          advanced,
          source,
          busy: status,
          file,
          chooseFile,
          delimiter,
          setDelimiter,
          workbook, setWorkbook, upload, fetchFeed,
          replace: resetSource,
          next: () => go(1),
          limits
        });
        break;
      case 1:
        content = h(Configure, {
          packageScope:source?.package_scope,
          pods,
          pod,
          choosePod,
          schema,
          loading: schemaLoading,
          retry: () => setSchemaAttempt((n) => n + 1),
          mode,
          setMode: settingsChanged(setMode),
          match,
          setMatch: settingsChanged(setMatch),
          preserve,
          setPreserve: settingsChanged(setPreserve),
          separator,
          setSeparator: settingsChanged(setSeparator),
          advanced,
          next: () => go(2),
          back: () => go(0),
          busy: status
        });
        break;
      case 2:
        content = h(Mapping, {
          pod, run, api, options:configuration().options,
          changeRules: settingsChanged(setRules),
          applyPreset: (assignments, opts) => {
            setMapping(assignments);
            setMode(opts.mode);
            setMatch(opts.match_by);
            setPreserve(opts.preserve_blank);
            setSeparator(opts.relationship_delimiter);
            setRules(opts.rules || []);
            setFieldErrors({});
            clearReview();
          },
          applyTemplate: (assignments) => {
            setMapping(assignments);
            setFieldErrors({});
            clearReview();
          },
          schema,
          source,
          mapping,
          setField,
          reset: () => {
            setMapping({ ...schema.mapping });
            setFieldErrors({});
            clearReview();
          },
          match,
          issues: fieldErrors,
          busy: status,
          validate, validationLabel:reviewCheckpoint.current ? 'Resume validation' : 'Run validation',
          back: () => {
            clearReview();
            go(1);
          }
        });
        break;
      case 3:
        content = h(Validation, {
          plan: review.plan,
          fields: schema.schema,
          edit: () => {
            clearReview();
            go(2);
          },
          next: () => go(4)
        });
        break;
      case 4:
        content = confirmation;
        break;
      case 5:
        content = h(Results, { packageOpen:!!bundle, state: progress, editUrl, downloadReport, historyUrl, reset: resetSource, busy: status });
        break;
    }
    if ((step===1 || step===2) && source?.package_scope?.phase==='relationships') {
      const fields=Object.keys(source.package_scope.fields);
      content=h(Fragment,null,h('h2',null,'Review circular relationships'),
        h('p',null,'Update existing '+pod+' records by slug. Blank cells preserve the current selection.'),
        fields.map(key=>h('label',{key,className:'rw-check'},h('input',{type:'checkbox',checked:mapping[key]===key,
          disabled:status || !schema,onChange:event=>setField(key,event.target.checked?key:'')}),' '+key)),
        h(Actions,null,h(Button,{disabled:status,onClick:resetSource},bundle?'Back to package':'Back to source'),
          h(Button,{primary:true,disabled:status || !schema || !fields.some(key=>mapping[key]===key),onClick:validate},reviewCheckpoint.current?'Resume validation':'Run validation')));
    }
    return h(
      'div',
      { className: 'rpi-wizard' },
      step === 0 && !source
        ? h(Heading, {title:'Import & update data', illustration:true,
            description:'Bring your data into WordPress. Map columns to Pods fields and review every change before importing.'},
            h('a', {href:window.RPI_CONFIG.urls.explorer}, 'Explore Pods fields', h('span', {'aria-hidden':true}, ' →')))
        : h(Heading, {title:'Import & update data', compact:true}),
      h(
        'ol',
        { 'aria-label': 'Import steps', className: 'rw-steps' },
        stages.map((stage, i) =>
          h(
            'li',
            { key: stage, 'aria-current': i === step ? 'step' : undefined, className: i < step ? 'rw-visited' : undefined },
            h('span', { className: 'rw-step-number', 'aria-hidden': true }, i < step ? '✓' : String(i + 1).padStart(2, '0')),
            i < step && h('span', { className: 'rpi-sr' }, 'Completed step ' + (i + 1) + '. '),
            h('span', null, stage)
          )
        )
      ),
      source && h(SourceContext, { source, destination: pods.find((item) => item.name === pod) }),
      h(
        'section',
        { className: 'rpi-panel rw-panel' + (step === 0 ? ' rw-upload-panel' : ''), ref: panel, tabIndex: -1, 'aria-label': stages[step] },
        error && h('div', { className: 'rw-error', role: 'alert' }, error),
        busy && h('p', { className: 'rw-busy', role: 'status' }, busy),
        editToken && editor && h('section',{className:'rpi-section','aria-label':'Edit import'},
          h('h2',null,'Edit import'),
          h(Field,{name:'Import name'},h('input',{'aria-label':'Import name',value:importName,maxLength:160,disabled:status,onChange:e=>setImportName(e.target.value)})),
          h(Actions,null,
            h(Button,{onClick:()=>saveEdit('rename'),disabled:status || !importName.trim() || importName===editor.name},'Save name'),
            editor.status==='running' && h(Button,{disabled:status,onClick:()=>run('Stopping import…',async()=>{
              await api('discard',{body:{token:editToken}}); await openEditor();
            })},'Stop job and edit configuration'),
            source?.schema_only && h(Button,{disabled:status,onClick:resetSource},'Attach source file'),
            step===2 && h(Button,{onClick:()=>saveEdit('save'),disabled:status || !schema},'Save import settings')),
          editMessage && h('p',{role:'status'},editMessage)),
        (!editToken || (editor && editor.status!=='running')) && content
      )
    );
  }

  window.RPIWizard = Wizard;
})();
