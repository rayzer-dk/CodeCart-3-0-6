<?php
namespace CodeCart\Core;

/** Opt-in, bounded request profiling without URL, SQL text or arguments. */
final class RequestProfiler {
    private const MAX_BYTES=2097152;
    private static bool $active=false;
    private static int $session=0;
    private static int $started=0;
    private static int $sequence=0;
    private static array $stack=array();
    private static array $stats=array();
    private static int $sqlCount=0;
    private static int $slowSql=0;
    private static float $sqlMs=0.0;

    private static function path(string $name): string { return rtrim(DIR_LOGS,'/\\').'/codecart-profiler.'.$name; }
    public static function expiration(): int {
        $path=self::path('enabled');
        if (!is_file($path)) { return 0; }
        $until=(int)trim((string)@file_get_contents($path,false,null,0,32));
        return $until>time() && $until<=time()+900 ? $until : 0;
    }
    public static function configure(string $action): bool {
        $marker=self::path('enabled');
        if ($action==='stop') { return !is_file($marker) || @unlink($marker); }
        if (!in_array($action,array('start','clear'),true)) { return false; }
        if (self::expiration()) { return false; }
        $fp=@fopen(self::path('jsonl'),'c+b');
        if (!$fp) { return false; }
        try {
            if (!flock($fp,LOCK_EX|LOCK_NB) || self::expiration() || !@chmod(self::path('jsonl'),0600) || !ftruncate($fp,0)) { return false; }
            if ($action==='clear') { return true; }
            $tmp=@tempnam(dirname($marker),'.cc-profiler-');
            if ($tmp===false) { return false; }
            try {
                $value=(string)(time()+900);
                return @chmod($tmp,0600) && @file_put_contents($tmp,$value,LOCK_EX)===strlen($value) && @rename($tmp,$marker);
            } finally { if (is_file($tmp)) { @unlink($tmp); } }
        } finally { fclose($fp); }
    }
    public static function begin(): void {
        if (self::$active || self::$session || !defined('DIR_LOGS')) { return; }
        $until=self::expiration();
        if (!$until || mt_rand(1,10)!==1) { return; }
        self::$session=$until;
        self::$started=hrtime(true);
        self::$active=true;
        register_shutdown_function(array(self::class,'finishRequest'));
    }
    public static function enter(string $kind,string $name): int {
        if (!self::$active || count(self::$stack)>=64) { return 0; }
        $name=substr(preg_replace('~[^a-zA-Z0-9_/:.-]~','',$name),0,160);
        if ($kind==='sql') {
            $parent=end(self::$stack);
            $name.=' @ '.($parent?$parent['label']:'bootstrap');
        }
        $token=++self::$sequence;
        self::$stack[]=array('token'=>$token,'label'=>$kind.':'.$name,'kind'=>$kind,'start'=>hrtime(true),'children'=>0.0);
        return $token;
    }
    public static function sql(string $sql): int {
        if (!self::$active) { return 0; }
        $verb=strtoupper((string)strtok(ltrim($sql)," \t\r\n("));
        if (!in_array($verb,array('SELECT','INSERT','UPDATE','DELETE','REPLACE','SHOW','SET','ALTER','CREATE','DROP','WITH','EXPLAIN'),true)) { $verb='OTHER'; }
        return self::enter('sql',$verb);
    }
    public static function leave(int $token): void {
        if (!$token || !self::$active || !self::$stack) { return; }
        $index=count(self::$stack)-1;
        if (self::$stack[$index]['token']!==$token) { return; }
        $frame=array_pop(self::$stack);
        $elapsed=(hrtime(true)-$frame['start'])/1000000;
        if (self::$stack) { self::$stack[count(self::$stack)-1]['children']+=$elapsed; }
        if ($frame['kind']==='sql') {
            self::$sqlCount++;
            self::$sqlMs+=$elapsed;
            if ($elapsed>=50) { self::$slowSql++; }
        }
        $label=$frame['label'];
        if (!isset(self::$stats[$label]) && count(self::$stats)>=150) { $label='other'; }
        if (!isset(self::$stats[$label])) { self::$stats[$label]=array('name'=>$label,'calls'=>0,'total'=>0.0,'self'=>0.0,'max'=>0.0); }
        $row=&self::$stats[$label];
        $row['calls']++;
        $row['total']+=$elapsed;
        $row['self']+=max(0,$elapsed-$frame['children']);
        $row['max']=max($row['max'],$elapsed);
    }
    public static function finishRequest(): void {
        if (!self::$active) { return; }
        $elapsed=(hrtime(true)-self::$started)/1000000;
        while (self::$stack) { self::leave(self::$stack[count(self::$stack)-1]['token']); }
        self::$active=false;
        if (self::expiration()!==self::$session) { return; }
        $rows=array_values(self::$stats);
        usort($rows,static function($a,$b){return $b['self']<=>$a['self'];});
        $rows=array_slice($rows,0,20);
        foreach ($rows as &$row) { foreach (array('total','self','max') as $key) { $row[$key]=round($row[$key],2); } }
        unset($row);
        $data=array('at'=>time(),'area'=>RuntimeDiagnostics::context(),'ms'=>round($elapsed,2),'peak_mb'=>round(memory_get_peak_usage(true)/1048576,2),
            'sql_count'=>self::$sqlCount,'sql_ms'=>round(self::$sqlMs,2),'slow_sql'=>self::$slowSql,'operations'=>$rows);
        $line=json_encode($data,JSON_UNESCAPED_SLASHES);
        if (!is_string($line)) { return; }
        $fp=@fopen(self::path('jsonl'),'c+b');
        if (!$fp) { return; }
        try {
            if (!flock($fp,LOCK_EX|LOCK_NB) || self::expiration()!==self::$session) { return; }
            fseek($fp,0,SEEK_END);
            if (ftell($fp)+strlen($line)+1<=self::MAX_BYTES) { fwrite($fp,$line."\n"); }
        } finally { fclose($fp); }
    }
    public static function recent(): array {
        $fp=@fopen(self::path('jsonl'),'rb');
        if (!$fp) { return array(); }
        $rows=array();
        try {
            if (!flock($fp,LOCK_SH|LOCK_NB) || (int)fstat($fp)['size']>self::MAX_BYTES) { return array(); }
            while (($line=fgets($fp,32768))!==false) {
                $row=json_decode($line,true);
                if (is_array($row) && isset($row['operations'],$row['ms'],$row['at'])) {
                    $rows[]=$row;
                    if (count($rows)>20) { array_shift($rows); }
                }
            }
        } finally { fclose($fp); }
        return array_reverse($rows);
    }
}
