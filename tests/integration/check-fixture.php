<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/fixture.php';
define('ABSPATH', __DIR__);
require dirname(__DIR__, 2) . '/includes/engine.php';

$groups = $fields = $records = $parents = 0;
$seen = [];
foreach (rpi_fixture_schemas() as $type => $schema) {
    $rows = rpi_fixture_rows($type, $schema);
    $file = tempnam(sys_get_temp_dir(), 'rpi-fixture');
    try {
        file_put_contents($file, rpi_fixture_csv($rows));
        $csv = RPI_Engine::parse_csv($file);
        if ($csv['rows'] !== $rows) throw new RuntimeException("CSV round trip failed for $type");
    } finally {
        unlink($file);
    }
    $definitions = array_merge(...array_values($schema));
    $mapping = RPI_Engine::auto_map($csv['headers'], $definitions);
    if (count($mapping) !== count($definitions)) throw new RuntimeException("Incomplete mapping for $type");
    foreach ($rows as $row) {
        if (isset($seen[$type][$row['slug']])) throw new RuntimeException('Duplicate generated slug');
        $seen[$type][$row['slug']] = true;
        foreach ($definitions as $field) {
            if ($field['type'] !== 'pick') continue;
            if (!isset($seen[$field['pick_val']][$row[$field['name']]])) throw new RuntimeException('Unknown generated parent');
            $parents++;
        }
    }
    $groups += count($schema);
    $fields += count($definitions);
    $records += count($rows);
    echo "$type: " . count($schema) . " groups, " . count($mapping) . " mappings, " . count($rows) . " rows\n";
}
if ([$groups, $fields, $records, $parents] !== [28, 133, 96, 160]) throw new RuntimeException('Fixture totals changed');
echo "PASS offline CSV round trip and mappings: $groups groups, $fields fields, $records records, $parents parent slugs\n";
