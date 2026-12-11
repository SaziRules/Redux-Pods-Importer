<?php
if (!defined('ABSPATH')) exit;
final class RPI_REST {
    public static function routes(): void {
        $routes=[['/pods','GET','discover'],['/schema','GET','schema'],['/upload','POST','upload'],['/preflight','POST','preflight'],['/execute','POST','execute'],['/discard','POST','discard']];
        foreach($routes as [$path,$method,$fn]) register_rest_route('redux-importer/v1',$path,[
            'methods'=>$method,'permission_callback'=>function($r){return current_user_can('manage_options') && wp_verify_nonce($r->get_header('X-WP-Nonce'),'wp_rest');},
            'callback'=>function($r)use($fn){try{return rest_ensure_response(self::$fn($r));}catch(Throwable $e){return new WP_Error('rpi_error',$e->getMessage(),['status'=>400]);}}
        ]);
    }
    private static function key($token): string {
        if(!is_string($token)||!preg_match('/^[a-f0-9]{40}$/D',$token)) throw new RuntimeException('Invalid session.');
        return 'rpi_'.get_current_user_id().'_'.$token;
    }
    private static function token(): string {return bin2hex(random_bytes(20));}
    private static function load($token): array {
        $data=get_transient(self::key($token)); if(!is_array($data)) throw new RuntimeException('Session expired. Upload or validate again.');return $data;
    }
    private static function store($token,array $data): void {
        if(!set_transient(self::key($token),$data,HOUR_IN_SECONDS)) throw new RuntimeException('Could not save import session.');
    }
    public static function discover($r): array {return RPI_Engine::discover();}
    public static function schema($r): array {return array_values(RPI_Engine::schema((string)$r->get_param('pod')));}
    public static function upload($r): array {
        $files=$r->get_file_params(); $f=$files['file']??null;
        if(!$f||$f['error']!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))!=='csv') throw new RuntimeException('Choose a valid CSV file.');
        $csv=RPI_Engine::parse_csv($f['tmp_name'],(string)($r->get_param('delimiter')??','));
        $token=self::token(); self::store($token,['kind'=>'csv','csv'=>$csv]);
        return ['token'=>$token,'name'=>sanitize_file_name($f['name']),'headers'=>$csv['headers'],'count'=>count($csv['rows']),'sample'=>array_slice($csv['rows'],0,2)];
    }
    public static function preflight($r): array {
        $data=$r->get_json_params(); $source=self::load($data['source']??null);
        if($source['kind']!=='csv') throw new RuntimeException('Expected a CSV session.');
        $type=(string)($data['pod']??''); $schema=RPI_Engine::schema($type);
        $mapping=$data['mapping']??[]; $opts=$data['options']??[];
        if(!is_array($mapping)||!is_array($opts)) throw new RuntimeException('Invalid configuration.');
        $plan=RPI_Engine::plan($type,$source['csv'],$mapping,$opts);
        $public=[];$blocked=0;$live=0;$counts=['create'=>0,'update'=>0,'skip'=>0];
        foreach($plan as $p){if($p['errors'])$blocked++; if($p['warnings'])$live++; if(isset($counts[$p['action']]))$counts[$p['action']]++;
            $public[]=array_intersect_key($p,array_flip(['row','slug','id','action','status','errors','warnings']));}
        $token=self::token(); self::store($token,['kind'=>'plan','pod'=>$type,'plan'=>$plan,'cursor'=>0,'blocked'=>$blocked,'live'=>$live,'results'=>[],'running'=>false]);
        return ['token'=>$token,'rows'=>$public,'counts'=>$counts,'blocked'=>$blocked,'live'=>$live];
    }
    public static function execute($r): array {
        $data=$r->get_json_params();$token=$data['token']??null;$key=self::key($token);
        if(($data['confirm']??false)!==true) throw new RuntimeException('Explicit import confirmation required.');
        // Site-wide atomic lock avoids concurrent importer writes; never auto-steal a stale lock.
        $lock='rpi_execution_lock'; if(!add_option($lock,time(),'','no')) throw new RuntimeException('Another import is running or a previous request stopped. Inspect the site before clearing a stale lock.');
        try {
            $job=self::load($token); if($job['kind']!=='plan'||$job['blocked']||$job['running']) throw new RuntimeException('Plan blocked or interrupted; run a new preflight.');
            if($job['live']&&($data['allow_live']??false)!==true) throw new RuntimeException('Approve updates to existing live records explicitly.');
            $cursor=$job['cursor'];$total=count($job['plan']);
            if($cursor>=$total)return ['done'=>true,'cursor'=>$cursor,'total'=>$total,'results'=>$job['results']];
            $item=$job['plan'][$cursor];$job['running']=true;self::store($token,$job);
            $res=['row'=>$item['row'],'slug'=>$item['slug'],'id'=>$item['id'],'status'=>'skipped','message'=>''];
            try {if($item['action']!=='skip'){$res['id']=RPI_Engine::write($job['pod'],$item,($data['allow_live']??false)===true);$res['status']=$item['action']==='create'?'created':'updated';}}
            catch(Throwable $e){$res['status']='error';$res['message']=$e->getMessage();}
            $job['results'][]=$res;$job['cursor']++;$job['running']=false;
            if($res['status']==='error')$job['blocked']=1;
            self::store($token,$job);
            return ['done'=>$job['cursor']>=$total,'stopped'=>$job['blocked']>0,'cursor'=>$job['cursor'],'total'=>$total,'results'=>$job['results']];
        }finally{delete_option($lock);}
    }
    public static function discard($r): array { $data=$r->get_json_params();delete_transient(self::key($data['token']??null));return ['discarded'=>true]; }
}
add_action('rest_api_init',[RPI_REST::class,'routes']);
