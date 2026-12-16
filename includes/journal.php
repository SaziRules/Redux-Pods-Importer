<?php
if (!defined('ABSPATH')) exit;

/** Site options are private, owner-scoped and excluded from autoload. */
final class RPI_Journal {
    const MAX_JOBS = 20;

    public static function key($token): string {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{40}$/D', $token)) {
            throw new RuntimeException('Invalid import token.', 400);
        }
        return 'rpi_' . get_current_user_id() . '_' . $token;
    }

    private static function index_key(): string {
        return 'rpi_jobs_' . get_current_user_id();
    }

    private static function save_option(string $key, array $value): void {
        if (!update_option($key, $value, false) && get_option($key) !== $value) {
            throw new RuntimeException('Could not persist the import journal. Inspect history before retrying.', 503);
        }
    }

    private static function run_locked(callable $operation): array {
        if (get_option('rpi_execution_lock') !== false) {
            throw new RuntimeException('A legacy import lock exists. Inspect the previous import before clearing it.', 409);
        }
        return $operation();
    }

    /** Use a process-owned lock on the database volume for a file-backed WordPress SQLite installation. */
    private static function sqlite_locked(callable $operation): array {
        $database = defined('FQDB') ? realpath(FQDB) : false;
        if (!$database || !is_file($database)) throw new RuntimeException('The SQLite database path is unavailable.', 503);
        $handle = fopen($database . '.rpi-lock', 'c');
        if (!$handle) throw new RuntimeException('The importer lock file is unavailable.', 503);
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB, $busy)) {
                throw new RuntimeException($busy ? 'Another importer request is active. Retry the same request.' : 'Cannot lock the database volume.', $busy ? 409 : 503);
            }
            return self::run_locked($operation);
        } finally {
            fclose($handle);
        }
    }

    /** The OS or database releases the mutex when the owning worker dies. */
    public static function locked(callable $operation): array {
        global $wpdb;
        if ($wpdb instanceof WP_SQLite_DB) return self::sqlite_locked($operation);
        $name = 'rpi_' . substr(hash('sha256', DB_NAME . '/' . $wpdb->prefix), 0, 58);
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name));
        if ((string)$acquired !== '1') {
            throw new RuntimeException($acquired === null ? 'Database import locking is unavailable.' : 'Another importer request is active. Retry the same request.', $acquired === null ? 503 : 409);
        }
        try {
            return self::run_locked($operation);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    public static function find($token): ?array {
        $job = get_option(self::key($token) . '_log');
        return is_array($job) ? $job : null;
    }

    public static function require_job($token): array {
        $job = self::find($token);
        if (!$job) throw new RuntimeException('Import history entry unavailable.', 404);
        return $job;
    }

    public static function start(string $token, array $plan): array {
        // Recover an index-only reservation if a prior request died before saving its first log,
        // or after erasing its final log. Such entries have never had a recoverable write pending.
        $index = array_values(array_filter(get_option(self::index_key(), []), [self::class, 'find']));
        if (!in_array($token, $index, true)) {
            if (count($index) >= self::MAX_JOBS) {
                throw new RuntimeException('History contains 20 imports. Forget a reviewed entry before starting another.', 409);
            }
            array_unshift($index, $token);
            self::save_option(self::index_key(), $index);
        }
        $job = [
            'token' => $token, 'pod' => $plan['pod'], 'started' => time(), 'status' => 'running',
            'live' => $plan['live'], 'cursor' => 0, 'total' => $plan['row_count'] ?? count($plan['plan']),
            'pending' => null, 'paged_receipts' => true,
        ];
        if (!empty($plan['revision_of'])) $job['revision_of'] = $plan['revision_of'];
        if (isset($plan['feed'])) $job['feed'] = $plan['feed'];
        self::save($job);
        if (isset($plan['setup'])) self::save_setup($token,$plan['setup']);
        return $job;
    }

    public static function setup(string $token): array {
        return get_option(self::key($token).'_setup',[]);
    }

    public static function save_setup(string $token,array $setup): void {
        self::save_option(self::key($token).'_setup',$setup);
    }

    public static function save(array &$job): void {
        $job['updated'] = time();
        self::save_option(self::key($job['token']) . '_log', $job);
    }

    /** Archive the previous authoritative receipt before recording another write intent. */
    public static function flush_receipt(array &$job): void {
        if (!empty($job['latest_receipt'])) {
            RPI_Work::store_receipt($job['token'],$job['latest_receipt']);
            unset($job['latest_receipt']);
        }
    }

    public static function record(array &$job,array $receipt): void {
        $job['receipt_revision'] = ($job['receipt_revision'] ?? 0) + 1;
        if (!empty($job['paged_receipts'])) {
            // A single option write commits the result and cursor together, including after a restore.
            $job['latest_receipt'] = $receipt;
        } else {
            $index = array_search($receipt['row'],array_column($job['results'],'row'),true);
            if ($index===false) $job['results'][] = $receipt;
            else $job['results'][$index] = $receipt;
        }
    }

    public static function results(array $job,int $offset,int $limit): array {
        if ($job['status'] === 'forgetting') return [];
        $count = min($limit,max(0,$job['cursor']-$offset));
        if (!$count) return [];
        if (empty($job['paged_receipts'])) return array_slice($job['results'],$offset,$count);
        $first = $offset+2;
        $last = $first+$count-1;
        $latest = $job['latest_receipt']??null;
        if ($count===1 && $latest && $latest['row']===$first) return [$latest];
        $records = RPI_Work::receipts($job['token'],$first,$last);
        if ($latest && $latest['row']>=$first && $latest['row']<=$last) $records[$latest['row']] = $latest;
        ksort($records,SORT_NUMERIC);
        if (count($records)!==$count) throw new RuntimeException('The journal is missing a committed receipt.',503);
        return array_values($records);
    }

    public static function save_snapshot(string $token, int $row, array $snapshot): void {
        self::save_option(self::key($token) . '_row_' . $row, $snapshot);
    }

    public static function discard_unstarted_snapshot(string $token, int $row): void {
        self::remove_option(self::key($token) . '_row_' . $row);
    }

    public static function snapshot(string $token, int $row): array {
        $snapshot = get_option(self::key($token) . '_row_' . $row);
        if (!is_array($snapshot)) throw new RuntimeException('No saved snapshot for this row.', 404);
        return $snapshot;
    }

    public static function listing(): array {
        $jobs = [];
        foreach (get_option(self::index_key(), []) as $token) {
            $job = self::find($token);
            if (!$job) continue;
            unset($job['results'], $job['pending'], $job['latest_receipt']);
            if (isset($job['rollback_run'])) RPI_Rollback_Run::redact($job);
            $job['name'] = self::setup($token)['name']??'';
            $jobs[] = $job;
        }
        return ['jobs' => $jobs];
    }

    /** Erase one bounded batch after the executable plan has been revoked. */
    public static function forget(array $job): bool {
        $token = $job['token'];
        if ($job['status'] !== 'forgetting') {
            $job['status'] = 'forgetting';
            $job['pending'] = null;
            unset($job['latest_receipt'], $job['results']);
            self::save($job);
        }
        $prefix = self::key($token) . '_row_';
        $keys = RPI_Work::snapshot_keys($prefix, 129);
        foreach (array_slice($keys, 0, 128) as $key) self::remove_option($key);
        if (count($keys) > 128) return false;
        if (!empty($job['paged_receipts'])) RPI_Work::clear_receipts($token);
        self::remove_option(self::key($token).'_setup');
        self::remove_option(self::key($token) . '_log');
        $index = array_values(array_diff(get_option(self::index_key(), []), [$token]));
        self::save_option(self::index_key(), $index);
        return true;
    }

    private static function remove_option(string $key): void {
        if (!delete_option($key) && get_option($key) !== false) {
            throw new RuntimeException('Could not clear the selected history entry.', 503);
        }
    }
}
