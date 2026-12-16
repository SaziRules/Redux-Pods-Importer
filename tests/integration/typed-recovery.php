<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';
$owner=rpi_session((int)get_user_by('login','labadmin')->ID);
$slug='typed-'.bin2hex(random_bytes(4));
function recovery_post(string $type,string $slug): int {
    $id=wp_insert_post(['post_type'=>$type,'post_name'=>$slug,'post_title'=>$slug,'post_status'=>'draft'],true);
    rpi_expect(!is_wp_error($id),'Cannot seed recovery fixture.');
    return $id;
}
$first=recovery_post('lab_course',$slug.'-parent-a');
$second=recovery_post('lab_course',$slug.'-parent-b');
$id=recovery_post('lab_offering',$slug);
pods('lab_offering',$id)->save(['parent_course'=>$first,'attribute_03'=>''],null,$id,['allow_custom_fields'=>false]);
rpi_expect(!metadata_exists('post',$id,'attribute_02') && metadata_exists('post',$id,'attribute_03'),'Fixture must distinguish empty and absent.');
$data=['slug'=>$slug,'value'=>'New text','parent'=>(string)$second,'seo'=>'Transient description'];
$src=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv([$data])),'Upload typed restore fixture');
$config=['source'=>$src['token'],'pod'=>'lab_offering','mapping'=>['post_name'=>'slug','attribute_02'=>'value','attribute_03'=>'value','parent_course'=>'parent','seo_description'=>'seo'],
    'options'=>['mode'=>'update','match_by'=>'post_name','preserve_blank'=>true,'relationship_delimiter'=>'|']];
$plan=rpi_review_and_stage($owner,$config);
$result=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Update typed fields');
rpi_expect($result['results'][0]['can_rollback'],'New mixed-value recovery snapshot unavailable.');
$rollback=['token'=>$plan['token'],'row'=>2,'confirm'=>true];
wp_trash_post($first);
rpi_expect(rpi_http('rollback',$owner,$rollback)[0]>=400,'Unavailable original relationship restored.');
wp_untrash_post($first);
wp_update_post(['ID'=>$first,'post_status'=>'draft']);
rpi_response(rpi_http('rollback',$owner,$rollback),'Restore exact storage');
clean_post_cache($id);
$parent=pods('lab_offering',$id)->field(['name'=>'parent_course','output'=>'ids','raw'=>true]);
rpi_expect(array_map('intval',(array)$parent)===[$first],'Relationship target was not restored.');
rpi_expect(!metadata_exists('post',$id,'attribute_02') && !metadata_exists('post',$id,'_yoast_wpseo_metadesc') &&
    get_post_meta($id,'attribute_03',false)===[''],'Absent and present-empty values collapsed.');
// Replacing absent with present-empty preserves logical text but changes the reviewed storage.
$plan=rpi_review_and_stage($owner,$config);
add_post_meta($id,'attribute_02','',true);
$res=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Recognize storage drift');
rpi_expect($res['stopped'] && $res['results'][0]['status']==='error' && get_post_meta($id,'attribute_03',false)===[''],'Storage drift was overwritten.');
add_post_meta($id,'attribute_02','second');
$review=rpi_response(rpi_http('preflight',$owner,$config+['preview_only'=>true]),'Review ambiguous metadata');
rpi_expect($review['blocked']===1,'Multiple physical values accepted for a single-valued field.');
$fee_id=recovery_post('lab_constraint',$slug.'-numeric');
pods('lab_constraint',$fee_id)->save(['brief'=>'Native currency test','fee'=>'21.50'],null,$fee_id,['allow_custom_fields'=>false]);
$original=get_post_meta($fee_id,'fee',false);
rpi_expect(count($original)===1 && (float)$original[0]===21.5,'Could not seed native currency.');
$amount=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv([['slug'=>$slug.'-numeric','fee'=>'16.75']])),'Upload currency update');
$fee_config=['source'=>$amount['token'],'pod'=>'lab_constraint','mapping'=>['post_name'=>'slug','fee'=>'fee'],'options'=>$config['options']];
$fee_plan=rpi_review_and_stage($owner,$fee_config);
$fee_result=rpi_response(rpi_http('execute',$owner,['token'=>$fee_plan['token'],'cursor'=>0,'confirm'=>true]),'Apply native currency');
rpi_expect($fee_result['results'][0]['can_rollback'],'Stored currency was not reversible.');
rpi_response(rpi_http('rollback',$owner,['token'=>$fee_plan['token'],'row'=>2,'confirm'=>true]),'Restore native currency');
clean_post_cache($fee_id);
rpi_expect(get_post_meta($fee_id,'fee',false)===$original,'Native currency representation changed after restore.');
echo "PASS exact native currency restore\n";
echo "PASS relationship rollback, unavailable parent, present-empty and absent metadata, storage drift and duplicate rejection\n";
