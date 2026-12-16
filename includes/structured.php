<?php
if (!defined('ABSPATH')) exit;

/** Read flat records without rounding numeric identities or silently overwriting duplicate fields. */
final class RPI_Structured {
    private array $headers = [];
    private array $rows = [];

    public static function read(string $path, string $format): array {
        if (in_array($format, ['json','jsonl','ndjson'], true)) {
            $stream = fopen($path, 'rb');
            if (!$stream) throw new RuntimeException('Cannot open the JSON source.');
            try {
                $table = self::json_table($stream, $format, RPI_Engine::MAX_BYTES, RPI_Engine::MAX_ROWS, RPI_Engine::MAX_CELLS);
                return ['headers'=>$table['headers'], 'rows'=>iterator_to_array($table['rows'], false)];
            } finally {
                fclose($stream);
            }
        }
        $input = file_get_contents($path, false, null, 0, RPI_Engine::MAX_BYTES + 1);
        if ($input === false || strlen($input)>RPI_Engine::MAX_BYTES || str_contains($input,"\0") || !preg_match('//u',$input)) {
            throw new RuntimeException('Choose a UTF-8 file within the source size limit.');
        }
        if (str_starts_with($input,"\xef\xbb\xbf")) $input = substr($input,3);
        $reader = new self();
        if ($format==='xml') {
            $reader->xml($input);
        } else {
            throw new RuntimeException('Unsupported structured source.');
        }
        if (!$reader->rows) throw new RuntimeException('No source records found.');
        return ['headers'=>$reader->headers,'rows'=>$reader->rows];
    }

    public static function json_lines($stream, int $max_bytes, int $max_rows, int $max_cells): array {
        return self::json_table($stream,'ndjson',$max_bytes,$max_rows,$max_cells);
    }

    public static function json_table($stream,string $format,int $max_bytes,int $max_rows,int $max_cells): array {
        $records = $format==='json' ? self::array_records($stream,$max_bytes) : self::line_records($stream,$max_bytes);
        $first = $records->current();
        if ($first === null) throw new RuntimeException('No source records found.');
        $headers = array_map('strval', array_keys($first));
        $rows = static function () use ($records, $headers, $max_rows, $max_cells) {
            foreach ($records as $index=>$fields) {
                yield self::ordered($fields, $headers, $index + 1, $max_rows, $max_cells);
            }
        };
        return ['headers'=>$headers, 'rows'=>$rows()];
    }

    /** Strip a leading UTF-8 BOM even when a transport block splits its bytes. */
    private static function json_chunks($stream,int $limit): Generator {
        $size=0;
        $start='';
        foreach (RPI_Input::chunks($stream) as $chunk) {
            $size+=strlen($chunk);
            if ($size>$limit) throw new RuntimeException('JSON source exceeds the size limit.');
            if ($start!==null) {
                $start.=$chunk;
                if (strlen($start)<3) continue;
                $chunk=str_starts_with($start,"\xef\xbb\xbf") ? substr($start,3) : $start;
                $start=null;
            }
            if ($chunk!=='') yield $chunk;
        }
        if ($start!==null && $start!=='') yield $start;
    }

    /** Inspect the envelope without materializing a data array or a large whitespace prefix. */
    public static function is_object_file(string $path,int $limit): bool {
        $stream=fopen($path,'rb');
        if (!$stream) throw new RuntimeException('Cannot open the JSON file.');
        try {
            foreach (self::json_chunks($stream,$limit) as $chunk) {
                $i=strspn($chunk," \t\r\n");
                if (isset($chunk[$i])) return $chunk[$i]==='{';
            }
            return false;
        } finally { fclose($stream); }
    }

