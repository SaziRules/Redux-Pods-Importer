<?php
if (!defined('WP_CLI') || !WP_CLI) return;
require_once __DIR__.'/receipt-audit.php';

/** Stream a local source into a review or an approved durable queue. */
final class RPI_CLI {
    private const MAX_BYTES = 67108864;
    private const MAX_ROWS = 20000;
    private const MAX_CELLS = 500000;

    private static function local(string $path): string {
        $file = !wp_is_stream($path) ? realpath($path) : false;
        if (!$file || !is_file($file) || !is_readable($file)) throw new RuntimeException('Choose a readable local file.');
        return $file;
    }

    private static function config_file(string $path): array {
        $json = file_get_contents(self::local($path), false, null, 0, 262145);
        $config = is_string($json) && strlen($json) <= 262144 ? json_decode($json, true) : null;
        if (!is_array($config)) throw new RuntimeException('Choose a valid local JSON configuration up to 256 KiB.');
        return $config;
    }

    private static function inputs(array $args,array $assoc): array {
        if (!current_user_can('manage_options')) throw new RuntimeException('Select an authorized administrator with --user.');
        $path = self::local($args[0]??'');
        $ext = strtolower(pathinfo($path,PATHINFO_EXTENSION));
        if (!in_array($ext,['csv','tsv','txt','ndjson','jsonl'],true)) throw new RuntimeException('Streaming imports accept CSV, TSV, delimited TXT or JSON Lines.');
        $origin = $assoc['from-import']??null;
        if (isset($assoc['config']) === ($origin!==null)) throw new RuntimeException('Choose one configuration with --config or --from-import.');
        if ($origin!==null) {
            $job = RPI_Journal::require_job($origin);
            $setup = RPI_Journal::setup($origin);
            if (in_array($job['status'],['running','forgetting'],true) || empty($setup['configuration'])) throw new RuntimeException('Stop the active import and save its configuration in Import History.');
            $saved = $setup['configuration'];
            $config = ['pod'=>$setup['pod'],'mapping'=>array_filter($saved['mapping'],static fn($column)=>$column!==''),'options'=>$saved['options']];
            $schema = RPI_Schema::read_only(static fn()=>RPI_Engine::schema($setup['pod']));
            foreach ($config['mapping'] as $key=>$_) {
                $field = $schema[$key]??null;
                if (!$field || !($field['supported']??true) || [$field['group'],$field['type'],$field['target']??'',!empty($field['multiple'])]!==($saved['types'][$key]??null)) {
                    throw new RuntimeException('A saved destination changed. Update the configuration in Import History.');
                }
            }
            $config['delimiter']=$setup['delimiter']??',';
        } else {
            $config = self::config_file($assoc['config']);
        }
        if (!is_array($config) || !is_string($config['pod']??null) || !is_array($config['mapping']??null) ||
            !is_array($config['options']??[]) || array_diff_key($config,array_flip(['pod','mapping','options','delimiter']))) {
            throw new RuntimeException('The JSON configuration needs a Pod, a destination-to-column mapping and valid import options.');
        }
        $config['options'] ??= [];
        $config['delimiter'] = $ext==='tsv' ? "\t" : ($config['delimiter']??',');
        if (!in_array($config['delimiter'],[',',';',"\t"],true)) throw new RuntimeException('Unsupported delimiter.');
        if ($origin!==null) {
            $config['revision_of']=$origin;
            $config['setup_revision']=$setup['revision'];
        }
        if (in_array($ext, ['jsonl','ndjson'], true)) $config['format'] = 'ndjson';
        ksort($config['mapping']);
        ksort($config['options']);
        return [$path,$config];
    }

