<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';
require_once WP_PLUGIN_DIR.'/redux-pods-importer/includes/receipt-audit.php';

if (($argv[1] ?? '') === 'inspect') {
    wp_set_current_user((int)$argv[2]);
    $mode = $argv[6] ?? '';
    if (in_array($mode,['meta-only','none'],true)) add_filter('pods_podsrel_enabled','__return_false');
    if (in_array($mode,['table-only','none'],true)) add_filter('pods_relationship_meta_storage_enabled','__return_false');
    try {
        $page=RPI_Receipt_Audit::page($argv[3],(int)$argv[4],(int)$argv[5]);
        echo wp_json_encode(['rows'=>$page['rows']],JSON_THROW_ON_ERROR);
    } catch (RuntimeException $error) {
        echo wp_json_encode(['error'=>$error->getMessage()],JSON_THROW_ON_ERROR);
    }
    exit;
}

global $wpdb;
$user=wp_insert_user(['user_login'=>'audit-'.bin2hex(random_bytes(4)), 'user_pass'=>wp_generate_password(), 'role'=>'administrator']);
$auth=rpi_session($user);
$slug='audit-'.bin2hex(random_bytes(6));
$id=wp_insert_post(['post_type'=>'lab_offering','post_status'=>'draft','post_name'=>$slug,'post_title'=>'Original '.$slug],true);
$parent=wp_insert_post(['post_type'=>'lab_course','post_status'=>'draft','post_name'=>$slug.'-parent','post_title'=>'Parent '.$slug],true);
rpi_expect(!is_wp_error($id) && !is_wp_error($parent),'Could not create fixture records.');
$rows=[['slug'=>$slug,'title'=>'Updated '.$slug,'v'=>'Value','parent'=>(string)$parent],
    ['slug'=>$slug.'-new','title'=>'Created '.$slug,'v'=>'Fresh','parent'=>(string)$parent]];
$src=rpi_response(rpi_http('upload',$auth,null,rpi_fixture_csv($rows)),'Upload audit fixture');
$plan=rpi_review_and_stage($auth,['source'=>$src['token'],'pod'=>'lab_offering',
    'mapping'=>['post_name'=>'slug','post_title'=>'title','attribute_02'=>'v','parent_course'=>'parent'],'options'=>['mode'=>'upsert']]);
