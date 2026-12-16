<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
wp_set_current_user((int)get_user_by('login','labadmin')->ID);
RPI_Work::install();
$token=bin2hex(random_bytes(20));
$source=bin2hex(random_bytes(20));
$old='';
$rows=(static function () use ($token,$source,&$old) {
    yield ['row'=>2,'slug'=>'expired'];
    $old=RPI_Work::state($token)['row_token'];
    RPI_Work::remove($token);
    RPI_Work::stage($token,$source,[['row'=>2,'slug'=>'replacement']]);
    yield ['row'=>3,'slug'=>'late'];
})();
$refused=false;
try { RPI_Work::stage($token,$source,$rows); } catch (RuntimeException $e) { $refused=true; }
rpi_expect($refused && $old && RPI_Work::item($token,0)['slug']==='replacement','Old reservation damaged its replacement.');
global $wpdb;
$table=$wpdb->prefix.'rpi_work_rows';
rpi_expect((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE token=%s",$old))===0,'Late worker left private rows.');
RPI_Work::remove($token);
$jobs=$wpdb->prefix.'rpi_work_jobs';
$wpdb->insert($jobs,['token'=>$token,'owner_id'=>get_current_user_id(),'source_token'=>$source,'state'=>'foreground','expires'=>time()+100,'last_run'=>0]);
$wpdb->insert($table,['token'=>$token,'ordinal'=>0,'payload'=>wp_json_encode(['row'=>2,'slug'=>'legacy'])]);
rpi_expect(RPI_Work::item($token,0)['slug']==='legacy','Existing approved row became inaccessible after migration.');
RPI_Work::remove($token);
rpi_expect((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE token=%s",$token))===0,'Legacy removal failed.');
echo "PASS isolated plan generations, stale worker rejection and read/delete compatibility for legacy approved rows\n";
