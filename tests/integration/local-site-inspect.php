<?php
/**
 * Site Shell: wp --user=<admin-id> eval-file /path/to/local-site-inspect.php type_one type_two
 * Prints aggregate evidence only. This probe never calls stage, execute, restore, insert or save.
 */
if (!defined('WP_CLI') || !WP_CLI || PHP_SAPI !== 'cli') exit;
$site_host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
if (!in_array($site_host, ['localhost', '127.0.0.1', '::1'], true) && !str_ends_with($site_host, '.local')) {
    WP_CLI::error('Run in the Site Shell of the authorized local clone.');
}
if (!$args || !current_user_can('manage_options') || !class_exists('RPI_Engine') || !defined('PODS_VERSION')) {
    WP_CLI::error('Select a local administrator with --user and provide the Pod machine names. Activate Pods and Redux Pods Importer first.');
}

// Enforce read-only access on the current LocalWP connection, including plugin hooks and cold caches.
global $wpdb;
if ($wpdb->query('START TRANSACTION READ ONLY') === false) WP_CLI::error('Could not start a read-only database transaction.');
register_shutdown_function(static function () use ($wpdb) { $wpdb->query('ROLLBACK'); });

$destinations = array_column(RPI_Engine::discover(), 'name');
$report = ['wordpress'=>get_bloginfo('version'), 'pods'=>PODS_VERSION, 'importer'=>RPI_VERSION, 'destinations'=>[]];
foreach (array_unique($args) as $name) {
    if (!in_array($name, $destinations, true)) WP_CLI::error('A requested Pod is unavailable for this administrator.');
    $schema = RPI_Engine::schema($name);
    $pod_definition = pods_api()->load_pod(['name'=>$name]);
    $configured = $pod_definition->get_fields();
    $descriptor_count = 0;
    $supported = [];
    foreach ($schema as $key => $field) {
        if ($field['group'] !== 'Pods') continue;
        $descriptor_count++;
        if (!empty($field['supported'])) $supported[$key] = $field;
    }
    $result = ['configured_fields'=>count($configured), 'exposed_fields'=>$descriptor_count, 'supported_fields'=>count($supported),
        'groups'=>count($pod_definition->get_groups()), 'records'=>0, 'scalar_reads'=>0, 'relationship_ids'=>0,
        'invalid_targets'=>0, 'identity_matched'=>0, 'blocked_review_rows'=>0];
    $page = 1;
    do {
        $ids = get_posts(['post_type'=>$name,'post_status'=>RPI_Engine::EDITABLE_STATUSES,'fields'=>'ids',
            'posts_per_page'=>100,'paged'=>$page++,'orderby'=>'ID','order'=>'ASC','suppress_filters'=>false]);
        $rows = [];
        foreach ($ids as $id) {
            if (!current_user_can('edit_post', $id)) WP_CLI::error('The selected administrator cannot inspect every target.');
            $record = pods($name, $id);
            if (!$record || (int) $record->id() !== (int) $id) WP_CLI::error('Native Pods record identity failed.');
            $result['records']++;
            foreach ($supported as $key => $field) {
                if ($field['type'] !== 'pick') {
                    $record->raw($key);
                    $result['scalar_reads']++;
                    continue;
                }
                $related = $record->field(['name'=>$key,'output'=>'ids','raw'=>true]);
                foreach ((array) $related as $related_id) {
                    if ($related_id === null || $related_id === '' || $related_id === false || $related_id === 0 || $related_id === '0') continue;
                    $result['relationship_ids']++;
                    $parent = is_numeric($related_id) ? get_post((int)$related_id) : null;
                    if (!$parent || $parent->post_type !== $field['target'] || !in_array($parent->post_status,$field['target_statuses'],true)) {
                        $result['invalid_targets']++;
                    }
                }
            }
            $rows[] = ['id'=>(string)$id, 'title'=>'Local import verification'];
        }
        if ($rows) {
            $plan = RPI_Engine::plan($name, ['headers'=>['id','title'],'rows'=>$rows],
                ['post_id'=>'id','post_title'=>'title'], ['mode'=>'update','match_by'=>'post_id']);
            foreach ($plan as $index => $row) {
                if ($row['errors']) $result['blocked_review_rows']++;
                if ($row['id'] === (int)$rows[$index]['id'] && in_array($row['action'], ['update','skip'], true)) $result['identity_matched']++;
            }
        }
    } while (count($ids) === 100);
    $report['destinations'][$name] = $result;
}
WP_CLI::line(wp_json_encode($report, JSON_PRETTY_PRINT));
foreach ($report['destinations'] as $result) {
    if ($result['invalid_targets'] || $result['blocked_review_rows'] || $result['identity_matched'] !== $result['records']) {
        WP_CLI::error('The local inspection found an invalid relationship, a blocked review or a record identity mismatch. Inspect the aggregate results.');
    }
}
