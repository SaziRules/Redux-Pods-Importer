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
$saved = pods('lab_constraint', $record)->save(['source_code' => 'COURSE-7', 'brief' => 'Retain', 'active_flag' => 1, 'must_accept' => 1]);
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

$edge_before = rpi_content_digest();
$bad_checkbox = rpi_response(rpi_constraint_plan($owner, ['slug'=>'known-record','accept'=>'0'],
    ['post_name'=>'slug','must_accept'=>'accept'], ['mode'=>'update']), 'Reject unchecked required checkbox');
rpi_expect($bad_checkbox['blocked'] === 1 && rpi_content_digest() === $edge_before, 'Required checkbox accepted 0 at preflight.');

$bad_title = rpi_response(rpi_constraint_plan($owner, ['slug'=>'known-record','title'=>'','brief'=>'Changed'],
    ['post_name'=>'slug','post_title'=>'title','brief'=>'brief'], ['mode'=>'update','preserve_blank'=>false]), 'Reject blank post_title clear');
rpi_expect($bad_title['blocked'] === 1 && rpi_content_digest() === $edge_before, 'Blank post_title clear passed preflight.');

$clear_flag_src = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([
    ['slug'=>'known-record','flag'=>''],
])), 'Upload blank boolean clear');
$clear_flag_plan = rpi_review_and_stage($owner, [
    'source'=>$clear_flag_src['token'], 'pod'=>'lab_constraint', 'mapping'=>['post_name'=>'slug','active_flag'=>'flag'],
    'options'=>['mode'=>'update','preserve_blank'=>false],
]);
$clear_flag_res = rpi_response(rpi_http('execute', $owner, ['token'=>$clear_flag_plan['token'],'cursor'=>0,'confirm'=>true]), 'Execute blank boolean clear');
rpi_expect($clear_flag_res['done'] && $clear_flag_res['results'][0]['status'] === 'updated', 'Blank boolean clear failed.');
clean_post_cache($record);
rpi_expect((int) pods('lab_constraint', $record)->raw('active_flag') === 0, 'Cleared boolean did not persist 0.');

$trashed = wp_insert_post(['post_type'=>'lab_constraint','post_title'=>'Recycled draft','post_name'=>'recycled-draft','post_status'=>'draft'], true);
rpi_expect(!is_wp_error($trashed) && $trashed > 0 && wp_trash_post($trashed), 'Could not trash fixture draft.');
$recreate_src = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([
    ['slug'=>'recycled-draft','title'=>'Recycled draft','brief'=>'Fresh copy'],
])), 'Upload recycled draft');
$recreate_plan = rpi_review_and_stage($owner, [
    'source'=>$recreate_src['token'], 'pod'=>'lab_constraint',
    'mapping'=>['post_name'=>'slug','post_title'=>'title','brief'=>'brief'],
    'options'=>['mode'=>'create'],
]);
$recreate_res = rpi_response(rpi_http('execute', $owner, ['token'=>$recreate_plan['token'],'cursor'=>0,'confirm'=>true]), 'Create draft matching trashed title');
rpi_expect($recreate_res['done'] && $recreate_res['results'][0]['status'] === 'created', 'Trashed title blocked new draft creation.');
wp_delete_post($trashed, true);
wp_delete_post((int)$recreate_res['results'][0]['id'], true);
echo "PASS boolean blank clearing, required checkbox preflight, blank post_title guard and trashed title exclusion\n";
