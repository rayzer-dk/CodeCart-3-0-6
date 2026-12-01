<?php
namespace CodeCart\Core;

/** On-demand fixed SELECT EXPLAINs. No ANALYZE, arbitrary SQL, DDL or catalog data logging. */
final class CatalogQueryDiagnostics {
    private $db;
    private $config;
    public function __construct($registry) { $this->db=$registry->get('db'); $this->config=$registry->get('config'); }
    public function inspect(int $productId,int $categoryId): array {
        if (!preg_match('/^[A-Za-z0-9_]*$/D',DB_PREFIX)) { throw new \RuntimeException('Unsafe table prefix'); }
        $p=DB_PREFIX;
        $productId=max(1,$productId);
        $categoryId=max(1,$categoryId);
        $group=max(0,(int)$this->config->get('config_customer_group_id'));
        $lang=max(1,(int)$this->config->get('config_language_id'));
        $store=max(0,(int)$this->config->get('config_store_id'));
        $active="date_start < NOW() AND (date_end < '1000-01-01' OR date_end > NOW())";
        $queries=array(
            'category'=>"SELECT p.product_id FROM ".$p."product_to_category c JOIN ".$p."product p ON p.product_id=c.product_id JOIN ".$p."product_to_store s ON s.product_id=p.product_id JOIN ".$p."product_description d ON d.product_id=p.product_id WHERE c.category_id=".$categoryId." AND p.status=1 AND p.date_available<=NOW() AND s.store_id=".$store." AND d.language_id=".$lang." ORDER BY p.sort_order,LCASE(d.name) LIMIT 50",
            'special'=>"SELECT price FROM ".$p."product_special WHERE product_id=".$productId." AND customer_group_id=".$group." AND ".$active." ORDER BY priority,price LIMIT 1",
            'discount'=>"SELECT price FROM ".$p."product_discount WHERE product_id=".$productId." AND customer_group_id=".$group." AND quantity=1 AND ".$active." ORDER BY priority,price LIMIT 1",
            'rating'=>"SELECT AVG(rating),COUNT(*) FROM ".$p."review WHERE product_id=".$productId." AND status=1",
            'reward'=>"SELECT points FROM ".$p."product_reward WHERE product_id=".$productId." AND customer_group_id=".$group,
            'availability'=>"SELECT product_id FROM ".$p."product WHERE status=1 AND date_available<=NOW() LIMIT 50"
        );
        $out=array();
        foreach ($queries as $name=>$sql) {
            try {
                $rows=$this->db->query("EXPLAIN ".$sql)->rows;
                $safe=array();
                foreach ($rows as $row) {
                    $safe[]=array_intersect_key($row,array_flip(array('id','select_type','table','type','possible_keys','key','key_len','ref','rows','filtered','Extra')));
                }
                $out[]=array('name'=>$name,'rows'=>$safe,'error'=>'');
            } catch (\Throwable $e) { $out[]=array('name'=>$name,'rows'=>array(),'error'=>'EXPLAIN unavailable ('.(int)$e->getCode().')'); }
        }
        return $out;
    }
}
