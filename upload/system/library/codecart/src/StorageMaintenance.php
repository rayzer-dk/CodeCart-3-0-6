<?php
namespace CodeCart\Core;

/** Explicit allowlist of disposable technical data. No customer/order/financial records. */
final class StorageMaintenance {
    public const LOG_BYTES=10485760;
    public const LOG_ARCHIVES=3;
    public const CRON_SUCCESS_DAYS=14;
    public const CRON_ERROR_DAYS=90;
    public const MAIL_DAYS=30;
    public const ACTIVITY_DAYS=90;
    public const SEARCH_DAYS=90;
    public const NOTIFICATION_DAYS=62;
    public const FAILED_QUEUE_DAYS=30;
    public const SECURITY_DAYS=90;
    public const BACKUP_KEEP=7;
    private const BATCH=500;
    private $registry;
    private $db;
    public function __construct($registry) { $this->registry=$registry; $this->db=$registry->get('db'); }

    public function rules(): array {
        $days=(int)$this->registry->get('config')->get('codecart_security_audit_retention_days');
        $days=$days>0?max(7,min(730,$days)):self::SECURITY_DAYS;
        return array(
            'customer_activity'=>"date_added < DATE_SUB(NOW(), INTERVAL ".self::ACTIVITY_DAYS." DAY)",
            'customer_search'=>"date_added < DATE_SUB(NOW(), INTERVAL ".self::SEARCH_DAYS." DAY)",
            'codecart_search_query'=>"day < DATE_SUB(CURDATE(), INTERVAL ".self::SEARCH_DAYS." DAY)",
            'codecart_mail_audit'=>"date_added < DATE_SUB(NOW(), INTERVAL ".self::MAIL_DAYS." DAY)",
            'codecart_security_audit'=>"date_added < DATE_SUB(NOW(), INTERVAL ".$days." DAY)",
            'codecart_notification'=>"status IN ('resolved','archived') AND date_modified < DATE_SUB(NOW(), INTERVAL ".self::NOTIFICATION_DAYS." DAY)",
            'codecart_queue'=>"status = 'done' AND date_modified < DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            'customer_online'=>"date_added < DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            'session'=>"expire < UTC_TIMESTAMP()",
            'codecart_user_authorize'=>"date_expire < NOW()",
            'codecart_customer_authorize'=>"date_expire < NOW()",
            'codecart_admin_login_attempt'=>"date_added < DATE_SUB(NOW(), INTERVAL 7 DAY)",
            'codecart_idempotency'=>"date_expire < NOW()"
        );
    }
    private function exists(string $table): bool {
        $q=$this->db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$this->db->escape(DB_PREFIX.$table)."' LIMIT 1");
        return (bool)$q->num_rows;
    }
    private function deleteBatch(string $table,string $where): int {
        if (!$this->exists($table)) { return 0; }
        $deleted=0;
        for ($batch=0;$batch<4;$batch++) {
            $this->db->query("DELETE FROM ".chr(96).DB_PREFIX.$table.chr(96)." WHERE ".$where." LIMIT ".self::BATCH);
            $count=(int)$this->db->countAffected();
            $deleted+=$count;
            if ($count<self::BATCH) { break; }
        }
        return $deleted;
    }
    private function failedQueue(): int {
        if (!$this->exists('codecart_queue')) { return 0; }
        $where="status='failed' AND date_modified < DATE_SUB(NOW(), INTERVAL ".self::FAILED_QUEUE_DAYS." DAY)";
        $notices=$this->exists('codecart_notification');
        // A retry and cleanup cannot both claim the same failed row.
        $this->db->beginTransaction();
        try {
            $q=$this->db->query("SELECT queue_id FROM ".DB_PREFIX."codecart_queue WHERE ".$where." ORDER BY queue_id LIMIT ".self::BATCH." FOR UPDATE");
            $ids=array_map(static function($row){return (int)$row['queue_id'];},$q->rows);
            if (!$ids) { $this->db->commit(); return 0; }
            $this->db->query("DELETE FROM ".DB_PREFIX."codecart_queue WHERE ".$where." AND queue_id IN (".implode(',',$ids).")");
            $deleted=(int)$this->db->countAffected();
            if ($notices && $deleted===count($ids)) {
                $codes=array_map(static function($id){return "'queue.".$id."'";},$ids);
                // Archive expired failure notices; do not pretend that the job succeeded.
                $this->db->query("UPDATE ".DB_PREFIX."codecart_notification SET status='archived',date_modified=NOW() WHERE code IN (".implode(',',$codes).") AND status IN ('unread','read','dismissed')");
            }
            $this->db->commit();
            return $deleted;
        } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
    }
    public static function expiredCache(string $directory,int $limit=500,float $seconds=2.0): int {
        if (!is_dir($directory)) { return 0; }
        $count=0;
        $deadline=microtime(true)+$seconds;
        foreach (new \FilesystemIterator($directory,\FilesystemIterator::SKIP_DOTS) as $file) {
            if (microtime(true)>$deadline || $count >= $limit) { break; }
            if (!$file->isFile() || $file->isLink()) { continue; }
            $name=$file->getFilename();
            if (strpos($name, 'cc-webp-') === 0) {
                if (WebpBatch::expired($file->getPathname())) { $count++; }
                continue;
            }
            // Only native cache entries with an explicit expired timestamp. Do not touch images,
            // module caches, lock files, active entries, or generated styles.
            if (strpos($name,'cache.tmp.')===0 || !preg_match('/^cache\.[A-Za-z0-9_.-]+\.(\d{9,12})$/D',$name,$m) || (int)$m[1] >= time()) { continue; }
            if (@unlink($file->getPathname())) { $count++; }
        }
        return $count;
    }
    public function preview(): array {
        $names=array_keys($this->rules());
        $names[]='codecart_scheduler_history';
        $quoted=array_map(function($name){return "'".$this->db->escape(DB_PREFIX.$name)."'";},$names);
        $q=$this->db->query("SELECT TABLE_NAME AS name,TABLE_ROWS AS rows_estimate,DATA_LENGTH+INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (".implode(',',$quoted).") ORDER BY TABLE_NAME");
        return $q->rows;
    }
    private function reportFailure(string $scope,\Throwable $e): void {
        $log=$this->registry->get('log');
        if ($log) { $log->write('Storage maintenance '.$scope.': '.get_class($e).' ('.$e->getCode().')'); }
    }
    public function run(): array {
        $result=array('success'=>true,'deleted'=>0,'counts'=>array(),'errors'=>0);
        $lock=@fopen(rtrim(DIR_LOGS,'/\\').'/codecart-maintenance.lock','c');
        if (!$lock) { return array_replace($result,array('success'=>false,'errors'=>1,'message'=>'Maintenance lock unavailable')); }
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) { return array_replace($result,array('message'=>'Maintenance already running')); }
            $tasks=$this->rules();
            foreach ($tasks as $table=>$where) {
                try { $result['counts'][$table]=$this->deleteBatch($table,$where); }
                catch (\Throwable $e) { $result['errors']++; $this->reportFailure($table,$e); }
            }
            try { $result['counts']['failed_queue']=$this->failedQueue(); } catch (\Throwable $e) { $result['errors']++; $this->reportFailure('failed_queue',$e); }
            try { $result['counts']['scheduler_history']=(new Scheduler($this->registry))->pruneHistory(); } catch (\Throwable $e) { $result['errors']++; $this->reportFailure('scheduler_history',$e); }
            try { $result['counts']['expired_cache']=self::expiredCache(DIR_CACHE); } catch (\Throwable $e) { $result['errors']++; $this->reportFailure('expired_cache',$e); }
            $result['deleted']=array_sum($result['counts']);
            $result['success']=$result['errors']===0;
            $result['message']='Maintenance: removed '.$result['deleted'].', errors '.$result['errors'];
            return $result;
        } finally { fclose($lock); }
    }
}
