<?php
/**
 * Plugin Name: Redux Pods Importer
 * Description: Local-first CSV mapping and import workspace for Pods-backed WordPress content.
 * Version: 0.2.0-alpha.1
 * Author: Redux Marketing
 * License: GPL-2.0-or-later
 * Requires at least: 6.5
 * Requires PHP: 8.0
 */
if (!defined('ABSPATH')) exit;
define('RPI_VERSION', '0.2.0-alpha.1');
require_once __DIR__ . '/includes/engine.php';
require_once __DIR__ . '/includes/rest.php';
add_action('admin_menu', function () {
    add_menu_page('Redux Pods Importer', 'Redux Importer', 'manage_options', 'redux-pods-importer', function () {
        if (!current_user_can('manage_options')) return;
        echo '<div id="rpi-app"></div>';
    }, plugin_dir_url(__FILE__) . 'assets/icon-32.png', 58);
});
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_redux-pods-importer') return;
    wp_enqueue_style('rpi-ui', plugin_dir_url(__FILE__) . 'assets/app.css', [], RPI_VERSION);
    wp_enqueue_script('rpi-ui', plugin_dir_url(__FILE__) . 'assets/app.js', ['wp-element'], RPI_VERSION, true);
    wp_localize_script('rpi-ui', 'RPI_CONFIG', [
        'root' => rest_url('redux-importer/v1/'), 'nonce' => wp_create_nonce('wp_rest'),
        'logo' => plugin_dir_url(__FILE__) . 'assets/icon-128.png', 'version' => RPI_VERSION,
    ]);
});
