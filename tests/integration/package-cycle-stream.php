<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
$path=$argv[1]??'';
rpi_expect(is_file($path),'A generated cycle package is required.');
$auth=rpi_session((int)get_user_by('login','labadmin')->ID);
$left='lab_cycle_left';$right='lab_cycle_right';
$zip=new ZipArchive();
// Verify a self-reference appearing after the inline prefix on a disk-backed source.
$large=tempnam(sys_get_temp_dir(),'rpi-cycle-');
try {
    rpi_expect(copy($path,$large) && $zip->open($large)===true,'Cannot prepare the large package fixture.');
    $manifest=json_decode($zip->getFromName('redux-import.json'),true);
    $manifest['tables']=[$left=>$manifest['tables'][$left]];
    $manifest['tables'][$left]['count']=1002;
    $manifest['tables'][$left]['requires']=[];
    $lines='';
    for ($i=0;$i<1002;$i++) {
        $lines.=wp_json_encode(['post_name'=>"cycle-large-$i",'sibling'=>$i===1001?'slug:cycle-large-0':''])."\n";
    }
    $manifest['tables'][$left]['sha256']=hash('sha256',$lines);
    $zip->deleteName('records/'.$right.'.jsonl');
    $zip->addFromString('records/'.$left.'.jsonl',$lines);
    $zip->addFromString('redux-import.json',wp_json_encode($manifest));
    rpi_expect($zip->close(),'Cannot finish the large package fixture.');
    $digest=rpi_content_digest();
    $view=rpi_response(rpi_http('upload',$auth,null,file_get_contents($large),[],'large.pods.zip'),'Review late package relationship');
    rpi_expect($view['datasets'][0]['deferred']===['sibling'] && rpi_content_digest()===$digest,'The late edge was lost or preview mutated content.');
    rpi_response(rpi_http('prepare-package',$auth,['package'=>$view['package'],'confirm'=>true]),'Reuse large package definitions');
    $src=rpi_response(rpi_http('package-source',$auth,['package'=>$view['package'],'pod'=>$left,'phase'=>'relationships']),'Fork stored relationship rows');
    rpi_expect(!empty($src['streamed_source']) && $src['count']===1002 && $src['package_scope']['fields']===['sibling'=>$left],'Large source lost its relationship scope.');
} finally { unlink($large); }
echo "PASS 1,002-row stored package source, late self-reference discovery, native schema reuse and isolated relationship review.\n";
