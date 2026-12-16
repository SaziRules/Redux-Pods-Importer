<?php
if (!defined('ABSPATH')) exit;

/** Transport Media Library originals separately from reviewed record writes. */
final class RPI_Package_Media {
    private const CHUNK = 131072;
    private const LIMIT = 256;

    private static function permission(): void {
        if (!current_user_can('upload_files')) throw new RuntimeException('Media Library upload permission is required.',403);
    }

    private static function relative($path): bool {
        return is_string($path) && $path!=='' && strlen($path)<=512 && !validate_file($path) &&
            !preg_match('~(?:^|/)[.]|[\\\\|:\x00-\x1f]|^/|//|/$~',$path);
    }

    private static function identity(array $asset): string {
        return hash('sha256',$asset['sha256']."\n".$asset['path']);
    }

    private static function token(array $asset): string {
        return 'media-file:'.$asset['sha256'].':'.$asset['path'];
    }

    private static function uploads(): string {
        $upload=wp_get_upload_dir();
        $base=realpath($upload['basedir']);
        if (!$base || !empty($upload['error'])) throw new RuntimeException('The local WordPress uploads directory is unavailable.',409);
        return $base;
    }

    private static function original(int $id): string {
        $path=wp_attachment_is_image($id) ? wp_get_original_image_path($id,true) : get_attached_file($id,true);
        $real=is_string($path) && $path!=='' ? realpath($path) : false;
        if (!$real || !str_starts_with($real,self::uploads().DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) {
            throw new RuntimeException('The attachment original is unavailable in local WordPress uploads.',409);
        }
        return $real;
    }

    private static function valid_type(string $path,array $asset): void {
        $allowed=get_allowed_mime_types();
        $mime=$asset['mime'];
        $name=wp_basename($asset['path']);
        $declared=wp_check_filetype($name,$allowed);
        $inspected=wp_check_filetype_and_ext($path,$name,$allowed);
        $extensions=['jpg','jpeg','jpe','png','gif','webp','avif','pdf','txt','asc','mp3','ogg','oga','flac','wav','mp4','m4v','webm','mov','qt','ogv'];
        if (!in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),$extensions,true) || !$declared['ext'] || $declared['type']!==$mime || $inspected['type']!==$mime || $inspected['proper_filename']) {
            throw new RuntimeException("WordPress rejected the attachment type for $name.",409);
        }
        if (in_array($mime,['image/jpeg','image/png','image/gif','image/webp','image/avif'],true)) {
            $size=wp_getimagesize($path);
            if (!$size || $size[0]*$size[1]>40000000 || wp_get_image_mime($path)!==$mime) throw new RuntimeException("Invalid or oversized image: $name.",409);
            return;
        }
        $aliases=[
            'application/pdf'=>['application/pdf'],'text/plain'=>['text/plain'],
            'audio/mpeg'=>['audio/mpeg'],'audio/ogg'=>['audio/ogg','application/ogg'],'audio/flac'=>['audio/flac','audio/x-flac'],
            'audio/wav'=>['audio/wav','audio/x-wav','audio/vnd.wave'],'video/mp4'=>['video/mp4'],
            'video/webm'=>['video/webm'],'video/quicktime'=>['video/quicktime'],'video/ogg'=>['video/ogg','application/ogg'],
        ];
        if (!isset($aliases[$mime]) || !class_exists('finfo') || !in_array((new finfo(FILEINFO_MIME_TYPE))->file($path),$aliases[$mime],true)) {
            throw new RuntimeException("The original file type cannot be verified for $name.",409);
        }
    }

    public static function capture(WP_Post $post,array &$assets,array &$handles,array &$known,int &$bytes): string {
        self::permission();
        if (isset($known[$post->ID])) return $known[$post->ID];
        if (!current_user_can('read_post',$post->ID) || !current_user_can('edit_post',$post->ID) || $post->post_status!=='inherit') throw new RuntimeException('The attachment is unavailable for export.',403);
        if (count($assets)>=self::LIMIT) throw new RuntimeException('A package can include up to 256 attachments.');
        $relative=get_post_meta($post->ID,'_wp_attached_file',true);
        if (!self::relative($relative)) throw new RuntimeException('The attachment lacks a portable uploads path.',409);
        $file=self::original($post->ID);
        $temp=tmpfile();
        if (!$temp) throw new RuntimeException('Cannot allocate private attachment storage.',503);
        $handles[]=$temp;
        $input=fopen($file,'rb');
        if (!$input) throw new RuntimeException('Cannot read the attachment original.',409);
        try {
            $size=stream_copy_to_stream($input,$temp,RPI_Browser_Source::MAX_BYTES-$bytes+1);
            if (!$size || fread($input,1)!=='' || $size>RPI_Browser_Source::MAX_BYTES-$bytes || $size!==filesize($file)) {
                throw new RuntimeException('An attachment is incomplete or exceeds the package size limit.',409);
            }
        } finally { fclose($input); }
        $copy=stream_get_meta_data($temp)['uri'];
        $parent=$post->post_parent ? get_post($post->post_parent) : null;
        $asset=['path'=>$relative,'sha256'=>hash_file('sha256',$copy),'bytes'=>$size,'mime'=>$post->post_mime_type,
            'title'=>$post->post_title,'caption'=>$post->post_excerpt,'description'=>$post->post_content,
            'alt'=>(string)get_post_meta($post->ID,'_wp_attachment_image_alt',true),'parent'=>null];
        if ($parent && $parent->post_name!=='' && current_user_can('read_post',$parent->ID)) $asset['parent']=['type'=>$parent->post_type,'slug'=>$parent->post_name];
        self::valid_type($copy,$asset);
        $origin=get_post_meta($post->ID,'_rpi_media_source_path',true);
        if (self::relative($origin)) {
            $original=['path'=>$origin,'sha256'=>$asset['sha256']];
            if ($post->post_content_filtered===self::marker(self::identity($original))) $asset['path']=$origin;
        }
        $key=self::identity($asset);
        if (isset($assets[$key])) throw new RuntimeException('Distinct attachments share the same original path and bytes.',409);
        $bytes+=$size;
        $assets[$key]=$asset;
        return $known[$post->ID]=self::token($asset);
    }

    public static function add(ZipArchive $zip,array $assets,array $handles): void {
        foreach (array_keys($assets) as $i=>$key) {
            if (!$zip->addFile(stream_get_meta_data($handles[$i])['uri'],'media/'.$key)) throw new RuntimeException('Cannot add an attachment to the package.',503);
        }
    }

    public static function inventory(ZipArchive $zip,$assets,int &$bytes): array {
        self::permission();
        if (!is_array($assets) || !$assets || count($assets)>self::LIMIT) throw new RuntimeException('Invalid package media inventory.');
        foreach ($assets as $key=>$asset) {
            if (!is_array($asset) || array_diff(array_keys($asset),['path','sha256','bytes','mime','title','alt','caption','description','parent']) ||
                !array_key_exists('parent',$asset) || !self::relative($asset['path']??null) || !is_string($asset['sha256']??null) ||
                !preg_match('/^[a-f0-9]{64}$/D',$asset['sha256']) || $key!==self::identity($asset) ||
                !is_int($asset['bytes']??null) || $asset['bytes']<1 || !is_string($asset['mime']??null)) throw new RuntimeException('Invalid attachment identity.');
            foreach (['title','alt','caption','description'] as $field) if (!is_string($asset[$field]??null)) throw new RuntimeException('Invalid attachment text.');
            $parent=$asset['parent']??null;
            if ($parent!==null && (!is_array($parent) || count($parent)!==2 || empty($parent['type']) || empty($parent['slug']) || !is_string($parent['type']??null) || !is_string($parent['slug']??null) ||
                sanitize_key($parent['type'])!==$parent['type'] || sanitize_title($parent['slug'])!==$parent['slug'])) throw new RuntimeException('Invalid source attachment parent.');
            $entry=$zip->statName('media/'.$key);
            if (!$entry || ($entry['encryption_method']??0)!==0 || $entry['size']!==$asset['bytes'] || $asset['bytes']>RPI_Browser_Source::MAX_BYTES-$bytes) throw new RuntimeException('Missing or oversized attachment member.');
            $bytes+=$asset['bytes'];
        }
        return $assets;
    }

    public static function observe(array $definition,array $assets,array &$used): ?callable {
        $fields=[];
        foreach ($definition['groups'] as $group) foreach ($group['fields'] as $field) if ($field['type']==='file') $fields[]=$field['name'];
        if (!$fields) return null;
        $tokens=[];
        foreach ($assets as $key=>$asset) $tokens[self::token($asset)]=$key;
        return static function (array $row) use ($tokens,$fields,&$used): void {
            foreach ($fields as $field) {
                if (($row[$field]??'')==='') continue;
                foreach (explode('|',$row[$field]) as $value) {
                    if (!isset($tokens[$value])) throw new RuntimeException('A file field references an attachment absent from the manifest.');
                    $used[$tokens[$value]]=true;
                }
            }
        };
    }

    public static function stage(ZipArchive $zip,array &$assets): string {
        $token=bin2hex(random_bytes(20));
        $chunks=(static function () use ($zip,&$assets) {
            $ordinal=0;
            foreach ($assets as $key=>&$asset) {
                $input=$zip->getStream('media/'.$key);
                $temp=tmpfile();
                if (!$input || !$temp) throw new RuntimeException('Cannot inspect the attachment member.',503);
                $asset['first']=$ordinal;
                try {
                    $size=stream_copy_to_stream($input,$temp,$asset['bytes']+1);
                    $file=stream_get_meta_data($temp)['uri'];
                    if ($size!==$asset['bytes'] || fread($input,1)!=='' || hash_file('sha256',$file)!==$asset['sha256']) throw new RuntimeException('Attachment bytes differ from the manifest.');
                    self::valid_type($file,$asset);
                    rewind($temp);
                    while (!feof($temp)) {
                        $block=fread($temp,self::CHUNK);
                        if ($block===false) throw new RuntimeException('Cannot read verified media bytes.',503);
                        if ($block==='') break;
                        yield $ordinal++=>['bytes'=>base64_encode($block)];
                    }
                } finally { fclose($input);fclose($temp); }
                $asset['count']=$ordinal-$asset['first'];
            }
        })();
        RPI_Work::install();
        RPI_Work::stage($token,$token,$chunks,array_sum(array_column($assets,'bytes')));
        return $token;
    }

    private static function marker(string $key): string {
        return 'rpi-media:'.hash_hmac('sha256',$key,wp_salt('auth'));
    }

    private static function location(array $asset): string {
        $name=wp_basename($asset['path']);
        $stem=sanitize_title(pathinfo($name,PATHINFO_FILENAME));
        return 'redux-importer-media/'.self::identity($asset).'/'.substr($stem?:'attachment',0,100).'.'.strtolower(pathinfo($name,PATHINFO_EXTENSION));
    }

    /** A completed managed attachment has priority over an unrelated same-name file on the destination. */
    private static function find(array $asset): int {
        global $wpdb;
        $key=self::identity($asset);
        $slug='rpi-media-'.$key;
        $managed=$wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_name=%s
            UNION SELECT p.ID FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID
            WHERE p.post_type='attachment' AND ((m.meta_key='_wp_attached_file' AND m.meta_value=%s) OR
            (m.meta_key='_rpi_media_complete' AND m.meta_value=%s)) LIMIT 2",$slug,self::location($asset),$key));
        if ($wpdb->last_error || count($managed)>1) throw new RuntimeException('Ambiguous package attachment identity.',409);
        if ($managed) {
            $item=get_post($managed[0]);
            if (!$item || $item->post_type!=='attachment' || $item->post_content_filtered!==self::marker($key) || !current_user_can('edit_post',$item->ID)) throw new RuntimeException('The managed attachment identity is in use.',409);
            return (int)$item->ID;
        }
        $candidates=$wpdb->get_col($wpdb->prepare("SELECT p.ID FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID
            WHERE p.post_type='attachment' AND m.meta_key='_wp_attached_file' AND m.meta_value=%s LIMIT 2",$asset['path']));
        if ($wpdb->last_error || count($candidates)>1) throw new RuntimeException('The original attachment path is ambiguous.',409);
        if (!$candidates) return 0;
        $id=(int)$candidates[0];
        if (!current_user_can('edit_post',$id) || !current_user_can('read_post',$id)) throw new RuntimeException('The original attachment path is unavailable.',403);
        if (get_post_meta($id,'_wp_attached_file',true)!==$asset['path']) return 0;
        return self::matches_original($asset,$id) ? $id : 0;
    }

    private static function matches_original(array $asset,int $id): bool {
        $file=self::original($id);
        $size=filesize($file);
        return $size && $size<=RPI_Browser_Source::MAX_BYTES && (!isset($asset['bytes']) || $size===$asset['bytes'])
            && hash_file('sha256',$file)===$asset['sha256'];
    }

    public static function resolve(string $value): int {
        self::permission();
        $parts=explode(':',$value,3);
        if (count($parts)!==3 || !preg_match('/^[a-f0-9]{64}$/D',$parts[1]) || !self::relative($parts[2])) throw new RuntimeException('Invalid verified media reference.');
        $asset=['sha256'=>$parts[1],'path'=>$parts[2]];
        $id=self::find($asset);
        if (!$id || !self::ready($asset,$id)) throw new RuntimeException('Restore the verified package attachment in the Media Library first.',409);
        return $id;
    }

    private static function ready(array $asset,int $id): bool {
        $post=get_post($id);
        $key=self::identity($asset);
        if (!$post || $post->post_status!=='inherit' || !current_user_can('read_post',$id)) return false;
        if ($post->post_content_filtered===self::marker($key) && get_post_meta($id,'_rpi_media_complete',true)!==$key) return false;
        return self::matches_original($asset,$id);
    }

    private static function parent(int $id,bool $adding=true): ?WP_Post {
        $post=$id?get_post($id):null;
        if (!$post || !in_array($post->post_status,RPI_Engine::EDITABLE_STATUSES,true) || !current_user_can('read_post',$id)) return null;
        if ($adding && (!get_post_type_object($post->post_type) || !current_user_can('edit_post',$id) ||
            str_starts_with($post->post_type,'_') || in_array($post->post_type,['attachment','revision','elementor_library'],true))) return null;
        return $post;
    }

    private static function destination_parent(array $asset,int $fallback): ?WP_Post {
        global $wpdb;
        $origin=$asset['parent'];
        if ($origin) {
            $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_type=%s AND post_name=%s LIMIT 2",$origin['type'],$origin['slug']));
            if ($wpdb->last_error || count($ids)>1) throw new RuntimeException('The source attachment parent is ambiguous on this site.',409);
            if ($ids && ($parent=self::parent((int)$ids[0]))) return $parent;
        }
        return self::parent($fallback);
    }

    public static function review(array $assets,int $fallback): array {
        $plan=[];
        foreach ($assets as $key=>$asset) {
            $id=self::find($asset);
            if ($id && get_post_mime_type($id)!==$asset['mime']) throw new RuntimeException('The existing attachment has a different Media Library type.',409);
            $reuse=$id && self::ready($asset,$id);
            if ($id && !$reuse && get_post_meta($id,'_rpi_media_complete',true)===$key) throw new RuntimeException('A previously restored original has changed.',409);
            $parent=$reuse ? self::parent((int)get_post($id)->post_parent,false) : self::destination_parent($asset,$fallback);
            if (!$parent) throw new RuntimeException($reuse?'An existing attachment needs a readable parent for Pods reuse.':'Choose an existing parent post ID for new media whose original parent is unavailable.',409);
            $plan[]=['key'=>$key,'name'=>wp_basename($asset['path']),'bytes'=>$asset['bytes'],'action'=>$reuse?'reuse':'create',
                'id'=>$id,'parent'=>$parent->ID,'parent_title'=>$parent->post_title,'parent_type'=>$parent->post_type,'parent_slug'=>$parent->post_name,
                'parent_status'=>$parent->post_status];
        }
        return $plan;
    }

    private static function publish_file(array $asset,string $dataset): string {
        $uploads=wp_upload_dir();
        if (!empty($uploads['error'])) throw new RuntimeException('Cannot create WordPress uploads.',503);
        $base=self::uploads();
        $path=$base.'/'.self::location($asset);
        $dir=dirname($path);
        if (is_link(dirname($dir)) || is_link($dir) || !wp_mkdir_p($dir) || realpath($dir)!==$dir || is_link($path)) throw new RuntimeException('Cannot use the package media directory.',409);
        $tmp=$dir.'/.'.hash_hmac('sha256','media-stage/'.self::identity($asset),wp_salt('auth')).'.part';
        if (is_link($tmp)) throw new RuntimeException('The reserved media staging path changed.',409);
        if (file_exists($path)) {
            if (!is_file($path) || hash_file('sha256',$path)!==$asset['sha256']) throw new RuntimeException('The reserved media file has changed.',409);
            if (is_file($tmp) && fileinode($tmp)===fileinode($path)) unlink($tmp);
            return $path;
        }
        $exists=file_exists($tmp);
        if ($exists && (!is_file($tmp) || stat($tmp)['nlink']!==1)) throw new RuntimeException('The reserved staging file has changed.',409);
        $out=fopen($tmp,$exists?'r+b':'x+b');
        if (!$out) throw new RuntimeException('Cannot open the media staging file.',503);
        try {
            if (!chmod($tmp,0600)) throw new RuntimeException('Cannot protect the staged attachment.',503);
            $remaining=fstat($out)['size'];
            if ($remaining>$asset['bytes']) throw new RuntimeException('The staged media size changed.',409);
            for ($i=0;$i<$asset['count'];$i++) {
                $chunk=RPI_Work::item($dataset,$asset['first']+$i);
                $raw=base64_decode($chunk['bytes'],true);
                if ($raw===false) throw new RuntimeException('Incomplete staged attachment.',503);
                $prefix=min($remaining,strlen($raw));
                if ($prefix && fread($out,$prefix)!==substr($raw,0,$prefix)) throw new RuntimeException('The interrupted media file changed.',409);
                $remaining-=$prefix;
                if ($prefix<strlen($raw) && fwrite($out,substr($raw,$prefix))!==strlen($raw)-$prefix) throw new RuntimeException('Cannot write the attachment bytes.',503);
            }
            if (!fflush($out)) throw new RuntimeException('Cannot flush the attachment bytes.',503);
        } finally { fclose($out); }
        clearstatcache(true,$tmp);
        if (filesize($tmp)!==$asset['bytes'] || hash_file('sha256',$tmp)!==$asset['sha256']) throw new RuntimeException('The staged media changed.',409);
        self::valid_type($tmp,$asset);
        if (!chmod($tmp,fileperms($dir)&0666) || !link($tmp,$path)) throw new RuntimeException('Could not publish the verified file without replacing an existing file.',503);
        unlink($tmp);
        return $path;
    }

    public static function apply(array $asset,array $row,string $dataset): int {
        $parent=self::parent($row['parent'],$row['action']==='create');
        if (!$parent || $parent->post_title!==$row['parent_title'] || $parent->post_type!==$row['parent_type'] ||
            $parent->post_name!==$row['parent_slug'] || $parent->post_status!==$row['parent_status']) throw new RuntimeException('The reviewed media parent changed. Review again.',409);
        $id=self::find($asset);
        if ($row['action']==='reuse') {
            if ($id!==$row['id'] || get_post_mime_type($id)!==$asset['mime'] || (int)get_post($id)->post_parent!==$parent->ID || !self::ready($asset,$id)) throw new RuntimeException('The reviewed Media Library item changed.',409);
            return $id;
        }
        $key=self::identity($asset);
        if ($id) {
            $post=get_post($id);
            if ($post->post_content_filtered!==self::marker($key) || $post->post_mime_type!==$asset['mime'] ||
                $post->post_status!=='inherit' || (int)$post->post_parent!==$parent->ID) throw new RuntimeException('The attachment identity or ownership changed. Review again.',409);
            if (self::ready($asset,$id)) return $id;
            if ($post->post_title!==sanitize_text_field($asset['title']) || $post->post_excerpt!==wp_kses_post($asset['caption']) ||
                $post->post_content!==wp_kses_post($asset['description'])) throw new RuntimeException('The interrupted attachment was edited. Its content was preserved.',409);
        }
        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/image.php';
        $file=self::publish_file($asset,$dataset);
        if (!$id) {
            $id=wp_insert_attachment(wp_slash(['post_title'=>sanitize_text_field($asset['title']),'post_excerpt'=>wp_kses_post($asset['caption']),
                'post_content'=>wp_kses_post($asset['description']),'post_status'=>'inherit','post_mime_type'=>$asset['mime'],
                'post_name'=>'rpi-media-'.$key,'post_content_filtered'=>self::marker($key)]),$file,$parent->ID,true);
            if (!$id || is_wp_error($id)) throw new RuntimeException('WordPress could not register the verified attachment.',503);
        }
        if (self::find($asset)!==(int)$id) throw new RuntimeException('WordPress did not retain the reviewed attachment identity.',409);
        $attached=get_post_meta($id,'_wp_attached_file',true);
        if ($attached==='') update_attached_file($id,$file);
        elseif (!self::matches_original($asset,$id)) throw new RuntimeException('The attachment original changed during restoration.',409);
        $alt=sanitize_text_field($asset['alt']);
        if ($alt!=='') {
            if (!metadata_exists('post',$id,'_wp_attachment_image_alt')) add_post_meta($id,'_wp_attachment_image_alt',wp_slash($alt),true);
            if (get_post_meta($id,'_wp_attachment_image_alt',true)!==$alt) throw new RuntimeException('The attachment alternative text changed during restoration.',409);
        }
        $metadata=wp_get_attachment_metadata($id,true);
        if (!$metadata) $metadata=wp_generate_attachment_metadata($id,$file);
        elseif (wp_attachment_is_image($id)) $metadata=wp_update_image_subsizes($id);
        if (is_wp_error($metadata) || !is_array($metadata) || (str_starts_with($asset['mime'],'image/') && empty($metadata['file']))) throw new RuntimeException('WordPress could not generate native media metadata.',503);
        if ($metadata) wp_update_attachment_metadata($id,$metadata);
        if ($metadata && !wp_get_attachment_metadata($id,true)) throw new RuntimeException('WordPress did not retain media metadata.',503);
        update_post_meta($id,'_rpi_media_source_path',wp_slash($asset['path']));
        if (get_post_meta($id,'_rpi_media_source_path',true)!==$asset['path']) throw new RuntimeException('Could not verify portable media provenance.',503);
        update_post_meta($id,'_rpi_media_complete',$key);
        if (!self::ready($asset,$id)) throw new RuntimeException('The stored media original failed verification.',409);
        return (int)$id;
    }
}
