<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

if (($argv[1] ?? '') === 'tick') {
    if (isset($argv[2])) {
        $target=(int)$argv[2];
        add_action('updated_post_meta', static function ($mid,$id,$key) use ($target) {
            if ((int)$id === $target && $key === 'attribute_02') {
                fwrite(STDOUT,"persisted\n");
                fflush(STDOUT);
                fgets(STDIN);
            }
        },10,3);
    }
    RPI_Work::tick();
    exit;
}

function rollback_tick(?int $kill_at=null): void {
    $cmd=[PHP_BINARY,__FILE__,'tick'];
    if ($kill_at) $cmd[]=(string)$kill_at;
    $child=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    rpi_expect(is_resource($child),'Could not start the independent cron worker.');
    if ($kill_at) {
        stream_set_timeout($pipes[1],60);
        $seen=trim((string)fgets($pipes[1]));
        proc_terminate($child,9);
    } else {
        stream_get_contents($pipes[1]);
    }
    fclose($pipes[0]);
    fclose($pipes[1]);
    $code=proc_close($child);
    rpi_expect($kill_at ? $seen==='persisted' : $code===0,'Cron worker did not reach the requested boundary.');
}
$uid=wp_insert_user(['user_login'=>'whole-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$other=rpi_session((int)get_user_by('login','labadmin')->ID);
$owner=rpi_session($uid);
$prefix='whole-'.bin2hex(random_bytes(4));
$rows=$ids=[];
for ($i=0;$i<28;$i++) {
    $slug=$prefix.'-'.$i;
    $changed=$i<=3 || $i>=25;
    if ($i!==3) {
        $ids[$i]=wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug,'post_title'=>$slug,
            'post_content'=>'Protected body','post_status'=>$i===1?'publish':'draft'],true);
        rpi_expect(!is_wp_error($ids[$i]),'Could not create test post.');
        update_post_meta($ids[$i],'attribute_02','Original');
    }
    $rows[]=['slug'=>$slug,'field'=>$changed?'Imported':'Original'];
}
$source=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload rollback source');
$plan=rpi_review_and_stage($owner,['source'=>$source['token'],'pod'=>'lab_campus',
    'mapping'=>['post_name'=>'slug','post_title'=>'slug','attribute_02'=>'field'],'options'=>['mode'=>'upsert']]);
$token=$plan['token'];
foreach (array_keys($rows) as $cursor) {
    $req=new WP_REST_Request('POST');
    $req->set_header('content-type','application/json');
    $req->set_body(wp_json_encode(['token'=>$token,'cursor'=>$cursor,'latest_only'=>true,'allow_live'=>true,'confirm'=>true]));
    $done=RPI_REST::execute($req);
    rpi_expect($done['cursor']===$cursor+1,'Seed import stopped.');
}
$created=RPI_Journal::results(RPI_Journal::require_job($token),3,1)[0]['id'];
update_post_meta($ids[2],'attribute_02','Existing editor change');
$call=static fn($action,$params=[])=>rpi_http('rollback-run',$owner,['token'=>$token,'action'=>$action]+$params);
$review=static function () use ($call) {
    $pages=[];
    $offset=0;
    do {
        $result=rpi_response($call('review',['offset'=>$offset]),'Review import window');
        rpi_expect($result['next']>$offset,'Empty review window.');
        $pages[]=$result['page'];
        $offset=$result['next'];
    } while ($offset<$result['total']);
    return $pages;
};
$history=static fn()=>rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]),'Read rollback history');
$value=static function($id) {clean_post_cache($id);return get_post_meta($id,'attribute_02',true);};
$before=rpi_content_digest();
$journal=RPI_Journal::require_job($token);
$pages=$review();
rpi_expect(count($pages)===2 && implode('',array_column($pages,'kinds'))==='ULID'.str_repeat('S',21).'UUU','Wrong eligible rows across review pages.');
rpi_expect($before===rpi_content_digest() && $journal===RPI_Journal::require_job($token),'Review wrote content or history.');
rpi_expect(rpi_http('rollback-run',$other,['token'=>$token,'action'=>'review'])[0]===404,'Review crossed owners.');
$start=['pages'=>$pages,'confirm'=>true];
$bad=$pages;
$bad[0]['kinds'][2]='U';
rpi_expect($call('start',['pages'=>$bad]+$start)[0]===409 && $call('start',['pages'=>[$pages[0]]]+$start)[0]===409,'Accepted a widened or incomplete review.');
$initial=rpi_response($call('start',$start),'Queue whole rollback');
rpi_expect($initial['selected']===4 && $initial['remaining']===28 && !isset($initial['key']),'Wrong scheduled selection or private work key.');
rpi_expect(rpi_response($call('start',$start),'Retry schedule')===$initial,'Queue retry made another job.');
rpi_expect(rpi_http('forget',$owner,['token'=>$token,'confirm'=>true])[0]===409,'Removed active recovery.');
rpi_expect(rpi_http('rollback',$owner,['token'=>$token,'row'=>2,'confirm'=>true])[0]===409,'Concurrent manual restore changed the run.');
rpi_expect($before===rpi_content_digest(),'Scheduling wrote content.');
update_post_meta($ids[26],'attribute_02','Later editor change');
$wait=static function() use ($history) {
    for ($i=0;$i<8;$i++) {
        rollback_tick();
        $job=$history();
        if ($job['rollback_run']['state']!=='queued') return $job;
    }
    throw new RuntimeException('Cron did not finish the small fixture.');
};
$job=$wait();
rpi_expect($job['rollback_run']['state']==='stopped' && $job['rollback_run']['restored']===1 && $job['rollback_run']['remaining']===27 && $job['rollback_run']['stopped_row']===28 &&
    $value($ids[27])==='Original' && $value($ids[26])==='Later editor change' && $value($ids[25])==='Imported','Failed to stop in reverse order on a changed row.');
