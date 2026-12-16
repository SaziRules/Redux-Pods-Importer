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
            'pending' => null, 'results' => [],
        ];
        self::save($job);
        return $job;
    }

    public static function save(array &$job): void {
        $job['updated'] = time();
        self::save_option(self::key($job['token']) . '_log', $job);
    }

    public static function save_snapshot(string $token, int $row, array $snapshot): void {
        self::save_option(self::key($token) . '_row_' . $row, $snapshot);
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
            unset($job['results'], $job['pending']);
            $jobs[] = $job;
        }
        return ['jobs' => $jobs];
    }

    public static function forget(array $job): void {
        $token = $job['token'];
        $rows = array_column($job['results'], 'row');
        if ($job['pending']) $rows[] = $job['pending']['row'];
        foreach (array_unique($rows) as $row) {
            self::remove_option(self::key($token) . '_row_' . $row);
        }
        // Keep the entry reachable until every recovery snapshot has been removed.
        self::remove_option(self::key($token) . '_log');
        $index = array_values(array_diff(get_option(self::index_key(), []), [$token]));
        self::save_option(self::index_key(), $index);
    }

    private static function remove_option(string $key): void {
        if (!delete_option($key) && get_option($key) !== false) {
            throw new RuntimeException('Could not clear the selected history entry.', 503);
        }
    }
}
