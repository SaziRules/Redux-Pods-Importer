<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';

$author=(int)get_user_by('login','labadmin')->ID;
$owner=rpi_session($author);
$prefix='Export '.bin2hex(random_bytes(5));
function make_export_record(string $title,int $author,string $status='draft'): int {
    $id=wp_insert_post(['post_type'=>'lab_campus','post_title'=>$title,'post_status'=>$status,
        'post_date'=>'2024-08-20 12:00:00','post_author'=>$author],true);
    rpi_expect(!is_wp_error($id),'Could not seed an export record.');
    pods('lab_campus',$id)->save('attribute_02','=literal, "unchanged"');
    update_post_meta($id,'_elementor_data','unrelated');
    return $id;
}
$a=make_export_record($prefix.' one',$author);
$b=make_export_record($prefix.' two',$author);
make_export_record($prefix.' published',$author,'publish');
$other=wp_insert_user(['user_login'=>'export-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
make_export_record($prefix.' other',$other);
$config=['pod'=>'lab_campus','columns'=>[['key'=>'attribute_02','label'=>'Example'],['key'=>'post_id'],['key'=>'post_title']],
    'filter'=>['status'=>'draft','search'=>$prefix,'author'=>$author,'after'=>'2024-08-20','before'=>'2024-08-20'],'limit'=>1];
$page=rpi_response(rpi_http('export',$owner,$config),'Read first export page');
rpi_expect($page['headers']===['Example','post_id','post_title'] && $page['rows']===[['=literal, "unchanged"',(string)$a,$prefix.' one']] && is_string($page['cursor']),'First page contents or order differ.');
make_export_record($prefix.' later',$author);
$config['cursor']=$page['cursor'];
$next=rpi_response(rpi_http('export',$owner,$config),'Read bounded next page');
rpi_expect($next['rows']===[['=literal, "unchanged"',(string)$b,$prefix.' two']] && $next['cursor']===null,'Keyset exported a later insert or skipped a record.');
$wrong=$config;
$wrong['filter']['search']='other';
rpi_expect(rpi_http('export',$owner,$wrong)[0]===409 && rpi_http('export',rpi_session($other),$config)[0]===409,'Reused cursor accepted.');
$preset_config = array_intersect_key($config,array_flip(['pod','columns','filter'])) + ['format'=>'tsv'];
$saved=rpi_response(rpi_http('export-presets',$owner,$preset_config+['action'=>'save','name'=>$prefix]),'Save export preset');
$preset=['pod'=>'lab_campus','id'=>$saved['id']];
$r=rpi_response(rpi_http('export-presets',$owner,$preset+['action'=>'load']),'Load export preset');
rpi_expect($r['filter']===$preset_config['filter'] && $r['format']==='tsv' && $r['columns'][0]===['key'=>'attribute_02','label'=>'Example']
    && !isset($r['cursor'],$r['rows']),'Export preset lost its filters or persisted results.');
$loaded=rpi_response(rpi_http('export',$owner,$r+['pod'=>'lab_campus','limit'=>1]),'Export saved selection');
rpi_expect($loaded['headers']===$page['headers'] && $loaded['rows']===$page['rows'],'Saved export produced different values.');
rpi_expect(rpi_http('export-presets',rpi_session($other),$preset+['action'=>'load'])[0]===404,'Export preset was visible across owners.');
rpi_expect(rpi_http('export-presets',$owner,$preset+$preset_config+['action'=>'save','revision'=>0,'name'=>$prefix])[0]===409,'Stale edit replaced a saved export.');
rpi_expect(rpi_http('export-presets',$owner,$preset+['action'=>'delete','revision'=>1])[0]>=400,'Unconfirmed removal succeeded.');
rpi_response(rpi_http('export-presets',$owner,$preset+['action'=>'delete','revision'=>1,'confirm'=>true]),'Remove export preset');
rpi_expect(rpi_http('export-presets',$owner,$preset+['action'=>'load'])[0]===404,'Deleted preset remained accessible.');
$config['cursor'].='x';
rpi_expect(rpi_http('export',$owner,$config)[0]===409,'Altered cursor accepted.');
unset($config['cursor']);
$config['columns']=[['key'=>'_elementor_data']];
rpi_expect(rpi_http('export',$owner,$config)[0]>=400 && get_post_meta($a,'_elementor_data',true)==='unrelated','Protected field exposed or changed.');
echo "PASS ordered native export, author/status/date/title filters, record bounds, owner-bound cursors, revisioned export presets and protected fields\n";
