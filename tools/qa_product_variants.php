<?php
require_once dirname(__DIR__).'/upload/system/library/codecart/src/ProductVariants.php';
use CodeCart\Core\ProductVariants;
if (ProductVariants::parseIds('1, 2; 3',50)!==[1,2,3]) { throw new RuntimeException('Invalid ID parsing'); }
$rows=[['product_id'=>1,'attribute_id'=>7,'text'=>'100 mm','name'=>'Length'],['product_id'=>2,'attribute_id'=>7,'text'=>'200 mm','name'=>'Length']];
if (ProductVariants::labels([1,2],[7],$rows)!==[1=>'Length: 100 mm',2=>'Length: 200 mm']) { throw new RuntimeException('Invalid labels'); }
$rows[1]['text']='100 MM';
try { ProductVariants::labels([1,2],[7],$rows); throw new RuntimeException('Duplicate accepted'); } catch (InvalidArgumentException $e) {}
try { ProductVariants::parseIds('1,1',50); throw new RuntimeException('Duplicate IDs accepted'); } catch (InvalidArgumentException $e) {}
echo "PASS: variant identity and distinct combinations\n";

define('DB_PREFIX','oc_');
$previewDb=new class {
    public $sql=[];
    public function escape($v){return addslashes($v);}
    public function query($s){
        $this->sql[]=$s;
        $rows=str_contains($s,'SELECT DISTINCT p.product_id')?[['product_id'=>1,'model'=>'ABC-1','sku'=>'','name'=>'One'],['product_id'=>2,'model'=>'ABC-2','sku'=>'','name'=>'Two']]:[['product_id'=>1,'attribute_id'=>7,'name'=>'Length','text'=>'100 mm'],['product_id'=>2,'attribute_id'=>7,'name'=>'Length','text'=>'200 mm']];
        return (object)['rows'=>$rows];
    }
};
$registry=new class($previewDb) { private $db;public function __construct($db){$this->db=$db;}public function get($key){return $key==='db'?$this->db:null;} };
$preview=(new ProductVariants($registry))->suggest(1,'ABC','7',1);
if (count($preview)!==2 || $preview[1]['label']!=='Length: 200 mm' || count($previewDb->sql)!==2 || !str_contains($previewDb->sql[0],'m.product_id IS NULL')) {throw new RuntimeException('Candidate preview failed');}
echo "PASS conservative candidate preview, no writes\n";
