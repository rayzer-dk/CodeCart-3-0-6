<?php
namespace CodeCart\Core;

/** Serialize rotation and writes using a separate stable lock inode. */
final class ErrorLogRetention {
    public static function valid(string $path): bool {
        return dirname($path)===rtrim(DIR_LOGS,'/\\') && preg_match('/^[A-Za-z0-9._-]+\.log$/iD',basename($path)) && !is_link($path);
    }
    private static function locked(string $path,callable $callback): bool {
        if (!self::valid($path) || is_link($path.'.rotate.lock')) { return false; }
        $lock=@fopen($path.'.rotate.lock','c');
        if (!$lock) { return false; }
        try {
            if (!flock($lock,LOCK_EX)) { return false; }
            return (bool)$callback();
        } finally { fclose($lock); }
    }
    public static function append(string $path,string $line): bool {
        return self::locked($path,static function() use($path,$line) {
            clearstatcache(true,$path);
            $size=is_file($path)?(int)@filesize($path):0;
            if ($size>0 && $size+strlen($line)>StorageMaintenance::LOG_BYTES) {
                for ($i=StorageMaintenance::LOG_ARCHIVES;$i>=1;$i--) {
                    $source=$i===1?$path:$path.'.'.($i-1);
                    $dest=$path.'.'.$i;
                    if (is_link($source)||is_link($dest)) { return false; }
                }
                for ($i=StorageMaintenance::LOG_ARCHIVES;$i>=1;$i--) {
                    $source=$i===1?$path:$path.'.'.($i-1);
                    $dest=$path.'.'.$i;
                    if (is_file($source) && !@rename($source,$dest)) { return false; }
                }
            }
            // A single exceptional oversized entry must not exhaust disk or memory.
            if (strlen($line)>StorageMaintenance::LOG_BYTES) { $line=substr($line,0,StorageMaintenance::LOG_BYTES-32)." [entry truncated]\n"; }
            $fp=@fopen($path,'ab');
            if (!$fp) { return false; }
            try { return fwrite($fp,$line)===strlen($line); } finally { fclose($fp); }
        });
    }
    public static function clear(string $path): bool {
        return self::locked($path,static function() use($path) {
            $fp=@fopen($path,'wb');
            if (!$fp) { return false; }
            fclose($fp);
            return true;
        });
    }
}
