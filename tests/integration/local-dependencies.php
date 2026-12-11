<?php
/** Optional three-Pod dependency fixture. The caller owns the transaction and its cleanup. */
if (!defined('WP_CLI') || !WP_CLI || !function_exists('rpi_local_request')) exit;

function rpi_local_sample(array $field, int $index, string $run): string {
    $tag = substr($run, -8) . '-' . $index;
    switch ($field['type']) {
        case 'number':
        case 'currency': return '7';
        case 'boolean': return '1';
        case 'email': return 'qa-' . $tag . '@example.invalid';
        case 'website': return 'https://example.invalid/' . $tag;
        case 'phone': return '202555' . str_pad((string)$index, 4, '0', STR_PAD_LEFT);
        case 'wysiwyg': return '<p>Fixture ' . $tag . '</p>';
        case 'text':
        case 'paragraph': return substr($tag, 0, $field['max_length'] ?: strlen($tag));
        default: throw new RuntimeException('No native fixture for the selected field type.');
    }
}

function rpi_local_dependencies(array $types, string $run): array {
    rpi_local_expect(count(array_unique($types)) === 3, 'Choose three distinct Pods in dependency order.');
    $parents = $ids = [];
    $totals = ['updates'=>0,'creates'=>0,'native_values'=>0,'relationships'=>0];
    foreach ($types as $phase=>$type) {
        $fields = array_filter(RPI_Engine::schema($type), static fn($f) => $f['group'] === 'Pods' && $f['supported']);
        $size = [6,10,80][$phase];
        $rows = [];
        for ($i = 0; $i < $size; $i++) {
            $slug = $run . '-' . $phase . '-' . $i;
            $row = ['post_name'=>$slug,'post_title'=>'Fixture ' . $slug];
            foreach ($fields as $key=>$field) {
                if ($field['type'] !== 'pick') {
                    $row[$key] = rpi_local_sample($field, $i, $run);
                    continue;
                }
                $available = $parents[$field['target']] ?? [];
                rpi_local_expect($available && in_array('draft', $field['target_statuses'], true),
                    'A configured relationship needs an earlier parent type and permission to select draft parents.');
                $row[$key] = $available[$i % count($available)];
            }
            if ($phase === 0) {
                rpi_local_expect(!RPI_Engine::matches($type, $slug), 'An existing post used a synthetic fixture slug.');
                $id = wp_insert_post(['post_type'=>$type,'post_status'=>'draft','post_name'=>$slug,
                    'post_title'=>'Seed ' . $slug,'post_content'=>'Protected fixture body'], true);
                rpi_local_expect(is_int($id) && $id > 0, 'Could not seed a synthetic existing parent.');
                update_post_meta($id, '_elementor_data', '[{"id":"seed"}]');
                update_post_meta($id, 'rpi_fixture_unmapped', 'retain');
                $ids[$slug] = $id;
            }
            $rows[] = $row;
        }

        $headers = array_keys($rows[0]);
        $temp = tempnam(sys_get_temp_dir(), 'rpi-qa-');
        rpi_local_expect($temp !== false, 'Could not allocate a synthetic CSV.');
        try {
            $handle = fopen($temp, 'wb');
            if (!$handle) throw new RuntimeException('Could not open the synthetic CSV.');
            try {
                fputcsv($handle, $headers, ',', '"', '');
                foreach ($rows as $row) fputcsv($handle, $row, ',', '"', '');
            } finally { fclose($handle); }
            $csv = RPI_CSV::parse($temp, ',');
        } finally { wp_delete_file($temp); }
        $source = bin2hex(random_bytes(20));
        rpi_local_expect(set_transient(RPI_Journal::key($source), ['kind'=>'csv','csv'=>$csv], HOUR_IN_SECONDS), 'Could not store the synthetic source.');
        $config = ['source'=>$source,'pod'=>$type,'mapping'=>array_combine($headers,$headers),
            'options'=>['mode'=>$phase === 0 ? 'update' : 'create','match_by'=>'post_name']];
        $review = rpi_local_request('preflight', $config);
        if ($review['blocked'] || $review['counts'][$phase === 0 ? 'update' : 'create'] !== $size) {
            $failed = array_filter($review['rows'], static fn($row) => !empty($row['errors']));
            $first = $failed ? reset($failed)['errors'][0] : 'Unexpected plan counts.';
            throw new RuntimeException('Synthetic review at stage ' . ($phase+1) . ': ' . $first);
        }
        foreach ($review['rows'] as $row) {
            rpi_local_expect($phase === 0 ? $row['id'] === $ids[$row['slug']] : !$row['id'], 'Review targeted an unexpected existing record.');
        }
        $plan = rpi_local_request('preflight', $config + ['review_hash'=>$review['review_hash']]);
        foreach ($rows as $cursor=>$row) {
            $state = rpi_local_request('execute', ['token'=>$plan['token'],'cursor'=>$cursor,'confirm'=>true]);
            $result = $state['results'][$cursor];
            rpi_local_expect($result['status'] === ($phase === 0 ? 'updated' : 'created'),
                'Synthetic write at stage ' . ($phase+1) . ': ' . ($result['message'] ?? 'Missing receipt.'));
            $slug = $row['post_name'];
            $id = $result['id'];
            rpi_local_expect($id && get_post_type($id) === $type && get_post_status($id) === 'draft' &&
                get_post_field('post_name',$id,'raw') === $slug && get_post_field('post_title',$id,'raw') === $row['post_title'],
                'Draft identity differs after the synthetic write.');
            if ($phase === 0) {
                rpi_local_expect($id === $ids[$slug] && get_post_field('post_content',$id,'raw') === 'Protected fixture body' &&
                    get_post_meta($id,'_elementor_data',true) === '[{"id":"seed"}]' && get_post_meta($id,'rpi_fixture_unmapped',true) === 'retain',
                    'The synthetic parent identity or protected values changed.');
            }
            $ids[$slug] = $id;
            $parents[$type][] = $slug;
            $totals[$phase === 0 ? 'updates' : 'creates']++;
        }
        rpi_local_expect($state['done'] && $state['cursor'] === $size, 'Job did not acknowledge all fixture rows.');
        foreach ($rows as $row) {
            $id = $ids[$row['post_name']];
            clean_post_cache($id);
            $pod = pods($type,$id);
            foreach ($fields as $key=>$field) {
                if ($field['type'] === 'pick') {
                    $related = $pod->field(['name'=>$key,'output'=>'ids','raw'=>true]);
                    rpi_local_expect(array_map('intval',(array)$related) === [$ids[$row[$key]]], 'Native relationship read-back differs.');
                    $totals['relationships']++;
                } else {
                    $actual = $pod->raw($key);
                    $exact = in_array($field['type'], ['number','currency'], true) ?
                        is_scalar($actual) && preg_match('/^7(?:\.0+)?$/D', (string)$actual) : (string)$actual === $row[$key];
                    rpi_local_expect($exact, 'Native value differs for synthetic ' . $field['type'] . ' field ' . $key . '.');
                }
                $totals['native_values']++;
            }
        }
    }
    rpi_local_expect($totals['relationships'] === 160, 'Expected two verified parent IDs per localized record.');
    return $totals;
}
