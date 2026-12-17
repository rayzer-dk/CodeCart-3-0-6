<?php
define('DB_PREFIX','oc_');
class Model {public $db;}
require dirname(__DIR__).'/upload/system/library/codecart/src/SearchStats.php';
require dirname(__DIR__).'/upload/admin/model/catalog/search_query.php';
class SearchReportDb {public $sql; public function query($sql){$this->sql=$sql;return (object)['rows'=>[],'row'=>['total'=>0]];}}
$m=new ModelCatalogSearchQuery();$m->db=new SearchReportDb();
foreach (['query'=>'query_text','language'=>'language_id','searches'=>'searches','zero'=>'zero_results','found'=>'(SUM(searches)-SUM(zero_results))','corrected'=>'corrected','last'=>'last_day'] as $key=>$column) {
    $m->getQueries(30,false,25,25,2,$key,'ASC',4);
    if (!str_contains($m->db->sql,'ORDER BY '.$column.' ASC') || !str_contains($m->db->sql,'language_id = 4') || !str_contains($m->db->sql,'store_id = 2')) { throw new RuntimeException('Search sort or scope failed'); }
}
$m->getQueries(30,true,0,25,2,'bad SQL','bad SQL',4);
if (!str_contains($m->db->sql,'HAVING SUM(zero_results) > 0 ORDER BY zero_results DESC') || str_contains($m->db->sql,'bad SQL')) { throw new RuntimeException('Unsafe sort'); }
$m->getTotalQueries(30,true,2,4);
if (!str_contains($m->db->sql,'language_id = 4') || !str_contains($m->db->sql,'HAVING SUM(zero_results) > 0')) { throw new RuntimeException('Pagination scope'); }
$m->getQueries(30,false,0,25,2);
if (!str_contains($m->db->sql,'GROUP BY language_id, query_hash')) { throw new RuntimeException('Mixed report languages'); }
$m->getTotalQueries(30,false,2);
if (!str_contains($m->db->sql,'GROUP BY language_id, query_hash')) { throw new RuntimeException('Mixed pagination languages'); }
echo "PASS: search report sorting, language scope, safe SQL and filtered pagination\n";
