<?php
// All data is generated. Nothing in this file is used by the distributable plugin.
function rpi_fixture_schemas(): array {
    $schemas = [];
    foreach (['lab_course' => [47, 10], 'lab_campus' => [41, 9], 'lab_offering' => [45, 9]] as $type => [$count, $groups]) {
        $schema = [];
        for ($i = 0; $i < $count; $i++) {
            $name = sprintf('attribute_%02d', $i + 1);
            $field = ['name' => $name, 'label' => 'Attribute ' . ($i + 1), 'type' => 'text'];
            if ($i === 0) {
                $field = ['name' => 'description_html', 'label' => 'Course notes', 'type' => 'wysiwyg'];
            }
            if ($type === 'lab_offering' && $i >= $count - 2) {
                $target = $i === $count - 2 ? 'lab_course' : 'lab_campus';
                $field = [
                    'name' => 'parent_' . substr($target, 4), 'label' => 'Parent ' . substr($target, 4),
                    'type' => 'pick', 'pick_object' => 'post_type', 'pick_val' => $target,
                    'pick_format_type' => 'single', 'pick_format_single' => 'autocomplete', 'pick_post_status' => $target === 'lab_course' ? ['publish', 'draft'] : 'publish,draft',
                ];
            }
            $schema['section_' . (1 + $i % $groups)][$field['name']] = $field;
        }
        $schemas[$type] = $schema;
    }
    return $schemas;
}

function rpi_fixture_rows(string $type, array $groups): array {
    $count = ['lab_course' => 6, 'lab_campus' => 10, 'lab_offering' => 80][$type];
    $fields = array_merge(...array_values($groups));
    $rows = [];
    for ($i = 0; $i < $count; $i++) {
        $slug = substr($type, 4) . '-' . ($i + 1);
        $row = ['slug' => $slug, 'title' => ucfirst(str_replace('-', ' ', $slug)), 'meta_description' => 'Catalogue entry ' . ($i + 1)];
        foreach ($fields as $key => $field) {
            if ($field['type'] === 'pick') {
                $parent_count = $field['pick_val'] === 'lab_course' ? 6 : 10;
                $row[$key] = substr($field['pick_val'], 4) . '-' . (1 + $i % $parent_count);
            } elseif ($field['type'] === 'wysiwyg') {
                $row[$key] = "<p>Résumé, \"lab\"</p>\n<p>Module " . ($i + 1) . '</p>';
            } else {
                $row[$key] = $slug . ' ' . $key;
            }
        }
        $rows[] = $row;
    }
    return $rows;
}

function rpi_fixture_csv(array $rows): string {
    $stream = fopen('php://temp', 'w+b');
    try {
        fputcsv($stream, array_keys($rows[0]), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_values($row), ',', '"', '');
        }
        rewind($stream);
        return stream_get_contents($stream);
    } finally {
        fclose($stream);
    }
}
