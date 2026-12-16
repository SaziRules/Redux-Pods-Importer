<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/structured.php';
require_once __DIR__.'/stream.php';
require_once __DIR__.'/workbook.php';

/** A bounded, strict CSV reader. Quotes are escaped by doubling them. */
final class RPI_CSV {
    public static function parse(string $path, string $delimiter): array {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Cannot read the uploaded CSV.');
        }
        $stream = fopen($path,'rb');
        if (!$stream) throw new RuntimeException('Cannot open the uploaded CSV.');
        try { return self::collect($stream,$delimiter); }
        finally { fclose($stream); }
    }

    private static function collect($stream,string $delimiter): array {
        $table = RPI_Delimited::table($stream,$delimiter,RPI_Engine::MAX_BYTES,RPI_Engine::MAX_ROWS,RPI_Engine::MAX_CELLS);
        return ['headers'=>$table['headers'],'rows'=>iterator_to_array($table['rows'],false)];
    }

    public static function upload_formats(): array {
        $formats = ['csv', 'tsv', 'txt', 'json', 'jsonl', 'ndjson'];
        if (class_exists('XMLReader')) $formats[] = 'xml';
        if (class_exists('ZipArchive')) $formats[] = 'zip';
        if (class_exists('ZipArchive') && class_exists('DOMDocument')) $formats[] = 'xlsx';
        return $formats;
    }

    /** Return a single table and its detected format. Never extract archive entries to disk. */
    public static function from_upload(string $path, string $filename, string $delimiter, string $worksheet = '', int $header = 1): array {
        $format = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($format, self::upload_formats(), true)) {
            throw new RuntimeException('Choose a supported local data file.');
        }
        if ($format==='xlsx') return RPI_Workbook::read($path,$worksheet,$header);
        if (in_array($format,['json','jsonl','ndjson','xml'],true)) {
            return ['csv'=>RPI_Structured::read($path,$format),'format'=>$format,'delimiter'=>null];
        }
        if ($format !== 'zip') {
            $delimiter = $format === 'tsv' ? "\t" : $delimiter;
            return ['csv'=>self::parse($path, $delimiter), 'format'=>$format, 'delimiter'=>$delimiter];
        }
        $size = filesize($path);
        if ($size === false || $size > RPI_Engine::MAX_BYTES) throw new RuntimeException('The ZIP exceeds the file limit.');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Cannot open the ZIP archive.');
        }
        try {
            $entry = $zip->statIndex(0);
            if ($zip->numFiles !== 1 || !$entry || !preg_match('~^[^/\\\\:\x00-\x1f]+\.(csv|tsv|txt)$~iD', $entry['name'], $match)) {
                throw new RuntimeException('Use a ZIP containing one CSV, TSV or TXT file at the top level.');
            }
            if ($entry['size'] < 1 || $entry['size'] > RPI_Engine::MAX_BYTES || !empty($entry['encryption_method'])) {
                throw new RuntimeException('The archive member must be unencrypted and within the file limit.');
            }
            $stream = $zip->getStream($entry['name']);
            if (!$stream) throw new RuntimeException('Cannot read the archive member.');
            try {
                $input = stream_get_contents($stream, RPI_Engine::MAX_BYTES + 1);
            } finally {
                fclose($stream);
            }
            if ($input === false || strlen($input) !== $entry['size'] || crc32($input) !== $entry['crc']) {
                throw new RuntimeException('The archive member failed its size or integrity check.');
            }
            $format = strtolower($match[1]);
            $delimiter = $format === 'tsv' ? "\t" : $delimiter;
            return ['csv'=>self::parse_text($input, $delimiter), 'format'=>$format, 'delimiter'=>$delimiter, 'member'=>$entry['name']];
        } finally {
            $zip->close();
        }
    }

    private static function parse_text(string $input, string $delimiter): array {
        $stream = fopen('php://temp','w+b');
        if (!$stream) throw new RuntimeException('Cannot open the archive stream.');
        try {
            if (fwrite($stream,$input)!==strlen($input)) throw new RuntimeException('Cannot read the archive bytes.');
            rewind($stream);
            return self::collect($stream,$delimiter);
        } finally { fclose($stream); }
    }
}
