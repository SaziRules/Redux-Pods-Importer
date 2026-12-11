<?php
// php tests/native-numeric.php /path/to/wp-content/plugins/pods
// Runs the installed Pods field codecs. WordPress records and permissions use the engine test fixture.
if (PHP_SAPI !== 'cli') exit;
$pods_directory = $argv[1] ?? '';
if (!is_file($pods_directory . '/classes/fields/currency.php')) {
    fwrite(STDERR, "Pass the installed Pods plugin directory as the first argument.\n");
    exit(2);
}
define('ABSPATH', __DIR__);
function __($message, $domain = '') { return $message; }
function add_filter($hook, $callback, ...$arguments) { return true; }
function apply_filters($hook, $value, ...$arguments) { return $value; }
function wp_unslash($value) { return stripslashes($value); }

require $pods_directory . '/includes/data.php';
require $pods_directory . '/classes/PodsForm.php';
require $pods_directory . '/classes/PodsField.php';
require $pods_directory . '/classes/fields/number.php';
require $pods_directory . '/classes/fields/currency.php';
PodsForm::$loaded['number'] = new PodsField_Number();
PodsForm::$loaded['currency'] = new PodsField_Currency();
$wp_locale = (object)['number_format'=>['thousands_sep'=>',', 'decimal_point'=>'.']];
require __DIR__ . '/engine.php';
$permit = true;

function numeric_plan(string $type, array $options, string $value): array {
    $GLOBALS['fields']['credit'] = new FieldDouble(['type'=>$type, 'name'=>'credit', 'label'=>'Credit'] + $options);
    return plan_row(['post_name'=>'algebra', 'credit'=>$value], ['mode'=>'update']);
}

$before = serialize([$posts, $meta]);
foreach (['number', 'currency'] as $type) {
    $options = [$type . '_decimals'=>2, $type . '_format'=>'9999.99'];
    $row = numeric_plan($type, $options, '+12.7500');
    check(!$row['errors'] && $row['changes']['credit']['after'] === '12.75'
        && PodsForm::pre_save($type, $row['data']['credit'], 5, 'credit', $options) === '12.75',
        "$type preserves the exact decimal value accepted by the installed Pods encoder");
    foreach (['12.755', '9007199254740993', '1e3', '1,234.56'] as $invalid) {
        $row = numeric_plan($type, $options, $invalid);
        check((bool)$row['errors'] && !isset($row['data']['credit']), "$type rejects lossy or ambiguous input $invalid");
    }
    $european = [$type . '_format'=>'9.999,99', $type . '_decimals'=>2];
    $row = numeric_plan($type, $european, '12.75');
    check(PodsForm::pre_save($type, '12.75', 5, 'credit', $european) === '1275.00' && (bool)$row['errors'],
        "$type refuses a dot that the configured native formatter removes as a thousands separator");
    $row = numeric_plan($type, $options, '-0.00');
    check(!$row['errors'] && $row['changes']['credit']['after'] === '0', "$type preserves numeric zero");
}

check((bool)numeric_plan('number', [], '12.75')['errors'], 'Unconfigured plain number honors the native zero-decimal default');
check(!numeric_plan('currency', [], '12.75')['errors'], 'Unconfigured currency honors the native two-decimal default');
$native_currency = PodsForm::$loaded['currency'];
PodsForm::$loaded['currency'] = new class extends PodsField_Currency {};
check(!RPI_Engine::schema('course')['credit']['supported'], 'A replacement field encoder is excluded from read-only numeric preflight');
PodsForm::$loaded['currency'] = $native_currency;
check(!numeric_plan('number', ['number_format'=>'9.999,99', 'number_decimals'=>2, 'number_format_type'=>'slider'], '12.75')['errors'],
    'Slider fields accept a dot where the native slider encoder preserves it');
$fields['credit']['field_pre_save'] = 0;
check(!RPI_Engine::schema('course')['credit']['supported'], 'Disabled native numeric encoder is excluded from mapping');
$review = numeric_plan('number', ['number_decimals'=>2], '12.75');
check(!$review['errors'], 'Initial locale accepts decimal input');
$wp_locale->number_format = ['thousands_sep'=>'.', 'decimal_point'=>','];
denied(fn()=>RPI_Engine::write('course', $review, true), 'A locale change invalidates an approved numeric schema before writing');
check((bool)numeric_plan('number', ['number_decimals'=>2], '12.75')['errors'], 'New locale blocks the affected decimal on fresh review');
$wp_locale->number_format = ['thousands_sep'=>',', 'decimal_point'=>'.'];
$review = numeric_plan('currency', ['currency_decimals'=>2], '12.75');
$fields['credit']['currency_decimals'] = 0;
denied(fn()=>RPI_Engine::write('course', $review, true), 'A precision change invalidates an approved currency schema before writing');
check($before === serialize([$posts, $meta]), 'Numeric reviews and stale executions preserve every fixture record and field');
