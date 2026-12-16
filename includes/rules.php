<?php
if (!defined('ABSPATH')) exit;

/** Ordered column operations and include predicates, evaluated on the server during signed review. */
final class RPI_Rules {
    public const OPERATIONS = ['trim','upper','lower','prefix','suffix','replace','date_format','fill_column','join_column','equals','not_equals','contains','not_empty'];
    public const DATE_FORMATS = ['Y-m-d','Y/m/d','d/m/Y','m/d/Y','d.m.Y','Ymd'];

    public static function validate($rules, array $headers): array {
        if (!is_array($rules) || count($rules)>32 || ($rules && array_keys($rules)!==range(0,count($rules)-1))) throw new RuntimeException('Choose at most 32 ordered field rules.');
        $validated = [];
        foreach ($rules as $rule) {
            if (!is_array($rule) || array_diff_key($rule,array_flip(['column','op','value','replacement'])) ||
                !in_array($rule['column'] ?? null,$headers,true) || !in_array($rule['op'] ?? null,self::OPERATIONS,true)) {
                throw new RuntimeException('A rule references an unavailable column or operation.');
            }
            if (in_array($rule['op'],['upper','lower'],true) && (!function_exists('mb_strtoupper') || !function_exists('mb_strtolower'))) {
                throw new RuntimeException('Unicode case conversion requires PHP mbstring.');
            }
            $value = $rule['value'] ?? '';
            $replacement = $rule['replacement'] ?? '';
            if (!is_string($value) || !is_string($replacement) || strlen($value)>512 || strlen($replacement)>512 ||
                (in_array($rule['op'],['replace','contains'],true) && $value==='')) throw new RuntimeException('Choose a valid rule operand of at most 512 bytes.');
            if ($rule['op']==='date_format' && (!in_array($value,self::DATE_FORMATS,true) || !in_array($replacement,self::DATE_FORMATS,true))) {
                throw new RuntimeException('Choose supported input and output calendar date formats.');
            }
            if (in_array($rule['op'],['join_column','fill_column'],true) && ($value===$rule['column'] || !in_array($value,$headers,true))) {
                throw new RuntimeException('Choose another available source column for this rule.',409);
            }
            $validated[] = ['column'=>$rule['column'],'op'=>$rule['op'],'value'=>$value,'replacement'=>$replacement];
        }
        return $validated;
    }

    public static function apply(array &$row, array $rules): string {
        foreach ($rules as $i=>$rule) {
            $field = $rule['column'];
            $input = $row[$field];
            $arg = $rule['value'];
            $pass = true;
            switch ($rule['op']) {
                case 'equals': $pass = $input === $arg; break;
                case 'not_equals': $pass = $input !== $arg; break;
                case 'contains': $pass = str_contains($input,$arg); break;
                case 'not_empty': $pass = trim($input) !== ''; break;
                case 'trim': $row[$field] = trim($input); break;
                case 'upper': $row[$field] = mb_strtoupper($input,'UTF-8'); break;
                case 'lower': $row[$field] = mb_strtolower($input,'UTF-8'); break;
                case 'prefix': $row[$field] = $arg . $input; break;
                case 'suffix': $row[$field] = $input . $arg; break;
                case 'fill_column':
                    if (trim($input)==='') $row[$field]=$row[$arg];
                    break;
                case 'join_column':
                    $other=$row[$arg];
                    if (trim($other)==='') break;
                    if (trim($input)==='') {
                        $row[$field]=$other;
                        break;
                    }
                    if (strlen($input)+strlen($rule['replacement'])+strlen($other)>RPI_Engine::MAX_BYTES) {
                        throw new RuntimeException('Joined column would exceed the source size limit.');
                    }
                    $row[$field]=$input.$rule['replacement'].$other;
                    break;
                case 'date_format':
                    if ($input==='') break;
                    $date=preg_match('~^[0-9./-]{8,10}$~D',$input)
                        ? DateTimeImmutable::createFromFormat('!'.$arg,$input,new DateTimeZone('UTC')) : false;
                    if (!$date || $date->format($arg)!==$input || $date->format('Y')==='0000') {
                        throw new UnexpectedValueException('Rule '.($i+1).' on '.$field.' requires a valid calendar date in '.$arg.' format.');
                    }
                    $row[$field]=$date->format($rule['replacement']);
                    break;
                case 'replace':
                    $new = $rule['replacement'];
                    if (strlen($input) + substr_count($input,$arg)*(strlen($new)-strlen($arg)) > RPI_Engine::MAX_BYTES) {
                        throw new RuntimeException('Replacement would exceed the source size limit.');
                    }
                    $row[$field] = str_replace($arg,$new,$input);
                    break;
            }
            if (!$pass) return 'Excluded by rule ' . ($i+1) . ' on ' . $field . '.';
            if (strlen($row[$field])>RPI_Engine::MAX_BYTES) throw new RuntimeException('Transformed cell exceeds the source size limit.');
        }
        return '';
    }
}
