<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

$mode=$argv[1]??'';
$path=$argv[2]??'';
if ($mode==='re-export') {
    wp_set_current_user((int)$argv[3]);
    RPI_Bundle::write($argv[4],$path);
    exit;
}
if ($mode==='verify-gallery') {
    wp_set_current_user((int)get_user_by('login','labadmin')->ID);
    $id=(int)$path;
    $expected=array_map('intval',explode('|',$argv[3]));
    $type=get_post_type($id);
    $native=pods($type,$id)->field(['name'=>'gallery','output'=>'ids','raw'=>true]);
    $state=RPI_Reference_Storage::compare(RPI_Reference_Storage::layout($type,'gallery'),$id,'gallery',$expected);
    rpi_expect(array_map('intval',(array)$native)===$expected && count($state['checked'])===3 && !$state['different'],'Ordered gallery differs in native storage.');
    rpi_expect(get_post_meta($id,'_elementor_data',true)==='[{"synthetic":true}]' &&
        (int)get_post_meta($id,'_thumbnail_id',true)===(int)$argv[4],'Protected metadata changed.');
    exit;
}
if ($mode==='crash') {
    [$owner,$data]=json_decode(fgets(STDIN),true,8,JSON_THROW_ON_ERROR);
    wp_set_current_user($owner);
    add_action('add_attachment',static function () { fwrite(STDOUT,"inserted\n");fflush(STDOUT);fgets(STDIN);exit(3); },1);
    $req=new WP_REST_Request('POST','/');$req->set_header('Content-Type','application/json');$req->set_body(wp_json_encode($data));
    RPI_Bundle::media($req);
    exit(2);
}
rpi_expect(in_array($mode,['source','export','destination'],true) && $path!=='','Choose a generated fixture and a marked WordPress database.');
wp_set_current_user((int)get_user_by('login','labadmin')->ID);
$type='lab_asset_album';
if ($mode==='source') {
    $fields=[];
    foreach (['cover'=>'single','gallery'=>'multi'] as $name=>$shape) $fields[]=['name'=>$name,'label'=>$name,'type'=>'file','file_type'=>'images',
        'file_uploader'=>'attachment','file_format_type'=>$shape,'file_limit'=>3];
    rpi_expect(!pods_api()->load_pod(['name'=>$type],false),'The fixture requires an unused source schema.');
    $id=pods_api()->save_pod(['name'=>$type,'label'=>'Album','type'=>'post_type','storage'=>'meta','public'=>1,'show_ui'=>1,
        'groups'=>[['name'=>'media','label'=>'Media','fields'=>$fields]]]);
    rpi_expect(is_numeric($id) && $id>0,'Could not create native media schema.');
    $p=proc_open([PHP_BINARY,__FILE__,'export',$path],[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
    rpi_expect(proc_close($p)===0 && is_file($path) && filesize($path)>0,'No media package produced.');
    exit;
}
$uid=wp_insert_user(['user_login'=>'asset-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$auth=rpi_session($uid);
function asset_png(int $red): string {
    $chunk=static fn($type,$value)=>pack('N',strlen($value)).$type.$value.pack('N',crc32($type.$value));
    return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',1,1,8,2,0,0,0)).($red===5?$chunk('tEXt',"Comment\0".str_repeat('abc',90000)):'').$chunk('IDAT',gzcompress("\0".chr($red)."\1\2")).$chunk('IEND','');
}
function asset_seed(string $name,string $bytes,int $parent): int {
    $f=wp_upload_bits($name,null,$bytes);
    rpi_expect(!$f['error'],"Cannot write fixture $name.");
    $id=wp_insert_attachment(['post_title'=>$name,'post_excerpt'=>'Image caption','post_content'=>'<p>Image description</p>',
        'post_mime_type'=>'image/png','post_status'=>'inherit'],$f['file'],$parent,true);
    rpi_expect(is_int($id),'Could not register attachment.');
    update_post_meta($id,'_wp_attachment_image_alt','Source alternative');
    return $id;
}
$run=static function($config) use($auth) {
    $plan=rpi_review_and_stage($auth,$config);
    $result=rpi_response(rpi_http('execute',$auth,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Import media references');
    rpi_expect($result['done'] && in_array($result['results'][0]['status'],['created','updated'],true),'Native media import did not finish.');
    return [$plan['token'],$result['results'][0]['id']];
};
if ($mode==='export') {
    $name='assets-'.bin2hex(random_bytes(4));
    $parent=wp_insert_post(['post_title'=>$name.' parent','post_name'=>$name.'-parent','post_status'=>'draft']);
    $files=[];
    foreach ([4,5,6] as $n) $files[]=asset_seed($name.'-'.$n.'.png',asset_png($n),$parent);
    $src=rpi_response(rpi_http('upload',$auth,null,rpi_fixture_csv([['slug'=>$name,'title'=>'Album '.$name,'cover'=>(string)$files[0],'gallery'=>implode('|',$files)]])),'Upload source album');
    [$token]=$run(['source'=>$src['token'],'pod'=>$type,'mapping'=>['post_name'=>'slug','post_title'=>'title','cover'=>'cover','gallery'=>'gallery'],'options'=>['mode'=>'create']]);
    $before=rpi_content_digest();RPI_Bundle::write($token,$path);
    rpi_expect(rpi_content_digest()===$before,'Media export changed source content.');
    $zip=new ZipArchive();$zip->open($path);
    $manifest=json_decode($zip->getFromName('redux-import.json'),true);
    rpi_expect($manifest['version']===2 && count($manifest['media'])===3 && $zip->numFiles===6,'Duplicate or missing media archive member.');
    foreach ($manifest['media'] as $key=>$asset) rpi_expect(hash('sha256',$zip->getFromName('media/'.$key))===$asset['sha256'],'Exported media bytes differ.');
    $zip->close();echo "PASS three local media originals, four field references and native archive digests.\n";exit;
}

$zip=new ZipArchive();$zip->open($path);
$manifest=json_decode($zip->getFromName('redux-import.json'),true);
$assets=array_values($manifest['media']);
$row=json_decode($zip->getFromName('records/'.$type.'.jsonl'),true);
$zip->close();
$parent=wp_insert_post(['post_title'=>'Selected media parent','post_status'=>'draft']);
$existing=asset_seed(wp_basename($assets[0]['path']),asset_png(4),$parent);
update_post_meta($existing,'_wp_attachment_image_alt','Keep destination alternative');
$collision=asset_seed(wp_basename($assets[1]['path']),asset_png(99),$parent);
$before=rpi_content_digest();
$bad=tempnam(sys_get_temp_dir(),'rpi-media-');
try {
    copy($path,$bad);$zip->open($bad);$zip->addFromString('media/'.array_key_first($manifest['media']),asset_png(90));$zip->close();
    rpi_expect(rpi_http('upload',$auth,null,file_get_contents($bad),[],'tampered.pods.zip')[0]===400,'Changed media bytes were accepted.');
} finally { unlink($bad); }
$view=rpi_response(rpi_http('upload',$auth,null,file_get_contents($path),[],'assets.pods.zip'),'Review media archive');
rpi_expect(count($view['media'])===3 && rpi_content_digest()===$before,'Upload wrote to site content or omitted media.');
$base=['package'=>$view['package']];
rpi_response(rpi_http('prepare-package',$auth,$base+['confirm'=>true]),'Install album definition');
$before=rpi_content_digest();
rpi_expect(rpi_http('package-media',$auth,$base+['action'=>'review'])[0]===409,'Missing original parent was silently assigned.');
$review=rpi_response(rpi_http('package-media',$auth,$base+['action'=>'review','parent'=>$parent]),'Review media destinations');
rpi_expect(array_column($review['rows'],'action')===['reuse','create','create'] && rpi_content_digest()===$before,'Unexpected writes or decisions during media review.');
$cmd=$base+['action'=>'apply','review'=>$review['review'],'confirm'=>true];
$other=wp_insert_user(['user_login'=>'peer-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$peer=rpi_session($other);wp_set_current_user($uid);
rpi_expect(rpi_http('package-media',$peer,$cmd+['cursor'=>0])[0]===410,'Media preview crossed owners.');
wp_update_post(['ID'=>$parent,'post_title'=>'Changed after review']);
rpi_expect(rpi_http('package-media',$auth,$cmd+['cursor'=>0])[0]===409,'Media approval survived a changed destination parent.');
wp_update_post(['ID'=>$parent,'post_title'=>'Selected media parent']);
rpi_expect(rpi_http('package-media',$auth,array_merge($cmd,['cursor'=>0,'confirm'=>false]))[0]===403,'Media writes proceeded without approval.');
$res=rpi_response(rpi_http('package-media',$auth,$cmd+['cursor'=>0]),'Reuse verified attachment');
rpi_expect($res['results'][0]['id']===$existing,'Matching original was duplicated.');
// Emulate a lost process after a partial write within the second private chunk.
$keys=array_keys($manifest['media']);
$dir=wp_upload_dir()['basedir'].'/redux-importer-media/'.$keys[1];
rpi_expect(wp_mkdir_p($dir),'Cannot seed private staging.');
$partial=$dir.'/.'.hash_hmac('sha256','media-stage/'.$keys[1],wp_salt('auth')).'.part';
rpi_expect(file_put_contents($partial,substr(asset_png(5),0,146527))===146527,'Could not stage the interrupted prefix.');
$worker=proc_open([PHP_BINARY,__FILE__,'crash',$path],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
try {
    fwrite($pipes[0],wp_json_encode([$uid,$cmd+['cursor'=>1]])."\n");fflush($pipes[0]);stream_set_timeout($pipes[1],45);
    rpi_expect(trim((string)fgets($pipes[1]))==='inserted','The media worker did not reach attachment insertion.');
} finally { proc_terminate($worker,9);foreach($pipes as $pipe)fclose($pipe);proc_close($worker); }
$res=rpi_response(rpi_http('package-media',$auth,$cmd+['cursor'=>1]),'Resume interrupted attachment');
$replay=rpi_response(rpi_http('package-media',$auth,$cmd+['cursor'=>1]),'Replay media acknowledgment');
rpi_expect($res===$replay && $res['cursor']===2,'Media cursor replay changed the result.');
$res=rpi_response(rpi_http('package-media',$auth,$cmd+['cursor'=>2]),'Complete media restoration');
rpi_expect($res['done'] && $res['cursor']===3,'Media preparation incomplete.');
$ids=array_column($res['results'],'id');
clearstatcache(true,$partial);
rpi_expect(!file_exists($partial),'Private staging file remained after recovery.');
rpi_expect(count(array_unique($ids))===3 && !in_array($collision,$ids,true),'A different original was repurposed.');
foreach ($ids as $i=>$id) {
    rpi_expect(hash_file('sha256',get_attached_file($id))===$assets[$i]['sha256'] && (int)get_post_field('post_parent',$id)===$parent,'Changed file bytes or parent.');
    if ($i) rpi_expect(wp_get_attachment_metadata($id)['width']===1 && get_post_meta($id,'_wp_attachment_image_alt',true)==='Source alternative','Missing native image metadata.');
}
rpi_expect(get_post_meta($existing,'_wp_attachment_image_alt',true)==='Keep destination alternative' && file_get_contents(get_attached_file($collision))===asset_png(99),'Existing media changed.');
$again=rpi_response(rpi_http('package-media',$auth,$base+['action'=>'review']),'Review installed assets');
rpi_expect(array_column($again['rows'],'action')===['reuse','reuse','reuse'],'A repeated upload would duplicate media.');
$src=rpi_response(rpi_http('package-source',$auth,$base+['pod'=>$type]),'Open album records');
$schema=rpi_response(rpi_http('schema',$auth,null,null,['source'=>$src['token'],'pod'=>$type]),'Map file fields');
[$job,$album]=$run(['source'=>$src['token'],'pod'=>$type,'mapping'=>$schema['mapping'],'options'=>['mode'=>'create']]);
rpi_expect(get_post_status($album)==='draft' && (int)get_post_meta($album,'cover',true)===$existing,'Album or cover did not round trip.');
$native=pods($type,$album)->field(['name'=>'gallery','output'=>'ids','raw'=>true]);
rpi_expect(array_map('intval',(array)$native)===$ids,'Gallery order did not round trip.');
$hop=tempnam(sys_get_temp_dir(),'rpi-media-hop-');
try {
    $p=proc_open([PHP_BINARY,__FILE__,'re-export',$hop,(string)$uid,$job],
        [0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
    rpi_expect(proc_close($p)===0 && $zip->open($hop)===true,'Fresh destination export failed.');
    $next=json_decode($zip->getFromName('redux-import.json'),true);$zip->close();
    rpi_expect(array_keys($next['media'])===array_keys($manifest['media']),'A second export lost portable asset identities.');
} finally { if (is_file($hop)) unlink($hop); }
update_post_meta($album,'_thumbnail_id',$collision);
update_post_meta($album,'_elementor_data','[{"synthetic":true}]');
$verify=static function (array $expected) use($album,$collision) {
    $p=proc_open([PHP_BINARY,__FILE__,'verify-gallery',(string)$album,implode('|',$expected),(string)$collision],
        [0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
    rpi_expect(proc_close($p)===0,'Fresh gallery verification failed.');
};
$verify($ids);
$src=rpi_response(rpi_http('upload',$auth,null,rpi_fixture_csv([['slug'=>$row['post_name'],'gallery'=>(string)$ids[2]]])),'Upload revised gallery');
[$edit]=$run(['source'=>$src['token'],'pod'=>$type,'mapping'=>['post_name'=>'slug','gallery'=>'gallery'],'options'=>['mode'=>'update']]);
$verify([$ids[2]]);
rpi_response(rpi_http('rollback',$auth,['token'=>$edit,'row'=>2,'confirm'=>true]),'Roll back revised gallery');
$verify($ids);
foreach ($ids as $i=>$id) rpi_expect(hash_file('sha256',get_attached_file($id))===$assets[$i]['sha256'],'File changed during record rollback.');
wp_update_post(['ID'=>$ids[1],'post_name'=>'renamed-'.bin2hex(random_bytes(4))]);
$renamed=rpi_response(rpi_http('package-media',$auth,$base+['action'=>'review']),'Find renamed restored attachment');
rpi_expect($renamed['rows'][1]['id']===$ids[1] && $renamed['rows'][1]['action']==='reuse','Renaming media lost its identity.');
echo "PASS verified reuse, filename collision, confirmed parent, media crash recovery and replay, original bytes, native metadata, second export, all three native gallery stores and rollback with protected metadata.\n";
