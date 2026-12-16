<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

function interrupt_validation(array $owner,array $config): array {
    $worker=proc_open([PHP_BINARY,__DIR__.'/review-stream.php','serve'],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    rpi_expect(is_resource($worker),'Could not start a native validation request.');
    try {
        fwrite($pipes[0],wp_json_encode([$owner,$config]));
        fclose($pipes[0]);
        stream_set_timeout($pipes[1],45);
        $prefix=[];
        while (($line=fgets($pipes[1]))!==false) {
            $record=json_decode($line,true,512,JSON_THROW_ON_ERROR);
            rpi_expect($record['kind']==='row','The request failed before the checkpoint.');
            $prefix[]=$record;
            if (($record['checkpoint']['cursor']??null)===50) return $prefix;
        }
        throw new RuntimeException('Native request ended before the second checkpoint.');
    } finally {
        proc_terminate($worker,9);
        fclose($pipes[1]);
        proc_close($worker);
    }
}

$uid=wp_insert_user(['user_login'=>'checkpoint-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($uid);
$peer=rpi_session(wp_insert_user(['user_login'=>'checkpoint-peer-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']));
wp_set_current_user($uid);
$slug='resume-'.bin2hex(random_bytes(4));
$ids=[];
foreach (['first','last'] as $part) {
    $id=wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug.'-'.$part,'post_status'=>'draft','post_title'=>$part,
        'post_content'=>'Protected body'],true);
    rpi_expect(is_int($id) && $id>0,'Could not seed draft.');
    update_post_meta($id,'attribute_02','Original');
    $ids[]=$id;
}
$rows=[];
for ($i=0;$i<1005;$i++) $rows[]=['slug'=>$slug.'-'.$i,'include'=>'no','field'=>'Excluded'];
$rows[0]=['slug'=>$slug.'-first','include'=>'yes','field'=>'Updated first'];
$rows[1004]=['slug'=>$slug.'-last','include'=>'yes','field'=>'Updated last'];
$upload=static fn($rows)=>rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload validation fixture');
$file=$upload($rows);
rpi_expect($file['streamed_source'] && $file['count']===1005,'Expected indexed upload.');
$base=['source'=>$file['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','attribute_02'=>'field'],
    'options'=>['mode'=>'update','rules'=>[['op'=>'equals','column'=>'include','value'=>'yes']]]];
$config=$base+['checkpoints'=>true];
$work=static function (): array {
    global $wpdb;
    $counts=[];
    foreach (['jobs','rows','receipts'] as $name) $counts[]=$wpdb->get_var('SELECT COUNT(*) FROM '.RPI_Work::table($name));
    return $counts;
};
$counts=$work();$digest=rpi_content_digest();
$prefix=interrupt_validation($owner,$config);
$resume=$config+['resume'=>end($prefix)['checkpoint']];
$full=stream_review($owner,$base);
$rest=stream_review($owner,$resume);
$summary=array_pop($rest);
rpi_expect($summary===array_pop($full) && $rest[0]['row']['row']===52 &&
    array_column(array_merge($prefix,$rest),'row')===array_column($full,'row'),'Resumed comparisons or approval differ from an uninterrupted request.');
$rejected=static function (array $auth,array $request) {
    $stream=stream_review($auth,$request);
    rpi_expect(count($stream)===1 && $stream[0]['kind']==='error' && !isset($stream[0]['summary']),'Invalid resume exposed comparisons or an approval.');
};
$invalid=$resume;$invalid['resume']['proof']=str_repeat('0',64);$rejected($owner,$invalid);
$invalid=$resume;$invalid['resume']['cursor']=25;$rejected($owner,$invalid);
$invalid=$resume;$invalid['options']['preserve_blank']=false;$rejected($owner,$invalid);
$rejected($peer,$resume);
$invalid=$resume;$invalid['resume']['cursor']=1200;$rejected($owner,$invalid);
$invalid=$resume;$invalid['resume']['cursor']=-1;
rpi_expect(rpi_http('preflight-stream',$owner,$invalid)[0]===400,'Malformed cursor passed the route boundary.');
rpi_expect(rpi_http('preflight',$owner,$base+['review_hash'=>$resume['resume']['proof']])[0]===409,'A prefix authorized a whole import.');
rpi_expect($counts===$work() && $digest===rpi_content_digest(),'A resumed validation or invalid approval changed work storage or content.');

update_post_meta($ids[0],'attribute_02','Edited before checkpoint');
$rejected($owner,$resume);
update_post_meta($ids[0],'attribute_02','Original');
update_post_meta($ids[1],'attribute_02','Edited after checkpoint');
$changed=stream_review($owner,$resume);
$fresh=array_pop($changed)['summary'];
rpi_expect(end($changed)['row']['changes']['attribute_02']['before']==='Edited after checkpoint' && $fresh['review_hash']!==$summary['summary']['review_hash'],
    'Changed suffix was not presented for review.');
rpi_expect(rpi_http('preflight',$owner,$base+['review_hash'=>$summary['summary']['review_hash']])[0]===409,'Stale uninterrupted approval was accepted.');
$plan=rpi_response(rpi_http('preflight',$owner,$base+['review_hash'=>$fresh['review_hash'],'summary_only'=>true]),'Approve fresh completed review');
rpi_expect($plan['total']===1005 && RPI_Work::item($plan['token'],1004)['changes']['attribute_02']['before']==='Edited after checkpoint',
    'Final approval lost the updated suffix.');
$result=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Execute reviewed first row');
clean_post_cache($ids[0]);
rpi_expect($result['cursor']===1 && $result['results'][0]['id']===$ids[0] && get_post_meta($ids[0],'attribute_02',true)==='Updated first' &&
    get_post_field('post_content',$ids[0],'raw')==='Protected body','Confirmed validation did not execute as reviewed.');

$small=array_slice($rows,0,50);$small[30]=$small[0];
$inline=$config;$inline['source']=$upload($small)['token'];
$all=stream_review($owner,$inline);
$checkpoint=$all[24]['checkpoint'];
$suffix=stream_review($owner,$inline+['resume'=>$checkpoint]);
rpi_expect($suffix[5]['row']['row']===32 && $suffix[5]['row']['errors'] && end($suffix)['summary']['blocked']===1 &&
    end($all)===end($suffix),'Duplicate across the checkpoint escaped validation.');
$final=stream_review($owner,$inline+['resume'=>$all[49]['checkpoint']]);
rpi_expect(count($final)===1 && $final[0]===end($all) && $all[49]['checkpoint']['proof']!==$final[0]['summary']['review_hash'],
    'Losing the final summary could not recover the same result.');
echo "PASS killed native validation after 50 rows, resumed 955, duplicate across boundary, changed prefix and suffix, consent, storage invariants and native write.\n";
