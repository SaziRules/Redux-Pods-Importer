<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/fixture.php';

wp_set_current_user((int)get_user_by('login', 'labadmin')->ID);
foreach (rpi_fixture_schemas() as $type => $fixture_groups) {
    $groups = [];
    foreach ($fixture_groups as $key => $fields) {
        $groups[] = ['name' => $key, 'label' => ucfirst(str_replace('_', ' ', $key)), 'fields' => $fields];
    }
    $id = pods_api()->save_pod([
        'name' => $type, 'label' => ucfirst(substr($type, 4)), 'type' => 'post_type', 'storage' => 'meta',
        'public' => 1, 'show_ui' => 1, 'supports_title' => 1, 'supports_editor' => 1, 'groups' => $groups,
    ]);
    if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
    rpi_expect(is_numeric($id) && $id > 0, "Could not persist $type schema");
}
echo "Created three independent Pods configurations via PodsAPI::save_pod.\n";
