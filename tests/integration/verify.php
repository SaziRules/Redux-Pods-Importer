<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';

function rpi_user(string $name, string $role): int {
    $id = wp_insert_user(['user_login' => $name, 'user_pass' => wp_generate_password(32), 'role' => $role]);
    if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
    return $id;
}

$schemas = rpi_fixture_schemas();
$subscriber = rpi_session(rpi_user('labreader', 'subscriber'));
$other_admin = rpi_session(rpi_user('labsecondadmin', 'administrator'));
$owner = rpi_session((int)get_user_by('login', 'labadmin')->ID);
foreach ([[], $subscriber, ['cookie' => $owner['cookie']], ['cookie' => $owner['cookie'], 'nonce' => 'expired']] as $auth) {
    [$status] = rpi_http('pods', $auth);
    rpi_expect(in_array($status, [401, 403], true), 'Discovery allowed an unauthorized request.');
}
$discovery = rpi_response(rpi_http('pods', $owner), 'Discover');
rpi_expect(!array_diff(array_keys($schemas), array_column($discovery, 'name')), 'Missing fixture Pods in discovery.');
echo "PASS HTTP permissions and three-Pod discovery\n";

$originals = [];
foreach (rpi_fixture_rows('lab_course', $schemas['lab_course']) as $row) {
    $id = wp_insert_post([
        'post_type' => 'lab_course', 'post_title' => $row['title'], 'post_name' => $row['slug'],
        'post_content' => '<p>Hand-built layout</p>', 'post_status' => 'publish',
    ], true);
    rpi_expect(!is_wp_error($id) && $id > 0, 'Could not seed course.');
    update_post_meta($id, '_elementor_data', '[]');
    update_post_meta($id, '_thumbnail_id', 1234);
    update_post_meta($id, 'unmapped_value', 'retain');
    $originals[$row['slug']] = $id;
}

// Prove the narrowly supported core-field rollback before starting the larger batch.
$first_slug = array_key_first($originals);
$first_id = $originals[$first_slug];
$previous = get_post_field('post_title', $first_id, 'raw');
$source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([
    ['slug' => $first_slug, 'title' => 'Temporary title for restoration'],
])), 'Upload rollback fixture');
$test_plan = rpi_response(rpi_http('preflight', $owner, [
    'source' => $source['token'], 'pod' => 'lab_course', 'mapping' => ['post_name' => 'slug', 'post_title' => 'title'],
    'options' => ['mode' => 'update'],
]), 'Preflight rollback fixture');
rpi_expect(!$test_plan['blocked'], 'Rollback fixture preflight failed.');
$execute = ['token' => $test_plan['token'], 'confirm' => true, 'allow_live' => true, 'cursor' => 0];
$first = rpi_response(rpi_http('execute', $owner, $execute), 'Execute rollback fixture');
rpi_expect($first['done'] && empty($first['stopped']), 'Core update failed.');
clean_post_cache($first_id);
rpi_expect(get_post_field('post_title', $first_id, 'raw') === 'Temporary title for restoration', 'Core update was not persisted.');
$digest_after_write = rpi_content_digest();
$retry = rpi_response(rpi_http('execute', $owner, $execute), 'Replay completed cursor');
rpi_expect($retry['results'] === $first['results'] && rpi_content_digest() === $digest_after_write, 'A retry applied changes twice.');
$undo = ['token' => $test_plan['token'], 'row' => 2, 'confirm' => true, 'allow_live' => false];
[$denied] = rpi_http('rollback', $owner, $undo);
rpi_expect($denied === 403 && rpi_content_digest() === $digest_after_write, 'Rollback consent not enforced.');
$undo['allow_live'] = true;
$restored = rpi_response(rpi_http('rollback', $owner, $undo), 'Rollback live core field');
clean_post_cache($first_id);
rpi_expect(!empty($restored['results'][0]['rolled_back']) && get_post_field('post_title', $first_id, 'raw') === $previous, 'Rollback did not restore the saved title.');
echo "PASS cursor replay, published rollback consent and core title restoration\n";

// A missing parent blocks the whole plan before any content can change.
$invalid_rows = rpi_fixture_rows('lab_offering', $schemas['lab_offering']);
$invalid_rows = [array_merge($invalid_rows[0], ['parent_course' => 'unknown-course'])];
$source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv($invalid_rows)), 'Upload missing-parent fixture');
$before = rpi_content_digest();
$bad_plan = rpi_response(rpi_http('preflight', $owner, [
    'source' => $source['token'], 'pod' => 'lab_offering',
    'mapping' => ['post_name' => 'slug', 'post_title' => 'title', 'parent_course' => 'parent_course'],
    'options' => ['mode' => 'create'],
]), 'Preflight unknown parent');
rpi_expect($bad_plan['blocked'] === 1 && !empty($bad_plan['rows'][0]['errors']), 'Missing parent was not blocked.');
[$denied] = rpi_http('execute', $owner, ['token' => $bad_plan['token'], 'cursor' => 0, 'confirm' => true]);
rpi_expect($denied >= 400 && rpi_content_digest() === $before, 'Blocked plan changed content.');
echo "PASS missing parent blocked at preflight\n";

