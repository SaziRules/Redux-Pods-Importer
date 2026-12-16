<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/cli-output.php';

global $wpdb;
$id = wp_insert_user(['user_login'=>'jsonl-'.bin2hex(random_bytes(5)), 'user_pass'=>wp_generate_password(), 'role'=>'administrator']);
rpi_expect(!is_wp_error($id), 'Could not create a streaming test owner.');
wp_set_current_user($id);
$dir = sys_get_temp_dir().'/rpi-lines-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) throw new RuntimeException('Cannot stage JSON Lines.');
$file=$dir.'/source.ndjson';
$config=$dir.'/config.json';
$slug='lines-'.bin2hex(random_bytes(5));
$precision='12345678901234567890.0010';
$source = fopen($file,'xb');
try {
    file_put_contents($config,wp_json_encode(['pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title','description_html'=>'value'],
        'options'=>['mode'=>'create','rules'=>[['op'=>'equals','column'=>'include','value'=>'yes']]]]));
    fwrite($source,"\xef\xbb\xbf\r\n");
    for ($i=0; $i<1004; ++$i) {
        fwrite($source,wp_json_encode(['slug'=>$slug.$i,'title'=>'Excluded','include'=>'no','value'=>str_repeat('x',4200)])."\n");
    }
    // Reordered object, literal numeric precision, and no trailing newline.
    fwrite($source,'{"value":'.$precision.',"include":"yes","slug":"'.$slug.'","title":"Reviewed '.$slug.'"}');
    fclose($source);
    rpi_expect(filesize($file)>RPI_Engine::MAX_BYTES,'Expected a source larger than the browser limit.');
    $cli=new RPI_CLI();
    $cli->review([$file],['config'=>$config]);
    $review=WP_CLI::$last;
    rpi_expect(WP_CLI::$rows===1005 && $review['counts']===['create'=>1,'update'=>0,'skip'=>1004] && !$review['blocked'], 'Lost JSON Lines rows during review.');
    $approved=['config'=>$config,'confirm'=>true,'review-hash'=>$review['review_hash']];
    $length=filesize($file);
    file_put_contents($file,"\n".'{"different":true}',FILE_APPEND);
    try {
        $cli->queue([$file],$approved);
        throw new LogicException('Late schema drift admitted an unapproved job.');
    } catch (RuntimeException $error) {
        rpi_expect(str_contains($error->getMessage(),'same fields'),'Unexpected changed-source error.');
    }
    $token=substr(hash_hmac('sha256',serialize(['cli',get_current_blog_id(),$id,$approved['review-hash']]),wp_salt('auth')),0,40);
    rpi_expect(!RPI_Work::state($token) && !RPI_Journal::find($token) && !RPI_Engine::matches('lab_campus',$slug), 'Failed admission left an executable import or a draft.');
    $handle=fopen($file,'r+b');
    if (!ftruncate($handle,$length)) throw new RuntimeException('Could not restore the synthetic source.');
    fclose($handle);
    $cli->queue([$file],$approved);
    rpi_expect(WP_CLI::$last['token']===$token,'Reviewed JSON Lines job was unavailable.');
    unlink($file);
    for ($i=0; $i<1005 && RPI_Work::state($token); ++$i) RPI_Work::tick();
    $job=RPI_Journal::require_job($token);
    $receipt=RPI_Journal::results($job,1004,1)[0];
    rpi_expect($job['status']==='completed' && $job['cursor']===1005 && $receipt['status']==='created' &&
        get_post_status($receipt['id'])==='draft' && pods('lab_campus',$receipt['id'])->raw('description_html')===$precision,
        'Final JSON Lines receipt or native precision differed.');
    echo "PASS streamed 1,005 NDJSON records above 4 MiB, late schema drift, source removal, exact decimal storage and native draft readback\n";
} finally {
    if (is_resource($source)) fclose($source);
    if (is_file($file)) unlink($file);
    if (is_file($config)) unlink($config);
    rmdir($dir);
}
