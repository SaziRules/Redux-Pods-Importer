<?php
if (PHP_SAPI !== 'cli') exit;
if (($argv[1] ?? '') === 'disabled') define('EMPTY_TRASH_DAYS', 0);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';

if (($argv[1] ?? '') === 'disabled') {
    wp_set_current_user((int)$argv[2]);
    $request = new WP_REST_Request('POST');
    $request->set_header('content-type','application/json');
    $request->set_body(fgets(STDIN));
    try {
        RPI_REST::rollback($request);
    } catch (RuntimeException $error) {
        if ($error->getCode() === 409 && str_contains($error->getMessage(), 'Enable WordPress Trash')) exit(0);
        throw $error;
    }
    throw new RuntimeException('Trash was accepted with retention disabled.');
}

if (($argv[1] ?? '') === 'worker') {
    [$user, $payload, $phase] = json_decode(fgets(STDIN), true, 16, JSON_THROW_ON_ERROR);
    wp_set_current_user($user);
    $pause = static function () {
        fwrite(STDOUT, "checkpoint\n");
        fflush(STDOUT);
        fgets(STDIN);
        throw new RuntimeException('Worker expected interruption.');
    };
    add_action($phase === 'before' ? 'wp_trash_post' : 'trashed_post', $pause, PHP_INT_MAX);
    $request = new WP_REST_Request('POST');
    $request->set_header('content-type', 'application/json');
    $request->set_body(wp_json_encode($payload));
    RPI_REST::rollback($request);
    throw new RuntimeException('Worker did not reach the native Trash transition.');
}

function draft_user(): int {
    $user = wp_insert_user(['user_login'=>'trash-'.bin2hex(random_bytes(6)), 'user_pass'=>wp_generate_password(), 'role'=>'administrator']);
    rpi_expect(!is_wp_error($user), 'Could not create the disposable operator.');
    return $user;
}

$other = rpi_session(draft_user());
$user = draft_user();
$owner = rpi_session($user);
$prefix = 'trash-'.bin2hex(random_bytes(5));
$cases = ['selected', 'meta', 'body', 'child', 'comment', 'related', 'published', 'menu', 'term', 'before', 'after', 'untouched'];
$rows = [];
foreach ($cases as $case) $rows[] = ['slug'=>$prefix.'-'.$case, 'field'=>'New '.$case];
// The encoded Unicode character crosses the 191-byte boundary for a native Trash slug.
$long_stem = str_pad($prefix, 187, 'a');
$long_slug = $long_stem . '%e2%82%ac';
$rows[array_search('after', $cases, true)]['slug'] = $long_slug;
$source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv($rows)), 'Upload recoverable drafts');
$plan = rpi_review_and_stage($owner, ['source'=>$source['token'], 'pod'=>'lab_campus',
    'mapping'=>['post_name'=>'slug','post_title'=>'slug','attribute_02'=>'field'], 'options'=>['mode'=>'create']]);
$token = $plan['token'];
foreach ($cases as $cursor=>$case) {
    $done = rpi_response(rpi_http('execute',$owner,['token'=>$token,'cursor'=>$cursor,'confirm'=>true]),'Create draft');
    $receipt = $done['results'][$cursor];
    rpi_expect($receipt['status'] === 'created' && $receipt['can_rollback'], 'A completed draft lost its recovery evidence.');
    $ids[$case] = $receipt['id'];
}
$query = ['token'=>$token];
$review = rpi_response(rpi_http('rollback-review',$owner,$query),'Review created drafts');
rpi_expect(count(array_column($review['rows'],'approval')) === count($cases),'An untouched draft was ineligible.');
$payload = static function (string $case) use ($query, $cases, $review): array {
    $entry = $review['rows'][array_search($case,$cases,true)];
    return $query + ['row'=>$entry['row'],'approval'=>$entry['approval'],'expires'=>$review['expires'],'confirm'=>true,'trash_draft'=>true];
};
rpi_expect(rpi_http('rollback',$other,$payload('selected'))[0]===404, 'Another owner moved a draft to Trash.');
rpi_expect(rpi_http('rollback',$owner,['trash_draft'=>false]+$payload('selected'))[0]===403, 'Ordinary update consent authorized Trash.');

