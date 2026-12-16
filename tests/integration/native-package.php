<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
require __DIR__.'/rest-client.php';
require_once PODS_DIR.'components/Migrate-Packages/Migrate-Packages.php';
$mode=$argv[1]??'';
$file=$argv[2]??'';
$owner=rpi_session((int)get_user_by('login','labadmin')->ID);
$names=['lab_schema_parent','lab_schema_child'];

function native_export(array $names): array {
    $ids=[];
    foreach ($names as $name) {
        $pod=pods_api()->load_pod(['name'=>$name],false);
        rpi_expect($pod && !is_wp_error($pod),'Expected a native Pod.');
        $ids[]=(int)$pod['id'];
    }
    $native=Pods_Migrate_Packages::export(['pods'=>$ids]);
    return json_decode($native,true,64,JSON_THROW_ON_ERROR);
}

if ($mode==='source') {
    foreach ($names as $i=>$name) {
        rpi_expect(!pods_api()->load_pod(['name'=>$name],false),'Use a fresh synthetic fixture.');
        $field=$i?['name'=>'parent_ref','label'=>'Parent','type'=>'pick','pick_object'=>'post_type','pick_val'=>$names[0]]
            :['name'=>'external_code','label'=>'External code','type'=>'text','required'=>1];
        $id=pods_api()->save_pod(['name'=>$name,'label'=>$name,'type'=>'post_type','storage'=>'meta','public'=>1,'show_ui'=>1,
            'groups'=>[['name'=>'details','label'=>'Details','fields'=>[$field,['name'=>'unused_notes','type'=>'paragraph','label'=>'Unused notes']]]]]);
        rpi_expect(is_numeric($id) && $id>0,'Could not create fixture Pod.');
    }
    file_put_contents($file,wp_json_encode(native_export($names),JSON_PRETTY_PRINT));
    echo "PASS exported native definitions from Pods.\n";
    exit;
}

$original=json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR);
if ($mode==='verify') {
    $canonical=static function(array $package): array {
        $result=[];
        foreach ($package['pods'] as $pod) {
            unset($pod['id'],$pod['_migrated_28']);
            foreach ($pod['groups'] as &$group) {
                unset($group['id']);foreach ($group['fields'] as &$field) unset($field['id']);unset($field);
            }
            unset($group);
            $result[$pod['name']]=$pod;
        }
        return $result;
    };
    rpi_expect($canonical(native_export($names))==$canonical($original),'Destination definitions differ from the original Pods export.');
    foreach ($names as $name) {
        rpi_expect(!(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type=%s",$name)),'Unexpected record creation.');
    }
    exit;
}
rpi_expect($mode==='destination','Choose source or destination.');
$before=rpi_content_digest();
$upload=static fn($json)=>rpi_http('upload',$owner,null,$json,[],'native-pods-export.json');
$ordinary=rpi_response($upload('[{"pods":"table value","@meta":"literal column"}]'),'Upload ordinary JSON records');
rpi_expect(isset($ordinary['token']) && !isset($ordinary['package']),'Ordinary records were mistaken for Pod definitions.');
rpi_expect($upload(wp_json_encode($original+['settings'=>['test'=>'excluded']]))[0]===400,'A site-settings package was accepted.');
$view=rpi_response($upload("\xef\xbb\xbf".str_repeat(' ',4100).wp_json_encode($original)),'Upload native definitions');
rpi_expect(count($view['definitions'])===2 && !array_filter(array_column($view['definitions'],'exists')) && $view['datasets']===[] &&
    array_map(static fn($pod)=>count($pod['fields']),$view['definitions'])===[2,2] && rpi_content_digest()===$before,'Preview lost fields or wrote to content.');
$payload=['package'=>$view['package'],'confirm'=>true];
rpi_expect(rpi_http('prepare-package',$owner,['package'=>$view['package']])[0]===403,'Creation bypassed confirmation.');
rpi_response(rpi_http('prepare-package',$owner,$payload),'Create native definitions');
$after=rpi_content_digest();
rpi_response(rpi_http('prepare-package',$owner,$payload),'Retry creation');
rpi_expect(rpi_content_digest()===$after,'A repeated confirmation changed content.');
rpi_expect(rpi_http('package-source',$owner,$payload+['pod'=>$names[0]])[0]===409,'A schema-only upload exposed a record source.');
$again=rpi_response($upload(wp_json_encode($original)),'Reopen definitions');
rpi_expect(count(array_filter(array_column($again['definitions'],'exists')))===2,'Existing identical definitions were not recognized.');
$altered=$original;
$key=array_key_first($altered['pods']);
$altered['pods'][$key]['label']='Different definition';
rpi_expect($upload(wp_json_encode($altered))[0]===409 && rpi_content_digest()===$after,'A conflicting definition changed content.');
$p=proc_open([PHP_BINARY,__FILE__,'verify',$file],[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
rpi_expect(proc_close($p)===0,'Independent native readback failed.');
echo "PASS native JSON upload, unused fields, relationship target, empty Pods, ordinary JSON records, compatible retry and conflicting schema preservation.\n";
