<?php
if (PHP_SAPI !== 'cli') exit;

/** Send an actual cookie-authenticated HTTP request to Apache inside this container. */
function rpi_session(int $user_id): array {
    $expires = time() + HOUR_IN_SECONDS;
    $token = WP_Session_Tokens::get_instance($user_id)->create($expires);
    $cookie = wp_generate_auth_cookie($user_id, $expires, 'logged_in', $token);
    $_COOKIE[LOGGED_IN_COOKIE] = $cookie;
    wp_set_current_user($user_id);
    return ['cookie' => LOGGED_IN_COOKIE . '=' . rawurlencode($cookie), 'nonce' => wp_create_nonce('wp_rest')];
}

function rpi_http(string $path, array $auth, ?array $json = null, ?string $csv = null, array $query = [], string $filename = 'synthetic.csv'): array {
    if (getenv('RPI_DISPOSABLE_SQLITE')) {
        $child = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', __DIR__ . '/sqlite-request.php'], [0=>['pipe','r'], 1=>['pipe','w'], 2=>STDERR], $pipes);
        if (!is_resource($child)) throw new RuntimeException('Cannot start fresh WordPress request.');
        fwrite($pipes[0], json_encode([$path, $auth, $json, $csv === null ? null : base64_encode($csv), $query, $filename], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $body = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($child) !== 0) throw new RuntimeException('WordPress request failed for ' . $path);
        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }
    $url = 'http://127.0.0.1/?' . http_build_query(['rest_route' => '/redux-importer/v1/' . $path] + $query);
    $headers = [];
    if (isset($auth['nonce'])) $headers[] = 'X-WP-Nonce: ' . $auth['nonce'];
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIE => $auth['cookie'] ?? '',
    ]);
    $file = null;
    try {
        if ($path==='upload-part' && $csv!==null) {
            $headers[]='Content-Type: application/octet-stream';
            curl_setopt($curl,CURLOPT_POSTFIELDS,$csv);
        } elseif ($csv !== null) {
            $file = tempnam(sys_get_temp_dir(), 'rpi-http-');
            file_put_contents($file, $csv);
            curl_setopt($curl, CURLOPT_POSTFIELDS, ['file' => new CURLFile($file, 'application/octet-stream', $filename), 'delimiter' => ',']);
        } elseif ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, wp_json_encode($json));
        }
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        $body = curl_exec($curl);
        if ($body === false) throw new RuntimeException(curl_error($curl));
        $response = json_decode($body, true);
        if (!is_array($response)) throw new RuntimeException('Non-JSON response from ' . $path . ': ' . substr($body, 0, 250));
        return [(int)curl_getinfo($curl, CURLINFO_HTTP_CODE), $response];
    } finally {
        curl_close($curl);
        if ($file !== null) unlink($file);
    }
}

function rpi_response(array $result, string $label): array {
    [$code, $payload] = $result;
    if ($code < 200 || $code >= 300) throw new RuntimeException("$label HTTP $code: " . wp_json_encode($payload));
    return $payload;
}

function rpi_review_and_stage(array $owner, array $config): array {
    $review = rpi_response(rpi_http('preflight', $owner, $config + ['preview_only' => true]), 'Preview');
    rpi_expect(!$review['blocked'] && !isset($review['token']) && isset($review['review_hash']), 'Expected an unblocked read-only review.');
    return rpi_response(rpi_http('preflight', $owner, $config + ['review_hash' => $review['review_hash']]), 'Approve review');
}

function rpi_content_digest(): string {
    global $wpdb;
    $tables = [$wpdb->posts => 'ID', $wpdb->postmeta => 'meta_id'];
    $rel = $wpdb->prefix . 'podsrel';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($rel))) === $rel) {
        $tables[$rel] = 'id';
    }
    $hash = hash_init('sha256');
    foreach ($tables as $table => $id) {
        $rows = $wpdb->get_results("SELECT * FROM `$table` ORDER BY `$id`", ARRAY_A);
        rpi_expect($wpdb->last_error === '', "Cannot snapshot $table");
        hash_update($hash, serialize($rows));
    }
    return hash_final($hash);
}

function stream_review(array $auth,array $config): array {
    $proc=proc_open([PHP_BINARY,'-d','display_errors=stderr',__DIR__.'/review-stream.php','serve'],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    fwrite($pipes[0],wp_json_encode([$auth,$config]));
    fclose($pipes[0]);
    $records=[];
    while (($line=fgets($pipes[1]))!==false) $records[]=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    fclose($pipes[1]);
    rpi_expect(proc_close($proc)===0,'WordPress failed to serve the stream.');
    return $records;
}
