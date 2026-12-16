<?php
if (!defined('ABSPATH')) exit;

/** Evidence for moving a newly imported, unchanged draft to the native Trash. */
final class RPI_Draft_Recovery {
    private static function rows(string $sql): array {
        global $wpdb;
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) throw new RuntimeException('Could not verify all draft recovery evidence.', 409);
        return $rows;
    }

    /** Stream indexed rows so a long revision or metadata history stays bounded per query. */
    private static function pages(string $select, string $key, int $id): Generator {
        global $wpdb;
        $last = 0;
        do {
            $rows = self::rows($wpdb->prepare("$select AND $key > %d ORDER BY $key LIMIT 16", $id, $last));
            foreach ($rows as $row) {
                $last = (int)$row[$key];
                yield $row;
            }
        } while (count($rows) === 16);
    }

    /** Only fingerprints enter the private journal. Read raw storage independently of object caches. */
    private static function evidence(string $type, string $slug, int $id, bool $trashed): array {
        global $wpdb;
        if (!defined('EMPTY_TRASH_DAYS') || (int) EMPTY_TRASH_DAYS < 1) {
            throw new RuntimeException('Enable WordPress Trash to recover this draft.', 409);
        }
        if (!function_exists('pods_podsrel_enabled') || !pods_podsrel_enabled() || has_filter('pods_podsrel_enabled')) {
            throw new RuntimeException('This installation requires an individual check of its relationship storage.', 409);
        }
        $post = self::rows($wpdb->prepare("SELECT * FROM $wpdb->posts WHERE ID = %d", $id))[0] ?? [];
        if (($post['post_type'] ?? null) !== $type || $post['post_status'] !== ($trashed ? 'trash' : 'draft')) {
            throw new RuntimeException('The record type or status changed after import.', 409);
        }
        $metadata = self::pages("SELECT meta_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d", 'meta_id', $id);
        $trash_meta = [];
        $hash = hash_init('sha256');
        foreach ($metadata as $meta) {
            if (in_array($meta['meta_key'], ['_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug'], true)) {
                $trash_meta[$meta['meta_key']][] = $meta['meta_value'];
            } else {
                hash_update($hash, serialize($meta));
            }
        }
        if ($trashed) {
            $desired = $trash_meta['_wp_desired_post_slug'] ?? [];
            $times = $trash_meta['_wp_trash_meta_time'] ?? [];
            if (($trash_meta['_wp_trash_meta_status'] ?? []) !== ['draft'] || count($times) !== 1 || !ctype_digit($times[0]) ||
                !($post['post_name'] === $slug && !$desired || $desired === [$slug] && $post['post_name'] === wp_truncate_slug($slug, 191) . '__trashed')) {
                throw new RuntimeException('The native Trash evidence differs from the imported draft.', 409);
            }
        } elseif ($trash_meta || $post['post_name'] !== $slug) {
            throw new RuntimeException('The draft slug or Trash history changed.', 409);
        }
        $original = hash('sha256', serialize($post));
        // Core can change these timestamps and add a slug suffix during the status transition.
        unset($post['post_name'], $post['post_status'], $post['post_modified'], $post['post_modified_gmt']);
        hash_update($hash, serialize($post));
        $relations = $wpdb->prefix . 'podsrel';
        foreach ([
            'term_taxonomy_id' => "SELECT term_taxonomy_id, term_order FROM $wpdb->term_relationships WHERE object_id = %d",
            'id' => "SELECT * FROM $relations WHERE item_id = %d",
            'ID' => "SELECT * FROM $wpdb->posts WHERE post_parent = %d AND post_type = 'revision'",
        ] as $key => $query) {
            hash_update($hash, $key);
            foreach (self::pages($query, $key, $id) as $row) hash_update($hash, serialize($row));
        }
        return ['post' => $original, 'content' => hash_final($hash)];
    }

    public static function capture(string $type, array $snapshot): ?array {
        try {
            return self::evidence($type, $snapshot['slug'], $snapshot['record_id'], false);
        } catch (RuntimeException $error) {
            // A verified creation can still be reported when a reversible baseline is unavailable.
            return null;
        }
    }

    public static function check(string $type, array $snapshot, bool $trashed): void {
        global $wpdb;
        $id = $snapshot['record_id'];
        if (!current_user_can('edit_post', $id) || !current_user_can('delete_post', $id)) {
            throw new RuntimeException('Editing and deleting this draft require permission.', 403);
        }
        $current = self::evidence($type, $snapshot['slug'], $id, $trashed);
        $saved = $snapshot['created_draft'];
        if ($current['content'] !== $saved['content'] || (!$trashed && $current['post'] !== $saved['post'])) {
            throw new RuntimeException('The draft or its metadata, terms, revisions or relationships changed after import.', 409);
        }
        $relations = $wpdb->prefix . 'podsrel';
        foreach ([
            "SELECT ID FROM $wpdb->posts WHERE post_parent = %d AND post_type <> 'revision' LIMIT 1",
            "SELECT comment_ID FROM $wpdb->comments WHERE comment_post_ID = %d LIMIT 1",
            "SELECT id FROM $relations WHERE related_item_id = %d LIMIT 1",
            "SELECT meta_id FROM $wpdb->postmeta WHERE meta_key = '_menu_item_object_id' AND meta_value = %s LIMIT 1",
        ] as $query) {
            if (self::rows($wpdb->prepare($query, $id))) {
                throw new RuntimeException('A child, attachment, comment, menu item or Pods relationship references this draft.', 409);
            }
        }
    }

    public static function trash(string $type, array $snapshot): void {
        // Recheck after the durable intent checkpoint, immediately before the native write.
        self::check($type, $snapshot, false);
        global $wpdb;
        $id = $snapshot['record_id'];
        $identity = self::rows($wpdb->prepare("SELECT guid, post_date, post_date_gmt FROM $wpdb->posts WHERE ID = %d", $id))[0];
        // Native updates otherwise re-date floating drafts and re-escape stored GUIDs with query parameters.
        $preserve = static function (array $data, array $postarr) use ($id, $identity): array {
            if ((int)($postarr['ID'] ?? 0) === $id && $data['post_status'] === 'trash') {
                $data = wp_slash($identity) + $data;
            }
            return $data;
        };
        add_filter('wp_insert_post_data', $preserve, PHP_INT_MAX, 2);
        try {
            if (!wp_trash_post($id)) throw new RuntimeException('WordPress could not move this draft to Trash.', 409);
        } finally {
            remove_filter('wp_insert_post_data', $preserve, PHP_INT_MAX);
        }
        self::check($type, $snapshot, true);
    }
}
