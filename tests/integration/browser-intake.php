<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';

global $wpdb;
$jobs=$wpdb->prefix.'rpi_work_jobs';
$rows=$wpdb->prefix.'rpi_work_rows';
$uid=wp_insert_user(['user_login'=>'browser-intake-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($uid);
$other=rpi_session(wp_insert_user(['user_login'=>'source-peer-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']));
wp_set_current_user($uid);
$slug='intake-'.bin2hex(random_bytes(4));
$id=wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug,'post_title'=>$slug,'post_status'=>'draft','post_content'=>'Keep the original body']);
update_post_meta($id,'attribute_02','Original');
$before=rpi_content_digest();
$csv="slug,include,field\n";
for ($i=0;$i<1004;$i++) $csv.="$slug-$i,no,unused\n";
$csv.="$slug,yes,Updated café\n";
$src=rpi_response(rpi_http('upload',$owner,null,$csv),'Upload 1005 CSV rows');
rpi_expect($src['streamed_source'] && $src['count']===1005 && count($src['sample'])===2,'Large CSV was not privately staged.');
$conf=['source'=>$src['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','attribute_02'=>'field'],
    'options'=>['mode'=>'update','rules'=>[['op'=>'equals','column'=>'include','value'=>'yes']]]];
$manifest=get_transient(RPI_Journal::key($src['token']))['dataset'];
$dataset=$manifest['id'];
rpi_expect($manifest['blocks']===16,'Incorrect number of source blocks.');
rpi_expect(rpi_http('preflight',$owner,$conf+['preview_only'=>true])[0]===409,'Full-response preview accepted the indexed input.');
$peer=stream_review($other,$conf);
rpi_expect(count($peer)===1 && $peer[0]['kind']==='error','Another admin read private source records.');
$review=stream_review($owner,$conf);
$end=array_pop($review);
rpi_expect(count($review)===1005 && $end['kind']==='summary' && $end['summary']['counts']===['create'=>0,'update'=>1,'skip'=>1004] && !$end['summary']['blocked'],'Streamed review lost or blocked rows.');
$admit=$conf+['review_hash'=>$end['summary']['review_hash']];
$batch=RPI_Work::state($dataset)['row_token'];
$key=['token'=>$batch,'ordinal'=>15];
$old=$wpdb->get_var($wpdb->prepare("SELECT payload FROM $rows WHERE token=%s AND ordinal=15",$batch));
$changed=json_decode($old,true,512,JSON_THROW_ON_ERROR);
$changed[count($changed)-1][2]='Corrupted';
rpi_expect($wpdb->update($rows,['payload'=>wp_json_encode($changed)],$key)===1,'Could not simulate damaged storage.');
$counts=static function () use ($wpdb,$jobs,$rows) {
    return [$wpdb->get_var("SELECT COUNT(*) FROM $jobs"),$wpdb->get_var("SELECT COUNT(*) FROM $rows")];
};
$prior=$counts();
$failed=stream_review($owner,$conf);
rpi_expect(end($failed)['kind']==='error' && rpi_http('preflight',$owner,$admit)[0]===409 && $counts()===$prior,'Damaged final block produced an approval or left partial storage.');
rpi_expect($wpdb->update($rows,['payload'=>$old],$key)===1 && $before===rpi_content_digest(),'Preview changed WordPress content.');
$ok=rpi_response(rpi_http('preflight',$owner,$admit),'Approve retained source');
rpi_expect(!$ok['rows'] && $ok['total']===1005 && RPI_Work::item($ok['token'],1004)['changes']['attribute_02']['after']==='Updated café','Approved plan lost the final record.');
rpi_response(rpi_http('queue',$owner,['token'=>$ok['token'],'action'=>'start','confirm'=>true]),'Queue staged rows');
// Expire the upload while preserving the independently approved background job.
RPI_Journal::locked(static function () use ($src,$dataset) {
    RPI_Work::remove($src['token']);
    rpi_expect(!RPI_Work::state($dataset),'Last lease failed to release its bytes.');
    return [];
});
rpi_expect(RPI_Work::state($ok['token'])['state']==='queued','Closing the source lost confirmed work.');
for ($i=0;$i<1005 && RPI_Work::state($ok['token']);$i++) RPI_Work::tick();
$result=RPI_Journal::require_job($ok['token']);
clean_post_cache($id);
rpi_expect($result['cursor']===1005 && $result['status']==='completed' && get_post_meta($id,'attribute_02',true)==='Updated café' &&
    get_post_field('post_content',$id,'raw')==='Keep the original body','The independent cron run lost its final native update.');
echo "PASS 1005 browser CSV records across 16 blocks, private streamed review, last-block corruption and cleanup, completed background queue with preserved body\n";

