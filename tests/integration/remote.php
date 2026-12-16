<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
$id=wp_insert_user(['user_login'=>'feed-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator']);
$owner=rpi_session($id);
$slug='feed-'.bin2hex(random_bytes(4));
$body=wp_json_encode([['slug'=>$slug,'title'=>'Feed draft','field'=>'Verified feed content']]);
$feed=['url'=>'https://feeds.example.org/records','label'=>'Synthetic feed','format'=>'json','bearer'=>'fixture-only','sha256'=>hash('sha256',$body)];
add_filter('rpi_https_sources',static function() use (&$feed) {return ['lab'=>$feed];});
$code=200;
$length=strlen($body);
$requests=0;
$temp_path='';
add_filter('pre_http_request',static function($prior,$args,$url) use ($body,&$feed,&$code,&$length,&$requests,&$temp_path) {
    if ($url!==$feed['url']) return $prior;
    rpi_expect($args['reject_unsafe_urls'] && $args['redirection']===0 && $args['sslverify'] &&
        $args['stream'] && $args['limit_response_size']===min(RPI_Engine::MAX_BYTES,wp_max_upload_size())+1 &&
        $args['headers']['Authorization']==='Bearer fixture-only','Unexpected HTTP contract.');
    $requests++;
    $temp_path=$args['filename'];
    file_put_contents($temp_path,$body);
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
