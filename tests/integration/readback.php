<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/fixture.php';

// Start a fresh PHP process after all REST writes. No write-process Pods objects or WP object cache are reused.
wp_set_current_user((int)get_user_by('login', 'labadmin')->ID);
$originals = json_decode(file_get_contents('/tmp/rpi-original-ids.json'), true, 512, JSON_THROW_ON_ERROR);
$ids = [];
$native_fields = $relationships = $records = 0;
foreach (rpi_fixture_schemas() as $type => $groups) {
    $rows = rpi_fixture_rows($type, $groups);
    $definitions = array_merge(...array_values($groups));
    $posts = get_posts(['post_type' => $type, 'post_status' => get_post_stati(), 'numberposts' => -1]);
    rpi_expect(count($posts) === count($rows), 'Unexpected number of persisted ' . $type . ' records.');
    $by_slug = array_column($posts, null, 'post_name');
    foreach ($rows as $row) {
        $post = $by_slug[$row['slug']] ?? null;
        rpi_expect($post instanceof WP_Post, 'Missing ' . $row['slug']);
        $id = $post->ID;
        if ($type === 'lab_course') {
            rpi_expect($originals[$row['slug']] === $id && $post->post_status === 'publish', 'Published record identity changed.');
            rpi_expect($post->post_content === '<p>Hand-built layout</p>' && get_post_meta($id, '_elementor_data', true) === '[]'
                && get_post_meta($id, '_thumbnail_id', true) === '1234' && get_post_meta($id, 'unmapped_value', true) === 'retain',
                'Protected content or metadata changed.');
        } else {
            rpi_expect($post->post_status === 'draft', 'New record is not a draft.');
        }
        $record = pods($type, $id);
        foreach ($definitions as $key => $field) {
            if ($field['type'] === 'pick') {
                $value = $record->field($key . '.ID', true);
                rpi_expect((int)$value === $ids[$field['pick_val']][$row[$key]], "Wrong parent ID for $type/$id/$key");
                $relationships++;
            } else {
                rpi_expect($record->raw($key) === $row[$key], "Native field mismatch for $type/$id/$key");
            }
            $native_fields++;
        }
        rpi_expect(get_post_meta($id, '_yoast_wpseo_metadesc', true) === $row['meta_description'], 'Yoast description was not saved.');
        $ids[$type][$row['slug']] = $id;
        $records++;
    }
}
rpi_expect($relationships === 160 && $records === 96 && $native_fields === 4292, 'Native value count mismatch.');
echo "PASS fresh-process read-back: $native_fields native field values, including $relationships parent relationships, across $records records\n";