    /**
     * Compare committed row receipts with current native fields and references.
     *
     * ## OPTIONS
     *
     * <token>
     * : Completed or stopped import owned by the selected administrator.
     *
     * [--offset=<offset>]
     * : Number of committed source rows to skip.
     *
     * [--limit=<limit>]
     * : Maximum number of committed rows to inspect.
     *
     * [--strict]
     * : Exit with status 1 for differences, unverified rows, schema changes or published SEO notices.
     *
     * @subcommand audit
     */
    public function audit(array $args, array $assoc): void {
        try {
            $offset = filter_var($assoc['offset'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
            $remaining = filter_var($assoc['limit'] ?? PHP_INT_MAX, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($offset === false || $remaining === false) throw new RuntimeException('Choose a nonnegative offset and a positive limit.');
            $counts = [];
            $notices = 0;
            do {
                $page = RPI_Receipt_Audit::page($args[0], $offset, min(50,$remaining));
                foreach ($page['rows'] as $row) {
                    $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;
                    if (!empty($row['seo_index_notice'])) ++$notices;
                    WP_CLI::line(wp_json_encode(['kind'=>'row'] + $row, JSON_THROW_ON_ERROR));
                }
                $n = count($page['rows']);
                $offset += $n;
                $remaining -= $n;
                if (wp_cache_supports('flush_runtime')) wp_cache_flush_runtime();
            } while ($n && $remaining && $offset < $page['committed']);
            unset($page['rows']);
            WP_CLI::line(wp_json_encode(['kind'=>'summary','counts'=>$counts,'seo_notices'=>$notices] + $page, JSON_THROW_ON_ERROR));
            if (($assoc['strict'] ?? false) === true && ($notices || array_diff_key($counts, ['matched'=>true,'skipped'=>true]))) WP_CLI::halt(1);
        } catch (Throwable $error) { WP_CLI::error($error->getMessage()); }
    }

    /**
     * Inspect the Yoast search index for one published Pods post.
     *
     * ## OPTIONS
     *
     * <pod>
     * : Destination Pod machine name.
     *
     * <post-id>
     * : Published WordPress post ID.
     *
     * [--refresh]
     * : Ask Yoast to refresh this post in an environment where indexing is enabled.
     *
     * [--review-hash=<hash>]
     * : Digest from the preceding read-only review for this post and administrator.
     *
     * @subcommand seo-index
     */
    public function seo_index(array $args, array $assoc): void {
        try {
            if (!ctype_digit($args[1]) || (int)$args[1] < 1) throw new RuntimeException('Choose a valid WordPress post ID.');
            $refresh = ($assoc['refresh'] ?? false) === true;
            if ($refresh !== isset($assoc['review-hash'])) throw new RuntimeException('Use --refresh with the current --review-hash.');
            $result = $refresh ? RPI_SEO_Index::refresh($args[0], (int)$args[1], $assoc['review-hash'])
                : RPI_SEO_Index::review($args[0], (int)$args[1]);
            WP_CLI::line(wp_json_encode($result, JSON_THROW_ON_ERROR));
        } catch (Throwable $error) { WP_CLI::error($error->getMessage()); }
    }

    /**
     * List the current user's saved export preset IDs and names.
     *
     * ## OPTIONS
     *
     * <pod>
     * : Destination Pod machine name.
     *
     * @subcommand export-presets
     */
    public function export_presets(array $args): void {
        try {
            $result = RPI_Export::presets(['action'=>'list','pod'=>$args[0]]);
            WP_CLI::line(wp_json_encode($result['presets'], JSON_THROW_ON_ERROR));
        } catch (Throwable $error) { WP_CLI::error($error->getMessage()); }
    }

    /**
     * Export selected fields to a new local file using the same projections as Pods Explorer.
     *
     * ## OPTIONS
     *
     * <pod>
     * : Destination Pod machine name.
     *
     * <output>
     * : Local destination file, which must be new.
     *
     * [--config=<path>]
     * : JSON object containing columns, filter and format.
     *
     * [--preset=<id>]
     * : An export preset belonging to the selected user and Pod.
     */
    public function export(array $args, array $assoc): void {
        try {
            if (!current_user_can('manage_options')) throw new RuntimeException('Select an authorized administrator with --user.');
            if (isset($assoc['config']) === isset($assoc['preset'])) throw new RuntimeException('Choose --config or --preset.');
            [$pod, $output] = $args;
            $selection = isset($assoc['preset'])
                ? RPI_Export::presets(['action'=>'load','pod'=>$pod,'id'=>$assoc['preset']])
                : self::config_file($assoc['config']);
            if (array_diff_key($selection, array_flip(['columns','filter','format']))) throw new RuntimeException('Choose columns, filters and a format for export.');
            $config = ['pod'=>$pod,'download_format'=>$selection['format'] ?? 'csv'] + $selection;
            $total = RPI_Export::write_file($output, $config);
            WP_CLI::success("Exported $total records.");
        } catch (Throwable $error) { WP_CLI::error($error->getMessage()); }
    }

    private static function rows(string $path,array $config,array &$summary): Generator {
        $stream = fopen($path,'rb');
        if (!$stream) throw new RuntimeException('Cannot open the source file.');
        try {
            $table = ($config['format'] ?? '') === 'ndjson'
                ? RPI_Structured::json_lines($stream, self::MAX_BYTES, self::MAX_ROWS, self::MAX_CELLS)
                : RPI_Delimited::table($stream, $config['delimiter'], self::MAX_BYTES, self::MAX_ROWS, self::MAX_CELLS);
            $digest = hash_init('sha256',HASH_HMAC,wp_salt('nonce'));
            hash_update($digest,serialize(['rpi-cli-review-v1',get_current_blog_id(),get_current_user_id(),$config,$table['headers']]));
            $records = $table['rows'];
            $table['rows'] = (static function () use ($records,$digest) {
                foreach ($records as $record) {
                    hash_update($digest,serialize($record));
                    yield $record;
                }
            })();
            $summary = ['headers'=>$table['headers'],'total'=>0,'blocked'=>0,'live'=>0,'counts'=>['create'=>0,'update'=>0,'skip'=>0]];
            foreach (RPI_Engine::plan_rows($config['pod'],$table,$config['mapping'],$config['options'],self::MAX_BYTES) as $item) {
                ++$summary['total'];
                if ($item['errors']) ++$summary['blocked'];
                if (isset($summary['counts'][$item['action']])) ++$summary['counts'][$item['action']];
                if ($item['action']==='update' && in_array($item['status'],RPI_Engine::LIVE_STATUSES,true)) ++$summary['live'];
                hash_update($digest,serialize($item));
                yield $item;
                if ($summary['total']%100===0 && wp_cache_supports('flush_runtime')) wp_cache_flush_runtime();
            }
            $summary['review_hash'] = hash_final($digest);
        } finally { fclose($stream); }
    }

    /**
     * Print one JSON review record per line, followed by the signed summary.
     *
     * ## OPTIONS
     *
     * <source>
     * : Local CSV, TSV, delimited TXT or JSON Lines file.
     *
     * [--config=<path>]
     * : Local JSON file with pod, mapping, options and optional delimiter.
     *
     * [--from-import=<token>]
     * : Use the current saved configuration of an import in your History.
     */
    public function review($args,$assoc): void {
        try {
            [$path,$config] = self::inputs($args,$assoc);
            $summary = [];
            RPI_Schema::read_only(static function () use ($path,$config,&$summary) {
                foreach (self::rows($path,$config,$summary) as $item) {
                    WP_CLI::line(wp_json_encode(['kind'=>'row']+array_intersect_key($item,array_flip(['row','action','slug','id','errors','warnings','changes'])),JSON_THROW_ON_ERROR));
                }
            });
            WP_CLI::line(wp_json_encode(['kind'=>'summary']+$summary,JSON_THROW_ON_ERROR));
            if ($summary['blocked']) WP_CLI::halt(2);
        } catch (Throwable $error) { WP_CLI::error($error->getMessage()); }
    }

    /**
     * Revalidate the review and enqueue its immutable records.
     *
     * ## OPTIONS
     *
     * <source>
     * : Local source used for review.
     *
     * [--config=<path>]
     * : Reviewed configuration.
     *
     * [--from-import=<token>]
     * : Use the same saved import configuration as the review.
     *
     * --review-hash=<digest>
     * : Digest from the final JSON review line.
     *
     * [--confirm]
     * : Approve execution of this review.
     *
     * [--allow-live]
     * : Explicitly approve reviewed updates of live records.
     *
     * [--run-at=<utc>]
     * : Earliest execution time in UTC, such as 2027-01-15T10:30:00Z.
     */
    public function queue($args,$assoc): void {
        try {
            [$path,$config] = self::inputs($args,$assoc);
            $expected = $assoc['review-hash']??'';
            if (($assoc['confirm']??false)!==true || !is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected)) {
                throw new RuntimeException('Supply the signed review digest and explicit confirmation.');
            }
            $live = ($assoc['allow-live']??false)===true;
            $at = null;
            if (isset($assoc['run-at'])) {
                $value=$assoc['run-at'];
                $date=is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$value,new DateTimeZone('UTC')) : false;
                if (!$date || $date->format('Y-m-d\TH:i:s\Z')!==$value) throw new RuntimeException('Choose an exact UTC start time in YYYY-MM-DDTHH:MM:SSZ format.');
                $at=$date->getTimestamp();
            }
            $token = substr(hash_hmac('sha256',serialize(['cli',get_current_blog_id(),get_current_user_id(),$expected]),wp_salt('auth')),0,40);
            RPI_Work::install();
            $job = RPI_Journal::find($token);
            if ($job && $at!==null && $at!==($job['scheduled_for']??0)) throw new RuntimeException('This job already has a different start time.');
            if (!$job && $at!==null && $at<=time()) throw new RuntimeException('Choose a future scheduled start time.');
            if ($job && ($job['status']!=='running' || (RPI_Work::state($token)['state']??null)!=='foreground')) {
                WP_CLI::line(wp_json_encode(['token'=>$token,'status'=>$job['status'],'cursor'=>$job['cursor']]));
                return;
            }
            $summary = [];
            $approved = function () use ($path,$config,$expected,$live,&$summary) {
                yield from self::rows($path,$config,$summary);
                if (!hash_equals($expected,$summary['review_hash']) || $summary['blocked']) throw new RuntimeException('The reviewed input or destination changed. Run a fresh review.');
                if ($summary['live'] && !$live) throw new RuntimeException('Confirm reviewed live-record updates with --allow-live.');
            };
            $state = RPI_Work::state($token);
            if (!$state) {
                RPI_Work::stage($token,substr($expected,0,40),$approved());
            } elseif ($state['state']==='foreground' && $state['source_token']===substr($expected,0,40)) {
                // A previous invocation staged all rows before it could save or enqueue the journal.
                foreach ($approved() as $_) {}
            } else throw new RuntimeException('This review is already being prepared. Check the job before retrying.');
            $job = RPI_Journal::locked(static function () use ($token,$config,$summary,$live,$path,$at) {
                $state = RPI_Work::state($token);
                $job = RPI_Journal::find($token);
                if ($job && $at!==null && isset($job['background']) && $at!==($job['scheduled_for']??0)) {
                    throw new RuntimeException('This job already has a different start time.');
                }
                if ($job && ($job['status']!=='running' || ($state['state']??'')==='queued')) return $job;
                if (!$state || $state['state']!=='foreground' || (int)$state['expires']<=time()) throw new RuntimeException('The queued review has expired. Review again.');
                $origin=$config['revision_of']??null;
                if ($origin!==null && (in_array(RPI_Journal::require_job($origin)['status'],['running','forgetting'],true)
                    || (RPI_Journal::setup($origin)['revision']??0)!==$config['setup_revision'])) throw new RuntimeException('The saved import changed. Review again.');
                $job ??= RPI_Journal::start($token,['pod'=>$config['pod'],'row_count'=>$summary['total'],'live'=>$summary['live'],'revision_of'=>$origin,
                    'setup'=>['revision'=>1,'name'=>sanitize_file_name(basename($path)),'pod'=>$config['pod'],'headers'=>$summary['headers'],'delimiter'=>$config['delimiter'],
                        'configuration'=>RPI_REST::saved_configuration($config['pod'],$config['mapping'],$config['options'])]]);
                if ($at!==null && isset($job['scheduled_for']) && $job['scheduled_for']!==$at) throw new RuntimeException('This job already has a different start time.');
                $start_at=$at??($job['scheduled_for']??0);
                if ($start_at) $job['scheduled_for']=$start_at;
                $job['background'] = true;
                $job['live_consent'] = $live;
                RPI_Journal::save($job);
                RPI_Work::transition($token,'foreground','queued',$start_at);
                return $job;
            });
            WP_CLI::line(wp_json_encode(['token'=>$token,'status'=>$job['status'],'total'=>$job['total']]));
        } catch (Throwable $error) { WP_CLI::error($error->getMessage()); }
    }
}
WP_CLI::add_command('redux-import',RPI_CLI::class);
