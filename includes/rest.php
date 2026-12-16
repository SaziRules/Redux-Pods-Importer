<?php
if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/browser-source.php';
require_once __DIR__ . '/transfer.php';
require_once __DIR__ . '/journal.php';
require_once __DIR__ . '/recovery.php';
require_once __DIR__ . '/seo-index.php';
require_once __DIR__ . '/rollback-run.php';

final class RPI_REST {
    public static function routes(): void {
        add_filter('rest_pre_serve_request', [self::class,'serve_review_stream'], 10, 3);
        $routes = [
            'pods' => ['GET', 'discover'], 'schema' => ['GET', 'schema'], 'upload' => ['POST', 'upload'],
            'upload-begin'=>['POST',[RPI_Transfer::class,'begin']], 'upload-part'=>['POST',[RPI_Transfer::class,'part']],
            'upload-finish'=>['POST',[RPI_Transfer::class,'finish']], 'remote' => ['POST', 'remote'], 'export' => ['POST', 'export'], 'export-presets'=>['POST','export_presets'], 'presets' => ['POST', 'presets'], 'queue' => ['POST', 'queue'], 'preflight' => ['POST', 'preflight'], 'preflight-stream'=>['POST','preflight_stream'], 'execute' => ['POST', 'execute'], 'discard' => ['POST', 'discard'],
            'history' => ['GET', 'history'], 'reconcile' => ['POST','reconcile'], 'edit-import'=>['POST','edit_import'], 'partial-review'=>['POST','partial_review'], 'partial-restore'=>['POST','partial_restore'], 'rollback-run'=>['POST','rollback_run'], 'rollback-review'=>['POST','rollback_review'], 'rollback' => ['POST', 'rollback'], 'forget' => ['POST', 'forget'],
        ];
        $routes['prepare-package']=['POST',[RPI_Bundle::class,'prepare']];
        $routes['package-media']=['POST',[RPI_Bundle::class,'media']];
        $routes['package-source']=['POST',[RPI_Bundle::class,'select']];
        foreach ($routes as $path => [$method, $fn]) {
            register_rest_route('redux-importer/v1', '/' . $path, [
                'methods' => $method, 'permission_callback' => [self::class, 'authorize'],
                'callback' => static function ($request) use ($fn) {
                    try {
                        $action=is_array($fn) ? $fn : [self::class,$fn];
                        return rest_ensure_response($action($request));
                    } catch (RuntimeException $error) {
                        $status = $error->getCode();
                        if (!in_array($status, [400, 403, 404, 409, 410, 503], true)) $status = 400;
                        return new WP_Error('rpi_request', $error->getMessage(), ['status' => $status]);
                    } catch (Throwable $error) {
                        return new WP_Error('rpi_internal', 'Unexpected importer failure. Review import history.', ['status' => 500]);
                    }
                },
            ]);
        }
    }

    public static function authorize($request): bool {
        return current_user_can('manage_options') && (bool)wp_verify_nonce((string)$request->get_header('X-WP-Nonce'), 'wp_rest');
    }

    private static function load($token, bool $read_only = false): array {
        $key = RPI_Journal::key($token);
        if ($read_only && !wp_using_ext_object_cache()) {
            // Core's get_transient() deletes expired database rows. Leave cleanup to WordPress.
            $expires = get_option('_transient_timeout_' . $key);
            $data = $expires !== false && (int)$expires > time() ? get_option('_transient_' . $key) : false;
        } else {
            $data = get_transient($key);
        }
        if (!is_array($data)) throw new RuntimeException('Session expired. Upload and preflight again.', 410);
        return $data;
    }

    private static function store(string $token, array $data): void {
        $key=RPI_Journal::key($token);
        if (!set_transient($key,$data,HOUR_IN_SECONDS) && get_transient($key)!==$data) {
            throw new RuntimeException('Could not save import session.', 503);
        }
    }

    private static function source($token, bool $read_only = false, bool $allow_headers=false): array {
        $source = self::load($token, $read_only);
        if (($source['kind']??'')==='headers') {
            if ($allow_headers) return $source;
            throw new RuntimeException('Attach a source file before reviewing or executing an import.',409);
        }
        if (($source['kind'] ?? null) !== 'csv') throw new RuntimeException('Expected a CSV session.');
        return $source;
    }

    public static function discover($request): array {
        return RPI_Engine::discover();
    }

    public static function schema($request): array {
        $schema = RPI_Engine::schema((string)$request->get_param('pod'));
        $token = $request->get_param('source');
        if ($token === null) return array_values($schema);
        $source=self::source($token,false,true);
        $headers=$source['csv']['headers'];
        if (isset($source['info']['package_scope'])) $schema=RPI_Bundle_Relationships::fields($source['info']['package_scope'],(string)$request->get_param('pod'),$schema);
        return [
            'schema' => array_values($schema), 'mapping' => RPI_Engine::auto_map($headers, $schema),
            'mapping_details' => RPI_Engine::mapping_details($headers, $schema),
        ];
    }

