<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

$id=wp_insert_user(['user_login'=>'rules-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($id);
$prefix='rules-'.bin2hex(random_bytes(5));
$rows=[
    ['slug'=>$prefix.'-first','title'=>$prefix,'other'=>'East','raw'=>'29/02/2024','code'=>'','fallback'=>'0004','include'=>'yes'],
    ['slug'=>$prefix.'-second','title'=>$prefix.'2','other'=>'','raw'=>'','code'=>'0','fallback'=>'unused','include'=>'yes'],
    ['slug'=>$prefix.'-third','title'=>$prefix.'3','other'=>'West','raw'=>'31/02/2024','code'=>'','fallback'=>'unused','include'=>'no']
];
$source=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload dated records');
$mapping=['post_name'=>'slug','post_title'=>'title','attribute_02'=>'raw','attribute_03'=>'code'];
$rules=[['op'=>'join_column','column'=>'title','value'=>'other','replacement'=>' / '],
    ['op'=>'date_format','column'=>'raw','value'=>'d/m/Y','replacement'=>'Y-m-d'],['op'=>'fill_column','column'=>'code','value'=>'fallback']];
$config=['pod'=>'lab_campus','source'=>$source['token'],'mapping'=>$mapping,'options'=>['mode'=>'create','rules'=>$rules]];
$review=rpi_response(rpi_http('preflight',$owner,$config),'Review date errors');
rpi_expect($review['blocked']===1 && str_contains(implode(' ',$review['rows'][2]['errors']),'Rule 2 on raw') && !$review['rows'][0]['errors'],'Invalid date did not identify its row and rule.');
rpi_expect(rpi_http('preflight',$owner,$config+['review_hash'=>$review['review_hash']])[0]===409,'A blocked date admitted the job.');
array_unshift($config['options']['rules'],['op'=>'equals','column'=>'include','value'=>'yes']);
$saved=rpi_response(rpi_http('presets',$owner,$config+['action'=>'save','name'=>'Date and name rules']),'Save multi-column preset');
$new=rpi_response(rpi_http('upload',$owner,null,"slug,title,raw,code,other,include\nexample,Example,01/01/2024,test,East,yes"),'Replacement missing fallback column');
rpi_expect(rpi_http('presets',$owner,['action'=>'load','id'=>$saved['id'],'pod'=>'lab_campus','source'=>$new['token']])[0]===409,'Missing secondary column accepted.');
$loaded=rpi_response(rpi_http('presets',$owner,['action'=>'load','id'=>$saved['id'],'pod'=>'lab_campus','source'=>$source['token']]),'Load rules');
$config['options']=$loaded['options'];
$plan=rpi_review_and_stage($owner,$config);
rpi_expect($plan['counts']['create']===2 && $plan['counts']['skip']===1 && $plan['rows'][0]['changes']['attribute_02']['after']==='2024-02-29','Date or filter changed during review.');
foreach (['json'=>wp_json_encode($rows),'ndjson'=>implode("\n",array_map('wp_json_encode',$rows))] as $ext=>$bytes) {
    $structured=rpi_response(rpi_http('upload',$owner,null,$bytes,[],'records.'.$ext),'Open structured input');
    $equivalent=rpi_response(rpi_http('preflight',$owner,['source'=>$structured['token']]+$config),'Review equivalent structured input');
    rpi_expect($equivalent['counts']===$plan['counts'] && $equivalent['rows']===$plan['rows'],'Source formats disagreed on rule evaluation.');
}
foreach (array_keys($rows) as $cursor) $done=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>$cursor,'confirm'=>true]),'Execute transformed record');
foreach ([[$prefix.' / East','2024-02-29','0004'],[$prefix.'2','','0']] as $i=>$wanted) {
    $post=$done['results'][$i]['id'];
    $values=[get_post_field('post_title',$post,'raw'),get_post_meta($post,'attribute_02',true),get_post_meta($post,'attribute_03',true)];
    rpi_expect($values===$wanted,'Native date, title, zero or fallback differed from reviewed values.');
}
rpi_expect($done['results'][2]['status']==='skipped' && !RPI_Engine::matches('lab_campus',$prefix.'-third'),'Excluded invalid date was imported.');
echo "PASS strict dates, row errors, derived columns, missing preset input, empty and zero handling, ordered filtering and native read-back\n";
