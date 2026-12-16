<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/engine.php';
$file=tempnam(sys_get_temp_dir(),'rpi-records');
function read_records(string $format,string $contents): array {
    global $file;
    file_put_contents($file,$contents);
    return RPI_CSV::from_upload($file,'table.'.$format,',')['csv'];
}
function check_records(bool $ok): void { if (!$ok) throw new RuntimeException('Structured record expectation failed.'); }
try {
    $json='{"slug":"0001","v":12345678901234567890.0010,"x":"A\nB"}';
    $second='{"x":"\u0041\nB","v":12345678901234567890.0010,"slug":"0001"}';
    $expected=['headers'=>['slug','v','x'],'rows'=>array_fill(0,2,['slug'=>'0001','v'=>'12345678901234567890.0010','x'=>"A\nB"])];
    check_records(read_records('json',"[$json,$second]")===$expected);
    check_records(read_records('ndjson',"$json\r\n$second\n")===$expected);
    check_records(read_records('jsonl','{"n":null,"on":true,"off":false}')['rows']===[['n'=>'','on'=>'true','off'=>'false']]);
    $bad=['[{"a":"x","\u0061":"y"}]','[{"a":[]}]','[{"a":1},{"b":1}]','[{"a":01}]','[{"a":"\u0000"}]','[{"a":1}] extra','[{}]','[]','[{"a":"\x01"}]'];
    foreach ($bad as $input) {
        try {read_records('json',$input);} catch (RuntimeException $e) {continue;}
        throw new RuntimeException('Malformed or ambiguous JSON accepted.');
    }
    if (class_exists('XMLReader')) {
        $row='<record><slug>0001</slug><field name="v">12345678901234567890.0010</field><x><![CDATA[A'."\n".'B]]></x></record>';
        check_records(read_records('xml','<?xml version="1.0" encoding="UTF-8"?><records>'.$row.$row.'</records>')===$expected);
        foreach (['<records><record><a>1</a><a>2</a></record></records>','<records><record><a><b/></a></record></records>',
            '<!DOCTYPE records [<!ENTITY test "local">]><records><record><a>&test;</a></record></records>',
            '<records><record><a/></record>','<records><record id="x"><a/></record></records>'] as $input) {
            try {read_records('xml',$input);} catch (RuntimeException $e) {continue;}
            throw new RuntimeException('Unexpected XML shape accepted.');
        }
    }
    echo "PASS structured record order, decimal precision, literal text, nulls, schema drift and syntax validation\n";
} finally {unlink($file);}
