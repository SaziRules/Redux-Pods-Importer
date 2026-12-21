<?php
if (!defined('ABSPATH')) exit;

/** Only configured custom fields enter the Pods writer. Native post properties have their own allowlist. */
final class RPI_Schema {
    private const SCALAR = ['text', 'paragraph', 'wysiwyg', 'number', 'currency', 'website', 'email', 'phone', 'boolean'];

    public static function read_only(callable $operation): mixed {
        // On a cold read, Pods may populate its database-backed schema caches.
        // Serve those cache modes from this request only, including repeated lookups.
        $cache = [];
        $database_cache = ['transient' => true, 'site-transient' => true, 'option-cache' => true];
        $override = static fn($previous, $mode) => isset($database_cache[$mode]) || $previous;
        $get = static function ($value, $mode, $key) use (&$cache, $database_cache) {
            return isset($database_cache[$mode]) ? ($cache[$mode][$key] ?? false) : $value;
        };
        $set = static function ($previous, $mode, $key, $original_key, $value) use (&$cache, $database_cache) {
            if (!isset($database_cache[$mode])) return $previous;
            $cache[$mode][$key] = $value;
            return true;
        };
        add_filter('pods_view_cache_alt_get', $override, PHP_INT_MAX, 2);
        add_filter('pods_view_cache_alt_get_value', $get, PHP_INT_MAX, 3);
        add_filter('pods_view_cache_alt_set', $set, PHP_INT_MAX, 5);
        try {
            return $operation();
        } finally {
            remove_filter('pods_view_cache_alt_get', $override, PHP_INT_MAX);
            remove_filter('pods_view_cache_alt_get_value', $get, PHP_INT_MAX);
            remove_filter('pods_view_cache_alt_set', $set, PHP_INT_MAX);
        }
    }

    public static function discover(): array {
        if (!function_exists('pods') || !function_exists('pods_api')) throw new RuntimeException('Activate Pods first.');
        $out = [];
        foreach (get_post_types(['show_ui' => true, '_builtin' => false], 'objects') as $name => $pt) {
            if ($name === 'elementor_library' || !current_user_can($pt->cap->edit_posts)) continue;
            $pod = pods_api()->load_pod(['name' => $name], false);
            if (!$pod || is_wp_error($pod) || !empty($pod['internal']) || $pod['type'] !== 'post_type' || $pod['storage'] !== 'meta') continue;
            if (!pods_permission($pod)) continue;
            $out[] = ['name' => $name, 'label' => $pt->label, 'storage' => 'meta'];
        }
        return $out;
    }

