<?php
if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/draft-recovery.php';
require_once __DIR__ . '/partial-recovery.php';
require_once __DIR__ . '/reference-storage.php';

/** Restores the logical values of mapped fields on existing records, under the importer lock. */
final class RPI_Recovery {
    public static function capture(string $type, array $item): array {
        $fields = ['core' => $item['core'], 'data' => $item['data'], 'seo' => $item['seo']];
        if ($item['id'] && !current_user_can('edit_post', $item['id'])) throw new RuntimeException('Edit permission required.', 403);
        $before = $item['id'] ? RPI_Engine::values($type, $item['id'], $item) : [];
        foreach ($before as $key => $value) {
            if ($value !== $item['changes'][$key]['before']) throw new RuntimeException('Record changed before checkpoint. Run preflight again.', 409);
        }
        $schema = $item['id'] ? RPI_Engine::schema($type) : [];
        $storage = $item['id'] ? RPI_Engine::storage($item['id'],$item,$schema) : [];
        $layouts = $item['id'] ? RPI_Reference_Storage::checkpoint($type,$item['id'],$item['data'],$schema,$before,$item['reference_layouts'] ?? null) : [];
        if (isset($item['before_storage']) && $storage!==$item['before_storage']) throw new RuntimeException('Field storage changed after review.',409);
        $expected = [];
        foreach ($item['changes'] as $key=>$change) $expected[$key] = $change['after'];
        ksort($expected);
        $snapshot = [
            'expected_after'=>$expected,'before_storage'=>$storage,
            'id' => $item['id'], 'record_id' => $item['id'], 'slug' => $item['slug'], 'status' => $item['status'] ?? null,
            'schema_hash' => $item['schema_hash'] ?? null, 'before' => $before,
            'intended' => $fields['core'] + $fields['data'] + $fields['seo'], 'after' => null,
            'fields' => array_map('array_keys', $fields),
        ];
        if ($layouts) $snapshot['reference_layouts'] = $layouts;
        if ($item['action'] === 'create') $snapshot['creation'] = ['uuid'=>wp_generate_uuid4()];
        return $snapshot;
    }

    public static function supported(array $snap, array $schema): bool {
        if (!$snap['id'] || !$snap['intended'] || $snap['after'] === null) return false;
        foreach ($snap['fields'] as $group => $keys) {
            foreach ($keys as $key) {
                $field = $schema[$key] ?? null;
                if (!$field || ($field['supported'] ?? true) === false || !array_key_exists($key, $snap['before'])) return false;
                if ($group === 'core') {
                    if (!in_array($key, ['post_title', 'post_excerpt'], true)) return false;
                } else {
                    if (!empty($field['unique']) || ($group==='data' && !in_array($field['type'],
                        ['text','paragraph','wysiwyg','website','email','phone','number','currency','boolean','pick','file'],true))) return false;
                    $before = $snap['before'][$key];
                    if (isset($snap['after_storage'],$snap['before_storage'])) {
                        if (!RPI_Engine::is_reference($field) && (!array_key_exists($key,$snap['before_storage']) || !array_key_exists($key,$snap['after_storage']))) return false;
                        if (!empty($field['required']) && ($before==='' || $before===[] || (RPI_Engine::is_reference($field) && !$before)
                            || ($field['type']==='boolean' && ($field['yes_required'] ?? true) && !$before))) return false;
                    } else {
                        if (!is_string($before) || $before==='') return false;
                        if ($group==='data' && !in_array($field['type'],['text','paragraph','wysiwyg','website','email','phone'],true)) return false;
                    }
                    if ($group === 'seo' && $field['group'] !== 'SEO') return false;
                }
            }
        }
        return true;
    }

    public static function identity(string $type, array $snap): void {
        $post = get_post($snap['id']);
        if (!$post || $post->post_type !== $type || $post->post_name !== $snap['slug'] || $post->post_status !== $snap['status']) {
            throw new RuntimeException('Post identity or status has changed. Review the snapshot manually.', 409);
        }
    }

    public static function receipt_snapshot(string $token,array $receipt): array {
        $snapshot=RPI_Journal::snapshot($token,$receipt['row']);
        $created = $receipt['status'] === 'created' && empty($snapshot['id']) && !empty($snapshot['created_draft']);
        $id = $created ? $snapshot['record_id'] : $snapshot['id'];
        if (!$id || (int)$id!==(int)$receipt['id'] || $snapshot['slug']!==$receipt['slug'] || (!$created && $receipt['status'] !== 'updated')) {
            throw new RuntimeException('The stored snapshot differs from this receipt. Inspect the record individually.',409);
        }
        return $snapshot;
    }

