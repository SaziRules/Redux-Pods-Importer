<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require __DIR__.'/fixture.php';
function rollback_owner(): array {
    $id=wp_insert_user(['user_login'=>'restore-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
    return rpi_session($id);
}
$other=rollback_owner();
$owner=rollback_owner();
$prefix='roll-page-'.bin2hex(random_bytes(6));
$ids=$rows=[];
foreach (['draft','publish','draft','draft'] as $i=>$status) {
    $slug=$prefix.'-'.$i;
    $ids[$i]=wp_insert_post(['post_type'=>'lab_campus','post_name'=>$slug,'post_title'=>$slug,'post_status'=>$status,'post_content'=>'Protected body'],true);
    rpi_expect(!is_wp_error($ids[$i]),'Could not create rollback fixture.');
    update_post_meta($ids[$i],'attribute_02','Original '.$i);
    $rows[]=['slug'=>$slug,'field'=>'Imported '.$i];
}
$rows[]=['slug'=>$prefix.'-new','field'=>'Imported draft'];
$src=rpi_response(rpi_http('upload',$owner,null,rpi_fixture_csv($rows)),'Upload mixed import');
$plan=rpi_review_and_stage($owner,['source'=>$src['token'],'pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'slug','attribute_02'=>'field'],'options'=>['mode'=>'upsert']]);
$token=$plan['token'];
foreach (array_keys($rows) as $cursor) $done=rpi_response(rpi_http('execute',$owner,['token'=>$token,'cursor'=>$cursor,'confirm'=>true,'allow_live'=>true]),'Apply import');
$new=$done['results'][4]['id'];
update_post_meta($ids[2],'attribute_02','Later edit');
$query=['token'=>$token,'offset'=>0,'limit'=>50];
rpi_expect(rpi_http('rollback-review',$other,$query)[0]===404,'Another account reviewed the import.');
rpi_expect(rpi_http('rollback-review',$owner,['limit'=>51]+$query)[0]===400,'Unbounded rollback review accepted.');
$before=rpi_content_digest();
$page=rpi_response(rpi_http('rollback-review',$owner,$query),'Review recovery page');
rpi_expect($before===rpi_content_digest(),'Rollback review modified content.');
[$first,$live,$changed,$late,$created]=$page['rows'];
rpi_expect(isset($first['approval'],$live['approval'],$late['approval']) && $live['live'] && !$first['live']
    && !isset($changed['approval']) && isset($created['approval']) && $created['status']==='created' && $changed['message']!=='','Wrong rollback eligibility.');
$base=['token'=>$token,'confirm'=>true,'expires'=>$page['expires']];
$apply=static fn($row)=>['row'=>$row['row'],'approval'=>$row['approval']]+$base;
rpi_expect(rpi_http('rollback',$owner,['approval'=>$first['approval']]+$apply($live))[0]===409,'Approval applied to a different row.');
rpi_expect(rpi_http('rollback',$owner,['expires'=>time()-1]+$apply($first))[0]===409,'Expired review was accepted.');
rpi_expect(rpi_http('rollback',$owner,$apply($live))[0]===403,'Live rollback bypassed consent.');
update_post_meta($ids[3],'attribute_02','Edit after review');
rpi_expect(rpi_http('rollback',$owner,$apply($late))[0]===409,'Intervening edit was overwritten.');
$result=rpi_response(rpi_http('rollback',$owner,$apply($first)),'Restore selected draft');
rpi_expect($result===['row'=>2,'rolled_back'=>true] && rpi_response(rpi_http('rollback',$owner,$apply($first)),'Retry confirmed row')===$result,'Lost rollback acknowledgment.');
rpi_response(rpi_http('rollback',$owner,['allow_live'=>true]+$apply($live)),'Restore approved live update');
foreach ($ids as $i=>$id) {
    clean_post_cache($id);
    rpi_expect(get_post_meta($id,'attribute_02',true)===['Original 0','Original 1','Later edit','Edit after review'][$i]
        && get_post_field('post_content',$id,'raw')==='Protected body','Rollback damaged protected content or lost an edit.');
}
rpi_expect(get_post_status($new)==='draft' && get_post_meta($new,'attribute_02',true)==='Imported draft','Created record was changed.');
$again=rpi_response(rpi_http('rollback-review',$owner,['offset'=>1,'limit'=>2]+$query),'Review next page');
rpi_expect(array_column($again['rows'],'row')===[3,4] && !isset($again['rows'][0]['approval']) && $again['rows'][0]['message']==='Already restored.','Paging or restored receipt was unstable.');
echo "PASS native mixed rollback review, owner and row scoping, live consent, intervening edits, bounded paging, compact replay and protected drafts\n";