    /** Frame individual objects across input chunks. The existing flat-object parser validates each complete record. */
    private static function array_records($stream,int $limit): Generator {
        $state='array';
        $object='';
        $quoted=false;
        $escaped=false;
        foreach (self::json_chunks($stream,$limit) as $chunk) {
            $length=strlen($chunk);
            $i=0;
            while ($i<$length) {
                if ($state!=='object') {
                    $i+=strspn($chunk," \t\r\n",$i);
                    if ($i===$length) break;
                    $token=$chunk[$i++];
                    if ($state==='array' && $token==='[') $state='record';
                    elseif ($state==='record' && $token==='{') { $state='object';$object='{'; }
                    elseif ($state==='separator' && $token===',') $state='record';
                    elseif ($state==='separator' && $token===']') $state='end';
                    else throw new RuntimeException('Use a JSON array of flat, nonempty records.');
                    continue;
                }

                $start=$i;
                $complete=false;
                while ($i<$length) {
                    if ($escaped) { ++$i;$escaped=false;continue; }
                    $i+=strcspn($chunk,$quoted ? '"\\' : '"}',$i);
                    if ($i===$length) break;
                    $token=$chunk[$i++];
                    if ($token==='"') $quoted=!$quoted;
                    elseif ($token==='\\') $escaped=true;
                    else { $complete=true;break; }
                }
                if (strlen($object)+$i-$start>RPI_Engine::MAX_BYTES) throw new RuntimeException('A JSON record exceeds the row size limit.');
                $object.=substr($chunk,$start,$i-$start);
                if ($complete) {
                    $pos=0;
                    $fields=self::object($object,$pos);
                    self::end($object,$pos);
                    $object='';
                    $state='separator';
                    yield $fields;
                }
            }
        }
        if ($state!=='end') throw new RuntimeException('Incomplete JSON record array.');
    }

    private static function line_records($stream, int $max_bytes): Generator {
        $bytes = 0;
        $line_number = 0;
        foreach (RPI_Input::lines($stream,RPI_Engine::MAX_BYTES+5) as $line) {
            ++$line_number;
            $bytes += strlen($line);
            if ($bytes > $max_bytes) throw new RuntimeException('JSON Lines source exceeds the size limit.');
            if ($line_number === 1 && str_starts_with($line, "\xef\xbb\xbf")) $line = substr($line, 3);
            // Exclude a single line ending. A long run of whitespace still counts toward the record limit.
            if (str_ends_with($line, "\n")) {
                $line = substr($line, 0, -1);
                if (str_ends_with($line, "\r")) $line = substr($line, 0, -1);
            }
            if (strlen($line) > RPI_Engine::MAX_BYTES) throw new RuntimeException("JSON Lines record at line $line_number exceeds the row size limit.");
            if (str_contains($line, "\0") || !preg_match('//u', $line)) throw new RuntimeException("Invalid UTF-8 text at JSON Lines line $line_number.");
            if (trim($line, " \t\r") === '') continue;
            try {
                $pos = 0;
                $fields = self::object($line, $pos);
                self::end($line, $pos);
                if (!$fields) throw new RuntimeException('Each source record needs at least one named field.');
            } catch (RuntimeException $error) {
                throw new RuntimeException("JSON Lines line $line_number: ".$error->getMessage(), 0, $error);
            }
            yield $fields;
        }
    }

    private static function ordered(array $fields, array $headers, int $count, int $max_rows, int $max_cells): array {
        if (!$fields) throw new RuntimeException('Each source record needs at least one named field.');
        if (count($fields) !== count($headers) || array_diff($headers, array_keys($fields))) {
            throw new RuntimeException("Source record $count must contain the same fields as the first record.");
        }
        if ($count > $max_rows || $count * count($fields) > $max_cells) throw new RuntimeException('Source record or cell limit exceeded.');
        $sorted = [];
        foreach ($headers as $key) $sorted[$key] = $fields[$key];
        return $sorted;
    }

    private function record(array $fields): void {
        if (!$this->headers) $this->headers = array_map('strval', array_keys($fields));
        $this->rows[] = self::ordered($fields, $this->headers, count($this->rows) + 1, RPI_Engine::MAX_ROWS, RPI_Engine::MAX_CELLS);
    }

    private static function field(array &$fields,string $name,string $value): void {
        if ($name==='' || trim($name)!==$name || str_contains($name,"\0") || str_contains($value,"\0") ||
            array_key_exists($name,$fields) || count($fields)>=RPI_Engine::MAX_COLS) {
            throw new RuntimeException('Use distinct, nonempty field names within the column limit and text without null bytes.');
        }
        $fields[$name] = $value;
    }

