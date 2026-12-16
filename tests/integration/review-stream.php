<?php
if (PHP_SAPI!=='cli') exit;
if (($argv[1]??'')==='serve') {
    $_SERVER['REQUEST_METHOD']='POST';
    define('REST_REQUEST',true);
}
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

if (($argv[1]??'')==='serve') {
    [$auth,$config]=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $cookie=explode('=',$auth['cookie'],2);
    $_COOKIE[LOGGED_IN_COOKIE]=rawurldecode($cookie[1]);
    wp_set_current_user((int)wp_validate_auth_cookie($_COOKIE[LOGGED_IN_COOKIE],'logged_in'));
    $_SERVER['CONTENT_TYPE']='application/json';
    $_SERVER['HTTP_X_WP_NONCE']=$auth['nonce'];
    $GLOBALS['HTTP_RAW_POST_DATA']=wp_json_encode($config);
    rest_get_server()->serve_request('/redux-importer/v1/preflight-stream');
    exit;
}

function stream_review(array $auth,array $config): array {
    $proc=proc_open([PHP_BINARY,'-d','display_errors=stderr',__FILE__,'serve'],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    fwrite($pipes[0],wp_json_encode([$auth,$config]));
    fclose($pipes[0]);
    $records=[];
    while (($line=fgets($pipes[1]))!==false) $records[]=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    fclose($pipes[1]);
    rpi_expect(proc_close($proc)===0,'WordPress failed to serve the stream.');
    return $records;
}
function work_counts(): array {
    global $wpdb;
    $counts=[];
    foreach (['jobs','rows','receipts'] as $suffix) $counts[]=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.$wpdb->prefix.'rpi_work_'.$suffix);
    return $counts;
}
$uid=wp_insert_user(['user_login'=>'review-stream-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($uid);
$slug='stream-review-'.bin2hex(random_bytes(4));
$id=wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug,'post_status'=>'draft','post_title'=>$slug,'post_content'=>'Protected body']);
update_post_meta($id,'attribute_02','Original');
$rows=[];
for ($i=0;$i<105;$i++) $rows[]=['slug'=>$slug.'-'.$i,'title'=>'Skipped '.$i,'include'=>'no','field'=>'Filtered'];
$rows[]=['slug'=>$slug,'title'=>$slug,'include'=>'yes','field'=>"Updated café\nsecond line"];
$source=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload review stream fixture');
$config=['source'=>$source['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title','attribute_02'=>'field'],
    'options'=>['mode'=>'update','rules'=>[['op'=>'equals','column'=>'include','value'=>'yes']]]];
$before=rpi_content_digest();
$counts=work_counts();
$normal=rpi_response(rpi_http('preflight',$owner,$config+['preview_only'=>true]),'Review through JSON');
$stream=stream_review($owner,$config);
$last=array_pop($stream);
rpi_expect(count($stream)===106 && array_column($stream,'row')===$normal['rows'] && $last['kind']==='summary' &&
    $last['summary']===array_diff_key($normal,['rows'=>true]),'Incomplete streamed comparisons or a different signature.');
rpi_expect($normal['counts']===['create'=>0,'update'=>1,'skip'=>105] && $normal['blocked']===0,'Unexpected native planning result.');
$bad=stream_review(['nonce'=>'invalid']+$owner,$config);
rpi_expect(count($bad)===1 && ($bad[0]['data']['status']??0)===403,'Unauthorized response emitted private rows.');
$error=stream_review($owner,['source'=>str_repeat('f',40)]+$config);
rpi_expect(count($error)===1 && $error[0]['kind']==='error' && !isset($error[0]['review_hash']),'A failed stream emitted an approval.');
rpi_expect($counts===work_counts() && $before===rpi_content_digest(),'A validation request wrote to work storage or content.');
update_post_meta($id,'attribute_02','Editor change');
$admit=$config+['review_hash'=>$normal['review_hash'],'summary_only'=>true];
rpi_expect(rpi_http('preflight',$owner,$admit)[0]===409 && $counts===work_counts(),'Stale final record left an executable or partial plan.');
update_post_meta($id,'attribute_02','Original');
$ok=rpi_response(rpi_http('preflight',$owner,$admit),'Admit streamed approval');
rpi_expect($ok['rows']===[] && $ok['total']===106 && $ok['counts']===$normal['counts'] && $ok['live']===$normal['live'],'Admission returned duplicated field values or lost the row count.');
$expected=$normal['rows'][105]['changes']['attribute_02']['after'];
rpi_expect($expected==='Updated café second line' && RPI_Work::item($ok['token'],105)['changes']['attribute_02']['after']===$expected,'The final immutable row lost its reviewed value.');
rpi_response(rpi_http('queue',$owner,['token'=>$ok['token'],'action'=>'start','confirm'=>true]),'Queue compact admission');
for ($i=0;$i<106 && RPI_Work::state($ok['token']);$i++) RPI_Work::tick();
$job=RPI_Journal::require_job($ok['token']);
clean_post_cache($id);
rpi_expect($job['status']==='completed' && $job['cursor']===106 && get_post_meta($id,'attribute_02',true)===$expected &&
    get_post_field('post_content',$id,'raw')==='Protected body','Compacted admission did not execute exactly as reviewed.');
echo "PASS native REST streaming and JSON review parity, private errors, zero-write preview, stale admission cleanup and 106 confirmed rows\n";
