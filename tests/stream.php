<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/engine.php';
$stream=tmpfile();
if (!$stream) throw new RuntimeException('Cannot create fixture stream.');
try {
    // Place a quote pair, UTF-8 character and CRLF across three separate 64 KiB read boundaries.
    $text="id,value\r\n1,\"".str_repeat('a',65535-strlen("id,value\r\n1,\"")).'""';
    $text.=str_repeat('b',131071-strlen($text))."é";
    $text.=str_repeat('c',196606-strlen($text))."\"\r\n2,\"line\nnext\"\n";
    fwrite($stream,$text);
    rewind($stream);
    $table=RPI_Delimited::table($stream,',',1048576,2,4);
    $records=iterator_to_array($table['rows'],false);
    if ($table['headers']!==['id','value'] || $records[1]['value']!=="line\nnext" || !str_contains($records[0]['value'],'a"b') ||
        !str_contains($records[0]['value'],'béc')) throw new RuntimeException('Split buffer lost field bytes.');
    ftruncate($stream,0);rewind($stream);
    fwrite($stream,"id,value\n");
    for ($i=0;$i<2000;$i++) fwrite($stream,$i.','.str_repeat('z',10000)."\n");
    rewind($stream);
    $base=memory_get_usage(true);$count=0;
    foreach (RPI_Delimited::table($stream,',',24000000,2000,4000)['rows'] as $row) {
        if ($row['id']!==(string)$count++ || strlen($row['value'])!==10000) throw new RuntimeException('Large record mismatch.');
    }
    if ($count!==2000 || memory_get_peak_usage(true)-$base>12*1048576) throw new RuntimeException('Reader did not stay within its bounded working set.');
    echo "PASS stream boundary fidelity and 20 MB file with 2,000 complete records\n";
} finally {fclose($stream);}
