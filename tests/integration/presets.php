<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rest-client.php';
require __DIR__ . '/fixture.php';

$other_id = wp_insert_user(['user_login'=>'preset-'.bin2hex(random_bytes(6)), 'user_pass'=>wp_generate_password(), 'role'=>'administrator']);
rpi_expect(!is_wp_error($other_id), 'Cannot create second preset owner.');
$other = rpi_session($other_id);
$owner = rpi_session((int)get_user_by('login','labadmin')->ID);
$slug = 'preset-' . bin2hex(random_bytes(4));
$title = 'Native review '.$slug;
$rows = [['slug'=>$slug,'title'=>'  '.$title.'  ','field'=>'old value','include'=>'yes'],
         ['slug'=>$slug.'-excluded','title'=>'Filtered','field'=>'old value','include'=>'no']];
$src = rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload preset source');
$map = ['post_name'=>'slug','post_title'=>'title','attribute_02'=>'field','attribute_03'=>''];
$opts = ['mode'=>'create','match_by'=>'post_name','relationship_delimiter'=>'|','preserve_blank'=>true,'rules'=>[
    ['column'=>'include','op'=>'equals','value'=>'yes'], ['column'=>'title','op'=>'trim'],
    ['column'=>'field','op'=>'replace','value'=>'old','replacement'=>'new'], ['column'=>'field','op'=>'prefix','value'=>'Verified '],
]];
$base = ['pod'=>'lab_campus','source'=>$src['token']];
$save = ['action'=>'save','name'=>'Sample '.$slug,'mapping'=>$map,'options'=>$opts]+$base;
$preset = rpi_response(rpi_http('presets',$owner,$save),'Save preset');
$id = $preset['id'];
rpi_expect(rpi_http('presets',$other,['action'=>'load','id'=>$id]+$base)[0] >= 400, 'Foreign owner loaded preset.');
rpi_expect(rpi_http('presets',$owner,['id'=>$id,'revision'=>0]+$save)[0]===409, 'Stale revision replaced preset.');
$loaded = rpi_response(rpi_http('presets',$owner,['action'=>'load','id'=>$id]+$base),'Load named preset');
rpi_expect($loaded['mapping']===$map && count($loaded['options']['rules'])===4, 'Preset lost exclusions or rules.');
$wrong = rpi_response(rpi_http('upload',$owner,null,"slug,title\nexample,Example"),'Changed headers');
rpi_expect(rpi_http('presets',$owner,['action'=>'load','id'=>$id,'source'=>$wrong['token']]+$base)[0]===409, 'Preset accepted missing source headers.');
$config = $base+['mapping'=>array_filter($loaded['mapping'],static fn($v)=>$v!==''),'options'=>$loaded['options']];
$plan = rpi_review_and_stage($owner,$config);
rpi_expect($plan['counts']['create']===1 && $plan['counts']['skip']===1 && $plan['rows'][0]['changes']['attribute_02']['after']==='Verified new value','Review missed a rule result.');
$token = $plan['token'];
$first = rpi_response(rpi_http('execute',$owner,['token'=>$token,'cursor'=>0,'confirm'=>true]),'Write transformed content');
$done = rpi_response(rpi_http('execute',$owner,['token'=>$token,'cursor'=>1,'confirm'=>true]),'Acknowledge filtered record');
$id_post = $first['results'][0]['id'];
rpi_expect(get_post_field('post_title',$id_post,'raw')===$title && pods('lab_campus',$id_post)->raw('attribute_02')==='Verified new value','Transformed values did not persist.');
rpi_expect($done['results'][1]['status']==='skipped' && str_contains($done['results'][1]['message'],'Excluded by rule') && !RPI_Engine::matches('lab_campus',$slug.'-excluded'), 'Filtered record was written or lost its reason.');
rpi_response(rpi_http('presets',$owner,['action'=>'delete','id'=>$id,'revision'=>1,'confirm'=>true]+$base),'Remove named preset');
rpi_expect(rpi_http('presets',$owner,['action'=>'load','id'=>$id]+$base)[0]===404, 'Deleted preset remained available.');
echo "PASS owner-scoped presets, revision conflict, header checks, exclusions, ordered transforms, filtered receipt and native field read-back\n";
