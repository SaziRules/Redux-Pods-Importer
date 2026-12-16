<?php
if (!defined('ABSPATH')) exit;

/** Check the ordered target IDs in each storage representation enabled by Pods. */
final class RPI_Reference_Storage {
    public static function layout(string $type, string $key): array {
        $pod = pods_api()->load_pod(['name'=>$type], false);
        $field = $pod && !is_wp_error($pod) ? $pod->get_field($key) : null;
        if (!$field || is_wp_error($field) || !in_array($field['type'], ['pick','file'], true)) throw new RuntimeException('The reference field definition is unavailable.');
        $meta = pods_relationship_meta_storage_enabled($field, $pod);
        $table = pods_podsrel_enabled($field, 'save');
        if (!$meta && !$table) throw new RuntimeException('Pods has no configured reference storage for this field.');
        if ($table && ((int)$pod['id'] < 1 || (int)$field['id'] < 1)) throw new RuntimeException('Pods relationship table IDs are unavailable.');
        return ['meta'=>$meta, 'table'=>$table, 'pod_id'=>(int)$pod['id'], 'field_id'=>(int)$field['id']];
    }

    /** Capture a coherent configuration and ordered selection for every mapped reference. */
    public static function checkpoint(string $type, int $id, array $data, array $schema, array $values, ?array $reviewed = null): array {
        $layouts = [];
        foreach ($data as $key => $_) {
            $field = $schema[$key];
            if (!RPI_Engine::is_reference($field)) continue;
            $layout = self::layout($type, $key);
            if ($reviewed !== null && ($reviewed[$key] ?? null) !== $layout) {
                throw new RuntimeException("Reference storage configuration changed for $key.", 409);
            }
            $selection = $values[$key];
            if ($selection && RPI_Engine::relationship($field, implode('|',(array)$selection), '|') !== $selection) {
                throw new RuntimeException("Reference targets changed for $key.", 409);
            }
            $evidence = self::compare($layout, $id, $key, $selection);
            if ($evidence['different']) throw new RuntimeException("Reference storage disagrees for $key in ".implode(', ', $evidence['different']).'.', 409);
            $layouts[$key] = $layout;
        }
        if ($reviewed !== null && array_diff_key($reviewed,$layouts)) throw new RuntimeException('The mapped reference fields changed.', 409);
        return $layouts;
    }

    private static function ids(array $values): ?array {
        $ids = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !is_string($value)) || (int)$value < 1 || (string)(int)$value !== (string)$value) return null;
            $ids[] = (int)$value;
        }
        return $ids;
    }

    public static function compare(array $layout, int $id, string $key, $selection): array {
        global $wpdb;
        $expected = self::ids($selection ? (array)$selection : []);
        if ($expected === null) throw new RuntimeException('The receipt has an invalid reference selection.');
        $checked = [];
        $different = [];
        if ($layout['meta']) {
            $packed_key = '_pods_'.$key;
            // A single unexpected extra row suffices to disprove agreement. Bound unexpected payloads as well.
            $max_bytes = 128 + 96 * count($expected);
            $rows = $wpdb->get_results($wpdb->prepare("SELECT meta_key, SUBSTRING(meta_value, 1, %d) AS rpi_meta_value
                FROM $wpdb->postmeta WHERE post_id=%d AND meta_key IN (%s,%s) ORDER BY meta_id LIMIT %d",
                $max_bytes+1, $id, $key, $packed_key, count($expected)+2), ARRAY_A);
            if ($wpdb->last_error) throw new RuntimeException('Could not inspect stored reference metadata.', 503);
            $repeated = [];
            $packed = [];
            foreach ($rows as $row) {
                if ($row['meta_key'] === $key) $repeated[] = $row['rpi_meta_value'];
                elseif ($row['meta_key'] === $packed_key) $packed[] = $row['rpi_meta_value'];
                else throw new RuntimeException('A reference metadata key has ambiguous capitalization.');
            }
            $checked[] = 'individual metadata IDs';
            $checked[] = 'packed metadata IDs';
            if (self::ids($repeated) !== $expected) $different[] = 'individual metadata IDs';
            $packed_ids = $packed ? null : [];
            if (count($packed) === 1 && strlen($packed[0]) <= $max_bytes && is_serialized($packed[0]) && str_starts_with($packed[0], 'a:')) {
                $unpacked = @unserialize($packed[0], ['allowed_classes'=>false, 'max_depth'=>2]);
                if (is_array($unpacked) && serialize($unpacked) === $packed[0] && !array_filter(array_keys($unpacked), 'is_string')) {
                    $packed_ids = self::ids($unpacked);
                }
            }
            if ($packed_ids !== $expected) $different[] = 'packed metadata IDs';
        }
        if ($layout['table']) {
            $checked[] = 'Pods relationship table IDs';
            $table = $wpdb->prefix.'podsrel';
            $values = $wpdb->get_col($wpdb->prepare("SELECT related_item_id FROM $table
                WHERE pod_id=%d AND field_id=%d AND item_id=%d ORDER BY weight, id LIMIT %d",
                $layout['pod_id'], $layout['field_id'], $id, count($expected)+1));
            if ($wpdb->last_error) throw new RuntimeException('Could not inspect the Pods relationship table.', 503);
            if (self::ids($values) !== $expected) $different[] = 'Pods relationship table IDs';
        }
        return ['checked'=>$checked, 'different'=>$different];
    }
}
