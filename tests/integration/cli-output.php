<?php
if (PHP_SAPI !== 'cli') exit;
// Drive the command callbacks with real WordPress and SQL. A separate local run exercises the WP-CLI binary.
define('WP_CLI',true);
class RPI_Stream_Test_Output {
    public static array $last=[];
    public static int $rows=0;
    public static function add_command($name,$command) {}
    public static function line($json) {
        self::$last=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if ((self::$last['kind']??'')==='row') self::$rows++;
    }
    public static function error($message) { throw new RuntimeException($message); }
    public static function halt($code) { throw new RuntimeException('Command refused blocked records.'); }
}
class_alias('RPI_Stream_Test_Output','WP_CLI');
require_once WP_PLUGIN_DIR.'/redux-pods-importer/includes/cli.php';
