<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/bundle-relationships.php';
require_once __DIR__.'/package-media.php';

/** A portable archive contains native Pods definitions and one JSON Lines file per destination. */
final class RPI_Bundle {
    private const MANIFEST = 'redux-import.json';

    private static function permissions(bool $zip=false): void {
        if (!current_user_can('manage_options') || !function_exists('pods_is_admin') || !pods_is_admin()) {
            throw new RuntimeException('Pods administration permission is required for packages.',403);
        }
        if ($zip && !class_exists('ZipArchive')) throw new RuntimeException('The PHP ZIP extension is required for Pods packages.');
        if (!class_exists('Pods_Migrate_Packages') && defined('PODS_DIR')) {
            $path=PODS_DIR.'components/Migrate-Packages/Migrate-Packages.php';
            if (is_readable($path)) require_once $path;
        }
        if (!class_exists('Pods_Migrate_Packages')) throw new RuntimeException('The installed Pods package API is unavailable.');
    }

    private static function definition(string $name): ?array {
        $pod=pods_api()->load_pod(['name'=>$name],false);
        if (!$pod || is_wp_error($pod)) return null;
        if (empty($pod['id']) || !empty($pod['internal']) || $pod['type']!=='post_type' || $pod['storage']!=='meta' || !empty($pod['object'])) {
            throw new RuntimeException("The name $name belongs to another kind of Pod.",409);
        }
        $package=Pods_Migrate_Packages::export(['pods'=>[(int)$pod['id']]]);
        if (is_string($package)) $package=json_decode($package,true,64);
        foreach ($package['pods']??[] as $definition) {
            if ($definition['name']===$name) return self::portable_definition($definition);
        }
        throw new RuntimeException("Pods could not export the definition of $name.",409);
    }

    /** Database object IDs are local to the source site. Groups and fields are identified by name. */
    private static function portable_definition(array $pod): array {
        // The native package importer adds this migration bookkeeping flag on first creation.
        unset($pod['id'],$pod['_migrated_28']);
        foreach ($pod['groups']??[] as $i=>$group) {
            if (!is_array($group)) throw new RuntimeException('Invalid native field group.');
            unset($group['id']);
            if (isset($group['fields']) && !is_array($group['fields'])) throw new RuntimeException('Invalid native field list.');
            foreach ($group['fields']??[] as $j=>$field) {
                if (!is_array($field)) throw new RuntimeException('Invalid native field definition.');
                unset($field['id']);
                $group['fields'][$j]=$field;
            }
            $pod['groups'][$i]=$group;
        }
        return $pod;
    }

    private static function json(array $value): string {
        $bytes=wp_json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if ($bytes===false) throw new RuntimeException('A package value could not be encoded.');
        return $bytes;
    }

    private static function projection(string $type): array {
        $schema=RPI_Engine::schema($type);
        $fields=['core'=>[],'data'=>[],'seo'=>[]];
        foreach ($schema as $key=>$field) {
            if (($field['supported']??true) && !in_array($key,['post_id','post_name'],true)) {
                $group=['Core'=>'core','Pods'=>'data','SEO'=>'seo'][$field['group']];
                $fields[$group][$key]=true;
            }
        }
        return [$schema,$fields];
    }

