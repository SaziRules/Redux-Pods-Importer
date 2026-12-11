<?php
/**
 * Plugin Name: Redux Pods Importer
 * Description: Local-first CSV mapping and import workspace for Pods-backed WordPress content.
 * Version: 0.4.0-alpha.1
 * Author: Redux Marketing
 * License: GPL-2.0-or-later
 * Requires at least: 6.5
 * Requires PHP: 8.0
 */
if (!defined('ABSPATH')) exit;
define('RPI_VERSION', '0.4.0-alpha.1');
require_once __DIR__ . '/includes/engine.php';
require_once __DIR__ . '/includes/rest.php';
define('RPI_PLUGIN_URL', plugin_dir_url(__FILE__));
require_once __DIR__ . '/includes/admin.php';
