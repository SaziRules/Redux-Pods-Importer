<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/workbook-fixture.php';
if (!in_array('xlsx',RPI_CSV::upload_formats(),true)) { echo "SKIP workbook extensions unavailable\n"; exit; }
$owner = rpi_session(wp_insert_user(['user_login'=>'sheet-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']));
$slug = 'workbook-'.bin2hex(random_bytes(5));
$bytes = rpi_workbook_fixture($slug);
$choose = rpi_response(rpi_http('upload',$owner,null,$bytes,[],'catalog.xlsx'),'List worksheets');
rpi_expect($choose['worksheets']===['Notes','Catalog 02'] && !isset($choose['token']),'Worksheet listing staged content.');
$source = rpi_response(rpi_http('upload',$owner,null,$bytes,['worksheet'=>'Catalog 02','header_row'=>2],'catalog.xlsx'),'Preview selected sheet');
rpi_expect($source['worksheet']==='Catalog 02' && $source['header_row']===2 && $source['count']===1,'Wrong worksheet or header.');
$config = ['source'=>$source['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title','attribute_02'=>'value'],'options'=>['mode'=>'upsert']];
foreach (['created','skipped'] as $expected) {
    $plan = rpi_review_and_stage($owner,$config);
    $result = rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Apply sheet review');
    $row = $result['results'][0];
    rpi_expect($result['done'] && $row['status']===$expected,'Worksheet replay changed identity or values.');
}
rpi_expect(get_post_field('post_title',$row['id'],'raw')==='Résumé & catalog' && pods('lab_campus',$row['id'])->raw('attribute_02')==='12345678901234567890.0010','Worksheet lost worksheet data.');
echo "PASS selected worksheet and non-first header through signed review, native write, clean replay and read-back\n";
