<?php
if (!defined('ABSPATH')) exit;

use Yoast\WP\SEO\Helpers\Indexable_Helper;
use Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher;

final class RPI_SEO_Index {
    private const COLUMNS = [
        'seo_title'=>'title', 'seo_description'=>'description', 'seo_focus'=>'primary_focus_keyword',
        'seo_canonical'=>'canonical', 'seo_og_title'=>'open_graph_title',
        'seo_og_description'=>'open_graph_description', 'seo_breadcrumb'=>'breadcrumb_title',
    ];

    /** The provider ORM can run migrations on a failed SELECT. Inspection uses one read-only query. */
    private static function compare(int $id, array $keys): array {
        if (!function_exists('YoastSEO')) throw new RuntimeException('The Yoast SEO index is unavailable.');
        global $wpdb;
        $columns = implode(', ', self::COLUMNS);
        $previous = $wpdb->suppress_errors(true);
        try {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT $columns FROM %i WHERE object_type = %s AND object_id = %d LIMIT 2",
                $wpdb->prefix.'yoast_indexable', 'post', $id
            ), ARRAY_A);
            if (!is_array($rows) || $wpdb->last_error) throw new RuntimeException('The Yoast index table could not be read.');
        } finally {
            $wpdb->suppress_errors($previous);
        }
        if (count($rows) > 1) throw new RuntimeException('Yoast returned multiple index entries for this post.');
        $model = $rows[0] ?? null;
        $fields = [];
        $different = [];
        foreach ($keys as $key) {
            $key = str_starts_with($key, 'yoast:') ? substr($key, 6) : $key;
            $column = self::COLUMNS[$key];
            $stored = (string)get_post_meta($id, RPI_Engine::seo_meta_key($key), true);
            $expected = $key === 'seo_breadcrumb' && empty($stored) ? wp_strip_all_tags(get_the_title($id), true) : $stored;
            $indexed = (string)($model[$column] ?? '');
            $fields[$key] = [$stored, $expected, $indexed];
            if (!$model || $expected !== $indexed) $different[] = RPI_Engine::SEO[$key][0];
        }
        return ['status'=>!$model ? 'missing' : ($different ? 'different' : 'current'), 'different'=>$different, 'fields'=>$fields];
    }

    public static function receipt(string $message, int $id, array $keys, ?string $status): string {
        if (!$keys || $status !== 'publish') return $message;
        try {
            $index = self::compare($id, $keys);
            if ($index['status'] === 'current') return $message;
            $notice = $index['status'] === 'missing' ? 'Yoast has no search index entry for this published post.' :
                'The Yoast search index differs for '.implode(', ', $index['different']).'.';
        } catch (Throwable $error) {
            $notice = 'The Yoast search index could not be verified for this published post.';
        }
        return trim($message.' '.$notice.' Check the rendered page before SEO sign-off.');
    }

    public static function review(string $type, int $id): array {
        if (!current_user_can('manage_options') || !current_user_can('edit_post', $id)) throw new RuntimeException('An authorized administrator is required.', 403);
        $targets = RPI_Schema::read_only(static fn()=>RPI_Engine::discover());
        $post = get_post($id);
        if (!$post || $post->post_status !== 'publish' || $post->post_type !== $type || !in_array($type, array_column($targets, 'name'), true)) {
            throw new RuntimeException('Choose a published record in an available Pods post type.');
        }
        $index = self::compare($id, array_keys(self::COLUMNS));
        $allowed = YoastSEO()->classes->get(Indexable_Helper::class)->should_index_indexables();
        $signature = hash_hmac('sha256', serialize([get_current_blog_id(),get_current_user_id(),$type,$id,$post->post_name,$post->post_modified_gmt,$allowed,$index]), wp_salt('nonce'));
        return ['post_id'=>$id, 'pod'=>$type, 'status'=>$index['status'], 'different'=>$index['different'], 'indexing_enabled'=>$allowed, 'review_hash'=>$signature];
    }

    public static function refresh(string $type, int $id, string $review): array {
        return RPI_Journal::locked(static function () use ($type, $id, $review) {
            $checked = self::review($type, $id);
            if (!hash_equals($checked['review_hash'], $review)) throw new RuntimeException('The SEO review changed. Inspect the post again.', 409);
            if ($checked['status'] === 'current') return $checked;
            if (!$checked['indexing_enabled']) throw new RuntimeException('Yoast indexing is disabled for this environment.', 409);
            YoastSEO()->classes->get(Indexable_Post_Watcher::class)->build_indexable($id);
            $result = self::review($type, $id);
            if ($result['status'] !== 'current') throw new RuntimeException('The Yoast index still differs after the targeted refresh.', 409);
            return $result;
        });
    }
}
