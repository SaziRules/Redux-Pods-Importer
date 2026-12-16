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
    $bytes = "\xef\xbb\xbf\r\n".$json."\r\n\t\n".$second;
    file_put_contents($file,$bytes);
    $read = static function (int $limit, int $rows, int $cells) use ($file) {
        $stream = fopen($file,'rb');
        try {
            $table = RPI_Structured::json_lines($stream,$limit,$rows,$cells);
            return ['headers'=>$table['headers'], 'rows'=>iterator_to_array($table['rows'],false)];
        } finally { fclose($stream); }
    };
    check_records($read(strlen($bytes),2,6)===$expected);
    foreach ([[strlen($bytes)-1,2,6],[strlen($bytes),1,6],[strlen($bytes),2,5]] as $limits) {
        try { $read(...$limits); } catch (RuntimeException $error) { continue; }
        throw new RuntimeException('Streaming size limit was ignored.');
    }
    foreach ([$json."\n{", $json."\n".'{"v":2}', '  ', '{}', $json."\n\xff", $json."\n\0", str_repeat(' ',RPI_Engine::MAX_BYTES+1).$json] as $input) {
        file_put_contents($file,$input);
        try { $read(strlen($input),10,100); } catch (RuntimeException $error) { continue; }
        throw new RuntimeException('An invalid streaming source was accepted.');
    }
    $record=json_encode(['value'=>"café } ], { [ \" slash \\ newline\nend"],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $framed="\xef\xbb\xbf \t[\n".$record." , \r".$record."\n]\t";
    $wanted=array_fill(0,2,json_decode($record,true));
    for ($width=1;$width<=strlen($framed);++$width) {
        $array=RPI_Structured::json_table(str_split($framed,$width),'json',strlen($framed),2,2);
        check_records(iterator_to_array($array['rows'],false)===$wanted);
    }
    try {
        $oversized='[{"value":"'.str_repeat('x',RPI_Engine::MAX_BYTES).'"}]';
        $table=RPI_Structured::json_table(str_split($oversized,65536),'json',strlen($oversized),1,1);
        iterator_to_array($table['rows']);
        throw new LogicException('Oversized individual JSON record was accepted.');
    } catch (RuntimeException $error) {
        check_records(str_contains($error->getMessage(),'row size limit'));
    }
    $limits=[[strlen($framed)-1,2,2],[strlen($framed),1,2],[strlen($framed),2,1]];
    foreach ($limits as [$max_bytes,$max_rows,$max_cells]) {
        try {
            $array=RPI_Structured::json_table(str_split($framed,5),'json',$max_bytes,$max_rows,$max_cells);
            iterator_to_array($array['rows']);
        } catch (RuntimeException $error) {continue;}
        throw new RuntimeException('JSON array limit was ignored.');
    }
    $bad=['[{"x":1},]','[{"x":1} {"x":1}]',' [{"x":1}',"[{\"x\":\"\xff\"}]", '[{"a":"x","\u0061":"y"}]','[{"a":[]}]','[{"a":1},{"b":1}]','[{"a":01}]','[{"a":"\u0000"}]','[{"a":1}] extra','[{}]','[]','[{"a":"\x01"}]'];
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
