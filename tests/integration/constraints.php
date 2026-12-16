<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';

$owner = rpi_session((int)get_user_by('login', 'labadmin')->ID);
function rpi_constraint_plan(array $owner, array $row, array $mapping, array $options): array {
    $source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([$row])), 'Upload constraint case');
    return rpi_http('preflight', $owner, [
        'source' => $source['token'], 'pod' => 'lab_constraint', 'mapping' => $mapping, 'options' => $options,
    ]);
}
$fields = array_column(rpi_response(rpi_http('schema', $owner, null, null, ['pod' => 'lab_constraint']), 'Read constraint schema'), null, 'key');
rpi_expect($fields['source_code']['unique'] && $fields['brief']['required'] && !$fields['editorial_note']['supported'], 'Constraint discovery failed.');
$record = wp_insert_post(['post_type' => 'lab_constraint', 'post_title' => 'Known record', 'post_name' => 'known-record', 'post_status' => 'draft'], true);
rpi_expect(!is_wp_error($record) && $record > 0, 'Failed to create scoped identity fixture.');
$saved = pods('lab_constraint', $record)->save(['source_code' => 'COURSE-7', 'brief' => 'Retain']);
rpi_expect(is_numeric($saved) && (int)$saved === $record, 'Failed to seed populated unique identity.');
$foreign = (int)get_posts(['post_type' => 'post', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 1])[0];
rpi_expect($foreign > 0, 'Missing unrelated WordPress sample record.');
$before = rpi_content_digest();
$duplicate_source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([
    ['source'=>(string)$record, 'title'=>'First'], ['source'=>'+' . $record, 'title'=>'Second'],
])), 'Upload overlapping matches');
$duplicates = rpi_response(rpi_http('preflight', $owner, [
    'source'=>$duplicate_source['token'], 'pod'=>'lab_constraint', 'mapping'=>['post_id'=>'source','post_title'=>'title'],
    'options'=>['mode'=>'update','match_by'=>'post_id'], 'preview_only'=>true,
]), 'Check overlapping matches');
rpi_expect($duplicates['blocked'] === 1 && !isset($duplicates['token']), 'Two identities matched the same target.');

$length = rpi_response(rpi_constraint_plan($owner,['slug'=>'too-long-native-brief','title'=>'Length rule','brief'=>str_repeat('é',256)],
    ['post_name'=>'slug','post_title'=>'title','brief'=>'brief'],['mode'=>'create']),'Review default native text limit');
rpi_expect($length['blocked']===1 && !RPI_Engine::matches('lab_constraint','too-long-native-brief'),'Oversized native text reached content writes.');

foreach ([
    ['post_id', (string)$record, true],
    ['post_id', (string)$foreign, false],
    ['source_code', 'COURSE-7', true],
] as [$identity, $value, $expected_update]) {
    $plan = rpi_response(rpi_constraint_plan($owner, ['source' => $value, 'new_title' => 'Review title'],
        [$identity => 'source', 'post_title' => 'new_title'], ['mode' => 'update', 'match_by' => $identity]), 'Plan identity match');
    if ($expected_update) {
        rpi_expect(!$plan['blocked'] && $plan['counts']['update'] === 1 && $plan['rows'][0]['id'] === $record, 'Failed to match selected identity.');
    } else {
        rpi_expect($plan['blocked'] === 1, 'A foreign post type could be targeted by ID.');
    }
}
$plan = rpi_response(rpi_constraint_plan($owner, ['slug' => 'new-constraint', 'title' => 'Missing brief'],
    ['post_name' => 'slug', 'post_title' => 'title'], ['mode' => 'create']), 'Preflight missing required value');
rpi_expect($plan['blocked'] === 1 && str_contains(implode(' ', $plan['rows'][0]['errors']), 'brief'), 'Missing required field passed preflight.');
[$status] = rpi_constraint_plan($owner, ['slug' => 'known-record', 'comment' => 'Changed'],
    ['post_name' => 'slug', 'editorial_note' => 'comment'], ['mode' => 'update']);
rpi_expect($status >= 400, 'Restricted field mapping accepted.');
rpi_expect(rpi_content_digest() === $before, 'Constraint checks changed protected content.');
echo "PASS scoped ID and configured unique-field matching, required and role-restricted fields\n";

$source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([
    ['slug'=>'known-record','amount'=>'12.755'],
])), 'Upload fractional cents');
$config = ['source'=>$source['token'],'pod'=>'lab_constraint','mapping'=>['post_name'=>'slug','fee'=>'amount'],'options'=>['mode'=>'update']];
$invalid = rpi_response(rpi_http('preflight', $owner, $config), 'Review fractional cents');
rpi_expect($invalid['blocked'] === 1 && !isset($invalid['token']) && rpi_content_digest() === $before,
    'Native currency review accepted loss of precision or changed content.');
$source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([
    ['slug'=>'known-record','amount'=>'12.75'],
])), 'Upload exact cents');
$config['source'] = $source['token'];
$plan = rpi_review_and_stage($owner, $config);
$result = rpi_response(rpi_http('execute', $owner, ['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]), 'Write exact cents');
rpi_expect($result['done'] && $result['results'][0]['status'] === 'updated', 'Currency update failed.');
clean_post_cache($record);
rpi_expect((string) pods('lab_constraint', $record)->raw('fee') === '12.75', 'Native currency read-back differs.');
echo "PASS native currency precision, signed update and Pods read-back\n";
