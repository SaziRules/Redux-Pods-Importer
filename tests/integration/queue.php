<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';

if (($argv[1] ?? '') === 'tick') {
    do_action(RPI_Work::TICK);
    exit;
}
function queue_tick(): void {
    $child = proc_open([PHP_BINARY, __FILE__, 'tick'], [0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR], $pipes);
    rpi_expect(is_resource($child) && proc_close($child) === 0, 'Independent cron worker failed.');
}
// A deleted owner used to monopolize every tick. Keep private recovery records and continue other owners.
$deleted = wp_insert_user(['user_login'=>'queue-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
wp_set_current_user($deleted);
RPI_Work::install();
$orphan = bin2hex(random_bytes(20));
RPI_Work::stage($orphan,bin2hex(random_bytes(20)),[['row'=>2]]);
RPI_Work::transition($orphan,'foreground','queued');
wp_delete_user($deleted);
queue_tick();
global $wpdb;
rpi_expect($wpdb->get_var($wpdb->prepare("SELECT state FROM {$wpdb->prefix}rpi_work_jobs WHERE token=%s",$orphan))==='unowned','Deleted owner remained runnable.');
$owner = rpi_session((int)get_user_by('login','labadmin')->ID);
$prefix = 'queued-' . bin2hex(random_bytes(4)) . '-';
$rows = [];
for ($i=1; $i<=22; $i++) $rows[] = ['slug'=>$prefix.$i,'title'=>'Draft '.$prefix.$i,'attribute_02'=>'Field '.$i];
$source = rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)), 'Queue source');
$config = ['source'=>$source['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title','attribute_02'=>'attribute_02'],'options'=>['mode'=>'create']];
$plan = rpi_review_and_stage($owner, $config);
$token = $plan['token'];
$handle = get_transient(RPI_Journal::key($token));
rpi_expect(!isset($handle['plan']) && $handle['row_count'] === 22, 'Foreground token retained the whole row payload.');
$control = ['token'=>$token,'confirm'=>true];
$start = rpi_response(rpi_http('queue',$owner,$control+['action'=>'start']), 'Queue approved plan');
rpi_expect($start['queue_state']==='queued' && $start['cursor']===0, 'Queue consent changed content.');
rpi_response(rpi_http('queue',$owner,$control+['action'=>'start']), 'Replay start');
rpi_response(rpi_http('queue',$owner,$control+['action'=>'pause']), 'Pause before first row');
queue_tick();
$state = rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]), 'Read paused job');
rpi_expect($state['cursor']===0 && $state['queue_state']==='paused', 'A paused job advanced.');
delete_transient(RPI_Journal::key($source['token']));
delete_transient(RPI_Journal::key($token));
rpi_response(rpi_http('queue',$owner,$control+['action'=>'resume']), 'Resume after transient loss');
queue_tick();
$state = rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]), 'Read first batch');
rpi_expect($state['cursor']>0 && $state['cursor']<=20 && $state['status']==='running', 'Worker did not bound its batch.');
for ($i=0; $i<22 && $state['status']==='running'; $i++) {
    queue_tick();
    $state = rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]), 'Reconnect to queued job');
}
rpi_expect($state['status']==='completed' && $state['cursor']===22 && count(array_unique(array_column($state['results'],'id')))===22, 'Lost or duplicated queue receipt.');
$saved=RPI_Journal::require_job($token);
rpi_expect(!isset($saved['results']) && $saved['latest_receipt']['row']===23,'The checkpoint retained an accumulated receipt list.');
// An archive write may complete before the newer job header is visible. Reads overlay its authoritative tail.
RPI_Work::store_receipt($token,$saved['latest_receipt']);
$page=rpi_response(rpi_http('history',$owner,null,null,['token'=>$token,'offset'=>20,'limit'=>2]),'Read tail page');
rpi_expect($page['result_offset']===20 && $page['results']===array_slice($state['results'],20) && !isset($page['latest_receipt']),'Receipt paging lost or duplicated a row.');
foreach ($state['results'] as $i=>$receipt) {
    $id = $receipt['id'];
    rpi_expect($receipt['status']==='created' && $receipt['slug']===$rows[$i]['slug'] && get_post_status($id)==='draft' &&
        pods('lab_campus',$id)->raw('attribute_02')===$rows[$i]['attribute_02'], 'Background field read-back failed.');
}
queue_tick();
rpi_expect(rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]), 'Replay tick')['results'] === $state['results'], 'Completed job replay changed receipts.');
rpi_response(rpi_http('forget',$owner,$control), 'Purge queue history');
rpi_expect(RPI_Work::state($token) === null && !RPI_Work::receipts($token,2,23), 'Queue payload retained after forget.');
echo "PASS background start, replay, pause, source expiry, bounded fresh-process ticks, 22 native draft read-backs and retention\n";
