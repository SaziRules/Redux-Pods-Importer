<?php
/** Run in a LocalWP Site Shell with a local admin and an explicitly selected writable Pod. */
if (!defined('WP_CLI') || !WP_CLI || PHP_SAPI !== 'cli') exit;
global $wpdb;
$host = wp_parse_url(home_url(), PHP_URL_HOST);
if (!is_string($host) || !str_ends_with($host, '.local') || wp_using_ext_object_cache() ||
    !current_user_can('manage_options') || !class_exists('RPI_REST') || !in_array(count($args), [1,3], true)) {
    WP_CLI::error('Use a signed-in local administrator, an active importer, a local object cache and one Pod or three dependency-ordered Pods.');
}
$type = $args[0];
$tables = $wpdb->get_results('SHOW TABLE STATUS');
if (!$tables || array_filter($tables, static fn($t) => $t->Engine !== null && strcasecmp($t->Engine, 'InnoDB') !== 0)) {
    WP_CLI::error('This transaction test requires InnoDB tables.');
}
function rpi_local_expect($ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function rpi_local_request(string $route, array $data): array {
    $request = new WP_REST_Request('POST', '/redux-importer/v1/' . $route);
    $request->set_header('Content-Type', 'application/json');
    $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    $request->set_body(wp_json_encode($data));
    $response = rest_get_server()->dispatch($request);
    rpi_local_expect($response->get_status() === 200, 'The ' . $route . ' endpoint returned HTTP ' . $response->get_status() . '.');
    return $response->get_data();
}

// Retain all changes on one connection. Reject schema/transaction commands issued by other hooks.
if ($wpdb->query('START TRANSACTION') === false) WP_CLI::error('Cannot start the local test transaction.');
$guard = static function ($sql) {
    if (!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql)) {
        throw new RuntimeException('A site hook requested an operation outside this transaction test.');
    }
    return $sql;
};
add_filter('query', $guard, PHP_INT_MAX);
add_filter('pre_http_request', static fn() => new WP_Error('rpi_local', 'External requests are disabled during the local test.'), PHP_INT_MAX);
add_filter('pre_wp_mail', '__return_false', PHP_INT_MAX);
$slug = 'rpi-qa-' . wp_generate_uuid4();
$id = 0;
$error = '';
try {
    $schema = RPI_Engine::schema($type);
    $eligible = array_filter($schema, static fn($f) => $f['group'] === 'Pods' && $f['supported'] &&
        $f['type'] === 'text' && !$f['unique'] && (!$f['max_length'] || $f['max_length'] >= 12));
    $key = array_key_first($eligible);
    rpi_local_expect($key && !RPI_Engine::matches($type, $slug), 'This Pod needs an ordinary writable text field and an unused fixture identity.');
    $id = wp_insert_post(['post_type'=>$type, 'post_status'=>'draft', 'post_name'=>$slug, 'post_title'=>$slug,
        'post_content'=>'Synthetic protected body'], true);
    rpi_local_expect(!is_wp_error($id) && $id > 0 && get_post_field('post_name', $id, 'raw') === $slug, 'Cannot seed a synthetic draft.');
    update_post_meta($id, '_elementor_data', '[{"id":"fixture"}]');
    update_post_meta($id, 'rpi_fixture_unmapped', 'keep');
    $saved = pods($type, $id)->save([$key=>'before'], null, $id, ['allow_custom_fields'=>false]);
    rpi_local_expect(is_numeric($saved) && (int)$saved === $id, 'Cannot seed the synthetic Pods value.');
    $source = bin2hex(random_bytes(20));
    $csv = ['headers'=>['id','value'], 'rows'=>[['id'=>(string)$id, 'value'=>'after']]];
    rpi_local_expect(set_transient(RPI_Journal::key($source), ['kind'=>'csv','csv'=>$csv], HOUR_IN_SECONDS), 'Cannot save the fixture source.');
    $config = ['source'=>$source, 'pod'=>$type, 'mapping'=>['post_id'=>'id', $key=>'value'],
        'options'=>['mode'=>'update','match_by'=>'post_id']];
    rest_get_server(); // Register third-party routes before measuring the preview itself.
    $mutations = 0;
    $count = static function ($sql) use (&$mutations) {
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql)) $mutations++;
        return $sql;
    };
    add_filter('query', $count, PHP_INT_MAX);
    try {
        $review = rpi_local_request('preflight', $config);
    } finally {
        remove_filter('query', $count, PHP_INT_MAX);
    }
    rpi_local_expect(!$mutations && !$review['blocked'] && !$review['live'] && !isset($review['token']) &&
        $review['counts']['update'] === 1 && $review['rows'][0]['id'] === $id,
        'The synthetic draft could not pass a write-free update review. Required fields or site hooks may need a dedicated fixture.');
    $approved = rpi_local_request('preflight', $config + ['review_hash'=>$review['review_hash']]);
    $exec = ['token'=>$approved['token'], 'cursor'=>0, 'confirm'=>true];
    $state = rpi_local_request('execute', $exec);
    rpi_local_expect($state['done'] && $state['results'][0]['status'] === 'updated' &&
        $state['results'][0]['id'] === $id && pods($type, $id)->raw($key) === 'after', 'Native update or read-back failed.');
    $replay = rpi_local_request('execute', $exec);
    rpi_local_expect($replay['cursor'] === 1 && $replay['results'] === $state['results'], 'Retry changed the receipt.');
    rpi_local_request('rollback', ['token'=>$exec['token'], 'row'=>2, 'confirm'=>true]);
    clean_post_cache($id);
    rpi_local_expect(pods($type, $id)->raw($key) === 'before' && get_post_status($id) === 'draft' &&
        get_post_field('post_name', $id, 'raw') === $slug && get_post_field('post_content', $id, 'raw') === 'Synthetic protected body' &&
        get_post_meta($id, '_elementor_data', true) === '[{"id":"fixture"}]' && get_post_meta($id, 'rpi_fixture_unmapped', true) === 'keep',
        'The restored value or protected fixture data differs.');
    if (count($args) === 3) {
        $checkout = dirname((new ReflectionClass(RPI_Engine::class))->getFileName(), 2);
        require $checkout . '/tests/integration/local-dependencies.php';
        $bulk = rpi_local_dependencies($args, $slug);
    }
} catch (Throwable $problem) {
    $error = $problem->getMessage();
} finally {
    remove_filter('query', $guard, PHP_INT_MAX);
    if ($wpdb->query('ROLLBACK') === false) WP_CLI::error('The database could not confirm transaction rollback.');
}
$left = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $wpdb->posts WHERE post_name LIKE %s", $wpdb->esc_like($slug) . '%'));
if ((string)$left !== '0') WP_CLI::error('The fixture cleanup check failed.');
if ($error !== '') WP_CLI::error($error);
WP_CLI::success('Synthetic draft: signed review with zero mutation queries, native Pods update/read-back, cursor replay, verified restore and preserved layout metadata. Transaction rolled back; fixture count 0.');
if (isset($bulk)) WP_CLI::line('Dependency fixture: ' . wp_json_encode($bulk));
