<?php
if (!defined('ABSPATH')) exit;

/** A bounded, strict CSV reader. Quotes are escaped by doubling them. */
final class RPI_CSV {
    public static function parse(string $path, string $delimiter): array {
        if (!in_array($delimiter, [',', ';', "\t"], true)) {
            throw new RuntimeException('Choose comma, semicolon or tab as the delimiter.');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Cannot read the uploaded CSV.');
        }
        $input = file_get_contents($path, false, null, 0, RPI_Engine::MAX_BYTES + 1);
        if ($input === false || strlen($input) > RPI_Engine::MAX_BYTES) {
            throw new RuntimeException('CSV exceeds the 4 MiB limit or could not be read.');
        }
        if (str_contains($input, "\0") || !preg_match('//u', $input)) {
            throw new RuntimeException('Choose a UTF-8 text CSV.');
        }
        $pos = str_starts_with($input, "\xEF\xBB\xBF") ? 3 : 0;
        $end = strlen($input);
        $headers = [];
        $rows = [];
        $record = 0;
        while ($pos < $end) {
            if (str_contains("\r\n", $input[$pos])) {
                self::newline($input, $pos);
                continue;
            }
            ++$record;
            $cells = [];
            do {
                if (count($cells) >= RPI_Engine::MAX_COLS) {
                    throw new RuntimeException("Too many columns in CSV record $record.");
                }
                if (($input[$pos] ?? '') === '"') {
                    $start = ++$pos;
                    while (true) {
                        $quote = strpos($input, '"', $pos);
                        if ($quote === false) {
                            throw new RuntimeException("Unclosed quoted value in CSV record $record.");
                        }
                        $pos = $quote + 1;
                        if (($input[$pos] ?? '') !== '"') break;
                        ++$pos;
                    }
                    $cells[] = str_replace('""', '"', substr($input, $start, $quote - $start));
                } else {
                    $length = strcspn($input, $delimiter . "\"\r\n", $pos);
                    $cells[] = substr($input, $pos, $length);
                    $pos += $length;
                }
                $next = $input[$pos] ?? '';
                if ($next === $delimiter) {
                    ++$pos;
                } elseif ($next === "\n" || $next === "\r") {
                    self::newline($input, $pos);
                } elseif ($next !== '') {
                    throw new RuntimeException("Unexpected text or quote in CSV record $record.");
                }
            } while ($next === $delimiter);
            if (!$headers) {
                $headers = array_map('trim', $cells);
                if (in_array('', $headers, true) || count(array_unique($headers)) !== count($headers)) {
                    throw new RuntimeException('Column names must be nonempty and unique.');
                }
                continue;
            }
            if (count($headers) !== count($cells)) {
                throw new RuntimeException("CSV record $record has an inconsistent number of columns.");
            }
            $count = count($rows) + 1;
            if ($count > RPI_Engine::MAX_ROWS || $count * count($headers) > RPI_Engine::MAX_CELLS) {
                throw new RuntimeException('Split the CSV into files of at most 1,000 rows and 50,000 data cells.');
            }
            $rows[] = array_combine($headers, $cells);
        }
        if (!$rows) throw new RuntimeException('No CSV data rows found.');
        return ['headers' => $headers, 'rows' => $rows];
    }

    private static function newline(string $input, int &$pos): void {
        $cr = $input[$pos++] === "\r";
        if ($cr && ($input[$pos] ?? '') === "\n") ++$pos;
    }
}
