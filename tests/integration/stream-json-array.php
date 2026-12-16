<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/cli-output.php';
$owner_id=wp_insert_user(['user_login'=>'array-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($owner_id);
$slug='array-'.bin2hex(random_bytes(4));
$id=wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug,'post_title'=>'Protected title','post_status'=>'draft','post_content'=>'Original body']);
update_post_meta($id,'description_html','Original field');
$precision='12345678901234567890.0010';
$rows=[];
foreach (range(0,29) as $i) {
    $rows[]=wp_json_encode(['slug'=>$slug.'-'.$i,'include'=>'no','value'=>'ignored','padding'=>str_repeat('x',141000)]);
}
$rows[]='{"value":'.$precision.',"padding":"café } ]","include":"yes","slug":"'.$slug.'"}';
$json="\xef\xbb\xbf \n[\n".implode(", \r\n",$rows)."\n]\n";
unset($rows);
rpi_expect(strlen($json)>RPI_Engine::MAX_BYTES,'Expected a JSON array over the inline limit.');
$before=rpi_content_digest();
$mapping=['post_name'=>'slug','description_html'=>'value'];
$options=['mode'=>'update','rules'=>[['op'=>'equals','column'=>'include','value'=>'yes']]];
$config=['pod'=>'lab_campus','mapping'=>$mapping,'options'=>$options];
$upload=static fn($content)=>rpi_http('upload',$owner,null,$content,[],'export.json');
rpi_expect($upload(rtrim($json)." trailing")[0]===400,'An invalid array tail was accepted.');
$normal=rpi_response($upload($json),'Upload large JSON array');
rpi_expect($normal['format']==='json' && $normal['streamed_source'] && $normal['count']===31 && $normal['sample_truncated'],'Large array was not privately staged.');

$parts=str_split($json,RPI_Transfer::PART_BYTES);
$spec=['name'=>'export.json','delimiter'=>',','bytes'=>strlen($json),'parts'=>array_map(static fn($part)=>hash('sha256',$part),$parts)];
$open=rpi_response(rpi_http('upload-begin',$owner,$spec),'Open resumable JSON array');
$handle=$open['handle'];
foreach ($parts as $index=>$part) {
    if ($index===2) rpi_expect(rpi_response(rpi_http('upload-begin',$owner,$spec),'Reopen partial JSON array')===['handle'=>$handle,'next'=>2],'Reselected JSON did not resume at its acknowledged part.');
    $saved=rpi_response(rpi_http('upload-part',$owner,null,$part,['handle'=>$handle,'part'=>$index]),'Save JSON part');
    rpi_expect($saved['next']===$index+1,'Unexpected part acknowledgement.');
}
$source=rpi_response(rpi_http('upload-finish',$owner,['handle'=>$handle,'attempt'=>bin2hex(random_bytes(16))]),'Seal JSON parts');
rpi_expect($source['format']==='json' && $source['count']===$normal['count'] && $source['sample']===$normal['sample'],'Multipart and resumable JSON decoding differ.');
$review=stream_review($owner,$config+['source'=>$source['token']]);
$other=stream_review($owner,$config+['source'=>$normal['token']]);
$end=array_pop($review)['summary'];$other_end=array_pop($other)['summary'];
rpi_expect($review===$other && $end['counts']===['create'=>0,'update'=>1,'skip'=>30] && !$end['blocked'] &&
    $other_end['counts']===$end['counts'] && end($review)['row']['changes']['description_html']['after']===$precision &&
    rpi_content_digest()===$before,'Reviewed values differ, precision lost or content changed.');

$dir=sys_get_temp_dir().'/rpi-array-'.bin2hex(random_bytes(8));
rpi_expect(mkdir($dir,0700),'Cannot create private fixture directory.');
$file=$dir.'/export.json';$settings=$dir.'/config.json';
try {
    file_put_contents($file,$json);file_put_contents($settings,wp_json_encode($config));
    $cli=new RPI_CLI();
    $cli->review([$file],['config'=>$settings]);
    $cli_review=WP_CLI::$last;
    rpi_expect(WP_CLI::$rows===31 && $cli_review['counts']===$end['counts'] && !$cli_review['blocked'],'WP-CLI reviewed different rows.');
    file_put_contents($file,'x',FILE_APPEND);
    try {
        $cli->queue([$file],['config'=>$settings,'confirm'=>true,'review-hash'=>$cli_review['review_hash']]);
        throw new LogicException('Changed JSON file was admitted.');
    } catch (RuntimeException $error) { rpi_expect(str_contains($error->getMessage(),'JSON array'),'Unexpected changed-source failure.'); }
    file_put_contents($file,$json);
    $cli->queue([$file],['config'=>$settings,'confirm'=>true,'review-hash'=>$cli_review['review_hash']]);
    $token=WP_CLI::$last['token'];unlink($file);
    for ($i=0;$i<31 && RPI_Work::state($token);++$i) RPI_Work::tick();
    $job=RPI_Journal::require_job($token);
    clean_post_cache($id);
    rpi_expect($job['status']==='completed' && $job['cursor']===31 && (int)RPI_Journal::results($job,30,1)[0]['id']===$id &&
        pods('lab_campus',$id)->raw('description_html')===$precision && get_post_field('post_content',$id,'raw')==='Original body',
        'Durable JSON job did not write exact native field value.');
    rpi_response(rpi_http('rollback',$owner,['token'=>$token,'row'=>32,'confirm'=>true]),'Roll back JSON update');
    clean_post_cache($id);
    rpi_expect(get_post_meta($id,'description_html',true)==='Original field' && get_post_field('post_content',$id,'raw')==='Original body','Rollback lost the original record.');
    $tag='JSON export '.$slug;
    $expected=[];
    for ($i=0;$i<5;++$i) {
        $post=wp_insert_post(['post_type'=>'lab_campus','post_title'=>$tag.' '.$i,'post_status'=>'draft'],true);
        rpi_expect(is_int($post) && $post>0,'Cannot seed native export fixture.');
        $text='Literal "café }" '.$i.str_repeat('v',845000);
        update_post_meta($post,'description_html',wp_slash($text));
        $expected[]=[(string)$post,hash('sha256',$text)];
    }
    $count=RPI_Export::write_file($file,['pod'=>'lab_campus','columns'=>[['key'=>'post_id'],['key'=>'description_html']],
        'filter'=>['status'=>'draft','search'=>$tag],'download_format'=>'json','limit'=>1]);
    rpi_expect($count===5 && filesize($file)>RPI_Engine::MAX_BYTES,'Native paged export did not exceed the inline threshold.');
    $again=rpi_response($upload(file_get_contents($file)),'Upload complete native JSON export');
    $session=get_transient(RPI_Journal::key($again['token']));
    $observed=[];
    foreach (RPI_Browser_Source::rows($again['token'],$session['csv']['headers'],$session['dataset']) as $row) {
        $observed[]=[$row['post_id'],hash('sha256',$row['description_html'])];
    }
    rpi_expect($again['streamed_source'] && $observed===$expected,'Exported native IDs or field bytes changed in the importer.');
} finally {
    if (is_file($file)) unlink($file);
    if (is_file($settings)) unlink($settings);
    rmdir($dir);
}
echo 'PASS ',strlen($json),' bytes and ',count($parts)," parts, multipart and resumable JSON parity, native CLI review, changed tail, durable execution after source removal, exact decimal, rollback and reimport of a five-page native export.\n";
