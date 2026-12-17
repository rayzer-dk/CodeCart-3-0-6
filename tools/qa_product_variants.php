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