update_post_meta($ids['meta'], '_elementor_data', 'Later builder edit');
wp_update_post(['ID'=>$ids['body'],'post_content'=>'Later body']);
$attachment = wp_insert_attachment(['post_parent'=>$ids['child'],'post_title'=>'Attached file','post_status'=>'inherit']);
$comment = wp_insert_comment(['comment_post_ID'=>$ids['comment'],'comment_content'=>'Later comment','comment_approved'=>1]);
$related = wp_insert_post(['post_type'=>'lab_offering','post_status'=>'draft','post_title'=>'Later child']);
$saved = pods('lab_offering', $related)->save('parent_campus',$ids['related']);
rpi_expect($attachment && $comment && (int)$saved===$related, 'Could not seed native dependencies.');
wp_update_post(['ID'=>$ids['published'],'post_status'=>'publish']);
$menu = wp_create_nav_menu('draft-menu-'.$prefix);
$item = wp_update_nav_menu_item($menu,0,['menu-item-type'=>'post_type','menu-item-object'=>'lab_campus','menu-item-object-id'=>$ids['menu'],'menu-item-status'=>'publish']);
rpi_expect(!is_wp_error($item) && $item>0,'Could not attach native menu item.');
register_taxonomy_for_object_type('category','lab_campus');
$term = wp_insert_term('draft-term-'.$prefix,'category');
rpi_expect(!is_wp_error($term) && !is_wp_error(wp_set_object_terms($ids['term'],[$term['term_id']],'category')), 'Could not assign a native term.');
$digest = rpi_content_digest();
$changed = rpi_response(rpi_http('rollback-review',$owner,$query),'Recheck changed drafts');
foreach (['meta','body','child','comment','related','published','menu','term'] as $case) {
    $entry = $changed['rows'][array_search($case,$cases,true)];
    rpi_expect(!isset($entry['approval']) && !empty($entry['message']), 'Wrong recovery eligibility for '.$case);
    rpi_expect(rpi_http('rollback',$owner,$payload($case))[0] === 409, 'A stale review changed '.$case);
}
rpi_expect(rpi_content_digest()===$digest, 'Checking conflicts modified records.');
$disabled = proc_open([PHP_BINARY,__FILE__,'disabled',(string)$user],[0=>['pipe','r'],1=>STDOUT,2=>STDERR],$pipes);
fwrite($pipes[0],wp_json_encode($payload('selected'))."\n"); fclose($pipes[0]);
rpi_expect(proc_close($disabled) === 0,'Permanent deletion guard failed.');
global $wpdb;
$identity = static fn(int $id) => $wpdb->get_row($wpdb->prepare("SELECT guid,post_date,post_date_gmt FROM $wpdb->posts WHERE ID=%d",$id),ARRAY_A);
$original_identity = $identity($ids['selected']);
$applied = rpi_response(rpi_http('rollback',$owner,$payload('selected')),'Trash the selected draft');
rpi_expect($applied === ['row'=>2,'rolled_back'=>true] && rpi_response(rpi_http('rollback',$owner,$payload('selected')),'Replay')===$applied, 'Retry lost its receipt.');
clean_post_cache($ids['selected']);
rpi_expect(get_post_status($ids['selected'])==='trash' && get_post_meta($ids['selected'],'attribute_02',true)==='New selected', 'Trashed draft lost native data.');
rpi_expect($identity($ids['selected'])===$original_identity,'The Trash transition rewrote the draft dates or GUID.');
wp_untrash_post($ids['selected']);
rpi_expect(get_post_status($ids['selected'])==='draft' && get_post_field('post_name',$ids['selected'],'raw')===$prefix.'-selected', 'Core could not restore the same draft and slug.');

