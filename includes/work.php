<?php
if (!defined('ABSPATH')) exit;

/** Immutable approved rows, addressed by owner, plan and ordinal. */
final class RPI_Work {
    private const VERSION = '6';
    const TICK = 'rpi_process_import_queue';

    public static function table(string $suffix): string {
        global $wpdb;
        return $wpdb->prefix . 'rpi_work_' . $suffix;
    }

    private static function installed(): bool {
        return get_option('rpi_work_schema') === self::VERSION;
    }

    public static function install(): void {
        if (self::installed()) return;
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $jobs = self::table('jobs');
        $rows = self::table('rows');
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE $jobs (
            token char(40) NOT NULL,
            owner_id bigint(20) unsigned NOT NULL,
            source_token char(40) NOT NULL,
            row_token char(40) NOT NULL DEFAULT '',
            state varchar(12) NOT NULL,
            expires bigint(20) unsigned NOT NULL,
            last_run bigint(20) unsigned NOT NULL,
            available_at bigint(20) unsigned NOT NULL DEFAULT 0,
            source_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
            upload_manifest longtext NULL,
            PRIMARY KEY  (token),
            KEY ready (state,last_run),
            KEY source_owner (owner_id,source_token,state),
            KEY due (state,available_at),
            KEY expiration (expires)
        ) ENGINE=InnoDB $charset;");
        dbDelta("CREATE TABLE $rows (
            token char(40) NOT NULL,
            ordinal int unsigned NOT NULL,
            payload longtext NOT NULL,
            PRIMARY KEY  (token,ordinal)
        ) ENGINE=InnoDB $charset;");
        $receipts = self::table('receipts');
        dbDelta("CREATE TABLE $receipts (
            owner_id bigint(20) unsigned NOT NULL,
            token char(40) NOT NULL,
            source_row bigint(20) unsigned NOT NULL,
            payload longtext NOT NULL,
            PRIMARY KEY  (owner_id,token,source_row)
        ) ENGINE=InnoDB $charset;");
        foreach ([$jobs,$rows,$receipts] as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                throw new RuntimeException('Cannot install durable import storage.', 503);
            }
        }
        $wpdb->get_results("SELECT row_token,available_at,source_bytes,upload_manifest FROM $jobs WHERE 1=0");
        if ($wpdb->last_error) throw new RuntimeException('Cannot verify the upgraded job schema.',503);
        update_option('rpi_work_schema', self::VERSION, false);
    }

    public static function activate(): void {
        self::install();
        self::schedule();
    }

    /** Only the current building reservation can insert these immutable ordinals. */
    private static function append_rows(string $token,int $owner,string $batch,array $records): void {
        global $wpdb;
        $rows=self::table('rows');
        $jobs=self::table('jobs');
        $selects=[];
        $values=[];
        foreach ($records as $ordinal=>$payload) {
            $selects[]=$selects ? 'SELECT %d,%s' : 'SELECT %d AS ordinal,%s AS payload';
            $values[]=$ordinal;
            $values[]=$payload;
        }
        $incoming=implode(' UNION ALL ',$selects);
        $sql="INSERT INTO $rows (token,ordinal,payload)
            SELECT j.row_token, incoming.ordinal, incoming.payload FROM $jobs j
            CROSS JOIN ($incoming) incoming
            WHERE j.token=%s AND j.owner_id=%d AND j.state='building' AND j.row_token=%s";
        $values[]=$token;
        $values[]=$owner;
        $values[]=$batch;
        if ($wpdb->query($wpdb->prepare($sql,$values))!==count($records)) {
            throw new RuntimeException('Cannot store approved rows for this reservation.',503);
        }
    }

    /** Serialize quota checks and reservations under the site writer lock. */
    public static function check_source_allowance(int $source_bytes): void {
        global $wpdb;
        $jobs=self::table('jobs');
        $owner=get_current_user_id();
        $retained=$wpdb->get_var($wpdb->prepare("SELECT SUM(source_bytes) FROM $jobs WHERE owner_id=%d AND source_bytes>0",$owner));
        if ($wpdb->last_error) throw new RuntimeException('Cannot check private source storage.',503);
        if ((int)$retained+$source_bytes>RPI_Browser_Source::OWNER_BYTES) throw new RuntimeException('The private upload allowance is full. Close an unused source or let its cache expire.',409);
    }

    public static function stage(string $token, string $source, iterable $items, int $source_bytes=0): void {
        if (!self::installed()) throw new RuntimeException('Open the importer in WordPress admin to upgrade its job storage.', 503);
        self::schedule();
        global $wpdb;
        $jobs = self::table('jobs');
        // Every reservation has its own row namespace, including retries of a deterministic CLI job token.
        $batch = bin2hex(random_bytes(20));
        $owner = get_current_user_id();
        $reserve = static function () use ($wpdb,$jobs,$token,$owner,$source,$batch,$source_bytes) {
            if ($source_bytes) {
                self::check_source_allowance($source_bytes);
            }
            if (!$wpdb->insert($jobs, ['token'=>$token,'owner_id'=>$owner,'source_token'=>$source,'row_token'=>$batch,
                    'state'=>'building','expires'=>time()+HOUR_IN_SECONDS,'last_run'=>0,'source_bytes'=>$source_bytes])) {
                throw new RuntimeException('Cannot reserve private work storage.',503);
            }
            return [];
        };
        if ($source_bytes) RPI_Journal::locked($reserve);
        else $reserve();
        $records=[];
        $bytes=0;
        $next=0;
        try {
            foreach ($items as $ordinal=>$item) {
                if ($ordinal!==$next++) throw new RuntimeException('Approved rows must use consecutive ordinals.',503);
                if ($ordinal>0 && $ordinal%200===0 && $wpdb->update($jobs,['expires'=>time()+HOUR_IN_SECONDS],
                    ['token'=>$token,'owner_id'=>$owner,'state'=>'building','row_token'=>$batch])===false) {
                    throw new RuntimeException('Cannot renew the private plan while preparing rows.',503);
                }
                $payload = wp_json_encode($item, JSON_UNESCAPED_UNICODE);
                if ($payload===false) throw new RuntimeException('Cannot encode the approved row.',503);
                $size=strlen($payload);
                if ($records && (count($records)>=50 || $bytes+$size>262144)) {
                    self::append_rows($token,$owner,$batch,$records);
                    $records=[];
                    $bytes=0;
                }
                $records[$ordinal]=$payload;
                $bytes+=$size;
            }
            if ($records) self::append_rows($token,$owner,$batch,$records);
            if ($wpdb->update($jobs, ['state'=>$source_bytes ? 'source' : 'foreground','expires'=>time()+HOUR_IN_SECONDS], ['token'=>$token,'owner_id'=>$owner,'state'=>'building','row_token'=>$batch]) !== 1) {
                throw new RuntimeException('Cannot publish the completed plan.', 503);
            }
        } catch (Throwable $error) {
            self::clear_batch($token,$batch);
            throw $error;
        }
    }

    public static function state(string $token): ?array {
        global $wpdb;
        if (!self::installed()) return null;
        $jobs = self::table('jobs');
        $row = $wpdb->get_row($wpdb->prepare("SELECT state, expires, source_token, row_token, available_at FROM $jobs WHERE token=%s AND owner_id=%d",
            $token, get_current_user_id()), ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('Cannot read approved job storage.', 503);
        return $row;
    }

    public static function item(string $token, int $ordinal): array {
        global $wpdb;
        $jobs = self::table('jobs');
        $rows = self::table('rows');
        $value = $wpdb->get_var($wpdb->prepare("SELECT r.payload FROM $jobs j JOIN $rows r ON r.token=CASE WHEN j.row_token='' THEN j.token ELSE j.row_token END
            WHERE j.owner_id=%d AND j.token=%s AND r.ordinal=%d", get_current_user_id(), $token, $ordinal));
        $item = is_string($value) ? json_decode($value, true) : null;
        if (!is_array($item)) throw new RuntimeException('The approved row is unavailable. Inspect import history.', 409);
        return $item;
    }

    /** Attach a separate editing session to the same immutable input. Caller holds the site lock. */
    public static function lease_source(string $lease,string $dataset): void {
        global $wpdb;
        $state=self::state($dataset);
        if (($state['state']??'')!=='source' || (int)$state['expires']<=time()) throw new RuntimeException('The original upload expired. Attach a source file again.',410);
        $table=self::table('jobs');
        $expires=time()+HOUR_IN_SECONDS;
        if ($wpdb->update($table,['expires'=>$expires],['owner_id'=>get_current_user_id(),'token'=>$dataset,'state'=>'source'])===false) {
            throw new RuntimeException('Cannot renew the private upload.',503);
        }
        $prior=self::state($lease);
        if ($prior && $prior['state']==='lease' && $prior['source_token']===$dataset) {
            if ($wpdb->update($table,['expires'=>$expires],['token'=>$lease,'state'=>'lease','owner_id'=>get_current_user_id()])===false) throw new RuntimeException('Cannot renew the upload session.',503);
            return;
        }
        if (!$wpdb->insert($table,['token'=>$lease,'owner_id'=>get_current_user_id(),'source_token'=>$dataset,'state'=>'lease','expires'=>$expires,'last_run'=>0])) {
            throw new RuntimeException('Cannot retain the private upload for this session.',503);
        }
    }

    public static function require_lease(string $lease,string $dataset): void {
        $link=self::state($lease);
        if (($link['state']??'')!=='lease' || $link['source_token']!==$dataset || (int)$link['expires']<=time()) {
            throw new RuntimeException('The private upload expired. Attach the source file again.',410);
        }
    }

    public static function source_records(string $lease,string $dataset,int $count): Generator {
        global $wpdb;
        self::require_lease($lease,$dataset);
        $jobs=self::table('jobs');
        $rows=self::table('rows');
        // Each stored item is a bounded block of input rows. Fetch one block on demand.
        for ($ordinal=0;$ordinal<$count;$ordinal++) {
            $json=$wpdb->get_var($wpdb->prepare("SELECT r.payload FROM $jobs j JOIN $rows r ON r.token=j.row_token
                WHERE j.token=%s AND j.owner_id=%d AND j.state='source' AND j.expires>%d AND r.ordinal=%d",$dataset,get_current_user_id(),time(),$ordinal));
            if ($wpdb->last_error) throw new RuntimeException('Cannot read private source data.',503);
            if ($json===null) throw new RuntimeException('A private source block is unavailable. Attach the file again.',410);
            $block=json_decode($json,true,512,JSON_THROW_ON_ERROR);
            if (!is_array($block) || !$block || count($block)>64 || array_keys($block)!==range(0,count($block)-1)) {
                throw new RuntimeException('The private upload has an invalid source block. Attach the file again.',409);
            }
            foreach ($block as $record) yield $record;
        }
    }

    public static function store_receipt(string $token,array $receipt): void {
        global $wpdb;
        $json = wp_json_encode($receipt);
        if ($json===false || $wpdb->replace(self::table('receipts'),['owner_id'=>get_current_user_id(),'token'=>$token,
            'source_row'=>$receipt['row'],'payload'=>$json])===false) throw new RuntimeException('Cannot persist a row receipt.',503);
    }

    public static function receipts(string $token,int $first,int $last): array {
        global $wpdb;
        $table = self::table('receipts');
        $payloads = $wpdb->get_col($wpdb->prepare("SELECT payload FROM $table WHERE owner_id=%d AND token=%s
            AND source_row BETWEEN %d AND %d ORDER BY source_row",get_current_user_id(),$token,$first,$last));
        if ($wpdb->last_error) throw new RuntimeException('Cannot read stored row receipts.',503);
        $records = [];
        foreach ($payloads as $payload) {
            $receipt = json_decode($payload,true);
            if (!is_array($receipt) || !isset($receipt['row'])) throw new RuntimeException('Unreadable stored receipt.',503);
            $records[$receipt['row']] = $receipt;
        }
        return $records;
    }

    public static function snapshot_keys(string $prefix, int $limit): array {
        global $wpdb;
        $keys = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM $wpdb->options
            WHERE option_name LIKE %s ORDER BY option_name LIMIT %d", $wpdb->esc_like($prefix).'%', $limit));
        if ($wpdb->last_error) throw new RuntimeException('Cannot enumerate recovery snapshots.', 503);
        return $keys;
    }

    public static function clear_receipts(string $token): void {
        global $wpdb;
        if ($wpdb->delete(self::table('receipts'),['owner_id'=>get_current_user_id(),'token'=>$token])===false) throw new RuntimeException('Cannot clear row receipts.',503);
    }

    public static function transition(string $token, string $from, string $to, ?int $available_at=null): void {
        global $wpdb;
        $changes = ['state'=>$to,'expires'=>0,'last_run'=>(int)floor(microtime(true)*1000)];
        if ($available_at!==null) $changes['available_at']=$available_at;
        $updated = $wpdb->update(self::table('jobs'), $changes,
            ['owner_id'=>get_current_user_id(),'token'=>$token,'state'=>$from]);
        if ($updated !== 1) throw new RuntimeException('The job state changed. Refresh import history.', 409);
    }

    public static function remove(string $token): void {
        $state = self::state($token);
        if (!$state) return;
        self::clear_batch($token,$state['row_token']);
        if ($state['state']==='lease') {
            global $wpdb;
            $table=self::table('jobs');
            $dataset=$state['source_token'];
            $leases=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE owner_id=%d AND source_token=%s AND state='lease'",get_current_user_id(),$dataset));
            if ($wpdb->last_error) throw new RuntimeException('Cannot check remaining upload sessions.',503);
            if (!(int)$leases && (self::state($dataset)['state']??'')==='source') self::remove($dataset);
        }
    }

    /** Keep the immutable suffix inert while the operator verifies a pending background import. */
    public static function hold_interrupted(array $job): bool {
        if (empty($job['background']) || $job['status'] !== 'interrupted' ||
            ($job['pending']['operation'] ?? '') !== 'import' || $job['cursor'] + 1 >= $job['total']) return false;
        $state = self::state($job['token'])['state'] ?? '';
        if ($state === 'recovery') return true;
        if (!in_array($state, ['queued','paused'], true)) return false;
        self::transition($job['token'], $state, 'recovery');
        return true;
    }

    private static function clear_batch(string $token,string $batch,?int $owner=null): void {
        global $wpdb;
        $guard = ['token'=>$token,'owner_id'=>$owner ?? get_current_user_id(),'row_token'=>$batch];
        // Existing version 1/2 jobs have an empty row_token and keep their original row keys.
        $row_key = $batch!=='' ? $batch : $token;
        if ($wpdb->update(self::table('jobs'),['state'=>'deleting','expires'=>time()],$guard)===false ||
            $wpdb->delete(self::table('rows'),['token'=>$row_key])===false ||
            $wpdb->delete(self::table('jobs'),$guard)===false) {
            throw new RuntimeException('Cannot clear approved row storage. Retry before removing recovery information.',503);
        }
    }

    public static function schedules(array $periods): array {
        $periods['rpi_minute'] = ['interval'=>60,'display'=>'Redux import queue'];
        return $periods;
    }

    public static function schedule(): void {
        if (!wp_next_scheduled(self::TICK)) {
            $result = wp_schedule_event(time()+60, 'rpi_minute', self::TICK, [], true);
            if (is_wp_error($result) || !$result) throw new RuntimeException('WordPress could not schedule import maintenance.', 503);
        }
    }

    public static function tick(): void {
        if (!self::installed()) {
            if (!get_option('rpi_work_schema')) return;
            self::install();
        }
        global $wpdb;
        $table = self::table('jobs');
        $previous = get_current_user_id();
        $deadline = microtime(true)+12;
        try {
            for ($n=0; $n<20 && microtime(true)<$deadline; $n++) {
                $entry = $wpdb->get_row($wpdb->prepare("SELECT token, owner_id FROM $table
                    WHERE (state IN ('queued','rollback') AND available_at<=%d) OR (expires>0 AND expires<=%d) ORDER BY last_run, token LIMIT 1", time(), time()), ARRAY_A);
                if (!$entry) break;
                $owner = (int)$entry['owner_id'];
                wp_set_current_user($owner);
                try {
                    RPI_Journal::locked(static function () use ($owner, $entry, $wpdb, $table) {
                        $token = $entry['token'];
                        if (get_current_user_id()!==$owner || !get_userdata($owner)) {
                            // Unapproved input still expires if its uploader leaves the site.
                            $source=$wpdb->get_row($wpdb->prepare("SELECT row_token FROM $table WHERE token=%s AND owner_id=%d
                                AND (source_bytes>0 OR state='lease') AND expires>0 AND expires<=%d",$token,$owner,time()),ARRAY_A);
                            if ($wpdb->last_error) throw new RuntimeException('Cannot verify expired source ownership.',503);
                            if ($source) {
                                self::clear_batch($token,$source['row_token'],$owner);
                                return [];
                            }
                            // Leave the owner's recovery journal intact. A missing account cannot run content jobs.
                            $changed = $wpdb->query($wpdb->prepare("UPDATE $table SET state='unowned', expires=0 WHERE token=%s AND owner_id=%d
                                AND NOT EXISTS (SELECT ID FROM $wpdb->users WHERE ID=%d)",$token,$owner,$owner));
                            if ($changed===false) throw new RuntimeException('Cannot pause a job with an unavailable owner.',503);
                            return [];
                        }
                        $state = self::state($token);
                        if (!$state) return [];
                        if ($state['expires'] && (int)$state['expires'] <= time()) {
                            self::remove($token);
                            return [];
                        }
                        if ($state['state'] === 'rollback') {
                            RPI_Rollback_Run::advance($token,$state['source_token']);
                            $wpdb->update($table,['last_run'=>(int)floor(microtime(true)*1000)],['token'=>$token,'state'=>'rollback']);
                            return [];
                        }
                        if ($state['state'] !== 'queued' || (int)$state['available_at']>time()) return [];
                        if (!user_can($owner, 'manage_options')) {
                            self::transition($token, 'queued', 'paused');
                            return [];
                        }
                        $job = RPI_Journal::require_job($token);
                        if (self::hold_interrupted($job)) return [];
                        if ($job['status'] === 'running') {
                            try {
                                $item = self::item($token, $job['cursor']);
                            } catch (RuntimeException $error) {
                                self::transition($token, 'queued', 'paused');
                                $job['queue_error'] = $error->getMessage();
                                RPI_Journal::save($job);
                                return [];
                            }
                            $progress = RPI_REST::apply_row($job, $item, (bool)$job['live_consent'],true);
                            if (!$progress['done'] && !$progress['stopped']) {
                                $wpdb->update($table, ['last_run'=>(int)floor(microtime(true)*1000)], ['token'=>$token]);
                                return [];
                            }
                        }
                        self::remove($token);
                        return [];
                    });
                } catch (RuntimeException $error) {
                    // A concurrent writer or unavailable database leaves the durable cursor for the next tick.
                    break;
                }
            }
        } finally {
            wp_set_current_user($previous);
        }
    }
}
add_filter('cron_schedules', [RPI_Work::class, 'schedules']);
add_action(RPI_Work::TICK, [RPI_Work::class, 'tick']);
