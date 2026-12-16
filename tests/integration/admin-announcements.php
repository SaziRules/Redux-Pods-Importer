<?php
if (PHP_SAPI!=='cli') exit;
if (isset($argv[1])) {
    define('WP_ADMIN',true);
    $_SERVER['PHP_SELF'] = '/wp-admin/admin.php';
    $_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page='.$argv[1];
    $_GET['page'] = $_REQUEST['page'] = $argv[1];
}
require __DIR__.'/bootstrap.php';
$render = $argv[1]??'';
if ($render!=='') {
    $admin = get_user_by('login','labadmin');
    wp_set_current_user($admin->ID);
    foreach ([AUTH_COOKIE=>'auth',LOGGED_IN_COOKIE=>'logged_in'] as $cookie=>$scheme) {
        $_COOKIE[$cookie] = wp_generate_auth_cookie($admin->ID,time()+3600,$scheme);
    }
    add_filter('wp_redirect',static function ($url) {
        if (str_starts_with($url,admin_url())) echo '<!-- native-local-admin-redirect -->';
        return $url;
    });
    add_action('admin_menu',static function () {
        add_management_page('Notice test','Notice test','manage_options','rpi-notice-control',static function () { echo '<main id="rpi-control-screen"></main>'; });
    });
    add_action('admin_bar_menu',static function ($bar) {
        $bar->add_node(['id'=>'updates','title'=>'Fixture update announcement','href'=>'#updates']);
    },100);
    $marker = static function () { echo '<aside data-rpi-test="announcement">Test announcement</aside>'; };
    add_action('admin_notices',$marker);
    add_action('all_admin_notices',$marker);
    add_action('in_admin_header',static function () use ($marker) {
        add_action('all_admin_notices',$marker,PHP_INT_MAX);
        echo '<aside data-rpi-test="header-ad">Test promotion</aside>';
    },PHP_INT_MAX);
    if ($render==='rpi-notice-control') $parent_file='tools.php';
    require ABSPATH.'wp-admin/admin.php';
    exit;
}
$sections = ['rpi-notice-control','redux-pods-importer','redux-pods-importer-import','redux-pods-importer-explorer',
    'redux-pods-importer-history','redux-pods-importer-settings','redux-pods-importer-status'];
function render_test_admin(string $page): string {
    $child = proc_open([PHP_BINARY,'-d','display_errors=stderr',__FILE__,$page],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    if (!is_resource($child)) throw new RuntimeException('Cannot render the native admin page.');
    $html = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    rpi_expect(proc_close($child)===0,'Native admin request failed.');
    return $html;
}
foreach ($sections as $page) {
    $html = render_test_admin($page);
    // A newly activated provider can consume a one-time onboarding redirect on the first admin request.
    if ($page==='rpi-notice-control' && str_contains($html,'<!-- native-local-admin-redirect -->')) $html = render_test_admin($page);
    $importer = $page!=='rpi-notice-control';
    rpi_expect(str_contains($html,'id="adminmenumain"') && str_contains($html,'id="wpadminbar"'),'Native navigation missing on '.$page);
    rpi_expect(str_contains($html,$importer?'id="rpi-app"':'id="rpi-control-screen"'),'Missing intended page '.$page);
    rpi_expect((bool)preg_match('/<body class="[^"]*\brpi-workspace-screen\b/',$html)===$importer,'Incorrect notice scope on '.$page);
    rpi_expect(str_contains($html,'data-rpi-test="announcement"')!==$importer,'Incorrect announcement output on '.$page);
    rpi_expect((bool)preg_match("/id=['\"]wp-admin-bar-updates['\"]/",$html)!==$importer,'Incorrect toolbar update scope on '.$page);
    rpi_expect(str_contains($html,'data-rpi-test="header-ad"'),'Header placement fixture missing.');
    echo 'PASS native admin notice isolation '.$page."\n";
}
