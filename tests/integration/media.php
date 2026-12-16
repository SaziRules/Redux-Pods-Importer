<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';
wp_set_current_user((int)get_user_by('login','labadmin')->ID);
$types=['lab_photo'=>'single','lab_gallery'=>'multi'];
if (($argv[1]??'')==='verify') {
    $id=(int)$argv[2];
    $native=pods(get_post_type($id),$id)->field(['name'=>'library_image','output'=>'ids','raw'=>true]);
    rpi_expect(array_map('intval',(array)$native)===array_map('intval',explode('|',$argv[3])) &&
        (int)get_post_meta($id,'_thumbnail_id',true)===(int)$argv[4],'Persisted selection or protected thumbnail differs.');
    require_once WP_PLUGIN_DIR.'/redux-pods-importer/includes/reference-storage.php';
    $layout=RPI_Reference_Storage::layout(get_post_type($id),'library_image');
    $expected=array_map('intval',explode('|',$argv[3]));
    $physical=RPI_Reference_Storage::compare($layout,$id,'library_image',$expected);
    rpi_expect(count($physical['checked'])===3 && !$physical['different'],'Media storage disagreed with the native selection.');
    if (count($expected)>1) {
        $reverse=RPI_Reference_Storage::compare($layout,$id,'library_image',array_reverse($expected));
        rpi_expect($reverse['different']===$physical['checked'],'An enabled media storage representation lost selection order.');
    }
    exit;
}
function verify_media(int $id,array $expected,int $thumbnail): void {
    $process=proc_open([PHP_BINARY,__FILE__,'verify',(string)$id,implode('|',$expected),(string)$thumbnail],
        [0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
    rpi_expect(proc_close($process)===0,'Fresh WordPress media verification failed.');
}
if (($argv[1]??'')!=='exercise') {
    foreach ($types as $type=>$shape) {
        if (pods_api()->load_pod(['name'=>$type],false)) continue;
        $pod=pods_api()->save_pod(['name'=>$type,'label'=>$type,'type'=>'post_type','storage'=>'meta','public'=>1,'show_ui'=>1,
            'groups'=>[['name'=>'media','label'=>'Media','fields'=>[
                ['name'=>'library_image','label'=>'Library image','type'=>'file','file_type'=>'images','file_uploader'=>'attachment','file_format_type'=>$shape,'file_limit'=>3],
                ['name'=>'auto_feature','label'=>'Auto feature','type'=>'file','file_type'=>'images','file_auto_set_featured_image'=>1],
            ]]]]);
        rpi_expect(!is_wp_error($pod) && $pod>0,'Could not register native media field fixture.');
    }
    $process=proc_open([PHP_BINARY,__FILE__,'exercise'],[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
    exit(proc_close($process));
}
$uid=wp_insert_user(['user_login'=>'media-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($uid);
$slug='media-'.bin2hex(random_bytes(4));
$parent=wp_insert_post(['post_type'=>'post','post_title'=>'Media parent','post_status'=>'draft'],true);
$ids=[];
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aRekAAAAASUVORK5CYII=');
for ($n=0;$n<4;$n++) {
    $upload=wp_upload_bits($slug.'-'.$n.'.png',null,$bytes);
    rpi_expect(!$upload['error'],'Could not write generated media file.');
    $ids[]=wp_insert_attachment(['post_title'=>$slug.' '.$n,'post_mime_type'=>'image/png','post_status'=>'inherit'],$upload['file'],$n===3?0:$parent,true);
}
$paths=array_map('get_attached_file',$ids);
$plain=wp_upload_bits($slug.'.txt',null,'Plain text media fixture.');
rpi_expect(!$plain['error'],'Could not write text fixture.');
$text_id=wp_insert_attachment(['post_title'=>'Text media','post_mime_type'=>'text/plain','post_status'=>'inherit'],$plain['file'],$parent,true);
foreach ($types as $type=>$shape) {
    $schema=RPI_Engine::schema($type);
    rpi_expect($schema['library_image']['supported'] && !$schema['auto_feature']['supported'],'Incorrect file-field permissions.');
    $id=wp_insert_post(['post_type'=>$type,'post_name'=>$slug,'post_title'=>'Gallery','post_status'=>'draft'],true);
    update_post_meta($id,'_thumbnail_id',$ids[0]);
    pods($type,$id)->save(['library_image'=>$ids[0]],null,$id,['allow_custom_fields'=>false]);
    $cell=$shape==='single' ? wp_get_attachment_url($ids[1]) : wp_get_attachment_url($ids[1]).'|'.$ids[2];
    $upload=static function ($value) use ($owner,$slug) {return rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv([['slug'=>$slug,'file'=>$value]])),'Upload media references')['token'];};
    $config=['source'=>$upload($cell),'pod'=>$type,'mapping'=>['post_name'=>'slug','library_image'=>'file'],
        'options'=>['mode'=>'update','match_by'=>'post_name','preserve_blank'=>true,'relationship_delimiter'=>'|']];
    $plan=rpi_review_and_stage($owner,$config);
    $receipt=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Save media references');
    rpi_expect($receipt['done'] && $receipt['results'][0]['can_rollback'],'Media write failed verification.');
    verify_media($id,$shape==='single'?[$ids[1]]:[$ids[1],$ids[2]],$ids[0]);
    rpi_response(rpi_http('rollback',$owner,['token'=>$plan['token'],'row'=>2,'confirm'=>true]),'Restore original media selection');
    verify_media($id,[$ids[0]],$ids[0]);
    $config['source']=$upload((string)$ids[3]);
    $bad=rpi_response(rpi_http('preflight',$owner,$config+['preview_only'=>true]),'Review unparented attachment');
    rpi_expect($bad['blocked']===1,'Review allowed an implicit attachment parent change.');
    $config['source']=$upload((string)$text_id);
    $bad=rpi_response(rpi_http('preflight',$owner,$config+['preview_only'=>true]),'Review disallowed media type');
    rpi_expect($bad['blocked']===1,'An image field accepted a text attachment.');
}
foreach ($ids as $n=>$id) {
    clean_post_cache($id);
    rpi_expect((int)get_post_field('post_parent',$id)===($n===3?0:$parent) && hash_file('sha256',$paths[$n])===hash('sha256',$bytes),'Attachment bytes or parent changed.');
}
echo "PASS two native media schemas, URL and ID selection, ordered gallery restore, file bytes, featured image and parent preservation\n";