    public static function write(string $token,string $path): string {
        self::permissions(true);
        $job=RPI_Journal::require_job($token);
        if (!in_array($job['status'],['completed','stopped'],true) || !empty($job['pending'])) {
            throw new RuntimeException('Finish or stop this import and resolve interrupted rows before downloading a package.',409);
        }
        $revision=$job['receipt_revision']??0;
        $primary=$job['pod'];
        $discovered=array_column(RPI_Engine::discover(),'name');
        $queue=new SplQueue();
        $seen=[];
        $enqueue=static function (int $id,string $type,string $slug) use ($queue,&$seen) {
            if (isset($seen[$id])) return;
            if (count($seen)>=RPI_Browser_Source::MAX_ROWS) throw new RuntimeException('The package exceeds the record limit.');
            $seen[$id]=true;
            $queue->enqueue([$id,$type,$slug]);
        };
        for ($offset=0;$offset<$job['cursor'];$offset+=100) {
            $receipts=RPI_Journal::results($job,$offset,100);
            if (count($receipts)!==min(100,$job['cursor']-$offset)) throw new RuntimeException('The import receipt window is incomplete.',409);
            foreach ($receipts as $i=>$receipt) {
                if ($receipt['row']!==$offset+$i+2) throw new RuntimeException('The receipt order has changed.',409);
                if (in_array($receipt['status'],['created','updated'],true) && empty($receipt['rolled_back'])) {
                    $enqueue((int)$receipt['id'],$primary,$receipt['slug']);
                }
            }
        }
        if ($queue->isEmpty()) throw new RuntimeException('This import has no retained created or updated records.',409);
        $streams=$tables=$projections=$definitions=$depends=[];
        $total=$cells=0;
        $assets=$handles=$known_media=[];
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Cannot create the package file.',503);
        try {
            while (!$queue->isEmpty()) {
                [$id,$type,$slug]=$queue->dequeue();
                $post=get_post($id);
                if (!$post || $post->post_type!==$type || $post->post_name!==$slug || $slug==='' ||
                    !in_array($post->post_status,RPI_Engine::EDITABLE_STATUSES,true) || !current_user_can('read_post',$id) || !current_user_can('edit_post',$id)) {
                    throw new RuntimeException('A selected record has changed identity or is unavailable for export.',409);
                }
                if (!isset($tables[$type])) {
                    $projections[$type]=self::projection($type);
                    $streams[$type]=tmpfile();
                    if (!$streams[$type]) throw new RuntimeException('Private package storage is unavailable.',503);
                    $tables[$type]=['count'=>0];
                }
                [$schema,$fields]=$projections[$type];
                $row=['post_name'=>$slug]+RPI_Engine::values($type,$id,$fields,$schema);
                foreach ($row as $key=>$value) {
                    if (!RPI_Engine::is_reference($schema[$key])) { $row[$key]=(string)$value; continue; }
                    $references=[];
                    foreach ((array)$value as $related) {
                        if (!$related) continue;
                        $target=get_post((int)$related);
                        if (!$target || $target->post_type!==$schema[$key]['target'] || !current_user_can('read_post',$target->ID)) {
                            throw new RuntimeException("A reference in $key is unavailable.",409);
                        }
                        if ($schema[$key]['type']==='file') {
                            $references[]=RPI_Package_Media::capture($target,$assets,$handles,$known_media,$total);
                        } else {
                            if ($target->post_name==='' || str_contains($target->post_name,'|')) throw new RuntimeException('A related record lacks a portable slug.',409);
                            $references[]='slug:'.$target->post_name;
                            if ($type!==$target->post_type) $depends[$type][$target->post_type]=true;
                            if (in_array($target->post_type,$discovered,true)) {
                                $enqueue($target->ID,$target->post_type,$target->post_name);
                            }
                        }
                    }
                    $row[$key]=implode('|',$references);
                }
                $line=self::json($row)."\n";
                $cells+=count($row);
                $total+=strlen($line);
                if ($total>RPI_Browser_Source::MAX_BYTES || $cells>RPI_Browser_Source::MAX_CELLS || count($row)>RPI_Engine::MAX_COLS) {
                    throw new RuntimeException('The package exceeds the supported data limits.');
                }
                if (fwrite($streams[$type],$line)!==strlen($line)) throw new RuntimeException('The package could not be written in full.',503);
                ++$tables[$type]['count'];
            }
            $names=array_keys($tables);
            for ($i=0;$i<count($names);$i++) {
                $type=$names[$i];
                $definition=self::definition($type);
                if (!$definition) throw new RuntimeException("The $type definition disappeared.",409);
                $definitions[]=$definition;
                foreach ($definition['groups']??[] as $group) foreach ($group['fields']??[] as $field) {
                    $target=RPI_Bundle_Relationships::post_target($definition,$field);
                    if ($target!==null && in_array($target,$discovered,true) && !in_array($target,$names,true)) $names[]=$target;
                }
            }
            $native=self::json(['@meta'=>['version'=>PODS_VERSION],'pods'=>$definitions]);
            if (strlen($native)>RPI_Engine::MAX_BYTES || !$zip->addFromString('pods.json',$native)) throw new RuntimeException('Cannot package these Pods definitions.');
            foreach ($tables as $type=>&$table) {
                $file=stream_get_meta_data($streams[$type])['uri'];
                fflush($streams[$type]);
                $table['sha256']=hash_file('sha256',$file);
                $table['requires']=array_values(array_intersect(array_keys($depends[$type]??[]),array_keys($tables)));
                if (!$zip->addFile($file,'records/'.$type.'.jsonl')) throw new RuntimeException('Cannot package the record data.',503);
            }
            unset($table);
            RPI_Package_Media::add($zip,$assets,$handles);
            $manifest=self::json(['version'=>$assets?2:1,'primary'=>$primary,'definitions_sha256'=>hash('sha256',$native),'tables'=>$tables]+($assets?['media'=>$assets]:[]));
            if ($total+strlen($native)+strlen($manifest)>RPI_Browser_Source::MAX_BYTES || strlen($manifest)>131072) throw new RuntimeException('The combined package exceeds the supported size.');
            if (!$zip->addFromString(self::MANIFEST,$manifest)) {
                throw new RuntimeException('Cannot finish the package manifest.',503);
            }
            $latest=RPI_Journal::require_job($token);
            if (($latest['receipt_revision']??0)!==$revision || $latest['status']!==$job['status']) throw new RuntimeException('This import changed during export. Download a fresh package.',409);
        } finally {
            try { $closed=$zip->close(); } finally {
                foreach (array_merge($handles,$streams) as $stream) if (is_resource($stream)) fclose($stream);
            }
        }
        if (!$closed) throw new RuntimeException('The package archive could not be finalized.',503);
        clearstatcache(true,$path);
        if (filesize($path)>RPI_Browser_Source::MAX_BYTES) throw new RuntimeException('The archive exceeds the supported upload size.');
        return $primary.'.pods.zip';
    }

