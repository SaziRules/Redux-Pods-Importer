<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';

$importer = 'redux-pods-importer/redux-pods-importer.php';
$owner = rpi_session((int)get_user_by('login', 'labadmin')->ID);
rpi_expect(is_plugin_active($importer) && !is_plugin_active('pods/init.php'), 'Unexpected initial plugin state.');
[$status, $error] = rpi_http('pods', $owner);
rpi_expect($status >= 400 && $status !== 500 && str_contains(strtolower($error['message'] ?? ''), 'pods'), 'Missing Pods should produce an actionable error.');
deactivate_plugins($importer);
[$status] = rpi_http('pods', $owner);
rpi_expect($status === 404, 'Deactivated plugin still handled its route.');
foreach (['pods/init.php', 'wordpress-seo/wp-seo.php', $importer] as $plugin) {
    $failure = activate_plugin($plugin);
    if (is_wp_error($failure)) throw new RuntimeException($failure->get_error_message());
    rpi_expect(is_plugin_active($plugin), "Failed to activate $plugin.");
}
rpi_response(rpi_http('pods', $owner), 'Discover before creating fixture schemas');
echo "PASS importer activation without Pods, deactivation and reactivation with Pods and Yoast.\n";
