<?php
// Standalone PHP smoke checks. No WordPress boot or database writes.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);define('WPSEO_VERSION','mock');
require __DIR__.'/../includes/engine.php';
function verify($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
function rejects($fn,$msg){try{$fn();}catch(RuntimeException $e){verify(true,$msg);return;}throw new RuntimeException('Expected rejection: '.$msg);}
$tmp=tempnam(sys_get_temp_dir(),'rpi');
try{
 file_put_contents($tmp,"\xEF\xBB\xBFslug,h1,body\r\nalpha,Hello,\"<p>Line 1, quoted\"\" text\nLine 2</p>\"\r\n");
 $csv=RPI_Engine::parse_csv($tmp);
 verify($csv['headers']===['slug','h1','body'],'BOM and header parsing');
 verify(count($csv['rows'])===1&&$csv['rows'][0]['body']==="<p>Line 1, quoted\" text\nLine 2</p>",'Quoted commas, escaped quotes and multiline HTML preserved');
 file_put_contents($tmp,"slug,slug\na,b\n");rejects(fn()=>RPI_Engine::parse_csv($tmp),'Duplicate headers rejected');
 file_put_contents($tmp,"slug,title\na\n");rejects(fn()=>RPI_Engine::parse_csv($tmp),'Ragged rows rejected');
 file_put_contents($tmp,"slug;title\na;Name\n");verify(RPI_Engine::parse_csv($tmp,';')['rows'][0]['title']==='Name','Semicolon delimiter');
 $schema=['h1'=>['label'=>'Hero heading'],'post_name'=>['label'=>'Post slug','aliases'=>['slug']],'image'=>['label'=>'Image','supported'=>false]];
 verify(RPI_Engine::auto_map(['Hero Heading','slug','image'],$schema)===['h1'=>'Hero Heading','post_name'=>'slug'],'Normalized label, alias and unsupported-field mapping');
 verify(RPI_Engine::auto_map(['Hero Heading','hero-heading'],$schema)===[],'Ambiguous normalized mapping skipped');
 verify(RPI_Engine::convert(['type'=>'boolean'],'false','|')===0,'False boolean preserved');
 rejects(fn()=>RPI_Engine::convert(['type'=>'number'],'not numeric','|'),'Invalid numeric value rejected');
 file_put_contents($tmp,"\xEF\xBB\xBF\"slug\",title\r\na,Name\r\n");
 verify(RPI_Engine::parse_csv($tmp)['headers'][0]==='slug','Quoted first header after BOM');
 foreach (['Unclosed quoted field'=>"slug,title\na,\"unfinished",'Quote inside unquoted field'=>"slug,title\na,ab\"cd",'Text after closing quote'=>"slug,title\na,\"b\"c",'Binary content'=>"slug,title\na,b\0c"] as $case=>$input) {
  file_put_contents($tmp,$input); rejects(fn()=>RPI_Engine::parse_csv($tmp),$case.' rejected');
 }
 file_put_contents($tmp,"slug,title\n".str_repeat("a,b\n",1000));
 verify(count(RPI_Engine::parse_csv($tmp)['rows'])===1000,'1,000-row bounded file parsed');
 file_put_contents($tmp,"a,b\n",FILE_APPEND);
 rejects(fn()=>RPI_Engine::parse_csv($tmp),'Row limit enforced');
 $ambiguous=['headline'=>['label'=>'Heading'],'hero'=>['label'=>'Heading']];
 verify(RPI_Engine::auto_map(['Heading'],$ambiguous)===[],'Shared label does not claim two destinations');
 verify(RPI_Engine::auto_map(['headline'],['headline'=>['label'=>'Headline'],'hero'=>['label'=>'Headline']])===['headline'=>'headline'],'Exact machine match reserves its header');
}finally{unlink($tmp);}
// Optional local test with exported configurations and matching CSV files.
if(isset($argv[1])){
 $dir=rtrim($argv[1],'/'); $total=0;$fieldsTotal=0;
 foreach(['01-service'=>'services','02-service-area'=>'service-areas','03-area-service'=>'area-services'] as $package=>$csvName){
  $p=json_decode(file_get_contents("$dir/miracle-pods-$package.json"),true,512,JSON_THROW_ON_ERROR)['pods'][0];
  $csv=RPI_Engine::parse_csv("$dir/miracle-$csvName-fields.csv"); $schema=[];
  foreach($p['groups'] as $group)foreach($group['fields'] as $field){$schema[$field['name']]=['label'=>$field['label'],'type'=>$field['type']];}
  $map=RPI_Engine::auto_map($csv['headers'],$schema);
  verify(count($map)===count($schema),$p['name'].': '.count($map).' exact custom-field mappings / '.count($csv['rows']).' CSV records');
  $fieldsTotal+=count($map);$total+=count($csv['rows']);
 }
 verify($total===96&&$fieldsTotal===133,'All three supplied datasets accounted for (96 records / 133 fields)');
}