$path=tempnam(sys_get_temp_dir(),'rpi-large-lines-');
try {
    $fh=fopen($path,'wb');
    $field=str_repeat('é',425000);
    for ($i=0;$i<5;$i++) fwrite($fh,wp_json_encode(['slug'=>"$slug-$i",'field'=>$field],JSON_UNESCAPED_UNICODE)."\n");
    fclose($fh);
    $size=filesize($path);
    rpi_expect($size>4194304,'The source did not exceed the old byte cap.');
    $allow=static fn()=>RPI_Browser_Source::MAX_BYTES;
    add_filter('upload_size_limit',$allow);
    $big=RPI_REST::read_upload($path,'large.jsonl',',','',1);
    $store=get_transient(RPI_Journal::key($big['token']));
    rpi_expect($big['count']===5 && $big['sample_truncated'] && strlen($big['sample'][0]['field'])<512,'Oversized samples leaked into the source descriptor.');
    $decoded=0;
    foreach (RPI_Browser_Source::rows($big['token'],$big['headers'],$store['dataset']) as $record) {
        rpi_expect($record['field']===$field,'A preview shortened the original field.'); ++$decoded;
    }
    rpi_expect($decoded===5,'Large JSONL lost a row.');
    $fork=bin2hex(random_bytes(20)); $data=$store['dataset']['id'];
    RPI_Journal::locked(static function () use ($fork,$data,$big) {
        RPI_Work::lease_source($fork,$data);
        RPI_Work::remove($big['token']);
        return [];
    });
    rpi_expect(iterator_count(RPI_Browser_Source::rows($fork,$big['headers'],$store['dataset']))===5,'Closing one editing lease removed another.');
    $wpdb->update($jobs,['source_bytes'=>RPI_Browser_Source::OWNER_BYTES],['token'=>$data]);
    try { RPI_REST::read_upload($path,'quota.jsonl',',','',1); throw new LogicException('Quota was ignored.'); }
    catch (RuntimeException $e) { rpi_expect($e->getCode()===409,'Unexpected quota error.'); }
    RPI_Journal::locked(static function () use ($fork) { RPI_Work::remove($fork); return []; });
    rpi_expect(!RPI_Work::state($data),'Final edit lease retained its large source.');
    $prior=$counts();
    file_put_contents($path,"{broken\n",FILE_APPEND);
    clearstatcache(true,$path);
    try { RPI_REST::read_upload($path,'bad.jsonl',',','',1); throw new LogicException('Malformed final record accepted.'); }
    catch (RuntimeException $e) { rpi_expect(str_contains($e->getMessage(),'line 6') && $prior===$counts(),'Invalid JSONL leaked its reservation.'); }
    remove_filter('upload_size_limit',$allow);
    $restrict=static fn()=>1024;
    add_filter('upload_size_limit',$restrict);
    try { RPI_REST::read_upload($path,'capped.jsonl',',','',1); throw new LogicException('Site upload cap ignored.'); }
    catch (RuntimeException $e) { rpi_expect(str_contains($e->getMessage(),'upload limit'),'Unexpected site-cap error.'); }
    remove_filter('upload_size_limit',$restrict);
} finally { unlink($path); }
echo "PASS $size-byte JSON Lines upload, original UTF-8 cells, bounded previews, independent edit leases, quota, malformed input cleanup and WordPress upload cap\n";

$path=tempnam(sys_get_temp_dir(),'rpi-intake-boundary-');
try {
    $fp=fopen($path,'wb');
    fwrite($fp,"id\tname\n");
    for ($i=1;$i<=20000;$i++) fwrite($fp,"$i\tRow $i\n");
    fclose($fp);
    $source=RPI_REST::read_upload($path,'boundary.tsv',',','',1);
    $table=get_transient(RPI_Journal::key($source['token']));
    foreach (RPI_Browser_Source::rows($source['token'],$source['headers'],$table['dataset']) as $record) $last=$record;
    rpi_expect($source['count']===20000 && $last===['id'=>'20000','name'=>'Row 20000'],'The row ceiling truncated a valid TSV.');
    RPI_Journal::locked(static function () use ($source) { RPI_Work::remove($source['token']); return []; });
    $prior=$counts();
    file_put_contents($path,"20001\tOverflow\n",FILE_APPEND);
    clearstatcache(true,$path);
    try { RPI_REST::read_upload($path,'overflow.tsv',',','',1); throw new LogicException('Row cap ignored.'); }
    catch (RuntimeException $e) { rpi_expect(str_contains($e->getMessage(),'20000') && $prior===$counts(),'Unexpected row overflow or leaked source blocks.'); }
    $fp=fopen($path,'wb');
    fwrite($fp,implode(';',range(1,200))."\n");
    $line=implode(';',array_fill(0,200,'x'))."\n";
    for ($i=0;$i<2501;$i++) fwrite($fp,$line);
    fclose($fp);
    clearstatcache(true,$path);
    try { RPI_REST::read_upload($path,'overflow.txt',';','',1); throw new LogicException('Cell cap ignored.'); }
    catch (RuntimeException $e) { rpi_expect(str_contains($e->getMessage(),'500000') && $prior===$counts(),'Unexpected cell overflow or leaked source blocks.'); }
} finally { unlink($path); }
echo "PASS 20,000-row TSV including its final native stored record, row and cell overflow rejected without retained blocks\n";

$former=wp_insert_user(['user_login'=>'expired-source-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
wp_set_current_user($former);
$orphan=rpi_response(rpi_http('upload',rpi_session($former),null,$csv),'Create independently expiring upload');
$orphan_data=get_transient(RPI_Journal::key($orphan['token']))['dataset']['id'];
$orphan_batch=RPI_Work::state($orphan_data)['row_token'];
rpi_expect(wp_delete_user($former),'Unable to remove the disposable source owner.');
wp_set_current_user($uid);
$wpdb->update($jobs,['expires'=>time()-1],['owner_id'=>$former]);
RPI_Work::tick();
rpi_expect((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobs WHERE owner_id=%d",$former))===0 &&
    (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $rows WHERE token=%s",$orphan_batch))===0,'A deleted account retained expired upload blocks.');
echo "PASS expired unapproved data released after its WordPress account was removed\n";
