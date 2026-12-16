<?php
// The disposable runner provisions the schemas and owns every process and post used here.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';
require_once WP_PLUGIN_DIR . '/redux-pods-importer/includes/receipt-audit.php';

if (($argv[1] ?? '') === 'worker') {
    [$route, $payload, $slug, $title, $phase] = json_decode(fgets(STDIN), true, 8, JSON_THROW_ON_ERROR);
    wp_set_current_user((int) get_user_by('login', 'labadmin')->ID);
    $pause = static function () {
        fwrite(STDOUT, "persisted\n");
        fflush(STDOUT);
        fgets(STDIN);
        throw new RuntimeException('Controller disconnected before interruption.');
    };
    if ($phase === 'collision') {
        add_filter('update_post_metadata', static function ($previous,$id,$key) {
            if ($key === RPI_Engine::CREATION_META) add_post_meta($id,$key,'site-owned',true);
            return $previous;
        }, 1, 3);
        add_action('save_post_lab_campus',$pause,1,0);
    } elseif ($phase === 'unmarked') {
        add_filter('update_post_metadata', static function ($previous,$id,$key) use ($pause) {
            if ($key === RPI_Engine::CREATION_META) $pause();
            return $previous;
        }, 1, 3);
    } elseif ($phase === 'final') {
        $option = RPI_Journal::key($payload['token']).'_row_2';
        add_action('update_option_'.$option, static function ($old,$snapshot) use ($pause) {
            if (!empty($snapshot['created_draft'])) $pause();
        }, 10, 2);
    } elseif ($phase === 'within-reference') {
        // Pods removes the individual IDs before replacing the remaining relationship stores.
        add_action('deleted_post_meta',static function ($deleted_ids,$id,$key) use ($slug,$pause) {
            if ($key==='parent_course' && get_post_field('post_name',$id,'raw')===$slug) $pause();
        }, 10, 3);
    } elseif ($phase === 'recovered-before-receipt') {
        add_filter('pre_update_option_'.RPI_Journal::key($payload['token']).'_log', static function ($job) use ($pause) {
            if ($job['status'] !== 'interrupted' && empty($job['pending'])) $pause();
            return $job;
        });
    } elseif ($phase === 'partial-recovery') {
        // Stop after the restored Pods field is durable and before WordPress restores the title.
        add_action('updated_post_meta', static function ($meta_id, $id, $key, $value) use ($slug, $pause) {
            if ($key === 'attribute_02' && $value === 'Original attribute' && get_post_field('post_name', $id, 'raw') === $slug) $pause();
        }, 10, 4);
    } elseif ($route==='rollback' || in_array($phase,['mixed','caught'],true)) {
        // WordPress persisted the post columns; interrupt before the restored SEO value reaches postmeta.
        add_filter('update_post_metadata',static function ($previous,$id,$key) use ($slug,$pause,$phase) {
            if ($key==='_yoast_wpseo_metadesc' && get_post_field('post_name',$id,'raw')===$slug) {
                if ($phase==='caught') throw new RuntimeException('Site save hook failed.');
                $pause();
            }
            return $previous;
        },1,3);
    } else {
        add_action('save_post_lab_campus',static function ($id,$post) use ($slug,$title,$pause) {
            if ($post->post_name===$slug && $post->post_title===$title) $pause();
        },1,2);
    }
    $request = new WP_REST_Request('POST');
    $request->set_header('content-type', 'application/json');
    $request->set_body(wp_json_encode($payload));
    $method = str_replace('-', '_', $route);
    $result = RPI_REST::$method($request);
    if ($phase === 'caught') {
        rpi_expect($result['results'][0]['status']==='error' && $result['results'][0]['may_review_recovery'], 'Native failure lost its error receipt.');
        echo "recorded\n";
        exit;
    }
    throw new RuntimeException('Expected to reach the native post-save checkpoint.');
}

function rpi_kill_during_save(array $owner, string $route, array $payload, string $slug, string $title, string $phase): void {
    $worker = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', __FILE__, 'worker'], [0=>['pipe','r'], 1=>['pipe','w'], 2=>STDERR], $pipes);
    rpi_expect(is_resource($worker), 'Could not start independent WordPress worker.');
    try {
        fwrite($pipes[0], wp_json_encode([$route, $payload, $slug, $title, $phase]) . "\n");
        fflush($pipes[0]);
        stream_set_timeout($pipes[1], 30);
        rpi_expect(trim((string) fgets($pipes[1])) === 'persisted', 'Worker did not reach its checkpoint.');
        [$status, $error] = rpi_http($route, $owner, $payload);
        rpi_expect($status === 409 && str_contains($error['message'], 'Another importer request is active'), 'Concurrent writer failed to observe lock contention.');
    } finally {
        proc_terminate($worker, 9);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($worker);
    }
}

