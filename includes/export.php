<?php
if (!defined('ABSPATH')) exit;

/** Keyset-paged projections of allowed fields. Tokens bind the query and schema to the operator. */
final class RPI_Export {
    private static function cursor(array $payload): string {
        $bytes = base64_encode(wp_json_encode($payload));
        return $bytes . '.' . hash_hmac('sha256', $bytes, wp_salt('auth'));
    }

    private static function resume(string $token, string $signature): array {
        $parts = explode('.', $token);
        if (strlen($token)>512 || count($parts)!==2 || !hash_equals(hash_hmac('sha256',$parts[0],wp_salt('auth')),$parts[1])) {
            throw new RuntimeException('Invalid export cursor.',409);
        }
        $state = json_decode((string)base64_decode($parts[0],true),true);
        if (!is_array($state) || $state['query']!==$signature || $state['expires']<=time()) {
            throw new RuntimeException('The export expired or its selection changed. Start a fresh export.',409);
        }
        return $state;
    }

    private static function destination(array $config): string {
        if (!current_user_can('manage_options')) throw new RuntimeException('Administrator access required.',403);
        $pod = $config['pod'] ?? null;
        if (!is_string($pod)) throw new RuntimeException('Choose a Pod to export.');
        return $pod;
    }

    private static function projection(array $schema,$columns): array {
        if (!is_array($columns) || !$columns || count($columns)>200) throw new RuntimeException('Choose 1 to 200 export columns.');
        $labels = $selected = [];
        $fields = ['core'=>[], 'data'=>[], 'seo'=>[]];
        foreach ($columns as $column) {
            $key = $column['key'] ?? null;
            $label = $column['label'] ?? $key;
            $field = is_string($key) ? ($schema[$key] ?? null) : null;
            if (!$field || !($field['supported'] ?? true) || !is_string($label) || $label==='' || strlen($label)>200 ||
                $label!==sanitize_text_field($label) || in_array($label,$labels,true) || isset($selected[$key])) {
                throw new RuntimeException('Choose distinct supported fields and plain-text column labels.');
            }
            $labels[] = $label;
            $selected[$key] = $field;
            if (!in_array($key,['post_id','post_name'],true)) {
                $group = ['Core'=>'core','Pods'=>'data','SEO'=>'seo'][$field['group']];
                $fields[$group][$key] = true;
            }
        }
        return [$labels,$selected,$fields];
    }

    private static function criteria(string $pod,$filter): array {
        global $wpdb;
        if (!is_array($filter) || array_diff_key($filter,array_flip(['status','after','before','author','search','import']))) throw new RuntimeException('Invalid export filters.');
        $status = $filter['status'] ?? '';
        $statuses = RPI_Engine::EDITABLE_STATUSES;
        if ($status!=='' && !in_array($status,$statuses,true)) throw new RuntimeException('Unsupported post status.');
        $where = ['post_type=%s','post_status IN (' . implode(',',array_fill(0,$status==='' ? count($statuses) : 1,'%s')) . ')'];
        $args = array_merge([$pod],$status==='' ? $statuses : [$status]);
        foreach (['after','before'] as $name) {
            $day = $filter[$name] ?? '';
            if ($day==='') continue;
            if (!is_string($day) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$day,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) throw new RuntimeException('Choose a valid calendar date.');
            $where[] = $name==='after' ? 'post_date >= %s' : 'post_date <= %s';
            $args[] = $day . ($name==='after' ? ' 00:00:00' : ' 23:59:59');
        }
        if (!empty($filter['after']) && !empty($filter['before']) && $filter['after']>$filter['before']) throw new RuntimeException('The start date follows the end date.');
        $author = $filter['author'] ?? '';
        if ($author!=='') {
            if ((!is_int($author) && !is_string($author)) || !ctype_digit((string)$author) || (int)$author<1) throw new RuntimeException('Choose a positive author ID.');
            $where[] = 'post_author=%d';
            $args[] = (int)$author;
        }
        $search = $filter['search'] ?? '';
        if (!is_string($search) || strlen($search)>200) throw new RuntimeException('Shorten the title filter.');
        if ($search!=='') {
            $where[] = 'post_title LIKE %s';
            $args[] = '%' . $wpdb->esc_like($search) . '%';
        }
        return [$where,$args,$status==='' ? $statuses : [$status]];
    }

