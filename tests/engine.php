<?php
// Isolated contract tests for the engine. WordPress and Pods below are in-memory doubles.
if (PHP_SAPI !== 'cli') exit;
if (!defined('ABSPATH')) define('ABSPATH', __DIR__);
define('WPSEO_VERSION', 'fixture');
require_once __DIR__ . '/post-hook-fixture.php';
require __DIR__ . '/../includes/engine.php';

function check($value, string $description): void {
    if (!$value) throw new RuntimeException($description);
    echo "PASS $description\n";
}
function denied(callable $run, string $description): void {
    try { $run(); } catch (RuntimeException $error) { check(true, $description); return; }
    throw new RuntimeException('Expected refusal: ' . $description);
}

final class FieldDouble extends ArrayObject {
    public function get_group_object() { return new self(['label'=>'Course details']); }
    public function get_label() { return $this['label']; }
    public function is_conditional_logic_enabled() { return !empty($this['conditional']); }
    public function is_repeatable() { return false; }
    public function get_related_object_name() { return 'course'; }
    public function get_related_object_type() { return 'post_type'; }
    public function get_single_multi() { return $this['multiple'] ?? 'single'; }
    public function get_limit() { return $this['limit'] ?? 1; }
    public function get_bidirectional_field() { return null; }
}
final class PodDouble extends ArrayObject {
    public function get_object_fields() { return ['post_content'=>['name'=>'post_content','alias'=>['content']]]; }
    public function get_fields() { return $GLOBALS['fields']; }
    public function get_field($key) { return $GLOBALS['fields'][$key] ?? null; }
}
function pods_api() {
    return new class {
        public function load_pod($args) { return new PodDouble(['id'=>1,'type'=>'post_type', 'storage'=>'meta']); }
    };
}
function pods_relationship_meta_storage_enabled($field,$pod) { return false; }
function pods_podsrel_enabled($field,$context) { return true; }
$wpdb = new class {
    public string $prefix = 'wp_';
    public string $last_error = '';
    public function prepare($query, ...$args) {
        if (!str_contains($query,'SELECT related_item_id FROM wp_podsrel')) throw new LogicException('Unexpected fixture query.');
        return $args;
    }
    public function get_col($args) {
        [, $field_id, $post_id] = $args;
        $field = array_keys($GLOBALS['fields'])[$field_id - 1];
        $value = $GLOBALS['meta'][$post_id][$field] ?? [];
        return $value ? (array)$value : [];
    }
};
function pods_permission($object) { return true; }
function pods_has_permissions($object) { return !empty($object['restricted']); }
function get_post_types($args) {
    $cap = (object)['edit_posts'=>'edit_courses', 'create_posts'=>'create_courses'];
    return ['course'=>(object)['label'=>'Course','cap'=>$cap]];
}
function get_post_type_object($type) { return get_post_types([])[$type]; }
function post_type_exists($type) { return $type === 'course'; }
function current_user_can($cap, $id = null) { return $GLOBALS['permit']; }
function get_current_blog_id() { return 1; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return get_post($id)->post_type; }
function get_post_field($key, $id, $context) { return get_post($id)->$key; }
function get_post_meta($id, $key, $single) {
    if ($single) return $GLOBALS['meta'][$id][$key] ?? '';
    return isset($GLOBALS['meta'][$id][$key]) ? [$GLOBALS['meta'][$id][$key]] : [];
}
function update_post_meta($id, $key, $value) { $GLOBALS['meta'][$id][$key] = $value; }
function get_post_stati() { return ['publish','draft','trash','pending','future','private']; }
function get_posts($query) {
    $out = [];
    foreach ($GLOBALS['posts'] as $post) {
        if ($post->post_type !== $query['post_type']) continue;
        if (isset($query['post_status']) && !in_array($post->post_status, (array) $query['post_status'], true)) continue;
        if (isset($query['name']) && $post->post_name !== $query['name']) continue;
        if (isset($query['title']) && $post->post_title !== $query['title']) continue;
        if (isset($query['meta_query'])) {
            $condition = $query['meta_query'][0];
            if (get_post_meta($post->ID, $condition['key'], true) !== $condition['value']) continue;
        }
        $out[] = $post->ID;
    }
    return $out;
}
function sanitize_title($s) { return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $s), '-')); }
function is_wp_error($v) { return false; }
function wp_slash($v) { return $v; }
function wp_kses_post($v) { return strip_tags($v, '<p><b>'); }
function sanitize_text_field($v) { return trim(strip_tags($v)); }
function esc_url_raw($v) { return $v; }
function wp_insert_post($data, $return_error) {
    $id = max(array_keys($GLOBALS['posts'])) + 1;
    foreach ($data['meta_input'] ?? [] as $key=>$value) update_post_meta($id,$key,$value);
    unset($data['meta_input']);
    $GLOBALS['posts'][$id] = (object)($data + ['ID'=>$id, 'guid'=>'draft-'.$id, 'post_date'=>'local', 'post_date_gmt'=>'gmt', 'post_modified_gmt'=>'clock', 'post_excerpt'=>'', 'post_content'=>'']);
    return $id;
}
function wp_update_post($data, $return_error) {
    foreach ($data['meta_input'] ?? [] as $key=>$value) update_post_meta($data['ID'],$key,$value);
    unset($data['meta_input']);
    $data = apply_filters('wp_insert_post_data', $data, $data);
    $p = get_post($data['ID']);
    foreach ($data as $key => $value) $p->$key = $value;
    return $p->ID;
}
function pods($type, $id = 0) {
    return new class($id) {
        public function __construct(private int $id) {}
        public function save($data, $value, $id, $params) {
            if ($params['allow_custom_fields'] !== false) throw new RuntimeException('Unexpected permission for unconfigured fields.');
            if (!$GLOBALS['drop_write']) foreach ($data as $key => $v) $GLOBALS['meta'][$id][$key] = $v;
            return $id;
        }
        public function raw($key) { return get_post_meta($this->id, $key, true); }
        public function field($params) {
            if ($params['output'] !== 'ids' || !$params['raw']) throw new RuntimeException('Expected native ID readback.');
            return $this->raw($params['name']);
        }
    };
}