$imported = [];
$native_fields = $relationships = 0;
foreach ($schemas as $type => $groups) {
    $rows = rpi_fixture_rows($type, $groups);
    $definitions = array_merge(...array_values($groups));
    $upload = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv($rows)), 'Upload');
    rpi_expect($upload['count'] === count($rows) && $upload['sample'][0] === $rows[0], 'Source preview changed.');
    $schema = RPI_Engine::schema($type);
    $mapping = RPI_Engine::auto_map($upload['headers'], $schema);
    rpi_expect(!array_diff_key($definitions, $mapping), 'Incomplete custom-field mapping for ' . $type);
    rpi_expect(isset($mapping['seo_description']), 'Yoast mapping unavailable.');
    $config = [
        'source' => $upload['token'], 'pod' => $type, 'mapping' => $mapping,
        'options' => ['mode' => $type === 'lab_course' ? 'update' : 'create', 'preserve_blank' => true],
    ];
    $before = rpi_content_digest();
    [$cross_owner_status] = rpi_http('preflight', $other_admin, $config);
    rpi_expect($cross_owner_status >= 400, 'Another administrator accessed a source.');
    $plan = rpi_response(rpi_http('preflight', $owner, $config), 'Preflight');
    $expected_action = $type === 'lab_course' ? 'update' : 'create';
    rpi_expect(!$plan['blocked'] && $plan['counts'][$expected_action] === count($rows), 'Unexpected plan: ' . wp_json_encode($plan['rows'][0]));
    rpi_expect($before === rpi_content_digest(), 'Preflight changed posts, meta or relationship tables.');
    $execution = ['token' => $plan['token'], 'confirm' => true, 'allow_live' => $type === 'lab_course', 'cursor' => 0];
    if ($type === 'lab_course') {
        [$code] = rpi_http('execute', $owner, array_merge($execution, ['allow_live' => false]));
        rpi_expect($code >= 400 && $before === rpi_content_digest(), 'Live update confirmation did not protect published content.');
    }
    [$code] = rpi_http('execute', $other_admin, $execution);
    rpi_expect($code >= 400 && $before === rpi_content_digest(), 'Plan ownership was not enforced.');
    foreach ($rows as $cursor => $row) {
        $execution['cursor'] = $cursor;
        $progress = rpi_response(rpi_http('execute', $owner, $execution), 'Execute');
        rpi_expect(empty($progress['stopped']) && $progress['cursor'] === $cursor + 1, 'Execution stopped: ' . wp_json_encode($progress));
        $result = end($progress['results']);
        rpi_expect($result['status'] === ($expected_action === 'update' ? 'updated' : 'created'), 'Incorrect report status.');
        $id = (int)$result['id'];
        clean_post_cache($id);
        $post = get_post($id);
        rpi_expect($post && $post->post_name === $row['slug'] && $post->post_type === $type, 'Incorrect record identity.');
        if ($type === 'lab_course') {
            rpi_expect($id === $originals[$row['slug']] && $post->post_status === 'publish', 'Existing identity or status changed.');
            rpi_expect($post->post_content === '<p>Hand-built layout</p>' && get_post_meta($id, '_elementor_data', true) === '[]'
                && get_post_meta($id, '_thumbnail_id', true) === '1234' && get_post_meta($id, 'unmapped_value', true) === 'retain',
                'An unmapped value changed.');
        } else {
            rpi_expect($post->post_status === 'draft', 'New record is not a draft.');
        }
        $record = pods($type, $id);
        foreach ($definitions as $key => $field) {
            if ($field['type'] === 'pick') {
                $value = $record->field($key . '.ID', true);
                rpi_expect((int)$value === $imported[$field['pick_val']][$row[$key]], 'Wrong native parent ID for ' . $key);
                $relationships++;
            } else {
                rpi_expect($record->field(['name' => $key, 'raw' => true]) === $row[$key], 'Native field mismatch for ' . $type . '/' . $row['slug'] . '/' . $key);
            }
            $native_fields++;
        }
        rpi_expect(get_post_meta($id, '_yoast_wpseo_metadesc', true) === $row['meta_description'], 'Yoast description was not saved.');
        $imported[$type][$row['slug']] = $id;
    }
    rpi_expect($progress['done'] === true, 'Final response did not indicate completion.');
    $count = count(get_posts(['post_type' => $type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']));
    rpi_expect($count === count($rows), 'Unexpected record count for ' . $type);
    echo "PASS $type: $count records, $expected_action, native field read-back\n";
}
rpi_expect($relationships === 160, 'Relationship count mismatch.');
echo "PASS $native_fields native field reads including $relationships parent relationships; 96 records total\n";