    private static function import_selection(string $pod, array $filter): ?array {
        if (!array_key_exists('import', $filter) || $filter['import'] === '') return null;
        $job = RPI_Journal::require_job($filter['import']);
        if ($job['pod'] !== $pod || !in_array($job['status'], ['completed','stopped'], true) || !empty($job['pending'])) {
            throw new RuntimeException('Choose a finished import for this destination.', 409);
        }
        return $job;
    }

    /** Read a bounded window of authoritative receipts, including the last journaled result. */
    private static function import_candidates(array $job, int $offset, int $limit, string $sql, array $args): array {
        global $wpdb;
        $candidates = [];
        $members = [];
        $receipts = RPI_Journal::results($job, $offset, $limit);
        if (count($receipts) !== min($limit, $job['cursor'] - $offset)) throw new RuntimeException('Incomplete export receipt window.', 409);
        foreach ($receipts as $receipt) {
            $position = ++$offset;
            if ($receipt['row'] !== $position + 1) throw new RuntimeException('The source receipt sequence is incomplete.', 409);
            $candidates[$position] = null;
            if (!in_array($receipt['status'], ['created','updated'], true) || !empty($receipt['rolled_back'])) continue;
            $id = (int)$receipt['id'];
            if ($id < 1 || !is_string($receipt['slug']) || $receipt['slug'] === '') throw new RuntimeException('The receipt has no verified record identity.', 409);
            $members[$id] = true;
            $candidates[$position] = ['id'=>$id,'slug'=>$receipt['slug']];
        }
        if ($members) {
            $placeholders = implode(',',array_fill(0,count($members),'%d'));
            $ids = $wpdb->get_col($wpdb->prepare('SELECT ID'.$sql.' AND ID IN ('.$placeholders.')', ...array_merge($args,array_keys($members))));
            if ($wpdb->last_error) throw new RuntimeException('Could not apply the export filters to the import.', 503);
            $eligible = array_fill_keys($ids, true);
            foreach ($candidates as $position => $candidate) {
                if ($candidate && !isset($eligible[$candidate['id']])) $candidates[$position] = null;
            }
        }
        return [$candidates, $offset < $job['cursor']];
    }

    public const FORMATS = ['csv', 'tsv', 'ndjson', 'json', 'xml'];

