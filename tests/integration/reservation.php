<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
wp_set_current_user((int)get_user_by('login','labadmin')->ID);
RPI_Work::install();
if (($argv[1]??'')==='builder') {
    $items=(static function () {
        for ($i=0;$i<=50;$i++) yield ['row'=>$i+2,'slug'=>'building-'.$i];
        fwrite(STDOUT,"paused\n");
        fflush(STDOUT);
        if (fgets(STDIN)===false) throw new RuntimeException('Builder input closed.');
        yield ['row'=>53,'slug'=>'late'];
    })();
    try { RPI_Work::stage($argv[2],$argv[3],$items); }
    catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(),'reservation')) throw $error;
        echo "refused\n";
        exit;
    }
    throw new RuntimeException('Stale builder published its rows.');
}
$token=bin2hex(random_bytes(20));
$source=bin2hex(random_bytes(20));
$old='';
$rows=(static function () use ($token,$source,&$old) {
    for ($i=0;$i<55;$i++) yield ['row'=>$i+2,'slug'=>'expired-'.$i];
    $old=RPI_Work::state($token)['row_token'];
    RPI_Work::remove($token);
    RPI_Work::stage($token,$source,[['row'=>2,'slug'=>'replacement']]);
    yield ['row'=>57,'slug'=>'late'];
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

$items=[];
for ($i=0;$i<130;$i++) $items[]=['row'=>$i+2,'slug'=>'item-'.$i,'value'=>$i===61 ? str_repeat("quoted 'é' %s\\",22000) : '001'];
$inserts=0;
$count=static function ($sql) use (&$inserts,$table) {
    if (str_starts_with($sql,"INSERT INTO $table ")) $inserts++;
    return $sql;
};
add_filter('query',$count);
try { RPI_Work::stage($token,$source,$items); }
finally { remove_filter('query',$count); }
rpi_expect($inserts>=4 && $inserts<=6,'Batch statements did not respect the row and byte bounds.');
foreach ([0,49,61,62,129] as $i) rpi_expect(RPI_Work::item($token,$i)===$items[$i],'Batched payload or ordinal changed.');
RPI_Work::remove($token);
$generation='';
$invalid=(static function () use ($items,$token,&$generation) {
    foreach ($items as $i=>$item) yield $i=>$item;
    $generation=RPI_Work::state($token)['row_token'];
    yield 129=>['row'=>131,'slug'=>'duplicate'];
})();
$refused=false;
try { RPI_Work::stage($token,$source,$invalid); } catch (RuntimeException $error) { $refused=true; }
rpi_expect($generation && $refused && !RPI_Work::state($token) &&
    (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE token=%s",$generation))===0,'Interrupted batch left a reservation or private payloads.');
echo "PASS bounded SQL batches, large literal fidelity, exact ordinals, and cleanup of a partially stored plan\n";

foreach (['resume','expire'] as $mode) {
    $child=proc_open([PHP_BINARY,__FILE__,'builder',$token,$source],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    rpi_expect(is_resource($child),'Could not start the independent plan builder.');
    $finished=false;
    try {
        stream_set_timeout($pipes[1],40);
        rpi_expect(trim((string)fgets($pipes[1]))==='paused','Plan builder missed its batch boundary.');
        $old=RPI_Work::state($token)['row_token'];
        rpi_expect((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE token=%s",$old))===50,'Wrong number of speculative rows.');
        if ($mode==='resume') {
            RPI_Work::remove($token);
            RPI_Work::stage($token,$source,[['row'=>2,'slug'=>'another-worker']]);
            fwrite($pipes[0],"resume\n");
            fflush($pipes[0]);
            rpi_expect(trim((string)fgets($pipes[1]))==='refused','Stale independent writer was accepted.');
            rpi_expect(RPI_Work::item($token,0)['slug']==='another-worker','Replacement payload was lost.');
            RPI_Work::remove($token);
            $finished=true;
        }
    } finally {
        if (!$finished) proc_terminate($child,9);
        foreach ($pipes as $pipe) fclose($pipe);
        $exit=proc_close($child);
    }
    if ($mode==='resume') rpi_expect($exit===0,'Stale builder failed to exit cleanly.');
    else {
        rpi_expect($wpdb->update($jobs,['expires'=>time()-1],['token'=>$token,'row_token'=>$old])===1,'Could not expire dead builder fixture.');
        RPI_Work::tick();
    }
    rpi_expect(!RPI_Work::state($token) && (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE token=%s",$old))===0,
        'Superseded or expired builder retained private rows.');
}
echo "PASS independent builder rejection after replacement, forced termination during admission and cleanup of all unpublished rows\n";