foreach (['before','after'] as $phase) {
    $request = $payload($phase);
    unset($request['expires'],$request['approval']);
    $worker = proc_open([PHP_BINARY,__FILE__,'worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    rpi_expect(is_resource($worker), 'Could not start isolated recovery process.');
    try {
        fwrite($pipes[0],wp_json_encode([$user,$request,$phase])."\n"); fflush($pipes[0]);
        stream_set_timeout($pipes[1],40);
        rpi_expect(trim((string)fgets($pipes[1]))==='checkpoint','Native Trash checkpoint unavailable.');
        rpi_expect(rpi_http('rollback',$owner,$request)[0]===409,'Concurrent recovery request bypassed lock.');
    } finally {
        proc_terminate($worker,9);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($worker);
    }
    $history = rpi_response(rpi_http('history',$owner,null,null,$query),'Inspect interrupted Trash');
    rpi_expect($history['status']==='interrupted' && $history['pending']['trash_draft'], 'Interrupted Trash lost its identity.');
    $verify = ['verify_restored'=>true]+$request;
    if ($phase==='before') {
        rpi_expect(rpi_http('rollback',$owner,$verify)[0]===409, 'Certified a draft that was never trashed.');
        rpi_response(rpi_http('rollback',$owner,['retry_trash'=>true]+$request),'Retry untouched draft');
    } else {
        clean_post_cache($ids[$phase]);
        rpi_expect(get_post_field('post_name',$ids[$phase],'raw')===$long_stem.'__trashed' &&
            get_post_meta($ids[$phase],'_wp_desired_post_slug',true)===$long_slug, 'Core did not retain the original encoded slug.');
        update_post_meta($ids[$phase],'_wp_desired_post_slug',$long_stem);
        rpi_expect(rpi_http('rollback',$owner,$verify)[0]===409, 'Verified a different desired slug after interruption.');
        update_post_meta($ids[$phase],'_wp_desired_post_slug',$long_slug);
        $digest = rpi_content_digest();
        rpi_response(rpi_http('rollback',$owner,$verify),'Verify persisted Trash after process death');
        rpi_expect(rpi_content_digest()===$digest, 'Reconciling a trashed draft wrote to content.');
    }
    clean_post_cache($ids[$phase]);
    rpi_expect(get_post_status($ids[$phase])==='trash', 'Recovered job failed to retain its native Trash result.');
}
rpi_expect(get_post_status($ids['untouched'])==='draft' && get_post_status($ids['published'])==='publish' &&
    get_comment($comment)->comment_approved==='1' && (int)get_post_field('post_parent',$attachment)===$ids['child'], 'An unselected record or dependent changed.');
// An outgoing Pods relationship remains attached to the trashed child and its original parent.
$child_source = rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv([['slug'=>$prefix.'-offering','parent'=>$rows[0]['slug']]])),'Upload related draft');
$child_plan = rpi_review_and_stage($owner,['source'=>$child_source['token'],'pod'=>'lab_offering','mapping'=>['post_name'=>'slug','post_title'=>'slug','parent_campus'=>'parent'],'options'=>['mode'=>'create']]);
$child_job = rpi_response(rpi_http('execute',$owner,['token'=>$child_plan['token'],'confirm'=>true,'cursor'=>0]),'Create related draft');
$created = $child_job['results'][0];
$relation = static fn() => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}podsrel WHERE item_id=%d ORDER BY id",$created['id']), ARRAY_A);
$before_links = $relation();
rpi_expect($created['can_rollback'] && count($before_links)===1 && (int)$before_links[0]['related_item_id']===$ids['selected'],'Native outgoing link missing.');
rpi_response(rpi_http('rollback',$owner,['token'=>$child_plan['token'],'row'=>2,'confirm'=>true,'trash_draft'=>true]),'Trash related draft');
clean_post_cache($created['id']);
rpi_expect($relation()===$before_links && get_post_status($created['id'])==='trash' && get_post_status($ids['selected'])==='draft','Trashing an imported child altered native relationships.');
echo "PASS opted-in draft Trash, native untrash, owner isolation, stale metadata, content, status, child, comment and incoming Pods links, two killed workers and content-free reconciliation\n";
