<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
// Drive the command callbacks with real WordPress and SQL. A separate local run exercises the WP-CLI binary.
define('WP_CLI',true);
class RPI_Stream_Test_Output {
    public static array $last=[];
    public static int $rows=0;
    public static function add_command($name,$command) {}
    public static function line($json) {
        self::$last=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if ((self::$last['kind']??'')==='row') self::$rows++;
    }
    public static function error($message) { throw new RuntimeException($message); }
    public static function halt($code) { throw new RuntimeException('Command refused blocked records.'); }
}
class_alias('RPI_Stream_Test_Output','WP_CLI');
require_once WP_PLUGIN_DIR.'/redux-pods-importer/includes/cli.php';
$id=wp_insert_user(['user_login'=>'large-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
wp_set_current_user($id);
$dir=sys_get_temp_dir().'/rpi-large-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) throw new RuntimeException('Cannot stage the test file.');
$file=$dir.'/source.csv';$config=$dir.'/config.json';$prefix='scale-'.bin2hex(random_bytes(4));
try {
    $stream=fopen($file,'wb');
    fputcsv($stream,['slug','title','include','text'],',','"','');
    for ($i=0;$i<1005;$i++) fputcsv($stream,[$prefix.$i,'Record '.$prefix.$i,$i===1004?'yes':'no',str_repeat('q',4250)],',','"','');
    fclose($stream);
    file_put_contents($config,wp_json_encode(['pod'=>'lab_campus','mapping'=>['post_name'=>'slug','post_title'=>'title','description_html'=>'text'],
        'options'=>['mode'=>'create','match_by'=>'post_name','rules'=>[['op'=>'equals','column'=>'include','value'=>'yes']]]]));
    $cli=new RPI_CLI();
    $assoc=['config'=>$config];
    $cli->review([$file],$assoc);
    $summary=WP_CLI::$last;
    rpi_expect(WP_CLI::$rows===1005 && $summary['counts']===['create'=>1,'update'=>0,'skip'=>1004] && !$summary['blocked'],'Streaming review lost counts or rows.');
    $assoc+=['review-hash'=>$summary['review_hash'],'confirm'=>true];
    $cli->queue([$file],$assoc);
    $token=WP_CLI::$last['token'];
    $cli->queue([$file],$assoc);
    rpi_expect(WP_CLI::$last['token']===$token,'Retry admitted another job.');
    unlink($file);
    for ($n=0;$n<1005 && RPI_Work::state($token);$n++) RPI_Work::tick();
    $job=RPI_Journal::require_job($token);
    rpi_expect($job['status']==='completed' && $job['cursor']===1005 && !isset($job['results']),'Large job did not complete from the immutable rows.');
    $last=RPI_Journal::results($job,999,6);
    rpi_expect(count($last)===6 && $last[5]['status']==='created' && pods('lab_campus',$last[5]['id'])->raw('description_html')===str_repeat('q',4250),'Missing final receipt or field value.');
    $setup=RPI_Journal::setup($token);
    rpi_expect($setup['headers']===['slug','title','include','text'],'Streaming import omitted reusable columns.');
    $stream=fopen($file,'wb');
    fputcsv($stream,$setup['headers'],',','"','');
    fputcsv($stream,[$prefix.'-revision','Revised source '.$prefix,'yes','Second run'],',','"','');
    fclose($stream);
    $recipe=['from-import'=>$token];
    $cli->review([$file],$recipe);
    $digest=WP_CLI::$last['review_hash'];
    $setup['revision']++;
    RPI_Journal::save_setup($token,$setup);
    try {
        $cli->queue([$file],$recipe+['confirm'=>true,'review-hash'=>$digest]);
        throw new LogicException('Stale settings were admitted.');
    } catch (RuntimeException $expected) {
        rpi_expect(str_contains($expected->getMessage(),'fresh review'),'Unexpected stale revision error.');
    }
    $cli->review([$file],$recipe);
    rpi_expect(WP_CLI::$last['counts']['create']===1 && WP_CLI::$last['review_hash']!==$digest,'Saved recipe or revision was ignored.');
    $cli->queue([$file],$recipe+['confirm'=>true,'review-hash'=>WP_CLI::$last['review_hash']]);
    $revised=WP_CLI::$last['token'];
    RPI_Work::tick();
    $child=RPI_Journal::require_job($revised);
    $record=RPI_Journal::results($child,0,1)[0];
    rpi_expect($child['revision_of']===$token && $child['status']==='completed' && $record['status']==='created'
        && pods('lab_campus',$record['id'])->raw('description_html')==='Second run','Saved import lost lineage or native field values.');
    echo "PASS streamed 1,005-row review, idempotent admission, source removal, paged ledger and native read-back\n";
} finally {
    if (file_exists($file)) unlink($file);
    if (file_exists($config)) unlink($config);
    rmdir($dir);
}
