<?php
if (!defined('ABSPATH')) exit;

final class RPI_Admin {
    private const ROOT = 'redux-pods-importer';
    private const SECTIONS = [
        'dashboard' => 'Dashboard', 'import' => 'Import / Update', 'explorer' => 'Pods Explorer',
        'history' => 'Import History', 'settings' => 'Settings', 'status' => 'System Status',
    ];
    private const DEFAULTS = [
        'advanced' => false, 'mode' => 'upsert', 'preserveBlank' => true,
        'delimiter' => ',', 'relationshipDelimiter' => '|',
    ];
    private static $screens = [];

    private static function slug(string $section): string {
        return $section === 'dashboard' ? self::ROOT : self::ROOT . '-' . $section;
    }

    public static function menu(): void {
        $callback = [self::class, 'render'];
        $hook = add_menu_page('Redux Pods Importer', 'Redux Pods Importer', 'manage_options', self::ROOT,
            $callback, RPI_PLUGIN_URL . 'assets/plugin-icon.png', 58);
        self::$screens[$hook] = 'dashboard';
        foreach (self::SECTIONS as $section => $label) {
            $hook = add_submenu_page(self::ROOT, $label . ' ‹ Redux Pods Importer', $label, 'manage_options',
                self::slug($section), $callback, $section === 'import' ? 0 : null);
            if ($hook) self::$screens[$hook] = $section;
        }
        foreach (array_keys(self::$screens) as $hook) {
            if ($hook) add_action('load-'.$hook, [self::class, 'workspace_screen']);
        }
    }

    public static function workspace_screen(): void {
        add_filter('admin_body_class', static fn($classes) => $classes.' rpi-workspace-screen');
        add_action('in_admin_header', static function () {
            foreach (['admin_notices','all_admin_notices','network_admin_notices','user_admin_notices'] as $hook) {
                remove_all_actions($hook);
                // A later header or notice callback may register another announcement before dispatch.
                add_action($hook, static function () use ($hook) { remove_all_actions($hook); }, PHP_INT_MIN);
            }
        }, PHP_INT_MAX);
        add_action('admin_bar_menu', static function ($bar) { $bar->remove_node('updates'); }, PHP_INT_MAX);
    }

    public static function render(): void {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap" id="rpi-app"><div class="rpi-startup" role="status">'
            . '<span class="rpi-startup-mark" aria-hidden="true"></span>'
            . '<span class="screen-reader-text">Loading Redux Pods Importer…</span></div></div>';
    }

    public static function preferences(): array {
        $stored = get_user_option('rpi_preferences');
        return array_replace(self::DEFAULTS, is_array($stored) ? array_intersect_key($stored, self::DEFAULTS) : []);
    }

    public static function routes(): void {
        register_rest_route('redux-importer/v1', '/preferences', [
            'methods' => 'POST',
            'permission_callback' => [RPI_REST::class, 'authorize'],
            'callback' => [self::class, 'save_preferences'],
        ]);
    }

    public static function save_preferences($request) {
        $patch = $request->get_json_params();
        $allowed = [
            'advanced' => [true, false], 'mode' => ['upsert','create','update'],
            'preserveBlank' => [true, false], 'delimiter' => [',', ';', "\t"],
            'relationshipDelimiter' => ['|', ',', ';'],
        ];
        if (!is_array($patch) || !$patch || array_diff_key($patch, $allowed)) {
            return new WP_Error('rpi_preferences', 'Choose valid importer settings.', ['status'=>400]);
        }
        foreach ($patch as $key => $value) {
            if (!in_array($value, $allowed[$key], true)) {
                return new WP_Error('rpi_preferences', 'Invalid preference for ' . $key . '.', ['status'=>400]);
            }
        }
        $current = self::preferences();
        $next = array_replace($current, $patch);
        if ($current !== $next && !update_user_option(get_current_user_id(), 'rpi_preferences', $next)) {
            if (self::preferences() !== $next) {
                return new WP_Error('rpi_preferences', 'WordPress could not save your settings.', ['status'=>503]);
            }
        }
        return rest_ensure_response($next);
    }

    public static function assets($hook): void {
        if (!isset(self::$screens[$hook]) || !current_user_can('manage_options')) return;
        $section = self::$screens[$hook];
        $urls = [];
        foreach (array_keys(self::SECTIONS) as $name) {
            $urls[$name] = add_query_arg('page', self::slug($name), admin_url('admin.php'));
        }
        wp_enqueue_style('rpi-ui', RPI_PLUGIN_URL . 'assets/app.css', ['dashicons'], RPI_VERSION);
        $deps = ['wp-element'];
        if ($section === 'import') {
            wp_enqueue_style('rpi-wizard', RPI_PLUGIN_URL . 'assets/wizard.css', ['rpi-ui'], RPI_VERSION);
            wp_enqueue_script('rpi-wizard', RPI_PLUGIN_URL . 'assets/wizard.js', ['wp-element'], RPI_VERSION, true);
            $deps[] = 'rpi-wizard';
        }
        wp_enqueue_script('rpi-ui', RPI_PLUGIN_URL . 'assets/app.js', $deps, RPI_VERSION, true);
        $target = $_GET['target'] ?? '';
        $edit = $_GET['edit_import'] ?? '';
        wp_localize_script('rpi-ui', 'RPI_CONFIG', [
            'root' => rest_url('redux-importer/v1/'), 'nonce' => wp_create_nonce('wp_rest'),
            'logo' => RPI_PLUGIN_URL . 'assets/icon-128.png', 'version' => RPI_VERSION,
            'section' => $section, 'urls' => $urls, 'adminEdit' => admin_url('post.php'),
            'wpAdmin' => admin_url('index.php'), 'packageUrl'=>admin_url('admin-post.php'),
            'packageNonce'=>wp_create_nonce('rpi_download_package'),
            'editImport' => is_string($edit) && preg_match('/^[a-f0-9]{40}$/D',$edit) ? $edit : '',
            'initialPod' => is_string($target) ? sanitize_key(wp_unslash($target)) : '',
            'preferences' => self::preferences(),
            'system' => [
                'wordpress' => get_bloginfo('version'), 'php' => PHP_VERSION,
                'pods' => defined('PODS_VERSION') ? PODS_VERSION : null,
                'yoast' => defined('WPSEO_VERSION') ? WPSEO_VERSION : null,
                'remoteSources' => RPI_Remote::listing(),
                'sourceFormats' => RPI_CSV::upload_formats(),
                'maxUploadBytes' => min(wp_max_upload_size(), RPI_Engine::MAX_BYTES),
                'streamUploadBytes' => min(wp_max_upload_size(), RPI_Browser_Source::MAX_BYTES),
                'uploadPartBytes' => RPI_Transfer::PART_BYTES,
                'streamFormats' => RPI_Browser_Source::FORMATS,
                'streamRows' => RPI_Browser_Source::MAX_ROWS, 'streamCells' => RPI_Browser_Source::MAX_CELLS,
                'maxRows' => RPI_Engine::MAX_ROWS, 'maxColumns' => RPI_Engine::MAX_COLS,
                'maxCells' => RPI_Engine::MAX_CELLS,
            ],
        ]);
    }
}

add_action('admin_menu', [RPI_Admin::class, 'menu']);
add_action('admin_enqueue_scripts', [RPI_Admin::class, 'assets']);
add_action('rest_api_init', [RPI_Admin::class, 'routes']);
