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
        if (!is_array($filter) || array_diff_key($filter,array_flip(['status','after','before','author','search']))) throw new RuntimeException('Invalid export filters.');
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

    public static function presets(array $data): array {
        $pod = self::destination($data);
        $schema = RPI_Engine::schema($pod);
        return RPI_Presets::library($data,'rpi_export_presets_',static function ($input) use ($pod,$schema) {
            [$labels,$selected] = self::projection($schema,$input['columns']??null);
            $filter = $input['filter']??[];
            self::criteria($pod,$filter);
            $format = $input['format']??'csv';
            if (!in_array($format,['csv','tsv','ndjson'],true)) throw new RuntimeException('Choose a supported export format.');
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
        global $wpdb;
        $pod = self::destination($config);
        $schema = RPI_Engine::schema($pod);
        [$labels,$selected,$fields] = self::projection($schema,$config['columns']??null);
        [$where,$args,$eligible_statuses] = self::criteria($pod,$config['filter']??[]);
        $limit = $config['limit'] ?? 50;
        if (!is_int($limit) || $limit<1 || $limit>100) throw new RuntimeException('Choose a page size from 1 to 100.');
        $signature = hash('sha256',serialize([get_current_blog_id(),get_current_user_id(),$pod,$selected,$labels,$where,$args]));
        $token = $config['cursor'] ?? '';
        if (!is_string($token)) throw new RuntimeException('Invalid export cursor.');
        $sql = ' FROM '.$wpdb->posts.' WHERE '.implode(' AND ',$where);
        if ($token==='') {
            $upper = $wpdb->get_var($wpdb->prepare('SELECT MAX(ID)'.$sql,...$args));
            if ($wpdb->last_error) throw new RuntimeException('Could not read export bounds.',503);
            $state = ['query'=>$signature,'last'=>0,'upper'=>(int)$upper,'expires'=>time()+HOUR_IN_SECONDS];
        } else {
            $state = self::resume($token,$signature);
        }
        $ids = $wpdb->get_col($wpdb->prepare('SELECT ID'.$sql.' AND ID>%d AND ID<=%d ORDER BY ID ASC LIMIT %d',
            ...array_merge($args,[$state['last'],$state['upper'],$limit+1])));
        if ($wpdb->last_error) throw new RuntimeException('Could not read the next export page.',503);
        $more = count($ids)>$limit;
        $rows = [];
        $bytes = 0;
        foreach (array_slice($ids,0,$limit) as $id) {
            $id = (int)$id;
            $post = get_post($id);
            if (!$post || $post->post_type!==$pod || !in_array($post->post_status,$eligible_statuses,true) ||
                !current_user_can('read_post',$id) || !current_user_can('edit_post',$id)) {
                $state['last'] = $id;
                continue;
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
            $state['last'] = $id;
            $bytes += $size;
            $rows[] = $record;
        }
        return ['headers'=>$labels,'rows'=>$rows,'cursor'=>$more ? self::cursor($state) : null];
    }
}
