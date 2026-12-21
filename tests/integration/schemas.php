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
$constraint_pod = pods_api()->save_pod([
    'name' => 'lab_constraint', 'label' => 'Constraint checks', 'type' => 'post_type', 'storage' => 'meta',
    'public' => 1, 'show_ui' => 1, 'groups' => [[
        'name' => 'rules', 'label' => 'Rules', 'fields' => [
            ['name' => 'source_code', 'label' => 'Source code', 'type' => 'text', 'unique' => 1],
            ['name' => 'brief', 'label' => 'Brief', 'type' => 'text', 'required' => 1],
            ['name' => 'fee', 'label' => 'Fee', 'type' => 'currency', 'currency_decimals'=>2, 'currency_format'=>'9999.99'],
            ['name' => 'active_flag', 'label' => 'Active flag', 'type' => 'boolean'],
            ['name' => 'must_accept', 'label' => 'Must accept', 'type' => 'boolean', 'required' => 1, 'default_value' => '1'],
            ['name' => 'editorial_note', 'label' => 'Editorial note', 'type' => 'text', 'restrict_role' => 1, 'roles_allowed' => ['editor']],
        ],
    ]],
]);
if (is_wp_error($constraint_pod)) throw new RuntimeException($constraint_pod->get_error_message());
rpi_expect(is_numeric($constraint_pod) && $constraint_pod > 0, 'Could not persist constraint schema.');
echo "Created three bulk schemas and one constraints schema via PodsAPI::save_pod.\n";
