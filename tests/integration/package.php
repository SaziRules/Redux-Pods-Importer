<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';
$mode=$argv[1]??'same-site';
$file=$argv[2]??tempnam(sys_get_temp_dir(),'rpi-package-');
$slug='portable-'.bin2hex(random_bytes(5));
$user=wp_insert_user(['user_login'=>$slug,'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($user);
function bundle_request(array $owner,array $data): array {
    return rpi_http('prepare-package',$owner,$data);
}

if ($mode!=='destination') {
    $parent=wp_insert_post(['post_type'=>'lab_course','post_name'=>$slug.'-parent','post_title'=>'Parent '.$slug,'post_status'=>'draft']);
    $csv=rpi_fixture_csv([['slug'=>$slug,'title'=>'Child '.$slug,'body'=>'<p>Portée &amp; café</p>','parent'=>(string)$parent]]);
    $source=rpi_response(rpi_http('upload',$owner,null,$csv),'Upload package fixture');
    $config=['source'=>$source['token'],'pod'=>'lab_offering','mapping'=>['post_name'=>'slug','post_title'=>'title','description_html'=>'body','parent_course'=>'parent'],
        'options'=>['mode'=>'create']];
    $plan=rpi_review_and_stage($owner,$config);
    $result=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Create package fixture');
    rpi_expect($result['results'][0]['status']==='created','Missing original created receipt.');
    $before=rpi_content_digest();
    $name=RPI_Schema::read_only(static fn()=>RPI_Bundle::write($plan['token'],$file));
    rpi_expect($name==='lab_offering.pods.zip' && rpi_content_digest()===$before,'Package export changed source content.');
    if ($mode==='source') { echo "PASS exported parent, child, HTML and native definitions.\n"; exit; }
}
$before=rpi_content_digest();
if ($mode==='destination') {
    rpi_expect(!RPI_Engine::discover(),'The destination must begin without any importable Pods.');
    // Ensure source WordPress IDs cannot serve as the destination relationship identity.
    for ($i=0;$i<4;$i++) wp_insert_post(['post_type'=>'post','post_title'=>'Independent destination post '.$i,'post_status'=>'draft']);
    $before=rpi_content_digest();
}
$view=rpi_response(rpi_http('upload',$owner,null,file_get_contents($file),[],'records.pods.zip'),'Upload package');
rpi_expect(rpi_content_digest()===$before && $view['primary']==='lab_offering' &&
    count($view['definitions'])===3 && count($view['datasets'])===2,'Upload did not review the complete package without content changes.');
$types=array_column($view['definitions'],null,'name');
rpi_expect(count($types['lab_offering']['fields'])===45 && count($types['lab_campus']['fields'])===41 &&
    count($types['lab_course']['fields'])===47,'Field definitions were lost in transport.');
// A changed data member must fail before any schema is created.
$altered=tempnam(sys_get_temp_dir(),'rpi-altered-');
try {
    rpi_expect(copy($file,$altered),'Cannot copy the fixture package.');
    $zip=new ZipArchive();
    rpi_expect($zip->open($altered)===true,'Unreadable fixture archive.');
    $zip->addFromString('records/lab_course.jsonl',"{}\n");
    rpi_expect($zip->close(),'Cannot finalize altered fixture.');
    $rejected=rpi_http('upload',$owner,null,file_get_contents($altered),[],'fixture.pods.zip');
    rpi_expect($rejected[0]===400 && rpi_content_digest()===$before,'A changed record member escaped validation.');
    if ($mode==='same-site') {
        copy($file,$altered);
        $zip->open($altered);
        $native=json_decode($zip->getFromName('pods.json'),true);
        $native['pods'][0]['label'].=' revised';
        $bytes=wp_json_encode($native);
        $manifest=json_decode($zip->getFromName('redux-import.json'),true);
        $manifest['definitions_sha256']=hash('sha256',$bytes);
        $zip->addFromString('pods.json',$bytes);
        $zip->addFromString('redux-import.json',wp_json_encode($manifest));
        $zip->close();
        $rejected=rpi_http('upload',$owner,null,file_get_contents($altered),[],'fixture.pods.zip');
        rpi_expect($rejected[0]===409 && rpi_content_digest()===$before,'An incompatible installed definition was accepted.');
    }
} finally { unlink($altered); }
rpi_expect(array_column($view['datasets'],'pod')===['lab_course','lab_offering'],'The child was offered before its parent.');
$peer=rpi_session(wp_insert_user(['user_login'=>$slug.'-peer','user_pass'=>wp_generate_password(),'role'=>'administrator']));
wp_set_current_user($user);
$request=['package'=>$view['package'],'confirm'=>true];
rpi_expect(bundle_request($peer,$request)[0]===410 && bundle_request($owner,['package'=>$view['package']])[0]===403,'Owner or confirmation guard failed.');
$prepared=rpi_response(bundle_request($owner,$request),'Create or reuse package definitions');
$retry=rpi_response(bundle_request($owner,$request),'Recheck package definitions');
rpi_expect($prepared===['ready'=>true] && $retry===$prepared,'Repeated confirmation changed the retained data.');
$select=['package'=>$view['package'],'pod'=>'lab_course'];
rpi_expect(rpi_http('package-source',$peer,$select)[0]===410,'Another owner opened package records.');
$first=rpi_response(rpi_http('package-source',$owner,$select),'Open independent source');
rpi_response(rpi_http('discard',$owner,['token'=>$first['token']]),'Leave package review');
$second=rpi_response(rpi_http('package-source',$owner,$select),'Reopen retained records');
rpi_expect($first['token']!==$second['token'] && $first['sample']===$second['sample'],'Reopening the package lost its records.');
if ($mode==='destination') {
    foreach (['lab_course','lab_offering'] as $type) {
        $src=rpi_response(rpi_http('package-source',$owner,['package'=>$view['package'],'pod'=>$type]),'Open package records');
        $schema=rpi_response(rpi_http('schema',$owner,null,null,['pod'=>$type,'source'=>$src['token']]),'Map recreated Pod');
        $plan=rpi_review_and_stage($owner,['source'=>$src['token'],'pod'=>$type,'mapping'=>$schema['mapping'],'options'=>['mode'=>'create']]);
        $result=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Import records into recreated Pod');
        rpi_expect($result['done'] && $result['results'][0]['status']==='created','A portable record did not reach the destination.');
        $ids[$type]=$result['results'][0]['id'];
    }
    $child=$ids['lab_offering'];
    rpi_expect(get_post_status($child)==='draft' && (int)get_post_meta($child,'parent_course',true)===$ids['lab_course'] &&
        get_post_meta($child,'description_html',true)==='<p>Portée &amp; café</p>','The recreated field markup or relationship did not round trip.');
}
if ($mode==='same-site') unlink($file);
echo "PASS package review, all 133 fields, two record sets, owner isolation, confirmed schema creation or reuse and idempotent retry ($mode).\n";
