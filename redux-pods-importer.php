<?php
/**
 * Plugin Name: Redux Pods Importer
 * Description: Local-first CSV mapping, selective export and package transfer workspace for Pods-backed WordPress content.
 * Version: 1.0.0
 * Author: Redux Marketing
 * License: GPL-2.0-or-later
 * Requires at least: 6.5
 * Requires PHP: 8.0
 */
if (!defined('ABSPATH')) exit;
define('RPI_VERSION', '1.0.0');
require_once __DIR__ . '/includes/engine.php';
require_once __DIR__ . '/includes/work.php';
require_once __DIR__ . '/includes/presets.php';
require_once __DIR__ . '/includes/export.php';
require_once __DIR__ . '/includes/remote.php';
require_once __DIR__ . '/includes/bundle.php';
require_once __DIR__ . '/includes/rest.php';
if (defined('WP_CLI') && WP_CLI) require_once __DIR__.'/includes/cli.php';
register_activation_hook(__FILE__, [RPI_Work::class, 'activate']);
add_action('admin_init', static function () {
    $page = $_GET['page'] ?? '';
    if (is_string($page) && str_starts_with($page, 'redux-pods-importer') && current_user_can('manage_options')) RPI_Work::install();
});
register_deactivation_hook(__FILE__, static function () { wp_clear_scheduled_hook(RPI_Work::TICK); });
define('RPI_PLUGIN_URL', plugin_dir_url(__FILE__));
require_once __DIR__ . '/includes/admin.php';
