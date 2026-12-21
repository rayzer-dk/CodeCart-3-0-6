<?php
class Controller {}
require_once __DIR__ . '/../upload/system/library/codecart/src/MerchantData.php';
require_once __DIR__ . '/../upload/catalog/controller/extension/feed/google_base.php';
$feed = new ControllerExtensionFeedGoogleBase();
function checkMerchant($ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$gtin = new ReflectionMethod($feed, 'gtin');
checkMerchant($gtin->invoke($feed, ['ean'=>'4006381333932','upc'=>'036000291452','jan'=>'','isbn'=>'']) === '036000291452', 'Reject incorrect EAN checksum and select valid UPC');
checkMerchant($gtin->invoke($feed, ['ean'=>'4006381333931','upc'=>'','jan'=>'','isbn'=>'']) === '4006381333931', 'Keep valid EAN');
checkMerchant($gtin->invoke($feed, ['ean'=>'0000000000000','upc'=>'','jan'=>'','isbn'=>'']) === '', 'Reject zero placeholder');
echo "PASS merchant identifiers\n";
require_once __DIR__ . '/../upload/system/library/codecart/src/MerchantData.php';
use CodeCart\Core\MerchantData;
checkMerchant(MerchantData::gtin(['isbn'=>'9780306406157']) === '9780306406157', 'ISBN-13 accepted');
checkMerchant(MerchantData::gtin(['ean'=>'EAN4006381333931']) === '', 'Do not strip arbitrary letters');
checkMerchant(MerchantData::feedName(0,'en-gb','DKK') !== MerchantData::feedName(1,'en-gb','DKK'), 'Separate stores');
checkMerchant(MerchantData::feedName(1,'uk-ua','DKK') !== MerchantData::feedName(1,'en-gb','DKK'), 'Separate languages');
$group = ['id'=>'cc-2-7','name'=>'Pump','members'=>[1,2], 'options'=>[['name'=>'Size','value'=>'Small'],['name'=>'Length','value'=>'50 mm']]];
$schema = MerchantData::variantSchema($group,1,[1=>'https://shop.test/a',2=>'https://shop.test/b']);
checkMerchant($schema['product']['inProductGroupWithID']==='cc-2-7' && $schema['product']['size']==='Small', 'Preserve actual size and stable group ID');
checkMerchant($schema['group']['hasVariant']===[['@id'=>'https://shop.test/a#product'],['@type'=>'Product','url'=>'https://shop.test/b']], 'Other variant URL only; current node reference');
checkMerchant($schema['group']['variesBy']===['https://schema.org/size'], 'Do not invent unsupported schema axes');
checkMerchant($schema['product']['additionalProperty'][0]['value']==='50 mm', 'Custom variant attribute retained');
checkMerchant(MerchantData::variantSchema($group,1,[1=>'https://shop.test/a'])===[], 'Do not publish singleton group');
echo "PASS merchant variant semantics and feed isolation\n";
checkMerchant(method_exists(MerchantData::class,'fresh'),'Missing bounded feed freshness policy');
checkMerchant(MerchantData::fresh(1000,1299) && !MerchantData::fresh(1000,1300) && !MerchantData::fresh(1000,999),'Five minute cache and clock skew guard');
checkMerchant(MerchantData::validOptions([['name'=>'Size','value'=>'Small']]),'Valid variant axis');
checkMerchant(!MerchantData::validOptions([['name'=>'Color','value'=>'Red'],['name'=>'Colour','value'=>'Blue']]),'Duplicate standard axis rejected');
checkMerchant(!MerchantData::validOptions([['name'=>'Size','value'=>"Red\x0BBlue"]]),'Reject forbidden XML controls');
checkMerchant(!MerchantData::validOptions([['name'=>"Si\x0Cze",'value'=>'Small']]),'Reject forbidden XML name chars');
checkMerchant(!MerchantData::validXmlText("\u{FFFE}") && MerchantData::validXmlText("Large]]>Blue"),'Reject invalid XML code point but accept CDATA delimiter for escaping');
echo "PASS refresh policy\n";
checkMerchant(method_exists(MerchantData::class,'offerPrices'),'Missing consistent price selection');
checkMerchant(MerchantData::offerPrices(100,null,80)===[100.0,80.0],'Normal discounted sale');
checkMerchant(MerchantData::offerPrices(100,null,120)===[120.0,null],'Do not advertise lower price if actual special is higher');
checkMerchant(MerchantData::offerPrices(100,null,0)===[0.0,null],'Do not publish old price for zero-price offer');
checkMerchant(MerchantData::offerPrices(100,'90.0000',null)===[90.0,null],'Quantity-one discount');
echo "PASS consistent offer price selection\n";
