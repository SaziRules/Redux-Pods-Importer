<?php
/* Exercise WordPress's installed menu registration code without booting the site or accessing its database. */
if (PHP_SAPI !== 'cli') exit;
$core = $argv[1] ?? '/var/www/html';
$plugin = $argv[2] ?? $core . '/wp-content/plugins/redux-pods-importer';
define('ABSPATH', rtrim($core, '/') . '/');
define('WPINC', 'wp-includes');
define('WP_PLUGIN_DIR', ABSPATH . 'wp-content/plugins');
define('WPMU_PLUGIN_DIR', ABSPATH . 'wp-content/mu-plugins');

require ABSPATH . 'wp-includes/plugin.php';
require ABSPATH . 'wp-includes/class-wp-error.php';
require ABSPATH . 'wp-admin/includes/plugin.php';

$wp_plugin_paths = $menu = $submenu = $assets = $config = $options = $routes = [];
$pagenow = 'admin.php';
$authorized = true;
$actor = 17;
function current_user_can($cap) { return $cap === 'manage_options' && $GLOBALS['authorized']; }
function get_current_user_id() { return $GLOBALS['actor']; }
function wp_normalize_path($path) { return str_replace('\\', '/', $path); }
function sanitize_title($text) { return strtolower(str_replace(' ', '-', $text)); }
function set_url_scheme($url) { return $url; }
function plugins_url($path, $file) { return 'http://fixture.invalid/wp-content/plugins/redux-pods-importer'; }
function trailingslashit($path) { return rtrim($path, '/') . '/'; }
function admin_url($path) { return 'http://fixture.invalid/wp-admin/' . $path; }
function add_query_arg($key, $value, $url) { return $url . '?' . http_build_query([$key => $value]); }
function rest_url($route) { return 'http://fixture.invalid/wp-json/' . $route; }
function wp_create_nonce($action) { return 'test-' . $action; }
function wp_unslash($value) { return $value; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
function wp_max_upload_size() { return 1048576; }
function get_bloginfo($field) { return 'fixture-runtime'; }
function wp_enqueue_style($handle, ...$args) { $GLOBALS['assets']['style'][$handle] = $args; }
function wp_enqueue_script($handle, ...$args) { $GLOBALS['assets']['script'][$handle] = $args; }
function wp_localize_script($handle, $name, $data) { $GLOBALS['config'] = $data; }
function get_user_option($key) { return $GLOBALS['options'][get_current_user_id()][$key] ?? false; }
function update_user_option($id, $key, $value, $global = false) {
    if ($global) throw new RuntimeException('Preferences must be site scoped.');
    $GLOBALS['options'][$id][$key] = $value;
    return true;
}
function register_rest_route($ns, $path, $args) { $GLOBALS['routes'][$ns . $path] = $args; }
function rest_ensure_response($value) { return $value; }
function request_settings($patch) {
    return new class($patch) {
        public function __construct(private array $patch) {}
        public function get_json_params() { return $this->patch; }
    };
}
$checked = 0;
function verify_ui($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
    $GLOBALS['checked']++;
}
require $plugin . '/redux-pods-importer.php';
do_action('admin_menu');
$slug = 'redux-pods-importer';
$root = reset($menu);
verify_ui($root[2] === $slug && str_ends_with($root[6], '/assets/plugin-icon.png'), 'Native menu icon');
$sections = ['import'=>'Import / Update', 'dashboard'=>'Dashboard', 'explorer'=>'Pods Explorer',
    'history'=>'Import History', 'settings'=>'Settings', 'status'=>'System Status'];
verify_ui(array_column($submenu[$slug], 0) === array_values($sections), 'Menu order and labels');
verify_ui($submenu[$slug][0][2] === $slug . '-import', 'WordPress top-level link opens Import / Update');
foreach (array_values($submenu[$slug]) as $i => $child) {
    $section = array_keys($sections)[$i];
    $hook = get_plugin_page_hookname($child[2], $slug);
    ob_start();
    do_action($hook);
    $page = ob_get_clean();
    verify_ui(substr_count($page, 'id="rpi-app"') === 1, "One render callback for $section");
    verify_ui(str_contains($page, 'class="rpi-startup" role="status"') &&
        str_contains($page, 'class="rpi-startup-mark" aria-hidden="true"') &&
        str_contains($page, '<span class="screen-reader-text">Loading Redux Pods Importer…</span>'), "Accessible startup indicator for $section");
    $assets = $config = [];
    $_GET['target'] = 'Lab_Course';
    do_action('admin_enqueue_scripts', $hook);
    verify_ui($config['section'] === $section && $config['initialPod'] === 'lab_course', "Configuration for $section");
    verify_ui(count($config['urls']) === count($sections) && !array_diff_key($sections, $config['urls']) &&
        $config['wpAdmin'] === admin_url('index.php') &&
        str_ends_with($config['logo'], '/assets/icon-128.png') &&
        $config['system']['maxUploadBytes'] === 1048576, 'Navigation, full-colour branding and site upload bound');
    verify_ui(isset($assets['script']['rpi-ui']) && isset($assets['script']['rpi-wizard']) === ($section === 'import') &&
        isset($assets['style']['rpi-wizard']) === ($section === 'import'), "Scoped assets for $section");
}
$assets = [];
do_action('admin_enqueue_scripts', 'plugins.php');
verify_ui($assets === [], 'Other admin screen asset isolation');
$authorized = false;
do_action('admin_enqueue_scripts', $root[5]);
ob_start();
do_action($root[5]);
verify_ui(ob_get_clean() === '' && $assets === [], 'Unauthorized render and enqueue');
$authorized = true;
RPI_Admin::routes();
verify_ui($routes['redux-importer/v1/preferences']['permission_callback'] === [RPI_REST::class, 'authorize'], 'Authenticated preference route');
$defaults = RPI_Admin::preferences();
$saved = RPI_Admin::save_preferences(request_settings(['advanced'=>true, 'delimiter'=>';']));
verify_ui($saved['advanced'] === true && $saved['delimiter'] === ';' && $saved['preserveBlank'], 'Partial preference save');
foreach ([['advanced'=>'false'], ['mode'=>'delete'], ['unknown'=>1], []] as $invalid) {
    verify_ui(RPI_Admin::save_preferences(request_settings($invalid)) instanceof WP_Error &&
        RPI_Admin::preferences() === $saved, 'Invalid preference leaves state intact');
}
$actor++;
verify_ui(RPI_Admin::preferences() === $defaults, 'Account isolation');
echo "PASS $checked installed WordPress menu and isolated preference assertions.\n";
