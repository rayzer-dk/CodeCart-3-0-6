<?php
// MariaDB integration fixture for native mixed-blog recommendations.
require __DIR__.'/../upload/system/library/codecart/src/RelationLayer.php';
define('DB_PREFIX','qa_');
final class FixtureDb {
    public $pdo;
    public function __construct() {
        $this->pdo=new PDO(getenv('RELATION_TEST_DSN'),getenv('RELATION_TEST_USER')?:'root',getenv('RELATION_TEST_PASSWORD')?:'',array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC));
    }
    public function escape($s){return substr($this->pdo->quote($s),1,-1);}
    public function query($s){$rows=$this->pdo->query($s)->fetchAll();return (object)array('rows'=>$rows,'row'=>$rows[0]??array(),'num_rows'=>count($rows));}
    public function exec($s){$this->pdo->exec($s);}
}
final class FixtureConfig {
    public $values=array('codecart_relation_status'=>1,'codecart_relation_storefront_status'=>1,'config_language_id'=>1,'config_store_id'=>0,'config_noindex_status'=>1);
    public function get($key){return $this->values[$key]??null;}
}
final class FixtureRegistry {
    private $items;
    public function __construct($db,$config,$cache=null){$this->items=array('db'=>$db,'config'=>$config,'cache'=>$cache);}
    public function get($key){return $this->items[$key]??null;}
}
function check($ok,$msg){if(!$ok){throw new RuntimeException($msg);} echo "PASS: ".$msg.PHP_EOL;}
$db=new FixtureDb();$cfg=new FixtureConfig();
foreach(array('product','category','article','uni_news_story','blog_category','uni_news_category') as $base){
    $id=$base==='uni_news_story'?'news_id':($base==='uni_news_category'?'category_id':$base.'_id');
    $db->exec("CREATE TABLE qa_$base ($id INT PRIMARY KEY,status INT NOT NULL DEFAULT 1,image VARCHAR(255) DEFAULT '',date_added DATETIME NOT NULL DEFAULT '2026-01-01 00:00:00',viewed INT DEFAULT 0,quantity INT DEFAULT 10".($base==='uni_news_story'?'':",date_available DATE DEFAULT '2020-01-01',noindex INT DEFAULT 1").") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE qa_".$base."_description ($id INT,language_id INT,name VARCHAR(255),meta_description VARCHAR(255) DEFAULT '',PRIMARY KEY($id,language_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE qa_".$base."_to_store ($id INT,store_id INT,PRIMARY KEY($id,store_id)) ENGINE=InnoDB");
}
foreach(array('article_related_product'=>'article_id,product_id','product_related_article'=>'article_id,product_id','uni_news_product_related'=>'news_id,product_id','article_related'=>'article_id,related_id','article_related_wb'=>'article_id,category_id','product_to_category'=>'product_id,category_id','article_to_blog_category'=>'article_id,blog_category_id','uni_news_story_to_category'=>'news_id,category_id') as $t=>$fields){
    list($a,$b)=explode(',',$fields);$db->exec("CREATE TABLE qa_$t ($a INT,$b INT,PRIMARY KEY($a,$b)) ENGINE=InnoDB");
}
function addEntity($db,$base,$id,$title,$store=0,$language=1,$status=1,$date='2026-01-01'){
    $key=$base==='uni_news_story'?'news_id':($base==='uni_news_category'?'category_id':$base.'_id');
    $db->exec("INSERT INTO qa_$base ($key,status,date_added) VALUES ($id,$status,'$date')");
    $st=$db->pdo->prepare("INSERT INTO qa_".$base."_description ($key,language_id,name) VALUES (?,?,?)");$st->execute(array($id,$language,$title));
    $db->exec("INSERT INTO qa_".$base."_to_store VALUES ($id,$store)");
}
addEntity($db,'product',10,'Електропастух ELEON');
addEntity($db,'category',20,'Електропастухи');
addEntity($db,'blog_category',30,'Електропастухи');
addEntity($db,'uni_news_category',40,'Електропастухи');
addEntity($db,'article',1,'Монтаж огорожі');
addEntity($db,'uni_news_story',1,'Інструкція генератора');
addEntity($db,'article',2,'Електропастух ELEON монтаж');
addEntity($db,'uni_news_story',2,'Електропастух ELEON монтаж');
addEntity($db,'article',3,'Електропастух ELEON інший магазин',5);
addEntity($db,'uni_news_story',3,'Електропастух ELEON інша мова',0,2);
addEntity($db,'article',4,'Електропастух ELEON вимкнений',0,1,0);
addEntity($db,'article',5,'Електропастух ELEON noindex');
addEntity($db,'uni_news_story',5,'Доильные аппараты');
addEntity($db,'article',6,'Електропастух ELEON майбутній');
$db->exec("UPDATE qa_article SET noindex=0 WHERE article_id=5");
$db->exec("UPDATE qa_article SET date_available='2099-01-01' WHERE article_id=6");
$db->exec("INSERT INTO qa_article_related_product VALUES(1,10)");
$db->exec("INSERT INTO qa_uni_news_product_related VALUES(1,10)");
$db->exec("INSERT INTO qa_product_to_category VALUES(10,20)");
$db->exec("INSERT INTO qa_article_to_blog_category VALUES(1,30)");
$db->exec("INSERT INTO qa_uni_news_story_to_category VALUES(1,40)");
$r=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg));
$keys=static function($rows){return array_map(static function($x){return $x['_source'].':'.$x['article_id'];},$rows);};
check($r->recommendedArticleProductIds('article',1,8)===array(10),'Native article shows manually linked product');
check($r->recommendedArticleProductIds('news',1,8)===array(10),'UniShop2 article shows manually linked product');
check($r->manualNewsProductIds(1)===array(10),'Original UniShop2 product IDs for duplicate suppression');
check($r->recommendedArticleProductIds('blog_category',30,8)===array(10),'Native archive inherits visible manual product relations');
check($r->recommendedArticleProductIds('news_category',40,8)===array(10),'UniShop2 archive inherits visible manual product relations');
check(in_array('news:1',$keys($r->recommendedArticleCards('blog_category',30,10)),true),'Native archive can recommend related news');
check(in_array('article:1',$keys($r->recommendedArticleCards('news_category',40,10)),true),'News archive can recommend native article');
check(count(array_filter($r->recommendedArticleCards('blog_category',30,10),static function($x){return $x['_source']==='article';}))===0,'Archive does not duplicate its own article list');
$cfg->values['codecart_relation_source_news']=0;
check(count(array_filter($r->recommendedArticleCards('product',10,10),static function($x){return $x['_source']==='news';}))===0,'News source can be disabled');
$cfg->values['codecart_relation_source_news']=1;
$cfg->values['codecart_relation_source_native']=0;
check(count(array_filter($r->recommendedArticleCards('product',10,10),static function($x){return $x['_source']==='article';}))===0,'Native source can be disabled');
$cfg->values['codecart_relation_source_native']=1;
check(count($r->previewMixedRecommendations('news',1,6,8)['products'])===1,'Mixed preview includes product cards');
$rows=$r->recommendedArticleCards('product',10,10);$k=$keys($rows);
check(count($rows)===3,'Manual links plus one deduplicated textual match');
check(in_array('article:1',$k,true)&&in_array('news:1',$k,true),'Equal IDs from two blogs remain distinct');
check($rows[0]['_score']===100&&$rows[1]['_score']===100,'Manual links rank first');
check(!in_array('article:3',$k,true)&&!in_array('news:3',$k,true),'Store and language restrictions');
check(!in_array('article:4',$k,true)&&!in_array('article:5',$k,true)&&!in_array('article:6',$k,true),'Disabled, noindex and future items excluded');
check(!in_array('news:5',$k,true),'Unrelated article omitted');
check(count($r->recommendedArticleCards('category',20,10))===3,'Category manual relations and distinctive term');
check($keys($r->recommendedArticleCards('news',1,10))===array('article:1'),'Reverse link through shared product, no self link');
check($keys($r->recommendedArticleCards('article',1,10))===array('news:1'),'Native article links back to UniShop2');
check(count($r->recommendedArticleCards('product',10,1))===1,'Limit enforced');
check($r->recommendedArticleCardsForRoute(array('route'=>'product/search','path'=>'20'),6)===null,'Unknown route preserves existing module behavior');
check(count($r->recommendedArticleCards('latest',0,30))===4,'Latest combines both sources and respects visibility');
addEntity($db,'uni_news_story',7,'Електропастух ELEON захист',0,1,1,'2026-02-01');
check(in_array('news:7',$keys($r->recommendedArticleCards('product',10,10)),true),'New article appears without manual regeneration');
$cfg->values['codecart_relation_storefront_status']=0;
check($r->recommendedArticleCardsForRoute(array('route'=>'product/product','product_id'=>10),6)===null,'Disabled storefront preserves legacy logic');
$cfg->values['codecart_relation_storefront_status']=1;
$db->exec("DROP TABLE qa_uni_news_story_to_store");
$r2=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg));
check(count($r2->recommendedArticleCards('product',10,10))===2,'Missing UniShop2 schema does not break native blog');
check($r2->recommendedArticleCards('product',10,0)===array(),'Zero article limit respected');
$cfg->values['codecart_relation_storefront_status']=0;
check(count($r2->recommendedArticleCards('product',10,10,true))===2,'Read-only preview works while storefront is disabled');
require __DIR__.'/../upload/system/library/codecart/src/InternalLinking.php';
final class LinkRegistry {
    private $items=array();
    public function get($key){return $this->items[$key]??null;}
    public function set($key,$value){$this->items[$key]=$value;}
}
$linkRegistry=new LinkRegistry();
\CodeCart\Core\InternalLinking::rememberCards($linkRegistry,array(array('href'=>'https://example.test/a?x=1&amp;y=2')));
$links=\CodeCart\Core\InternalLinking::excludeRendered($linkRegistry,array(array('href'=>'https://example.test/a?x=1&y=2#section'),array('href'=>'https://example.test/b'),array('href'=>'https://example.test/en/a?x=1&y=2')),array(array('href'=>'https://example.test/b')));
check(count($links)===1&&$links[0]['href']==='https://example.test/en/a?x=1&y=2','Rendered links deduplicate without merging language URLs');
final class FixtureCache {
    public $entries=array();
    public $hits=0;
    public function get($key){if(isset($this->entries[$key])){$this->hits++;return $this->entries[$key];}return null;}
    public function set($key,$value){$this->entries[$key]=$value;}
}
$cfg->values['codecart_relation_storefront_status']=1;
$cache=new FixtureCache();
$cachedRegistry=new FixtureRegistry($db,$cfg,$cache);
$cachedLayer=new \CodeCart\Core\RelationLayer($cachedRegistry);
$before=$cachedLayer->recommendedArticleCards('product',10,10);
check(count($before)===2,'Cached selection initial result');
$cachedLayer->recommendedArticleCards('product',10,10);
check($cache->hits>0,'Second call uses cache');
$db->exec("UPDATE qa_article SET status=0 WHERE article_id=1");
check(count($cachedLayer->recommendedArticleCards('product',10,10))===1,'Disabled article is removed even on cache hit');
$db->exec("UPDATE qa_article SET status=1 WHERE article_id=1");
\CodeCart\Core\RelationLayer::invalidateMixedCache($cachedRegistry);
check(count($cachedLayer->recommendedArticleCards('product',10,10))===2,'Native edit invalidation refreshes selection');
echo "Mixed-blog MariaDB tests passed\n";