    public static function download(): void {
        if (!current_user_can('manage_options') || !check_ajax_referer('rpi_download_package','nonce',false)) {
            wp_send_json(['message'=>'You cannot download this import package.'],403);
        }
        $temp=tmpfile();
        if (!$temp) wp_send_json(['message'=>'Private package storage is unavailable.'],503);
        try {
            $path=stream_get_meta_data($temp)['uri'];
            $name=RPI_Schema::read_only(static fn()=>self::write(sanitize_text_field(wp_unslash($_POST['token']??'')),$path));
            clearstatcache(true,$path);
            nocache_headers();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="'.$name.'"');
            header('Content-Length: '.filesize($path));
            readfile($path);
        } catch (Throwable $error) {
            $status=$error instanceof RuntimeException && in_array($error->getCode(),[403,404,409,503],true)?$error->getCode():400;
            wp_send_json(['message'=>$error instanceof RuntimeException?$error->getMessage():'Could not build the Pods package.'],$status);
        } finally { fclose($temp); }
        exit;
    }

    private static function machine($name,int $max): bool {
        return is_string($name) && strlen($name)<=$max && preg_match('/^[a-z][a-z0-9_-]*$/D',$name)===1;
    }

    private static function native_options(array $node,string $kind): void {
        // Only declarative configuration enters the native writer. Never accept helper code, object IDs or database overrides.
        $allowed=[
            'pod'=>['name','label','description','type','storage','groups','public','publicly_queryable','exclude_from_search',
                'show_ui','show_in_menu','show_in_nav_menus','show_in_admin_bar','show_in_rest','rest_base','rest_namespace','can_export',
                'hierarchical','has_archive','has_archive_slug','query_var','query_var_string','rewrite','rewrite_slug','rewrite_with_front',
                'rewrite_hierarchical','rewrite_feeds','rewrite_pages','menu_position','menu_icon','capability_type','capability_type_extra',
                'map_meta_cap','delete_with_user','label_singular','default_status','rest_enable','rewrite_custom_slug','dynamic_features_allow'],
            'group'=>['name','label','description','weight','fields','context','priority','hidden','restrict_role','roles_allowed',
                'restrict_capability','capability_allowed','admin_only','conditional_logic','conditional_logic_fields'],
            'field'=>['name','label','description','weight','type','required','unique','default','default_value','hidden','read_only','readonly',
                'repeatable','restrict_role','roles_allowed','restrict_capability','capability_allowed','admin_only','conditional_logic',
                'conditional_logic_fields','help','placeholder','class','repeatable_format','rest_pick_depth','rest_pick_response','pick_object','pick_val','pick_format_type','pick_format_single',
                'pick_format_multi','pick_limit','pick_post_status','pick_display','pick_custom','file_limit','file_format_type']
        ];
        foreach (['name','label','description'] as $key) {
            if (isset($node[$key]) && !is_string($node[$key])) throw new RuntimeException("Invalid $kind $key.");
        }
        foreach ($node as $key=>$value) {
            if (in_array($key,$allowed[$kind],true)) continue;
            if ($kind==='pod' && preg_match('/^(supports|label|built_in_taxonomies)_[a-z0-9_]+$/D',$key)) continue;
            if ($kind==='field' && preg_match('/^(text|paragraph|wysiwyg|number|currency|email|phone|website|boolean|date|datetime|time|color|file|pick|slug)_[a-z0-9_]+$/D',$key)
                && !preg_match('/(?:where|orderby|sql|query|table|filter|callback|code|helper|template)/',$key)) continue;
            // Native exports include inactive options on some installations.
            if ($value==='' || $value===false || $value===null || $value===0 || $value==='0' || $value===[]) continue;
            throw new RuntimeException("The $kind option $key requires native Pods review. Its definition is in pods.json.",409);
        }
    }