$again=$review();
$start=['confirm'=>true,'pages'=>$again];
$queued=rpi_response($call('start',$start),'Schedule next review');
rpi_expect($queued['selected']===2,'Wrong remaining non-live selection.');
rollback_tick($ids[25]);
$job=$wait();
rpi_expect($job['status']==='interrupted' && $job['pending']['row']===27 && $job['rollback_run']['restored']===0 && $job['rollback_run']['state']==='stopped','Uncertain restore was replayed or lost.');
rpi_response(rpi_http('rollback',$owner,['token'=>$token,'row'=>27,'verify_restored'=>true,'confirm'=>true]),'Verify fully restored row after worker death');
$start=['confirm'=>true,'pages'=>$review()];
$queued=rpi_response($call('start',$start),'Schedule restricted scope');
rpi_expect($queued['selected']===1,'Expected one draft update.');
$job=$wait();
rpi_expect($job['rollback_run']['state']==='finished' && $job['rollback_run']['restored']===1 && $value($ids[0])==='Original' &&
    $value($ids[1])==='Imported' && get_post_status($created)==='draft','Consent exclusions failed.');
$start=['confirm'=>true,'allow_live'=>true,'trash_drafts'=>true,'pages'=>$review()];
$queued=rpi_response($call('start',$start),'Schedule explicit live and draft consent');
rpi_response($call('stop',['confirm'=>true,'id'=>$queued['id']]),'Stop queued rollback');
rpi_expect(rpi_response($call('start',$start),'Replay stopped admission')['state']==='stopped','A delayed admission restarted a stopped rollback.');
$start['pages']=$review();
$new=rpi_response($call('start',$start),'Independently review and restart');
rpi_expect($call('stop',['confirm'=>true,'id'=>$queued['id']])[0]===409 && $new['selected']===2,'A stale stop changed the new run.');
$job=$wait();
clean_post_cache($created);
rpi_expect($job['rollback_run']['state']==='finished' && $job['rollback_run']['remaining']===0 && $job['rollback_run']['restored']===2 &&
    $value($ids[1])==='Original' && get_post_status($created)==='trash','The selected live update and created draft did not finish.');
rpi_expect($value($ids[2])==='Existing editor change' && $value($ids[26])==='Later editor change' && get_post_field('post_content',$ids[0],'raw')==='Protected body','Damaged excluded or unrelated content.');
rpi_expect(!isset($job['rollback_hashes'],$job['rollback_run']['key']),'History exposed the private manifest.');
echo "PASS native whole-import rollback across pages, reverse ordering, consent, conflict stop, crash reconciliation, retry and protected data\n";
