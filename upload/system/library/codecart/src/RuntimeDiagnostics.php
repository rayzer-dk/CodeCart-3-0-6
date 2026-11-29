<?php
namespace CodeCart\Core;

/** Actual runtime snapshots, never execute a shell command from the web. */
final class RuntimeDiagnostics {
    private const PROFILES = array('web_admin','web_catalog','cli');
    private const LIMITS = array('memory_limit','upload_max_filesize','post_max_size','max_input_vars','max_execution_time','error_reporting');
    public static function context(): string {
        return PHP_SAPI === 'cli' ? 'cli' : (defined('DIR_CATALOG') ? 'web_admin' : 'web_catalog');
    }
    private static function path(string $profile): string {
        return rtrim(DIR_LOGS, '/\\') . '/codecart-runtime-' . $profile . '.json';
    }
    public static function capture($config = null): array {
        $ini = array();
        foreach (self::LIMITS as $name) { $ini[$name] = (string)ini_get($name); }
        foreach (array('display_errors','display_startup_errors','log_errors') as $name) {
            $value = strtolower(trim((string)ini_get($name)));
            $ini[$name] = !in_array($value, array('', '0','off','false','no','none'), true);
        }
        $ini['opcache'] = extension_loaded('Zend OPcache') && (bool)ini_get('opcache.enable') && (PHP_SAPI !== 'cli' || (bool)ini_get('opcache.enable_cli'));
        $extensions = array();
        foreach (array('mysqli','pdo_mysql','gd','curl','mbstring','intl','dom','xmlwriter','xmlreader','zip','simplexml','openssl','fileinfo') as $name) {
            $extensions[$name] = extension_loaded($name);
        }
        return array('profile'=>self::context(),'at'=>time(),'php'=>PHP_VERSION,'sapi'=>PHP_SAPI,'ini'=>$ini,'extensions'=>$extensions,
            'store_display'=>$config ? (bool)($config->get('config_error_display') ?? $config->get('error_display')) : null,
            'store_log'=>$config ? (bool)($config->get('config_error_log') ?? $config->get('error_log')) : null);
    }
    public static function save(array $snapshot): bool {
        if (!defined('DIR_LOGS') || !in_array($snapshot['profile'] ?? '', self::PROFILES, true)) { return false; }
        $path = self::path($snapshot['profile']);
        $json = json_encode($snapshot, JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) { return false; }
        $tmp = @tempnam(dirname($path), '.cc-runtime-');
        if ($tmp === false) { return false; }
        try {
            return @chmod($tmp, 0600) && @file_put_contents($tmp, $json, LOCK_EX) === strlen($json) && @rename($tmp, $path);
        } finally { if (is_file($tmp)) { @unlink($tmp); } }
    }
    public static function read(string $profile): ?array {
        if (!defined('DIR_LOGS') || !in_array($profile, self::PROFILES, true)) { return null; }
        $path = self::path($profile);
        if (!is_file($path) || !is_readable($path)) { return null; }
        $data = json_decode((string)@file_get_contents($path, false, null, 0, 16384), true);
        if (!is_array($data) || ($data['profile'] ?? '') !== $profile || !is_int($data['at'] ?? null)
            || $data['at'] > time()+60 || !is_string($data['php'] ?? null) || !is_string($data['sapi'] ?? null)
            || !is_array($data['ini'] ?? null) || !is_array($data['extensions'] ?? null)) { return null; }
        if (($profile === 'cli') !== ($data['sapi'] === 'cli')) { return null; }
        foreach (array('display_errors','display_startup_errors','log_errors','opcache') as $key) {
            if (!is_bool($data['ini'][$key] ?? null)) { return null; }
        }
        return $data;
    }
    public static function observe($config = null, bool $force = false): array {
        $current = self::capture($config);
        $previous = self::read($current['profile']);
        if ($force || !$previous || $previous['at'] < time()-600 || $previous['ini'] !== $current['ini'] || $previous['php'] !== $current['php'] || $previous['extensions'] !== $current['extensions'] || ($previous['store_display'] ?? null) !== $current['store_display'] || ($previous['store_log'] ?? null) !== $current['store_log']) {
            self::save($current);
        }
        return $current;
    }
    public static function observePeriodically($config): void {
        $path=self::path(self::context());
        $mtime=@filemtime($path);
        if ($mtime === false || $mtime < time()-600) { self::observe($config); }
    }
    public static function rows($config): array {
        $current = self::observe($config);
        $rows = array();
        foreach (self::PROFILES as $profile) {
            $label = array('web_admin'=>'WEB/FPM (admin)','web_catalog'=>'WEB/FPM (catalog)','cli'=>'CLI')[$profile];
            $data = $profile === $current['profile'] ? $current : self::read($profile);
            $fresh = $data && $data['at'] >= time()-172800;
            $add = static function(string $id, string $name, $value, string $state, string $message) use (&$rows, $profile, $label): void {
                $rows[] = array('id'=>'php_profile.'.$profile.'.'.$id,'component'=>$label.' / '.$name,'value'=>(string)$value,'state'=>$state,'message'=>$message);
            };
            if (!$fresh) {
                $add('snapshot','PHP',$data ? 'stale' : 'not recorded','info','Run an actual request in this environment. CLI: php cli.php runtime:check');
                continue;
            }
            $source = $profile === $current['profile'] ? 'Current request' : 'Snapshot: '.gmdate('Y-m-d H:i:s', $data['at']).' UTC';
            $supported = version_compare($data['php'],'8.2.0','>=') && version_compare($data['php'],'8.6.0','<');
            $add('version','PHP',$data['php'].' / '.$data['sapi'],$supported?'ok':'error',$source);
            foreach (array('display_errors','display_startup_errors','log_errors','opcache') as $key) {
                $on = $data['ini'][$key];
                // CLI display_errors writes to the terminal, not a public web response.
                // CLI OPcache is optional; never treat disabled CLI OPcache as a production failure.
                $state = $profile === 'cli' && $key !== 'log_errors' ? 'info' : (($key === 'log_errors' || $key === 'opcache') === $on ? 'ok' : 'warning');
                $message = $key === 'log_errors' ? 'PHP engine error logging should be enabled.' : ($key === 'opcache' ? 'Recommended for WEB/FPM; optional for CLI.' : ($profile === 'cli' ? 'CLI output is not a public web response.' : 'Disable PHP error output on production web requests.'));
                $add($key,$key,$on?'On':'Off',$state,$message);
            }
            foreach (self::LIMITS as $key) { $add($key,$key,$data['ini'][$key] ?? 'unknown','info',$source); }
            $missing = array_keys(array_filter($data['extensions'], static function($v) { return $v === false; }));
            $add('extensions','Extensions',$missing ? implode(', ', $missing) : 'loaded',$missing?'info':'ok','Missing extensions are listed; individual requirements are checked in the current runtime.');
            foreach (array('store_display'=>'OpenCart config_error_display','store_log'=>'OpenCart config_error_log') as $key=>$name) {
                if (is_bool($data[$key] ?? null)) {
                    $on = $data[$key];
                    $add($key,$name,$on?'On':'Off',($key === 'store_log') === $on?'ok':'warning','Application error handling is separate from PHP ini settings.');
                }
            }
        }
        return $rows;
    }
}
