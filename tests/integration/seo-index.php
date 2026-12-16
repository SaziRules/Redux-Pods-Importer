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
