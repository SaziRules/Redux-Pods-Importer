<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';

if (($argv[1] ?? '') === 'tick') {
    if (isset($argv[2])) {
        wp_set_current_user((int) get_user_by('login','labadmin')->ID);
        $continuing = ($argv[3] ?? '') === 'continue';
        $option = RPI_Journal::key($argv[2]).($continuing ? '_log' : '_row_2');
        add_action('update_option_'.$option, static function ($old,$snapshot) use ($continuing) {
            if (empty($snapshot[$continuing ? 'continued_from' : 'created_draft'])) return;
            fwrite(STDOUT,"checkpoint\n");
            fflush(STDOUT);
            fgets(STDIN);
            throw new RuntimeException('Unexpected loss of test controller.');
        }, 10, 2);
        if ($continuing) {
            $request=new WP_REST_Request('POST');
            $request->set_header('content-type','application/json');
            $request->set_body(wp_json_encode(['action'=>'continue','token'=>$argv[2],'confirm'=>true,'cursor'=>1,'allow_live'=>true]));
            RPI_REST::queue($request);
            throw new RuntimeException('Expected continuation to reach its checkpoint.');
        }
        wp_set_current_user(0);
    }
    do_action(RPI_Work::TICK);
    exit;
}

function rpi_continuation_tick(?string $stop_token=null,bool $continuing=false): void {
    $command=[PHP_BINARY,__FILE__,'tick'];
    if ($stop_token!==null) $command[]=$stop_token;
    if ($continuing) $command[]='continue';
    $worker=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    rpi_expect(is_resource($worker),'Could not start the background worker.');
    try {
        if ($stop_token!==null) {
            stream_set_timeout($pipes[1],45);
            rpi_expect(trim((string)fgets($pipes[1]))==='checkpoint','Worker did not reach the expected recovery checkpoint.');
        } else {
            stream_get_contents($pipes[1]);
        }
    } finally {
        if ($stop_token!==null) proc_terminate($worker,9);
        foreach ($pipes as $pipe) fclose($pipe);
        $exit=proc_close($worker);
    }
    if ($stop_token===null) rpi_expect($exit===0,'WordPress cron failed.');
}

