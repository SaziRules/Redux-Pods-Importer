<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

$mode=$argv[1]??'';
$path=$argv[2]??'';
rpi_expect(in_array($mode,['source','export','destination','verify'],true) && $path!=='','Choose a disposable source or destination and a package path.');
$user=(int)get_user_by('login','labadmin')->ID;
$auth=rpi_session($user);
$left='lab_cycle_left';
$right='lab_cycle_right';
if ($mode==='verify') {
    $expected=json_decode(file_get_contents('php://stdin'),true,8,JSON_THROW_ON_ERROR);
    foreach ($expected as [$id,$key,$targets]) {
        $value=pods(get_post_type($id),$id)->field(['name'=>$key,'output'=>'ids','raw'=>true]);
        rpi_expect(array_values(array_filter(array_map('intval',(array)$value)))===$targets,"Incorrect native relationship $key.");
        require_once WP_PLUGIN_DIR.'/redux-pods-importer/includes/reference-storage.php';
        $layout=RPI_Reference_Storage::layout(get_post_type($id),$key);
        $storage=RPI_Reference_Storage::compare($layout,$id,$key,$targets);
        rpi_expect(count($storage['checked'])===3 && !$storage['different'],"Relationship storage differs for $key.");
    }
    exit;
}
if (in_array($mode,['export','destination'],true)) {
    $user=wp_insert_user(['user_login'=>'cycle-'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
    rpi_expect(!is_wp_error($user),'Could not create disposable package owner.');
    $auth=rpi_session($user);
}
$execute=static function (array $config) use ($auth) {
    $view=rpi_response(rpi_http('preflight',$auth,$config+['preview_only'=>true]),'Review cycle records');
    foreach ($view['rows'] as $row) rpi_expect(!$row['errors'],'Blocked fixture row: '.implode(' ',$row['errors']));
    $plan=rpi_response(rpi_http('preflight',$auth,$config+['review_hash'=>$view['review_hash']]),'Approve cycle records');
    $cursor=0;
    do {
        $result=rpi_response(rpi_http('execute',$auth,['token'=>$plan['token'],'cursor'=>$cursor,'confirm'=>true]),'Execute cycle records');
        rpi_expect($result['cursor']>$cursor,'Cycle cursor failed to advance.');
        $cursor=$result['cursor'];
    } while (!$result['done']);
    foreach ($result['results'] as $row) rpi_expect(in_array($row['status'],['created','updated','skipped'],true),'Cycle record failed: '.$row['message']);
    return $plan['token'];
};

if ($mode==='source') {
    $link=static fn($name,$target,$required=false)=>['name'=>$name,'label'=>$name,'type'=>'pick','pick_object'=>'post_type','pick_val'=>$target,
        'pick_format_type'=>'single','pick_format_single'=>'autocomplete','pick_post_status'=>['draft','publish'],'required'=>$required?1:0];
    foreach ([$left=>[$link('sibling','__current__'),$link('other_side',$right)],$right=>[$link('required_left',$left,true)]] as $type=>$fields) {
        rpi_expect(!pods_api()->load_pod(['name'=>$type],false),'Cycle source fixture requires unused Pod names.');
        $id=pods_api()->save_pod(['name'=>$type,'label'=>$type,'type'=>'post_type','storage'=>'meta','public'=>1,'show_ui'=>1,
            'groups'=>[['name'=>'links','label'=>'Links','fields'=>$fields]]]);
        rpi_expect(is_numeric($id) && $id>0,'Could not register the cyclic relationship fixture.');
    }
    $proc=proc_open([PHP_BINARY,__FILE__,'export',$path],[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
    $status=proc_close($proc);
    rpi_expect($status===0 && is_file($path) && filesize($path)>0,'Expected an exported source package.');
    exit;
}
if ($mode==='export') {
    $slug='cycle-'.bin2hex(random_bytes(4));
    foreach ([$left,$left,$right] as $i=>$type) {
        $ids[]=wp_insert_post(['post_type'=>$type,'post_title'=>"$slug $i",'post_name'=>"$slug-$i",'post_status'=>'draft'],true);
    }
    foreach ([[$left,0,['sibling'=>$ids[1],'other_side'=>$ids[2]]],[$left,1,['sibling'=>$ids[0]]],[$right,2,['required_left'=>$ids[0]]]] as [$type,$i,$fields]) {
        $saved=pods($type,$ids[$i])->save($fields,null,$ids[$i],['allow_custom_fields'=>false]);
        rpi_expect($saved===$ids[$i],'Native fixture relationship save failed.');
    }
    $src=rpi_response(rpi_http('upload',$auth,null,rpi_fixture_csv([['slug'=>"$slug-0",'title'=>'Seed '.$slug]])),'Upload cycle source');
    $token=$execute(['source'=>$src['token'],'pod'=>$left,'mapping'=>['post_name'=>'slug','post_title'=>'title'],'options'=>['mode'=>'update']]);
    RPI_Bundle::write($token,$path);
    echo "PASS exported three linked fixture records.\n";
    exit;
}

for ($i=0;$i<4;$i++) wp_insert_post(['post_title'=>'Independent cycle test record '.$i,'post_status'=>'draft']);
$required_cycle=RPI_Bundle_Relationships::plan([$left=>['count'=>2],$right=>['count'=>1]],[
    $left=>['other_side'=>['target'=>$right,'required'=>true]],$right=>['required_left'=>['target'=>$left,'required'=>true]]]);
rpi_expect(!$required_cycle['deferred'] && count(array_filter(array_column($required_cycle['datasets'],'requires_existing')))===2,'Required cyclic fields were deferred.');
$original=rpi_content_digest();
$package=rpi_response(rpi_http('upload',$auth,null,file_get_contents($path),[],'cycle.pods.zip'),'Upload cyclic package');
rpi_expect(rpi_content_digest()===$original,'Package review changed content.');
$sets=$package['datasets'];
rpi_expect(array_column($sets,'pod')===[$left,$right] && $sets[0]['count']===2 && $sets[1]['count']===1 &&
    count($sets[0]['deferred'])===2 && !$sets[1]['deferred'] && !$sets[1]['requires_existing'] && $sets[1]['requires']===[$left],'Incorrect cycle order or field partition.');
rpi_response(rpi_http('prepare-package',$auth,['package'=>$package['package'],'confirm'=>true]),'Create cyclic schemas');

$config=static function($type,$phase) use($auth,$package) {
    $source=rpi_response(rpi_http('package-source',$auth,['package'=>$package['package'],'pod'=>$type,'phase'=>$phase]),'Select cycle phase');
    $schema=rpi_response(rpi_http('schema',$auth,null,null,['pod'=>$type,'source'=>$source['token']]),'Discover cycle fields');
    return ['source'=>$source['token'],'pod'=>$type,'mapping'=>$schema['mapping'],'options'=>['mode'=>$phase==='relationships'?'update':'create']];
};
$links=$config($left,'relationships');
rpi_expect(count($links['mapping'])===3 && isset($links['mapping']['other_side'],$links['mapping']['sibling'],$links['mapping']['post_name']),'Unexpected link mapping.');
$early=rpi_response(rpi_http('preflight',$auth,$links+['preview_only'=>true]),'Review missing endpoints');
rpi_expect($early['blocked']===2,'Missing endpoints were silently skipped.');
$wrong=$links;$wrong['options']['mode']='upsert';
rpi_expect(rpi_http('preflight',$auth,$wrong+['preview_only'=>true])[0]===409,'Relationship-only pass could create posts.');
$wrong=$links;$wrong['mapping']['post_title']='post_title';
rpi_expect(rpi_http('preflight',$auth,$wrong+['preview_only'=>true])[0]===409,'Relationship-only pass allowed unrelated writes.');
$first=$config($left,'records');
rpi_expect(!isset($first['mapping']['sibling']) && !isset($first['mapping']['other_side']),'A circular field entered the record pass.');
$execute($first);
$execute($config($right,'records'));
$zip=new ZipArchive();$zip->open($path);
$rows=array_map(static fn($line)=>json_decode($line,true),explode("\n",trim($zip->getFromName('records/'.$left.'.jsonl'))));
$zip->close();
$a=get_page_by_path($rows[0]['post_name'],OBJECT,$left);
$b=get_page_by_path($rows[1]['post_name'],OBJECT,$left);
$c=get_page_by_path(substr($rows[0]['other_side'],5),OBJECT,$right);
rpi_expect($a && $b && $c && (int)get_post_meta($c->ID,'required_left',true)===$a->ID,'Required relationship was lost in the record pass.');
update_post_meta($a->ID,'_rpi_fixture_unrelated','Retain this value');
$receipt=$execute($links);
$editor=rpi_response(rpi_http('edit-import',$auth,['action'=>'open','token'=>$receipt]),'Open relationship revision');
$revision=$links;
$revision['source']=$editor['source']['token'];
$revision['options']['mode']='upsert';
rpi_expect(rpi_http('edit-import',$auth,$revision+['action'=>'save','token'=>$receipt,'revision'=>$editor['revision']])[0]===409,'Saving a retained relationship revision changed its write scope.');
$verify=static function(array $expected) use($path) {
    $proc=proc_open([PHP_BINARY,__FILE__,'verify',$path],[0=>['pipe','r'],1=>STDOUT,2=>STDERR],$pipes);
    fwrite($pipes[0],wp_json_encode($expected));fclose($pipes[0]);
    rpi_expect(proc_close($proc)===0,'Fresh native storage check failed.');
};
$forward=[$a->ID,'sibling',[$b->ID]];
$cross=[$a->ID,'other_side',[$c->ID]];
$reverse=[$b->ID,'sibling',[$a->ID]];
$required=[$c->ID,'required_left',[$a->ID]];
$verify([$forward,$cross,$reverse,$required]);
rpi_response(rpi_http('rollback',$auth,['token'=>$receipt,'row'=>2,'confirm'=>true]),'Roll back reviewed circular links');
$verify([[$a->ID,'sibling',[]],[$a->ID,'other_side',[]],$reverse,$required]);
rpi_expect(get_post_meta($a->ID,'_rpi_fixture_unrelated',true)==='Retain this value' && get_post_status($a->ID)==='draft','Rollback disturbed the record.');
echo "PASS cyclic cross-Pod and same-Pod fields, required edge ordering, missing endpoints, restricted mapping, native destination IDs and row rollback.\n";
