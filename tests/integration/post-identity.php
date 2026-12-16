<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';

global $wpdb;
$owner = rpi_session((int)get_user_by('login', 'labadmin')->ID);
$other = wp_insert_post(['post_type'=>'page', 'post_title'=>'Page with editor settings', 'post_status'=>'publish'], true);
rpi_expect(!is_wp_error($other), 'Could not seed the unrelated page.');
$layout = '[{"settings":{"title":"Fixtures &amp; controls"}}]';
update_post_meta($other, '_elementor_data', wp_slash($layout));
foreach (['publish', 'draft'] as $status) {
    $slug = 'preserve-'.bin2hex(random_bytes(5));
    $id = wp_insert_post(['post_type'=>'lab_offering', 'post_status'=>$status, 'post_name'=>$slug,
        'post_title'=>'Prior '.$slug, 'post_content'=>'Unmapped body'], true);
    rpi_expect(!is_wp_error($id), 'Could not seed a post.');
    // Existing databases can contain an older entity representation and floating draft dates.
    $identity = ['guid'=>home_url('/?post_type=lab_offering&#38;p='.$id), 'post_date'=>'2020-01-02 12:34:56',
        'post_date_gmt'=>$status === 'draft' ? '0000-00-00 00:00:00' : '2020-01-02 12:34:56'];
    rpi_expect($wpdb->update($wpdb->posts, $identity, ['ID'=>$id]) === 1, 'Could not seed the legacy identity.');
    clean_post_cache($id);
    $permalink = get_permalink($id);
    $verify = static function (string $phase) use ($wpdb, $id, $identity, $permalink, $other, $layout) {
        $stored = $wpdb->get_row($wpdb->prepare("SELECT guid, post_date, post_date_gmt FROM $wpdb->posts WHERE ID = %d", $id), ARRAY_A);
        rpi_expect($stored === $identity, 'Protected GUID or publication date changed on '.$phase.'.');
        rpi_expect(get_permalink($id) === $permalink && get_post_field('post_content',$id,'raw') === 'Unmapped body' &&
            get_post_meta($other,'_elementor_data',true) === $layout, 'Protected content changed on '.$phase.'.');
    };
    $source = rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv([['slug'=>$slug,'field'=>'Value','title'=>'Reviewed '.$slug,'seo'=>'New SEO field']])),'Upload identity fixture');
    $config = ['source'=>$source['token'], 'pod'=>'lab_offering',
        'mapping'=>['post_name'=>'slug','attribute_02'=>'field','post_title'=>'title','seo_description'=>'seo'], 'options'=>['mode'=>'update']];
    $plan = rpi_review_and_stage($owner,$config);
    $consent = ['token'=>$plan['token'], 'confirm'=>true, 'allow_live'=>true];
    $result = rpi_response(rpi_http('execute',$owner,$consent+['cursor'=>0]),'Update legacy post');
    rpi_expect($result['results'][0]['status'] === 'updated' && $result['results'][0]['can_rollback'], 'Expected a verified update.');
    $notice = RPI_SEO_Index::receipt('', $id, ['seo_description'], $status);
    rpi_expect($notice === '' || str_contains($result['results'][0]['message'], $notice), 'Published index warning missing from the row receipt.');
    $verify('import');
    rpi_response(rpi_http('rollback',$owner,$consent+['row'=>2]),'Restore legacy post');
    $verify('rollback');
    rpi_response(rpi_http('forget',$owner,$consent),'Clear fixture history');
    echo "PASS protected $status GUID, publication dates, permalink, body and unrelated editor data through import and rollback\n";
}
