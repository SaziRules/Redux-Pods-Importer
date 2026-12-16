<?php
if (PHP_SAPI !== 'cli') exit;
$sqlite_root = getenv('RPI_DISPOSABLE_SQLITE');
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['SERVER_NAME'] = '127.0.0.1';
if ($sqlite_root) {
    $site = realpath($sqlite_root);
    if (!$site || !is_file($site . '/.rpi-disposable')) throw new RuntimeException('A marked scratch installation is required.');
    require $site . '/wp-load.php';
    if (!defined('RPI_DISPOSABLE_LAB') || RPI_DISPOSABLE_LAB !== true || !($wpdb instanceof WP_SQLite_DB) ||
        realpath(FQDB) !== $site . '/wp-content/database/acceptance.sqlite' || wp_get_environment_type() !== 'local') {
        throw new RuntimeException('Use a dedicated local SQLite acceptance database.');
    }
} else {
    if (getenv('RPI_DISPOSABLE_SUITE') !== '1' || getenv('WORDPRESS_DB_NAME') !== 'rpi_test' || getenv('WORDPRESS_DB_HOST') !== 'db') {
        throw new RuntimeException('Use tests/integration/run.sh with its dedicated database.');
    }
    require '/var/www/html/wp-load.php';
}
require_once ABSPATH . 'wp-admin/includes/admin.php';

function rpi_expect(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
