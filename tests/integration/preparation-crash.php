<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

if (($argv[1] ?? '') === 'worker') {
    wp_set_current_user((int)$argv[2]);
    $option = RPI_Journal::key($argv[3]).'_row_3';
    $stop = static function () {
        fwrite(STDOUT, "snapshot\n");
        fflush(STDOUT);
        fgets(STDIN);
        throw new RuntimeException('Expected termination during snapshot preparation.');
    };
    if ($argv[4] === 'before') add_filter('pre_update_option_'.$option, $stop);
    else add_action('add_option_'.$option, $stop);
    wp_set_current_user(0);
    RPI_Work::tick();
    exit;
}

function rpi_interrupt_preparation(int $owner, string $token, string $phase): void {
    $worker = proc_open([PHP_BINARY,__FILE__,'worker',(string)$owner,$token,$phase],
        [0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    rpi_expect(is_resource($worker),'Could not start preparation worker.');
    try {
        stream_set_timeout($pipes[1],45);
        rpi_expect(trim((string)fgets($pipes[1]))==='snapshot','Worker did not reach the expected checkpoint.');
    } finally {
        proc_terminate($worker,9);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($worker);
    }
}

$user=wp_insert_user(['user_login'=>'prepare-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
rpi_expect(!is_wp_error($user),'Could not create test administrator.');
$auth=rpi_session($user);
foreach (['retry','edit'] as $scenario) {
    $slug='prepare-'.bin2hex(random_bytes(6));
    $id=wp_insert_post(['post_type'=>'lab_campus','post_status'=>'draft','post_name'=>$slug,'post_title'=>'Prior '.$slug,'post_content'=>'Unmapped body'],true);
    rpi_expect(!is_wp_error($id),'Could not seed the reviewed record.');
    $rows=[['slug'=>$slug.'-first','title'=>'New '.$slug],['slug'=>$slug,'title'=>'Reviewed '.$slug]];
    $source=rpi_response(rpi_http('upload',$auth,null,rpi_fixture_csv($rows)),'Upload checkpoint fixture');
    $plan=rpi_review_and_stage($auth,['pod'=>'lab_campus','source'=>$source['token'],'mapping'=>['post_name'=>'slug','post_title'=>'title'],'options'=>['mode'=>'upsert']]);
    $token=$plan['token'];
    $cmd=['token'=>$token,'confirm'=>true];
    rpi_response(rpi_http('execute',$auth,$cmd+['cursor'=>0]),'Commit the preceding receipt');
    rpi_response(rpi_http('queue',$auth,$cmd+['action'=>'start']),'Queue remaining work');
    $digest=rpi_content_digest();
    foreach (['before','after'] as $phase) {
        rpi_interrupt_preparation($user,$token,$phase);
        $state=rpi_response(rpi_http('history',$auth,null,null,['token'=>$token]),'Read recovery status');
        rpi_expect($state['cursor']===1 && $state['status']==='running' && empty($state['pending']) && $state['queue_state']==='queued',
            'Preparation marked an unwritten row interrupted.');
        rpi_expect(count($state['results'])===1 && $state['results'][0]['slug']===$slug.'-first','Lost or duplicated the committed receipt.');
        rpi_expect(empty($receipt['may_review_recovery']) && rpi_http('partial-review',$auth,['token'=>$token,'row'=>3])[0]===409,
            'A pre-write editor conflict was offered native recovery.');
        rpi_expect(rpi_http('history',$auth,null,null,['token'=>$token,'row'=>3])[0]===404,'An uncommitted snapshot reached History.');
        rpi_expect(rpi_content_digest()===$digest,'Snapshot preparation changed native content.');
    }
    if ($scenario==='edit') wp_update_post(['ID'=>$id,'post_title'=>'Editor value']);
    RPI_Work::tick();
    $state=rpi_response(rpi_http('history',$auth,null,null,['token'=>$token]),'Read restarted worker');
    clean_post_cache($id);
    $receipt=$state['results'][1]??[];
    rpi_expect($state['cursor']===2 && ($receipt['id']??0)===$id && count($state['results'])===2,'Lost the original target or duplicated a receipt.');
    if ($scenario==='retry') {
        rpi_expect($state['status']==='completed' && $receipt['status']==='updated' && $receipt['can_rollback'] &&
            get_post_field('post_title',$id,'raw')===$rows[1]['title'],'Unwritten update failed to resume.');
        $snap=rpi_response(rpi_http('history',$auth,null,null,['token'=>$token,'row'=>3]),'Read committed snapshot');
        rpi_expect($snap['snapshot']['before']['post_title']==='Prior '.$slug,'Lost original rollback value.');
    } else {
        rpi_expect($state['status']==='stopped' && $receipt['status']==='error' && get_post_field('post_title',$id,'raw')==='Editor value',
            'A later edit was overwritten on restart.');
        rpi_expect(rpi_http('history',$auth,null,null,['token'=>$token,'row'=>3])[0]===404,'An obsolete preparation snapshot survived a failed review.');
    }
    rpi_expect(get_post_field('post_content',$id,'raw')==='Unmapped body','Unrelated body changed.');
    rpi_response(rpi_http('forget',$auth,$cmd),'Remove test history');
    global $wpdb;
    $remains = $wpdb->get_var($wpdb->prepare("SELECT option_id FROM $wpdb->options WHERE option_name = %s", RPI_Journal::key($token).'_row_3'));
    rpi_expect($remains === null && !$wpdb->last_error, 'Erasing history retained its row snapshot.');
    echo "PASS $scenario after death before and after persisting the recovery snapshot\n";
}
