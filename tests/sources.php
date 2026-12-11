<?php
// All archives and data are generated locally. No network or WordPress site required.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
require dirname(__DIR__) . '/includes/engine.php';
function source_check(bool $result, string $name): void {
    if (!$result) throw new RuntimeException($name);
    echo "PASS $name\n";
}
function source_rejected(callable $fn, string $name): void {
    try { $fn(); } catch (RuntimeException $error) { source_check(true, $name); return; }
    throw new RuntimeException($name);
}
$file = tempnam(sys_get_temp_dir(), 'rpi-text');
$archive = tempnam(sys_get_temp_dir(), 'rpi-zip');
try {
    $tsv = "\xEF\xBB\xBFslug\tcontent\r\nrecord\t\"<p>A\tB\nC</p>\"\r\n";
    file_put_contents($file, $tsv);
    $source = RPI_CSV::from_upload($file, 'table.TSV', ';');
    source_check($source['delimiter'] === "\t" && $source['csv']['rows'][0]['content'] === "<p>A\tB\nC</p>", 'TSV overrides delimiter and preserves quoted text');
    file_put_contents($file, "slug;title\nrecord;Title\n");
    source_check(RPI_CSV::from_upload($file, 'records.txt', ';')['csv']['rows'][0]['title'] === 'Title', 'TXT uses the selected delimiter');
    source_rejected(fn()=>RPI_CSV::from_upload($file, 'records.xls', ';'), 'Unimplemented formats cannot enter the parser');
    if (class_exists('ZipArchive')) {
        $pack = static function(array $entries) use ($archive) {
            $zip = new ZipArchive();
            if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Fixture archive failed');
            foreach ($entries as $name=>$data) $zip->addFromString($name, $data);
            if (!$zip->close()) throw new RuntimeException('Fixture archive failed');
        };
        $pack(['rows.tsv'=>$tsv]);
        $packed = RPI_CSV::from_upload($archive, 'source.zip', ',');
        source_check($packed['csv'] === $source['csv'] && $packed['member'] === 'rows.tsv', 'Archived TSV yields the same parsed table and member name');
        $pack(['table.csv'=>"id,name\n1,One\n", 'second.csv'=>"id\n2"]);
        source_rejected(fn()=>RPI_CSV::from_upload($archive, 'source.zip', ','), 'Ambiguous multi-file archive rejected');
        $pack(['folder/table.csv'=>"id\nvalue"]);
        source_rejected(fn()=>RPI_CSV::from_upload($archive, 'source.zip', ','), 'Nested archive member rejected');
        $pack(['large.txt'=>str_repeat('x', RPI_Engine::MAX_BYTES+1)]);
        source_rejected(fn()=>RPI_CSV::from_upload($archive, 'source.zip', ','), 'Uncompressed size limit enforced');
        $pack(['rows.csv'=>"id,name\n1,One,Extra\n"]);
        source_rejected(fn()=>RPI_CSV::from_upload($archive, 'source.zip', ','), 'CSV validation applies inside archives');
    } else {
        source_check(!in_array('zip', RPI_CSV::upload_formats(), true), 'ZIP omitted on hosts without ZipArchive');
    }
} finally {
    unlink($file);
    unlink($archive);
}
