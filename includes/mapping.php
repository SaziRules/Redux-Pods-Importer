<?php
if (!defined('ABSPATH')) exit;

final class RPI_Mapping {
    public static function norm(string $value): string {
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', '_', $value), '_');
    }

    public static function explain(array $headers, array $schema): array {
        $details = [];
        $exact = [];
        foreach ($schema as $key => $field) {
            $available = ($field['supported'] ?? true) && empty($field['manual_only']);
            if ($available && in_array($key, $headers, true)) $exact[$key] = true;
        }
        $claims = [];
        $candidates = [];
        foreach ($schema as $key => $field) {
            $details[$key] = ['column'=>null, 'confidence'=>'none', 'reason'=>'No matching header.'];
            if (($field['supported'] ?? true) === false || !empty($field['manual_only'])) {
                $details[$key]['reason'] = $field['reason'] ?? 'Choose this mapping explicitly.';
                continue;
            }
            if (isset($exact[$key])) {
                $details[$key] = ['column'=>$key, 'confidence'=>'exact', 'reason'=>'Exact machine name.'];
                continue;
            }
            $names = [self::norm($key)=>'Normalized machine name.'];
            $names[self::norm($field['label'])] ??= 'Field label.';
            foreach ($field['aliases'] ?? [] as $alias) $names[self::norm($alias)] ??= 'Recognized alias.';
            foreach ($headers as $header) {
                $name = self::norm($header);
                if ($name === '' || isset($exact[$header]) || !isset($names[$name])) continue;
                $candidates[$key][] = [$header, $names[$name]];
                $claims[$header][] = $key;
            }
        }
        foreach ($candidates as $key => $hits) {
            [$header, $reason] = $hits[0];
            if (count($hits) === 1 && count($claims[$header]) === 1) {
                $details[$key] = ['column'=>$header, 'confidence'=>'suggested', 'reason'=>$reason];
            } else {
                $details[$key]['reason'] = 'Ambiguous match. Choose a source column manually.';
            }
        }
        return $details;
    }
}
