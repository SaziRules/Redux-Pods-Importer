<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

if (($argv[1]??'')==='worker') {
    wp_set_current_user((int)$argv[2]);
    $option=RPI_Journal::key($argv[3]).'_log';
    $pause=static function (array $new) {
        if ($new['cursor']===2 && $new['status']==='running') {
            fwrite(STDOUT,"checkpoint\n");
            fflush(STDOUT);
            fgets(STDIN);
            throw new RuntimeException('Worker should have been terminated.');
        }
    };
    if ($argv[4]==='before') {
        add_filter('pre_update_option_'.$option,static function ($new) use ($pause) { $pause($new); return $new; });
    } else {
        add_action('update_option_'.$option,static function ($old,$new) use ($pause) { $pause($new); },10,2);
    }
    RPI_Work::tick();
    exit;
}
$user=wp_insert_user(['user_login'=>'skip-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($user);
$prefix='skip-crash-'.bin2hex(random_bytes(6));
$rows=[];
foreach (['start','excluded','end'] as $part) $rows[]=['slug'=>$prefix.'-'.$part,'include'=>$part==='excluded'?'no':'yes'];
$src=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload skip checkpoint fixture');
$plan=rpi_review_and_stage($owner,['source'=>$src['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'slug'],
    'options'=>['mode'=>'create','rules'=>[['column'=>'include','op'=>'equals','value'=>'yes']]]]);
$token=$plan['token'];
rpi_response(rpi_http('execute',$owner,['token'=>$token,'confirm'=>true,'cursor'=>0]),'Persist first receipt');
rpi_response(rpi_http('queue',$owner,['token'=>$token,'action'=>'start','confirm'=>true]),'Move remaining rows to background');
foreach (['before'=>1,'after'=>2] as $side=>$expected) {
    $child=proc_open([PHP_BINARY,__FILE__,'worker',(string)$user,$token,$side],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    rpi_expect(is_resource($child),'Cannot start skip worker.');
    try {
        stream_set_timeout($pipes[1],40);
        rpi_expect(trim((string)fgets($pipes[1]))==='checkpoint','Did not reach the skipped-row receipt.');
    } finally {
        proc_terminate($child,9);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($child);
    }
    $history=rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]),'Read durable cursor after kill');
    rpi_expect($history['cursor']===$expected && $history['status']==='running' && !$history['pending'] && $history['queue_state']==='queued',
        'A skipped row left the queued job interrupted or lost its receipt.');
}
RPI_Work::tick();
$end=rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]),'Verify resumed work');
rpi_expect($end['status']==='completed' && array_column($end['results'],'row')===[2,3,4] && array_column($end['results'],'status')===['created','skipped','created'],
    'Subsequent tick missed or duplicated a receipt.');
global $wpdb;
$posts=$wpdb->get_col($wpdb->prepare("SELECT post_name FROM $wpdb->posts WHERE post_type='lab_campus' AND post_name LIKE %s ORDER BY ID",$wpdb->esc_like($prefix).'%'));
rpi_expect($posts===[$rows[0]['slug'],$rows[2]['slug']],'Unexpected WordPress writes through skipped-row interruption.');
echo "PASS worker death before and after skip acknowledgment, restart from durable cursor, exact receipts and native content\n";
