<?php
if (!defined('ABSPATH')) exit;

final class RPI_Post_Identity {
    private static function fields(int $id): array {
        $post = get_post($id);
        if (!$post) throw new RuntimeException('The original WordPress record is unavailable.', 409);
        return ['guid'=>$post->guid, 'post_date'=>$post->post_date, 'post_date_gmt'=>$post->post_date_gmt];
    }

    /** WordPress re-escapes GUIDs and can re-date floating drafts during ordinary post updates. */
    public static function preserve(int $id, callable $write): void {
        $identity = self::fields($id);
        $site = get_current_blog_id();
        $protect = static function (array $data, array $postarr) use ($site, $id, $identity): array {
            if ((int)($postarr['ID'] ?? 0) === $id && get_current_blog_id() === $site) {
                return wp_slash($identity) + $data;
            }
            return $data;
        };
        add_filter('wp_insert_post_data', $protect, PHP_INT_MAX, 2);
        try {
            $write();
            if (self::fields($id) !== $identity) throw new RuntimeException('The original GUID or publication date changed during the native write.', 409);
        } finally {
            remove_filter('wp_insert_post_data', $protect, PHP_INT_MAX);
        }
    }
}
