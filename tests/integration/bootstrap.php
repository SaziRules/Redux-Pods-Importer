<?php
if (PHP_SAPI !== 'cli') exit;
if (getenv('RPI_DISPOSABLE_SUITE') !== '1' || getenv('WORDPRESS_DB_NAME') !== 'rpi_test' || getenv('WORDPRESS_DB_HOST') !== 'db') {
    throw new RuntimeException('Use tests/integration/run.sh with its dedicated database.');
}
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['SERVER_NAME'] = '127.0.0.1';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

function rpi_expect(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
