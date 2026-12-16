<?php
if (!defined('ABSPATH')) exit;

/** Evidence for moving a newly imported, unchanged draft to the native Trash. */
final class RPI_Draft_Recovery {
    /** Record the native IDs before save_post hooks and the later Pods writes can interrupt creation. */
    public static function create(array $job, array $item, array &$snapshot, bool $allow_live): int {
        $uuid = $snapshot['creation']['uuid'];
        $blog = get_current_blog_id();
        $owner = get_current_user_id();
        if (registered_meta_key_exists('post', RPI_Engine::CREATION_META) || registered_meta_key_exists('post', RPI_Engine::CREATION_META, $job['pod'])) {
            return RPI_Engine::write($job['pod'], $item, $allow_live);
        }
        // A site's insert hooks may already own this key on a new post. Only add a new value.
        $add_once = static function ($previous, $post_id, $key, $value) use ($uuid) {
            if ($previous !== null || $key !== RPI_Engine::CREATION_META || $value !== $uuid) return $previous;
            return (bool) add_post_meta($post_id, $key, $value, true);
        };
        $capture = static function ($meta_id, $post_id, $key, $value) use ($job, $item, &$snapshot, $uuid, $blog, $owner) {
            if ($key !== RPI_Engine::CREATION_META || $value !== $uuid) return;
            if (get_current_blog_id() !== $blog || get_current_user_id() !== $owner ||
                get_post_type($post_id) !== $job['pod'] || get_post_status($post_id) !== 'draft' ||
                get_post_field('post_name', $post_id, 'raw') !== $item['slug']) {
                throw new RuntimeException('WordPress created the row outside its approved context. Inspect this import.');
            }
            if (!empty($snapshot['creation']['meta_id'])) {
                $snapshot['creation']['ambiguous'] = true;
                RPI_Journal::save_snapshot($job['token'], $item['row'], $snapshot);
                throw new RuntimeException('WordPress reported a duplicate draft creation identifier. Inspect this row.');
            }
            $snapshot['record_id'] = (int)$post_id;
            $snapshot['creation']['meta_id'] = (int)$meta_id;
            RPI_Journal::save_snapshot($job['token'], $item['row'], $snapshot);
        };
        add_filter('update_post_metadata', $add_once, PHP_INT_MAX, 4);
        add_action('added_post_meta', $capture, PHP_INT_MIN, 4);
        try {
            $id = RPI_Engine::write($job['pod'], $item, $allow_live, $uuid);
            if ($snapshot['record_id'] && $id !== $snapshot['record_id']) throw new RuntimeException('The inserted draft differs from its recorded identity.');
            return $id;
        } finally {
            remove_filter('update_post_metadata', $add_once, PHP_INT_MAX);
            remove_action('added_post_meta', $capture, PHP_INT_MIN);
        }
    }

    public static function has_identity(array $snapshot): bool {
        return empty($snapshot['id']) && empty($snapshot['creation']['ambiguous']) && !empty($snapshot['record_id']) &&
            (!empty($snapshot['creation']['meta_id']) || !empty($snapshot['created_draft']));
    }

    public static function verify_identity(string $type, array $snapshot): void {
        if (!self::has_identity($snapshot) || $snapshot['status'] !== 'draft') {
            throw new RuntimeException('There is no verified native identity for this draft creation.', 409);
        }
        if (!empty($snapshot['creation']['meta_id'])) {
            $marker = get_metadata_by_mid('post', $snapshot['creation']['meta_id']);
            if (!$marker || (int)$marker->post_id !== $snapshot['record_id'] || $marker->meta_key !== RPI_Engine::CREATION_META ||
                $marker->meta_value !== $snapshot['creation']['uuid']) {
                throw new RuntimeException('The original draft creation identifier changed. Inspect the record manually.', 409);
            }
        }
        if (!empty($snapshot['created_draft']) && self::evidence($type, $snapshot['slug'], $snapshot['record_id'], false) !== $snapshot['created_draft']) {
            throw new RuntimeException('The draft changed after its completed creation snapshot.', 409);
        }
    }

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
