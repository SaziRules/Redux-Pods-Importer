<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/csv.php';
require_once __DIR__ . '/post-identity.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/reference-storage.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/mapping.php';
require_once __DIR__ . '/rules.php';

/** Supplies a recovery identity when a content API fails after the record is known. */
final class RPI_Row_Write_Error extends RuntimeException {
    public function __construct(public int $record_id, Throwable $cause) {
        parent::__construct("Record $record_id may be partially written. " . $cause->getMessage(), 0, $cause);
    }
}

final class RPI_Engine {
    const CREATION_META = '_rpi_creation_id';
    const MAX_BYTES = 4194304;
    const MAX_ROWS = 1000;
    const MAX_COLS = 200;
    const MAX_CELLS = 50000;
    const LIVE_STATUSES = ['publish', 'future', 'private'];
    const EDITABLE_STATUSES = ['publish', 'future', 'private', 'draft', 'pending'];
    const SEO = [
        'seo_title' => ['SEO title','_yoast_wpseo_title',['meta_title','seo_title']],
        'seo_description' => ['SEO description','_yoast_wpseo_metadesc',['meta_description','seo_description']],
        'seo_focus' => ['Focus keyphrase','_yoast_wpseo_focuskw',['primary_keyword','focus_keyword','focus_keyphrase']],
        'seo_canonical' => ['Canonical URL','_yoast_wpseo_canonical',['canonical_url']],
        'seo_og_title' => ['Social title','_yoast_wpseo_opengraph-title',['og_title']],
        'seo_og_description' => ['Social description','_yoast_wpseo_opengraph-description',['og_description']],
        'seo_breadcrumb' => ['Breadcrumb title','_yoast_wpseo_bctitle',['breadcrumb_label']],
    ];

    public static function discover(): array { return RPI_Schema::discover(); }
    public static function schema(string $type): array { return RPI_Schema::fields($type); }
    public static function norm($s): string { return RPI_Mapping::norm((string) $s); }
    public static function parse_csv(string $path, string $delimiter=','): array { return RPI_CSV::parse($path, $delimiter); }
    public static function mapping_details(array $headers, array $schema): array { return RPI_Mapping::explain($headers, $schema); }
    public static function auto_map(array $headers, array $schema): array {
        $map = [];
        foreach (self::mapping_details($headers, $schema) as $key => $detail) {
            if ($detail['column'] !== null) $map[$key] = $detail['column'];
        }
        return $map;
    }

    /** Supply approved Yoast metadata before WordPress fires its post-save indexing hooks. */
    public static function post_fields(array $core, array $seo): array {
        foreach ($seo as $key=>$value) $core['meta_input'][self::seo_meta_key($key)] = $value;
        return $core;
    }

    public static function seo_meta_key(string $destination): string {
        $key = str_starts_with($destination, 'yoast:') ? substr($destination, 6) : $destination;
        if (!isset(self::SEO[$key])) throw new RuntimeException('Unknown SEO destination.');
        return self::SEO[$key][1];
    }

    private static function lookup(string $type, array $query): array {
        // Include custom and hidden statuses in duplicate detection. Only the explicit editable statuses may be written.
        return array_map('intval', get_posts($query + [
            'post_type'=>$type, 'post_status'=>array_values(get_post_stati()), 'numberposts'=>2,
            'fields'=>'ids', 'suppress_filters'=>true, 'orderby'=>'ID', 'order'=>'ASC',
        ]));
    }

    private static function lookup_title(string $type, string $title): array {
        $statuses = array_values(array_diff(get_post_stati(), ['trash', 'auto-draft']));
        return self::lookup($type, ['title'=>$title, 'post_status'=>$statuses]);
    }

    public static function matches(string $type, string $slug): array {
        return self::lookup($type, ['name'=>$slug]);
    }

    public static function is_reference(array $field): bool { return in_array($field['type'],['pick','file'],true); }