    private static function validate_definitions($native): array {
        if (!is_array($native) || array_diff_key($native,['@meta'=>true,'pods'=>true]) ||
            !is_string($native['@meta']['version']??null) || !is_array($native['pods']??null) || !$native['pods'] || count($native['pods'])>128) {
            throw new RuntimeException('The archive must contain a native package of Pod definitions.');
        }
        $definitions=[];
        $field_types=PodsForm::field_types_list();
        foreach ($native['pods'] as $pod) {
            $name=$pod['name']??null;
            if (!self::machine($name,20) || isset($definitions[$name]) || str_starts_with($name,'wp_') ||
                in_array($name,['elementor_library','post','page','attachment','revision','nav_menu_item','action'],true) ||
                ($pod['type']??'')!=='post_type' || ($pod['storage']??'')!=='meta' || !is_array($pod['groups']??null)) {
                throw new RuntimeException('Only distinct, new or compatible meta-backed custom post type Pods can be installed.');
            }
            $pod=self::portable_definition($pod);
            self::native_options($pod,'pod');
            $groups=$fields=[];
            foreach ($pod['groups'] as $group) {
                $g=$group['name']??null;
                if (!self::machine($g,200) || isset($groups[$g]) || !is_array($group['fields']??null)) throw new RuntimeException("Invalid field group in $name.");
                self::native_options($group,'group');
                $groups[$g]=true;
                foreach ($group['fields'] as $field) {
                    $f=$field['name']??null;
                    if (!self::machine($f,200) || isset($fields[$f]) || !in_array($field['type']??null,$field_types,true)) throw new RuntimeException("Invalid field in $name.");
                    self::native_options($field,'field');
                    $fields[$f]=true;
                }
            }
            $definitions[$name]=$pod;
        }
        return $definitions;
    }

    private static function canonical(array $data): array {
        if (array_keys($data)!==array_keys(array_values($data))) ksort($data);
        foreach ($data as &$value) if (is_array($value)) $value=self::canonical($value);
        return $data;
    }

    private static function inventory(array $definitions): array {
        global $wpdb;
        $list=[];
        foreach ($definitions as $name=>$target) {
            $current=self::definition($name);
            if ($current===null && (post_type_exists($name) || taxonomy_exists($name))) throw new RuntimeException("The name $name is already registered outside this package.",409);
            if ($current===null) {
                $in_use=$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s LIMIT 1",$name));
                if ($wpdb->last_error) throw new RuntimeException('Cannot check existing WordPress records.',503);
                if ($in_use!==null) throw new RuntimeException("Existing WordPress records already use the name $name.",409);
            }
            if ($current!==null && self::canonical($current)!==self::canonical($target)) throw new RuntimeException("The existing $name definition differs. Its fields were preserved.",409);
            $list[]=['name'=>$name,'label'=>$target['label']??$name,'exists'=>$current!==null,'fields'=>array_merge([], ...array_map(
                static fn($group)=>array_column($group['fields'],'name'),$target['groups']))];
        }
        return $list;
    }

