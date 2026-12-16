<?php
if (!defined('ABSPATH')) exit;

/** Decode local uploads and fetched files into private, expiring sources. */
final class RPI_Browser_Source {
    const MAX_BYTES = 67108864;
    const MAX_ROWS = 20000;
    const MAX_CELLS = 500000;
    const OWNER_BYTES = 268435456;
    const FORMATS = ['csv','tsv','txt','json','jsonl','ndjson'];

    public static function byte_limit(string $format): int {
        return min(wp_max_upload_size(), in_array($format,self::FORMATS,true) ? self::MAX_BYTES : RPI_Engine::MAX_BYTES);
    }

    public static function from_file(string $path,string $name,string $delimiter,string $worksheet,int $header,?callable $observe=null): array {
        $format=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        $size=filesize($path);
        if (!$size || $size>self::byte_limit($format)) {
            throw new RuntimeException('The file is empty or exceeds the upload limit for this format.');
        }
        if (in_array($format,self::FORMATS,true)) return self::read($path,$format,$delimiter,$observe);
        return RPI_CSV::from_upload($path,$name,$delimiter,$worksheet,$header);
    }

    public static function delimiter(string $format,string $delimiter): ?string {
        if (in_array($format,['json','jsonl','ndjson'],true)) return null;
        return $format==='tsv' ? "\t" : $delimiter;
    }

    public static function table($input,string $format,?string $delimiter): array {
        return in_array($format,['json','ndjson','jsonl'],true)
            ? RPI_Structured::json_table($input,$format,self::MAX_BYTES,self::MAX_ROWS,self::MAX_CELLS)
            : RPI_Delimited::table($input,$delimiter,self::MAX_BYTES,self::MAX_ROWS,self::MAX_CELLS);
    }

    public static function sample(array $row,bool &$truncated): array {
        foreach ($row as $key=>$value) {
            if (strlen($value)>512 && preg_match('/\A.{0,128}/us',$value,$match)) {
                $row[$key]=$match[0].'…';
                $truncated=true;
            }
        }
        return $row;
    }

    public static function read(string $path,string $format,string $delimiter,?callable $observe=null): array {
        $stream=fopen($path,'rb');
        if (!$stream) throw new RuntimeException('Cannot read the uploaded file.');
        try {
            $bytes=filesize($path);
            if (!$bytes || $bytes>self::MAX_BYTES) throw new RuntimeException('The file is empty or exceeds the streaming upload limit.');
            $delimiter=self::delimiter($format,$delimiter);
            $table=self::table($stream,$format,$delimiter);
            $headers=$table['headers'];
            $input=$table['rows'];
            if ($observe!==null) {
                $input=(static function ($rows) use ($observe) {
                    foreach ($rows as $row) {
                        if ($observe!==null && !$observe($row)) $observe=null;
                        yield $row;
                    }
                })($input);
            }
            $prefix=[];
            $inline_limit=min(RPI_Engine::MAX_ROWS,intdiv(RPI_Engine::MAX_CELLS,count($headers)));
            if ($bytes<=RPI_Engine::MAX_BYTES) {
                while (count($prefix)<$inline_limit && $input->valid()) {
                    $prefix[]=$input->current();
                    $input->next();
                }
                if (!$input->valid()) return ['format'=>$format,'delimiter'=>$delimiter,'csv'=>['headers'=>$headers,'rows'=>$prefix]];
            }
            $dataset=bin2hex(random_bytes(20));
            $count=$blocks=0;
            $sample=[];
            $truncated=false;
            $digest=hash_init('sha256');
            hash_update($digest,serialize($headers));
            $records=(static function () use ($prefix,$input) {
                yield from $prefix;
                while ($input->valid()) {
                    yield $input->current();
                    $input->next();
                }
            })();
            $packed=(static function () use ($records,$digest,&$count,&$blocks,&$sample,&$truncated) {
                $block=[];
                $size=0;
                foreach ($records as $row) {
                    $cells=array_values($row);
                    $packed=serialize($cells);
                    if ($block && (count($block)>=64 || $size+strlen($packed)>131072)) {
                        ++$blocks;
                        yield $block;
                        $block=[]; $size=0;
                    }
                    if ($count<2) {
                        $sample[]=self::sample($row,$truncated);
                    }
                    ++$count;
                    hash_update($digest,$packed);
                    $size+=strlen($packed);
                    $block[]=$cells;
                }
                if ($block) {++$blocks; yield $block;}
            })();
            RPI_Work::install();
            RPI_Work::stage($dataset,$dataset,$packed,$bytes);
            return ['format'=>$format,'delimiter'=>$delimiter,'csv'=>['headers'=>$headers,'rows'=>[]],
                'dataset'=>['id'=>$dataset,'count'=>$count,'blocks'=>$blocks,'sample'=>$sample,'sample_truncated'=>$truncated,'digest'=>hash_final($digest)]];
        } finally { fclose($stream); }
    }

    public static function rows(string $lease,array $headers,array $dataset): Generator {
        $digest=hash_init('sha256');
        hash_update($digest,serialize($headers));
        $count=0;
        $records=($dataset['storage']??'')==='bytes'
            ? RPI_Transfer::records($lease,$headers,$dataset['id'])
            : RPI_Work::source_records($lease,$dataset['id'],$dataset['blocks']);
        foreach ($records as $cells) {
            if (!is_array($cells) || count($cells)!==count($headers) || array_keys($cells)!==range(0,count($cells)-1) ||
                ++$count>$dataset['count']) throw new RuntimeException('The cached source structure changed. Upload it again.',409);
            foreach ($cells as $cell) if (!is_string($cell)) throw new RuntimeException('A cached source cell changed type. Upload it again.',409);
            hash_update($digest,serialize($cells));
            yield array_combine($headers,$cells);
        }
        if ($count!==$dataset['count'] || !hash_equals($dataset['digest'],hash_final($digest))) {
            throw new RuntimeException('The private upload changed or is incomplete. Upload it again.',409);
        }
    }
}