$fields = [];
foreach ([
    'enabled'=>['type'=>'boolean'], 'code'=>['unique'=>1], 'headline'=>['required'=>1,'default_value'=>'Untitled'],
    'seo_title'=>[], 'intro'=>['type'=>'wysiwyg'], 'credit'=>['type'=>'number'],
    'parent'=>['type'=>'pick','pick_post_status'=>['draft','publish']], 'published_parent'=>['type'=>'pick'],
    'legacy_parent'=>['type'=>'pick','post_status'=>'draft'],
    'csv_parent'=>['type'=>'pick','pick_post_status'=>'publish, draft'],
    'invalid_parent'=>['type'=>'pick','pick_post_status'=>'unavailable'],
    'related'=>['type'=>'pick','multiple'=>'multi','limit'=>2,'pick_post_status'=>['_pods_any']], 'conditional'=>['conditional'=>1], 'hidden_info'=>['restricted'=>1], 'post_content'=>[], 'content'=>[],
] as $key => $options) {
    $fields[$key] = new FieldDouble($options + ['id'=>count($fields)+1,'name'=>$key,'label'=>ucfirst($key),'type'=>'text']);
}
$post = (object)['ID'=>5, 'post_type'=>'course', 'post_status'=>'publish', 'post_name'=>'algebra',
    'guid'=>'original-guid', 'post_date'=>'local', 'post_date_gmt'=>'gmt', 'post_title'=>'Old', 'post_excerpt'=>'', 'post_content'=>'Hand authored', 'post_modified_gmt'=>'clock'];
$posts = [5=>$post, 8=>(object)array_merge((array)$post, ['ID'=>8, 'post_type'=>'foreign']),
    9=>(object)array_merge((array)$post, ['ID'=>9, 'post_name'=>'draft-parent', 'post_status'=>'draft', 'post_title'=>'Draft Parent'])];
