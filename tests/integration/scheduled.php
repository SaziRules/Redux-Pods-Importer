<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

if (($argv[1]??'')==='tick') { RPI_Work::tick(); exit; }
function schedule_tick(): void {
    $child=proc_open([PHP_BINARY,__FILE__,'tick'],[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
    rpi_expect(is_resource($child) && proc_close($child)===0,'Could not run scheduled worker.');
}
$owner=rpi_session(wp_insert_user(['user_login'=>'scheduled-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']));
RPI_Work::install();
$slug='scheduled-'.bin2hex(random_bytes(5));
$source=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv([['slug'=>$slug,'title'=>$slug]])),'Upload for scheduling');
$plan=rpi_review_and_stage($owner,['source'=>$source['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title'],'options'=>['mode'=>'create']]);
$control=['token'=>$plan['token'],'confirm'=>true];
rpi_expect(rpi_http('queue',$owner,$control+['action'=>'start','run_at'=>time()-20])[0]>=400,'Accepted a past start time.');
$at=time()+3600;
$job=rpi_response(rpi_http('queue',$owner,$control+['action'=>'start','run_at'=>$at]),'Schedule approved import');
rpi_expect($job['queue_state']==='scheduled' && $job['scheduled_for']===$at,'Schedule was not retained.');
rpi_expect(rpi_http('queue',$owner,$control+['action'=>'start','run_at'=>$at+90])[0]===409,'Changed start time silently accepted.');
delete_transient(RPI_Journal::key($source['token']));
delete_transient(RPI_Journal::key($plan['token']));
schedule_tick();
rpi_expect(!RPI_Engine::matches('lab_campus',$slug),'Scheduled job wrote early.');
rpi_response(rpi_http('queue',$owner,$control+['action'=>'pause']),'Pause scheduled import');
$job=rpi_response(rpi_http('queue',$owner,$control+['action'=>'resume']),'Resume future import');
rpi_expect($job['queue_state']==='scheduled' && !RPI_Engine::matches('lab_campus',$slug),'Resume advanced the scheduled start.');
// Advance this private job into the due window without making the entire native suite wait an hour.
global $wpdb;
rpi_expect($wpdb->update($wpdb->prefix.'rpi_work_jobs',['available_at'=>time()-1],['token'=>$plan['token']])===1,'Could not place fixture in due window.');
schedule_tick(); schedule_tick();
$done=rpi_response(rpi_http('history',$owner,null,null,['token'=>$plan['token']]),'Inspect completed scheduled import');
$ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_type='lab_campus' AND post_name=%s",$slug));
rpi_expect($done['status']==='completed' && $done['cursor']===1 && array_map('intval',$ids)===[$done['results'][0]['id']]
    && get_post_status($ids[0])==='draft','Due job did not finish exactly once.');
echo "PASS due-time eligibility, pause/resume, stale start rejection, source expiry and independent worker replay\n";
