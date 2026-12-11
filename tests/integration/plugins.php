<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
rpi_expect(WP_Filesystem(), 'Could not use the disposable WordPress filesystem.');
foreach ([
    'pods.3.3.9.2.zip' => ['pods/init.php', '3.3.9.2'],
    'wordpress-seo.25.8.zip' => ['wordpress-seo/wp-seo.php', '25.8'],
    'importer.zip' => ['redux-pods-importer/redux-pods-importer.php', null],
] as $archive => [$plugin, $version]) {
    $result = unzip_file('/rpi-packages/' . $archive, WP_PLUGIN_DIR);
    if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
    $meta = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin, false, false);
    rpi_expect($meta['Name'] && ($version === null || $version === $meta['Version']), "Unexpected plugin version for $plugin");
    $failure = activate_plugin($plugin);
    if (is_wp_error($failure)) throw new RuntimeException($failure->get_error_message());
    rpi_expect(is_plugin_active($plugin), "Activation failed for $plugin");
    echo 'Activated ', $meta['Name'], ' ', $meta['Version'], "\n";
}