$meta = [5=>['code'=>'T-5','headline'=>'Old', '_elementor_data'=>'layout', '_thumbnail_id'=>'123', 'extra'=>'keep']];
$permit = true;
$drop_write = false;
function plan_row(array $row, array $options = []): array {
    return RPI_Engine::plan('course', ['headers'=>array_keys($row),'rows'=>[$row]], array_combine(array_keys($row), array_keys($row)), $options)[0];
}

$schema = RPI_Engine::schema('course');
check(!isset($schema['post_content']) && !isset($schema['content']) && !$schema['conditional']['supported'] && !$schema['hidden_info']['supported'], 'Native object aliases and restricted fields excluded from writes');
check($schema['headline']['group_label'] === 'Course details' && $schema['headline']['default'] === 'Untitled' && $schema['code']['unique'], 'Group, supported literal default and unique descriptor');
check($schema['seo_title']['group'] === 'Pods' && $schema['yoast:seo_title']['group'] === 'SEO'
    && !RPI_Engine::auto_map(['seo_title'], $schema), 'Colliding Pods and Yoast names need an explicit destination');
check(RPI_Engine::seo_meta_key('yoast:seo_title') === '_yoast_wpseo_title', 'Qualified Yoast destination resolves to allowlisted metadata');
check(!isset(RPI_Engine::auto_map(['seo_canonical'], $schema)['seo_canonical']), 'Canonical always requires manual mapping');
denied(fn()=>RPI_Engine::convert($schema['seo_canonical'],'relative/path','|'), 'Relative canonical rejected');
$row = ['post_id'=>'5', 'post_title'=>'Algebra', 'headline'=>'First', 'intro'=>'<p>Text</p>', 'parent'=>'draft-parent', 'seo_canonical'=>'https://example.test/course'];
$meta[5]['enabled'] = false;
check(RPI_Engine::values('course', 5, ['core'=>[], 'data'=>['enabled'=>0], 'seo'=>[]])['enabled'] === 0, 'Logical false read from Pods is distinct from absent');
$before = serialize([$posts, $meta]);
$plan = plan_row($row, ['match_by'=>'post_id','mode'=>'update']);
check(!$plan['errors'] && $plan['id'] === 5 && $plan['changes']['headline'] === ['before'=>'Old','after'=>'First'] && $plan['warnings'], 'ID-matched preview includes prior values and live warning');
check($before === serialize([$posts, $meta]), 'Preflight preserves fixture posts, metadata and relationships');
denied(fn()=>RPI_Engine::write('course',$plan,false), 'Live record requires explicit consent');
$meta[5]['headline'] = 'Concurrent edit';
denied(fn()=>RPI_Engine::write('course',$plan,true), 'Meta-only concurrent edit detected');
$meta[5]['headline'] = 'Old';
$duplicates = RPI_Engine::plan('course', ['headers'=>['id','title'], 'rows'=>[
    ['id'=>'5','title'=>'First'], ['id'=>'+5','title'=>'Second'],
]], ['post_id'=>'id','post_title'=>'title'], ['match_by'=>'post_id','mode'=>'update']);
check(!$duplicates[0]['errors'] && str_contains(implode(' ', $duplicates[1]['errors']), 'row 2'),
    'Different source IDs resolving to the same post are blocked before execution');
$rels = RPI_Engine::schema('course');
check($rels['csv_parent']['supported'] && in_array('draft', $rels['csv_parent']['target_statuses'], true),
    'Comma-separated Pods target statuses allow configured draft parents');
check($rels['legacy_parent']['target_statuses'] === ['draft'] && !$rels['invalid_parent']['supported'],
    'Legacy Pods status restriction and unavailable statuses remain restrictive');
