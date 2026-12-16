<?php
// Offline state-machine tests. WordPress storage, capabilities, wpdb and the content adapter are doubles.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('DB_NAME', 'synthetic');
define('HOUR_IN_SECONDS', 3600);
$GLOBALS['uid'] = 7;
$GLOBALS['writes'] = 0;
$GLOBALS['storage_calls'] = 0;
$GLOBALS['filters'] = [];
$GLOBALS['external_cache'] = false;
$GLOBALS['options'] = $GLOBALS['transients'] = [];
$GLOBALS['records'] = [101 => ['post_title' => 'Original', 'post_content' => 'Retained'], 102 => ['post_title' => 'Two']];
function wp_using_ext_object_cache() { return $GLOBALS['external_cache']; }
function wp_salt($scheme) { return 'synthetic-only-' . $scheme; }
function get_current_blog_id() { return 1; }
function get_current_user_id() { return $GLOBALS['uid']; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload) {
    $GLOBALS['storage_calls']++;
    if ($autoload !== false) throw new LogicException('Journal options must have autoload disabled.');
    $changed = get_option($key) !== $value;
    $GLOBALS['options'][$key] = $value;
    return $changed;
}
function delete_option($key) { $GLOBALS['storage_calls']++; unset($GLOBALS['options'][$key]); return true; }
function get_transient($key) {
    if (!$GLOBALS['external_cache'] && isset($GLOBALS['options']['_transient_timeout_' . $key]) &&
        $GLOBALS['options']['_transient_timeout_' . $key] < time()) {
        delete_transient($key);
        return false;
    }
    return $GLOBALS['transients'][$key] ?? false;
}
function set_transient($key, $value, $ttl) {
    $GLOBALS['storage_calls']++;
    $GLOBALS['transients'][$key] = $value;
    if (!$GLOBALS['external_cache']) {
        $GLOBALS['options']['_transient_' . $key] = $value;
        $GLOBALS['options']['_transient_timeout_' . $key] = time() + $ttl;
    }
    return $ttl === 3600;
}
function delete_transient($key) {
    if (!empty($GLOBALS['fail_revoke'])) return false;
    $GLOBALS['storage_calls']++;
    unset($GLOBALS['transients'][$key], $GLOBALS['options']['_transient_' . $key], $GLOBALS['options']['_transient_timeout_' . $key]);
    return true;
}
function add_action($hook, $callback) {}
function add_filter($hook, $callback, $priority, $accepted) {
    $GLOBALS['filters'][$hook][spl_object_id($callback)] = [$callback, $accepted];
}
function remove_filter($hook, $callback, $priority) {
    unset($GLOBALS['filters'][$hook][spl_object_id($callback)]);
    if (!$GLOBALS['filters'][$hook]) unset($GLOBALS['filters'][$hook]);
}
function apply_filters($hook, $value, ...$args) {
    foreach (($GLOBALS['filters'][$hook] ?? []) as [$callback, $accepted]) {
        $value = $callback(...array_slice([$value, ...$args], 0, $accepted));
    }
    return $value;
}
function current_user_can($cap, ...$args) { return get_current_user_id() === 7 || get_current_user_id() === 9; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid' && $action === 'wp_rest'; }
function get_post_type_object($type) { return (object)['cap' => (object)['edit_posts' => 'edit_posts']]; }
function get_post($id) { return (object)['guid'=>'test-'.$id, 'post_date'=>'prior', 'post_date_gmt'=>'prior', 'post_type' => 'specimen', 'post_name' => 'item-' . $id, 'post_status' => 'publish']; }
function is_wp_error($value) { return false; }
function wp_slash($data) { return $data; }
function wp_update_post($fields, $errors) {
    $id = $fields['ID'];
    unset($fields['ID']);
    $GLOBALS['records'][$id] = $fields + $GLOBALS['records'][$id];
    return $id;
}

class JournalTestDB {
    public $prefix = 'lab_';
    public $busy = false;
    function prepare($query, $value) { return $query; }
    function get_var($query) {
        if (str_contains($query, 'GET_LOCK')) {
            if ($this->busy) return '0';
            $this->busy = true;
        } else {
            $this->busy = false;
        }
        return '1';
    }
}
$GLOBALS['wpdb'] = new JournalTestDB();

class JournalRequest {
    private $params;
    function __construct(array $params) { $this->params = $params; }
    function get_param($key) { return $this->params[$key] ?? null; }
    function get_header($key) { return $this->params[$key] ?? null; }
    function get_json_params() { return $this->params; }
}

function wp_cache_supports($feature) { return false; }
class RPI_Engine {
    const MAX_BYTES=4194304;
    const MAX_ROWS = 1000;
    public static function is_reference($field) { return in_array($field['type'],['pick','file'],true); }
    public static function storage($id,$item,$schema) { return []; }
    public static function post_fields(array $core,array $seo): array { return $core; }
    const LIVE_STATUSES = ['publish', 'private', 'future'];
    const SEO = [];
    public static function schema($type) { return ['post_title' => ['type' => 'text', 'group' => 'Core']]; }
    public static function values($type, $id, $item) { return array_intersect_key($GLOBALS['records'][$id], $item['core']); }
    public static function plan_rows($type, $csv, $mapping, $options) {
        $plan = [];
        if (isset($GLOBALS['cache_reads'])) {
            // Exercise the Pods 3.3.9.2 cache hooks on a cold lookup and a repeat lookup.
            $mode = 'transient';
            $key = 'pods_test_schema';
            for ($i = 0; $i < 2; $i++) {
                $value = apply_filters('pods_view_cache_alt_get', false, $mode, $key)
                    ? apply_filters('pods_view_cache_alt_get_value', false, $mode, $key) : get_transient($key);
                $GLOBALS['cache_reads'][] = $value;
                if ($value === false && !apply_filters('pods_view_cache_alt_set', false, $mode, $key, $key, 'schema')) {
                    set_transient($key, 'schema', HOUR_IN_SECONDS);
                }
            }
        }
        foreach ($csv['rows'] as $index => $record) {
            $id = $record['id'];
            $plan[] = [
                'row' => $index + 2, 'slug' => 'item-' . $id, 'id' => $id, 'action' => 'update', 'status' => 'publish',
                'core' => ['post_title' => $record['title']], 'data' => [], 'seo' => [], 'errors' => empty($GLOBALS['blocked_row']) ? [] : ['Required field missing'], 'warnings' => [],
                'changes' => ['post_title' => ['before' => $GLOBALS['records'][$id]['post_title'], 'after' => $record['title']]],
                'schema_hash' => hash('sha256', serialize(self::schema($type))),
            ];
        }
        return $plan;
    }
    public static function write($type, $item, $allow_live) {
        if (!$allow_live) throw new LogicException('Missing live approval');
        $GLOBALS['writes']++;
        $GLOBALS['records'][$item['id']] = $item['core'] + $GLOBALS['records'][$item['id']];
        if (!empty($GLOBALS['fail_write'])) throw new RuntimeException('Synthetic interruption after field save');
        return $item['id'];
    }
}
// The integration suite exercises the SQL implementation on a real database.
class RPI_Work {
    private static array $receipts = [];
    public static function store_receipt($token,$rec) { self::$receipts[RPI_Journal::key($token)][$rec['row']]=$rec; }
    public static function receipts($token,$first,$last) {
        return array_filter(self::$receipts[RPI_Journal::key($token)]??[],fn($n)=>$n>=$first && $n<=$last,ARRAY_FILTER_USE_KEY);
    }
    public static function snapshot_keys($prefix, $limit) {
        return array_slice(array_values(array_filter(array_keys($GLOBALS['options']),fn($key)=>str_starts_with($key,$prefix))),0,$limit);
    }
    public static function clear_receipts($token) { unset(self::$receipts[RPI_Journal::key($token)]); }

    private static $plans = [];
    public static function stage($token, $source, $items) { self::$plans[RPI_Journal::key($token)] = ['source_token'=>$source,'expires'=>time()+3600,'state'=>'foreground','items'=>is_array($items) ? $items : iterator_to_array($items,false)]; }
    public static function state($token) { return self::$plans[RPI_Journal::key($token)] ?? null; }
    public static function item($token, $ordinal) { return self::state($token)['items'][$ordinal]; }
    public static function remove($token) { unset(self::$plans[RPI_Journal::key($token)]); }
}
require __DIR__ . '/../includes/rest.php';

function expect_state($ok, $label) {
    if (!$ok) throw new LogicException('FAIL ' . $label);
    echo "PASS $label\n";
}
function expect_refusal(callable $callback, $code, $label) {
    try { $callback(); } catch (RuntimeException $e) { expect_state($e->getCode() === $code, $label); return; }
    throw new LogicException('Missing refusal: ' . $label);
}
function api_call($operation, $params = []) { return RPI_REST::$operation(new JournalRequest($params)); }
function source_token() {
    $token = bin2hex(random_bytes(20));
    $csv = ['headers' => ['id', 'title'], 'rows' => [['id' => 101, 'title' => 'Imported'], ['id' => 102, 'title' => 'Second']]];
    set_transient(RPI_Journal::key($token), ['kind' => 'csv', 'csv' => $csv], HOUR_IN_SECONDS);
    return $token;
}
function start_plan($source) {
    $config = ['source' => $source, 'pod' => 'specimen', 'mapping' => ['post_title' => 'title']];
    $review = api_call('preflight', $config + ['preview_only' => true]);
    return api_call('preflight', $config + ['review_hash' => $review['review_hash']]);
}
function step($token, $cursor, $live = true) {
    return api_call('execute', ['token' => $token, 'cursor' => $cursor, 'confirm' => true, 'allow_live' => $live]);
}

expect_state(!api_call('authorize') && api_call('authorize', ['X-WP-Nonce' => 'valid']), 'Admin routes require a valid nonce');
$GLOBALS['uid'] = 8;
expect_state(!api_call('authorize', ['X-WP-Nonce' => 'valid']), 'Admin capability required');
$GLOBALS['uid'] = 7;
$source = source_token();
$config = ['source' => $source, 'pod' => 'specimen', 'mapping' => ['post_title' => 'title']];
$unsigned_writes = $GLOBALS['storage_calls'];
$unsigned = api_call('preflight', $config);
expect_state(isset($unsigned['review_hash']) && !isset($unsigned['token']) && $GLOBALS['storage_calls'] === $unsigned_writes,
    'Unsigned preflight is read-only by default');
expect_refusal(fn() => api_call('preflight', $config + ['preview_only' => false]), 409, 'Staging requires a reviewed signature');
$review_request = $config + ['preview_only' => true];
$storage = $GLOBALS['storage_calls'];
$GLOBALS['cache_reads'] = [];
$review = api_call('preflight', $review_request);
expect_state($GLOBALS['cache_reads'] === [false, 'schema'] && !$GLOBALS['filters'], 'Cold Pods schema cache remains request-local during validation');
unset($GLOBALS['cache_reads']);
expect_state(isset($review['review_hash']) && !isset($review['token']) && $review['rows'][0]['changes'] &&
    $review['live'] === 2 && $GLOBALS['writes'] === 0 && $storage === $GLOBALS['storage_calls'],
    'Validation returns field diffs and a review signature with zero importer writes');
expect_refusal(fn() => step($review['review_hash'], 0), 400, 'A review signature cannot execute a row');
$approved = $config + ['review_hash' => $review['review_hash']];
foreach (['pod' => 'another', 'mapping' => ['post_title' => 'other'], 'options' => ['preserve_blank' => false]] as $setting => $change) {
    expect_refusal(fn() => api_call('preflight', array_merge($approved, [$setting => $change])), 409, 'Review binds ' . $setting);
}
expect_refusal(fn() => api_call('preflight', array_merge($approved, ['review_hash' => null])), 400, 'Null review signature cannot downgrade approval');
expect_refusal(fn() => api_call('preflight', array_merge($review_request, ['preview_only' => 'true'])), 400, 'Invalid preview flag cannot open an executable plan');
$GLOBALS['records'][101]['post_title'] = 'Edited since review';
expect_refusal(fn() => api_call('preflight', $approved), 409, 'Mapped value change invalidates review');
$GLOBALS['records'][101]['post_title'] = 'Original';
$GLOBALS['blocked_row'] = true;
$blocked = api_call('preflight', $review_request);
expect_refusal(fn() => api_call('preflight', $config + ['review_hash' => $blocked['review_hash']]), 409, 'An explicitly confirmed blocked review cannot be staged');
unset($GLOBALS['blocked_row']);
expect_state($storage === $GLOBALS['storage_calls'], 'Rejected reviews do not store plans or revoke another approval');

$other_source = source_token();
expect_refusal(fn() => api_call('preflight', array_merge($approved, ['source' => $other_source])), 409, 'Matching rows from a different upload require a new review');
$GLOBALS['uid'] = 9;
expect_refusal(fn() => api_call('preflight', $review_request), 410, 'Another administrator cannot validate the source');
$GLOBALS['uid'] = 7;
$timeout = '_transient_timeout_' . RPI_Journal::key($other_source);
$GLOBALS['options'][$timeout] = time() - 5;
$storage = $GLOBALS['storage_calls'];
expect_refusal(fn() => api_call('preflight', array_merge($review_request, ['source' => $other_source])), 410, 'Expired source refused during read-only validation');
expect_state(!$GLOBALS['filters'], 'Pod cache hooks restored after a validation exception');
expect_state(isset($GLOBALS['options'][$timeout]) && $storage === $GLOBALS['storage_calls'], 'Expired validation leaves database transient cleanup to WordPress');
$GLOBALS['external_cache'] = true;
$cached_source = source_token();
$storage = $GLOBALS['storage_calls'];
$cached = api_call('preflight', array_merge($review_request, ['source' => $cached_source]));
expect_state(isset($cached['review_hash']) && $storage === $GLOBALS['storage_calls'], 'External cache source validates without storage writes');
$GLOBALS['external_cache'] = false;

$confirmed = api_call('preflight', $approved);
expect_state(isset($confirmed['token']) && $GLOBALS['writes'] === 0, 'Matching review opens an executable plan without changing content');
expect_refusal(fn() => step($confirmed['token'], 0, false), 403, 'Reviewed plan still needs separate live-record approval');
expect_refusal(fn() => api_call('preflight', $approved), 409, 'An old approval cannot replace a newer active plan');
$storage = $GLOBALS['storage_calls'];
$fresh = api_call('preflight', $review_request);
expect_state($fresh['review_hash'] !== $review['review_hash'] && $storage === $GLOBALS['storage_calls'] &&
    get_transient(RPI_Journal::key($source))['active_plan'] === $confirmed['token'], 'New validation preserves the current executable session');
$legacy_key = RPI_Journal::key($confirmed['token']);
$legacy = get_transient($legacy_key);
unset($legacy['review_hash']);
set_transient($legacy_key, $legacy, HOUR_IN_SECONDS);
expect_refusal(fn() => step($confirmed['token'], 0), 409, 'An old unsigned plan cannot advance after upgrade');
$plan = start_plan($source);
expect_state($GLOBALS['writes'] === 0 && $plan['live'] === 2 && isset($plan['rows'][0]['changes']), 'Preflight returns mapped changes and live count without content writes');
$token = start_plan($source)['token'];
expect_refusal(fn() => step($plan['token'], 0), 410, 'Replaced plan loses execution authority');
expect_refusal(fn() => step($token, 0, false), 403, 'Literal live approval required');
expect_refusal(fn() => step($token, 1), 409, 'Future cursor rejected');
$GLOBALS['wpdb']->busy = true;
expect_refusal(fn() => step($token, 0), 409, 'Contended lock leaves journal untouched');
$GLOBALS['wpdb']->busy = false;
$first = step($token, 0);
expect_state($first['cursor'] === 1 && $first['results'][0]['can_rollback'], 'Row checkpoint advances and marks reversible update');
expect_state(step($token, 0) === $first && $GLOBALS['writes'] === 1, 'Lost response retry returns progress without writing another row');
$last = step($token, 1);
expect_state($last['done'] && count($last['results']) === 2 && $GLOBALS['writes'] === 2, 'Final row completes import');
expect_state(step($token, 1) === $last && $GLOBALS['writes'] === 2, 'Finished job replay is idempotent');
api_call('discard', ['token' => $source]);
expect_state(api_call('history')['jobs'][0]['status'] === 'completed', 'Discarding raw source preserves persistent history');
$snap = api_call('history', ['token' => $token, 'row' => '2'])['snapshot'];
expect_state($snap['before'] === ['post_title' => 'Original'] && $snap['after'] === ['post_title' => 'Imported'], 'Snapshot contains only mapped values before and after');
$GLOBALS['uid'] = 9;
expect_state(api_call('history')['jobs'] === [], 'Owner history isolated');
expect_refusal(fn() => api_call('history', ['token' => $token]), 404, 'Second administrator cannot read another journal');
$GLOBALS['uid'] = 7;
$rollback = ['token' => $token, 'row' => 2, 'confirm' => true];
expect_refusal(fn() => api_call('rollback', $rollback), 403, 'Live rollback needs separate approval');
$rollback['allow_live'] = true;
$GLOBALS['records'][101]['post_title'] = 'Later edit';
expect_refusal(fn() => api_call('rollback', $rollback), 409, 'Subsequent mapped edit blocks restoration');
$GLOBALS['records'][101]['post_title'] = 'Imported';
$restored = api_call('rollback', $rollback);
expect_state($restored['results'][0]['rolled_back'] && $GLOBALS['records'][101] === ['post_title' => 'Original', 'post_content' => 'Retained'], 'Rollback restores title, reads it back, and preserves unmapped content');
expect_state(api_call('rollback', $rollback) === $restored, 'Rollback retry is idempotent');
api_call('forget', ['token' => $token, 'confirm' => true]);
expect_refusal(fn() => step($token, 0), 410, 'Forgotten job cannot replay');
expect_refusal(fn() => RPI_Journal::snapshot($token, 2), 404, 'Forgetting history removes snapshots');
$source = source_token();
$token = start_plan($source)['token'];
$GLOBALS['fail_write'] = true;
$error = step($token, 0);
expect_state($error['stopped'] && $error['results'][0]['status'] === 'error' && !$error['results'][0]['can_rollback'], 'Partial write stops job without claiming rollback is safe');
$snap = api_call('history', ['token' => $token, 'row' => 2])['snapshot'];
expect_state($snap['before']['post_title'] === 'Original' && $snap['after'] === null, 'Before image remains for manual partial-row recovery');
expect_state(step($token, 1) === $error && $GLOBALS['writes'] === 3, 'Stopped import will not process next row');
unset($GLOBALS['fail_write']);
$token = start_plan($source)['token'];
step($token, 0);
// Simulate a process ending after the durable row intent but before the outcome.
$job = RPI_Journal::find($token);
$job['status'] = 'interrupted';
$job['pending'] = ['row' => 3, 'id' => 102, 'slug' => 'item-102', 'operation' => 'import'];
RPI_Journal::save($job);
$interrupted = step($token, 1);
expect_state($interrupted['stopped'] && $interrupted['pending']['row'] === 3 && $GLOBALS['writes'] === 4, 'Uncertain row intent is visible and never replayed automatically');

$GLOBALS['fail_revoke'] = true;
expect_refusal(fn() => api_call('forget', ['token' => $token, 'confirm' => true]), 503, 'Incomplete plan revocation keeps recovery journal');
expect_state(RPI_Journal::find($token)['pending']['row'] === 3, 'Journal remains accessible after revocation failure');
unset($GLOBALS['fail_revoke']);
$orphan = bin2hex(random_bytes(20));
$GLOBALS['options']['rpi_jobs_7'][] = $orphan;
$new_token = start_plan(source_token())['token'];
step($new_token, 0);
expect_state(!in_array($orphan, get_option('rpi_jobs_7'), true), 'Abandoned index reservations release history capacity');