    public static function fields(string $type): array {
        if (!in_array($type, array_column(self::discover(), 'name'), true)) {
            throw new RuntimeException('Choose an available meta-backed custom post type.');
        }
        $pod = pods_api()->load_pod(['name' => $type], false);
        $fields = [
            'post_id' => ['label'=>'WordPress post ID', 'type'=>'id', 'group'=>'Identity', 'aliases'=>['ID','record_id']],
            'post_title' => ['label'=>'Post title', 'type'=>'text', 'group'=>'Core', 'aliases'=>['title']],
            'post_name' => ['label'=>'Post slug', 'type'=>'slug', 'group'=>'Core', 'aliases'=>['slug','post_slug']],
            'post_excerpt' => ['label'=>'Excerpt', 'type'=>'paragraph', 'group'=>'Core', 'aliases'=>['excerpt','short_description']],
        ];
        foreach ($fields as $key => &$descriptor) $descriptor['key'] = $key;
        unset($descriptor);
        $native_fields = $pod->get_object_fields();
        $reserved = array_keys($native_fields);
        foreach ($native_fields as $native) {
            $reserved[] = $native['name'];
            $reserved = array_merge($reserved, (array) ($native['alias'] ?? []), (array) ($native['aliases'] ?? []));
        }
        foreach ($pod->get_fields() as $f) {
            $name = (string) $f['name'];
            if (isset($fields[$name]) || in_array($name, $reserved, true)
                || !preg_match('/^[a-z][a-z0-9_]*$/D', $name)) continue;
            $kind = (string) $f['type'];
            $group = $f->get_group_object();
            $descriptor = [
                'key'=>$name, 'label'=>(string) $f['label'], 'group'=>'Pods',
                'group_label'=>is_object($group) ? $group->get_label() : 'Pods',
                'type'=>$kind, 'required'=>!empty($f['required']), 'unique'=>false,
                'default'=>null, 'target'=>'', 'multiple'=>false, 'limit'=>0, 'aliases'=>[],
            ];
            $reason = '';
            if (in_array($kind, ['number', 'currency'], true)) {
                $options = [];
                foreach (['format', 'format_type', 'format_sign', 'decimals', 'max_length', 'format_soft', 'html5'] as $suffix) {
                    $key = $kind . '_' . $suffix;
                    if (isset($f[$key])) $options[$key] = $f[$key];
                }
                $codec = class_exists('PodsForm') ? PodsForm::field_loader($kind) : null;
                if (1 !== (int)($f['field_pre_save'] ?? 1)) {
                    $reason = 'The native Pods numeric encoder is disabled for this field.';
                } elseif (!is_object($codec) || get_class($codec) !== 'PodsField_' . ucfirst($kind) || !is_callable([$codec, 'get_number_format_args'])) {
                    $reason = 'Pods numeric formatting is unavailable.';
                } else {
                    $descriptor['numeric_options'] = $options;
                    // The effective separators can change with the site locale even if the field options stay the same.
                    $descriptor['numeric_format'] = $codec->get_number_format_args($options);
                }
            } elseif ($kind === 'file') {
                $reason = RPI_Media::describe($f,$descriptor);
            } elseif ($kind === 'pick') {
                $target = (string) $f->get_related_object_name();
                $descriptor['target'] = $target;
                $descriptor['multiple'] = $f->get_single_multi() === 'multi';
                $descriptor['limit'] = (int) $f->get_limit();
                if ($f->get_related_object_type() !== 'post_type' || !post_type_exists($target)) {
                    $reason = 'Only post relationships are supported.';
                }
                $statuses = ($f['pick_post_status'] ?? null) ?: ($f['post_status'] ?? []);
                if (!$statuses) $statuses = ['publish'];
                if (is_string($statuses)) {
                    if (str_starts_with($statuses, 'a:')) $statuses = pods_maybe_safely_unserialize($statuses);
                    if (is_string($statuses)) $statuses = array_map('trim', explode(',', $statuses));
                }
                $statuses = array_filter((array) $statuses, 'is_string');
                $allowed_statuses = RPI_Engine::EDITABLE_STATUSES;
                $descriptor['target_statuses'] = in_array('_pods_any', $statuses, true)
                    ? $allowed_statuses : array_values(array_intersect($allowed_statuses, $statuses));
                if (!$descriptor['target_statuses']) $reason = 'No supported relationship target statuses.';
                if (!empty($f['sister_id']) || !empty($f['sister_field']) || $f->get_bidirectional_field() || !empty($f['pick_where']) || !empty($f['pick_user_role'])
                    || !empty($f['pick_post_author']) || !empty($f['pick_custom']) || !empty($f['pick_display_filter'])) {
                    $reason = 'This relationship has a custom selection rule or updates another field.';
                }
            } elseif ($kind === 'boolean') {
                $descriptor['yes_required'] = (($f['boolean_format_type'] ?? '') ?: 'checkbox') === 'checkbox';
            } elseif (!in_array($kind, self::SCALAR, true)) {
                $reason = 'Unsupported field type.';
            }
            if (self::restricted($f) || (!empty($f['group']) && !is_object($group)) || (is_object($group) && self::restricted($group))) {
                $reason = 'Field or group has a visibility, permission or edit restriction.';
            }
            if ($f->is_repeatable() || !empty($f['read_only']) || !empty($f['readonly']) || !empty($f['hidden'])) {
                $reason = 'Repeated, hidden or read-only field.';
            }
            $default = $f['default'] ?? ($f['default_value'] ?? null);
            if (!in_array($kind,['pick','file'],true) && is_scalar($default) && (string) $default !== '' && !str_contains((string) $default, '{@')
                && empty($f['default_value_parameter'])) {
                $descriptor['default'] = (string) $default;
            }
            $descriptor['unique'] = !$reason && !empty($f['unique']) && in_array($kind, ['text','email','phone'], true);
            // Pods truncates these field types at a native default even when the definition omits the option.
            $default_length = ['text'=>255,'email'=>255,'website'=>255,'phone'=>25][$kind] ?? 0;
            $descriptor['max_length'] = max(0, (int) ($f[$kind . '_max_length'] ?? $default_length));
            $descriptor['supported'] = $reason === '';
            $descriptor['reason'] = $reason;
            $fields[$name] = $descriptor;
        }
        if (defined('WPSEO_VERSION')) {
            foreach (RPI_Engine::SEO as $key => [$label, $meta, $aliases]) {
                $collision = isset($fields[$key]);
                $destination = $collision ? 'yoast:' . $key : $key;
                if ($collision) {
                    $fields[$key]['manual_only'] = true;
                    if ($fields[$key]['supported']) $fields[$key]['reason'] = 'Choose the Pods or Yoast destination explicitly.';
                }
                $fields[$destination] = ['key'=>$destination, 'label'=>$label, 'type'=>$key === 'seo_canonical' ? 'website' : 'text',
                    'group'=>'SEO', 'aliases'=>$aliases, 'manual_only'=>$collision || $key === 'seo_canonical'];
            }
        }
        return $fields;
    }

    private static function restricted($object): bool {
        return !pods_permission($object) || pods_has_permissions($object)
            || !empty($object['enable_conditional_logic']) || $object->is_conditional_logic_enabled() || !empty($object['depends-on']) || !empty($object['excludes-on']);
    }
}