    public static function upload($request): array {
        $file = $request->get_file_params()['file'] ?? [];
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) ||
            !is_uploaded_file($file['tmp_name']) || !is_string($file['name'] ?? null)) {
            throw new RuntimeException('Choose a valid local data file.');
        }
        return self::read_upload($file['tmp_name'],$file['name'],$request->get_param('delimiter') ?? ',',
            $request->get_param('worksheet') ?? '',$request->get_param('header_row') ?? '1');
    }

    /** Called after PHP multipart provenance and the authenticated REST boundary have been checked. */
    public static function read_upload(string $path,string $name,$delimiter,$worksheet,$header,?callable $observe=null): array {
        if (str_ends_with(strtolower($name),'.pods.zip')) return RPI_Bundle::open($path);
        if (strtolower(pathinfo($name,PATHINFO_EXTENSION))==='json') {
            $package=RPI_Bundle::from_json($path);
            if ($package!==null) return $package;
        }
        if (!is_string($delimiter)) throw new RuntimeException('Invalid delimiter.');
        if (!is_string($worksheet) || (!is_int($header) && (!is_string($header) || !ctype_digit($header)))) throw new RuntimeException('Invalid worksheet selection.');
        $source=RPI_Browser_Source::from_file($path,$name,$delimiter,$worksheet,(int)$header,$observe);
        if (isset($source['worksheets'])) return $source;
        return self::intake($source,$name);
    }

    public static function remote($request): array {
        $params = $request->get_json_params();
        if (!is_array($params) || array_diff_key($params,['connection'=>true,'delimiter'=>true]) ||
            !is_string($params['connection']??null) || !is_string($params['delimiter']??',')) {
            throw new RuntimeException('Choose a configured source connection.');
        }
        $download = RPI_Remote::fetch($params['connection'],$params['delimiter']??',');
        $feed=['connection'=>$params['connection'],'sha256'=>$download['digest']];
        return self::intake($download['source'],$download['name'],$feed) + ['sha256'=>$download['digest']];
    }

    private static function intake(array $source,string $name,?array $feed=null): array {
        RPI_Work::install();
        $csv = $source['csv'];
        $token = bin2hex(random_bytes(20));
        $info = ['name'=>sanitize_file_name($name),'format'=>$source['format'],'delimiter'=>$source['delimiter'],
            'member'=>isset($source['member']) ? sanitize_file_name($source['member']) : null]
            + array_intersect_key($source,['worksheet'=>true,'header_row'=>true]);
        if ($feed!==null) $info['feed']=$feed;
        $session=['kind'=>'csv','csv'=>$csv,'info'=>$info];
        if (isset($source['dataset'])) {
            $session['dataset']=$source['dataset'];
            try {
                return RPI_Journal::locked(static fn()=>self::attach_source($token,$session));
            } catch (Throwable $error) {
                // This fresh dataset has not been exposed to any browser session.
                RPI_Work::remove($source['dataset']['id']);
                throw $error;
            }
        }
        self::store($token,$session);
        return self::source_preview($token,$csv,$info);
    }

    /** Called under the writer lock after the complete transfer was verified. */
    public static function transfer_preview(string $token,array $parsed,array $spec): array {
        $info=['name'=>$spec['name'],'format'=>$spec['format'],'delimiter'=>$spec['delimiter'],'member'=>null];
        $session=get_transient(RPI_Journal::key($token));
        if (!is_array($session) || ($session['dataset']['id']??null)!==$parsed['dataset']['id']) {
            $session=['kind'=>'csv','csv'=>['headers'=>$parsed['headers'],'rows'=>[]],'info'=>$info,'dataset'=>$parsed['dataset']];
        }
        return self::attach_source($token,$session);
    }

    /** Create a private lease and its editable session while holding the site lock. */
    private static function attach_source(string $token,array $session): array {
        $dataset=$session['dataset'];
        RPI_Work::lease_source($token,$dataset['id']);
        try {
            self::store($token,$session);
        } catch (Throwable $error) {
            // A sealed transfer can replay completion after a storage or connection failure.
            if (($dataset['storage']??'')!=='bytes') RPI_Work::remove($token);
            throw $error;
        }
        return ['token'=>$token,'headers'=>$session['csv']['headers'],'count'=>$dataset['count'],
            'sample'=>$dataset['sample'],'sample_truncated'=>$dataset['sample_truncated'],'streamed_source'=>true]+$session['info'];
    }

    private static function source_preview(string $token,array $csv,array $info): array {
        return ['token'=>$token,'headers'=>$csv['headers'],'count'=>count($csv['rows']),'sample'=>array_slice($csv['rows'],0,2)]+$info;
    }

    public static function fork_source(string $source,string $name='Package records',?array $scope=null): array {
        $session=self::source($source);
        unset($session['active_plan']);
        if ($scope!==null) $session['info']['package_scope']=$scope;
        $token=bin2hex(random_bytes(20));
        if (isset($session['dataset'])) return self::attach_source($token,$session);
        $info=$session['info']??['name'=>$name,'format'=>'','delimiter'=>null];
        self::store($token,['kind'=>'csv','csv'=>$session['csv'],'info'=>$info]);
        return self::source_preview($token,$session['csv'],$info);
    }

    public static function edit_import($request): array {
        $data = $request->get_json_params();
        $token = $data['token']??null;
        return RPI_Journal::locked(static function () use ($data,$token) {
            $job = RPI_Journal::require_job($token);
            if ($job['status']==='forgetting') throw new RuntimeException('This import is being deleted.',409);
            $setup = RPI_Journal::setup($token);
            $revision = $setup['revision']??0;
            $action = $data['action']??'';
            if ($action==='open') {
                $source = $setup['source']??null;
                if (!$source) {
                    $plan = get_transient(RPI_Journal::key($token));
                    $source = $plan['source']??null;
                }
                $cached = $source ? get_transient(RPI_Journal::key($source)) : false;
                $preview = null;
                if ($job['status']!=='running' && ($cached['kind']??'')==='csv') {
                    try { $preview=self::fork_source($source,$setup['name']??'Previous source'); }
                    catch (RuntimeException $error) { if ($error->getCode()!==410) throw $error; }
                }
                if (!$preview && $job['status']!=='running' && !empty($setup['configuration'])) {
                    $columns = $setup['headers']??array_values(array_unique(array_filter(array_merge(
                        array_values($setup['configuration']['mapping']),array_column($setup['configuration']['options']['rules']??[],'column')
                    ),static fn($column)=>$column!=='')));
                    if ($columns) {
                        $fork = bin2hex(random_bytes(20));
                        $csv = ['headers'=>$columns,'rows'=>[]];
                        self::store($fork,['kind'=>'headers','csv'=>$csv]);
                        $preview = self::source_preview($fork,$csv,['name'=>'Saved source columns','schema_only'=>true]);
                    }
                }
                return ['name'=>$setup['name']??'','pod'=>$setup['pod']??$job['pod'],'revision'=>$revision,
                    'configuration'=>$setup['configuration']??null,'status'=>$job['status'],'source'=>$preview];
            }
            if (!in_array($action,['rename','save'],true)) throw new RuntimeException('Unknown import edit action.');
            if (($data['revision']??null)!==$revision) throw new RuntimeException('Another change was saved. Reopen the import before editing.',409);
            $name = $data['name']??'';
            if (!is_string($name) || strlen($name)>160 || $name!==sanitize_text_field($name) || ($action==='rename' && $name==='')) throw new RuntimeException('Enter a short plain-text import name.');
            if ($action==='save') {
                if ($job['status']==='running') throw new RuntimeException('Stop the active import before changing its setup.',409);
                $source = self::source($data['source']??null,false,true);
                $pod = $data['pod']??null;
                if (!is_string($pod)) throw new RuntimeException('Choose a destination.');
                $schema=RPI_Engine::schema($pod);
                $setup['configuration'] = RPI_Presets::configuration($data,$schema,$source['csv']['headers']);
                if (isset($source['info']['package_scope'])) {
                    RPI_Bundle_Relationships::check($source['info']['package_scope'],$pod,$schema,
                        array_filter($setup['configuration']['mapping'],static fn($column)=>$column!==''),$setup['configuration']['options']);
                }
                $setup['pod'] = $pod;
                if ($source['kind']==='csv') {
                    $setup['source'] = $data['source'];
                    $setup['delimiter'] = $source['info']['delimiter']??',';
                }
                $setup['headers'] = $source['csv']['headers'];
            }
            $setup['name'] = $name;
            $setup['revision'] = $revision+1;
            RPI_Journal::save_setup($token,$setup);
            return ['revision'=>$setup['revision'],'name'=>$name,'configuration'=>$setup['configuration']??null];
        });
    }

    public static function preflight($request): array {
        $data = $request->get_json_params();
        if (!is_array($data) || (array_key_exists('preview_only', $data) && !is_bool($data['preview_only']))) {
            throw new RuntimeException('Invalid preflight configuration.', 400);
        }
        $preview = $data['preview_only'] ?? !array_key_exists('review_hash', $data);
        if (!$preview && !array_key_exists('review_hash', $data)) {
            throw new RuntimeException('Validate the configuration before approving an import.', 409);
        }
        if (array_key_exists('review_hash', $data) && ($preview || !is_string($data['review_hash'])
            || !preg_match('/^[a-f0-9]{64}$/D', $data['review_hash']))) {
            throw new RuntimeException('Invalid review. Run validation again.', 400);
        }
        if ($preview) return self::preview($data);
        return RPI_Journal::locked(static function () use ($data) {
            return self::build_plan($data, false);
        });
    }

    public static function preflight_stream($request) {
        $data = $request->get_json_params();
        if (!is_array($data) || isset($data['review_hash']) || ($data['preview_only'] ?? true)!==true) {
            throw new RuntimeException('The review stream accepts preview requests only.',400);
        }
        if (isset($data['checkpoints']) && !is_bool($data['checkpoints'])) throw new RuntimeException('Invalid validation checkpoint mode.');
        if (array_key_exists('resume',$data)) {
            $resume=$data['resume'];
            if (empty($data['checkpoints']) || !is_array($resume) || !is_int($resume['cursor']??null) ||
                $resume['cursor']<1 || $resume['cursor']>RPI_Browser_Source::MAX_ROWS || !is_string($resume['proof']??null) ||
                !preg_match('/^[a-f0-9]{64}$/D',$resume['proof'])) throw new RuntimeException('Invalid validation checkpoint.');
        }
        return new WP_REST_Response(['rpi_review_stream'=>true],200,[
            'Content-Type'=>'application/x-ndjson; charset=UTF-8','Cache-Control'=>'private, no-store','X-Accel-Buffering'=>'no'
        ]);
    }

    public static function serve_review_stream(bool $served,$response,$request): bool {
        if ($served || $request->get_route()!=='/redux-importer/v1/preflight-stream' ||
            $response->get_status()!==200 || $response->get_data()!==['rpi_review_stream'=>true]) return $served;
        $line = static function (array $record) {
            echo wp_json_encode($record,JSON_THROW_ON_ERROR), "\n";
        };
        try {
            $summary = RPI_Schema::read_only(static function () use ($request,$line) {
                $data=$request->get_json_params();
                $checkpointed=!empty($data['checkpoints']);
                $resume=$data['resume']??null;
                $emit=static function ($row,$digest) use ($checkpointed,&$resume,$line) {
                    $cursor=$row['row']-1;
                    $record=['kind'=>'row','row'=>$row];
                    if ($checkpointed && ($cursor%25===0 || $cursor===($resume['cursor']??0))) {
                        // Bind this prefix to the private plan. A checkpoint must never be a final approval.
                        $prefix=hash_final(hash_copy($digest));
                        $proof=hash_hmac('sha256',serialize(['review-checkpoint-v1',$cursor,$prefix]),wp_salt('nonce'));
                        if ($resume && $cursor===$resume['cursor']) {
                            if (!hash_equals($proof,$resume['proof'])) throw new RuntimeException('The retained validation rows changed. Run validation again.',409);
                            $resume=null;
                            return;
                        }
                        $record['checkpoint']=['cursor'=>$cursor,'proof'=>$proof];
                    }
                    if ($resume) return;
                    $line($record);
                    if (($cursor===1 || $cursor%25===0) && PHP_SAPI!=='cli') {
                        if ((ob_get_status()['flags'] ?? 0) & PHP_OUTPUT_HANDLER_FLUSHABLE) ob_flush();
                        flush();
                        if (connection_aborted()) throw new RuntimeException('The review connection closed.');
                    }
                };
                $summary=self::build_plan($data,true,$emit);
                if ($resume) throw new RuntimeException('The retained validation cursor exceeds this source. Run validation again.',409);
                return $summary;
            });
            unset($summary['rows']);
            $line(['kind'=>'summary','summary'=>$summary]);
        } catch (Throwable $error) {
            $line(['kind'=>'error','message'=>$error instanceof RuntimeException ? $error->getMessage() : 'WordPress could not complete the review.']);
        }
        return true;
    }

    private static function preview(array $data): array {
        return RPI_Schema::read_only(static fn()=>self::build_plan($data,true));
    }

    private static function build_plan(array $data, bool $preview, ?callable $emit=null): array {
        $source = self::source($data['source'] ?? null, $preview);
        $type = $data['pod'] ?? null;
        $mapping = $data['mapping'] ?? [];
        $options = $data['options'] ?? [];
        if (!is_string($type) || !is_array($mapping) || !is_array($options) ||
            (isset($options['preserve_blank']) && !is_bool($options['preserve_blank']))) {
            throw new RuntimeException('Invalid preflight configuration.');
        }
        if (isset($source['info']['package_scope'])) {
            RPI_Bundle_Relationships::check($source['info']['package_scope'],$type,RPI_Engine::schema($type),$mapping,$options);
        }
        $origin = $data['revision_of']??null;
        if ($origin!==null) {
            $original = RPI_Journal::require_job($origin);
            if (in_array($original['status'],['running','forgetting'],true)) throw new RuntimeException('Stop the original import before reviewing a revision.',409);
            if (($data['setup_revision']??null)!==(RPI_Journal::setup($origin)['revision']??0)) throw new RuntimeException('The import configuration changed. Reopen the editor.',409);
        }
        $prior = $source['active_plan'] ?? null;
        // The server signs its own plan. Row-at-a-time hashing avoids copying the entire batch.
        ksort($mapping);
        ksort($options);
        $digest = hash_init('sha256', HASH_HMAC, wp_salt('nonce'));
        hash_update($digest, serialize([get_current_blog_id(), get_current_user_id(), $data['source'], $prior, $type, $mapping, $options]));
        if ($origin!==null) hash_update($digest,serialize([$origin,$data['setup_revision']]));
        if (isset($source['info']['feed'])) hash_update($digest,serialize($source['info']['feed']));
        $summary = ['rows'=>[], 'counts'=>['create'=>0,'update'=>0,'skip'=>0], 'blocked'=>0, 'live'=>0, 'total'=>0];
        $indexed=isset($source['dataset']);
        if ($indexed && $preview && !$emit) throw new RuntimeException('Use streamed validation to review this large browser upload.',409);
        $compact = !$preview && ($indexed || ($data['summary_only'] ?? false) === true);
        $table=$source['csv'];
        if ($indexed) {
            hash_update($digest,serialize([$source['dataset']['digest'],$source['dataset']['count']]));
            $table['rows']=RPI_Browser_Source::rows($data['source'],$table['headers'],$source['dataset']);
        }
        $hash = '';
        $restoring_links=($source['info']['package_scope']['phase']??null)==='relationships';
        // Both review transports and admission consume exactly the same sequence of private rows.
        $items = (static function () use ($type,$table,$indexed,$restoring_links,$mapping,$options,$digest,$data,$preview,$compact,$emit,&$summary,&$hash) {
            $keys = array_flip(['row','slug','id','action','status','errors','warnings','changes']);
            foreach (RPI_Engine::plan_rows($type,$table,$mapping,$options,$indexed ? RPI_Browser_Source::MAX_BYTES : RPI_Engine::MAX_BYTES) as $item) {
                if ($restoring_links && !$item['id'] && $item['action']==='skip') {
                    $item['errors'][]='Import the packaged record before restoring its relationships.';
                }
                ++$summary['total'];
                if ($item['errors']) ++$summary['blocked'];
                if ($item['action'] === 'update' && in_array($item['status'] ?? '',RPI_Engine::LIVE_STATUSES,true)) ++$summary['live'];
                if (isset($summary['counts'][$item['action']])) ++$summary['counts'][$item['action']];
                hash_update($digest,serialize($item));
                if (!$compact) {
                    $public = array_intersect_key($item,$keys);
                    if ($emit) $emit($public,$digest);
                    else $summary['rows'][] = $public;
                }
                yield $item;
                if ($summary['total']%100===0 && wp_cache_supports('flush_runtime')) wp_cache_flush_runtime();
            }
            $hash = hash_final($digest);
            if (!$preview && !hash_equals($hash,$data['review_hash'])) {
                throw new RuntimeException('The source, configuration or records changed. Review a fresh validation before importing.',409);
            }
            if (!$preview && $summary['blocked']) throw new RuntimeException('Resolve the blocked records and validate again.',409);
        })();
        if ($preview) {
            foreach ($items as $_) {}
            return ['review_hash'=>$hash]+$summary;
        }
        $token = bin2hex(random_bytes(20));
        RPI_Work::stage($token,$data['source'],$items);
        try {
            $setup = ['revision'=>1,'name'=>$source['info']['name']??'','pod'=>$type,'source'=>$data['source'],'headers'=>$source['csv']['headers'],
                'delimiter'=>$source['info']['delimiter']??',',
                'configuration'=>self::saved_configuration($type,$mapping,$options)];
            self::store($token, ['kind'=>'plan','review_hash'=>$hash,'setup'=>$setup,'revision_of'=>$origin,'source'=>$data['source'],'pod'=>$type,
                'row_count'=>$summary['total'],'blocked'=>$summary['blocked'],'live'=>$summary['live']]
                + array_intersect_key($source['info']??[],['feed'=>true]));
            if ($prior) self::discard_plan($prior);
            $source['active_plan'] = $token;
            self::store($data['source'], $source);
        } catch (Throwable $error) {
            self::discard_plan($token);
            throw $error;
        }
        return ['token' => $token] + $summary;
    }

    public static function saved_configuration(string $pod,array $mapping,array $options): array {
        $schema = RPI_Engine::schema($pod);
        $types = [];
        foreach ($mapping as $key=>$_) {
            $field = $schema[$key]??null;
            if ($field) $types[$key] = [$field['group'],$field['type'],$field['target']??'',!empty($field['multiple'])];
        }
        $defaults = ['mode'=>'upsert','match_by'=>'post_name','preserve_blank'=>true,'relationship_delimiter'=>'|','rules'=>[]];
        $options = array_intersect_key($options,$defaults)+$defaults;
        return ['mapping'=>$mapping,'types'=>$types,'options'=>$options];
    }

    private static function progress(array $job,bool $compact=false): array {
        $offset = $compact ? max(0,$job['cursor']-1) : max(0,$job['cursor']-RPI_Engine::MAX_ROWS);
        return [
            'done' => $job['status'] === 'completed', 'stopped' => in_array($job['status'], ['stopped', 'interrupted', 'forgetting'], true),
            'cursor' => $job['cursor'], 'total' => $job['total'], 'result_offset'=>$offset, 'results' => RPI_Journal::results($job,$offset,$compact?1:RPI_Engine::MAX_ROWS), 'pending' => $job['pending'],
        ];
    }

    public static function execute($request): array {
        $data = $request->get_json_params();
        $token = $data['token'] ?? null;
        RPI_Journal::key($token);
        if (($data['confirm'] ?? false) !== true) throw new RuntimeException('Explicit import confirmation required.');
        $expected = $data['cursor'] ?? null;
        if (!is_int($expected) || $expected < 0) throw new RuntimeException('Expected a nonnegative integer cursor.');
        $allow_live = ($data['allow_live'] ?? false) === true;
        $compact = ($data['latest_only']??false)===true;

        return RPI_Journal::locked(static function () use ($token, $expected, $allow_live,$compact) {
            $job = RPI_Journal::find($token);
            $cursor = $job['cursor'] ?? 0;
            if ($expected > $cursor) throw new RuntimeException('Cursor is ahead of the saved import progress.', 409);
            if ($job && ($expected < $cursor || $job['status'] !== 'running')) return self::progress($job,$compact);
            if (!empty($job['background'])) throw new RuntimeException('Use the background job controls in Import History.', 409);
            try {
                $plan = self::load($token);
                if (($plan['kind'] ?? '') !== 'plan' || $plan['blocked'] || empty($plan['source'])) {
                    throw new RuntimeException('A fresh, unblocked preflight is required.', 409);
                }
                if (empty($plan['review_hash'])) {
                    throw new RuntimeException('This plan predates mandatory review. Check import history and validate remaining rows again.', 409);
                }
                if (isset($plan['row_count'])) {
                    $work = RPI_Work::state($token);
                    if (!$work || $work['source_token'] !== $plan['source'] || (int)$work['expires'] <= time()) {
                        throw new RuntimeException('The foreground approval expired or was replaced.', 410);
                    }
                } else {
                    $source = self::source($plan['source']);
                    if (($source['active_plan'] ?? null) !== $token) throw new RuntimeException('Configuration was replaced. Review the latest preflight.', 409);
                }
            } catch (RuntimeException $error) {
                if ($job) {
                    $job['status'] = 'stopped';
                    RPI_Journal::save($job);
                }
                throw $error;
            }
            if ($plan['live'] && !$allow_live) throw new RuntimeException('Explicitly approve updates to live records.', 403);
            if (!$job) $job = RPI_Journal::start($token, $plan);
            $item = isset($plan['row_count']) ? RPI_Work::item($token, $cursor) : $plan['plan'][$cursor];
            return self::apply_row($job, $item, $allow_live,$compact);
        });
    }

    public static function export($request): array {
        $config = $request->get_json_params();
        if (!is_array($config)) throw new RuntimeException('Choose an export configuration.');
        return RPI_Export::page($config);
    }

    public static function export_presets($request): array {
        $data = $request->get_json_params();
        if (!is_array($data)) throw new RuntimeException('Choose an export preset action.');
        return RPI_Export::presets($data);
    }

    public static function presets($request): array {
        $data = $request->get_json_params();
        if (!is_array($data) || !is_string($data['pod'] ?? null)) throw new RuntimeException('Select a destination Pod.');
        $schema = RPI_Engine::schema($data['pod']);
        $source = in_array($data['action'] ?? '', ['save','load'], true) ? self::source($data['source'] ?? null, true,true) : null;
        return RPI_Presets::request($data, $schema, $source['csv']['headers'] ?? []);
    }

    public static function queue($request): array {
        $data = $request->get_json_params();
        $token = $data['token'] ?? null;
        RPI_Journal::key($token);
        $action = $data['action'] ?? '';
        if (($data['confirm'] ?? false) !== true || !in_array($action, ['start','pause','resume','continue'], true)) {
            throw new RuntimeException('Confirm a valid queue operation.');
        }
        return RPI_Journal::locked(static function () use ($token, $action, $data) {
            $work = RPI_Work::state($token);
            $job = RPI_Journal::find($token);
            if ($action === 'continue') {
                $cursor = $data['cursor'] ?? null;
                if (!is_int($cursor) || $cursor < 1 || empty($job['background'])) {
                    throw new RuntimeException('Choose the verified position of this background import.', 409);
                }
                $state = $work['state'] ?? '';
                if ($state !== 'recovery' && ($job['continued_from'] ?? null) === $cursor) return self::history_detail($job);
                if ($state !== 'recovery' || $job['status'] !== 'running' || !empty($job['pending']) ||
                    $cursor !== $job['cursor'] || $cursor >= $job['total']) {
                    throw new RuntimeException('Verify the interrupted row before continuing this background import.', 409);
                }
                $live = ($data['allow_live'] ?? false) === true;
                if ($job['live'] && !$live) throw new RuntimeException('Approve live updates before continuing.', 403);
                $job['continued_from'] = $cursor;
                $job['live_consent'] = $live;
                RPI_Journal::save($job);
                RPI_Work::transition($token, 'recovery', 'queued');
                return self::history_detail($job);
            }
            if ($job && $job['status'] !== 'running') return self::history_detail($job);
            if (!$work) throw new RuntimeException('The reviewed job is unavailable.', 410);
            $state = $work['state'];
            $at = $data['run_at']??null;
            if ($at!==null && ($action!=='start' || !is_int($at) || $at<1)) throw new RuntimeException('Choose a valid scheduled start time.');
            if ($at!==null && $state==='queued' && $at!==(int)$work['available_at']) throw new RuntimeException('This job already has a different start time.',409);
            if ($action === 'start' && $state === 'foreground') {
                $plan = self::load($token);
                if (($plan['kind'] ?? '') !== 'plan' || empty($plan['review_hash']) || $plan['blocked'] ||
                    $plan['source'] !== $work['source_token'] || (int)$work['expires'] <= time()) {
                    throw new RuntimeException('Review and approve the import again.', 409);
                }
                $allow_live = ($data['allow_live'] ?? false) === true;
                if ($plan['live'] && !$allow_live) throw new RuntimeException('Approve live updates before queueing.', 403);
                if ($at!==null && isset($job['scheduled_for']) && $at!==$job['scheduled_for']) throw new RuntimeException('This job already has a different start time.',409);
                $at ??= $job['scheduled_for']??0;
                if ($at && $at<=time() && empty($job['scheduled_for'])) throw new RuntimeException('Choose a future scheduled start time.');
                $job ??= RPI_Journal::start($token, $plan);
                if ($at) $job['scheduled_for']=$at;
                $job['background'] = true;
                $job['live_consent'] = $allow_live;
                RPI_Journal::save($job);
                RPI_Work::transition($token, 'foreground', 'queued',$at);
            } elseif ($action === 'pause' && $state === 'queued') {
                RPI_Work::transition($token, 'queued', 'paused');
            } elseif ($action === 'resume' && $state === 'paused') {
                if (!empty($job['live']) && ($data['allow_live'] ?? false) !== true) throw new RuntimeException('Approve live updates before resuming.', 403);
                RPI_Work::transition($token, 'paused', 'queued');
            } elseif (!$job || ($action === 'pause' ? $state !== 'paused' : $state !== 'queued')) {
                throw new RuntimeException('The requested operation does not match the job state.', 409);
            }
            return self::history_detail($job);
        });
    }

    public static function apply_row(array $job, array $item, bool $allow_live,bool $compact=false): array {
        RPI_Journal::flush_receipt($job);
        $result = [
            'row' => $item['row'], 'slug' => $item['slug'], 'id' => $item['id'], 'status' => 'skipped',
            'message' => $item['reason'] ?? '', 'can_rollback' => false, 'rolled_back' => false,
        ];
        if ($item['action'] !== 'skip') {
            $intent_saved = false;
            $written = false;
            try {
                // Until both checkpoints are durable a worker may repeat preparation without touching content.
                $snapshot = RPI_Recovery::capture($job['pod'], $item);
                RPI_Journal::save_snapshot($job['token'], $item['row'], $snapshot);
                $job['pending'] = ['row'=>$item['row'], 'slug'=>$item['slug'], 'id'=>$item['id'], 'operation'=>'import'];
                $job['status'] = 'interrupted';
                RPI_Journal::save($job);
                $intent_saved = true;
                $result['id'] = $item['action'] === 'create'
                    ? RPI_Draft_Recovery::create($job, $item, $snapshot, $allow_live)
                    : RPI_Engine::write($job['pod'], $item, $allow_live);
                $written = true;
                $snapshot['record_id'] = $result['id'];
                $snapshot['after'] = RPI_Engine::values($job['pod'], $result['id'], $item);
                $schema = RPI_Engine::schema($job['pod']);
                $snapshot['after_storage'] = RPI_Engine::storage($result['id'],$item,$schema);
                $layouts = RPI_Reference_Storage::checkpoint($job['pod'],$result['id'],$item['data'],$schema,$snapshot['after'],$snapshot['reference_layouts'] ?? null);
                if ($layouts) $snapshot['reference_layouts'] = $layouts;
                foreach ($snapshot['after'] as $key => $value) {
                    if ($value !== $item['changes'][$key]['after']) throw new RuntimeException('Record changed during verification. Inspect its saved snapshot.');
                }
                if ($item['action'] === 'create') {
                    $snapshot['created_draft'] = RPI_Draft_Recovery::capture($job['pod'], $snapshot);
                }
                RPI_Journal::save_snapshot($job['token'], $item['row'], $snapshot);
                $result['can_rollback'] = !empty($snapshot['created_draft']) || RPI_Recovery::supported($snapshot, RPI_Engine::schema($job['pod']));
                $result['status'] = $item['action'] === 'create' ? 'created' : 'updated';
                $result['message'] = RPI_SEO_Index::receipt($result['message'], $result['id'], array_keys($item['seo']), $item['status'] ?? null);
            } catch (Throwable $error) {
                if (!isset($snapshot)) {
                    // An edit can invalidate a before-image left behind by an earlier worker.
                    RPI_Journal::discard_unstarted_snapshot($job['token'], $item['row']);
                } elseif (!$intent_saved) {
                    // A storage failure while preparing the checkpoint must not advance the cursor.
                    throw $error;
                }
                if ($error instanceof RPI_Row_Write_Error && isset($snapshot)) {
                    $result['id'] = $error->record_id;
                    $snapshot['record_id'] = $error->record_id;
                    RPI_Journal::save_snapshot($job['token'], $item['row'], $snapshot);
                }
                if (isset($snapshot) && !empty($snapshot['record_id'])) $result['id'] = $snapshot['record_id'];
                if ($intent_saved && !empty($item['id']) && ($written || $error instanceof RPI_Row_Write_Error)) {
                    $result['may_review_recovery'] = true;
                }
                $result['can_rollback'] = false;
                $result['status'] = 'error';
                $result['message'] = $error instanceof RuntimeException ? $error->getMessage() : 'Unexpected row failure. Review the record and saved snapshot.';
            }
        }
        RPI_Journal::record($job,$result);
        $job['cursor']++;
        $job['pending'] = null;
        $job['status'] = $result['status'] === 'error' ? 'stopped' : ($job['cursor'] === $job['total'] ? 'completed' : 'running');
        RPI_Journal::save($job);
        return self::progress($job,$compact);
    }

    private static function discard_plan(string $token): void {
        $job = RPI_Journal::find($token);
        // Revocation of the immutable rows is durable even if this request dies before updating History.
        RPI_Work::remove($token);
        if ($job && $job['status'] === 'running') {
            $job['status'] = 'stopped';
            RPI_Journal::save($job);
        }
        self::revoke_session($token);
    }

    private static function revoke_session(string $token): void {
        $key = RPI_Journal::key($token);
        if (!delete_transient($key) && get_transient($key) !== false) {
            throw new RuntimeException('Could not revoke the executable session. The journal has been kept.', 503);
        }
    }

    public static function discard($request): array {
        $token = $request->get_json_params()['token'] ?? null;
        $key = RPI_Journal::key($token);
        return RPI_Journal::locked(static function () use ($token, $key) {
            $session = get_transient($key);
            if (is_array($session) && !empty($session['active_plan'])) self::discard_plan($session['active_plan']);
            self::discard_plan($token);
            return ['discarded' => true];
        });
    }

    private static function history_detail(array $job,int $offset=0,int $limit=RPI_Engine::MAX_ROWS): array {
        RPI_Rollback_Run::redact($job);
        $job['name'] = RPI_Journal::setup($job['token'])['name']??'';
        $job['results'] = RPI_Journal::results($job,$offset,$limit);
        $job['result_offset'] = $offset;
        unset($job['latest_receipt']);
        if (isset($job['pending']['partial_fields'])) {
            $job['pending']['partial_restore_started'] = true;
            unset($job['pending']['partial_fields']);
        }
        if (!empty($job['background']) && in_array($job['status'], ['running','interrupted'], true)) {
            $work = RPI_Work::state($job['token']);
            $job['queue_state'] = $work['state']??'unavailable';
            if ($job['queue_state']==='queued' && (int)$work['available_at']>time()) $job['queue_state']='scheduled';
        }
        return $job;
    }

    public static function history($request): array {
        $token = $request->get_param('token');
        if ($token === null) return RPI_Journal::listing();
        $job = RPI_Journal::require_job($token);
        $row = $request->get_param('row');
        if ($row !== null) {
            if ($job['status'] === 'forgetting') throw new RuntimeException('History removal is in progress.', 409);
            if ((!is_string($row) && !is_int($row)) || !ctype_digit((string)$row)) throw new RuntimeException('Invalid row number.');
            if ((int)$row > $job['cursor'] + 1 && (int)$row !== ($job['pending']['row'] ?? 0)) {
                throw new RuntimeException('No committed snapshot for this row.', 404);
            }
            $snap = RPI_Journal::snapshot($token, (int)$row);
            $pt = get_post_type_object($job['pod']);
            $id = $snap['record_id'];
            if (!$pt || !current_user_can($pt->cap->edit_posts) || ($id && !current_user_can('edit_post', $id))) {
                throw new RuntimeException('Permission to inspect this record is required.', 403);
            }
            $schema = RPI_Engine::schema($job['pod']);
            foreach (array_keys($snap['intended']) as $key) {
                if (!isset($schema[$key]) || !($schema[$key]['supported'] ?? true)) {
                    throw new RuntimeException('Permission to inspect each saved field is required.', 403);
                }
            }
            $snap['can_verify_creation'] = RPI_Draft_Recovery::has_identity($snap);
            unset($snap['creation']);
            $job['snapshot'] = $snap;
        }
        $offset = $request->get_param('offset')??0;
        $limit = $request->get_param('limit')??RPI_Engine::MAX_ROWS;
        if (!is_scalar($offset) || !is_scalar($limit) || !ctype_digit((string)$offset) || !ctype_digit((string)$limit) ||
            (int)$limit<1 || (int)$limit>RPI_Engine::MAX_ROWS) throw new RuntimeException('Invalid history page.');
        return self::history_detail($job,(int)$offset,(int)$limit);
    }

    /** Confirm native mapped values on an interrupted import. Never replay the content writer. */
    public static function reconcile($request): array {
        $data = $request->get_json_params();
        if (($data['confirm']??false)!==true || !is_int($data['row']??null) || $data['row']<2) throw new RuntimeException('Confirm the inspected record and its source row.');
        return RPI_Journal::locked(static function () use ($data) {
            $job = RPI_Journal::require_job($data['token']??null);
            $row = $data['row'];
            if ($row<$job['cursor']+2) {
                $receipt = RPI_Journal::results($job,$row-2,1)[0]??[];
                if (!empty($receipt['reconciled'])) return self::history_detail($job);
            }
            $pending = $job['pending']??[];
            if (isset($pending['partial_fields']) || $job['status']!=='interrupted' || ($pending['operation']??'')!=='import' || ($pending['row']??0)!==$row
                || $row!==$job['cursor']+2) throw new RuntimeException('Verify the pending import row at its saved cursor.',409);
            $snapshot = RPI_Journal::snapshot($job['token'],$row);
            if ($snapshot['id']!==$pending['id'] || $snapshot['slug']!==$pending['slug']) throw new RuntimeException('The pending identity and recovery snapshot differ.',409);
            $snapshot = RPI_Schema::read_only(static fn()=>RPI_Recovery::verify_outcome($job['pod'],$snapshot,($data['allow_live']??false)===true));
            $created = empty($snapshot['id']);
            $can_restore = $created ? !empty($snapshot['created_draft'])
                : RPI_Schema::read_only(static fn()=>RPI_Recovery::supported($snapshot,RPI_Engine::schema($job['pod'])));
            $held = RPI_Work::hold_interrupted($job);
            RPI_Journal::save_snapshot($job['token'],$row,$snapshot);
            $message = $created && !$can_restore ? 'Draft creation verified. The worker stopped before saving a complete Trash snapshot.' : 'Mapped values verified after interruption. Check any external save hooks separately.';
            RPI_Journal::record($job,['row'=>$row,'slug'=>$snapshot['slug'],'id'=>$snapshot['record_id'],'status'=>$created ? 'created' : 'updated','reconciled'=>true,
                'rolled_back'=>false,'can_rollback'=>$can_restore,'message'=>RPI_SEO_Index::receipt($message, $snapshot['record_id'], $snapshot['fields']['seo'] ?? [], $snapshot['status'] ?? null)]);
            $job['cursor']++;
            $job['pending'] = null;
            $job['status'] = $held ? 'running' : 'stopped';
            RPI_Journal::save($job);
            return self::history_detail($job);
        });
    }

    public static function partial_review($request): array {
        $data = $request->get_json_params();
        $row = $data['row'] ?? null;
        if (!is_int($row) || $row < 2) throw new RuntimeException('Choose the interrupted source row.');
        $job = RPI_Journal::require_job($data['token'] ?? null);
        $review = RPI_Schema::read_only(static fn() => RPI_Partial_Recovery::inspect($job, $row));
        $expires = time() + 900;
        return ['row'=>$row, 'operation'=>$review['pending']['operation'], 'fields'=>$review['states'], 'current'=>$review['snap']['after'], 'expires'=>$expires,
            'live'=>in_array($review['snap']['status'], RPI_Engine::LIVE_STATUSES, true),
            'approval'=>$review['eligible'] ? RPI_Partial_Recovery::signature($job['token'], $row, $expires, $review['evidence']) : null];
    }

    public static function partial_restore($request): array {
        $data = $request->get_json_params();
        $row = $data['row'] ?? null;
        if (!is_int($row) || $row < 2 || ($data['confirm'] ?? false) !== true) throw new RuntimeException('Review and confirm this row.');
        return RPI_Journal::locked(static function () use ($data, $row) {
            $job = RPI_Journal::require_job($data['token'] ?? null);
            if (RPI_Rollback_Run::active($job)) throw new RuntimeException('Stop the background rollback before recovering an individual row.',409);
            $token = $job['token'];
            $receipt = RPI_Journal::results($job, $row - 2, 1)[0] ?? [];
            if (!empty($receipt['partial_recovery']) && !empty($receipt['rolled_back'])) return self::history_detail($job);
            $review = RPI_Schema::read_only(static fn() => RPI_Partial_Recovery::inspect($job, $row));
            $snap = $review['snap'];
            $expires = $data['expires'] ?? null;
            if (!$review['eligible'] || !is_int($expires) || $expires <= time() || !is_string($data['approval'] ?? null) ||
                !hash_equals(RPI_Partial_Recovery::signature($token, $row, $expires, $review['evidence']), $data['approval'])) {
                throw new RuntimeException('The recovery review changed or expired. Inspect the current fields again.', 409);
            }
            if (in_array($snap['status'], RPI_Engine::LIVE_STATUSES, true) && ($data['allow_live'] ?? false) !== true) {
                throw new RuntimeException('Confirm recovery of this live record.', 403);
            }
            $pending = $review['pending'];
            $operation = $pending['operation'];
            if ($operation === 'rollback' && (($receipt['status'] ?? '') !== 'updated' || $receipt['id'] !== $snap['id'] || $receipt['slug'] !== $snap['slug'])) {
                throw new RuntimeException('The original updated receipt is unavailable.', 409);
            }
            RPI_Journal::flush_receipt($job);
            $job['pending'] = $pending;
            $job['pending']['partial_fields'] = $review['writes'];
            $job['status'] = 'interrupted';
            RPI_Journal::save($job);
            if ($operation !== 'rollback') RPI_Work::remove($token);
            RPI_Recovery::restore($job['pod'], $snap, $review['restore']);
            if ($operation === 'import') {
                $receipt = ['row'=>$row, 'id'=>$snap['id'], 'slug'=>$snap['slug'], 'status'=>'aborted'];
                $job['cursor']++;
            }
            $message = 'Interrupted row restored to its original mapped values.';
            if ($operation === 'failed_update') {
                $message = $receipt['message'].' Mapped fields restored to their original values.';
                unset($receipt['may_review_recovery']);
            }
            $receipt['message'] = RPI_SEO_Index::receipt($message, $snap['id'], $snap['fields']['seo'], $snap['status']);
            $receipt['partial_recovery'] = true;
            $receipt['rolled_back'] = true;
            $receipt['can_rollback'] = false;
            $job['status'] = $operation === 'rollback' && ($job['pending']['previous_status'] ?? '') === 'completed' ? 'completed' : 'stopped';
            $job['pending'] = null;
            RPI_Journal::record($job, $receipt);
            RPI_Journal::save($job);
            return self::history_detail($job);
        });
    }

    /** Bind this operator's approval to one original before-image and its import. */
    private static function rollback_digest(string $token,int $row,array $snapshot,int $until): string {
        return hash_hmac('sha256',serialize(['rollback-v1',get_current_blog_id(),get_current_user_id(),$token,$row,$until,$snapshot]),wp_salt('nonce'));
    }

    public static function rollback_review($request): array {
        $data=$request->get_json_params();
        $job=RPI_Journal::require_job($data['token']??null);
        $offset=$data['offset']??0;
        $limit=$data['limit']??50;
        if (!is_int($offset) || $offset<0 || $offset>$job['cursor'] || !is_int($limit) || $limit<1 || $limit>50) {
            throw new RuntimeException('Choose up to 50 consecutive import receipts.');
        }
        if (!in_array($job['status'],['completed','stopped'],true) || !empty($job['pending'])) {
            throw new RuntimeException('Complete or resolve the import before reviewing a rollback.',409);
        }
        return RPI_Schema::read_only(static function () use ($job,$offset,$limit) {
            $rows=[];
            $schema=null;
            $until=time()+HOUR_IN_SECONDS;
            foreach (RPI_Journal::results($job,$offset,$limit) as $result) {
                $row=self::inspect_rollback($job,$result,$schema,$snapshot);
                if (!empty($row['eligible'])) {
                    unset($row['eligible']);
                    $row['approval']=self::rollback_digest($job['token'],$result['row'],$snapshot,$until);
                }
                $rows[]=$row;
            }
            return ['offset'=>$offset,'expires'=>$until,'rows'=>$rows];
        });
    }

    /** Shared read-only eligibility check for a receipt. */
    public static function inspect_rollback(array $job,array $result,?array &$schema,?array &$snapshot): array {
        $snapshot=null;
        $row=['row'=>$result['row'],'slug'=>$result['slug'],'status'=>$result['status']];
        if (!empty($result['rolled_back'])) {
            $row['message']='Already restored.';
        } elseif (empty($result['can_rollback'])) {
            $row['message']=$result['status']==='skipped' ? 'No imported change.' : 'Individual recovery required.';
        } else {
            try {
                $snapshot=RPI_Recovery::receipt_snapshot($job['token'],$result);
                $schema ??= RPI_Engine::schema($job['pod']);
                if ($result['status'] === 'created') {
                    self::check_created_draft($job['pod'], $snapshot, $schema, false);
                } else {
                    RPI_Recovery::prepare($job['pod'],$snapshot,true,false,$schema);
                }
                $row['fields']=count($snapshot['before']);
                $row['live']=in_array($snapshot['status'],RPI_Engine::LIVE_STATUSES,true);
                $row['eligible']=true;
            } catch (RuntimeException $error) {
                if ($error->getCode()===503) throw $error;
                $row['message']=$error->getMessage();
            }
        }
        return $row;
    }

    public static function rollback_run($request): array {
        return RPI_Rollback_Run::request($request->get_json_params());
    }

    private static function check_created_draft(string $type, array $snapshot, array $schema, bool $trashed): void {
        if (hash('sha256', serialize($schema)) !== $snapshot['schema_hash']) throw new RuntimeException('The reviewed schema changed.', 409);
        RPI_Draft_Recovery::check($type, $snapshot, $trashed);
    }

    public static function rollback($request): array {
        $data = $request->get_json_params();
        if (($data['confirm'] ?? false) !== true || !is_int($data['row'] ?? null)) {
            throw new RuntimeException('Confirm the rollback and specify a CSV record number.');
        }
        return RPI_Journal::locked(static fn() => self::rollback_locked($data));
    }

    /** Invoke under the site writer lock. Commit the background position with its receipt. */
    public static function rollback_locked(array $data, ?string $run_key=null): array {
        $job = RPI_Journal::require_job($data['token'] ?? null);
        if (RPI_Rollback_Run::active($job) && $run_key !== $job['rollback_run']['key']) {
            throw new RuntimeException('Stop the background rollback before restoring an individual row.',409);
        }
        $verify = ($data['verify_restored'] ?? false) === true;
        $pending = $job['pending'] ?? [];
        $retry_trash = ($data['retry_trash'] ?? false) === true && !empty($pending['trash_draft']);
        $recovering = $job['status'] === 'interrupted' && ($verify || $retry_trash) && ($pending['operation'] ?? '') === 'rollback'
            && ($pending['row'] ?? null) === $data['row'];
        if (!$recovering && !in_array($job['status'], ['completed', 'stopped'], true)) throw new RuntimeException('Complete or stop the import before restoring a row.', 409);
        $offset = $data['row']-2;
        $result = $offset>=0 ? (RPI_Journal::results($job,$offset,1)[0]??null) : null;
        if (!$result || $result['row']!==$data['row']) throw new RuntimeException('Completed row unavailable.',404);
        $batch=array_key_exists('approval',$data);
        if ($result['rolled_back']) return $batch ? ['row'=>$result['row'],'rolled_back'=>true] : self::history_detail($job);
        if (!$result['can_rollback']) throw new RuntimeException('This row requires manual recovery.', 409);
        $snapshot = RPI_Recovery::receipt_snapshot($job['token'],$result);
        if ($batch && ($verify || !is_int($data['expires']??null) || $data['expires']<=time() ||
            !is_string($data['approval']) || !hash_equals(self::rollback_digest($job['token'],$data['row'],$snapshot,$data['expires']),$data['approval']))) {
            throw new RuntimeException('Review this rollback page again before restoring its rows.',409);
        }
        if ($verify && !$recovering) throw new RuntimeException('There is no interrupted restore for this row.', 409);
        $created = $result['status'] === 'created';
        if ($created) {
            if (($data['trash_draft'] ?? false) !== true) throw new RuntimeException('Confirm moving this imported draft to WordPress Trash.', 403);
            self::check_created_draft($job['pod'], $snapshot, RPI_Engine::schema($job['pod']), $verify);
        } else {
            $restore = RPI_Recovery::prepare($job['pod'], $snapshot, ($data['allow_live'] ?? false) === true, $verify);
        }
        RPI_Journal::flush_receipt($job);
        if ($recovering && $verify) {
            $result['rolled_back'] = true;
            $result['can_rollback'] = false;
            if (!$created) $result['message'] = RPI_SEO_Index::receipt('Mapped fields restored.', $result['id'], $snapshot['fields']['seo'] ?? [], $snapshot['status'] ?? null);
            $job['status'] = ($pending['previous_status'] ?? '') === 'completed' ? 'completed' : 'stopped';
            $job['pending'] = null;
            RPI_Journal::record($job,$result);
            RPI_Journal::save($job);
            return self::history_detail($job);
        }
        $prior_status = $recovering ? $pending['previous_status'] : $job['status'];
        $job['status'] = 'interrupted';
        $job['pending'] = ['row' => $data['row'], 'id' => $result['id'], 'slug' => $result['slug'], 'operation' => 'rollback', 'previous_status' => $prior_status, 'trash_draft' => $created];
        RPI_Journal::save($job);
        try {
            if ($created) RPI_Draft_Recovery::trash($job['pod'], $snapshot);
            else RPI_Recovery::restore($job['pod'], $snapshot, $restore);
        } catch (Throwable $error) {
            throw new RuntimeException('Rollback stopped. Inspect the partial result against its saved snapshot.', 409);
        }
        $result['rolled_back'] = true;
        $result['can_rollback'] = false;
        if (!$created) $result['message'] = RPI_SEO_Index::receipt('Mapped fields restored.', $result['id'], $snapshot['fields']['seo'] ?? [], $snapshot['status'] ?? null);
        $job['status'] = $prior_status;
        $job['pending'] = null;
        RPI_Journal::record($job,$result);
        if ($run_key !== null) {
            --$job['rollback_run']['remaining'];
            ++$job['rollback_run']['restored'];
        }
        RPI_Journal::save($job);
        return ($batch || $run_key !== null) ? ['row'=>$result['row'],'rolled_back'=>true] : self::history_detail($job);
    }

    public static function forget($request): array {
        $data = $request->get_json_params();
        if (($data['confirm'] ?? false) !== true) throw new RuntimeException('Explicit confirmation required to forget history.');
        return RPI_Journal::locked(static function () use ($data) {
            $job = RPI_Journal::find($data['token'] ?? null);
            if (!$job) return ['forgotten' => true];
            if (RPI_Rollback_Run::active($job)) throw new RuntimeException('Stop the background rollback before deleting this import.',409);
            if ($job['status']==='running' && ($data['stop_running']??false)!==true) throw new RuntimeException('Confirm stopping this running import before deleting it.',409);
            // Revoking the plan first prevents an old execute request from recreating the job.
            self::revoke_session($job['token']);
            RPI_Work::remove($job['token']);
            return ['forgotten' => RPI_Journal::forget($job)];
        });
    }
}
add_action('rest_api_init', [RPI_REST::class, 'routes']);