    private static function consume(string $s,int &$i,string $token): bool {
        $i += strspn($s," \t\r\n",$i);
        if (($s[$i]??null)!==$token) return false;
        ++$i;
        return true;
    }

    private static function expect(string $s,int &$i,string $token): void {
        if (!self::consume($s,$i,$token)) throw new RuntimeException('Invalid flat JSON record syntax.');
    }

    private static function end(string $s,int $i): void {
        if ($i+strspn($s," \t\r\n",$i)!==strlen($s)) throw new RuntimeException('Unexpected data after the JSON record.');
    }

    private static function json_string(string $s,int &$i): string {
        $i += strspn($s," \t\r\n",$i);
        if (!preg_match('/\G"(?:[^"\\\\]++|\\\\.)*+"/s',$s,$m,0,$i)) throw new RuntimeException('Invalid JSON string.');
        $value = json_decode($m[0],true);
        if (!is_string($value)) throw new RuntimeException('Invalid JSON text or escape.');
        $i += strlen($m[0]);
        return $value;
    }

    private static function object(string $s,int &$i): array {
        self::expect($s,$i,'{');
        $fields = [];
        do {
            $name = self::json_string($s,$i);
            self::expect($s,$i,':');
            $i += strspn($s," \t\r\n",$i);
            if (($s[$i]??'')==='"') $value = self::json_string($s,$i);
            elseif (preg_match('/\G(?:null|true|false|-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[Ee][+-]?[0-9]+)?)/',$s,$m,0,$i)) {
                $i += strlen($m[0]);
                $value = $m[0]==='null' ? '' : $m[0];
            } else throw new RuntimeException('Choose flat scalar values for JSON fields.');
            self::field($fields,$name,$value);
        } while (self::consume($s,$i,','));
        self::expect($s,$i,'}');
        return $fields;
    }

    private function xml(string $input): void {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $xml = new XMLReader();
        try {
            if ($input==='' || !$xml->XML($input,'UTF-8',LIBXML_NONET)) throw new RuntimeException('Cannot read the XML source.');
            $fields = [];
            $name = null;
            $value = '';
            $ended = false;
            while ($xml->read()) {
                switch ($xml->nodeType) {
                    case XMLReader::ELEMENT:
                        if ($xml->depth>2 || $xml->namespaceURI!=='' ||
                            ($xml->depth===0 && $xml->name!=='records') || ($xml->depth===1 && $xml->name!=='record')) {
                            throw new RuntimeException('Use a records root with record children and flat fields.');
                        }
                        if ($xml->hasAttributes && !($xml->depth===2 && $xml->name==='field' && $xml->attributeCount===1 && $xml->getAttribute('name')!==null)) {
                            throw new RuntimeException('Only a named field element may carry a name attribute.');
                        }
                        if ($xml->depth===1) {
                            if ($xml->isEmptyElement) throw new RuntimeException('An XML record has no fields.');
                            $fields = [];
                        } elseif ($xml->depth===2) {
                            $name = $xml->getAttribute('name') ?? $xml->name;
                            $value = '';
                            if ($xml->isEmptyElement) { self::field($fields,$name,''); $name=null; }
                        }
                        break;
                    case XMLReader::END_ELEMENT:
                        if ($xml->depth===2) { self::field($fields,$name,$value); $name=null; }
                        elseif ($xml->depth===1) $this->record($fields);
                        else $ended = true;
                        break;
                    case XMLReader::TEXT:
                    case XMLReader::CDATA:
                    case XMLReader::SIGNIFICANT_WHITESPACE:
                    case XMLReader::WHITESPACE:
                        if ($name!==null) $value .= $xml->value;
                        elseif (trim($xml->value)!=='') throw new RuntimeException('Place XML values inside fields.');
                        break;
                    case XMLReader::COMMENT:
                        break;
                    default:
                        throw new RuntimeException('Unsupported XML declaration, node or entity.');
                }
            }
            if (!$ended || libxml_get_last_error()!==false) throw new RuntimeException('Invalid or incomplete XML document.');
        } finally {
            $xml->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
