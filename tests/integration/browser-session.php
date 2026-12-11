<?php
// Supply a generated disposable login over the pipe to the isolated browser.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
$user = get_user_by('login', 'labadmin');
rpi_expect($user && $user->ID > 0, 'Missing disposable lab administrator.');
$password = wp_generate_password(40, false);
wp_set_password($password, $user->ID);
echo wp_json_encode(['login'=>$user->user_login,'password'=>$password]);
