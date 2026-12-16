<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
$owner_id = wp_insert_user(['user_login'=>'retention-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner = rpi_session($owner_id);
wp_set_current_user($owner_id);
RPI_Work::install();
$token = bin2hex(random_bytes(20));
$control = ['token'=>$token,'confirm'=>true];
$job = RPI_Journal::start($token,['pod'=>'lab_campus','row_count'=>20000,'live'=>0]);
$job['cursor'] = 20000;
$job['status'] = 'completed';
RPI_Journal::save($job);
// Sparse snapshots include a pending-only ordinal beyond the committed cursor.
for ($row=10; $row<=1380; $row+=10) RPI_Journal::save_snapshot($token,$row,['record_id'=>$row]);
RPI_Journal::save_snapshot($token,20002,['record_id'=>20002]);
RPI_Work::store_receipt($token,['row'=>2,'status'=>'skipped']);
$other = bin2hex(random_bytes(20));
RPI_Journal::save_snapshot($other,10,['record_id'=>10]);
$step = rpi_response(rpi_http('forget',$owner,$control),'First erasure batch');
rpi_expect($step['forgotten']===false && count(RPI_Work::snapshot_keys(RPI_Journal::key($token).'_row_',200))===11,'Did not erase exactly 128 snapshots.');
$history = rpi_response(rpi_http('history',$owner,null,null,['token'=>$token]),'Read incomplete erasure');
rpi_expect($history['status']==='forgetting' && !$history['results'],'Failed to expose resumable removal.');
rpi_expect(rpi_http('rollback',$owner,$control+['row'=>2])[0]===409,'Erasing job allowed content recovery.');
rpi_expect(rpi_response(rpi_http('forget',$owner,$control),'Finish erasure')['forgotten'],'Erasure did not finish.');
rpi_expect(rpi_response(rpi_http('forget',$owner,$control),'Retry lost response')['forgotten'],'Completed erasure failed to replay.');
rpi_expect(!RPI_Work::snapshot_keys(RPI_Journal::key($token).'_row_',200) && !RPI_Work::receipts($token,2,20002)
    && RPI_Journal::snapshot($other,10)===['record_id'=>10],'Private data survived or another job was affected.');
echo "PASS bounded resumable erasure of sparse snapshots, recovery exclusion and lost-response replay\n";
