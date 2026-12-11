<?php
if (!defined('ABSPATH')) exit;
/** Pure helpers and explicit allowlists. No direct database writes. */
final class RPI_Engine {
    const MAX_BYTES = 4194304;
    const MAX_ROWS = 200;
    const MAX_COLS = 200;
    const LIVE_STATUSES = ['publish','future','private'];
    const MATCH_STATUSES = ['publish','draft','pending','private','future','trash'];
    const SEO = [
        'seo_title' => ['SEO title','_yoast_wpseo_title',['meta_title','seo_title']],
        'seo_description' => ['SEO description','_yoast_wpseo_metadesc',['meta_description','seo_description']],
        'seo_focus' => ['Focus keyphrase','_yoast_wpseo_focuskw',['primary_keyword','focus_keyword']],
        'seo_og_title' => ['Social title','_yoast_wpseo_opengraph-title',['og_title']],
        'seo_og_description' => ['Social description','_yoast_wpseo_opengraph-description',['og_description']],
        'seo_breadcrumb' => ['Breadcrumb title','_yoast_wpseo_bctitle',['breadcrumb_label']],
    ];
    public static function norm($s): string { return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', trim((string)$s)), '_')); }
    public static function discover(): array {
        if (!function_exists('pods') || !function_exists('pods_api')) throw new RuntimeException('Activate Pods first.');
        $out = [];
        foreach (get_post_types(['show_ui'=>true], 'objects') as $name=>$pt) {
            if (in_array($name, ['attachment','revision','elementor_library'], true)) continue;
            $def = pods_api()->load_pod(['name'=>$name], false);
            if (!$def || ($def['type'] ?? '') !== 'post_type' || !in_array(($def['storage'] ?? 'meta'), ['meta',''], true)) continue;
            if (!current_user_can($pt->cap->edit_posts)) continue;
            $out[] = ['name'=>$name,'label'=>$pt->label];
        }
        return $out;
    }
    public static function schema(string $type): array {
        if (!in_array($type, array_column(self::discover(),'name'), true)) throw new RuntimeException('Unsupported or unavailable Pods post type.');
        $fields = [
            'post_title'=>['key'=>'post_title','label'=>'Post title','type'=>'text','group'=>'Core','aliases'=>['title']],
            'post_name'=>['key'=>'post_name','label'=>'Post slug / match key','type'=>'slug','group'=>'Core','aliases'=>['slug','post_slug']],
            'post_excerpt'=>['key'=>'post_excerpt','label'=>'Excerpt','type'=>'paragraph','group'=>'Core','aliases'=>['excerpt','short_description']],
        ];
        $p = pods($type);
        foreach ($p->fields() as $name=>$f) {
            $name = (string)($f['name'] ?? $name); $kind=(string)($f['type'] ?? '');
            if (isset($fields[$name]) || isset(self::SEO[$name]) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_]*$/',$name)) continue;
            $supported = in_array($kind,['text','paragraph','wysiwyg','number','currency','website','email','phone','boolean'],true);
            $target = ''; $multiple = false;
            if ($kind === 'pick') {
                $target = (string)($f['pick_val'] ?? '');
                $multiple = ($f['pick_format_type'] ?? 'single') === 'multi';
                $supported = ($f['pick_object'] ?? '') === 'post_type' && post_type_exists($target);
            }
            if (!empty($f['repeatable']) || !empty($f['read_only']) || !empty($f['readonly'])) $supported=false;
            $fields[$name]=['key'=>$name,'label'=>(string)($f['label'] ?? $name),'type'=>$kind,'group'=>'Pods','target'=>$target,'multiple'=>$multiple,'supported'=>$supported,'required'=>!empty($f['required']),'aliases'=>[]];
        }
        if (defined('WPSEO_VERSION')) foreach (self::SEO as $key=>$v) {
            $fields[$key]=['key'=>$key,'label'=>$v[0],'type'=>'text','group'=>'SEO','aliases'=>$v[2]];
        }
        return $fields;
    }
    public static function auto_map(array $headers,array $schema): array {
        $m=[];
        foreach($schema as $key=>$f) {
            if (($f['supported'] ?? true) === false) continue;
            if (in_array($key,$headers,true)) { $m[$key]=$key; continue; }
            $wanted=array_map([self::class,'norm'], array_merge([$key,$f['label']],$f['aliases'] ?? []));
            $hits=array_values(array_filter($headers,fn($h)=>in_array(self::norm($h),$wanted,true)));
            if(count($hits)===1) $m[$key]=$hits[0];
        }
        return $m;
    }
    public static function parse_csv(string $path,string $delimiter=','): array {
        if (!in_array($delimiter,[',',';',"\t"],true)) throw new RuntimeException('Invalid delimiter.');
        if (!is_readable($path) || filesize($path)>self::MAX_BYTES) throw new RuntimeException('CSV must be readable and under 4 MB.');
        $h=fopen($path,'rb'); if (!$h) throw new RuntimeException('Cannot open CSV.');
        try {
            $headers=fgetcsv($h,0,$delimiter,'"','');
            if (!$headers) throw new RuntimeException('CSV is empty.');
            $headers[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$headers[0]);
            $headers=array_map(fn($x)=>trim((string)$x),$headers);
            if(count($headers)>self::MAX_COLS || in_array('',$headers,true) || count(array_unique($headers))!==count($headers)) throw new RuntimeException('Blank, duplicate or excessive column names.');
            foreach($headers as $v) if(!preg_match('//u',$v)) throw new RuntimeException('Use UTF-8 CSV.');
            $rows=[]; $n=1;
            while(($row=fgetcsv($h,0,$delimiter,'"',''))!==false) {
                $n++; if($row===[null]) continue;
                if(count($row)!==count($headers)) throw new RuntimeException("CSV record $n has an inconsistent number of columns.");
                foreach($row as $v) if(!preg_match('//u',(string)$v)) throw new RuntimeException("Invalid UTF-8 in record $n.");
                $rows[]=array_combine($headers,array_map(fn($x)=>(string)$x,$row));
                if(count($rows)>self::MAX_ROWS) throw new RuntimeException('Alpha limit: 200 data rows per file. Split larger files.');
            }
            if(!$rows) throw new RuntimeException('No data rows found.');
            return ['headers'=>$headers,'rows'=>$rows];
        } finally { fclose($h); }
    }
    public static function matches(string $type,string $slug): array {
        return get_posts(['post_type'=>$type,'name'=>$slug,'post_status'=>self::MATCH_STATUSES,'numberposts'=>3,'suppress_filters'=>true,'fields'=>'ids']);
    }
    public static function relationship(array $f,string $value,string $delimiter): mixed {
        $target=$f['target']; $tokens=$f['multiple']?explode($delimiter,$value):[$value]; $ids=[];
        foreach($tokens as $raw) {
            $raw=trim($raw); if($raw==='') throw new RuntimeException('Empty relationship token.');
            if (ctype_digit($raw)) { $idsFound=[(int)$raw]; }
            else {
                $idsFound=self::matches($target,sanitize_title($raw));
                if(!$idsFound) $idsFound=get_posts(['post_type'=>$target,'title'=>$raw,'post_status'=>self::MATCH_STATUSES,'numberposts'=>3,'fields'=>'ids','suppress_filters'=>true]);
            }
            if(count($idsFound)!==1) throw new RuntimeException("Missing or ambiguous relationship: $raw ($target).");
            $id=(int)$idsFound[0]; $p=get_post($id);
            if(!$p || $p->post_type!==$target || $p->post_status==='trash' || !current_user_can('read_post',$id)) throw new RuntimeException("Invalid relationship: $raw ($target).");
            $ids[]=$id;
        }
        return $f['multiple'] ? array_values(array_unique($ids)) : $ids[0];
    }
    public static function convert(array $f,string $value,string $delimiter): mixed {
        if($value==='') { if(!empty($f['required'])) throw new RuntimeException('Required field cannot be blank.'); return $f['type']==='pick'?($f['multiple']?[]:0):''; }
        switch($f['type']) {
            case 'pick': return self::relationship($f,$value,$delimiter);
            case 'number': case 'currency': if(!is_numeric(trim($value))) throw new RuntimeException('Expected a number.'); return trim($value);
            case 'boolean': $v=strtolower(trim($value)); if(in_array($v,['1','true','yes','on'],true))return 1; if(in_array($v,['0','false','no','off'],true))return 0; throw new RuntimeException('Expected yes/no or 1/0.');
            case 'website': if(!filter_var($value,FILTER_VALIDATE_URL)||!preg_match('~^https?://~i',$value)) throw new RuntimeException('Expected an HTTP(S) URL.'); return esc_url_raw($value,['http','https']);
            case 'email': if(!is_email($value)) throw new RuntimeException('Invalid email address.'); return sanitize_email($value);
            case 'wysiwyg': return wp_kses_post($value);
            case 'paragraph': return wp_kses_post($value);
            default: return sanitize_text_field($value);
        }
    }
    public static function plan(string $type,array $csv,array $mapping,array $opts): array {
        $schema=self::schema($type); $mode=$opts['mode'] ?? 'upsert';
        if(!in_array($mode,['upsert','create','update'],true)) throw new RuntimeException('Invalid import mode.');
        $delimiter=$opts['relationship_delimiter'] ?? '|'; if(!in_array($delimiter,['|',',',';'],true)) throw new RuntimeException('Invalid relationship delimiter.');
        $headers=$csv['headers']; $rows=$csv['rows'];
        foreach($mapping as $key=>$col) if(!isset($schema[$key]) || ($schema[$key]['supported']??true)===false || !in_array($col,$headers,true)) throw new RuntimeException('Invalid or unsupported mapping: '.$key);
        if(empty($mapping['post_name'])) throw new RuntimeException('Map the post slug to a CSV column first.');
        $plan=[]; $seen=[]; $pt=get_post_type_object($type);
        foreach($rows as $i=>$row) {
            $item=['row'=>$i+2,'slug'=>trim($row[$mapping['post_name']]),'id'=>0,'action'=>'','errors'=>[],'warnings'=>[],'data'=>[],'core'=>[],'seo'=>[]];
            try {
                $slug=$item['slug']; if($slug===''||sanitize_title($slug)!==$slug) throw new RuntimeException('Provide a nonempty, already-normalized post slug.');
                if(isset($seen[$slug])) throw new RuntimeException('Duplicate slug within CSV.'); $seen[$slug]=true;
                $ids=self::matches($type,$slug);
                if(count($ids)>1) throw new RuntimeException('Ambiguous existing slug.');
                $id=$ids?(int)$ids[0]:0; $item['id']=$id;
                $p=$id?get_post($id):null;
                if($p && $p->post_status==='trash') throw new RuntimeException('Matching record is in Trash; resolve manually.');
                if(($id && $mode==='create')||(!$id && $mode==='update')) { $item['action']='skip'; $plan[]=$item; continue; }
                $item['action']=$id?'update':'create';
                if($id && !current_user_can('edit_post',$id)) throw new RuntimeException('No permission to update this post.');
                if(!$id && !current_user_can($pt->cap->create_posts)) throw new RuntimeException('No permission to create posts.');
                $item['status']=$p?$p->post_status:'draft';
                $item['schema_hash']=hash('sha256',serialize($schema));
                $item['modified']=$p?$p->post_modified_gmt:'';
                if($p && in_array($p->post_status,self::LIVE_STATUSES,true)) $item['warnings'][]='Existing published/private/scheduled record will be updated in place.';
                foreach($mapping as $key=>$col) {
                    if($key==='post_name') continue;
                    $value=(string)$row[$col]; if(trim($value)==='' && ($opts['preserve_blank']??true)) continue;
                    try { $v=self::convert($schema[$key],$value,$delimiter); }
                    catch(Throwable $e){ $item['errors'][]=$key.': '.$e->getMessage(); continue; }
                    if($schema[$key]['group']==='Core') $item['core'][$key]=$v;
                    elseif($schema[$key]['group']==='SEO') $item['seo'][$key]=$v;
                    else $item['data'][$key]=$v;
                }
                if(!$id) {
                    if(trim((string)($item['core']['post_title']??''))==='') $item['errors'][]='New records require post title.';
                    foreach($schema as $key=>$f) if(!empty($f['required'])&&(!isset($item['data'][$key])||$item['data'][$key]==='')) $item['errors'][]='Missing required field: '.$key;
                    if(!empty($item['core']['post_title'])) {
                        $same=get_posts(['post_type'=>$type,'title'=>$item['core']['post_title'],'post_status'=>self::MATCH_STATUSES,'numberposts'=>2,'fields'=>'ids','suppress_filters'=>true]);
                        if($same) $item['errors'][]='Same title exists under another slug. Resolve manually to avoid duplicate.';
                    }
                }
            } catch(Throwable $e){$item['errors'][]=$e->getMessage();}
            $plan[]=$item;
        }
        return $plan;
    }
    public static function write(string $type,array $item,bool $allowLive): int {
        $schema=self::schema($type); if(hash('sha256',serialize($schema))!==($item['schema_hash']??'')) throw new RuntimeException('Field definitions changed after preflight. Validate again.'); $id=(int)$item['id']; $slug=$item['slug'];
        $ids=self::matches($type,$slug); $pt=get_post_type_object($type);
        if($id) {
            $p=get_post($id);
            if(count($ids)!==1 || (int)$ids[0]!==$id || !$p || $p->post_modified_gmt!==$item['modified'] || $p->post_status!==$item['status']) throw new RuntimeException('Record changed after preflight. Validate again.');
            if(!current_user_can('edit_post',$id)) throw new RuntimeException('No edit permission.');
            if(in_array($p->post_status,self::LIVE_STATUSES,true) && !$allowLive) throw new RuntimeException('Explicit approval required for published/private/scheduled records.');
        } else {
            if($ids || !current_user_can($pt->cap->create_posts)) throw new RuntimeException('Slug now exists or create permission denied.');
            if(get_posts(['post_type'=>$type,'title'=>$item['core']['post_title'],'post_status'=>self::MATCH_STATUSES,'numberposts'=>1,'fields'=>'ids','suppress_filters'=>true])) throw new RuntimeException('Title now exists. Validate again.');
        }
        foreach($item['data'] as $key=>$v) {
            if(!isset($schema[$key])||($schema[$key]['supported']??true)===false||$schema[$key]['group']!=='Pods') throw new RuntimeException('Field schema changed. Validate again.');
            if($schema[$key]['type']==='pick') foreach((array)$v as $related) {
                if(!$related) continue; $p=get_post($related);
                if(!$p||$p->post_type!==$schema[$key]['target']||$p->post_status==='trash'||!current_user_can('read_post',$related)) throw new RuntimeException('Related record no longer valid.');
            }
        }
        if(!$id) {
            $new=wp_insert_post(wp_slash(array_merge($item['core'],['post_type'=>$type,'post_name'=>$slug,'post_status'=>'draft'])),true);
            if(is_wp_error($new)||!$new) throw new RuntimeException(is_wp_error($new)?$new->get_error_message():'Create failed.');
            $id=(int)$new;
        }
        try {
            if(get_post_field('post_name',$id)!==$slug) throw new RuntimeException('WordPress changed the requested slug; inspect record.');
            if($item['data']) {
                $saved=pods($type,$id)->save($item['data']);
                if(is_wp_error($saved)||!is_numeric($saved)||(int)$saved!==$id) throw new RuntimeException(is_wp_error($saved)?$saved->get_error_message():'Pods save did not return expected record ID.');
            }
            if($item['id'] && $item['core']) {
                $r=wp_update_post(wp_slash(array_merge(['ID'=>$id],$item['core'])),true);
                if(is_wp_error($r)||!$r) throw new RuntimeException(is_wp_error($r)?$r->get_error_message():'Core update failed.');
            }
            if($item['seo'] && !defined('WPSEO_VERSION')) throw new RuntimeException('Yoast became unavailable.');
            foreach($item['seo'] as $key=>$v) if(isset(self::SEO[$key])) update_post_meta($id,self::SEO[$key][1],wp_slash(sanitize_text_field((string)$v)));
            $p=get_post($id);
            if(!$p || $p->post_type!==$type || $p->post_name!==$slug || $p->post_status!==$item['status']) throw new RuntimeException('Post identity/status changed unexpectedly. Inspect immediately.');
            return $id;
        } catch(Throwable $e){ throw new RuntimeException('Record '.$id.' may be partially written. '.$e->getMessage()); }
    }
}
