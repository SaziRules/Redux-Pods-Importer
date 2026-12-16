<?php
if (!defined('ABSPATH')) exit;

/** File streams and verified database blocks feed the same parsers. */
final class RPI_Input {
    public static function chunks($input): Generator {
        if (is_iterable($input)) {
            yield from $input;
            return;
        }
        while (!feof($input)) {
            $chunk=fread($input,65536);
            if ($chunk===false || ($chunk==='' && !feof($input))) throw new RuntimeException('Could not read the source stream.');
            if ($chunk!=='') yield $chunk;
        }
    }

    public static function lines($input,int $limit): Generator {
        $pending='';
        foreach (self::chunks($input) as $chunk) {
            $offset=0;
            while ($offset<strlen($chunk)) {
                $end=strpos($chunk,"\n",$offset);
                $size=($end===false ? strlen($chunk) : $end+1)-$offset;
                if (strlen($pending)+$size>$limit) throw new RuntimeException('JSON Lines record exceeds the row size limit.');
                $pending.=substr($chunk,$offset,$size);
                $offset+=$size;
                if ($end!==false) {
                    yield $pending;
                    $pending='';
                }
            }
        }
        if ($pending!=='') yield $pending;
    }
}

/** Strict delimited records. The lexer retains the current row across read and UTF-8 boundaries. */
final class RPI_Delimited {
    public static function table($stream,string $delimiter,int $bytes,int $rows,int $cells): array {
        if (!in_array($delimiter,[',',';',"\t"],true)) throw new RuntimeException('Choose comma, semicolon or tab as the delimiter.');
        $records = self::records($stream,$delimiter,$bytes);
        $headers = $records->current();
        if (!$headers) throw new RuntimeException('No CSV data rows found.');
        $headers = array_map('trim',$headers);
        if (in_array('',$headers,true) || count(array_unique($headers))!==count($headers)) throw new RuntimeException('Column names must be nonempty and unique.');
        return ['headers'=>$headers,'rows'=>self::data($records,$headers,$rows,$cells)];
    }

    private static function data(Generator $records,array $headers,int $max_rows,int $max_cells): Generator {
        $count = 0;
        $records->next();
        while ($records->valid()) {
            $values = $records->current();
            if (count($values)!==count($headers)) throw new RuntimeException('CSV record '.($count+2).' has an inconsistent number of columns.');
            ++$count;
            if ($count>$max_rows || $count*count($headers)>$max_cells) throw new RuntimeException("Split the source into files of at most $max_rows rows and $max_cells data cells.");
            yield array_combine($headers,$values);
            $records->next();
        }
        if (!$count) throw new RuntimeException('No CSV data rows found.');
    }

    private static function records($stream,string $delimiter,int $max_bytes): Generator {
        $state = 'start';
        $cell = '';
        $cells = [];
        $cell_bytes = $total = 0;
        $skip_lf = false;
        foreach (RPI_Input::chunks($stream) as $chunk) {
            $pos = $total===0 && str_starts_with($chunk,"\xEF\xBB\xBF") ? 3 : 0;
            $length = strlen($chunk);
            $total += $length;
            if ($total>$max_bytes || str_contains($chunk,"\0")) throw new RuntimeException('The CSV exceeds its size limit or contains a null byte.');
            while ($pos<$length) {
                $ch = $chunk[$pos];
                if ($skip_lf) {
                    $skip_lf = false;
                    if ($ch==="\n") { ++$pos; continue; }
                }
                if ($state==='quoted') {
                    $run = strcspn($chunk,'"',$pos);
                    $cell .= substr($chunk,$pos,$run);
                    $pos += $run;
                    if ($pos<$length) { $state='end'; ++$pos; }
                } elseif ($ch==='"') {
                    if ($state==='bare') throw new RuntimeException('Unexpected quote in CSV record.');
                    if ($state==='end') $cell .= '"';
                    $state = 'quoted';
                    ++$pos;
                } elseif ($ch===$delimiter || $ch==="\n" || $ch==="\r") {
                    ++$pos;
                    $skip_lf = $ch==="\r";
                    if ($ch!==$delimiter && !$cells && $state==='start') continue;
                    self::finish_cell($cells,$cell);
                    $cell_bytes += strlen($cell);
                    $cell = '';
                    $state = 'start';
                    if ($ch!==$delimiter) {
                        yield $cells;
                        $cells = [];
                        $cell_bytes = 0;
                    }
                } else {
                    if ($state==='end') throw new RuntimeException('Unexpected text after a quoted CSV value.');
                    $run = strcspn($chunk,$delimiter."\"\r\n",$pos);
                    $cell .= substr($chunk,$pos,$run);
                    $pos += $run;
                    $state = 'bare';
                }
                if ($cell_bytes+strlen($cell)>RPI_Engine::MAX_BYTES) throw new RuntimeException('A single record exceeds the row size limit.');
            }
        }
        if ($state==='quoted') throw new RuntimeException('Unclosed quoted value in CSV record.');
        if ($state!=='start' || $cells) {
            self::finish_cell($cells,$cell);
            yield $cells;
        }
    }

    private static function finish_cell(array &$cells,string $cell): void {
        if (count($cells)>=RPI_Engine::MAX_COLS) throw new RuntimeException('Too many columns in CSV record.');
        if (!preg_match('//u',$cell)) throw new RuntimeException('Choose a UTF-8 text CSV.');
        $cells[] = $cell;
    }
}
