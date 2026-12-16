<?php
if (!defined('ABSPATH')) exit;

/** Resumable browser transport. Raw parts belong to an expiring source, never to an executable job. */
final class RPI_Transfer {
    const PART_BYTES = 262144;

    private static function token(string $purpose,$value): string {
        return substr(hash_hmac('sha256',serialize([$purpose,get_current_blog_id(),get_current_user_id(),$value]),wp_salt('nonce')),0,40);
    }

    private static function id($handle): string {
        if (!is_string($handle) || !preg_match('/^[0-9a-f]{40}$/D',$handle)) throw new RuntimeException('Invalid upload handle.');
        return self::token('source-data',$handle);
    }

    private static function manifest(string $id): array {
        global $wpdb;
        $jobs=RPI_Work::table('jobs');
        $row=$wpdb->get_row($wpdb->prepare("SELECT row_token,upload_manifest,state,expires FROM $jobs
            WHERE token=%s AND owner_id=%d AND state IN ('upload','source') AND expires>%d",$id,get_current_user_id(),time()),ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('Cannot read the private transfer.',503);
        if (!$row || !$row['upload_manifest']) throw new RuntimeException('The upload expired. Select the file again.',410);
        $row['manifest']=json_decode($row['upload_manifest'],true,512,JSON_THROW_ON_ERROR);
        unset($row['upload_manifest']);
        return $row;
    }

    private static function next(string $batch): int {
        global $wpdb;
        $rows=RPI_Work::table('rows');
        $count=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $rows WHERE token=%s",$batch));
        if ($wpdb->last_error) throw new RuntimeException('Cannot read upload progress.',503);
        return (int)$count;
    }

    public static function begin($request): array {
        $data=$request->get_json_params();
        $bytes=$data['bytes']??0;
        self::check_size($bytes);
        $name=$data['name']??null;
        if (!is_string($name) || $name==='' || strlen($name)>255) throw new RuntimeException('Choose a file with a valid name.');
        $format=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        $delimiter=$data['delimiter']??',';
        if (!in_array($format,RPI_Browser_Source::FORMATS,true) || !in_array($delimiter,[',',";","\t"],true)) throw new RuntimeException('Choose a supported delimited or JSON record file.');
        $parts=$data['parts']??null;
        $required=(int)ceil($bytes/self::PART_BYTES);
        if (!is_array($parts) || count($parts)!==$required || array_keys($parts)!==range(0,$required-1)) throw new RuntimeException('The file requires a complete ordered part list.');
        foreach ($parts as $hash) if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('Invalid file part digest.');
        $spec=['name'=>sanitize_file_name($name),'format'=>$format,'delimiter'=>RPI_Browser_Source::delimiter($format,$delimiter),'bytes'=>$bytes,'parts'=>$parts];
        $handle=self::token('source-transfer',$spec);
        $id=self::id($handle);
        RPI_Work::install();
        RPI_Work::schedule();
        return RPI_Journal::locked(static function () use ($spec,$handle,$id) {
            global $wpdb;
            $state=RPI_Work::state($id);
            if ($state && (int)$state['expires']<=time()) {
                RPI_Work::remove($id);
                $state=null;
            }
            if ($state) {
                $row=self::manifest($id);
                if ($row['manifest']['spec']!==$spec) throw new RuntimeException('The upload description changed.',409);
                return ['handle'=>$handle,'next'=>self::next($row['row_token'])];
            }
            RPI_Work::check_source_allowance($spec['bytes']);
            if (!$wpdb->insert(RPI_Work::table('jobs'),['token'=>$id,'owner_id'=>get_current_user_id(),'source_token'=>$id,'row_token'=>bin2hex(random_bytes(20)),
                'state'=>'upload','expires'=>time()+HOUR_IN_SECONDS,'last_run'=>0,'source_bytes'=>$spec['bytes'],'upload_manifest'=>wp_json_encode(['spec'=>$spec])])) {
                throw new RuntimeException('Cannot reserve space for this upload.',503);
            }
            return ['handle'=>$handle,'next'=>0];
        });
    }

    private static function check_size($size): void {
        if (!is_int($size) || $size<=self::PART_BYTES || $size>min(wp_max_upload_size(),RPI_Browser_Source::MAX_BYTES)) {
            throw new RuntimeException('The file is outside the resumable upload size limits.');
        }
    }

    private static function verify(string $bytes,int $part,array $spec): void {
        $size=min(self::PART_BYTES,$spec['bytes']-$part*self::PART_BYTES);
        if (!isset($spec['parts'][$part]) || strlen($bytes)!==$size || !hash_equals($spec['parts'][$part],hash('sha256',$bytes))) {
            throw new RuntimeException('The file part differs from the selected file. Select it again.',409);
        }
    }

    public static function part($request): array {
        $id=self::id($request->get_param('handle'));
        $index=$request->get_param('part');
        if ((!is_int($index) && (!is_string($index) || !ctype_digit($index))) || (int)$index<0 || (int)$index>=RPI_Browser_Source::MAX_BYTES/self::PART_BYTES) throw new RuntimeException('Invalid file part.');
        $bytes=$request->get_body();
        if (!is_string($bytes) || strlen($bytes)>self::PART_BYTES) throw new RuntimeException('The file part exceeds its size limit.');
        $index=(int)$index;
        return RPI_Journal::locked(static function () use ($id,$index,$bytes) {
            global $wpdb;
            $row=self::manifest($id);
            self::verify($bytes,$index,$row['manifest']['spec']);
            $next=self::next($row['row_token']);
            if ($index>$next) throw new RuntimeException('A previous upload part is missing. Resume the transfer.',409);
            if ($index===$next) {
                if ($row['state']!=='upload') throw new RuntimeException('The source has already been sealed.',409);
                if (!$wpdb->insert(RPI_Work::table('rows'),['token'=>$row['row_token'],'ordinal'=>$index,'payload'=>base64_encode($bytes)])) throw new RuntimeException('Cannot save the file part.',503);
                ++$next;
            }
            if ($row['state']==='upload' && $wpdb->update(RPI_Work::table('jobs'),['expires'=>time()+HOUR_IN_SECONDS],['token'=>$id,'row_token'=>$row['row_token']])===false) throw new RuntimeException('Cannot renew the transfer.',503);
            return ['next'=>$next];
        });
    }

    /** Verify stored bytes as each part is consumed, including at review and approval. */
    private static function table(array $row): array {
        $spec=$row['manifest']['spec'];
        $parts=(static function () use ($row,$spec) {
            global $wpdb;
            $rows=RPI_Work::table('rows');
            foreach ($spec['parts'] as $index=>$_) {
                $payload=$wpdb->get_var($wpdb->prepare("SELECT payload FROM $rows WHERE token=%s AND ordinal=%d",$row['row_token'],$index));
                if ($wpdb->last_error) throw new RuntimeException('Cannot read the uploaded file.',503);
                if (!is_string($payload)) throw new RuntimeException('The upload is incomplete. Select the file and resume.',409);
                $bytes=base64_decode($payload,true);
                if ($bytes===false) throw new RuntimeException('The stored file part is unreadable.',409);
                self::verify($bytes,$index,$spec);
                yield $bytes;
            }
        })();
        return RPI_Browser_Source::table($parts,$spec['format'],$spec['delimiter']);
    }

    private static function inspect(array $row,string $id): array {
        $table=self::table($row);
        $digest=hash_init('sha256');
        hash_update($digest,serialize($table['headers']));
        $count=0;
        $sample=[];
        $truncated=false;
        foreach ($table['rows'] as $record) {
            if ($count<2) $sample[]=RPI_Browser_Source::sample($record,$truncated);
            hash_update($digest,serialize(array_values($record)));
            ++$count;
        }
        return ['headers'=>$table['headers'],'dataset'=>['storage'=>'bytes','id'=>$id,'count'=>$count,
            'sample'=>$sample,'sample_truncated'=>$truncated,'digest'=>hash_final($digest)]];
    }

    public static function finish($request): array {
        $data=$request->get_json_params();
        $id=self::id($data['handle']??null);
        $attempt=$data['attempt']??null;
        if (!is_string($attempt) || !preg_match('/^[a-f0-9]{32}$/D',$attempt)) throw new RuntimeException('Invalid upload session.');
        $row=self::manifest($id);
        $spec=$row['manifest']['spec'];
        self::check_size($spec['bytes']);
        $parsed=$row['manifest']['parsed']??null;
        if (!$parsed) {
            if (self::next($row['row_token'])!==count($spec['parts'])) throw new RuntimeException('The upload is incomplete. Select the file and resume.',409);
            try {
                $parsed=self::inspect($row,$id);
            } catch (RuntimeException $error) {
                // Permanently invalid input cannot be repaired by retrying the same part manifest.
                if ($error->getCode()===0 || $error->getCode()===409) {
                    RPI_Journal::locked(static function () use ($id,$row) {
                        $state=RPI_Work::state($id);
                        if (($state['state']??'')==='upload' && $state['row_token']===$row['row_token']) RPI_Work::remove($id);
                        return [];
                    });
                }
                throw $error;
            }
        }
        $lease=self::token('source-session',[$id,$attempt,$row['row_token']]);
        return RPI_Journal::locked(static function () use ($row,$parsed,$spec,$id,$lease) {
            global $wpdb;
            $current=self::manifest($id);
            if ($current['row_token']!==$row['row_token']) throw new RuntimeException('The transfer was replaced. Select the file again.',409);
            if ($current['state']==='upload') {
                $encoded=wp_json_encode(['spec'=>$spec,'parsed'=>$parsed]);
                if ($encoded===false || $wpdb->update(RPI_Work::table('jobs'),['state'=>'source','upload_manifest'=>$encoded,'expires'=>time()+HOUR_IN_SECONDS],
                    ['token'=>$id,'row_token'=>$row['row_token'],'state'=>'upload'])!==1) throw new RuntimeException('Cannot seal the verified upload.',503);
            }
            return RPI_REST::transfer_preview($lease,$parsed,$spec);
        });
    }

    public static function records(string $lease,array $headers,string $id): Generator {
        RPI_Work::require_lease($lease,$id);
        $row=self::manifest($id);
        if ($row['state']!=='source') throw new RuntimeException('The private upload is incomplete.',409);
        $table=self::table($row);
        if ($table['headers']!==$headers) throw new RuntimeException('The uploaded file headers changed.',409);
        foreach ($table['rows'] as $record) yield array_values($record);
    }
}
