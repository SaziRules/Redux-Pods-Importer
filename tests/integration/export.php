<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';

$author=(int)get_user_by('login','labadmin')->ID;
$owner=rpi_session($author);
$prefix='Export '.bin2hex(random_bytes(5));
function make_export_record(string $title,int $author,string $status='draft'): int {
    $id=wp_insert_post(['post_type'=>'lab_campus','post_title'=>$title,'post_status'=>$status,
        'post_date'=>'2024-08-20 12:00:00','post_author'=>$author],true);
    rpi_expect(!is_wp_error($id),'Could not seed an export record.');
    pods('lab_campus',$id)->save('attribute_02','=literal, "unchanged"');
    update_post_meta($id,'_elementor_data','unrelated');
    return $id;
}
$a=make_export_record($prefix.' one',$author);
$b=make_export_record($prefix.' two',$author);
make_export_record($prefix.' published',$author,'publish');
$other=wp_insert_user(['user_login'=>'export-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
make_export_record($prefix.' other',$other);
$config=['pod'=>'lab_campus','columns'=>[['key'=>'attribute_02','label'=>'Example'],['key'=>'post_id'],['key'=>'post_title']],
    'filter'=>['status'=>'draft','search'=>$prefix,'author'=>$author,'after'=>'2024-08-20','before'=>'2024-08-20'],'limit'=>1];
$page=rpi_response(rpi_http('export',$owner,$config),'Read first export page');
rpi_expect($page['headers']===['Example','post_id','post_title'] && $page['rows']===[['=literal, "unchanged"',(string)$a,$prefix.' one']] && is_string($page['cursor']),'First page contents or order differ.');
make_export_record($prefix.' later',$author);
$config['cursor']=$page['cursor'];
$next=rpi_response(rpi_http('export',$owner,$config),'Read bounded next page');
rpi_expect($next['rows']===[['=literal, "unchanged"',(string)$b,$prefix.' two']] && $next['cursor']===null,'Keyset exported a later insert or skipped a record.');
$wrong=$config;
$wrong['filter']['search']='other';
rpi_expect(rpi_http('export',$owner,$wrong)[0]===409 && rpi_http('export',rpi_session($other),$config)[0]===409,'Reused cursor accepted.');
$preset_config = array_intersect_key($config,array_flip(['pod','columns','filter'])) + ['format'=>'tsv'];
$saved=rpi_response(rpi_http('export-presets',$owner,$preset_config+['action'=>'save','name'=>$prefix]),'Save export preset');
$preset=['pod'=>'lab_campus','id'=>$saved['id']];
$r=rpi_response(rpi_http('export-presets',$owner,$preset+['action'=>'load']),'Load export preset');
rpi_expect($r['filter']===$preset_config['filter'] && $r['format']==='tsv' && $r['columns'][0]===['key'=>'attribute_02','label'=>'Example']
    && !isset($r['cursor'],$r['rows']),'Export preset lost its filters or persisted results.');
$loaded=rpi_response(rpi_http('export',$owner,$r+['pod'=>'lab_campus','limit'=>1]),'Export saved selection');
rpi_expect($loaded['headers']===$page['headers'] && $loaded['rows']===$page['rows'],'Saved export produced different values.');
rpi_expect(rpi_http('export-presets',rpi_session($other),$preset+['action'=>'load'])[0]===404,'Export preset was visible across owners.');
rpi_expect(rpi_http('export-presets',$owner,$preset+$preset_config+['action'=>'save','revision'=>0,'name'=>$prefix])[0]===409,'Stale edit replaced a saved export.');
rpi_expect(rpi_http('export-presets',$owner,$preset+['action'=>'delete','revision'=>1])[0]>=400,'Unconfirmed removal succeeded.');
rpi_response(rpi_http('export-presets',$owner,$preset+['action'=>'delete','revision'=>1,'confirm'=>true]),'Remove export preset');
rpi_expect(rpi_http('export-presets',$owner,$preset+['action'=>'load'])[0]===404,'Deleted preset remained accessible.');
// Reparse exact file bytes from independent REST requests through the shipping source readers.
$selection = $preset_config;
unset($selection['format']);
$selection['columns'] = [['key'=>'post_id','label'=>'007'],['key'=>'post_title','label'=>'Record & title'],['key'=>'attribute_02','label'=>'Literal']];
$raw = rpi_response(rpi_http('export',$owner,$selection),'Read native projection');
foreach (['json','ndjson','xml','csv','tsv'] as $format) {
    $request = $selection + ['download_format'=>$format,'limit'=>1];
    $document = '';
    do {
        $fragment = rpi_response(rpi_http('export',$owner,$request),'Download '.$format);
        rpi_expect($fragment['count']===1 && !isset($fragment['rows']), 'Wrong encoded page contract.');
        $document .= $fragment['chunk'];
        $request['cursor'] = $fragment['cursor'];
        if ($request['cursor'] && $format==='xml') {
            rpi_expect(rpi_http('export',$owner,['download_format'=>'json']+$request)[0]===409,'Switched file format across export pages.');
        }
    } while ($request['cursor']);
    if (in_array($format,['json','ndjson','xml'],true)) {
        $path = wp_tempnam('redux-export-roundtrip');
        try {
            file_put_contents($path,$document);
            $table = RPI_CSV::from_upload($path,'records.'.$format,',')['csv'];
        } finally {
            unlink($path);
        }
        rpi_expect($table['headers']===$raw['headers'] && array_map('array_values',$table['rows'])===$raw['rows'], 'Literal round trip lost data or order in '.$format);
        if ($format === 'xml' || $format === 'json') {
            $source = rpi_response(rpi_http('upload',$owner,null,$document,[],'export.'.$format),'Reopen exact export bytes');
            $review = rpi_response(rpi_http('preflight',$owner,['source'=>$source['token'],'pod'=>$config['pod'],
                'mapping'=>['post_id'=>'007','post_title'=>'Record & title','attribute_02'=>'Literal'],
                'options'=>['mode'=>'update','match_by'=>'post_id'],'preview_only'=>true]), 'Match exported records to WordPress');
            rpi_expect($review['blocked']===0 && $review['counts']['skip']===count($raw['rows']) && !isset($review['token']), 'Reopened export proposed changes to its original records.');
        }
        $saved_format = rpi_response(rpi_http('export-presets',$owner,$selection+['action'=>'save','format'=>$format,'name'=>'Test '.$format]), 'Save '.$format);
        $loaded_format = rpi_response(rpi_http('export-presets',$owner,['pod'=>$config['pod'],'action'=>'load','id'=>$saved_format['id']]), 'Load '.$format);
        rpi_expect($loaded_format['format']===$format,'Saved export format changed.');
        rpi_response(rpi_http('export-presets',$owner,['pod'=>$config['pod'],'action'=>'delete','id'=>$saved_format['id'],'revision'=>1,'confirm'=>true]),'Forget test preset');
    } else {
        $stream = fopen('php://temp','w+b');
        fwrite($stream,$document); rewind($stream);
        $table = RPI_Delimited::table($stream,$format==='tsv' ? "\t" : ',',1048576,100,5000);
        $records = array_map('array_values', iterator_to_array($table['rows'], false));
        fclose($stream);
        $expected = $raw['rows'];
        foreach ($expected as &$record) $record[2] = "'" . $record[2];
        unset($record);
        rpi_expect($table['headers']===$raw['headers'] && $records===$expected, 'Spreadsheet protection, escaping or order changed.');
    }
}
$empty = ['filter'=>['search'=>$prefix.' absent']]+$selection;
$json_empty = rpi_response(rpi_http('export',$owner,$empty+['download_format'=>'json']),'Download empty JSON');
$xml_empty = rpi_response(rpi_http('export',$owner,$empty+['download_format'=>'xml']),'Download empty XML');
rpi_expect($json_empty['count']===0 && json_decode($json_empty['chunk'],true)===[] && $xml_empty['count']===0 && str_contains($xml_empty['chunk'],"<records>\n</records>"),'An empty export produced an incomplete document.');
wp_set_current_user($author);
$deny_first = static function (array $caps, string $cap, int $user, array $args) use ($a): array {
    return in_array($cap,['read_post','edit_post'],true) && (int)($args[0]??0)===$a ? ['do_not_allow'] : $caps;
};
add_filter('map_meta_cap',$deny_first,100,4);
try {
    $request = $selection + ['download_format'=>'json','limit'=>1];
    $first = RPI_Export::page($request);
    rpi_expect($first['count']===0 && $first['cursor'] && $first['chunk']==='[','A permission-filtered page lost its continuation or wrote a record.');
    $document = $first['chunk'];
    $cursor = $first['cursor'];
    do {
        $next = RPI_Export::page($request+['cursor'=>$cursor]);
        $document .= $next['chunk'];
        $cursor = $next['cursor'];
    } while ($cursor);
    rpi_expect(array_map('array_values',json_decode($document,true,512,JSON_THROW_ON_ERROR))===array_slice($raw['rows'],1),'Denied records or invalid delimiters in the completed document.');
} finally {
    remove_filter('map_meta_cap',$deny_first,100);
}
$folder = get_temp_dir().'rpi-export-'.bin2hex(random_bytes(8));
rpi_expect(mkdir($folder,0700),'Could not create private export directory.');
$file = $folder.'/records.json';
try {
    $count = RPI_Export::write_file($file,$selection+['download_format'=>'json','limit'=>1]);
    $bytes = file_get_contents($file);
    rpi_expect($count===count($raw['rows']) && array_map('array_values',json_decode($bytes,true,512,JSON_THROW_ON_ERROR))===$raw['rows'], 'Local file differs from native pages.');
    try { RPI_Export::write_file($file,$selection); throw new LogicException('An existing destination was overwritten.'); }
    catch (RuntimeException $error) { rpi_expect(file_get_contents($file)===$bytes,'Failed export damaged existing output.'); }
    // Force a late failure on the second native page. The completed export remains available.
    update_post_meta($b,'attribute_02',"unsupported ".chr(1));
    try { RPI_Export::write_file($folder.'/incomplete.xml',$selection+['download_format'=>'xml','limit'=>1]); throw new LogicException('Invalid XML completed.'); }
    catch (RuntimeException $error) { rpi_expect(str_contains($error->getMessage(),'characters that XML cannot represent'),'Wrong XML failure.'); }
    rpi_expect(scandir($folder)===['.','..','records.json'],'Partial export or private temporary file remained.');
} finally {
    if (is_file($file)) unlink($file);
    rmdir($folder);
}
$config['cursor'].='x';
rpi_expect(rpi_http('export',$owner,$config)[0]===409,'Altered cursor accepted.');
unset($config['cursor']);
$config['columns']=[['key'=>'_elementor_data']];
rpi_expect(rpi_http('export',$owner,$config)[0]>=400 && get_post_meta($a,'_elementor_data',true)==='unrelated','Protected field exposed or changed.');
echo "PASS ordered native export, author/status/date/title filters, record bounds, owner-bound cursors, revisioned export presets and protected fields\n";