$other_id = wp_insert_user(['user_login'=>'queue-review-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
rpi_expect(!is_wp_error($other_id),'Could not set up the second administrator.');
$other = rpi_session($other_id);
$owner = rpi_session((int)get_user_by('login','labadmin')->ID);
foreach (['complete','conflict','discard'] as $scenario) {
    $slug = 'continue-'.bin2hex(random_bytes(4));
    $target = wp_insert_post(['post_type'=>'lab_campus','post_status'=>'publish','post_name'=>$slug.'-last','post_title'=>'Before '.$slug],true);
    rpi_expect(!is_wp_error($target),'Failed to seed live record.');
    $rows=[['slug'=>$slug.'-new','title'=>'New '.$slug],['slug'=>$slug.'-last','title'=>'After '.$slug]];
    $source=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload background source');
    $plan=rpi_review_and_stage($owner,['source'=>$source['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title'],
        'options'=>['mode'=>'upsert']]);
    $token=$plan['token'];
    $cmd=['token'=>$token,'confirm'=>true];
    $continue=$cmd+['action'=>'continue','cursor'=>1,'allow_live'=>true];
    rpi_response(rpi_http('queue',$owner,$cmd+['action'=>'start','allow_live'=>true]),'Start job');
    delete_transient(RPI_Journal::key($source['token']));
    delete_transient(RPI_Journal::key($token));
    rpi_continuation_tick($token);
    if ($scenario!=='conflict') {
        rpi_continuation_tick();
        rpi_expect((RPI_Work::state($token)['state']??'')==='recovery','Cron discarded the original remaining rows.');
    }
    rpi_expect(rpi_http('queue',$owner,$continue)[0]===409,'An uncertain row allowed continuation.');
    $digest=rpi_content_digest();
    if ($scenario==='discard') {
        rpi_response(rpi_http('discard',$owner,['token'=>$token]),'Stop remaining work');
        $stopped=rpi_response(rpi_http('reconcile',$owner,$cmd+['row'=>2]),'Verify after discarding remaining work');
        rpi_expect($stopped['status']==='stopped' && $stopped['cursor']===1 && RPI_Work::state($token)===null,'Recreated a discarded plan.');
        rpi_expect(rpi_http('queue',$owner,$continue)[0]===409 && $digest===rpi_content_digest(),'Discarded work could run again.');
        rpi_response(rpi_http('forget',$owner,$cmd),'Release discarded test history');
        echo "PASS discarded remaining background work, retained the verified receipt and preserved content\n";
        continue;
    }
    $state=rpi_response(rpi_http('reconcile',$owner,$cmd+['row'=>2]),'Verify the interrupted creation');
    rpi_expect($state['cursor']===1 && $state['queue_state']==='recovery' && $state['results'][0]['reconciled'],'Missing held recovery or verified creation.');
    rpi_continuation_tick();
    rpi_expect($digest===rpi_content_digest(),'Cron or verification wrote content while waiting for consent.');
    rpi_expect(rpi_http('queue',$owner,array_merge($continue,['allow_live'=>false]))[0]===403,'Continuation reused the original live consent.');
    rpi_expect(rpi_http('queue',$owner,array_merge($continue,['cursor'=>0]))[0]===409,'Continuation accepted a stale cursor.');
    rpi_expect(rpi_http('queue',$other,$continue)[0]>=400,'A different administrator continued this job.');
    rpi_expect(rpi_http('queue',$owner,$cmd+['action'=>'resume','allow_live'=>true])[0]===409,'Ordinary resume released a recovered job.');
    if ($scenario==='conflict') wp_update_post(['ID'=>$target,'post_title'=>'Edited independently']);
    if ($scenario==='complete') {
        rpi_continuation_tick($token,true);
        rpi_continuation_tick();
        rpi_expect($digest===rpi_content_digest() && RPI_Work::state($token)['state']==='recovery','A partial continuation released content writes.');
    }
    $started=rpi_response(rpi_http('queue',$owner,$continue),'Continue remaining rows');
    rpi_expect($started['queue_state']==='queued' && $started['cursor']===1,'Continuation replayed the verified row.');
    rpi_response(rpi_http('queue',$owner,$cmd+['action'=>'pause']),'Pause after continuing');
    $again=rpi_response(rpi_http('queue',$owner,$continue),'Replay an old continuation');
    rpi_expect($again['queue_state']==='paused','A replay undid a later pause.');
    rpi_response(rpi_http('queue',$owner,$cmd+['action'=>'resume','allow_live'=>true]),'Resume normal pause');
    rpi_continuation_tick();
    $done=rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]),'Read completed recovery');
    $expected=$scenario==='complete' ? 'completed' : 'stopped';
    clean_post_cache($target);
    rpi_expect($done['status']===$expected && $done['cursor']===2 && count($done['results'])===2,'Incorrect final receipts.');
    rpi_expect($done['results'][0]===$state['results'][0] && count(RPI_Engine::matches('lab_campus',$slug.'-new'))===1,'Created or acknowledged the first draft twice.');
    rpi_expect(get_post_field('post_title',$target,'raw')===($scenario==='complete'?'After '.$slug:'Edited independently') && get_post_status($target)==='publish','Lost the approved change or overwrote a later editor.');
    $late=rpi_response(rpi_http('queue',$owner,$continue),'Retry after cleanup');
    rpi_expect($late['results']===$done['results'] && RPI_Work::state($token)===null,'Late retry re-created a queue.');
    rpi_response(rpi_http('forget',$owner,$cmd),'Release test history');
    echo "PASS background continuation $scenario after worker death, source expiry, verification and fresh consent\n";
}