$drop_write = true;
denied(fn()=>RPI_Engine::write('course',$plan,true), 'A successful save ID with a missing value fails read-back');
$drop_write = false;
$plan = plan_row($row, ['match_by'=>'post_id','mode'=>'update']);
check(RPI_Engine::write('course', $plan, true) === 5 && $meta[5]['parent'] === 9 && $meta[5]['intro'] === '<p>Text</p>' && $meta[5]['_yoast_wpseo_canonical'] === $row['seo_canonical'], 'Approved update persists mapped values and related draft ID in fixture');
check($post->post_content === 'Hand authored' && $post->post_status === 'publish' && $post->post_name === 'algebra' && $meta[5]['_elementor_data'] === 'layout' && $meta[5]['_thumbnail_id'] === '123' && $meta[5]['extra'] === 'keep', 'Existing ID, status, slug, body, Elementor, attachment and unrelated meta preserved');
check(plan_row($row, ['match_by'=>'post_id'])['action'] === 'skip', 'Unchanged mapped values skip a second save');
check(plan_row(['post_id'=>'8'],['match_by'=>'post_id'])['errors'], 'Foreign post ID blocked');
check(plan_row(['post_id'=>'5','post_name'=>'moved'],['match_by'=>'post_id'])['errors'], 'ID match cannot move a permalink');
check(plan_row(['code'=>'T-5','headline'=>'  '],['match_by'=>'code'])['action'] === 'skip', 'Unique key resolves within type and blank preserves current value');
check(plan_row(['post_name'=>'algebra','headline'=>''],['preserve_blank'=>false])['errors'], 'Explicit clear of required field blocked');
check(plan_row(['post_name'=>'algebra','published_parent'=>'draft-parent'])['errors'], 'Draft relation rejected for publish-only field');
check(plan_row(['post_name'=>'algebra','parent'=>'unknown'])['errors'], 'Unknown relationship blocks preflight');
check(plan_row(['post_name'=>'algebra','parent'=>'Draft Parent'])['data']['parent'] === 9, 'Exact relationship title resolves');
$plan = plan_row(['post_name'=>'calculus','post_title'=>'Calculus','code'=>'T-6'], ['match_by'=>'code']);
check(!$plan['errors'] && $plan['data']['headline'] === 'Untitled', 'New record uses a verified literal required default');
$new = RPI_Engine::write('course', $plan, false);
check($posts[$new]->post_status === 'draft' && $meta[$new]['code'] === 'T-6' && $meta[$new]['headline'] === 'Untitled', 'Draft creation by unique key');
check(plan_row(['post_name'=>'algebra','code'=>'T-6'])['errors'], 'Conflicting mapped unique value blocked');
$multiple = plan_row(['post_name'=>'algebra','related'=>'9|calculus']);
check(!$multiple['errors'] && $multiple['data']['related'] === [9,$new], 'Multiple relationship IDs resolve in source order');
check(plan_row(['post_name'=>'algebra','related'=>'9|draft-parent'])['errors'], 'Duplicate related record blocks preflight');
check(plan_row(['post_name'=>'algebra','related'=>'5|9|calculus'])['errors'], 'Native multiple-selection limit honored');
$drop_write = true;
$partial = plan_row(['post_name'=>'partial-draft','post_title'=>'Partial draft','headline'=>'Value']);
try {
    RPI_Engine::write('course', $partial, false);
    throw new LogicException('Expected partial-row failure.');
} catch (RPI_Row_Write_Error $error) {
    check($posts[$error->record_id]->post_name === 'partial-draft', 'Partial draft failure carries its recoverable post ID');
}
$drop_write = false;
$permit = false;
denied(fn()=>RPI_Engine::write('course',$plan,false), 'Revoked target capability stops execution');

$dates=['Y-m-d'=>'2000-02-29','Y/m/d'=>'2000/02/29','d/m/Y'=>'29/02/2000','m/d/Y'=>'02/29/2000','d.m.Y'=>'29.02.2000','Ymd'=>'20000229'];
foreach ($dates as $from=>$input) {
    foreach ($dates as $to=>$output) {
        $record=['date'=>$input];
        $rules=RPI_Rules::validate([['op'=>'date_format','column'=>'date','value'=>$from,'replacement'=>$to]],['date']);
        RPI_Rules::apply($record,$rules);
        if ($record['date']!==$output) throw new LogicException('Calendar date round trip failed.');
    }
}
check(true,'All 36 explicit calendar format combinations retain leap day');
denied(static function () {
    $row=['date'=>'29/02/1900'];
    RPI_Rules::apply($row,RPI_Rules::validate([['column'=>'date','op'=>'date_format','value'=>'d/m/Y','replacement'=>'Y-m-d']],['date']));
},'Invalid century leap day rejected');
denied(fn()=>RPI_Rules::validate([['column'=>'same','op'=>'join_column','value'=>'same']],['same']),'Self-referential column join rejected');

