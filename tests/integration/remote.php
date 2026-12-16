<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
$id=wp_insert_user(['user_login'=>'feed-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($id);
$slug='feed-'.bin2hex(random_bytes(4));
$body=wp_json_encode([['slug'=>$slug,'title'=>'Feed draft '.$slug,'field'=>'Verified feed content']]);
$feed=['url'=>'https://feeds.example.org/records','label'=>'Synthetic feed','format'=>'json','bearer'=>'fixture-only','sha256'=>hash('sha256',$body)];
add_filter('rpi_https_sources',static function() use (&$feed) {return ['lab'=>$feed];});
$code=200;
$length=strlen($body);
$requests=0;
$temp_path='';
$parser_limit=RPI_Browser_Source::MAX_BYTES;
add_filter('pre_http_request',static function($prior,$args,$url) use (&$body,&$feed,&$code,&$length,&$requests,&$temp_path,&$parser_limit) {
    if ($url!==$feed['url']) return $prior;
    rpi_expect($args['reject_unsafe_urls'] && $args['redirection']===0 && $args['sslverify'] &&
        $args['stream'] && $args['limit_response_size']===min($parser_limit,wp_max_upload_size())+1 &&
        $args['headers']['Authorization']==='Bearer fixture-only','Unexpected HTTP contract.');
    $requests++;
    $temp_path=$args['filename'];
    file_put_contents($temp_path,substr($body,0,$args['limit_response_size']));
    return ['response'=>['code'=>$code,'message'=>'Fixture'],'headers'=>['content-length'=>(string)$length],'body'=>'','cookies'=>[]];
},10,3);
function remote_request(array $params): array {
    $req=new WP_REST_Request('POST','/redux-importer/v1/remote');
    $req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
    $req->set_header('content-type','application/json');
    $req->set_body(wp_json_encode($params));
    $result=rest_do_request($req);
    return [$result->get_status(),$result->get_data()];
}
rpi_expect(RPI_Remote::listing()===[['id'=>'lab','label'=>'Synthetic feed','format'=>'json']], 'Connection leaked configuration.');
rpi_expect(remote_request(['connection'=>'lab','url'=>'override'])[0]===400 && remote_request(['connection'=>'unknown'])[0]===404 && $requests===0,'Client selected an endpoint.');
$source=rpi_response(remote_request(['connection'=>'lab']),'Fetch configured source');
rpi_expect($source['sha256']===hash('sha256',$body) && !file_exists($temp_path) && !str_contains(wp_json_encode($source),'fixture-only'),'Feed integrity or temporary cleanup failed.');
$code=302;
rpi_expect(remote_request(['connection'=>'lab'])[0]>=400 && !file_exists($temp_path),'Redirect entered the decoder.');
$code=200;$length++;
rpi_expect(remote_request(['connection'=>'lab'])[0]>=400,'Incomplete transfer accepted.');
$length--;$feed['sha256']=str_repeat('a',64);
rpi_expect(remote_request(['connection'=>'lab'])[0]>=400 && !file_exists($temp_path),'Unexpected bytes passed the digest.');
$plan=rpi_review_and_stage($owner,['pod'=>'lab_campus','source'=>$source['token'],'mapping'=>['post_name'=>'slug','post_title'=>'title','attribute_02'=>'field'],
    'options'=>['mode'=>'create','match_by'=>'post_name','preserve_blank'=>true,'relationship_delimiter'=>'|']]);
$result=rpi_response(rpi_http('execute',$owner,['token'=>$plan['token'],'cursor'=>0,'confirm'=>true]),'Execute approved feed');
rpi_expect($result['done'] && pods('lab_campus',$result['results'][0]['id'])->raw('attribute_02')==='Verified feed content','Feed did not persist the reviewed content.');
echo "PASS configured feed, protected credentials, size/digest/redirect checks, cleanup and native WordPress import via fixture HTTP transport\n";

$post_id=$result['results'][0]['id'];
$before=rpi_content_digest();
$cap=static fn()=>8*MB_IN_BYTES;
add_filter('upload_size_limit',$cap);
$feed['format']='jsonl';
$parser_limit=RPI_Browser_Source::MAX_BYTES;
$body='';
for ($i=0;$i<5;$i++) {
    $body.=wp_json_encode(['slug'=>$i===4 ? $slug : $slug.'-'.$i,'field'=>'Reviewed café','include'=>$i===4 ? 'yes' : 'no',
        'padding'=>str_repeat('p',850000)],JSON_UNESCAPED_UNICODE)."\n";
}
$length=strlen($body);
$feed['sha256']=hash('sha256',$body);
$fingerprint=['connection'=>'lab','sha256'=>$feed['sha256']];
rpi_expect($length>RPI_Engine::MAX_BYTES,'Feed fixture did not cross the inline threshold.');
$large=rpi_response(remote_request(['connection'=>'lab']),'Fetch large JSON Lines');
rpi_expect($large['streamed_source'] && $large['count']===5 && count($large['sample'])===2 &&
    $large['sample_truncated'] && $large['feed']===$fingerprint && !file_exists($temp_path),'Large feed preview or cleanup failed.');

$config=['pod'=>'lab_campus','source'=>$large['token'],'mapping'=>['post_name'=>'slug','attribute_02'=>'field'],
    'options'=>['mode'=>'update','rules'=>[['op'=>'equals','column'=>'include','value'=>'yes']]]];
$review=stream_review($owner,$config);
$summary=end($review)['summary'];
rpi_expect($summary['total']===5 && $summary['counts']['update']===1 && $summary['counts']['skip']===4 && !$summary['blocked'],
    'Large remote source did not enter the signed review.');
$body=str_replace('Reviewed café','Later content',$body);
$length=strlen($body);
$feed['sha256']=hash('sha256',$body);
$changed=rpi_response(remote_request(['connection'=>'lab']),'Refresh changed feed');
rpi_expect($changed['sha256']!==$fingerprint['sha256'] && rpi_http('preflight',$owner,['source'=>$changed['token'],
    'review_hash'=>$summary['review_hash']]+$config)[0]===409,'The old review approved a newly fetched file.');
$narrow=static fn()=>MB_IN_BYTES;
add_filter('upload_size_limit',$narrow,20);
rpi_expect(remote_request(['connection'=>'lab'])[0]===400 && !file_exists($temp_path),'Connected source exceeded the site byte limit.');
remove_filter('upload_size_limit',$narrow,20);
$feed['format']='json';
rpi_expect(remote_request(['connection'=>'lab'])[0]===400,'JSON Lines was accepted as a JSON array.');
$body='['.implode(",\n",explode("\n",rtrim($body,"\n"))).']';
$length=strlen($body);
$feed['sha256']=hash('sha256',$body);
$array=rpi_response(remote_request(['connection'=>'lab']),'Fetch large record array');
rpi_expect($array['streamed_source'] && $array['count']===5 && $array['format']==='json' && $array['sha256']===$feed['sha256'] && !file_exists($temp_path),
    'Connected JSON array did not retain its source and digest.');
$array_review=stream_review($owner,['source'=>$array['token']]+$config);
$array_summary=end($array_review)['summary'];
rpi_expect($array_summary['counts']===$summary['counts'] && !$array_summary['blocked'],'Connected JSON array lost reviewed values.');
$feed['format']='xml';
$parser_limit=RPI_Engine::MAX_BYTES;
rpi_expect(remote_request(['connection'=>'lab'])[0]===400 && !file_exists($temp_path),'Structured format exceeded the smaller decoder limit.');
remove_filter('upload_size_limit',$cap);

$fetched=$requests;
$plan=rpi_response(rpi_http('preflight',$owner,$config+['review_hash'=>$summary['review_hash']]),'Approve original feed snapshot');
rpi_expect(rpi_content_digest()===$before,'Fetching or reviewing the feed changed content.');
rpi_response(rpi_http('queue',$owner,['token'=>$plan['token'],'action'=>'start','confirm'=>true]),'Queue retained feed');
foreach ([$large,$changed] as $preview) {
    RPI_Journal::locked(static function () use ($preview) {
        RPI_Work::remove($preview['token']);
        delete_transient(RPI_Journal::key($preview['token']));
        return [];
    });
}
for ($i=0;$i<5 && RPI_Work::state($plan['token']);$i++) RPI_Work::tick();
$history=rpi_response(rpi_http('history',$owner,null,null,['token'=>$plan['token']]),'Inspect completed feed');
rpi_expect($history['status']==='completed' && $history['cursor']===5 && $history['feed']===$fingerprint &&
    $history['results'][4]['id']===$post_id && get_post_meta($post_id,'attribute_02',true)==='Reviewed café' &&
    !str_contains(wp_json_encode($history),$feed['url']) && !str_contains(wp_json_encode($history),'fixture-only'),
    'Completed import lost its reviewed bytes, identity or private source evidence.');
rpi_response(rpi_http('rollback',$owner,['token'=>$plan['token'],'row'=>6,'confirm'=>true]),'Restore large feed update');
wp_cache_delete($post_id,'post_meta');
rpi_expect(get_post_meta($post_id,'attribute_02',true)==='Verified feed content' && $requests===$fetched,
    'Restoring the retained feed failed or fetched another file.');
echo "PASS large HTTPS source, changed feed isolation, format and site caps, retained digest, queued WordPress update and rollback using fixture HTTP\n";
