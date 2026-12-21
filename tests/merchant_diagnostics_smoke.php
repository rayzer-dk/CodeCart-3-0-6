<?php
class Model { public $db; }
define('DB_PREFIX','oc_');
define('DIR_SYSTEM',__DIR__.'/../upload/system/');
function utf8_strlen($value) { return mb_strlen($value,'UTF-8'); }
require_once __DIR__.'/../upload/admin/model/extension/feed/google_base.php';
$model=new ModelExtensionFeedGoogleBase();
$model->db=new class {
    public function query($sql) {
        $base=['product_id'=>1,'name'=>'Pump','description'=>'Pump','image'=>'pump.jpg','manufacturer_id'=>1,'upc'=>'','ean'=>'4006381333932','jan'=>'','isbn'=>'','mpn'=>''];
        return (object)['rows'=>[$base,array_replace($base,['product_id'=>2,'ean'=>'4006381333931']),array_replace($base,['product_id'=>3,'ean'=>'','mpn'=>'ABC'])]];
    }
};
$result=$model->diagnose(0,1);
if (($result['invalid_gtin']??null)!==1 || $result['missing_identifier']!==1) {throw new RuntimeException('Invalid code must be diagnosed and not counted as a valid identifier');}
echo "PASS Merchant diagnostics\n";
