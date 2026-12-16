<?php
if (!defined('ABSPATH')) exit;

/** Provision fixed HTTPS feeds per site. Requests carry only a connection ID. */
final class RPI_Remote {
    private static function connections(): array {
        $feeds = apply_filters('rpi_https_sources',[]);
        if (!is_array($feeds)) return [];
        $available = [];
        foreach ($feeds as $id=>$feed) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id) || !is_array($feed) ||
                !is_string($feed['label']??null) || trim($feed['label'])==='' || !in_array($feed['format']??null,RPI_CSV::upload_formats(),true)) continue;
            $available[$id] = $feed;
        }
        return $available;
    }

    public static function listing(): array {
        $list = [];
        foreach (self::connections() as $id=>$feed) $list[] = ['id'=>$id,'label'=>sanitize_text_field($feed['label']),'format'=>$feed['format']];
        return $list;
    }

    public static function fetch(string $id,string $delimiter): array {
        $feed = self::connections()[$id] ?? null;
        if (!$feed) throw new RuntimeException('This source connection is unavailable.',404);
        $url = $feed['url'] ?? '';
        $parts = is_string($url) ? wp_parse_url($url) : false;
        if (!$parts || ($parts['scheme']??'')!=='https' || empty($parts['host']) || isset($parts['user']) ||
            isset($parts['pass']) || isset($parts['fragment']) || ($parts['port']??443)!==443) {
            throw new RuntimeException('Configure a fixed HTTPS endpoint for this connection.');
        }
        $headers = ['Accept-Encoding'=>'identity'];
        if (isset($feed['bearer'])) {
            if (!is_string($feed['bearer']) || !preg_match('/^[A-Za-z0-9._~+\/=-]+$/D',$feed['bearer'])) throw new RuntimeException('Invalid feed credentials.');
            $headers['Authorization'] = 'Bearer '.$feed['bearer'];
        }
        $expected = $feed['sha256'] ?? null;
        if ($expected!==null && (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected))) throw new RuntimeException('Invalid configured SHA-256 digest.');
        $limit = RPI_Browser_Source::byte_limit($feed['format']);
        $temp = tmpfile();
        if (!$temp) throw new RuntimeException('Private temporary storage is unavailable.',503);
        try {
            $path = stream_get_meta_data($temp)['uri'];
            $response = wp_safe_remote_get($url,[
                'headers'=>$headers,'redirection'=>0,'timeout'=>20,'sslverify'=>true,'cookies'=>[],'decompress'=>false,
                'stream'=>true,'filename'=>$path,'limit_response_size'=>$limit+1,
            ]);
            if (is_wp_error($response)) throw new RuntimeException('WordPress could not retrieve the configured feed.',503);
            if (wp_remote_retrieve_response_code($response)!==200 || wp_remote_retrieve_header($response,'content-range')) {
                throw new RuntimeException('The feed must return a complete successful response.');
            }
            $encoding = wp_remote_retrieve_header($response,'content-encoding');
            if ($encoding!=='' && (!is_string($encoding) || strtolower($encoding)!=='identity')) throw new RuntimeException('The feed must serve uncompressed HTTP content.');
            clearstatcache(true,$path);
            $bytes = filesize($path);
            $length = wp_remote_retrieve_header($response,'content-length');
            if (!$bytes || $bytes>$limit || ($length!=='' && ((!is_string($length) && !is_int($length)) || !ctype_digit((string)$length) || (int)$length!==$bytes))) throw new RuntimeException('The feed is empty, incomplete or exceeds the site size limit.');
            $hash = hash_file('sha256',$path);
            if (!$hash || ($expected!==null && !hash_equals($expected,$hash))) throw new RuntimeException('The feed differs from the configured digest.');
            $name = $id.'.'.$feed['format'];
            $sheet = $feed['worksheet'] ?? '';
            $header = $feed['header_row'] ?? 1;
            if (!is_string($sheet) || !is_int($header)) throw new RuntimeException('Invalid worksheet configuration.');
            $source = RPI_Browser_Source::from_file($path,$name,$delimiter,$sheet,$header);
            if (isset($source['worksheets'])) throw new RuntimeException('Configure the worksheet name for this feed.');
            return ['name'=>$name,'source'=>$source,'digest'=>$hash];
        } finally { fclose($temp); }
    }
}
