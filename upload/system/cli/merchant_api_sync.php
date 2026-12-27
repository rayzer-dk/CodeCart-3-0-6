<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once dirname(__DIR__).'/library/codecart/src/MerchantApiSync.php';
use CodeCart\Core\MerchantApiSync;

if (!(count($argv)===3 && in_array($argv[2],['preview','sync','status','tick'],true)) &&
    !(count($argv)===4 && $argv[2]==='acknowledge-absent')) {
    fwrite(STDERR,"Usage: php system/cli/merchant_api_sync.php /absolute/private/config.json preview|sync|status|tick|acknowledge-absent OFFER_ID\n");
    exit(2);
}
try {
    $file=realpath($argv[1]);
    $root=realpath(dirname(__DIR__,2));
    if ($file===false || $root===false || !is_file($file) || is_link($argv[1]) || !is_readable($file) ||
        str_starts_with($file,$root.DIRECTORY_SEPARATOR) || (fileperms($file)&0077)!==0 || filesize($file)>65536) {
        throw new RuntimeException('Use a private (0600) config JSON file outside the web root.');
    }
    $config=json_decode((string)file_get_contents($file),true);
    if (!is_array($config)) { throw new RuntimeException('Invalid config JSON.'); }
    if ($argv[2]==='tick') {
        require_once dirname(__DIR__).'/library/codecart/src/MerchantApiProfile.php';
        if (!isset($config['store_id'],$config['locale']) || !is_int($config['store_id']) || !is_string($config['locale'])) {
            throw new RuntimeException('Tick requires an admin-managed profile.');
        }
        $profile=new CodeCart\Core\MerchantApiProfile(dirname($file),$config['store_id'],$config['locale']);
        if ($profile->configPath()!==$file) { throw new RuntimeException('Invalid managed profile path.'); }
        $result=$profile->tick(null,null,false,true);
    } else {
        $sync=new MerchantApiSync($config,dirname($file));
        $result=match ($argv[2]) {
            'preview'=>$sync->preview(),
            'status'=>$sync->status(),
            'sync'=>$sync->run(time()),
            'acknowledge-absent'=>$sync->acknowledgeAbsent($argv[3])
        };
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(in_array($result['status'] ?? '',['retry','retry_wait'],true) || !empty($result['rejected_total']) || !empty($result['absent_from_new_snapshot']) ? 1 : 0);
} catch (RuntimeException $e) {
    // All application-generated exceptions are sanitized and contain no provider payloads.
    fwrite(STDERR,'Merchant API: '.$e->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR,"Merchant API: unexpected local failure.\n");
    exit(1);
}

