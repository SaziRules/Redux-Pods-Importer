/* Synthetic REST service for the test harness only. The plugin ZIP excludes this file. */
window.installFixture = function installFixture(root, section, advanced = false) {
  const pods = [
    { name: 'lab_course', label: 'Courses', storage: 'meta' },
    { name: 'lab_campus', label: 'Campuses', storage: 'meta' },
    ...['Lectures', 'Studios', 'Materials', 'Artists', 'Galleries', 'Collections', 'Venues', 'Seasons'].map(
      (label) => ({
        name: 'lab_' + label.toLowerCase(),
        label,
        storage: 'meta'
      })
    )
  ];
  const groups = [
    'Course details',
    'Editorial',
    'Registration',
    'Scheduling',
    'Learning outcomes',
    'Programme links',
    'Delivery'
  ];
  const field = (key, label, type, group, extra = {}) => ({ key, label, type, group, supported: true, ...extra });
  const fields = [
    field('post_name', 'Post slug', 'slug', 'Core'),
    field('post_id', 'Post ID', 'id', 'Identity'),
    field('heading', 'Course heading', 'text', 'Pods', { group_label: 'Course details', required: true }),
    field('ambiguous', 'Alternate heading', 'text', 'Pods', { group_label: 'Course details' }),
    field('parent', 'Parent course', 'pick', 'Pods', { group_label: 'Programme links', target: 'lab_course' }),
    field('locked', 'Restricted field', 'file', 'Pods', {
      group_label: 'Editorial',
      supported: false,
      reason: 'Unsupported field type.'
    }),
    field('seo_description', 'SEO description', 'text', 'SEO')
  ];
  for (let i = 1; i <= 129; i++) {
    fields.push(
      field('detail_' + i, 'Course detail ' + i, 'text', 'Pods', { group_label: groups[i % groups.length] })
    );
  }
  const tokens = ['source-fixture', 'approved-fixture', 'job-fixture'];
  const [source, plan, saved] = tokens;
  const urls = {};
  for (const name of ['dashboard', 'import', 'explorer', 'settings', 'status', 'history']) {
    urls[name] =
      location.origin +
      '/wp-admin/admin.php?page=' +
      (name === 'dashboard' ? 'redux-pods-importer' : 'redux-pods-importer-' + name);
  }
  const preferences = { advanced, mode: 'upsert', preserveBlank: true, delimiter: ',', relationshipDelimiter: '|' };
  window.RPI_CONFIG = {
    nonce: 'test-nonce',
    root,
    version: window.fixtureVersion,
    section,
    editImport: window.fixtureEditImport ? saved : '',
    urls,
    wpAdmin: location.origin + '/wp-admin/',
    packageUrl:location.origin+'/wp-admin/admin-post.php',packageNonce:'test-package-nonce',
    adminEdit: location.origin + '/wp-admin/post.php',
    logo: window.fixtureLogo,
    preferences,
    initialPod: '',
    system: {
      wordpress: '7.2',
      php: '8.2.29',
      pods: '3.3.9.2',
      yoast: '29.0',
      remoteSources: [{id:'inventory',label:'Inventory feed',format:'json'}],
      sourceFormats: ['csv','tsv','txt','zip','xlsx','json'],
      maxRows: 1000,
      maxColumns: 200,
      maxCells: 50000,
      streamUploadBytes: 8388608, streamFormats: ['csv','tsv','txt','json','jsonl','ndjson'], uploadPartBytes:262144, streamRows: 20000, streamCells: 500000,
      maxUploadBytes: 4194304
    }
  };
  const calls = [];
  const record = {
    row: 2,
    id: 24,
    slug: 'course-one',
    status: 'updated',
    message: '+2 "credits"',
    can_rollback: true,
    rolled_back: false
  };
  const created = {...record, row:4, id:26, slug:'new-draft', status:'created', message:''};
  const job = {
    token: saved,
    pod: 'lab_course',
    status: 'completed',
    started: 1781193600,
    updated: 1781193610,
    live: 1,
    total: 1,
    cursor: 1,
    results: [record],
    pending: null
  };
  if (window.fixtureRollbackPage) Object.assign(job,{cursor:3,total:3,results:[record,{...record,row:3,slug:'recent-edit'},created]});
  const interrupted = {...job,token:'pending-update',status:'interrupted',cursor:0,results:[],
    pending:{operation:'import',row:2,id:record.id,slug:record.slug}};
  const mixed = {...interrupted,token:'partial-update',name:'Partial native update'};
  const failed = {...job,token:'failed-update',name:'Failed native update',status:'stopped',
    results:[{...record,status:'error',may_review_recovery:true,rolled_back:false,can_rollback:false,message:'Site save hook failed.'}]};
  const pendingDraft = {...interrupted,token:'pending-create',name:'Pending created draft',total:2,background:true,
    pending:{operation:'import',row:2,id:0,slug:'new-course'}};
  const suggestions = { post_name: 'slug', heading: 'headline' };
  const details = {
    post_name: { column: 'slug', confidence: 'suggested', reason: 'Recognized alias.' },
    heading: { column: 'headline', confidence: 'suggested', reason: 'Field label.' },
    ambiguous: { column: null, confidence: 'none', reason: 'Ambiguous match. Choose a source column manually.' }
  };
  const sample = [
    { slug: 'course-one', headline: 'Introduction to ceramics', alternative: '<em>Studio practice</em>' },
    { slug: 'course-two', headline: 'Advanced ceramics', alternative: 'Wheel techniques' }
  ];
  let previewHash = '';
  let rejectSourceCleanup = true;
  let rejectApproval = true;
  let interruptImport = true;
  const ok = (payload) => ({ ok: true, status: 200, json: async () => payload });
  const fail = (status, message) => ({ ok: false, status, json: async () => ({ message }) });
  let savedPreset = null;
  let exportPreset = null;
  let deletedJob=false;
  let editRevision=1;
  let editedName='Original import';
  window.fetch = async (value, opts) => {
    const url = new URL(value, location.href);
    if (url.href===window.RPI_CONFIG.packageUrl && opts.credentials==='same-origin' && opts.method==='POST' &&
        opts.body.get('action')==='rpi_download_package' && opts.body.get('nonce')==='test-package-nonce' && opts.body.get('token')===saved) {
      let done=false;
      return {ok:true,headers:{get:()=>'application/zip'},body:{getReader:()=>({
        read:async()=>{if(done)return {done:true};done=true;return {done:false,value:new Uint8Array([80,75,3,4])};},
        cancel:async()=>{},releaseLock:()=>{}
      })}};
    }
    if (
      url.origin !== location.origin ||
      opts.credentials !== 'same-origin' ||
      opts.headers['X-WP-Nonce'] !== 'test-nonce'
    ) {
      throw Error('Unexpected request destination or authentication');
    }
    const route = (url.searchParams.get('rest_route') || url.pathname).split('/').pop();
    const json = typeof opts.body === 'string' ? JSON.parse(opts.body) : {};
    calls.push({ route, json, query: Object.fromEntries(url.searchParams) });
    if (window.fixtureNativePackage) {
      if (route==='upload' && opts.body.get('file').name==='native.json') return ok({package:'definitions',datasets:[],media:[],
        definitions:[{name:'lab_course',label:'Course',fields:['instructor','unused_field'],exists:false}]});
      if (route==='prepare-package' && json.package==='definitions' && json.confirm===true) return ok({ready:true});
    }
    if (window.fixturePackageMedia) {
      if (route==='upload' && opts.body.get('file').name==='album.pods.zip') return ok({
        package:'album-package',primary:'lab_album',definitions:[{name:'lab_album',label:'Album',fields:['gallery'],exists:false}],
        datasets:[{pod:'lab_album',count:1,requires:[]}],media:[{name:'cover.png',bytes:200},{name:'photo.png',bytes:1000}]});
      if (route==='prepare-package' && json.confirm) return ok({ready:true});
      if (route==='package-media') {
        const rows=[{key:'a',action:'reuse',name:'cover.png',parent_title:'Original post',parent:2},
          {key:'b',action:'create',name:'photo.png',parent_title:'Selected post',parent:37}];
        const review={review:'media-review',parent:37,rows,cursor:0,results:[],done:false};
        if (json.action==='review' && json.parent===37) return ok(review);
        if (json.action==='apply' && json.confirm && json.review===review.review && [0,1].includes(json.cursor)) {
          return ok({...review,cursor:json.cursor+1,results:rows.slice(0,json.cursor+1),done:json.cursor===1});
        }
        throw Error('Unexpected media approval or parent');
      }
    }
    if (window.fixtureCycles) {
      if (route==='upload' && opts.body.get('file').name==='circular.pods.zip') return ok({
        package:'cycle-package',primary:'lab_course',definitions:[{name:'lab_course',label:'Courses',fields:['parent'],exists:false}],
        datasets:[{pod:'lab_course',count:2,requires:[],deferred:['parent'],requires_existing:[]}]});
      if (route==='prepare-package' && json.confirm) return ok({ready:true});
      if (route==='package-source' && json.phase==='relationships') return ok({token:'cycle-source',headers:['post_name','parent'],
        count:2,sample:[{post_name:'course-one',parent:'slug:course-two'}],package_scope:{phase:'relationships',pod:'lab_course',fields:{parent:'lab_course'}}});
      if (route==='schema' && url.searchParams.get('source')==='cycle-source') return ok({
        schema:fields.filter(f=>['post_name','parent'].includes(f.key)),mapping:{post_name:'post_name',parent:'parent'},mapping_details:{}});
      if (route==='preflight' && json.source==='cycle-source') return ok({rows:[],counts:{create:0,update:0,skip:0},blocked:0,live:0,total:0,review_hash:'cycle-review'});
    }
    if (route === 'pods') return ok(pods);
    if (route === 'schema') {
      if (!pods.some((pod) => pod.name === url.searchParams.get('pod'))) throw Error('Unknown Pod');
      if (url.searchParams.has('source'))
        return ok({ schema: fields, mapping: suggestions, mapping_details: details });
      return ok(url.searchParams.get('pod') === 'lab_course' ? fields : [fields[0]]);
    }
    if (route==='edit-import') {
      if (json.token!==saved) throw Error('Wrong import editor');
      const configuration={mapping:{post_name:'slug',heading:'alternative'},types:{post_name:['Core','slug','',false],heading:['Pods','text','',false]},
        options:{mode:'update',match_by:'post_name',preserve_blank:true,relationship_delimiter:'|',rules:[]}};
      if (json.action==='open') return ok({name:editedName,revision:editRevision,pod:'lab_course',configuration,status:'completed',
        source:{token:source,headers:Object.keys(sample[0]),...(window.fixtureEditHeaders ? {name:'Saved source columns',schema_only:true,sample:[],count:0} : {name:'courses.csv',sample,count:window.fixtureReviewStream ? 27 : 2})}});
      if (json.revision!==editRevision) throw Error('Stale import settings');
      if (json.action==='save' && (json.mapping.post_name!=='slug' || json.mapping.heading!=='alternative' || json.options.mode!=='update')) throw Error('Lost saved settings');
      editedName=json.name;
      return ok({revision:++editRevision,name:editedName,configuration});
    }
    if (route==='forget') {
      if (!json.confirm || json.token!==saved) throw Error('Incorrect delete request');
      deletedJob=true;
      return ok({forgotten:true});
    }
    if (route==='export-presets') {
      if (json.action==='save') exportPreset={id:'export-preset',revision:1,name:json.name,columns:json.columns,filter:json.filter,format:json.format};
      if (json.action==='load') return ok(exportPreset);
      if (json.action==='delete') {
        if (!json.confirm) throw Error('Unconfirmed export preset removal');
        exportPreset=null;
      }
      return ok({id:exportPreset?.id || '',presets:exportPreset?[exportPreset]:[]});
    }
    if (route === 'export') {
      if (json.pod !== 'lab_course' || json.filter.status !== 'draft') throw Error('Wrong export scope');
      const chunks={
        "csv": [
          "\"Headline\",\"post_title\",\"heading\"\r\n\"'=example, \"\"quoted\"\"\",\"course\",\"course\"\r\n",
          "\"second\",\"course\",\"course\"\r\n"
        ],
        "xml": [
          "<records><record><field name=\"Headline\">first</field></record>",
          "<record><field name=\"Headline\">second</field></record></records>"
        ],
        "json": [
          "[{\"Headline\":\"first\"}",
          ",{\"Headline\":\"second\"}]"
        ]
      };
      return ok({chunk:chunks[json.download_format][json.cursor?1:0],count:1,cursor:json.cursor?null:"next"});
    }
    if (route === 'remote') {
      if (json.connection!=='inventory') throw Error('Unexpected feed ID');
      return ok({token:'feed-fixture',name:'inventory.json',headers:Object.keys(sample[0]),sample,count:2,format:'json'});
    }
    if (route === 'upload') {
      if (opts.body.get('file')?.name==='catalog.xlsx') {
        if (!opts.body.get('worksheet')) return ok({format:'xlsx',worksheets:['Notes','Catalog']});
        if (opts.body.get('worksheet')!=='Catalog' || opts.body.get('header_row')!=='2') throw Error('Wrong worksheet selection');
        return ok({token:'sheet-fixture',headers:Object.keys(sample[0]),name:'catalog.xlsx',worksheet:'Catalog',header_row:2,sample,count:2});
      }
      if (opts.body.get('file')?.name !== 'courses.csv') throw Error('Expected a multipart CSV upload');
      return ok({ token: source, headers: Object.keys(sample[0]), name: 'courses.csv', sample, count: 2 });
    }
    if (route === 'presets') {
      if (json.action === 'save') savedPreset = {id:'fixture-preset', name:json.name, revision:1, mapping:json.mapping, options:json.options};
      if (json.action === 'load') return ok({mapping:savedPreset.mapping,options:savedPreset.options});
      if (json.action === 'delete') savedPreset = null;
      return ok({id:savedPreset?.id || '',presets:savedPreset ? [savedPreset] : []});
    }
    if (route==='preflight-stream' && window.fixtureReviewStream) {
      const attempt=calls.filter(call=>call.route==='preflight-stream').length;
      const records=Array.from({length:27},(_,i)=>({kind:'row',row:{row:i+2,slug:'course-'+i,id:i+2,action:'update',status:'draft',
        errors:[],warnings:i===26 ? ['Fixture warning.'] : [],changes:{heading:{before:'Original '+i,after:'Après '+i}}}}));
      const checkpoint={cursor:25,proof:'3'.repeat(64)};
      if (!json.checkpoints) throw Error('Checkpointed review expected');
      if (attempt===2 || attempt===4) {
        if (json.resume?.cursor!==25 || json.resume?.proof!==checkpoint.proof) throw Error('Missing retained checkpoint');
        records.splice(0,25);
      } else {
        if (json.resume) throw Error('Unexpected retained checkpoint');
        records[24].checkpoint=checkpoint;
      }
      if (attempt===2) records[0].row.row=24;
      if (attempt===2 || attempt===4) records.push({kind:'summary',summary:{total:27,blocked:0,live:0,counts:{create:0,update:27,skip:0},review_hash:'fixture'}});
      const bytes=new TextEncoder().encode(records.map(r=>JSON.stringify(r)+'\n').join(''));
      let offset=0;
      return new Response(new ReadableStream({pull(controller){
        if (offset>=bytes.length) {controller.close();return;}
        const end=Math.min(bytes.length,offset+11);
        controller.enqueue(bytes.subarray(offset,end));
        offset=end;
      }}),{headers:{'Content-Type':'application/x-ndjson'}});
    }
    if (route === 'preflight') {
      if (json.pod !== 'lab_course' || json.source !== source)
        throw Error('Incorrect approved source or destination');
      const config = JSON.stringify([json.options, json.mapping, json.pod, json.source]);
      const rows = sample.map((row, i) => ({
        row: i + 2,
        slug: row.slug,
        id: 24 + i,
        action: 'update',
        status: i ? 'draft' : 'publish',
        errors: [],
        warnings: i ? [] : ['Published record.'],
        changes: { heading: { before: 'Original heading', after: row[json.mapping.heading] } }
      }));
      const review = { rows, blocked: 0, live: 1, counts: { create: 0, update: 2, skip: 0 } };
      if (json.mapping.parent) {
        rows[0].errors.push('parent: Relationship target could not be resolved.');
        rows[0].action = null;
        review.blocked = 1;
        review.counts.update = 1;
      }
      if (json.preview_only === true) {
        previewHash = config;
        return ok({ ...review, review_hash: 'review-fixture' });
      }
      if (json.review_hash !== 'review-fixture' || previewHash !== config) return fail(409, 'Review has changed.');
      if (rejectApproval) {
        rejectApproval = false;
        return fail(409, 'A reviewed value changed.');
      }
      return ok({ ...review, token: plan });
    }
    if (route==='queue' && json.token===pendingDraft.token) {
      if (json.action!=='continue' || json.cursor!==1 || !json.confirm || !json.allow_live) throw Error('Missing verified position or fresh live consent');
      pendingDraft.queue_state='queued';
      return ok(pendingDraft);
    }
    if (route==='queue' && window.fixtureSchedule) {
      if (!json.confirm || !json.allow_live || json.token!==plan || !Number.isInteger(json.run_at) || json.run_at*1000<=Date.now()) throw Error('Incorrect scheduled start');
      return fail(503,'Synthetic queue transport interruption.');
    }
    if (route === 'execute') {
      if (!json.confirm || !json.allow_live || json.token !== plan || ![0, 1].includes(json.cursor))
        throw Error('Invalid approval or expected cursor');
      if (json.cursor === 1 && interruptImport) {
        interruptImport = false;
        await new Promise((resolve) => {
          window.finishSecondBatch = resolve;
        });
        return fail(503, 'Temporary transport interruption.');
      }
      const results = [record, { ...record, row: 3, id: 25, slug: 'course-two' }].slice(0, json.cursor + 1);
      return ok({ done: json.cursor === 1, stopped: false, cursor: json.cursor + 1, total: 2, results });
    }
    if (route === 'history') {
      const jobs = section==='history' ? (deletedJob ? [interrupted,pendingDraft,mixed,failed] : [job,interrupted,pendingDraft,mixed,failed]) : [job];
      if (!url.searchParams.has('token')) return ok({ jobs });
      const detail=jobs.find(entry=>entry.token===url.searchParams.get('token')) || job;
      if (detail===pendingDraft && url.searchParams.has('row')) return ok({...detail,snapshot:{
        id:0,record_id:26,can_verify_creation:true,expected_after:{heading:'New course'},before:{},intended:{heading:'New course'},after:null
      }});
      if (url.searchParams.has('row'))
        return ok({
          ...detail,
          snapshot: {id:record.id, expected_after:{heading:'Studio practice'},
            before: { heading: 'Original heading' },
            intended: { heading: 'Studio practice' },
            after: { heading: 'Studio practice' }
          }
        });
      if (url.searchParams.has('offset')) {
        const offset=Number(url.searchParams.get('offset'));
        return ok({...detail,result_offset:offset,results:detail.results.slice(offset,offset+Number(url.searchParams.get('limit')))});
      }
      return ok(detail);
    }
    if (route==='partial-review' && [mixed.token,failed.token].includes(json.token) && json.row===2) {
      return ok({row:2,operation:json.token===failed.token?'failed_update':'import',fields:{heading:'restore',seo_title:'original'},current:{heading:'Studio practice',seo_title:'Prior title'},approval:'mixed-signature',expires:4999999999,live:true});
    }
    if (route==='partial-restore' && [mixed.token,failed.token].includes(json.token)) {
      if (json.row!==2 || !json.confirm || !json.allow_live || json.approval!=='mixed-signature' || json.expires!==4999999999) throw Error('Missing recovery review or consent');
      if (json.token===failed.token) {
        Object.assign(failed.results[0],{rolled_back:true,may_review_recovery:false,message:'Site save hook failed. Mapped fields restored to their original values.'});
        return ok(failed);
      }
      Object.assign(mixed,{pending:null,status:'stopped',cursor:1,results:[{...record,status:'aborted',rolled_back:true,message:'Interrupted row restored to its original mapped values.'}]});
      return ok(mixed);
    }
    if (route==='reconcile') {
      if (json.token===pendingDraft.token) {
        if (json.row!==2 || !json.confirm || json.allow_live) throw Error('Unexpected draft verification consent');
        Object.assign(pendingDraft,{pending:null,status:'running',queue_state:'recovery',cursor:1,
          results:[{...record,id:26,slug:'new-course',status:'created',rolled_back:false,message:'Created draft verified after interruption.'}]});
        return ok(pendingDraft);
      }
      if (json.token!==interrupted.token || json.row!==2 || !json.confirm || !json.allow_live) throw Error('Missing live verification confirmation');
      Object.assign(interrupted,{pending:null,status:'stopped',cursor:1,results:[{...record,message:'Mapped values verified after interruption.'}]});
      return ok(interrupted);
    }
    if (route==='rollback-run') {
      if (json.token!==saved) throw Error('Unexpected rollback owner');
      if (json.action==='review') return ok({total:3,next:3,page:{offset:0,kinds:'LID',digest:'fixture',seal:'signed',expires:4999999999}});
      if (json.action==='start' && json.pages?.[0]?.seal==='signed' && json.confirm && json.trash_drafts && !json.allow_live) {
        job.rollback_run={state:'queued',id:'run',selected:1,restored:0,inspection:1};
      } else if (json.action==='stop' && json.id==='run' && json.confirm) {
        job.rollback_run.state='stopped';
      } else throw Error('Invalid background rollback consent');
      return ok(job.rollback_run);
    }
    if (route==='rollback-review') {
      if (json.token!==saved || json.offset!==0 || json.limit!==50) throw Error('Unexpected rollback page');
      return ok({offset:0,expires:4999999999,rows:[
        record.rolled_back ? {row:2,slug:record.slug,message:'Already restored.'} : {row:2,slug:record.slug,fields:2,live:true,approval:'fixture-digest'},
        {row:3,slug:'recent-edit',message:'Mapped values changed since import.'},
        {row:4,slug:created.slug,status:'created',approval:'draft-digest'}
      ]});
    }
    if (route === 'rollback') {
      if (json.row===4) {
        if (json.token!==saved || !json.confirm || !json.trash_draft || json.approval!=='draft-digest') throw Error('Draft Trash consent missing');
        created.rolled_back=true;
        created.can_rollback=false;
        return ok({row:4,rolled_back:true});
      }
      if (json.row !== 2 || json.token !== saved || !json.confirm || !json.allow_live)
        throw Error('Invalid rollback approval');
      record.rolled_back = true;
      record.can_rollback = false;
      if (json.approval) {
        if (json.approval!=='fixture-digest' || json.expires!==4999999999) throw Error('Lost reviewed row');
        return ok({row:2,rolled_back:true});
      }
      return ok(job);
    }
    if (route === 'discard') {
      if (json.token === source && rejectSourceCleanup) {
        rejectSourceCleanup = false;
        return fail(503, 'Temporary cleanup failure');
      }
      return ok({ discarded: true });
    }
    if (route === 'preferences') return ok(Object.assign(preferences, json));
    throw Error('Unexpected test request: ' + route);
  };
  return calls;
};
