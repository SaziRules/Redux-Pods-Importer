<?php
if (!defined('ABSPATH')) exit;

/** Review a mixed native record before restoring only fields still at their approved values. */
final class RPI_Partial_Recovery {
    public static function inspect(array $job, int $row): array {
        $pending = $job['pending'] ?? [];
        $failed = $job['status'] === 'stopped' && !$pending;
        if ($failed || ($pending['operation'] ?? '') === 'failed_update') {
            if ($row !== $job['cursor'] + 1) throw new RuntimeException('Choose the final failed update.', 409);
            $receipt = RPI_Journal::results($job, $row - 2, 1)[0] ?? [];
            if (($receipt['status'] ?? '') !== 'error' || empty($receipt['may_review_recovery']) || !empty($receipt['rolled_back']) ||
                empty($receipt['id']) || $receipt['row'] !== $row) throw new RuntimeException('There is no recorded native update failure for this row.', 409);
            $intent = ['operation'=>'failed_update', 'row'=>$row, 'id'=>$receipt['id'], 'slug'=>$receipt['slug']];
            if ($failed) $pending = $intent;
            else {
                foreach ($intent as $key => $value) {
                    if (($pending[$key] ?? null) !== $value) throw new RuntimeException('The recovery intent differs from the failed receipt.', 409);
                }
            }
        }
        $operation = $pending['operation'] ?? '';
        if ((!$failed && $job['status'] !== 'interrupted') || !in_array($operation, ['import','rollback','failed_update'], true) ||
            ($pending['row'] ?? 0) !== $row || empty($pending['id']) || !empty($pending['trash_draft']) ||
            ($operation === 'import' && $row !== $job['cursor'] + 2)) {
            throw new RuntimeException('Choose the interrupted update of an existing record.', 409);
        }
        $snap = RPI_Journal::snapshot($job['token'], $row);
        $id = $snap['id'];
        if ($id !== $pending['id'] || $id !== $snap['record_id'] || $snap['slug'] !== $pending['slug'] ||
            !isset($snap['expected_after'], $snap['before_storage'])) {
            throw new RuntimeException('The original update checkpoint is incomplete.', 409);
        }
        if (!current_user_can('edit_post', $id)) throw new RuntimeException('Edit permission required.', 403);
        $type = $job['pod'];
        RPI_Recovery::identity($type, $snap);
        $schema = RPI_Engine::schema($type);
        if (hash('sha256', serialize($schema)) !== $snap['schema_hash']) throw new RuntimeException('The reviewed schema changed.', 409);
        $item = array_map(static fn($keys) => array_fill_keys($keys, true), $snap['fields']);
        $values = RPI_Engine::values($type, $id, $item, $schema);
        $physical = RPI_Engine::storage($id, $item, $schema);
        if (array_keys($values) !== array_keys($snap['before']) || array_keys($values) !== array_keys($snap['expected_after']) ||
            array_keys($physical) !== array_keys($snap['before_storage'])) throw new RuntimeException('Incomplete field checkpoint.', 409);

        $states = [];
        $writes = [];
        foreach ($values as $key => $value) {
            $meta = array_key_exists($key, $physical);
            $before = $value === $snap['before'][$key] && (!$meta || $physical[$key] === $snap['before_storage'][$key]);
            $after = $value === $snap['expected_after'][$key];
            if ($after && $meta) {
                // Without a completed after-image, accept only the exact reviewed literal in a single meta row.
                $after = isset($snap['after_storage'])
                    ? array_key_exists($key, $snap['after_storage']) && $physical[$key] === $snap['after_storage'][$key]
                    : ($physical[$key]['digest'] ?? '') === hash('sha256', (string)$snap['intended'][$key]);
            }
            $state = $before ? 'original' : ($after ? 'restore' : 'conflict');
            if (RPI_Engine::is_reference($schema[$key])) {
                if (!isset($snap['reference_layouts'][$key])) $state = 'manual';
                elseif ($state !== 'conflict') {
                    try {
                        RPI_Reference_Storage::checkpoint($type,$id,[$key=>true],$schema,$values,[$key=>$snap['reference_layouts'][$key]]);
                    } catch (RuntimeException $error) {
                        if ($error->getCode() === 503) throw $error;
                        $state = 'conflict';
                    }
                }
            }
            if ($state === 'restore') {
                $fingerprint = hash('sha256', serialize([$value, $physical[$key] ?? null]));
                if (isset($pending['partial_fields']) && ($pending['partial_fields'][$key] ?? '') !== $fingerprint) $state = 'conflict';
                else $writes[$key] = $fingerprint;
            }
            $states[$key] = $state;
        }
        $original = $snap;
        $snap['after'] = $values;
        $snap['after_storage'] = $physical;
        $eligible = !in_array('conflict', $states, true) && !in_array('manual', $states, true) && RPI_Recovery::supported($snap, $schema);
        $restore = [];
        if ($eligible) {
            $all = RPI_Recovery::prepare($type, $snap, true, false, $schema);
            foreach ($all as $group => $fields) $restore[$group] = array_intersect_key($fields, $writes);
        }
        $evidence = hash('sha256', serialize([$original, $operation, $pending['partial_fields'] ?? null, $values, $physical]));
        return compact('pending','states','eligible','writes','restore','snap','evidence');
    }

    public static function signature(string $token, int $row, int $expires, string $evidence): string {
        return hash_hmac('sha256', serialize(['partial-restore-v1',get_current_blog_id(),get_current_user_id(),$token,$row,$expires,$evidence]), wp_salt('nonce'));
    }
}