$permit = true;
$meta[5]['enabled'] = 1;
$clear_bool = plan_row(['post_name'=>'algebra', 'enabled'=>''], ['mode'=>'update', 'preserve_blank'=>false]);
check(!$clear_bool['errors'] && $clear_bool['data']['enabled'] === 0 && $clear_bool['changes']['enabled'] === ['before'=>1, 'after'=>0],
    'Blank boolean with preserve_blank=false plans logical zero');
check(RPI_Engine::write('course', $clear_bool, true) === 5 && $meta[5]['enabled'] === 0,
    'Blank boolean clear persists zero and passes post-write read-back');
check((bool)plan_row(['post_name'=>'algebra', 'post_title'=>'   ', 'headline'=>'Updated'], ['mode'=>'update', 'preserve_blank'=>false])['errors'],
    'Blank post_title update with preserve_blank=false blocked at preflight');
check((bool)plan_row(['post_name'=>'algebra', 'post_title'=>'<b> </b>'], ['mode'=>'update'])['errors'],
    'HTML-only post_title sanitizing to empty blocked at preflight');

$fields['consent_box'] = new FieldDouble(['id'=>count($fields)+1, 'name'=>'consent_box', 'label'=>'Consent', 'type'=>'boolean', 'required'=>1]);
$fields['consent_radio'] = new FieldDouble(['id'=>count($fields)+1, 'name'=>'consent_radio', 'label'=>'Choice', 'type'=>'boolean', 'required'=>1, 'boolean_format_type'=>'radio']);
check((bool)plan_row(['post_name'=>'algebra', 'consent_box'=>'0', 'consent_radio'=>'0'], ['mode'=>'update'])['errors'],
    'Required checkbox boolean rejects false at preflight');
$radio_ok = plan_row(['post_name'=>'algebra', 'consent_box'=>'1', 'consent_radio'=>'0'], ['mode'=>'update']);
check(!$radio_ok['errors'] && $radio_ok['data']['consent_box'] === 1 && $radio_ok['data']['consent_radio'] === 0,
    'Required radio boolean allows explicit false when required checkbox is true');
$meta[5]['consent_box'] = 0;
$meta[5]['consent_radio'] = 0;
check((bool)plan_row(['post_name'=>'algebra', 'headline'=>'Check required'], ['mode'=>'update'])['errors'],
    'Preserved unchecked required checkbox fails existing-record required check');
unset($fields['consent_box'], $fields['consent_radio'], $meta[5]['consent_box'], $meta[5]['consent_radio']);

$posts[90] = (object)array_merge((array)$post, ['ID'=>90, 'post_name'=>'recreated-course__trashed', 'post_status'=>'trash', 'post_title'=>'Recreated Course']);
$posts[91] = (object)array_merge((array)$post, ['ID'=>91, 'post_name'=>'draft-parent__trashed', 'post_status'=>'trash', 'post_title'=>'Draft Parent']);
$recreate = plan_row(['post_name'=>'recreated-course', 'post_title'=>'Recreated Course']);
check(!$recreate['errors'] && $recreate['action'] === 'create', 'Trashed post title does not block recreating a draft');
$recreated_id = RPI_Engine::write('course', $recreate, false);
check($posts[$recreated_id]->post_status === 'draft', 'Draft creation succeeds alongside trashed duplicate title');
check(plan_row(['post_name'=>'algebra', 'parent'=>'Draft Parent'])['data']['parent'] === 9,
    'Title-based relationship ignores trashed duplicate title');
unset($posts[90], $posts[91], $posts[$recreated_id], $meta[$recreated_id]);
$permit = false;
