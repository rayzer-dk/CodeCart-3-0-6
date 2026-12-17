<?php
require __DIR__.'/../upload/system/library/codecart/src/InternalLinking.php';
use CodeCart\Core\InternalLinking;
class DedupRegistry {
    public $items=array();
    public function get($k){return $this->items[$k]??null;}
    public function set($k,$v){$this->items[$k]=$v;}
}
class DedupConfig {
    public $items=array('codecart_relation_status'=>1,'codecart_relation_storefront_status'=>1);
    public function get($k){return $this->items[$k]??null;}
}
class DedupUrl {
    public function link($r,$q){return 'https://example.test/'.$r.'?'.$q;}
}
function verify($ok,$msg){if(!$ok){throw new RuntimeException($msg);}echo "PASS: ".$msg.PHP_EOL;}
$r=new DedupRegistry();
$r->set('config',new DedupConfig());
$r->set('url',new DedupUrl());
$r->set('request',(object)array('get'=>array('product_id'=>1,'article_id'=>4)));
InternalLinking::rememberCards($r,array(array('href'=>'https://example.test/product/product?product_id=2')));
$rows=array_map(static function($id){return array('product_id'=>$id);},array(1,2,3,3,5,6));
verify(array_column(InternalLinking::selectAutomaticCards($r,$rows,2,'product'),'product_id')===array(3,5),'Self, earlier cards and intra-block duplicates skipped; next candidates fill limit');
verify(InternalLinking::candidateLimit($r,3)===5,'Bounded extra candidates');
$articles=array(array('article_id'=>4),array('article_id'=>4,'_source'=>'news'),array('article_id'=>5));
verify(count(InternalLinking::selectAutomaticCards($r,$articles,3,'article'))===2,'Native and UniShop article identity is separate');
$r->get('config')->items['codecart_relation_dedup_status']=0;
verify(InternalLinking::selectAutomaticCards($r,$rows,2,'product')===array_slice($rows,0,2),'Dedup disabled preserves original order');
$r->get('config')->items['codecart_relation_storefront_status']=0;
verify(InternalLinking::candidateLimit($r,3)===3,'Disabled storefront does not overfetch');
