<?php
if (!defined('ABSPATH')) exit;

/** Read bounded worksheet values directly from an Open XML package without extracting it. */
final class RPI_Workbook {
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private ZipArchive $zip;

    private function xml(string $path,string $name,string $ns): DOMElement {
        $entry = $this->zip->statName($path);
        if (!$entry || !$entry['size'] || $entry['size']>RPI_Engine::MAX_BYTES) throw new RuntimeException('Missing or oversized workbook part.');
        $bytes = $this->zip->getFromName($path,RPI_Engine::MAX_BYTES+1);
        if (!is_string($bytes) || strlen($bytes)!==$entry['size'] || crc32($bytes)!==$entry['crc']
            || str_contains($bytes,"\0") || !preg_match('//u',$bytes) || stripos($bytes,'<!DOCTYPE')!==false || substr_count($bytes,'<')>260000) {
            throw new RuntimeException('Workbook XML failed its integrity or size checks.');
        }
        $doc = new DOMDocument();
        if (!@$doc->loadXML($bytes,LIBXML_NONET | LIBXML_COMPACT) || $doc->doctype
            || ($doc->encoding && strcasecmp($doc->encoding,'UTF-8')!==0)
            || $doc->documentElement->localName!==$name || $doc->documentElement->namespaceURI!==$ns) {
            throw new RuntimeException('Unexpected workbook XML structure.');
        }
        return $doc->documentElement;
    }

