<?php
// Supply cookies for the generated lab administrator to the isolated browser over stdin.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
$id = (int) get_user_by('login', 'labadmin')->ID;
rpi_expect($id > 0, 'Missing lab administrator.');
$expires = time() + HOUR_IN_SECONDS;
$token = WP_Session_Tokens::get_instance($id)->create($expires);
$cookies = [];
foreach ([AUTH_COOKIE=>'auth', LOGGED_IN_COOKIE=>'logged_in'] as $name => $scheme) {
    $cookies[] = ['name'=>$name, 'value'=>rawurlencode(wp_generate_auth_cookie($id, $expires, $scheme, $token)),
        'url'=>'http://127.0.0.1', 'httpOnly'=>true];
}
echo wp_json_encode($cookies);
