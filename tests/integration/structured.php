<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';

$owner=rpi_session((int)get_user_by('login','labadmin')->ID);
$slug='structured-'.bin2hex(random_bytes(4));
$row=['slug'=>$slug,'title'=>'Literal "title"','value'=>'00001234567890123456789.00'];
$formats=['json'=>wp_json_encode([$row]),'ndjson'=>wp_json_encode($row)];
if (class_exists('XMLReader')) $formats['xml']='<records><record><slug>'.$slug.'</slug><title>Literal &quot;title&quot;</title><value>'.$row['value'].'</value></record></records>';
foreach ($formats as $ext=>$text) {
    $source=rpi_response(rpi_http('upload',$owner,null,$text,[],'records.'.$ext),'Upload structured source');
    $config=['pod'=>'lab_campus','source'=>$source['token'],'mapping'=>['post_name'=>'slug','post_title'=>'title','attribute_02'=>'value'],
        'options'=>['mode'=>'upsert','match_by'=>'post_name','preserve_blank'=>true,'relationship_delimiter'=>'|']];
    $plan=rpi_review_and_stage($owner,$config);
    $result=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Execute structured source');
    $receipt=$result['results'][0];
    rpi_expect($result['done'] && $receipt['status']===($ext==='json'?'created':'skipped'),'Formats disagreed on identical record.');
    $id=$receipt['id'];
    rpi_expect(pods('lab_campus',$id)->raw('attribute_02')===$row['value'] && get_post_field('post_title',$id,'raw')===$row['title'],'Source changed literal text.');
}
echo "PASS structured input through native preflight, execution and duplicate-free read-back for ".implode(', ',array_keys($formats))."\n";