    public static function verify_outcome(string $type,array $snapshot,bool $allow_live): array {
        $id = $snapshot['record_id'] ?? $snapshot['id'];
        if (!$id || empty($snapshot['expected_after']) || !isset($snapshot['before_storage'])) {
            throw new RuntimeException('A saved native identity and reviewed values are required.',409);
        }
        self::identity($type, ['id'=>$id] + $snapshot);
        if (!current_user_can('edit_post',$id)) throw new RuntimeException('Edit permission required.',403);
        if (!$snapshot['id']) RPI_Draft_Recovery::verify_identity($type,$snapshot);
        if (in_array($snapshot['status'],RPI_Engine::LIVE_STATUSES,true) && !$allow_live) throw new RuntimeException('Confirm inspection of this live update.',403);
        $schema = RPI_Engine::schema($type);
        if (hash('sha256',serialize($schema))!==$snapshot['schema_hash']) throw new RuntimeException('The reviewed schema has changed.',409);
        $item = [];
        foreach ($snapshot['fields'] as $group=>$keys) $item[$group] = array_fill_keys($keys,true);
        $values = RPI_Engine::values($type,$id,$item,$schema);
        if ($values!==$snapshot['expected_after']) throw new RuntimeException('Some mapped values differ from the reviewed outcome. Inspect the partial record.',409);
        $storage = RPI_Engine::storage($id,$item,$schema);
        if (isset($snapshot['after_storage']) && $storage!==$snapshot['after_storage']) throw new RuntimeException('Physical field storage changed after the saved verification.',409);
        $layouts = RPI_Reference_Storage::checkpoint($type,$id,$item['data'],$schema,$values,$snapshot['reference_layouts'] ?? null);
        if ($layouts && !$snapshot['id']) $snapshot['reference_layouts'] = $layouts;
        $snapshot['after'] = $values;
        $snapshot['after_storage'] = $storage;
        return $snapshot;
    }

    /** All validation happens before the recovery write-intent checkpoint. */
    public static function prepare(string $type, array $snap, bool $allow_live, bool $verify_restored = false, ?array $schema = null): array {
        $schema ??= RPI_Engine::schema($type);
        if (hash('sha256', serialize($schema)) !== $snap['schema_hash'] || !self::supported($snap, $schema)) {
            throw new RuntimeException('Schema changed or the row needs manual recovery.', 409);
        }
        self::identity($type, $snap);
        if (!current_user_can('edit_post', $snap['id'])) throw new RuntimeException('Edit permission required.', 403);
        if (in_array($snap['status'], RPI_Engine::LIVE_STATUSES, true) && !$allow_live) {
            throw new RuntimeException('Confirm rollback of this live record.', 403);
        }
        $restore = [];
        foreach ($snap['fields'] as $group => $keys) {
            $restore[$group] = array_intersect_key($snap['before'], array_flip($keys));
        }
        $current = RPI_Engine::values($type, $snap['id'], $restore, $schema);
        if ($verify_restored && $current !== $snap['before']) {
            throw new RuntimeException('Current values differ from the before image. Inspect the record before reconciling the rollback.', 409);
        }
        if (!$verify_restored && $current !== $snap['after']) {
            throw new RuntimeException('Mapped values changed since import. Review the snapshot manually.', 409);
        }
        RPI_Reference_Storage::checkpoint($type,$snap['id'],$restore['data'],$schema,$current,$snap['reference_layouts'] ?? null);
        if (isset($snap['after_storage'])) {
            $physical = RPI_Engine::storage($snap['id'],$restore,$schema);
            if ($physical!==$snap[$verify_restored?'before_storage':'after_storage']) throw new RuntimeException('Mapped metadata storage changed. Inspect the snapshot.',409);
            foreach ($restore['data'] as $key=>$value) {
                $field = $schema[$key];
                if (RPI_Engine::is_reference($field)) {
                    if ($value && RPI_Engine::relationship($field,implode('|',(array)$value),'|')!==$value) throw new RuntimeException('Original relationship targets changed.',409);
                } elseif ($snap['before_storage'][$key]===null) {
                    $restore['data'][$key] = null;
                } elseif (isset($snap['before_storage'][$key]['literal'])) {
                    $restore['data'][$key] = $snap['before_storage'][$key]['literal'];
                }
            }
        }
        return $restore;
    }

    public static function restore(string $type, array $snap, array $restore): void {
        $id = $snap['id'];
        RPI_Post_Identity::preserve($id, static function () use ($id, $type, $restore, $snap) {
            if ($restore['data']) {
                $saved = pods($type, $id)->save($restore['data'], null, $id, ['allow_custom_fields'=>false]);
                if (is_wp_error($saved) || !is_numeric($saved) || (int)$saved !== $id) {
                    throw new RuntimeException('Pods could not restore all mapped fields.');
                }
            }
            if ($restore['core'] || $restore['seo']) {
                $seo = $restore['seo'];
                foreach ($seo as $key=>$value) {
                    if (isset($snap['before_storage']) && array_key_exists($key,$snap['before_storage']) && $snap['before_storage'][$key]===null) {
                        delete_post_meta($id,RPI_Engine::seo_meta_key($key));
                        unset($seo[$key]);
                    }
                }
                if ($restore['core'] || $seo) {
                    $saved = wp_update_post(wp_slash(['ID' => $id] + RPI_Engine::post_fields($restore['core'],$seo)), true);
                    if (is_wp_error($saved) || (int)$saved !== $id) throw new RuntimeException('WordPress could not restore the core fields.');
                }
            }
        });
        self::identity($type, $snap);
        $all_fields = array_map(static fn($keys) => array_fill_keys($keys, true), $snap['fields']);
        $schema = RPI_Engine::schema($type);
        $values = RPI_Engine::values($type,$id,$all_fields,$schema);
        RPI_Reference_Storage::checkpoint($type,$id,$all_fields['data'],$schema,$values,$snap['reference_layouts'] ?? null);
        if ($values !== $snap['before'] ||
            (isset($snap['after_storage']) && RPI_Engine::storage($id,$all_fields,$schema)!==$snap['before_storage'])) {
            throw new RuntimeException('Restored values differ from the saved snapshot.');
        }
    }
}