function rpi_test_mixed_recovery(array $owner, bool $rollback, bool $failed = false): void {
    $slug = 'partial-update-' . bin2hex(random_bytes(4));
    $before = ['post_type'=>'lab_campus','post_name'=>$slug,'post_status'=>'publish','post_title'=>'Original '.$slug,'post_content'=>'Existing body'];
    $id = wp_insert_post($before, true);
    rpi_expect(!is_wp_error($id), 'Seed published post');
    update_post_meta($id,'attribute_02','Original attribute');
    update_post_meta($id,'_yoast_wpseo_metadesc','Original SEO');
    update_post_meta($id,'_elementor_data','Protected fixture');
    $identity = get_post($id);
    $record = ['slug'=>$slug,'title'=>'Updated '.$slug,'field'=>'Imported attribute','seo'=>'Imported SEO'];
    $suffix = wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug.'-last','post_title'=>'Original suffix','post_status'=>'draft']);
    $records = $rollback ? [$record] : [$record, ['slug'=>$slug.'-last','title'=>'Changed suffix','field'=>'Unused','seo'=>'Unused']];
    $source = rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($records)), 'Upload mixed update');
    $plan = rpi_review_and_stage($owner,['source'=>$source['token'],'pod'=>'lab_campus',
        'mapping'=>['post_name'=>'slug','post_title'=>'title','attribute_02'=>'field','seo_description'=>'seo'], 'options'=>['mode'=>'update']]);
    $key = ['token'=>$plan['token'],'row'=>2];
    $execute = ['token'=>$plan['token'],'cursor'=>0,'confirm'=>true,'allow_live'=>true];
    if ($rollback) rpi_response(rpi_http('execute',$owner,$execute), 'Seed completed update');
    if ($failed) {
        $worker = proc_open([PHP_BINARY,__FILE__,'worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
        fwrite($pipes[0],wp_json_encode(['execute',$execute,$slug,'','caught'])."\n");
        fclose($pipes[0]);
        $result = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        rpi_expect(proc_close($worker)===0 && trim($result)==='recorded','The failed import did not return its durable error.');
        $history = rpi_response(rpi_http('history',$owner,null,null,['token'=>$key['token']]),'Read native failure');
        rpi_expect($history['status']==='stopped' && !$history['pending'] && $history['cursor']===1 && str_contains($history['results'][0]['message'],'Site save hook failed.'),'Lost original failure.');
    } else {
        rpi_kill_during_save($owner, $rollback ? 'rollback' : 'execute', $rollback ? $key+['confirm'=>true,'allow_live'=>true] : $execute,
            $slug, '', 'mixed');
    }
    $other = wp_insert_user(['user_login'=>'mixed-owner-'.bin2hex(random_bytes(4)), 'user_pass'=>wp_generate_password(),'role'=>'administrator']);
    $other_session = rpi_session($other);
    wp_set_current_user((int)get_user_by('login','labadmin')->ID);
    rpi_expect(rpi_http('partial-review',$other_session,$key)[0]===404,'Another owner read the partial review.');
    $digest = rpi_content_digest();
    $review = rpi_response(rpi_http('partial-review',$owner,$key),'Review mixed native record');
    $states = $rollback ? ['attribute_02'=>'original','post_title'=>'original','seo_description'=>'restore']
        : ['attribute_02'=>'restore','post_title'=>'restore','seo_description'=>'original'];
    rpi_expect($review['fields']===$states && $review['approval'] && $review['live'], 'Wrong physical field classification: '.wp_json_encode($review['fields']));
    $apply = $key+['approval'=>$review['approval'],'expires'=>$review['expires'],'confirm'=>true];
    rpi_expect(rpi_http('partial-restore',$owner,$apply)[0]===403, 'Live update was recoverable without consent.');
    rpi_expect(rpi_http('partial-restore',$owner,array_merge($apply,['approval'=>'stale','allow_live'=>true]))[0]===409, 'Modified signature accepted.');
    rpi_expect($digest===rpi_content_digest(), 'Preview or refused confirmation changed native content.');
    update_post_meta($id,'_yoast_wpseo_metadesc','Editor change');
    $edited = rpi_content_digest();
    $conflict = rpi_response(rpi_http('partial-review',$owner,$key),'Review independent change');
    rpi_expect($conflict['fields']['seo_description']==='conflict' && !$conflict['approval'], 'Conflicting content was eligible.');
    $apply['allow_live'] = true;
    rpi_expect(rpi_http('partial-restore',$owner,$apply)[0]===409 && $edited===rpi_content_digest(),'Overwrote a later editor change.');
    update_post_meta($id,'_yoast_wpseo_metadesc',$rollback ? 'Imported SEO' : 'Original SEO');
    if (!$rollback) {
        rpi_kill_during_save($owner,'partial-restore',$apply,$slug,'','partial-recovery');
        $next = rpi_response(rpi_http('partial-review',$owner,$key),'Review after killing the recovery worker');
        rpi_expect($next['fields']===['attribute_02'=>'original','post_title'=>'restore','seo_description'=>'original'],'Lost the partial restore position.');
        rpi_expect(rpi_http('partial-restore',$owner,$apply)[0]===409,'Original review survived a partial native restore.');
        update_post_meta($id,'_yoast_wpseo_metadesc','Imported SEO');
        $conflict = rpi_response(rpi_http('partial-review',$owner,$key),'Review previously untouched field');
        rpi_expect($conflict['fields']['seo_description']==='conflict' && !$conflict['approval'],'Recovery expanded to an unapproved field.');
        update_post_meta($id,'_yoast_wpseo_metadesc','Original SEO');
        $apply['approval'] = $next['approval'];
        $apply['expires'] = $next['expires'];
    }
    // The final content writes can also survive while the terminal journal save is lost.
    rpi_kill_during_save($owner,'partial-restore',$apply,$slug,'','recovered-before-receipt');
    $last = rpi_response(rpi_http('partial-review',$owner,$key),'Review restored row before receipt');
    rpi_expect(array_unique(array_values($last['fields']))===['original'] && $last['approval'], 'Lost fully restored state.');
    $apply['approval'] = $last['approval'];
    $apply['expires'] = $last['expires'];
    $restored_digest = rpi_content_digest();
    $done = rpi_response(rpi_http('partial-restore',$owner,$apply),'Finish selective recovery');
    rpi_expect($restored_digest === rpi_content_digest(), 'Finalizing the receipt rewrote the native record.');
    rpi_expect($done['cursor']===1 && $done['status']===($rollback ? 'completed' : 'stopped') && !$done['pending'] &&
        $done['results'][0]['status']===($rollback ? 'updated' : ($failed ? 'error' : 'aborted')) && $done['results'][0]['rolled_back'], 'Wrong terminal receipt.');
    if ($failed) rpi_expect(str_contains($done['results'][0]['message'], 'Site save hook failed.') && empty($done['results'][0]['may_review_recovery']), 'Recovery lost the original error or remained actionable.');
    clean_post_cache($id);
    $post = get_post($id);
    foreach (['post_title','post_name','post_status','post_content','guid','post_date','post_date_gmt'] as $field) {
        rpi_expect($post->$field===$identity->$field,'Changed original '.$field);
    }
    rpi_expect(get_post_meta($id,'attribute_02',true)==='Original attribute' && get_post_meta($id,'_yoast_wpseo_metadesc',true)==='Original SEO' &&
        get_post_meta($id,'_elementor_data',true)==='Protected fixture' && get_post_field('post_title',$suffix,'raw')==='Original suffix','Partial recovery read-back failed.');
    $digest = rpi_content_digest();
    $retry = rpi_response(rpi_http('partial-restore',$owner,$apply),'Retry completed recovery');
    rpi_expect($retry['results']===$done['results'] && $digest===rpi_content_digest(),'Recovery replay touched content or duplicated the receipt.');
    $audit = RPI_Receipt_Audit::page($key['token'],0,1);
    rpi_expect($audit['rows'][0]['status']==='matched' && $audit['rows'][0]['basis']==='before','Recovered receipt failed independent audit.');
    rpi_response(rpi_http('forget',$owner,['token'=>$key['token'],'confirm'=>true]), 'Remove test history');
    echo 'PASS native mixed '.($rollback ? 'rollback' : ($failed ? 'caught save error and interrupted recovery' : 'update and interrupted recovery')).", editor conflicts, protected values, receipt and replay\n";
}

function rpi_test_mixed_reference(array $owner, bool $within): void {
    $slug = 'reference-crash-'.bin2hex(random_bytes(4));
    $parents=[];
    foreach (['old','new'] as $which) $parents[]=wp_insert_post(['post_type'=>'lab_course','post_name'=>$slug.'-'.$which,
        'post_title'=>$which.' '.$slug,'post_status'=>'draft'],true);
    $id=wp_insert_post(['post_type'=>'lab_offering','post_name'=>$slug,'post_title'=>$slug,'post_status'=>'draft','post_content'=>'Protected body'],true);
    rpi_expect(!is_wp_error($id) && !is_wp_error($parents[0]) && !is_wp_error($parents[1]),'Could not seed relationship fixture.');
    update_post_meta($id,'_yoast_wpseo_metadesc','Original SEO');
    pods('lab_offering',$id)->save(['parent_course'=>$parents[0]]);
    $source=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv([['slug'=>$slug,'parent'=>(string)$parents[1],'seo'=>'Updated SEO']])),'Upload reference');
    $cfg=['source'=>$source['token'],'pod'=>'lab_offering','mapping'=>['post_name'=>'slug','parent_course'=>'parent','seo_description'=>'seo'],
        'options'=>['mode'=>'update']];
    $extra=add_post_meta($id,'parent_course',$parents[0]);
    $blocked=rpi_response(rpi_http('preflight',$owner,$cfg+['preview_only'=>true]),'Review split original');
    rpi_expect($extra && $blocked['blocked']===1,'Preflight accepted inconsistent starting relationships.');
    delete_metadata_by_mid('post',$extra);
    $plan=rpi_review_and_stage($owner,$cfg);
    $key=['token'=>$plan['token'],'row'=>2];
    rpi_kill_during_save($owner,'execute',['token'=>$plan['token'],'cursor'=>0,'confirm'=>true],$slug,'',$within ? 'within-reference' : 'mixed');
    $review=rpi_response(rpi_http('partial-review',$owner,$key),'Review interrupted relationship');
    if ($within) {
        $digest=rpi_content_digest();
        rpi_expect($review['fields']['parent_course']==='conflict' && !$review['approval'],'An internally split relationship was recoverable.');
        rpi_expect(rpi_http('partial-restore',$owner,$key+['confirm'=>true,'approval'=>'unavailable','expires'=>time()+15])[0]===409
            && $digest===rpi_content_digest(),'Recovery changed an internally split field.');
    } else {
        rpi_expect($review['fields']===['parent_course'=>'restore','seo_description'=>'original'] && $review['approval'],'Coherent updated reference could not be reviewed.');
        $snapshot=RPI_Journal::snapshot($plan['token'],2);
        $legacy=$snapshot;
        unset($legacy['reference_layouts']);
        RPI_Journal::save_snapshot($plan['token'],2,$legacy);
        $old=rpi_response(rpi_http('partial-review',$owner,$key),'Inspect legacy reference checkpoint');
        rpi_expect($old['fields']['parent_course']==='manual' && !$old['approval'],'Legacy snapshot acquired retrospective recovery authority.');
        RPI_Journal::save_snapshot($plan['token'],2,$snapshot);
        $extra=add_post_meta($id,'parent_course',$parents[0]);
        $digest=rpi_content_digest();
        $apply=$key+['confirm'=>true,'approval'=>$review['approval'],'expires'=>$review['expires']];
        rpi_expect(rpi_http('partial-restore',$owner,$apply)[0]===409 && $digest===rpi_content_digest(),'Later storage drift was overwritten.');
        delete_metadata_by_mid('post',$extra);
        $done=rpi_response(rpi_http('partial-restore',$owner,$apply),'Restore complete original relationship');
        rpi_expect($done['results'][0]['status']==='aborted' && $done['results'][0]['rolled_back'],'False success on interrupted imported relationship.');
        $physical=RPI_Reference_Storage::compare($snapshot['reference_layouts']['parent_course'],$id,'parent_course',$parents[0]);
        rpi_expect(!$physical['different'] && count($physical['checked'])===3 && get_post_field('post_content',$id,'raw')==='Protected body','Restoration changed a protected value or lost a relationship representation.');
    }
    rpi_response(rpi_http('forget',$owner,['token'=>$plan['token'],'confirm'=>true]),'Close disposable relationship fixture history');
    echo $within ? "PASS blocked a worker killed inside native relationship storage\n" : "PASS restored coherent relationship and rejected legacy or conflicting storage\n";
}

