<?php
// Minimal WordPress post-write hook dispatcher for the standalone engine and native codec tests.
if (PHP_SAPI !== 'cli') exit;
function add_filter($hook, $callback, $priority = 10, $accepted = 1) {
    if ($hook === 'wp_insert_post_data') $GLOBALS['post_filters'][spl_object_id($callback)] = [$callback, $accepted];
    return true;
}
function remove_filter($hook, $callback, $priority) {
    if ($hook === 'wp_insert_post_data') unset($GLOBALS['post_filters'][spl_object_id($callback)]);
}
function apply_filters($hook, $value, ...$args) {
    if ($hook !== 'wp_insert_post_data') return $value;
    foreach ($GLOBALS['post_filters'] ?? [] as [$callback, $accepted]) {
        $value = $callback(...array_slice([$value, ...$args], 0, $accepted));
    }
    return $value;
}
