<?php
// The disposable runner provisions the schemas and owns every process and post used here.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';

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
    } elseif ($route==='rollback') {
        // WordPress persisted the post columns; interrupt before the restored SEO value reaches postmeta.
        add_filter('update_post_metadata',static function ($previous,$id,$key) use ($slug,$pause) {
            if ($key==='_yoast_wpseo_metadesc' && get_post_field('post_name',$id,'raw')===$slug) $pause();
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
    RPI_REST::$route($request);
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

$owner = rpi_session((int) get_user_by('login', 'labadmin')->ID);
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
