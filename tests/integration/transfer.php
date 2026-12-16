<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';

if (($argv[1]??'')==='interrupt') {
    $admin=(int)$argv[2];
    wp_set_current_user($admin);
    add_action('add_option',static function ($option) use ($admin) {
        if (!str_starts_with($option,'_transient_rpi_'.$admin.'_')) return;
        fwrite(STDOUT,"lease stored\n");
        fflush(STDOUT);
        fgets(STDIN);
        throw new RuntimeException('Expected termination before publishing the source session.');
    });
    $request=new WP_REST_Request('POST');
    $request->set_header('Content-Type','application/json');
    $request->set_body(wp_json_encode(['handle'=>$argv[3],'attempt'=>$argv[4]]));
    RPI_Transfer::finish($request);
    exit(1);
}

function transfer_manifest(string $name,string $contents): array {
    $chunks=str_split($contents,RPI_Transfer::PART_BYTES);
    return [['name'=>$name,'bytes'=>strlen($contents),'parts'=>array_map(static fn($part)=>hash('sha256',$part),$chunks)],$chunks];
}

global $wpdb;
$prefix='transfer-'.bin2hex(random_bytes(5));
$admin=wp_insert_user(['user_login'=>$prefix,'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$peer=rpi_session(wp_insert_user(['user_login'=>$prefix.'-peer','user_pass'=>wp_generate_password(),'role'=>'administrator']));
$owner=rpi_session($admin);
$post=wp_insert_post(['post_type'=>'lab_campus','post_title'=>$prefix,'post_name'=>$prefix,'post_status'=>'draft','post_content'=>'Protected body']);
update_post_meta($post,'attribute_02','Original');
$before=rpi_content_digest();
$part_size=RPI_Transfer::PART_BYTES;
$head="post_name,attribute_02,padding\r\n$prefix,Resumed café,\x22";
$contents=$head.str_repeat('x',$part_size-strlen($head)-1)."é\n".str_repeat('y',$part_size)."\x22\r\n";
[$spec,$parts]=transfer_manifest('workflow.csv',$contents);
$begin=static fn()=>rpi_response(rpi_http('upload-begin',$owner,$spec),'Open transfer');
$open=$begin();
$handle=$open['handle'];
rpi_expect($open['next']===0 && count($parts)===3,'Unexpected initial transfer geometry.');
$send=static fn($index,$part,$auth)=>rpi_http('upload-part',$auth,null,$part,['handle'=>$handle,'part'=>$index]);
$finish=['handle'=>$handle,'attempt'=>bin2hex(random_bytes(16))];
rpi_expect($send(1,$parts[1],$owner)[0]===409 && $send(0,strrev($parts[0]),$owner)[0]===409,'An out-of-order or changed part was accepted.');
rpi_expect($send(0,$parts[0],$peer)[0]===410 && $send(0,$parts[0],['nonce'=>'invalid']+$owner)[0]===403,'An unowned or unauthenticated request stored bytes.');
rpi_expect(rpi_response($send(0,$parts[0],$owner),'Persist first part')['next']===1,'First part was lost.');
rpi_expect($begin()===['handle'=>$handle,'next'=>1] && rpi_response($send(0,$parts[0],$owner),'Replay lost response')['next']===1,'Reopening or replaying duplicated a part.');
[$changed]=transfer_manifest('workflow.csv',substr_replace($contents,'Z',200,1));
$new=rpi_response(rpi_http('upload-begin',$owner,$changed),'Changed file with the same name and size');
rpi_expect($new['handle']!==$handle && $new['next']===0 && rpi_http('upload-finish',$owner,$finish)[0]===409,'Different or incomplete files shared a completed source.');
for ($i=1;$i<count($parts);$i++) rpi_expect(rpi_response($send($i,$parts[$i],$owner),'Resume missing part')['next']===$i+1,'Resume did not acknowledge the new part.');
$worker=proc_open([PHP_BINARY,__FILE__,'interrupt',(string)$admin,$handle,$finish['attempt']],
    [0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
try {
    stream_set_timeout($pipes[1],45);
    rpi_expect(trim((string)fgets($pipes[1]))==='lease stored','Worker failed to reach durable lease checkpoint.');
} finally {
    proc_terminate($worker,9);
    foreach ($pipes as $pipe) fclose($pipe);
    proc_close($worker);
}
$source=rpi_response(rpi_http('upload-finish',$owner,$finish),'Verify complete CSV');
rpi_expect($source['sample_truncated'] && $source['sample'][0]['attribute_02']==='Resumed café' && $source['count']===1,'CSV lost the split quoted UTF-8 field.');
rpi_expect(rpi_response(rpi_http('upload-finish',$owner,$finish),'Replay final response')===$source,'Lost completion response forked or lost the original lease.');
$fork=rpi_response(rpi_http('upload-finish',$owner,['attempt'=>bin2hex(random_bytes(16))]+$finish),'Independent editor');
rpi_expect($fork['token']!==$source['token'] && $fork['sample']===$source['sample'],'The editor reused another lease.');
rpi_response(rpi_http('discard',$owner,['token'=>$fork['token']]),'Close separate editor');
$session=get_transient(RPI_Journal::key($source['token']));
$dataset=$session['dataset'];
$decoded=iterator_to_array(RPI_Browser_Source::rows($source['token'],$session['csv']['headers'],$dataset),false);
rpi_expect(count($decoded)===1 && $decoded[0]['padding']===str_repeat('x',$part_size-strlen($head)-1)."é\n".str_repeat('y',$part_size),'The durable source altered a character or row boundary.');
$config=['source'=>$source['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'post_name','attribute_02'=>'attribute_02'],'options'=>['mode'=>'update']];
$review=stream_review($owner,$config);
$summary=end($review)['summary'];
rpi_expect($summary['blocked']===0 && $summary['counts']['update']===1 && $before===rpi_content_digest(),'Upload or validation mutated protected content.');
$approve=$config+['review_hash'=>$summary['review_hash']];
$batch=RPI_Work::state($dataset['id'])['row_token'];
$key=['token'=>$batch,'ordinal'=>2];
$rows=$wpdb->prefix.'rpi_work_rows';
rpi_expect($wpdb->update($rows,['payload'=>base64_encode('damaged')],$key)===1,'Could not inject storage failure.');
rpi_expect(rpi_http('preflight',$owner,$approve)[0]===409,'Corrupt retained bytes passed confirmation.');
$wpdb->update($rows,['payload'=>base64_encode($parts[2])],$key);
$plan=rpi_response(rpi_http('preflight',$owner,$approve),'Approve reverified bytes');
rpi_response(rpi_http('queue',$owner,['token'=>$plan['token'],'action'=>'start','confirm'=>true]),'Queue confirmed source');
RPI_Journal::locked(static function () use ($source) { RPI_Work::remove($source['token']); return []; });
for ($i=0;$i<10 && RPI_Work::state($plan['token']);$i++) RPI_Work::tick();
clean_post_cache($post);
rpi_expect(RPI_Journal::require_job($plan['token'])['status']==='completed' && get_post_meta($post,'attribute_02',true)==='Resumed café' &&
    get_post_field('post_content',$post,'raw')==='Protected body' && !RPI_Work::state($dataset['id']),'Confirmed source did not survive removal of its input.');
echo "PASS resume in fresh WordPress processes, immutable bytes, replay, different-file detection, private leases, signed review and independent background update\n";

$line='{"post_name":"json-test","pad":"';
$raw=$line.str_repeat('z',$part_size-strlen($line)-1)."é\"}\r\n".'{"pad":"second","post_name":"json-next"}';
[$json_spec,$chunks]=transfer_manifest('workflow.jsonl',$raw);
$json_open=rpi_response(rpi_http('upload-begin',$owner,$json_spec),'Open JSON Lines transfer');
foreach ($chunks as $i=>$chunk) rpi_response(rpi_http('upload-part',$owner,null,$chunk,['handle'=>$json_open['handle'],'part'=>$i]),'Send JSON Lines part');
$json_preview=rpi_response(rpi_http('upload-finish',$owner,['handle'=>$json_open['handle'],'attempt'=>bin2hex(random_bytes(16))]),'Seal JSON Lines');
rpi_expect($json_preview['count']===2 && $json_preview['headers']===['post_name','pad'] && $json_preview['sample'][1]['pad']==='second','JSON Lines lost a record or changed its initial column order.');
rpi_response(rpi_http('discard',$owner,['token'=>$json_preview['token']]),'Release JSON Lines input');
echo "PASS JSON Lines, split UTF-8, column order and unterminated final line\n";

$invalid=$raw."\n{bad\n";
[$invalid_spec,$chunks]=transfer_manifest('broken.jsonl',$invalid);
$jobs=$wpdb->prefix.'rpi_work_jobs';
$used=static fn()=>(int)$wpdb->get_var($wpdb->prepare("SELECT SUM(source_bytes) FROM $jobs WHERE owner_id=%d",$admin));
$quota_before=$used();
$invalid_open=rpi_response(rpi_http('upload-begin',$owner,$invalid_spec),'Open malformed input');
foreach ($chunks as $i=>$chunk) rpi_response(rpi_http('upload-part',$owner,null,$chunk,['handle'=>$invalid_open['handle'],'part'=>$i]),'Persist bytes before parsing');
$rejected=rpi_http('upload-finish',$owner,['handle'=>$invalid_open['handle'],'attempt'=>bin2hex(random_bytes(16))]);
rpi_expect($rejected[0]===400 && $used()===$quota_before,'Malformed final line retained its upload allocation.');
echo "PASS killed finalizer between durable lease and session publication, one replayed source, malformed input released its quota\n";