    private static function xml_text(string $text): string {
        // XML 1.0 cannot represent some valid WordPress text. Keep literal carriage returns across a round trip.
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $text) !== 0) {
            throw new RuntimeException('A field contains characters that XML cannot represent. Choose JSON for this export.');
        }
        return str_replace("\r", '&#13;', htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    /** A page is a fragment of one document, even when permissions produce an empty page. */
    private static function encode(string $format, array $labels, array $rows, bool $first, bool $last, bool $has_rows): string {
        $json_array = $format === 'json';
        $xml = $format === 'xml';
        if ($format === 'csv' || $format === 'tsv') {
            if ($first) array_unshift($rows, $labels);
            $delimiter = $format === 'tsv' ? "\t" : ',';
            $bytes = '';
            foreach ($rows as $row) {
                $cells = [];
                foreach ($row as $value) {
                    if (preg_match('/^[\s\x{feff}]*[=+@-]|^[\t\r\n]/u', $value)) $value = "'" . $value;
                    $cells[] = '"' . str_replace('"', '""', $value) . '"';
                }
                $bytes .= implode($delimiter, $cells) . "\r\n";
            }
            return $bytes;
        }
        $bytes = '';
        if ($first && $xml) $bytes = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<records>\n";
        if ($first && $json_array) $bytes = '[';
        foreach ($rows as $values) {
            if ($xml) {
                $bytes .= '<record>';
                foreach ($values as $index => $value) {
                    $bytes .= '<field name="' . self::xml_text($labels[$index]) . '">' . self::xml_text($value) . '</field>';
                }
                $bytes .= "</record>\n";
            } else {
                $object = (object)array_combine($labels, $values);
                if ($json_array && $has_rows) $bytes .= ',';
                $bytes .= json_encode($object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\r\n";
                $has_rows = true;
            }
        }
        if ($last && $xml) $bytes .= "</records>\n";
        if ($last && $json_array) $bytes .= "]\n";
        return $bytes;
    }

    /** Publish a complete projection to a new local path. Only server-side callers choose paths. */
    public static function write_file(string $output, array $config): int {
        $config['cursor'] = '';
        $config['download_format'] ??= 'csv';
        $dir = !wp_is_stream($output) ? realpath(dirname($output)) : false;
        if (!$dir || !is_dir($dir) || file_exists($output) || is_link($output)) throw new RuntimeException('Choose a new file in a local directory.');
        $temporary = tempnam($dir, '.rpi-export-');
        if ($temporary === false) throw new RuntimeException('Could not create a private export file.');
        try {
            if (realpath(dirname($temporary)) !== $dir) throw new RuntimeException('Could not create an export in the destination directory.');
            $file = fopen($temporary, 'wb');
            if (!$file) throw new RuntimeException('Could not open the private export file.');
            $total = 0;
            try {
                do {
                    $page = RPI_Schema::read_only(static fn() => RPI_Export::page($config));
                    $bytes = $page['chunk'];
                    if (fwrite($file, $bytes) !== strlen($bytes)) throw new RuntimeException('Could not write the full export page.');
                    $total += $page['count'];
                    $config['cursor'] = $page['cursor'];
                    if (wp_cache_supports('flush_runtime')) wp_cache_flush_runtime();
                } while ($config['cursor']);
                if (!fflush($file)) throw new RuntimeException('Could not flush the complete export.');
            } finally {
                fclose($file);
            }
            // Publish the complete file without replacing an existing or concurrent destination.
            if (!link($temporary, $output)) throw new RuntimeException('Could not publish the export at the chosen path.');
        } finally {
            unlink($temporary);
        }
        return $total;
    }

    public static function presets(array $data): array {
        $pod = self::destination($data);
        $schema = RPI_Engine::schema($pod);
        return RPI_Presets::library($data,'rpi_export_presets_',static function ($input) use ($pod,$schema) {
            [$labels,$selected] = self::projection($schema,$input['columns']??null);
            $filter = $input['filter']??[];
            self::criteria($pod,$filter);
            self::import_selection($pod,$filter);
            $format = $input['format']??'csv';
            if (!in_array($format,self::FORMATS,true)) throw new RuntimeException('Choose a supported export format.');
            $columns = $types = [];
            foreach (array_keys($selected) as $index=>$key) {
                $field = $schema[$key];
                $columns[] = ['key'=>$key,'label'=>$labels[$index]];
                $types[$key] = [$field['group'],$field['type'],$field['target']??'',!empty($field['multiple'])];
            }
            return ['columns'=>$columns,'types'=>$types,'filter'=>$filter,'format'=>$format];
        });
    }

    public static function page(array $config): array {
        if (isset($config['filter']['import']) && $config['filter']['import'] !== '') {
            return RPI_Journal::locked(static fn() => self::project($config));
        }
        return self::project($config);
    }

    private static function project(array $config): array {
        global $wpdb;
        $pod = self::destination($config);
        $schema = RPI_Engine::schema($pod);
        [$labels,$selected,$fields] = self::projection($schema,$config['columns']??null);
        [$where,$args,$eligible_statuses] = self::criteria($pod,$config['filter']??[]);
        $job = self::import_selection($pod, $config['filter'] ?? []);
        $limit = $config['limit'] ?? 50;
        if (!is_int($limit) || $limit<1 || $limit>100) throw new RuntimeException('Choose a page size from 1 to 100.');
        $format = $config['download_format'] ?? null;
        if ($format !== null && !in_array($format, self::FORMATS, true)) throw new RuntimeException('Choose a supported export format.');
        $scope = [get_current_blog_id(),get_current_user_id(),$pod,$selected,$labels,$where,$args];
        if ($format !== null) $scope[] = $format;
        if ($job) $scope[] = ['import'=>$job['token'],'revision'=>$job['receipt_revision'] ?? 0,'committed'=>$job['cursor']];
        $signature = hash('sha256',serialize($scope));
        $token = $config['cursor'] ?? '';
        if (!is_string($token)) throw new RuntimeException('Invalid export cursor.');
        $sql = ' FROM '.$wpdb->posts.' WHERE '.implode(' AND ',$where);
        if ($token==='') {
            if ($job) $upper = $job['cursor'];
            else {
                $upper = $wpdb->get_var($wpdb->prepare('SELECT MAX(ID)'.$sql,...$args));
                if ($wpdb->last_error) throw new RuntimeException('Could not read export bounds.',503);
            }
            $state = ['query'=>$signature,'last'=>0,'upper'=>(int)$upper,'expires'=>time()+HOUR_IN_SECONDS];
        } else {
            $state = self::resume($token,$signature);
        }
        if ($job) {
            [$candidates, $more] = self::import_candidates($job, $state['last'], $limit, $sql, $args);
        } else {
            $ids = $wpdb->get_col($wpdb->prepare('SELECT ID'.$sql.' AND ID>%d AND ID<=%d ORDER BY ID ASC LIMIT %d',
                ...array_merge($args,[$state['last'],$state['upper'],$limit+1])));
            if ($wpdb->last_error) throw new RuntimeException('Could not read the next export page.',503);
            $more = count($ids)>$limit;
            $candidates = [];
            foreach (array_slice($ids,0,$limit) as $id) $candidates[(int)$id] = ['id'=>(int)$id];
        }
        $rows = [];
        $bytes = 0;
        foreach ($candidates as $position => $candidate) {
            $id = $candidate['id'] ?? 0;
            $post = $id ? get_post($id) : null;
            if (!$post || $post->post_type!==$pod || !in_array($post->post_status,$eligible_statuses,true) ||
                !current_user_can('read_post',$id) || !current_user_can('edit_post',$id)) {
                $state['last'] = $position;
                continue;
            }
            if (isset($candidate['slug']) && $post->post_name !== $candidate['slug']) {
                throw new RuntimeException('A record slug has changed since this import. Inspect its receipt before exporting.', 409);
            }
            $values = RPI_Engine::values($pod,$id,$fields,$schema) + ['post_id'=>(string)$id,'post_name'=>$post->post_name];
            $record = [];
            foreach ($selected as $key=>$field) {
                $value = $values[$key];
                if (RPI_Engine::is_reference($field)) {
                    foreach ((array)$value as $related) {
                        if ($related && (get_post_type($related)!==$field['target'] || !current_user_can('read_post',$related))) {
                            throw new RuntimeException('A selected relationship contains an unavailable record.',403);
                        }
                    }
                }
                $record[] = is_array($value) ? implode('|',$value) : (string)$value;
            }
            $size = strlen(wp_json_encode($record));
            if ($size>RPI_Engine::MAX_BYTES) throw new RuntimeException('A record exceeds the export page limit. Select fewer columns.');
            if ($rows && $bytes+$size>1048576) { $more = true; break; }
            $state['last'] = $position;
            $bytes += $size;
            $rows[] = $record;
        }
        if ($format === null) return ['headers'=>$labels,'rows'=>$rows,'cursor'=>$more ? self::cursor($state) : null];
        $has_rows = !empty($state['emitted']);
        $chunk = self::encode($format, $labels, $rows, $token === '', !$more, $has_rows);
        $state['emitted'] = $has_rows || (bool)$rows;
        return ['chunk'=>$chunk,'count'=>count($rows),'cursor'=>$more ? self::cursor($state) : null];
    }
}
