<?php
namespace CodeCart\Core;

/** Explicit read-only diagnostics. Never change server settings or collect SQL text. */
final class DatabasePerformanceSnapshot {
    private $db;
    private const VARIABLES=array('version','version_comment','slow_query_log','long_query_time','log_queries_not_using_indexes','min_examined_row_limit','log_slow_min_examined_row_limit','log_slow_rate_limit','log_output','innodb_buffer_pool_size','innodb_page_size','max_connections','performance_schema','thread_cache_size','table_open_cache','tmp_table_size','max_heap_table_size');
    private const STATUS=array('Uptime','Questions','Queries','Threads_connected','Threads_running','Slow_queries','Innodb_buffer_pool_read_requests','Innodb_buffer_pool_reads','Innodb_buffer_pool_pages_data','Innodb_buffer_pool_pages_total','Innodb_buffer_pool_pages_free','Innodb_row_lock_waits','Innodb_row_lock_time','Created_tmp_tables','Created_tmp_disk_tables','Select_full_join','Select_scan','Handler_read_rnd_next');
    public function __construct($registry) { $this->db=$registry->get('db'); }
    private function selected(string $kind,array $names): array {
        $quoted=array_map(static function($name){return "'".$name."'";},$names);
        $rows=$this->db->query("SHOW GLOBAL ".$kind." WHERE Variable_name IN (".implode(',',$quoted).")")->rows;
        $out=array();
        foreach ($rows as $row) {
            $name=(string)$row['Variable_name'];
            if (in_array($name,$names,true)) { $out[$name]=(string)$row['Value']; }
        }
        ksort($out);
        return $out;
    }
    public function capture(): array {
        $prefix=$this->db->escape(DB_PREFIX);
        $vars=$this->selected('VARIABLES',self::VARIABLES);
        $status=$this->selected('STATUS',self::STATUS);
        $q=$this->db->query("SELECT ENGINE,COUNT(*) AS tables_count,COALESCE(SUM(DATA_LENGTH),0) AS data_bytes,COALESCE(SUM(INDEX_LENGTH),0) AS index_bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND LEFT(TABLE_NAME,".(int)strlen(DB_PREFIX).")='".$prefix."' GROUP BY ENGINE");
        $engines=array();
        foreach($q->rows as $row) {
            $engines[]=array('engine'=>(string)$row['ENGINE'],'tables'=>(int)$row['tables_count'],'data_bytes'=>(string)$row['data_bytes'],'index_bytes'=>(string)$row['index_bytes']);
        }
        return array('captured_utc'=>gmdate('c'),'scope'=>'Global counters are server-wide, not store-specific; table sizes are estimates. Compare two snapshots over the same workload.','variables'=>$vars,'global_status'=>$status,'store_tables_by_engine'=>$engines);
    }
}
