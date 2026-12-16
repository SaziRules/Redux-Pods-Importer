<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

$user = wp_insert_user(['user_login'=>'runexport-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$other = rpi_session((int)get_user_by('login','labadmin')->ID);
$owner = rpi_session($user);
$slug = 'run-export-'.bin2hex(random_bytes(5));
$make = static fn($suffix) => wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug.$suffix,
    'post_title'=>'Before '.$slug.$suffix,'post_status'=>'draft','post_content'=>'Original body'], true);
$a=$make('-a');
$b=$make('-b');
$unrelated=$make('-outside');
rpi_expect(!is_wp_error($a) && !is_wp_error($b) && !is_wp_error($unrelated),'Could not seed export targets.');
$rows=[];
foreach (['-skip','-b','-new','-a'] as $suffix) $rows[]=['slug'=>$slug.$suffix,'title'=>'Imported '.$slug.$suffix,'include'=>$suffix==='-skip'?'no':'yes'];
$source=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload batch');
$plan=rpi_review_and_stage($owner,['source'=>$source['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title'],
    'options'=>['mode'=>'upsert','rules'=>[['column'=>'include','op'=>'not_equals','value'=>'no']]]]);
$key=['token'=>$plan['token']];
$config=['pod'=>'lab_campus','columns'=>[['key'=>'post_id'],['key'=>'post_name']], 'filter'=>['import'=>$key['token']],'limit'=>1];
for ($i=0; $i<count($rows); $i++) {
    $run=rpi_response(rpi_http('execute',$owner,$key+['cursor'=>$i,'confirm'=>true]),'Commit import row');
    if ($i===0) rpi_expect(rpi_http('export',$owner,$config)[0]===409,'A running import was exportable.');
}
$created=$run['results'][2]['id'];
rpi_expect(array_column($run['results'],'status')===['skipped','updated','created','updated'],'Unexpected export seed receipts.');
rpi_expect(rpi_http('export',$other,$config)[0]===404,'Another owner could export this import.');
rpi_expect(rpi_http('export',$owner,['pod'=>'lab_course']+$config)[0]===409,'Export accepted a different destination.');

$digest=rpi_content_digest();
$first=rpi_response(rpi_http('export',$owner,$config+['download_format'=>'json']),'Export first receipt');
rpi_expect(!$first['count'] && $first['chunk']==='[' && $first['cursor'],'A skipped first receipt broke document streaming.');
$cursor=$first['cursor'];
$json=$first['chunk'];
while ($cursor) {
    $page=rpi_response(rpi_http('export',$owner,$config+['cursor'=>$cursor,'download_format'=>'json']),'Export receipt window');
    $json.=$page['chunk'];
    $cursor=$page['cursor'];
}
rpi_expect(array_column(json_decode($json,true,512,JSON_THROW_ON_ERROR),'post_id')===array_map('strval',[$b,$created,$a]),'Lost source order, eligible records or batch isolation.');
rpi_expect(rpi_content_digest()===$digest,'Reading the batch changed stored content.');
$filtered=['filter'=>$config['filter']+['search'=>$slug.'-a']]+$config;
$preset=rpi_response(rpi_http('export-presets',$owner,$filtered+['action'=>'save','name'=>'Selected batch','format'=>'json']),'Save batch preset');
$loaded=rpi_response(rpi_http('export-presets',$owner,['pod'=>'lab_campus','action'=>'load','id'=>$preset['id']]),'Reload batch preset');
rpi_expect($loaded['filter']===$filtered['filter'],'Preset lost batch identity or post filters.');
$dir=sys_get_temp_dir().'/rpi-export-run-'.bin2hex(random_bytes(8));
rpi_expect(mkdir($dir,0700),'Could not allocate private export directory.');
$file=$dir.'/records.json';
try {
    $count=RPI_Export::write_file($file,['pod'=>'lab_campus','download_format'=>'json','limit'=>1]+$loaded);
    rpi_expect($count===1 && json_decode(file_get_contents($file),true)[0]['post_id']===(string)$a,'File export broadened a saved batch filter.');
    rpi_response(rpi_http('rollback',$owner,$key+['row'=>3,'confirm'=>true]),'Restore one imported record');
    rpi_expect(rpi_http('export',$owner,$config+['download_format'=>'json','cursor'=>$first['cursor']])[0]===409,'A changed receipt set accepted the old cursor.');
    $fresh=rpi_response(rpi_http('export',$owner,['limit'=>100]+$config),'Export after restore');
    rpi_expect(array_column($fresh['rows'],0)===[(string)$created,(string)$a] && !$fresh['cursor'],'Export included a restored update or an unrelated record.');
    // Historical releases kept the entire receipt list inside the owner-bound job option.
    $legacy = RPI_Journal::start(bin2hex(random_bytes(20)),['pod'=>'lab_campus','live'=>0,'row_count'=>4]);
    unset($legacy['paged_receipts'], $legacy['receipt_revision']);
    $legacy['status']='stopped';
    $legacy['cursor']=3;
    $legacy['results']=[['row'=>2,'id'=>$b,'slug'=>$slug.'-b','status'=>'error'],['row'=>3,'id'=>$b,'slug'=>$slug.'-b','status'=>'aborted'],
        ['row'=>4,'id'=>$a,'slug'=>$slug.'-a','status'=>'updated']];
    RPI_Journal::save($legacy);
    $old=['filter'=>['import'=>$legacy['token']],'limit'=>100]+$config;
    $page=rpi_response(rpi_http('export',$owner,$old),'Export older stopped run');
    rpi_expect(array_column($page['rows'],0)===[(string)$a] && !$page['cursor'],'Legacy error or aborted receipt entered the export.');
    array_pop($legacy['results']);
    RPI_Journal::save($legacy);
    rpi_expect(rpi_http('export',$owner,$old)[0]===409,'An incomplete legacy window returned a partial export.');
    wp_update_post(['ID'=>$a,'post_name'=>$slug.'-renamed']);
    rpi_expect(rpi_http('export',$owner,['limit'=>100]+$config)[0]===409,'An altered slug silently passed the receipt check.');
    rpi_response(rpi_http('forget',$owner,$key+['confirm'=>true]),'Remove import history');
    rpi_expect(rpi_http('export',$owner,$config)[0]===404,'Deleted history fell back to a site-wide export.');
    rpi_expect(rpi_http('export-presets',$owner,['pod'=>'lab_campus','action'=>'load','id'=>$preset['id']])[0]===404,'Preset silently broadened a deleted batch.');
} finally {
    if (is_file($file)) unlink($file);
    rmdir($dir);
}
echo "PASS native import-run export, source order, skipped and restored receipts, owner, cursor revision, preset, local file and deletion\n";
