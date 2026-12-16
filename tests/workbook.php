<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/engine.php';
require __DIR__.'/integration/workbook-fixture.php';
if (!in_array('xlsx',RPI_CSV::upload_formats(),true)) { echo "SKIP workbook extensions unavailable\n"; exit; }
$file = tempnam(sys_get_temp_dir(),'rpi-sheet-case');
try {
    file_put_contents($file,rpi_workbook_fixture('wb-item'));
    $read = static fn($name='Catalog 02',$header=2)=>RPI_CSV::from_upload($file,'table.xlsx',',',$name,$header);
    if ($read('')['worksheets']!==['Notes','Catalog 02'] || $read()['csv']['rows']!==[
        ['slug'=>'wb-item','title'=>'Résumé & catalog','value'=>'12345678901234567890.0010','empty'=>'']]) throw new RuntimeException('Workbook selection or literal value changed.');
    foreach (['<c r="C3"><f>1+1</f><v>2</v></c>','<c r="C3" s="1"><v>46500</v></c>','<c r="C3" t="e"><v>#REF!</v></c>',
        '<c r="B3"><v>2</v></c>','<c r="C4"><v>1</v></c>','<c r="C3" t="s"><v>9</v></c>'] as $cell) {
        file_put_contents($file,rpi_workbook_fixture('wb-item',$cell));
        try { $read(); } catch (RuntimeException $error) { continue; }
        throw new RuntimeException('Invalid or ambiguous worksheet value accepted.');
    }
    file_put_contents($file,rpi_workbook_fixture('wb-item','',['xl/sharedStrings.xml'=>'<!DOCTYPE sst><sst/>']));
    try { $read(); } catch (RuntimeException $error) { echo "PASS worksheet selection, row and column bounds, rich strings, numeric precision and unsupported values\n"; return; }
    throw new RuntimeException('Unexpected document type accepted.');
} finally { unlink($file); }
