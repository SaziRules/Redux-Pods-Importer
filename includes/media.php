<?php
if (!defined('ABSPATH')) exit;

/** Reference records in the site's Media Library through a configured Pods file field. */
final class RPI_Media {
    public static function describe($field,array &$descriptor): string {
        $codec = class_exists('PodsForm') ? PodsForm::field_loader('file') : null;
        if (!is_callable([$codec,'get_file_mime_types_for_field']) || !is_callable([$codec,'has_access_to_upload_browse']) ||
            !current_user_can('upload_files') || !$codec->has_access_to_upload_browse()) return 'Media Library access is unavailable.';
        if (($field['file_uploader']??'attachment')!=='attachment' || !empty($field['file_attachment_current_post_only']) ||
            !empty($field['file_auto_set_featured_image']) || !empty($field['file_restrict_filesize'])) {
            return 'This field restricts attachment selection or changes the featured image.';
        }
        $allowed = $codec->get_file_mime_types_for_field($field);
        $mimes = $allowed['mapping'] ?? [];
        if (!$mimes) return 'No allowed Media Library file types are available.';
        ksort($mimes);
        $descriptor['media_mimes'] = $mimes;
        $descriptor['target'] = 'attachment';
        $descriptor['multiple'] = $field->get_single_multi()==='multi';
        $descriptor['limit'] = (int)$field->get_limit();
        return '';
    }

    public static function id(array $field,string $token): int {
        if (str_starts_with($token,'media-file:')) $id=RPI_Package_Media::resolve($token);
        elseif (str_starts_with($token,'media-path:')) {
            global $wpdb;
            $file=substr($token,11);
            if ($file==='' || validate_file($file) || str_starts_with($file,'/')) throw new RuntimeException('Invalid portable attachment path.');
            $ids=$wpdb->get_col($wpdb->prepare("SELECT p.ID FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID
                WHERE p.post_type='attachment' AND m.meta_key='_wp_attached_file' AND m.meta_value=%s LIMIT 2",$file));
            if ($wpdb->last_error || count($ids)!==1 || get_post_meta($ids[0],'_wp_attached_file',true)!==$file) {
                throw new RuntimeException('The referenced file must exist uniquely in the destination Media Library.');
            }
            $id=(int)$ids[0];
        } elseif (ctype_digit($token)) $id = (int)$token;
        else {
            $parts = wp_parse_url($token);
            if (!$parts || !in_array($parts['scheme']??'',['http','https'],true) || isset($parts['user']) ||
                isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) throw new RuntimeException('Use a Media Library ID or its exact attachment URL.');
            $id = (int)attachment_url_to_postid($token);
            if (!$id || wp_get_attachment_url($id)!==$token) throw new RuntimeException('The URL does not match a Media Library attachment.');
        }
        $post = get_post($id);
        if (!$id || !$post || $post->post_type!=='attachment' || $post->post_status!=='inherit' ||
            !current_user_can('upload_files') || !current_user_can('read_post',$id) || !current_user_can('edit_post',$id)) {
            throw new RuntimeException('The attachment is unavailable for reuse.');
        }
        // Pods assigns unparented media to the destination as a side effect of saving a file field.
        if (!(int)$post->post_parent || !in_array(get_post_status((int)$post->post_parent),RPI_Engine::EDITABLE_STATUSES,true) ||
            !current_user_can('read_post',(int)$post->post_parent)) {
            throw new RuntimeException('Choose an attachment with an existing readable parent to preserve media ownership.');
        }
        $filename = wp_basename((string)get_post_meta($id,'_wp_attached_file',true));
        $type = wp_check_filetype($filename,$field['media_mimes']);
        if (!$type['type'] || $type['type']!==$post->post_mime_type) throw new RuntimeException('The attachment violates the field’s allowed file types.');
        return $id;
    }
}
