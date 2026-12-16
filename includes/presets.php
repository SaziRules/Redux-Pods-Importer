<?php
if (!defined('ABSPATH')) exit;

final class RPI_Presets {
    private static function configuration(array $data, array $schema, array $headers): array {
        $mapping = $data['mapping'] ?? null;
        $opts = $data['options'] ?? null;
        if (!is_array($mapping) || !is_array($opts)) throw new RuntimeException('Choose a mapping and import strategy.');
        $types = [];
        foreach ($mapping as $key=>$column) {
            $field = $schema[$key] ?? null;
            if (!$field || !($field['supported'] ?? true) || !is_string($column) || ($column!=='' && !in_array($column,$headers,true))) {
                throw new RuntimeException('The preset references an unavailable field or source column.',409);
            }
            $types[$key] = [$field['group'],$field['type'],$field['target'] ?? '',!empty($field['multiple'])];
        }
        $mode = $opts['mode'] ?? 'upsert';
        $match = $opts['match_by'] ?? 'post_name';
        $preserve = $opts['preserve_blank'] ?? true;
        $separator = $opts['relationship_delimiter'] ?? '|';
        if (!in_array($mode,['update','create','upsert'],true) || !is_bool($preserve) || !in_array($separator,['|',',',';'],true)
            || !is_string($match) || ($mapping[$match] ?? '')==='' || (!in_array($match,['post_name','post_id'],true) && empty($schema[$match]['unique']))) {
            throw new RuntimeException('The preset requires a valid mapped identity and import options.');
        }
        return ['mapping'=>$mapping,'types'=>$types,'options'=>['mode'=>$mode,'match_by'=>$match,'preserve_blank'=>$preserve,
            'relationship_delimiter'=>$separator,'rules'=>RPI_Rules::validate($opts['rules'] ?? [],$headers)]];
    }

    public static function request(array $data, array $schema, array $headers): array {
        return self::library($data,'rpi_presets_',static fn($input)=>self::configuration($input,$schema,$headers));
    }

    public static function library(array $data,string $prefix,callable $configure): array {
        $key = $prefix . get_current_user_id();
        $pod = $data['pod'];
        $action = $data['action'] ?? '';
        return RPI_Journal::locked(static function () use ($data,$key,$pod,$action,$configure) {
            $library = get_option($key, []);
            $id = $data['id'] ?? '';
            if (!is_string($id)) throw new RuntimeException('Invalid preset identifier.');
            $preset = $library[$id] ?? null;
            if ($id!=='' && (!$preset || $preset['pod']!==$pod)) throw new RuntimeException('Preset unavailable.',404);
            if ($action==='load') {
                if (!$preset) throw new RuntimeException('Choose a preset.',404);
                $config = $configure($preset);
                if ($config['types']!==$preset['types']) throw new RuntimeException('The destination schema changed since this preset was saved.',409);
                unset($config['types']);
                return $config;
            }
            if ($action==='save' || $action==='delete') {
                if ($preset && ($data['revision'] ?? null)!==$preset['revision']) throw new RuntimeException('The preset changed. Refresh the list.',409);
                if ($action==='delete') {
                    if (!$preset || ($data['confirm'] ?? false)!==true) throw new RuntimeException('Confirm removal of a saved preset.');
                    unset($library[$id]);
                } else {
                    $name = $data['name'] ?? '';
                    if (!is_string($name) || $name==='' || $name!==sanitize_text_field($name) || strlen($name)>120) throw new RuntimeException('Choose a short, plain-text preset name.');
                    if (!$preset && count($library)>=32) throw new RuntimeException('Remove a preset before adding another.',409);
                    foreach ($library as $other_id=>$other) {
                        if ($other_id!==$id && $other['pod']===$pod && strcasecmp($other['name'],$name)===0) throw new RuntimeException('A preset with that name exists.',409);
                    }
                    $config = $configure($data);
                    if ($id==='') $id = bin2hex(random_bytes(12));
                    $library[$id] = ['id'=>$id,'pod'=>$pod,'name'=>$name,'revision'=>($preset['revision'] ?? 0)+1] + $config;
                }
                if (strlen(serialize($library))>1048576) throw new RuntimeException('Your saved presets exceed 1 MiB.');
                if (!$library) {
                    if (!delete_option($key) && get_option($key,false)!==false) throw new RuntimeException('Could not clear presets.',503);
                } elseif (!update_option($key,$library,false) && get_option($key)!==$library) throw new RuntimeException('Could not save the preset library.',503);
            } elseif ($action!=='list') throw new RuntimeException('Unknown preset operation.');
            $items = [];
            foreach ($library as $entry) if ($entry['pod']===$pod) $items[] = array_intersect_key($entry,array_flip(['id','name','revision']));
            return ['presets'=>$items,'id'=>$action==='save' ? $id : ''];
        });
    }
}