$owner = rpi_session((int) get_user_by('login', 'labadmin')->ID);
foreach ([false,true] as $within) rpi_test_mixed_reference($owner,$within);
if (($argv[1] ?? '') === 'reference-only') exit;
rpi_test_mixed_recovery($owner, false, true);
if (($argv[1] ?? '') === 'caught-only') exit;
foreach ([false,true] as $restore) rpi_test_mixed_recovery($owner, $restore);
if (($argv[1] ?? '') === 'mixed-only') exit;
foreach (['unmarked', 'collision', 'create', 'partial', 'replaced', 'final', 'update', 'rollback'] as $case) {
    $creating = !in_array($case, ['update','rollback'], true);
    $slug = 'crash-' . $case . '-' . bin2hex(random_bytes(4));
    $before = 'Prior ' . $slug;
    $after = 'Imported ' . $slug;
    if (!$creating) {
        $id = wp_insert_post(['post_type'=>'lab_campus', 'post_name'=>$slug, 'post_title'=>$before, 'post_status'=>'draft',
            'post_content'=>'Protected original'], true);
        rpi_expect(!is_wp_error($id), 'Could not seed interrupted update.');
        update_post_meta($id, '_yoast_wpseo_metadesc', 'Prior SEO');
    }
    $record = ['slug'=>$slug, 'title'=>$after, 'seo'=>'Imported SEO'];
    $mapping = ['post_name'=>'slug', 'post_title'=>'title', 'seo_description'=>'seo'];
    if ($case === 'partial') {
        $record['field'] = 'Expected native Pods value';
        $mapping['attribute_02'] = 'field';
    }
    $source = rpi_response(rpi_http('upload', $owner, null, rpi_fixture_csv([$record])), 'Upload crash fixture');
    $plan = rpi_review_and_stage($owner, ['source'=>$source['token'], 'pod'=>'lab_campus',
        'mapping'=>$mapping,
        'options'=>['mode'=>$creating ? 'create' : 'update']]);
    $token = $plan['token'];
    $execute = ['token'=>$token, 'cursor'=>0, 'confirm'=>true];
    $rollback = ['token'=>$token, 'row'=>2, 'confirm'=>true];
    if ($case === 'rollback') rpi_response(rpi_http('execute', $owner, $execute), 'Seed completed row');
    $undo = $case === 'rollback';
    $payload=$execute;
    if ($undo) {
        $review=rpi_response(rpi_http('rollback-review',$owner,['token'=>$token,'limit'=>1]),'Review restore before killing worker');
        $payload=$rollback+['expires'=>$review['expires'],'approval'=>$review['rows'][0]['approval']];
    }
    rpi_kill_during_save($owner, $undo ? 'rollback' : 'execute', $payload, $slug, $undo ? $before : $after, $case);
    $history = rpi_response(rpi_http('history', $owner, null, null, ['token'=>$token,'row'=>2]), 'Read interrupted journal');
    rpi_expect($history['status'] === 'interrupted' && $history['pending']['row'] === 2 && $history['pending']['operation'] === ($undo ? 'rollback' : 'import'), 'Lost pending intent.');
    $matches = RPI_Engine::matches('lab_campus', $slug);
    rpi_expect(count($matches) === 1, 'Expected one persisted draft.');
    $id = reset($matches);
    clean_post_cache($id);
    rpi_expect(get_post_field('post_title', $id, 'raw') === ($undo ? $before : $after) && get_post_status($id) === 'draft', 'Unexpected core write at checkpoint.');
    $digest = rpi_content_digest();
    if ($undo) {
        rpi_expect(rpi_http('rollback', $owner, $rollback)[0] === 409, 'Replayed incomplete rollback.');
        $verify = $rollback + ['verify_restored'=>true];
        rpi_expect(rpi_http('rollback', $owner, $verify)[0] === 409, 'Certified a partial restore.');
        rpi_expect($digest === rpi_content_digest(), 'Verification changed the partial row.');
        update_post_meta($id, '_yoast_wpseo_metadesc', $history['snapshot']['before']['seo_description']);
        $digest = rpi_content_digest();
        $done = rpi_response(rpi_http('rollback', $owner, $verify), 'Reconcile restored values');
        rpi_expect($done['results'][0]['rolled_back'] && $done['status'] === 'completed', 'Reconciliation lost the verified restore.');
        rpi_response(rpi_http('rollback', $owner, $verify), 'Replay reconciliation');
    } else {
        $progress = rpi_response(rpi_http('execute', $owner, $execute), 'Retry interrupted import');
        rpi_expect($progress['stopped'] && $progress['cursor'] === 0 && !$progress['results'], 'Unexpected receipt for uncertain write.');
        if ($creating) {
            $snapshot = $history['snapshot'];
            rpi_expect(!isset($snapshot['creation']), 'A private creation marker reached the REST response.');
            rpi_expect($snapshot['can_verify_creation'] === !in_array($case,['unmarked','collision'],true), 'Wrong creation checkpoint at '.$case);
            if ($case==='collision') rpi_expect(get_post_meta($id,RPI_Engine::CREATION_META,false)===['site-owned'], 'Changed site-owned creation metadata.');
            if ($case==='replaced') {
                $original = get_post_meta($id,RPI_Engine::CREATION_META,true);
                delete_post_meta($id,RPI_Engine::CREATION_META);
                add_post_meta($id,RPI_Engine::CREATION_META,$original,true);
                $digest = rpi_content_digest();
            }
            if (in_array($case,['unmarked','collision','partial','replaced'],true)) {
                rpi_expect(rpi_http('reconcile',$owner,$rollback)[0]===409, 'Certified an uncertain or partial draft at '.$case);
            } else {
                $confirmed = rpi_response(rpi_http('reconcile',$owner,$rollback),'Verify original native draft');
                $receipt = $confirmed['results'][0];
                rpi_expect($confirmed['status']==='stopped' && $confirmed['cursor']===1 && $receipt['status']==='created'
                    && $receipt['id']===$id && $receipt['reconciled'] && $receipt['can_rollback']===($case==='final'),
                    'Wrong verified creation receipt or Trash eligibility.');
                $replay = rpi_response(rpi_http('reconcile',$owner,$rollback),'Retry creation verification');
                rpi_expect($replay['results']===$confirmed['results'] && $replay['cursor']===1,'A retry duplicated the creation receipt.');
            }
        } else {
            rpi_expect($digest===rpi_content_digest(),'Interrupted import replay changed content.');
            update_post_meta($id,'_yoast_wpseo_metadesc','Independently edited');
            $partial = rpi_content_digest();
            rpi_expect(rpi_http('reconcile',$owner,$rollback)[0]===409 && $partial===rpi_content_digest(),'A mismatched update was certified or overwritten.');
            update_post_meta($id,'_yoast_wpseo_metadesc','Imported SEO');
            $digest = rpi_content_digest();
            $confirmed = rpi_response(rpi_http('reconcile',$owner,$rollback),'Verify native fields');
            rpi_expect($confirmed['status']==='stopped' && $confirmed['cursor']===1 && $confirmed['results'][0]['reconciled'] && $confirmed['results'][0]['can_rollback'],'Verified update lost its receipt or snapshot.');
            $retry = rpi_response(rpi_http('reconcile',$owner,$rollback),'Retry verification');
            rpi_expect($retry['results']===$confirmed['results'],'Verification retry changed the receipt.');
        }
    }
    rpi_expect($digest === rpi_content_digest(), 'A replay or receipt verification changed content.');
    if (!$creating) rpi_expect(get_post_field('post_content', $id, 'raw') === 'Protected original', 'Unmapped body changed.');
    rpi_response(rpi_http('forget', $owner, ['token'=>$token,'confirm'=>true]), 'Remove recovery information');
    rpi_expect(rpi_http('history', $owner, null, null, ['token'=>$token,'row'=>2])[0] === 404, 'Forgotten job is accessible.');
    rpi_expect(get_option(RPI_Journal::key($token) . '_row_2') === false, 'Forgotten snapshot retained.');
    echo "PASS separate-process $case interruption, lock release, replay and journal cleanup\n";
}
echo "PASS eight draft creation, update and rollback crash scenarios completed on independent WordPress connections\n";
