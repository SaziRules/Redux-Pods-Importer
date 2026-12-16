<?php
if (!defined('ABSPATH')) exit;

/** Read flat records without rounding numeric identities or silently overwriting duplicate fields. */
final class RPI_Structured {
    private array $headers = [];
    private array $rows = [];

    public static function read(string $path, string $format): array {
        $input = file_get_contents($path, false, null, 0, RPI_Engine::MAX_BYTES + 1);
        if ($input === false || strlen($input)>RPI_Engine::MAX_BYTES || str_contains($input,"\0") || !preg_match('//u',$input)) {
            throw new RuntimeException('Choose a UTF-8 file within the source size limit.');
        }
        if (str_starts_with($input,"\xef\xbb\xbf")) $input = substr($input,3);
        $reader = new self();
        if ($format==='xml') {
            $reader->xml($input);
        } elseif ($format==='json') {
            $pos = 0;
            self::expect($input,$pos,'[');
            do {
                $reader->record(self::object($input,$pos));
            } while (self::consume($input,$pos,','));
            self::expect($input,$pos,']');
            self::end($input,$pos);
        } else {
            $start = 0;
            while ($start<strlen($input)) {
                $newline = strpos($input,"\n",$start);
                $line = substr($input,$start,($newline===false ? strlen($input) : $newline)-$start);
                $start += strlen($line)+1;
                if (trim($line," \r\t")==='') continue;
                $pos = 0;
                $reader->record(self::object($line,$pos));
                self::end($line,$pos);
            }
        }
        if (!$reader->rows) throw new RuntimeException('No source records found.');
        return ['headers'=>$reader->headers,'rows'=>$reader->rows];
    }

    private function record(array $fields): void {
        if (!$fields) throw new RuntimeException('Each source record needs at least one named field.');
        if (!$this->headers) $this->headers = array_map('strval',array_keys($fields));
        if (count($fields)!==count($this->headers) || array_diff($this->headers,array_keys($fields))) {
            throw new RuntimeException('Every source record must contain the same fields.');
        }
        $count = count($this->rows)+1;
        if ($count>RPI_Engine::MAX_ROWS || $count*count($fields)>RPI_Engine::MAX_CELLS) throw new RuntimeException('Source record or cell limit exceeded.');
        $sorted = [];
        foreach ($this->headers as $key) $sorted[$key] = $fields[$key];
        $this->rows[] = $sorted;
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