$token=$plan['token'];$cmd=['token'=>$token,'confirm'=>true];
rpi_response(rpi_http('execute',$auth,$cmd+['cursor'=>0]),'Update fixture');
$run=rpi_response(rpi_http('execute',$auth,$cmd+['cursor'=>1]),'Create fixture');
$new=$run['results'][1]['id'];
$read=static function(int $offset=0,int $limit=10,string $mode='') use ($token) {
    // Each CLI audit runs in a fresh WordPress process after any REST edit or rollback.
    $cmd=[PHP_BINARY,__FILE__,'inspect',(string)get_current_user_id(),$token,(string)$offset,(string)$limit,$mode];
    $process=proc_open($cmd,[1=>['pipe','w'],2=>STDERR],$pipes);
    if (!is_resource($process)) throw new LogicException('Cannot start the read-only audit.');
    $raw=stream_get_contents($pipes[1]);fclose($pipes[1]);
    if (proc_close($process)!==0) throw new LogicException('Audit process failed.');
    $result=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (isset($result['error'])) throw new RuntimeException($result['error']);
    return $result['rows'];
};
$original=rpi_content_digest();
$jkey=RPI_Journal::key($token);
$journal_digest=static function() use($wpdb,$jkey) {
    $q=$wpdb->prepare("SELECT option_name,option_value FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like($jkey.'_').'%');
    return hash('sha256',serialize($wpdb->get_results($q,ARRAY_A)));
};
$journal=$journal_digest();
$checked=$read();
rpi_expect(array_column($checked,'status')===['matched','matched'] && $checked[0]['storage_checked'] &&
    array_column($checked,'post_id')===[$id,$new] && count($read(1,1))===1 && $read(2,1)===[], 'Receipt paging lost or misidentified fields.');
rpi_expect(rpi_content_digest()===$original && $journal_digest()===$journal, 'Audit modified native content or history.');
wp_set_current_user((int)get_user_by('login','labadmin')->ID);
try { $read(); throw new LogicException('Another administrator audited this owner’s history.'); } catch (RuntimeException $expected) {}
wp_set_current_user($user);
$labels=['individual metadata IDs','packed metadata IDs','Pods relationship table IDs'];
rpi_expect($checked[0]['reference_storage']['parent_course']===$labels,'Audit omitted an enabled reference representation.');
rpi_expect($read(0,1,'meta-only')[0]['reference_storage']['parent_course']===array_slice($labels,0,2),'Audit assumed a relationship table in metadata-only mode.');
rpi_expect($read(0,1,'table-only')[0]['reference_storage']['parent_course']===[$labels[2]],'Audit assumed metadata in table-only mode.');
rpi_expect($read(0,1,'none')[0]['status']==='unverified','A virtual-only reference was certified.');
// WordPress metadata can drift independently of the canonical Pods getter.
$extra=add_post_meta($id,'parent_course',$parent);
rpi_expect($extra && in_array($labels[0],$read(0,1)[0]['differences']['parent_course']??[],true),'Duplicate individual metadata escaped detection.');
delete_metadata_by_mid('post',$extra);
update_post_meta($id,'_pods_parent_course',[$new]);
rpi_expect(in_array($labels[1],$read(0,1)[0]['differences']['parent_course']??[],true),'Drift in packed reference storage escaped detection.');
update_post_meta($id,'_pods_parent_course',[(string)$parent]);
rpi_expect($read(0,1)[0]['status']==='matched','A canonical numeric-string ID was reported as a different target.');
update_post_meta($id,'_pods_parent_course',['unexpected_key'=>$parent]);
rpi_expect(in_array($labels[1],$read(0,1)[0]['differences']['parent_course']??[],true),'A malformed packed selection passed as an ID list.');
update_post_meta($id,'_pods_parent_course',[$parent]);
$other_parent=wp_insert_post(['post_type'=>'lab_course','post_status'=>'draft','post_name'=>$slug.'-other','post_title'=>'Other '.$slug],true);
rpi_expect(!is_wp_error($other_parent),'Could not seed alternate parent.');
// A native table-only save simulates a site that changed its storage configuration.
add_filter('pods_relationship_meta_storage_enabled','__return_false');
try {
    $saved=pods('lab_offering',$id)->save(['parent_course'=>$other_parent]);
    rpi_expect((int)$saved===$id,'Could not change native table selection.');
} finally {
    remove_filter('pods_relationship_meta_storage_enabled','__return_false');
}
$disagreement=$read(0,1)[0];
rpi_expect(in_array($labels[2],$disagreement['differences']['parent_course']??[],true),'A mismatched Pods relationship table escaped detection.');
pods('lab_offering',$id)->save(['parent_course'=>$parent]);
rpi_expect($read(0,1)[0]['status']==='matched','Native rewrite failed to restore reference agreement.');
update_post_meta($id,'attribute_02','Editor update');
wp_trash_post($parent);
$changed=$read();
rpi_expect(in_array('field value',$changed[0]['differences']['attribute_02'],true) &&
    in_array('metadata storage',$changed[0]['differences']['attribute_02'],true) &&
    in_array('recorded reference unavailable',$changed[1]['differences']['parent_course'],true), 'Changes to the native field or reference target were omitted.');
wp_untrash_post($parent);
wp_update_post(['ID'=>$parent,'post_status'=>'draft']);
update_post_meta($id,'attribute_02','Value');
rpi_response(rpi_http('rollback',$auth,$cmd+['row'=>2]),'Restore audited update');
rpi_response(rpi_http('rollback',$auth,$cmd+['row'=>3,'trash_draft'=>true]),'Trash audited creation');
$restored=$read();
rpi_expect(array_column($restored,'status')===['matched','matched'] && $restored[0]['basis']==='before' &&
    $restored[1]['basis']==='verified draft in Trash', 'Audit compared a restored row with its former after-image.');
$legacy=RPI_Journal::snapshot($token,2);
unset($legacy['before_storage']);
RPI_Journal::save_snapshot($token,2,$legacy);
$earlier=$read(0,1)[0];
rpi_expect($earlier['status']==='matched' && !$earlier['storage_checked'],'Legacy audit claimed a physical baseline without evidence.');
$legacy['schema_hash']='obsolete';
RPI_Journal::save_snapshot($token,2,$legacy);
rpi_expect($read(0,1)[0]['status']==='schema_changed','A different schema was certified as identical.');
echo "PASS read-only receipt audit, field and reference drift, owner isolation, paging, rollback, Trash and legacy baseline coverage\n";