    private static function nodes(DOMElement $parent,string $name): Generator {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName===$name && $node->namespaceURI===$parent->namespaceURI) yield $node;
        }
    }

    private static function one(DOMElement $parent,string $name): ?DOMElement {
        $found = null;
        foreach (self::nodes($parent,$name) as $node) {
            if ($found) throw new RuntimeException('Ambiguous workbook element.');
            $found = $node;
        }
        return $found;
    }

    private function relationships(string $path,string $base): array {
        $parts = [];
        foreach (self::nodes($this->xml($path,'Relationships',self::PACKAGE),'Relationship') as $node) {
            $id = $node->getAttribute('Id');
            $type = $node->getAttribute('Type');
            if (!in_array($type,array_map(static fn($name)=>self::REL.'/'.$name,['officeDocument','worksheet','sharedStrings','styles']),true)) continue;
            $target = $node->getAttribute('Target');
            $file = str_starts_with($target,'/') ? substr($target,1) : $base.$target;
            if ($id==='' || isset($parts[$id]) || !in_array($node->getAttribute('TargetMode'),['','Internal'],true)
                || !preg_match('~^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_.-]+\.xml$~D',$file)) {
                throw new RuntimeException('Invalid workbook part relationship.');
            }
            $parts[$id] = ['type'=>substr($type,strlen(self::REL)+1),'path'=>$file];
        }
        return $parts;
    }

    private static function part(array $links,string $type): ?string {
        $parts = array_values(array_filter($links,static fn($link)=>$link['type']===$type));
        if (count($parts)>1) throw new RuntimeException('Ambiguous workbook part.');
        return $parts[0]['path']??null;
    }

    private static function string_value(DOMElement $cell): string {
        $text = '';
        foreach ($cell->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->namespaceURI!==self::MAIN) continue;
            if ($node->localName==='t') $text .= $node->textContent;
            elseif ($node->localName==='r') $text .= self::one($node,'t')->textContent??'';
        }
        if (preg_match('/_x[0-9a-f]{4}_/i',$text)) throw new RuntimeException('Convert Excel escaped control characters to ordinary text before importing.');
        return $text;
    }

    private static function value(DOMElement $cell,array $strings,array $styles,string $fallback_style): string {
        if (self::one($cell,'f')) throw new RuntimeException('Replace formulas in the selected data with literal values.');
        $value = self::one($cell,'v')?->textContent ?? '';
        $type = $cell->getAttribute('t');
        if ($type==='inlineStr') {
            $inline = self::one($cell,'is');
            return $inline ? self::string_value($inline) : '';
        }
        if ($type==='s' && ctype_digit($value) && isset($strings[(int)$value])) return $strings[(int)$value];
        if ($type==='b' && in_array($value,['0','1'],true)) return $value==='1' ? 'true' : 'false';
        if ($type==='d') return $value;
        if ($type==='' || $type==='n') {
            if ($value==='') return '';
            $style = $cell->hasAttribute('s') ? $cell->getAttribute('s') : $fallback_style;
            if (!ctype_digit($style) || ($styles[(int)$style]??null)!=='0') {
                throw new RuntimeException('Convert formatted numbers and spreadsheet dates to literal text before importing.');
            }
            if (preg_match('/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[Ee][+-]?[0-9]+)?$/D',$value)) return $value;
        }
        throw new RuntimeException('Unsupported, erroneous or unresolved worksheet cell '.$cell->getAttribute('r').'.');
    }

    private function table(string $path,int $header,array $strings,array $styles): array {
        $sheet = $this->xml($path,'worksheet',self::MAIN);
        $data = self::one($sheet,'sheetData');
        if (!$data || self::one($sheet,'mergeCells')) throw new RuntimeException('Choose an unmerged tabular worksheet.');
        $column_styles = [];
        foreach (self::nodes($sheet,'cols') as $group) {
            foreach (self::nodes($group,'col') as $col) {
                if (!$col->hasAttribute('style')) continue;
                $first = max(1,(int)$col->getAttribute('min'));
                $last = min(RPI_Engine::MAX_COLS,(int)$col->getAttribute('max'));
                for ($n=$first;$n<=$last;$n++) $column_styles[$n] = $col->getAttribute('style');
            }
        }
        $headers = [];
        $rows = [];
        $last_row = 0;
        $bytes = 0;
        foreach (self::nodes($data,'row') as $row) {
            $number = $row->getAttribute('r');
            if (!ctype_digit($number) || (int)$number<=$last_row) throw new RuntimeException('Expected increasing worksheet row numbers.');
            $last_row = (int)$number;
            if ($last_row<$header) continue;
            if ($last_row!==$header+count($rows)+($headers?1:0)) throw new RuntimeException('The selected table must start at the header and contain consecutive data rows.');
            if (in_array($row->getAttribute('hidden'),['true','1'],true)) throw new RuntimeException('Remove hidden rows from the selected table.');
            $values = [];
            $previous = -1;
            foreach (self::nodes($row,'c') as $cell) {
                if (!preg_match('/^([A-Z]{1,3})([1-9][0-9]*)$/D',$cell->getAttribute('r'),$m) || $m[2]!==$number) throw new RuntimeException('Invalid cell reference.');
                $column = 0;
                foreach (str_split($m[1]) as $letter) $column = $column*26+ord($letter)-64;
                $index = $column-1;
                if ($index<=$previous || $column>RPI_Engine::MAX_COLS || ($headers && $column>count($headers))) throw new RuntimeException('Unexpected worksheet column or cell order.');
                $previous = $index;
                while (count($values)<$index) $values[] = '';
                $fallback = $row->hasAttribute('s') ? $row->getAttribute('s') : ($column_styles[$column]??'0');
                $value = self::value($cell,$strings,$styles,$fallback);
                $bytes += strlen($value);
                if ($bytes>RPI_Engine::MAX_BYTES) throw new RuntimeException('Expanded worksheet values exceed the file limit.');
                $values[] = $value;
            }
            if ($last_row===$header) {
                $headers = array_map('trim',$values);
                if (!$headers || in_array('',$headers,true) || count(array_unique($headers))!==count($headers)) throw new RuntimeException('Worksheet headers must be distinct and nonempty.');
                continue;
            }
            if (count($rows)>=RPI_Engine::MAX_ROWS || (count($rows)+1)*count($headers)>RPI_Engine::MAX_CELLS) throw new RuntimeException('Worksheet row or cell limit exceeded.');
            $rows[] = array_combine($headers,array_pad($values,count($headers),''));
        }
        if (!$rows) throw new RuntimeException('Choose a worksheet and header row with data below it.');
        return ['headers'=>$headers,'rows'=>$rows];
    }

    private function worksheet(string $name,int $header): array {
        $workbook = self::part($this->relationships('_rels/.rels',''),'officeDocument');
        if (!$workbook) throw new RuntimeException('The workbook relationship is missing.');
        $types = $this->xml('[Content_Types].xml','Types','http://schemas.openxmlformats.org/package/2006/content-types');
        $ordinary = false;
        foreach (self::nodes($types,'Override') as $entry) {
            if ($entry->getAttribute('PartName')==='/'.$workbook) $ordinary = $entry->getAttribute('ContentType')==='application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';
        }
        if (!$ordinary) throw new RuntimeException('Choose an ordinary XLSX workbook.');
        $base = str_contains($workbook,'/') ? dirname($workbook).'/' : '';
        $links = $this->relationships($base.'_rels/'.basename($workbook).'.rels',$base);
        $work = self::one($this->xml($workbook,'workbook',self::MAIN),'sheets');
        if (!$work) throw new RuntimeException('Workbook has no sheets.');
        $sheets = [];
        foreach (self::nodes($work,'sheet') as $node) {
            if (!in_array($node->getAttribute('state'),['','visible'],true)) continue;
            $link = $links[$node->getAttributeNS(self::REL,'id')]??null;
            if (($link['type']??'')!=='worksheet') continue;
            $label = $node->getAttribute('name');
            if ($label==='' || isset($sheets[$label])) throw new RuntimeException('Ambiguous worksheet names.');
            $sheets[$label] = $link['path'];
        }
        if (!$sheets) throw new RuntimeException('Workbook has no visible data worksheet.');
        if ($name==='' && count($sheets)>1) return ['format'=>'xlsx','worksheets'=>array_map('strval',array_keys($sheets))];
        if ($name==='') $name = (string)array_key_first($sheets);
        if (!isset($sheets[$name])) throw new RuntimeException('Choose a visible worksheet from this workbook.');
        $strings = [];
        $shared = self::part($links,'sharedStrings');
        if ($shared) foreach (self::nodes($this->xml($shared,'sst',self::MAIN),'si') as $item) $strings[] = self::string_value($item);
        $styles = ['0'];
        $style_path = self::part($links,'styles');
        if ($style_path) {
            $formats = self::one($this->xml($style_path,'styleSheet',self::MAIN),'cellXfs');
            if ($formats) {
                $styles = [];
                foreach (self::nodes($formats,'xf') as $xf) $styles[] = $xf->getAttribute('numFmtId') ?: '0';
            }
        }
        return ['csv'=>$this->table($sheets[$name],$header,$strings,$styles),'format'=>'xlsx','delimiter'=>null,'worksheet'=>$name,'header_row'=>$header];
    }

    public static function read(string $path,string $name,int $header): array {
        if ($header<1 || $header>1048576 || filesize($path)>RPI_Engine::MAX_BYTES) throw new RuntimeException('Invalid XLSX size or header row.');
        $reader = new self();
        $reader->zip = new ZipArchive();
        if ($reader->zip->open($path,ZipArchive::RDONLY | ZipArchive::CHECKCONS)!==true) throw new RuntimeException('Cannot open the XLSX package.');
        try {
            if ($reader->zip->numFiles>512) throw new RuntimeException('Workbook has too many parts.');
            $size = 0;
            $names = [];
            for ($i=0;$i<$reader->zip->numFiles;$i++) {
                $info = $reader->zip->statIndex($i);
                if (!$info || !empty($info['encryption_method']) || isset($names[$info['name']]) || ($size+=$info['size'])>4*RPI_Engine::MAX_BYTES) {
                    throw new RuntimeException('The workbook must be unencrypted with bounded, distinct parts.');
                }
                $names[$info['name']] = true;
            }
            return $reader->worksheet($name,$header);
        } finally { $reader->zip->close(); }
    }
}