    public static function relationship(array $field, string $value, string $delimiter): mixed {
        $tokens = $field['multiple'] ? explode($delimiter, $value) : [$value];
        $ids = [];
        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '') throw new RuntimeException('Empty relationship token.');
            $target = $field['target'];
            if ($field['type']==='file') {
                $found = [RPI_Media::id($field,$token)];
            } elseif (str_starts_with($token,'slug:')) {
                $slug=substr($token,5);
                $found=$slug!=='' && sanitize_title($slug)===$slug ? self::matches($target,$slug) : [];
            } elseif (ctype_digit($token)) {
                $found = [(int) $token];
            } else {
                $found = sanitize_title($token) === $token ? self::matches($target, $token) : [];
                if (!$found) {
                    $found = self::lookup_title($target, $token);
                    if (count($found) === 1 && get_post_field('post_title', $found[0], 'raw') !== $token) $found = [];
                }
            }
            if (count($found) !== 1 || !$found[0]) throw new RuntimeException("Missing or ambiguous relationship: $token ($target).");
            $post = get_post($found[0]);
            if (!$post || $post->post_type !== $target || ($field['type']!=='file' && !in_array($post->post_status, $field['target_statuses'], true))
                || !current_user_can('read_post', $post->ID)) throw new RuntimeException("Unavailable relationship: $token ($target).");
            if (in_array((int) $post->ID, $ids, true)) throw new RuntimeException("Duplicate relationship: $token.");
            $ids[] = (int) $post->ID;
        }
        if (!empty($field['limit']) && count($ids) > $field['limit']) throw new RuntimeException('Too many related records for this field.');
        return $field['multiple'] ? $ids : $ids[0];
    }

    public static function convert(array $field, string $value, string $delimiter): mixed {
        if (trim($value) === '') {
            if (!empty($field['required'])) throw new RuntimeException('Required field cannot be blank.');
            if ($field['type'] === 'boolean') return 0;
            return self::is_reference($field) ? ($field['multiple'] ? [] : 0) : '';
        }
        if (!empty($field['max_length']) && preg_match_all('/./us', $value) > $field['max_length']) {
            throw new RuntimeException('Value exceeds the configured field length.');
        }
        switch ($field['type']) {
            case 'file':
            case 'pick': return self::relationship($field, $value, $delimiter);
            case 'number':
            case 'currency':
                $value = trim($value);
                if (!preg_match('/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)$/D', $value)) throw new RuntimeException('Expected a decimal number.');
                if (!isset($field['numeric_options'], $field['numeric_format']) || !class_exists('PodsForm')) {
                    throw new RuntimeException('Pods numeric formatting is unavailable.');
                }
                // The native validator rejects an explicit plus. Submit the same decimal string tested here.
                $value = ltrim($value, '+');
                $encoded = PodsForm::pre_save($field['type'], $value, null, $field['key'], $field['numeric_options']);
                if (!is_string($encoded) || self::stored($field, $encoded) !== self::stored($field, $value)) {
                    throw new RuntimeException('The Pods field would change this number. Check its decimal precision and number format.');
                }
                return $value;
            case 'boolean':
                $value = strtolower(trim($value));
                if (in_array($value, ['1','true','yes','on'], true)) return 1;
                if (in_array($value, ['0','false','no','off'], true)) {
                    if (!empty($field['required']) && ($field['yes_required'] ?? true)) {
                        throw new RuntimeException('Required checkbox field must be affirmative.');
                    }
                    return 0;
                }
                throw new RuntimeException('Expected yes/no or 1/0.');
            case 'website':
                if (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $value) || parse_url($value, PHP_URL_USER) !== null) {
                    throw new RuntimeException('Expected an absolute HTTP(S) URL without credentials.');
                }
                return esc_url_raw($value, ['http','https']);
            case 'email':
                if (!is_email($value)) throw new RuntimeException('Invalid email address.');
                return sanitize_email($value);
            case 'wysiwyg':
            case 'paragraph': return wp_kses_post($value);
            default: return sanitize_text_field($value);
        }
    }

    private static function identify(string $type, string $key, string $value): array {
        if ($key === 'post_name') return self::matches($type, $value);
        if ($key === 'post_id') {
            if ($value === '') return [];
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$id || !($p = get_post($id)) || $p->post_type !== $type) {
                throw new RuntimeException('Post ID must identify an existing record in the selected post type.');
            }
            return [(int) $id];
        }
        // Eligible identity fields are configured unique, nonrepeatable text-like fields in meta storage.
        return self::lookup($type, ['meta_query'=>[['key'=>$key, 'value'=>$value, 'compare'=>'=','type'=>'BINARY']]]);
    }

    private static function unique_match(string $type, string $key, string $value): int {
        $ids = self::identify($type, $key, $value);
        if (count($ids) > 1) throw new RuntimeException('Ambiguous record match.');
        return $ids[0] ?? 0;
    }

    public static function plan(string $type, array $csv, array $mapping, array $opts): array {
        return iterator_to_array(self::plan_rows($type,$csv,$mapping,$opts),false);
    }

    public static function plan_rows(string $type,array $csv,array $mapping,array $opts,int $max_bytes=self::MAX_BYTES): Generator {
        $schema = self::schema($type);
        $hash = hash('sha256', serialize($schema));
        $mode = $opts['mode'] ?? 'upsert';
        $delimiter = $opts['relationship_delimiter'] ?? '|';
        $preserve = $opts['preserve_blank'] ?? true;
        $match = $opts['match_by'] ?? 'post_name';
        if (!in_array($mode, ['upsert','create','update'], true) || !in_array($delimiter, ['|',',',';'], true) || !is_bool($preserve)) {
            throw new RuntimeException('Invalid import options.');
        }
        foreach ($mapping as $key => $column) {
            if (!isset($schema[$key]) || !($schema[$key]['supported'] ?? true) || !in_array($column, $csv['headers'], true)) {
                throw new RuntimeException('Unsupported destination or source column: ' . $key);
            }
        }
        if (!is_string($match) || !isset($mapping[$match]) || (!in_array($match, ['post_name','post_id'], true) && empty($schema[$match]['unique']))) {
            throw new RuntimeException('Choose a supported identity and map it to a source column.');
        }
        $rules = RPI_Rules::validate($opts['rules'] ?? [], $csv['headers']);
        $processed_bytes = 0;
        $matched_ids = [];
        $seen = $slugs = $titles = $unique_values = [];
        $pt = get_post_type_object($type);
        foreach ($csv['rows'] as $index => $row) {
            $excluded = '';
            $rule_error = null;
            try {
                if ($rules) $excluded = RPI_Rules::apply($row,$rules);
            } catch (UnexpectedValueException $error) {
                $rule_error = $error->getMessage();
            }
            if ($rules) {
                $processed_bytes += array_sum(array_map('strlen', $row));
                if ($processed_bytes > $max_bytes) throw new RuntimeException('Transformed rows exceed the source size limit.');
            }
            $slug = isset($mapping['post_name']) ? trim($row[$mapping['post_name']]) : '';
            $identity = trim($row[$mapping[$match]]);
            $item = ['row'=>$index + 2, 'slug'=>$slug, 'id'=>0, 'action'=>'', 'errors'=>[], 'warnings'=>[],
                'core'=>[], 'data'=>[], 'seo'=>[], 'changes'=>[], 'relationships'=>[],
                'required_checks'=>[], 'identity'=>['key'=>$match, 'value'=>$identity], 'schema_hash'=>$hash, 'delimiter'=>$delimiter];
            if ($rule_error!==null) {
                $item['errors'][]=$rule_error;
                yield $item;
                continue;
            }
            if ($excluded !== '') {
                $item['action'] = 'skip';
                $item['reason'] = $excluded;
                $item['warnings'][] = $excluded;
                yield $item;
                continue;
            }
            try {
                if (($slug !== '' && sanitize_title($slug) !== $slug) || ($match === 'post_name' && $slug === '')) {
                    throw new RuntimeException('Supply a normalized post slug.');
                }
                if ($match !== 'post_id' && $identity === '') throw new RuntimeException('Missing record identity.');
                if (!in_array($match, ['post_id','post_name'], true) && self::convert($schema[$match], $identity, $delimiter) !== $identity) {
                    throw new RuntimeException('Unique match value changes during validation.');
                }
                if ($identity !== '' && isset($seen[$identity])) throw new RuntimeException('Duplicate identity in CSV.');
                if ($slug !== '' && isset($slugs[$slug])) throw new RuntimeException('Duplicate slug in CSV.');
                $seen[$identity] = true;
                if ($slug !== '') $slugs[$slug] = true;
                $id = self::unique_match($type, $match, $identity);
                $item['id'] = $id;
                if ($id) {
                    if (isset($matched_ids[$id])) {
                        throw new RuntimeException('This record also matches source row ' . $matched_ids[$id] . '.');
                    }
                    $matched_ids[$id] = $item['row'];
                }
                $p = $id ? get_post($id) : null;
                if ($id && (!$p || !in_array($p->post_status, self::EDITABLE_STATUSES, true) || !current_user_can('edit_post', $id))) {
                    throw new RuntimeException('The matching record is unavailable for editing.');
                }
                if ($id && $slug !== '' && $slug !== $p->post_name) throw new RuntimeException('Mapped slug differs from the existing permalink slug.');
                if ($p) $item['slug'] = $p->post_name;
                if (($id && $mode === 'create') || (!$id && $mode === 'update')) {
                    $item['action'] = 'skip';
                    yield $item;
                    continue;
                }
                if (!$id && ($slug === '' || !current_user_can($pt->cap->create_posts) || self::matches($type, $slug))) {
                    throw new RuntimeException('Draft creation requires permission and an unused explicit slug.');
                }
                $item['action'] = $id ? 'update' : 'create';
                $item['status'] = $p ? $p->post_status : 'draft';
                $item['modified'] = $p ? $p->post_modified_gmt : '';
                if (in_array($item['status'], self::LIVE_STATUSES, true)) $item['warnings'][] = 'Explicit live-record approval required.';
                foreach ($schema as $key => $field) {
                    if ($key === 'post_name' || $key === 'post_id') continue;
                    $raw = isset($mapping[$key]) ? $row[$mapping[$key]] : null;
                    if ($raw === null || ($preserve && trim($raw) === '')) {
                        if (empty($field['required'])) continue;
                        if ($id) {
                            if (empty($field['supported'])) $item['errors'][] = "Cannot verify restricted required field: $key.";
                            else $item['required_checks'][$key] = true;
                            continue;
                        }
                        $raw = $field['default'] ?? null;
                        if ($raw === null || empty($field['supported'])) {
                            $item['errors'][] = "Missing required field: $key.";
                            continue;
                        }
                    }
                    try {
                        $value = self::convert($field, $raw, $delimiter);
                        if (!empty($field['unique']) && $value !== '') {
                            $existing = self::unique_match($type, $key, (string) $value);
                            if (($existing && $existing !== $id) || isset($unique_values[$key][$value])) {
                                throw new RuntimeException('Duplicate unique field value.');
                            }
                            $unique_values[$key][$value] = true;
                        }
                        if ($key === $match && $value !== $identity) throw new RuntimeException('Identity must match the stored form exactly.');
                        if ($key === 'post_title' && $value === '') throw new RuntimeException('Post title cannot be blank.');
                        if (!empty($field['required']) && $value === '') throw new RuntimeException('Required field became empty.');
                        if (self::is_reference($field) && trim($raw) !== '') $item['relationships'][$key] = $raw;
                        $bucket = ['Core'=>'core', 'SEO'=>'seo', 'Pods'=>'data'][$field['group']];
                        $item[$bucket][$key] = $value;
                    } catch (RuntimeException $error) {
                        $item['errors'][] = "$key: " . $error->getMessage();
                    }
                }
                if (!$id) {
                    $title = $item['core']['post_title'] ?? '';
                    if ($title === '') throw new RuntimeException('New drafts need a mapped title.');
                    if (isset($titles[$title])) throw new RuntimeException('Multiple drafts would have the same title.');
                    $titles[$title] = true;
                    if (self::lookup_title($type, $title)) throw new RuntimeException('A record with the same title already exists.');
                }
                self::check_required($type, $id, $item['required_checks'], $schema);
                if ($id) $item['before_storage'] = self::storage($id,$item,$schema);
                $before = $id ? self::values($type, $id, $item, $schema) : [];
                if ($id) {
                    $layouts = RPI_Reference_Storage::checkpoint($type,$id,$item['data'],$schema,$before);
                    if ($layouts) $item['reference_layouts'] = $layouts;
                }
                foreach ($item['core'] + $item['data'] + $item['seo'] as $key => $after) {
                    $item['changes'][$key] = ['before'=>$before[$key] ?? null, 'after'=>self::stored($schema[$key], $after)];
                }
                if ($id && !$item['errors'] && !array_filter($item['changes'], static fn($diff) => $diff['before'] !== $diff['after'])) {
                    $item['action'] = 'skip';
                    $item['warnings'] = [];
                }
            } catch (RuntimeException $error) {
                $item['errors'][] = $error->getMessage();
            }
            yield $item;
        }
    }

    private static function check_required(string $type, int $id, array $keys, array $schema): void {
        if (!$keys) return;
        $values = self::values($type, $id, ['data'=>$keys, 'core'=>[], 'seo'=>[]], $schema);
        foreach ($values as $key => $value) {
            if ($value === '' || $value === [] || (self::is_reference($schema[$key]) && !$value)
                || ($schema[$key]['type'] === 'boolean' && ($schema[$key]['yes_required'] ?? true) && !$value)) {
                throw new RuntimeException("Required field is empty: $key.");
            }
        }
    }

    /** Compare database representations without rounding decimal strings or treating an unchecked box as missing. */
    private static function stored(array $field, $value): mixed {
        if (self::is_reference($field)) {
            if ($value === false || $value === null || $value === '' || $value === 0 || $value === '0') $value = [];
            $ids = [];
            foreach ((array) $value as $id) {
                if (!is_numeric($id) || (int) $id <= 0) throw new RuntimeException('Pods returned an unrecognized related ID.');
                $ids[] = (int) $id;
            }
            if (empty($field['multiple']) && count($ids) > 1) throw new RuntimeException('Multiple values in single relationship.');
            return $field['multiple'] ? $ids : ($ids[0] ?? 0);
        }
        if ($field['type'] === 'boolean' && is_bool($value)) return (int) $value;
        if ($value === null || $value === false) $value = '';
        if (!is_scalar($value)) throw new RuntimeException('Unexpected stored value shape.');
        if ($value !== '' && $field['type'] === 'boolean') {
            if (!in_array((string) $value, ['0','1'], true)) throw new RuntimeException('Unexpected stored boolean.');
            return (int) $value;
        }
        $s = (string) $value;
        if (in_array($field['type'], ['currency','number'], true) && preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/D', $s, $m) && $s !== '') {
            $whole = ltrim($m[2], '0');
            $fraction = rtrim($m[3] ?? '', '0');
            $number = ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
            return $number !== '0' && $m[1] === '-' ? '-' . $number : $number;
        }
        return $s;
    }

    /** Preserve absence and detect physical metadata drift that normalized field reads can hide. */
    public static function storage(int $id,array $item,array $schema): array {
        $state = [];
        foreach ($item['data'] + $item['seo'] as $key=>$_) {
            $field = $schema[$key];
            if (self::is_reference($field)) continue;
            $meta = $field['group']==='SEO' ? self::seo_meta_key($key) : $key;
            $raw = get_post_meta($id,$meta,false);
            if (count($raw)>1 || ($raw && !is_scalar($raw[0]))) {
                throw new RuntimeException("The single-valued field $key contains ambiguous metadata.",409);
            }
            $state[$key] = $raw ? ['digest'=>hash('sha256',(string)$raw[0])] : null;
            if ($raw && in_array($field['type'],['currency','number'],true)) $state[$key]['literal'] = (string)$raw[0];
        }
        ksort($state);
        return $state;
    }

    public static function values(string $type, int $id, array $item, ?array $schema = null): array {
        if (!$id || get_post_type($id) !== $type) throw new RuntimeException('Record identity changed.');
        $schema ??= self::schema($type);
        $values = [];
        $pod = $item['data'] ? pods($type, $id) : null;
        foreach ($item['core'] + $item['data'] + $item['seo'] as $key => $_) {
            if (!isset($schema[$key]) || !($schema[$key]['supported'] ?? true)) throw new RuntimeException("Unavailable field: $key.");
            $field = $schema[$key];
            switch ($field['group']) {
                case 'Core': $value = get_post_field($key, $id, 'raw'); break;
                case 'SEO': $value = get_post_meta($id, self::seo_meta_key($key), true); break;
                case 'Pods':
                    $value = self::is_reference($field)
                        ? $pod->field(['name'=>$key, 'output'=>'ids', 'raw'=>true])
                        : $pod->raw($key);
                    break;
                default: throw new RuntimeException("Unexpected destination: $key.");
            }
            $values[$key] = self::stored($field, $value);
        }
        ksort($values);
        return $values;
    }

    public static function write(string $type, array $item, bool $allowLive, ?string $creation_id = null): int {
        $schema = self::schema($type);
        if ($item['errors'] || !in_array($item['action'], ['create','update'], true)
            || hash('sha256', serialize($schema)) !== $item['schema_hash']) {
            throw new RuntimeException('The approved plan is no longer valid. Run preflight again.');
        }
        $id = (int) $item['id'];
        $slug = $item['slug'];
        $identity = $item['identity'];
        if (self::unique_match($type, $identity['key'], $identity['value']) !== $id) throw new RuntimeException('Record match changed since preflight.');
        if ($id) {
            $post = get_post($id);
            if (!$post || $post->post_type !== $type || $post->post_name !== $slug || $post->post_status !== $item['status']
                || $post->post_modified_gmt !== $item['modified'] || !current_user_can('edit_post', $id)) {
                throw new RuntimeException('Record or edit permission changed since preflight.');
            }
            if (in_array($post->post_status, self::LIVE_STATUSES, true) && !$allowLive) throw new RuntimeException('Confirm the live-record update.');
            $current = self::values($type,$id,$item,$schema);
            if (isset($item['reference_layouts'])) RPI_Reference_Storage::checkpoint($type,$id,$item['data'],$schema,$current,$item['reference_layouts']);
            foreach ($current as $key => $value) {
                if ($value !== $item['changes'][$key]['before']) throw new RuntimeException("Field changed since preflight: $key.");
            }
        } elseif (!current_user_can(get_post_type_object($type)->cap->create_posts) || self::matches($type, $slug)
            || self::lookup_title($type, $item['core']['post_title'])) {
            throw new RuntimeException('Draft permission or identity changed since preflight.');
        }
        self::check_required($type, $id, $item['required_checks'], $schema);
        foreach ($item['data'] as $key => $value) {
            if (empty($schema[$key]['unique']) || $value === '') continue;
            $owner = self::unique_match($type, $key, (string) $value);
            if ($owner && $owner !== $id) throw new RuntimeException("Unique value already in use: $key.");
        }
        foreach ($item['relationships'] as $key => $raw) {
            if (self::relationship($schema[$key], $raw, $item['delimiter']) !== $item['data'][$key]) {
                throw new RuntimeException("Relationship changed since preflight: $key.");
            }
        }
        $post_fields = self::post_fields($item['core'],$item['seo']);
        if (!$id) {
            if ($creation_id !== null) {
                $post_fields['meta_input'] = [self::CREATION_META => $creation_id] + ($post_fields['meta_input'] ?? []);
            }
            $created = wp_insert_post(wp_slash($post_fields + ['post_type'=>$type, 'post_name'=>$slug, 'post_status'=>'draft']), true);
            if (is_wp_error($created) || !$created) throw new RuntimeException(is_wp_error($created) ? $created->get_error_message() : 'Draft creation failed.');
            $id = (int) $created;
        }
        try {
            if (get_post_field('post_name', $id, 'raw') !== $slug) throw new RuntimeException('WordPress changed the requested slug.');
            RPI_Post_Identity::preserve($id, static function () use ($id, $item, $type, $post_fields) {
                if ($item['data']) {
                    $saved = pods($type, $id)->save($item['data'], null, $id, ['allow_custom_fields'=>false]);
                    if (is_wp_error($saved) || !is_numeric($saved) || (int) $saved !== $id) throw new RuntimeException('Pods did not confirm the record save.');
                }
                if ($item['id'] && $post_fields) {
                    $saved = wp_update_post(wp_slash(['ID'=>$id] + $post_fields), true);
                    if (is_wp_error($saved) || !$saved) throw new RuntimeException('Core update failed.');
                }
            });
            $post = get_post($id);
            if (!$post || $post->post_type !== $type || $post->post_name !== $slug || $post->post_status !== $item['status']) {
                throw new RuntimeException('Post identity or status changed.');
            }
            foreach (self::values($type, $id, $item, $schema) as $key => $value) {
                if ($value !== $item['changes'][$key]['after']) throw new RuntimeException("Persisted value differs from the approved value: $key.");
            }
            return $id;
        } catch (Throwable $error) {
            throw new RPI_Row_Write_Error($id, $error);
        }
    }
}