    private static function member(ZipArchive $zip,string $name,int $limit): array {
        $entry=$zip->statName($name);
        if (!$entry || $entry['size']<1 || $entry['size']>$limit || ($entry['encryption_method']??0)!==0) throw new RuntimeException("Missing, encrypted or oversized package member: $name.");
        return $entry;
    }

    private static function metadata(ZipArchive $zip,string $name,int $limit): array {
        $entry=self::member($zip,$name,$limit);
        $bytes=$zip->getFromName($name,$entry['size']+1);
        if (!is_string($bytes) || strlen($bytes)!==$entry['size']) throw new RuntimeException("Incomplete package member: $name.");
        $data=json_decode($bytes,true,64);
        if (!is_array($data)) throw new RuntimeException("Invalid JSON in $name.");
        return [$data,hash('sha256',$bytes)];
    }

    /** Native Pods JSON and combined archives share the same destination checks and confirmation. */
    public static function from_json(string $path): ?array {
        $site_limit=RPI_Browser_Source::byte_limit('json');
        if (filesize($path)>$site_limit) throw new RuntimeException('The JSON file exceeds the site upload limit.');
        if (!RPI_Structured::is_object_file($path,$site_limit)) return null;
        $limit=min($site_limit,RPI_Engine::MAX_BYTES);
        $input=file_get_contents($path,false,null,0,$limit+1);
        if ($input===false || $input==='' || strlen($input)>$limit) throw new RuntimeException('Native Pods definitions must fit within 4 MiB and the site upload limit.');
        if (str_starts_with($input,"\xef\xbb\xbf")) $input=substr($input,3);

        self::permissions();
        $native=json_decode($input,true,64);
        $definitions=self::validate_definitions($native);
        $inventory=self::inventory($definitions);
        $token=self::retain($definitions,$native['@meta']['version'],[],[],[],null);
        return ['package'=>$token,'definitions'=>$inventory,'datasets'=>[],'media'=>[]];
    }

    private static function retain(array $definitions,string $version,array $sources,array $deferred,array $media,?string $media_source): string {
        $token=bin2hex(random_bytes(20));
        $key=RPI_Journal::key($token).'_bundle';
        if (!set_transient($key,compact('definitions','version','sources','deferred','media','media_source'),HOUR_IN_SECONDS)) {
            throw new RuntimeException('Cannot retain the package preview.',503);
        }
        return $token;
    }

