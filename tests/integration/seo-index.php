<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
global $wpdb;
wp_set_current_user((int)get_user_by('login','labadmin')->ID);
// Yoast deliberately skips local environments unless an operator enables test indexing.
add_filter('Yoast\\WP\\SEO\\should_index_indexables','__return_true');
$slug='index-'.bin2hex(random_bytes(4));
$id=wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug,'post_title'=>'Indexed service','post_status'=>'publish',
    'meta_input'=>['_yoast_wpseo_metadesc'=>'Prior indexed description']],true);
rpi_expect(!is_wp_error($id),'Could not seed indexable post.');
$description=static function() use($wpdb,$id) {
    return $wpdb->get_var($wpdb->prepare("SELECT description FROM {$wpdb->prefix}yoast_indexable WHERE object_type=%s AND object_id=%d",'post',$id));
};
rpi_expect($description()==='Prior indexed description','Yoast indexer unavailable for published fixture.');
$row=['slug'=>$slug,'seo'=>'Replacement description'];
$item=RPI_Engine::plan('lab_campus',['headers'=>array_keys($row),'rows'=>[$row]],['post_name'=>'slug','seo_description'=>'seo'],
    ['mode'=>'update','match_by'=>'post_name','preserve_blank'=>true,'relationship_delimiter'=>'|'])[0];
rpi_expect(!$item['errors'] && $item['action']==='update','SEO-only update failed review.');
$snapshot=RPI_Recovery::capture('lab_campus',$item);
RPI_Engine::write('lab_campus',$item,true);
rpi_expect($description()===$row['seo'],'Yoast index kept stale metadata after update.');
$snapshot['after']=RPI_Engine::values('lab_campus',$id,$item);
$restore=RPI_Recovery::prepare('lab_campus',$snapshot,true);
RPI_Recovery::restore('lab_campus',$snapshot,$restore);
rpi_expect($description()==='Prior indexed description','Yoast index kept stale metadata after restore.');
echo "PASS Yoast indexable on SEO-only update and rollback without a site-wide rebuild\n";

// Import a published record in an environment where Yoast retains its old search index.
remove_filter('Yoast\\WP\\SEO\\should_index_indexables','__return_true');
add_filter('Yoast\\WP\\SEO\\should_index_indexables','__return_false');
$row['seo']='Stored while indexing is disabled';
$item=RPI_Engine::plan('lab_campus',['headers'=>array_keys($row),'rows'=>[$row]],['post_name'=>'slug','seo_description'=>'seo'],
    ['mode'=>'update','match_by'=>'post_name','preserve_blank'=>true,'relationship_delimiter'=>'|'])[0];
RPI_Engine::write('lab_campus',$item,true);
$review=RPI_SEO_Index::review('lab_campus',$id);
rpi_expect($review['status']==='different' && $review['different']===['SEO description'] && !$review['indexing_enabled'],'Expected one stale SEO field.');
rpi_expect(str_contains(RPI_SEO_Index::receipt('', $id, ['yoast:seo_description'], 'publish'), 'SEO description') &&
    RPI_SEO_Index::receipt('Draft receipt', $id, ['seo_description'], 'draft')==='Draft receipt','Incorrect index notice scope.');
$rpi_refusal=static function(callable $run,string $message) {
    try { $run(); } catch (RuntimeException $error) { return; }
    throw new RuntimeException($message);
};
$rpi_refusal(fn()=>RPI_SEO_Index::refresh('lab_campus',$id,$review['review_hash']),'Refresh overrode the Yoast environment setting.');
$rpi_refusal(fn()=>RPI_SEO_Index::review('lab_course',$id),'Wrong Pod was accepted.');
wp_set_current_user(0);
$rpi_refusal(fn()=>RPI_SEO_Index::review('lab_campus',$id),'Anonymous inspection was accepted.');
wp_set_current_user((int)get_user_by('login','labadmin')->ID);
remove_filter('Yoast\\WP\\SEO\\should_index_indexables','__return_false');
add_filter('Yoast\\WP\\SEO\\should_index_indexables','__return_true');
$rpi_refusal(fn()=>RPI_SEO_Index::refresh('lab_campus',$id,$review['review_hash']),'Stale environment review accepted.');
$review=RPI_SEO_Index::review('lab_campus',$id);
$post_before=get_post($id,ARRAY_A);
$meta_before=get_post_meta($id);
$result=RPI_SEO_Index::refresh('lab_campus',$id,$review['review_hash']);
rpi_expect($result['status']==='current' && $description()===$row['seo'] && get_post($id,ARRAY_A)===$post_before &&
    get_post_meta($id)===$meta_before,'Targeted provider refresh failed to preserve the native post.');
rpi_expect(RPI_SEO_Index::receipt('', $id, ['seo_description'], 'publish')==='', 'Current index produced a warning.');
echo "PASS disabled Yoast indexing, stale field notice, scoped permissions, reviewed targeted refresh and exact post preservation\n";
