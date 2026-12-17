<?php
// MariaDB integration fixture for native mixed-blog recommendations.
require __DIR__.'/../upload/system/library/codecart/src/RelationLayer.php';
define('DB_PREFIX','qa_');
final class FixtureDb {
    public $pdo;
    public $queries=0;
    public function __construct() {
        $this->pdo=new PDO(getenv('RELATION_TEST_DSN'),getenv('RELATION_TEST_USER')?:'root',getenv('RELATION_TEST_PASSWORD')?:'',array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC));
    }
    public function escape($s){return substr($this->pdo->quote($s),1,-1);}
    public function query($s){$this->queries++;$rows=$this->pdo->query($s)->fetchAll();return (object)array('rows'=>$rows,'row'=>$rows[0]??array(),'num_rows'=>count($rows));}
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
    $db->exec("CREATE TABLE qa_".$base."_description ($id INT,language_id INT,name VARCHAR(255),meta_description VARCHAR(255) DEFAULT '',tag TEXT,meta_keyword VARCHAR(255) DEFAULT '',description TEXT,PRIMARY KEY($id,language_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE qa_".$base."_to_store ($id INT,store_id INT,PRIMARY KEY($id,store_id)) ENGINE=InnoDB");
}
foreach(array('article_related_product'=>'article_id,product_id','product_related_article'=>'article_id,product_id','uni_news_product_related'=>'news_id,product_id','article_related'=>'article_id,related_id','article_related_wb'=>'article_id,category_id','product_to_category'=>'product_id,category_id','article_to_blog_category'=>'article_id,blog_category_id','uni_news_story_to_category'=>'news_id,category_id') as $t=>$fields){
    list($a,$b)=explode(',',$fields);$db->exec("CREATE TABLE qa_$t ($a INT,$b INT,PRIMARY KEY($a,$b)) ENGINE=InnoDB");
}
$db->exec("ALTER TABLE qa_product ADD model VARCHAR(64) DEFAULT '', ADD sku VARCHAR(64) DEFAULT '', ADD mpn VARCHAR(64) DEFAULT ''");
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
$mixedPreview=$r->previewMixedRecommendations('news',1,6,8);
check(count($mixedPreview['products'])===1&&$mixedPreview['products'][0]['score']===100&&$mixedPreview['products'][0]['manual'],'Mixed preview includes product cards and manual score');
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
    public $lifetimes=array();
    public function setFor($key,$value,int $seconds){$this->lifetimes[$key]=$seconds;$this->set($key,$value);}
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
check(in_array(86400,$cache->lifetimes,true)&&$cache->lifetimes['relation_mixed_revision']===604800,'Daily recommendation TTL is passed to the actual cache backend');
$cachedEntries=count($cache->entries);
\CodeCart\Core\RelationLayer::invalidateMixedCache($cachedRegistry);
$cachedLayer->recommendedArticleCards('product',10,10);
check(count($cache->entries)===$cachedEntries,'Revision changes reuse the same result cache key');
$db->exec("UPDATE qa_article SET status=0 WHERE article_id=1");
check(count($cachedLayer->recommendedArticleCards('product',10,10))===1,'Disabled article is removed even on cache hit');
$db->exec("UPDATE qa_article SET status=1 WHERE article_id=1");
\CodeCart\Core\RelationLayer::invalidateMixedCache($cachedRegistry);
check(count($cachedLayer->recommendedArticleCards('product',10,10))===2,'Native edit invalidation refreshes selection');
$db->exec("ALTER TABLE qa_product ADD manufacturer_id INT DEFAULT 0");
$db->exec("CREATE TABLE qa_category_path (category_id INT,path_id INT,PRIMARY KEY(category_id,path_id))");
$db->exec("INSERT INTO qa_category_path VALUES(20,20),(21,20)");
$db->exec("CREATE TABLE qa_order (order_id INT PRIMARY KEY,store_id INT,order_status_id INT,date_added DATETIME DEFAULT CURRENT_TIMESTAMP)");
$db->exec("CREATE TABLE qa_order_product (order_id INT,product_id INT,quantity INT)");
$db->exec("CREATE TABLE qa_codecart_relation (relation_id INT AUTO_INCREMENT PRIMARY KEY,source_type VARCHAR(32),source_id INT,target_type VARCHAR(32),target_id INT,relation_type VARCHAR(32),origin VARCHAR(16),score INT,reason VARCHAR(255),status INT,date_added DATETIME,date_modified DATETIME,UNIQUE KEY rel(source_type,source_id,target_type,target_id,relation_type,origin))");
addEntity($db,'product',11,'Compatible part');
addEntity($db,'product',12,'Unrelated bestseller');
addEntity($db,'product',13,'Subcategory bestseller');
addEntity($db,'product',14,'Out of stock');
$db->exec("UPDATE qa_product SET quantity=0 WHERE product_id=14");
$db->exec("UPDATE qa_product SET manufacturer_id=5 WHERE product_id IN (10,11)");
$db->exec("INSERT INTO qa_product_to_category VALUES(11,20),(12,99),(13,21),(14,20)");
$db->exec("INSERT INTO qa_order (order_id,store_id,order_status_id) VALUES(1,0,2),(2,0,7),(3,5,2)");
$db->exec("INSERT INTO qa_order_product VALUES(1,10,5),(1,11,8),(1,12,100),(1,13,9),(1,14,1000),(2,10,999),(3,10,999)");
$cfg->values['config_complete_status']=array(2);
$cfg->values['codecart_relation_in_stock_only']=1;
$rank=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg));
check($rank->contextualBestsellerIds(array('route'=>'common/home'),8)===null,'Homepage preserves original bestseller collection');
check($rank->contextualBestsellerIds(array('route'=>'product/category','path'=>'20'),8)===array(13,11,10),'Category bestseller includes descendants, excludes other stores, cancelled and out-of-stock orders/products');
check($rank->contextualBestsellerIds(array('route'=>'product/product','product_id'=>10),8)===array(11),'Product bestseller excludes current product and unrelated categories');
check($rank->contextualBestsellerIds(array('route'=>'product/manufacturer/info','manufacturer_id'=>5),8)===array(11,10),'Manufacturer bestseller restricted to manufacturer');
check($rank->contextualBestsellerIds(array('route'=>'product/category','path'=>'12345'),8)===array(),'No global fallback for empty category');
$db->exec("INSERT INTO qa_order VALUES(4,0,2,DATE_SUB(NOW(),INTERVAL 100 DAY))");
$db->exec("INSERT INTO qa_order_product VALUES(4,10,1000)");
$cfg->values['codecart_relation_sales_days']=30;
check($rank->contextualBestsellerIds(array('route'=>'product/category','path'=>'20'),8)===array(13,11,10),'Sales period excludes old orders');
check($rank->contextualBestsellerIds(array('route'=>'common/home'),8,true)===array(12,13,11,10),'Global bestsellers exclude cancelled and other-store orders');
unset($cfg->values['codecart_relation_sales_days']);
$db->exec("DELETE FROM qa_order_product WHERE order_id=4");
$db->exec("DELETE FROM qa_order WHERE order_id=4");
$cfg->values['codecart_relation_context_collections']=1;
$db->exec("UPDATE qa_product SET viewed=30 WHERE product_id=11");
check($rank->contextualCollectionIds('popular',array('route'=>'product/product','product_id'=>10),8)===array(11),'Popular collection stays in the current category and excludes self');
check($rank->contextualCollectionIds('latest',array('route'=>'common/home'),8)===null,'Homepage keeps global latest');
$db->exec("CREATE TABLE qa_product_special (product_id INT,customer_group_id INT,date_start DATE,date_end DATE)");
$db->exec("INSERT INTO qa_product_special VALUES(11,0,'2020-01-01','2099-01-01'),(12,0,'2020-01-01','2099-01-01')");
$db->exec("ALTER TABLE qa_product ADD sort_order INT DEFAULT 0");
check($rank->contextualCollectionIds('special',array('route'=>'product/category','path'=>'20'),8)===array(11),'Contextual specials exclude unrelated offers');
$db->exec("UPDATE qa_product_special SET date_end='2020-01-02' WHERE product_id=11");
check($rank->contextualCollectionIds('special',array('route'=>'product/category','path'=>'20'),8)===array(),'Expired special disappears immediately without cached price');
unset($cfg->values['codecart_relation_context_collections']);
$dailyCache=new FixtureCache();
$dailyRegistry=new FixtureRegistry($db,$cfg,$dailyCache);
$daily=new \CodeCart\Core\RelationLayer($dailyRegistry);
$scope=array('route'=>'product/category','path'=>'20');
check($daily->contextualBestsellerIds($scope,8)===array(13,11,10),'Daily bestseller cold result');
$db->exec("UPDATE qa_order_product SET quantity=200 WHERE order_id=1 AND product_id=10");
check($daily->contextualBestsellerIds($scope,8)===array(13,11,10),'New sales do not trigger immediate full reranking');
$db->exec("UPDATE qa_product SET quantity=0 WHERE product_id=13");
check($daily->contextualBestsellerIds($scope,8)===array(10,11),'Stock loss forces refresh only for affected cached recommendation');
$db->exec("UPDATE qa_product SET quantity=10 WHERE product_id=13");
$db->exec("UPDATE qa_order_product SET quantity=5 WHERE order_id=1 AND product_id=10");
$db->exec("INSERT INTO qa_codecart_relation (source_type,source_id,target_type,target_id,relation_type,origin,score,reason,status,date_added,date_modified) VALUES('product',10,'product',14,'related','rule',90,'fixture',1,NOW(),NOW()),('product',10,'product',11,'related','rule',80,'fixture',1,NOW(),NOW())");
check($rank->getAutoProductIds(10,8)===array(11),'Persisted automatic analogs filter current stock at read time');
$db->exec("UPDATE qa_product SET quantity=10 WHERE product_id=14");
check($rank->getAutoProductIds(10,8)===array(14,11),'Restocked persisted analog is visible without regeneration');
$db->exec("UPDATE qa_product SET quantity=0 WHERE product_id=14");
check($rank->setConfirmedAccessory(10,11,true),'Confirmed accessory can be saved');
check(!$rank->setConfirmedAccessory(10,999,true)&&!$rank->setConfirmedAccessory(10,10,true),'Invalid and self accessory rejected');
check($rank->compatibleAccessoryIds(10)===array(11)&&$rank->compatibleAccessoryIds(11)===array(),'Compatibility is directional');
$db->exec("UPDATE qa_product SET quantity=0 WHERE product_id=11");
check($rank->compatibleAccessoryIds(10)===array(),'Unavailable confirmed accessory hidden');
$db->exec("UPDATE qa_product SET quantity=10 WHERE product_id=11");
check($rank->setConfirmedAccessory(10,11,false)&&$rank->compatibleAccessoryIds(10)===array(),'Confirmed accessory can be removed');
// Product-level recommendations must preserve older category/manufacturer
// editorial links, even when the titles have no lexical overlap.
$db->exec("CREATE TABLE qa_article_related_mn (article_id INT,manufacturer_id INT,PRIMARY KEY(article_id,manufacturer_id))");
addEntity($db,'article',80,'Manual category handbook');
addEntity($db,'article',81,'Manual manufacturer guide');
$db->exec("INSERT INTO qa_article_related_wb VALUES(80,20)");
$db->exec("INSERT INTO qa_article_related_mn VALUES(81,5)");
$inherit=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg));
$inherited=$keys($inherit->recommendedArticleCards('product',10,10));
check(in_array('article:80',$inherited,true)&&in_array('article:81',$inherited,true),'Product inherits native editorial category and manufacturer article links');
$cfg->values['codecart_relation_article_limit']=1;
check(count($inherit->recommendedArticleCardsForRoute(array('route'=>'product/product','product_id'=>10),10))===1,'Module cannot exceed global recommendation article limit');
$cfg->values['codecart_relation_article_limit']=0;
check($inherit->recommendedArticleCardsForRoute(array('route'=>'product/product','product_id'=>10),10)===array(),'Zero global article limit hides thematic article module');
unset($cfg->values['codecart_relation_article_limit']);
$db->exec("DELETE FROM qa_article_related_wb WHERE article_id=80");
$db->exec("DELETE FROM qa_article_related_mn WHERE article_id=81");
$db->exec("DELETE FROM qa_article WHERE article_id IN (80,81)");
$db->exec("DELETE FROM qa_article_description WHERE article_id IN (80,81)");
$db->exec("DELETE FROM qa_article_to_store WHERE article_id IN (80,81)");
// Analogues must work before batch generation and stay inside store/language.
// Model and catalog identifier columns are available from the initial schema.
$db->exec("CREATE TABLE qa_product_attribute (product_id INT,attribute_id INT,language_id INT,text VARCHAR(255),PRIMARY KEY(product_id,attribute_id,language_id))");
$db->exec("CREATE TABLE qa_product_related (product_id INT,related_id INT,PRIMARY KEY(product_id,related_id))");
addEntity($db,'product',15,'Електропастух ELEON other store',5);
addEntity($db,'product',16,'Електропастух ELEON noindex');
$db->exec("UPDATE qa_product SET noindex=0 WHERE product_id=16");
$db->exec("INSERT INTO qa_product_to_category VALUES(15,20),(16,20)");
$db->exec("UPDATE qa_product_description SET name='Електропастух ELEON model B' WHERE product_id=11");
addEntity($db,'product',17,'Unrelated part same category and brand');
$db->exec("UPDATE qa_product SET manufacturer_id=5 WHERE product_id=17");
$db->exec("INSERT INTO qa_product_to_category VALUES(17,20)");
$analog=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg,new FixtureCache()));
check(in_array(11,$analog->recommendedAnalogIds(10,8),true),'Analogs work without queued generation');
check(!in_array(17,$analog->recommendedAnalogIds(10,8),true),'Same category and brand alone do not imply an analog');
$cfg->values['codecart_relation_relevance_mode']='strict';
check(!in_array(11,$analog->recommendedAnalogIds(10,8),true),'Strict mode requires stronger evidence than balanced');
unset($cfg->values['codecart_relation_relevance_mode']);
check(!in_array(15,$analog->recommendedAnalogIds(10,8),true)&&!in_array(16,$analog->recommendedAnalogIds(10,8),true),'Analog candidates exclude other stores and noindex');
$analog->setConfirmedAccessory(10,11,true);
check(!in_array(11,$analog->recommendedAnalogIds(10,8),true),'Confirmed accessory is excluded from automatic analogs');
$analog->setConfirmedAccessory(10,11,false);
// Separate synthetic scale scenario. MariaDB sequence tables avoid thousands
// of individual INSERT statements. Timings are diagnostic, not SLA claims.
$db->exec("CREATE TABLE qa_uni_news_story_to_store (news_id INT,store_id INT,PRIMARY KEY(news_id,store_id)) ENGINE=InnoDB");
$db->exec("INSERT INTO qa_uni_news_story_to_store SELECT news_id,0 FROM qa_uni_news_story WHERE news_id<>3");
$db->exec("INSERT INTO qa_product (product_id,status,manufacturer_id) SELECT 1000+seq,1,7 FROM seq_1_to_500000");
$db->exec("INSERT INTO qa_product_description (product_id,language_id,name) SELECT 1000+seq,1,CASE WHEN MOD(seq,1000)=0 THEN CONCAT('Електропастух ELEON ',seq) ELSE CONCAT('Unrelated industrial item ',seq) END FROM seq_1_to_500000");
$db->exec("INSERT INTO qa_product_to_store SELECT 1000+seq,0 FROM seq_1_to_500000");
foreach(array('article'=>'article_id','uni_news_story'=>'news_id') as $table=>$key){
    $db->exec("INSERT INTO qa_$table ($key,status) SELECT 1000+seq,1 FROM seq_1_to_2000");
    $db->exec("INSERT INTO qa_".$table."_description ($key,language_id,name) SELECT 1000+seq,1,CASE WHEN MOD(seq,100)=0 THEN CONCAT('Електропастух ELEON ',seq,' ".$table."') ELSE CONCAT('Unrelated editorial item ',seq) END FROM seq_1_to_2000");
    $db->exec("INSERT INTO qa_".$table."_to_store SELECT 1000+seq,0 FROM seq_1_to_2000");
}
$scaleCache=new FixtureCache();
$scaleRegistry=new FixtureRegistry($db,$cfg,$scaleCache);
$scale=new \CodeCart\Core\RelationLayer($scaleRegistry);
$beforeQueries=$db->queries;$start=hrtime(true);
$largeArticles=$scale->recommendedArticleCards('product',10,6);
$largeProducts=$scale->recommendedArticleProductIds('article',2,8);
$coldMs=(hrtime(true)-$start)/1000000;$coldQueries=$db->queries-$beforeQueries;
check(count($largeArticles)===6&&count($largeProducts)===8,'500k products and 4k posts produce bounded nonempty recommendations');
check($coldQueries<=40,'Cold recommendation SQL count stays bounded independently of catalog size');
$beforeQueries=$db->queries;$start=hrtime(true);
$warm=new \CodeCart\Core\RelationLayer($scaleRegistry);
$warmArticles=$warm->recommendedArticleCards('product',10,6);
$warmProducts=$warm->recommendedArticleProductIds('article',2,8);
$warmMs=(hrtime(true)-$start)/1000000;$warmQueries=$db->queries-$beforeQueries;
check($keys($warmArticles)===$keys($largeArticles)&&$warmProducts===$largeProducts,'Warm-cache large catalog results match cold selection');
check($warmQueries<=30&&$scaleCache->hits>=2,'Warm-cache SQL count remains bounded');
printf("BENCHMARK synthetic products=500000 posts=4000 cold_ms=%.2f cold_queries=%d warm_ms=%.2f warm_queries=%d\n",$coldMs,$coldQueries,$warmMs,$warmQueries);
$beforeHits=$scaleCache->hits;
$scale->previewMixedRecommendations('article',2,0,8,false);
check($scaleCache->hits>$beforeHits,'Storefront contextual product links reuse cached selection');
// Optional existing search index: only completed generation, exact scope and visibility.
$db->exec("CREATE TABLE qa_codecart_search_index_state (store_id INT,language_id INT,generation INT,ready INT,PRIMARY KEY(store_id,language_id))");
$db->exec("CREATE TABLE qa_codecart_search_term (store_id INT,language_id INT,generation INT,product_id INT,term VARCHAR(64),KEY lookup_term(store_id,language_id,generation,term,product_id))");
$db->exec("INSERT INTO qa_codecart_search_index_state VALUES(0,1,1,1)");
$db->exec("INSERT INTO qa_codecart_search_term VALUES(0,1,1,10,'електропастух'),(0,1,1,10,'eleon'),(0,1,1,11,'електропастух'),(0,1,1,11,'eleon'),(5,1,1,15,'eleon')");
$indexed=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg));
$ids=$indexed->recommendedArticleProductIds('article',2,8,true);
check(in_array(10,$ids,true)&&in_array(11,$ids,true)&&!in_array(15,$ids,true),'Completed native term index supplies scoped product candidates');
$db->exec("UPDATE qa_codecart_search_index_state SET ready=0");
check(count($indexed->recommendedArticleProductIds('article',2,8,true))===8,'Incomplete index falls back to original catalog selection');
require_once __DIR__.'/../upload/system/library/codecart/src/SmartSearch.php';
$cfg->values['codecart_search_synonyms_1']="помпа,насос,pump";
addEntity($db,'article',90,'Вакуумна помпа');
addEntity($db,'article',91,'Вакуумна система насос');
check(in_array('article:91',$keys($indexed->recommendedArticleCards('article',90,8,true)),true),'Configured synonyms work in article matching');
addEntity($db,'article',92,'Помпа насос');
addEntity($db,'article',93,'Pump');
check(!in_array('article:93',$keys($indexed->recommendedArticleCards('article',92,8,true)),true),'Equivalent synonyms do not create two independent relevance signals');
unset($cfg->values['codecart_search_synonyms_1']);
addEntity($db,'product',18,'Different title with same verified catalog number');
$db->exec("UPDATE qa_product SET sku='FTH-062' WHERE product_id=10");
$db->exec("UPDATE qa_product SET mpn='FTH062' WHERE product_id=18");
$db->exec("INSERT INTO qa_product_to_category VALUES(18,20)");
$codeLayer=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg));
check(in_array(18,$codeLayer->recommendedAnalogIds(10,8,true),true),'Exact normalized catalog code plus shared category supports analog recommendation');
$preview=$codeLayer->previewMixedRecommendations('product',10,0,8,true);
$byId=array_column($preview['products'],null,'id');
check(isset($byId[18]['score'])&&strpos($byId[18]['reason'],'catalog_code')!==false,'Analogue preview reports score and reason');
$cfg->values['codecart_relation_weight_category']=0;
$cfg->values['codecart_relation_weight_code']=0;
check(!in_array(18,$codeLayer->recommendedAnalogIds(10,8,true),true),'Custom weights affect automatic score without changing eligibility');
unset($cfg->values['codecart_relation_weight_category'],$cfg->values['codecart_relation_weight_code']);
addEntity($db,'article',94,'Вакуумний насос ELEON');
addEntity($db,'article',95,'Вакуумний монтаж');
$db->exec("UPDATE qa_article_description SET tag='насос, ELEON',description='Вакуумний насос ELEON забезпечує роботу.' WHERE article_id=95");
check(in_array('article:95',$keys($codeLayer->recommendedArticleCards('article',94,8,true)),true),'Editorial metadata and content corroborate title match');
$domainCache=new FixtureCache();$domainRegistry=new FixtureRegistry($db,$cfg,$domainCache);
$domainLayer=new \CodeCart\Core\RelationLayer($domainRegistry);
$domainLayer->contextualBestsellerIds(array('route'=>'product/category','path'=>'20'),8);
$domainLayer->recommendedArticleCards('product',10,6);
$globalRev=$domainCache->entries['relation_mixed_revision'];
$editorialRev=$domainCache->entries['relation_editorial_revision'];
\CodeCart\Core\RelationLayer::invalidateMixedCache($domainRegistry,'editorial');
check($globalRev===$domainCache->entries['relation_mixed_revision']&&$editorialRev!==$domainCache->entries['relation_editorial_revision'],'Editorial changes do not invalidate sales and analog caches');
// Index is installed once by the package, not by recommendations.
$db->exec("ALTER TABLE qa_article_description ADD FULLTEXT KEY cc_relation_topic (name,tag,meta_keyword,meta_description,description)");
$cfg->values['codecart_relation_relevance_mode']='extended';
addEntity($db,'article',96,'Гідравлічний насос трактор');
addEntity($db,'article',97,'Інструкція з ремонту');
$db->exec("UPDATE qa_article_description SET description='Гідравлічний насос трактор. Гідравлічний насос трактор.' WHERE article_id=97");
addEntity($db,'article',98,'Гідравлічний насос трактор чужий',5);
$ft=new \CodeCart\Core\RelationLayer(new FixtureRegistry($db,$cfg));
$ftKeys=$keys($ft->recommendedArticleCards('article',96,8,true));
check(in_array('article:97',$ftKeys,true)&&!in_array('article:98',$ftKeys,true),'Native FULLTEXT finds body-supported article and enforces store scope');
unset($cfg->values['codecart_relation_relevance_mode']);
$entityCache=new FixtureCache();$entityRegistry=new FixtureRegistry($db,$cfg,$entityCache);
$entityLayer=new \CodeCart\Core\RelationLayer($entityRegistry);
$beforeCards=$entityLayer->recommendedArticleCards('article',94,8);
check(in_array('article:95',$keys($beforeCards),true),'Entity revision fixture selects article 95');
$beforeRev=$entityCache->entries['relation_mixed_revision'];
$db->exec("UPDATE qa_article_description SET tag='',description='' WHERE article_id=95");
\CodeCart\Core\RelationLayer::invalidateEntityCache($entityRegistry,'article',95);
check(!in_array('article:95',$keys($entityLayer->recommendedArticleCards('article',94,8)),true),'Changing a selected article invalidates dependent recommendations without a global revision');
check($entityCache->entries['relation_mixed_revision']===$beforeRev,'Entity invalidation preserves unrelated cache revision');
$entityLayer->recommendedAnalogIds(10,8);
$entityLayer->setConfirmedAccessory(10,18,true);
check(!in_array(18,$entityLayer->recommendedAnalogIds(10,8),true),'Accessory change invalidates source analogue cache');
$entityLayer->setConfirmedAccessory(10,18,false);
require_once __DIR__.'/../upload/system/library/codecart/src/SeoPolicy.php';
$cfg->values['config_theme']='codecart';
$cfg->values['theme_codecart_product_limit']=2;
$cfg->values['configblog_article_limit']=1;
$seo=new \CodeCart\Core\SeoPolicy(new FixtureRegistry($db,$cfg));
addEntity($db,'category',9900,'SEO QA category');
$db->exec("INSERT INTO qa_category_description (category_id,language_id,name) VALUES(9900,2,'SEO QA category translated')");
$db->exec("INSERT INTO qa_category_path VALUES(9900,9900)");
foreach (array(900001,900002,900003) as $p) {
    addEntity($db,'product',$p,'SEO QA product '.$p);
    $db->exec("INSERT INTO qa_product_to_category VALUES($p,9900)");
}
$db->exec("INSERT INTO qa_product_description (product_id,language_id,name) VALUES(900001,2,'Translated product')");
check($seo->availableAlternateLanguages('product/category',array('path'=>'9900','page'=>1),array(1,2))===array(1,2),'Existing translated category first page is valid in both languages');
check($seo->availableAlternateLanguages('product/category',array('path'=>'9900','page'=>2),array(1,2))===array(1),'Non-existent translated product page is excluded');
check($seo->availableAlternateLanguages('product/product',array('product_id'=>900002),array(1,2))===array(1),'Missing product translation is excluded');
check($seo->availableAlternateLanguages('product/product',array('product_id'=>900001),array(1,2))===array(1,2),'Existing product translations are retained');
addEntity($db,'blog_category',9901,'SEO QA blog');
$db->exec("INSERT INTO qa_blog_category_description (blog_category_id,language_id,name) VALUES(9901,2,'Translated blog')");
foreach (array(9901,9902) as $post) {
    addEntity($db,'article',$post,'SEO QA article '.$post);
    $db->exec("INSERT INTO qa_article_to_blog_category VALUES($post,9901)");
}
$db->exec("INSERT INTO qa_article_description (article_id,language_id,name) VALUES(9901,2,'Translated article')");
check($seo->availableAlternateLanguages('blog/category',array('blog_category_id'=>9901,'page'=>2),array(1,2))===array(1),'Non-existent translated blog page is excluded');
check($seo->availableAlternateLanguages('blog/article',array('article_id'=>9902),array(1,2))===array(1),'Missing article translation is excluded');
echo "Mixed-blog MariaDB tests passed\n";
