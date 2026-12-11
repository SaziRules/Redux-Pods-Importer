<?php
if (PHP_SAPI !== 'cli') exit;
define('WP_INSTALLING', true);
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
rpi_expect(!is_blog_installed(), 'A fresh database is required.');
$_SERVER['REQUEST_URI'] = '/wp-admin/install.php';
$result = wp_install('Importer integration lab', 'labadmin', 'lab@example.invalid', false, '', wp_generate_password(32));
rpi_expect(!empty($result['user_id']), 'WordPress installation failed.');
update_option('home', 'http://127.0.0.1');
update_option('siteurl', 'http://127.0.0.1');
echo 'Installed WordPress ', get_bloginfo('version'), ' PHP ', PHP_VERSION, "\n";