    public static function open(string $path): array {
        self::permissions(true);
        if (filesize($path)>min(wp_max_upload_size(),RPI_Browser_Source::MAX_BYTES)) throw new RuntimeException('The package exceeds the site upload limit.');
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true) throw new RuntimeException('Invalid Pods package ZIP.');
        $sources=[];
        $media_source=null;
        try {
            [$manifest]=self::metadata($zip,self::MANIFEST,131072);
            [$native,$digest]=self::metadata($zip,'pods.json',RPI_Engine::MAX_BYTES);
            $tables=$manifest['tables']??null;
            $primary=$manifest['primary']??null;
            $version=$manifest['version']??0;
            $bytes=$zip->statName('pods.json')['size']+$zip->statName(self::MANIFEST)['size'];
            $assets=$version===2 ? RPI_Package_Media::inventory($zip,$manifest['media']??null,$bytes) : [];
            if (!in_array($version,[1,2],true) || ($version===1 && isset($manifest['media'])) || $digest!==($manifest['definitions_sha256']??'') || !is_array($tables) ||
                !self::machine($primary,20) || !isset($tables[$primary]) || $zip->numFiles!==count($tables)+count($assets)+2) throw new RuntimeException('Invalid package manifest.');
            $definitions=self::validate_definitions($native);
            $inventory=self::inventory($definitions);
            $used=[];
            $count=$cells=0;
            $references=[];
            foreach ($tables as $type=>$spec) {
                if (!is_array($spec) || !isset($definitions[$type]) || !is_int($spec['count']??null) || $spec['count']<1 ||
                    !is_array($spec['requires']??null) || array_filter($spec['requires'],static fn($key)=>!is_string($key) || !isset($tables[$key]))) throw new RuntimeException('Invalid package record inventory.');
                $name='records/'.$type.'.jsonl';
                $entry=self::member($zip,$name,RPI_Browser_Source::MAX_BYTES-$bytes);
                $bytes+=$entry['size'];
                $count+=$spec['count'];
                if ($count>RPI_Browser_Source::MAX_ROWS) throw new RuntimeException('The package exceeds the record limit.');
                $input=$zip->getStream($name);
                $temp=tmpfile();
                if (!$input || !$temp) throw new RuntimeException('Cannot open private record storage.',503);
                try {
                    if (stream_copy_to_stream($input,$temp,$entry['size']+1)!==$entry['size'] || !feof($input)) throw new RuntimeException('Incomplete package data.');
                    $file=stream_get_meta_data($temp)['uri'];
                    if (hash_file('sha256',$file)!==($spec['sha256']??null)) throw new RuntimeException("The records for $type differ from the package manifest.");
                    $references[$type]=[];
                    $observe=RPI_Bundle_Relationships::observer($definitions[$type],$tables,$references[$type]);
                    $media_observer=$assets ? RPI_Package_Media::observe($definitions[$type],$assets,$used) : null;
                    if ($media_observer) {
                        $relations=$observe;
                        $observe=static function (array $row) use ($relations,$media_observer): bool {
                            if ($relations) $relations($row);
                            $media_observer($row);
                            return true;
                        };
                    }
                    $source=RPI_REST::read_upload($file,$type.'.jsonl',',','',1,$observe);
                    $sources[$type]=$source;
                    $cells+=$source['count']*count($source['headers']);
                    if ($source['count']!==$spec['count'] || !in_array('post_name',$source['headers'],true) || $cells>RPI_Browser_Source::MAX_CELLS) {
                        throw new RuntimeException("Invalid package row or column count for $type.");
                    }
                } finally { fclose($input); fclose($temp); }
            }
            if (count($used)!==count($assets)) throw new RuntimeException('The media inventory contains files outside the package records.');
            if ($assets) $media_source=RPI_Package_Media::stage($zip,$assets);
            $plan=RPI_Bundle_Relationships::plan($tables,$references);
            $token=self::retain($definitions,$native['@meta']['version'],$sources,$plan['deferred'],$assets,$media_source);
            return ['package'=>$token,'primary'=>$primary,'definitions'=>$inventory,'datasets'=>$plan['datasets'],'media'=>array_values(array_map(static fn($asset)=>['name'=>wp_basename($asset['path']),'bytes'=>$asset['bytes']],$assets))];
        } catch (Throwable $error) {
            if ($media_source) RPI_Work::remove($media_source);
            foreach ($sources as $source) {
                RPI_Work::remove($source['token']);
                delete_transient(RPI_Journal::key($source['token']));
            }
            throw $error;
        } finally { $zip->close(); }
    }

    public static function prepare($request): array {
        self::permissions();
        $data=$request->get_json_params();
        if (($data['confirm']??null)!==true) throw new RuntimeException('Confirm the reviewed package definitions.',403);
        $key=RPI_Journal::key($data['package']??null).'_bundle';
        return RPI_Journal::locked(static function () use ($key) {
            $package=get_transient($key);
            if (!is_array($package)) throw new RuntimeException('The package preview expired. Upload it again.',410);
            foreach ($package['sources'] as $source) {
                if (!get_transient(RPI_Journal::key($source['token']))) throw new RuntimeException('The package records expired. Upload the file again.',410);
            }
            $inventory=self::inventory($package['definitions']);
            foreach ($inventory as $entry) {
                if ($entry['exists']) continue;
                $name=$entry['name'];
                $native=['@meta'=>['version'=>$package['version']],'pods'=>[$package['definitions'][$name]]];
                $created=Pods_Migrate_Packages::import($native,false);
                if (empty($created['pods'][$name])) throw new RuntimeException("Pods could not finish creating $name. Inspect the definition before retrying.",409);
            }
            foreach (self::inventory($package['definitions']) as $entry) {
                if (!$entry['exists']) throw new RuntimeException('A reviewed definition is still missing.',409);
            }
            if (empty($package['prepared'])) {
                $package['prepared']=true;
                if (!set_transient($key,$package,HOUR_IN_SECONDS)) throw new RuntimeException('Cannot retain the prepared package.',503);
            }
            return ['ready'=>true];
        });
    }
    /** Review destination ownership, then commit at most one attachment per acknowledged request. */
    public static function media($request): array {
        self::permissions();
        if (!current_user_can('upload_files')) throw new RuntimeException('Media Library upload permission is required.',403);
        $data=$request->get_json_params();
        $key=RPI_Journal::key($data['package']??null).'_bundle';
        return RPI_Journal::locked(static function () use ($data,$key) {
            $package=get_transient($key);
            if (!$package || empty($package['media_source'])) throw new RuntimeException('The package media preview is unavailable.',410);
            if (empty($package['prepared'])) throw new RuntimeException('Confirm the Pod definitions first.',409);
            $source=$package['media_source'];
            $stored=RPI_Work::state($source);
            if (($stored['state']??'')!=='source' || (int)$stored['expires']<=time()) throw new RuntimeException('The verified media bytes expired. Upload the package again.',410);
            $review_key=$key.'_media';
            if (($data['action']??'')==='review') {
                $parent=$data['parent']??0;
                if (!is_int($parent) || $parent<0) throw new RuntimeException('Choose a valid destination parent ID.');
                $rows=RPI_Package_Media::review($package['media'],$parent);
                $review=['token'=>bin2hex(random_bytes(20)),'parent'=>$parent,'rows'=>$rows,'cursor'=>0,'results'=>[]];
            } else {
                $review=get_transient($review_key);
                if (($data['action']??'')!=='apply' || ($data['confirm']??null)!==true) throw new RuntimeException('Confirm the reviewed media changes.',403);
                if (!$review || ($data['review']??'')!==$review['token']) throw new RuntimeException('Review the current media plan again.',409);
                $cursor=$data['cursor']??null;
                if (!is_int($cursor) || $cursor<0 || $cursor>$review['cursor']) throw new RuntimeException('Invalid media progress cursor.',409);
                if ($cursor===$review['cursor'] && isset($review['rows'][$cursor])) {
                    $row=$review['rows'][$cursor];
                    $id=RPI_Package_Media::apply($package['media'][$row['key']],$row,$source);
                    $review['results'][]=['id'=>$id,'action'=>$row['action'],'name'=>$row['name']];
                    ++$review['cursor'];
                }
            }
            if (!set_transient($review_key,$review,HOUR_IN_SECONDS) && get_transient($review_key)!==$review) throw new RuntimeException('Cannot retain media progress.',503);
            return ['review'=>$review['token'],'parent'=>$review['parent'],'rows'=>$review['rows'],'cursor'=>$review['cursor'],'done'=>$review['cursor']===count($review['rows']),'results'=>$review['results']];
        });
    }

    /** Each review gets its own editable source. Leaving one review keeps the package available. */
    public static function select($request): array {
        self::permissions();
        $data=$request->get_json_params();
        $key=RPI_Journal::key($data['package']??null).'_bundle';
        return RPI_Journal::locked(static function () use ($key,$data) {
            $package=get_transient($key);
            if (!is_array($package)) throw new RuntimeException('The package preview expired. Upload it again.',410);
            $type=$data['pod']??null;
            if (empty($package['prepared']) || !is_string($type) || !isset($package['sources'][$type])) throw new RuntimeException('Select a reviewed package data set.',409);
            $phase=$data['phase']??'full';
            if (!in_array($phase,['full','records','relationships'],true)) throw new RuntimeException('Unknown package review step.');
            $fields=$package['deferred'][$type]??[];
            if ($phase==='relationships' && !$fields) throw new RuntimeException('This Pod has no deferred relationships.',409);
            $scope=$phase!=='full' && $fields ? ['phase'=>$phase,'pod'=>$type,'fields'=>$fields] : null;
            return RPI_REST::fork_source($package['sources'][$type]['token'],'Package records',$scope);
        });
    }
}
add_action('admin_post_rpi_download_package',[RPI_Bundle::class,'download']);
