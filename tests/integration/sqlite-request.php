<?php
// In the file-backed lab, each request boots WordPress against a new database connection.
if (PHP_SAPI !== 'cli' || !getenv('RPI_DISPOSABLE_SQLITE')) exit(2);
$_SERVER['REQUEST_METHOD'] = 'POST';
require __DIR__ . '/bootstrap.php';
[$route,$auth,$json,$file,$query,$name] = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$cookie = explode('=', $auth['cookie'] ?? '', 2);
if ($cookie[0] === LOGGED_IN_COOKIE && isset($cookie[1])) {
    $_COOKIE[LOGGED_IN_COOKIE] = rawurldecode($cookie[1]);
    wp_set_current_user((int) wp_validate_auth_cookie($_COOKIE[LOGGED_IN_COOKIE], 'logged_in'));
}
$request = new WP_REST_Request($json !== null || $file !== null ? 'POST' : 'GET', '/redux-importer/v1/' . $route);
$request->set_header('X-WP-Nonce', $auth['nonce'] ?? '');
$request->set_query_params($query);
if ($file !== null && $route!=='upload-part') {
    // PHP CLI has no multipart SAPI. Exercise the same file decoder and seed the owner-bound source.
    // The Apache matrix separately exercises the shipping HTTP upload endpoint.
    if (!RPI_REST::authorize($request) || $route !== 'upload') throw new RuntimeException('Unauthorized fixture upload.');
    $path = tempnam(sys_get_temp_dir(), 'rpi-source-');
    try {
        file_put_contents($path, base64_decode($file, true));
        $response=RPI_REST::read_upload($path,$name,$query['delimiter']??',',$query['worksheet']??'',$query['header_row']??1);
        $reply=[200,$response];
    } catch (RuntimeException $error) {
        $status=$error->getCode();
        $reply=[in_array($status,[403,404,409,410,503],true) ? $status : 400,['message'=>$error->getMessage()]];
    } finally { unlink($path); }
} else {
    if ($route==='upload-part' && $file!==null) {
        $request->set_header('content-type','application/octet-stream');
        $request->set_body(base64_decode($file,true));
    } elseif ($json !== null) {
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode($json));
    }
    $response = rest_do_request($request);
    $reply = [$response->get_status(), $response->get_data()];
}
echo wp_json_encode($reply);
