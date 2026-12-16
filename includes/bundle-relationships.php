<?php
if (!defined('ABSPATH')) exit;

/** Plan the order in which packaged records and their native relationship fields can be restored. */
final class RPI_Bundle_Relationships {
    public static function post_target(array $pod,array $field): ?string {
        if (($field['type']??'')!=='pick') return null;
        $object=$field['pick_object']??'';
        if ($object==='__current__') $object=$pod['type'];
        if ($object!=='post_type') return null;
        $target=$field['pick_val']??'';
        return $target==='__current__' ? $pod['name'] : (is_string($target)?$target:null);
    }

    /** Observe each already-decoded source row. Once a field is populated its target is known for the whole table. */
    public static function observer(array $definition,array $tables,array &$populated): ?callable {
        $candidates=[];
        foreach ($definition['groups'] as $group) foreach ($group['fields'] as $field) {
            $target=self::post_target($definition,$field);
            if ($target!==null && isset($tables[$target])) $candidates[$field['name']]=['target'=>$target,'required'=>!empty($field['required'])];
        }
        if (!$candidates) return null;
        return static function (array $row) use (&$candidates,&$populated): bool {
            foreach ($candidates as $field=>$reference) {
                if (!array_key_exists($field,$row)) unset($candidates[$field]);
                elseif ($row[$field]!=='') {
                    $populated[$field]=$reference;
                    unset($candidates[$field]);
                }
            }
            return (bool)$candidates;
        };
    }

    private static function reaches(array $parents,string $from,string $target): bool {
        $pending=[$from];
        $seen=[];
        while ($pending) {
            $name=array_pop($pending);
            if ($name===$target) return true;
            if (isset($seen[$name])) continue;
            $seen[$name]=true;
            foreach ($parents[$name] as $parent=>$_) $pending[]=$parent;
        }
        return false;
    }

    public static function plan(array $tables,array $references): array {
        $parents=array_fill_keys(array_keys($tables),[]);
        $deferred=$required_cycles=[];
        foreach ($references as $type=>$fields) foreach ($fields as $field=>$reference) {
            if ($reference['required']) $parents[$type][$reference['target']]=true;
        }
        // A required cycle needs existing targets. Keep every required mapping in its record review.
        foreach ($references as $type=>$fields) foreach ($fields as $field=>$reference) {
            if ($reference['required'] && self::reaches($parents,$reference['target'],$type)) $required_cycles[$type][]=$field;
        }
        foreach ($references as $type=>$fields) foreach ($fields as $field=>$reference) {
            $target=$reference['target'];
            if ($reference['required'] || isset($parents[$type][$target])) continue;
            if (self::reaches($parents,$target,$type)) $deferred[$type][$field]=$target;
            else $parents[$type][$target]=true;
        }
        $sets=$visited=[];
        $visit=static function (string $type) use (&$visit,&$visited,&$sets,$parents,$tables,$deferred,$required_cycles) {
            if (isset($visited[$type])) return;
            $visited[$type]=true;
            foreach ($parents[$type] as $parent=>$_) $visit($parent);
            $sets[]=['pod'=>$type,'count'=>$tables[$type]['count'],'requires'=>array_keys($parents[$type]),
                'deferred'=>array_keys($deferred[$type]??[]),'requires_existing'=>$required_cycles[$type]??[]];
        };
        foreach (array_keys($tables) as $type) $visit($type);
        return ['datasets'=>$sets,'deferred'=>$deferred];
    }

    public static function fields(array $scope,string $pod,array $schema): array {
        if ($scope['pod']!==$pod) throw new RuntimeException('Use the Pod chosen in the package review.',409);
        foreach ($scope['fields'] as $key=>$target) {
            $field=$schema[$key]??null;
            if (($field['type']??'')!=='pick' || ($field['target']??'')!==$target || empty($field['supported']) || !empty($field['required'])) {
                throw new RuntimeException('A packaged relationship definition changed. Open a fresh package preview.',409);
            }
        }
        if ($scope['phase']==='records') return array_diff_key($schema,$scope['fields']);
        return array_intersect_key($schema,['post_name'=>true]+$scope['fields']);
    }

    public static function check(array $scope,string $pod,array $schema,array $mapping,array $options): void {
        $allowed=self::fields($scope,$pod,$schema);
        if (array_diff_key($mapping,$allowed)) throw new RuntimeException('A mapping falls outside this package step.',409);
        if (($options['match_by']??'post_name')!=='post_name' || ($mapping['post_name']??null)!=='post_name') {
            throw new RuntimeException('Keep the original slug mapping for this package step.',409);
        }
        if ($scope['phase']!=='relationships') return;
        if (($options['mode']??'')!=='update' ||
            ($options['preserve_blank']??true)!==true || !empty($options['rules']) ||
            ($options['relationship_delimiter']??'|')!=='|' || count($mapping)<2) {
            throw new RuntimeException('Restore relationships by updating existing records by their original slug, preserving blanks and using the packaged values.',409);
        }
        foreach ($mapping as $field=>$column) {
            if ($column!==$field) throw new RuntimeException('Use the original column for each packaged relationship.',409);
        }
    }
}
