<?php
if (!defined('ABSPATH')) exit;

require_once __DIR__.'/reference-storage.php';

/** Compare a terminal import's private receipts with the fields WordPress serves now. */
final class RPI_Receipt_Audit {
    public static function page(string $token, int $offset, int $limit): array {
        if (!current_user_can('manage_options')) throw new RuntimeException('An authorized administrator is required.', 403);
        if ($offset < 0 || $limit < 1 || $limit > 100) throw new RuntimeException('Choose a nonnegative offset and a page size from 1 to 100.');
        $job = RPI_Journal::require_job($token);
        if (!in_array($job['status'], ['completed','stopped'], true)) throw new RuntimeException('Complete or stop the import before auditing its receipts.', 409);
        return RPI_Schema::read_only(static function () use ($token, $job, $offset, $limit) {
            $type = $job['pod'];
            $schema = RPI_Engine::schema($type);
            $schema_hash = hash('sha256', serialize($schema));
            $rows = [];
            $layouts = [];
            foreach (RPI_Journal::results($job, $offset, $limit) as $receipt) {
                $result = ['row'=>$receipt['row'], 'receipt'=>$receipt['status']];
                if ($receipt['status'] === 'skipped') $check = ['status'=>'skipped'];
                elseif ($receipt['status'] === 'error' && empty($receipt['partial_recovery'])) $check = ['status'=>'unverified','reason'=>'The import recorded an error for this row.'];
                else {
                    try {
                        $snapshot = RPI_Journal::snapshot($token, $receipt['row']);
                        $check = self::check($type, $schema, $schema_hash, $receipt, $snapshot, $layouts);
                    } catch (RuntimeException $error) {
                        $check = ['status'=>'unverified', 'reason'=>$error->getMessage()];
                    }
                }
                $rows[] = $result + $check;
            }
            return ['pod'=>$type, 'job_status'=>$job['status'], 'committed'=>$job['cursor'], 'planned'=>$job['total'], 'rows'=>$rows];
        });
    }

    private static function check(string $type, array $schema, string $schema_hash, array $receipt, array $snapshot, array &$layouts): array {
        $id = (int)$receipt['id'];
        $created = $receipt['status'] === 'created';
        $restored = !empty($receipt['rolled_back']);
        $aborted = in_array($receipt['status'], ['aborted','error'], true) && $restored && !empty($receipt['partial_recovery']);
        if ((!$created && !$aborted && $receipt['status'] !== 'updated') || !$id || (int)($snapshot['record_id'] ?? 0) !== $id ||
            ($created ? (int)$snapshot['id'] !== 0 : (int)$snapshot['id'] !== $id) || $snapshot['slug'] !== $receipt['slug']) {
            throw new RuntimeException('The receipt and its saved identity differ.');
        }
        $post = get_post($id);
        if (!$post) return ['status'=>'different', 'reason'=>'The original WordPress record is missing.'];
        if (!current_user_can('edit_post',$id)) throw new RuntimeException('Permission to inspect the original record is required.',403);
        if ($post->post_type !== $type) return ['status'=>'different','reason'=>'The WordPress post type changed.'];
        if ($created && $restored) {
            if (empty($snapshot['created_draft'])) throw new RuntimeException('Original draft fingerprints are unavailable.');
            RPI_Draft_Recovery::check($type, $snapshot, true);
            return ['status'=>'matched','post_id'=>$id,'basis'=>'verified draft in Trash'];
        }
        if ($post->post_name !== $snapshot['slug'] || $post->post_status !== $snapshot['status']) {
            return ['status'=>'different','post_id'=>$id,'reason'=>'The original post slug or publication status changed.'];
        }
        $image = $restored ? 'before' : 'after';
        $expected = $snapshot[$image] ?? null;
        if (!is_array($expected)) throw new RuntimeException('The recorded field values are unavailable.');
        $item = [];
        foreach (['core'=>'Core', 'data'=>'Pods', 'seo'=>'SEO'] as $bucket=>$group) {
            $keys = $snapshot['fields'][$bucket] ?? null;
            if (!is_array($keys)) throw new RuntimeException('Incomplete field list in the original snapshot.');
            foreach ($keys as $key) {
                $field = $schema[$key] ?? null;
                if (!$field || $field['group'] !== $group || !($field['supported'] ?? true) || !array_key_exists($key,$expected)) {
                    throw new RuntimeException('A recorded field is unavailable under the current schema or permissions.');
                }
            }
            $item[$bucket] = array_fill_keys($keys,true);
        }
        $values = RPI_Engine::values($type, $id, $item, $schema);
        if (array_diff_key($expected, $values)) throw new RuntimeException('The original snapshot contains additional unclassified fields.');
        $physical = $snapshot[$image.'_storage'] ?? null;
        $actual_storage = is_array($physical) ? RPI_Engine::storage($id, $item, $schema) : null;
        if ($actual_storage !== null && (array_diff_key($actual_storage,$physical) || array_diff_key($physical,$actual_storage))) {
            throw new RuntimeException('The original storage snapshot does not cover the same fields.');
        }
        $differences = [];
        $reference_storage = [];
        foreach ($values as $key=>$value) {
            if ($value !== $expected[$key]) $differences[$key][] = 'field value';
            if ($actual_storage !== null && array_key_exists($key,$actual_storage) && $actual_storage[$key] !== $physical[$key]) {
                $differences[$key][] = 'metadata storage';
            }
            if (RPI_Engine::is_reference($schema[$key])) {
                $layouts[$key] ??= RPI_Reference_Storage::layout($type, $key);
                $storage = RPI_Reference_Storage::compare($layouts[$key], $id, $key, $expected[$key]);
                $reference_storage[$key] = $storage['checked'];
                foreach ($storage['different'] as $reason) $differences[$key][] = $reason;
                // Pods can hide a trashed target in its native getter. Check the recorded IDs independently.
                $references = ['recorded'=>$expected[$key]];
                if ($value !== $expected[$key]) $references['current'] = $value;
                foreach ($references as $origin=>$selection) {
                    if (!$selection) continue;
                    try {
                        $ids = RPI_Engine::relationship($schema[$key], implode('|',(array)$selection), '|');
                        if ($ids !== $selection) $differences[$key][] = $origin.' reference identity';
                    } catch (RuntimeException $error) {
                        $differences[$key][] = $origin.' reference unavailable';
                    }
                }
            }
        }
        $same_schema = ($snapshot['schema_hash'] ?? '') === $schema_hash;
        return ['status'=>$differences ? 'different' : ($same_schema ? 'matched' : 'schema_changed'),
            'post_id'=>$id, 'basis'=>$image, 'fields_checked'=>count($values), 'storage_checked'=>$actual_storage !== null,
            'schema_matches'=>$same_schema, 'differences'=>$differences, 'reference_storage'=>$reference_storage,
            'seo_index_notice'=>RPI_SEO_Index::receipt('', $id, array_keys($item['seo']), $post->post_status)];
    }
}
