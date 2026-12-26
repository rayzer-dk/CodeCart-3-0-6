<?php
// Exercise the real feed action with a controlled store, catalogue and tax context.
namespace Cart {
    class Tax {
        public function __construct($registry) {}
        public function setStoreAddress($country,$zone) {}
        public function setShippingAddress($country,$zone) {}
        public function setPaymentAddress($country,$zone) {}
        public function calculate($price,$class) { return $price*1.25; }
    }
}
namespace {
    define('DIR_SYSTEM',__DIR__.'/../upload/system/');
    define('DIR_STORAGE',$argv[1].'/');
    define('DIR_IMAGE',DIR_STORAGE.'image/');
    define('DB_PREFIX','oc_');
    require_once DIR_SYSTEM.'library/codecart/src/ProductVariants.php';
    class Controller { public $registry,$config,$response,$load,$request,$session,$currency,$url,$log,$model_localisation_language,$model_setting_setting,$model_extension_feed_google_base,$model_tool_image; }
    function utf8_strlen($value) { return mb_strlen($value,'UTF-8'); }
    function utf8_substr($value,$start,$length) {return mb_substr($value,$start,$length,'UTF-8');}
    require_once __DIR__.'/../upload/catalog/controller/extension/feed/google_base.php';
    $store=(int)$argv[2];
    $config = new class($store) {
        public array $values;
        public function __construct($store){$this->values=['feed_google_base_status'=>1,'config_language'=>'en-gb','feed_google_base_currency'=>'DKK','config_store_id'=>$store,'config_name'=>'Shop '.$store,'config_customer_group_id'=>99,'codecart_variants_status'=>1,'config_country_id'=>1,'config_zone_id'=>1];}
        public function get($key){return $this->values[$key]??null;}
        public function set($key,$value){$this->values[$key]=$value;}
    };
    $db = new class($store) {
        public function __construct(private int $store) {}
        public function query($sql){
            $rows=[];
            foreach([1=>'Small',2=>($this->store===2 ? "Red\x0BBlue" : ($this->store===3 ? 'Large]]>Blue' : 'Large'))] as $id=>$text) $rows[]=['family_id'=>7,'family_name'=>'Pump','axes'=>'9','product_id'=>$id,'attribute_id'=>9,'name'=>'Size','text'=>$text];
            return (object)['rows'=>$rows];
        }
    };
    $feed=new \ControllerExtensionFeedGoogleBase();
    $feed->registry=new class($config,$db){ private $data;public function __construct($config,$db){$this->data=compact('config','db');}public function get($key){return $this->data[$key]??null;} };
    $feed->config=$config;
    $feed->response=new class {public function setStatusCode($code){echo 'HTTP '.$code;}public function addHeader($header){}};
    $feed->load=new class {public function model($path){}};
    $feed->request=(object)['get'=>isset($argv[3])?['inventory'=>'1']:[]]; $feed->session=(object)['data'=>[]];
    $feed->currency=new class {public function has($code){return true;} public function getValue($code){return 1;} public function getDecimalPlace($code){return 2;} public function format($value,$code,$rate,$format){return $value;}};
    $feed->url=new class($store){private $store;public function __construct($store){$this->store=$store;}public function link($route,$args='',$secure=false){return 'https://shop'.$this->store.'.test/'.($args?:'home');}};
    $feed->log=new class {public function write($line){throw new \RuntimeException($line);}};
    $feed->model_localisation_language=new class {public function getLanguages(){return ['en-gb'=>['status'=>1,'language_id'=>3]];}};
    $feed->model_setting_setting=new class {public function getSettingValue($key,$store){return '1';}};
    $feed->model_tool_image=new class {public function resize($image,$width,$height){if (isset($GLOBALS['argv'][3])) throw new \RuntimeException('Inventory must not process images'); return 'https://shop.test/image/'.$image;}};
    $feed->model_extension_feed_google_base=new class($config){
        private $config;
        public function __construct($config){$this->config=$config;}
        public function getMerchantProducts($start,$limit,$inventoryOnly=false){
            if (isset($GLOBALS['argv'][3]) && !$inventoryOnly) throw new \RuntimeException('Inventory request must use the lean query');
            if ($this->config->get('config_customer_group_id')!==1) throw new \RuntimeException('Personal group leaked');
            if ($start) return [];
            file_put_contents(DIR_STORAGE.'generation.log','generate'.PHP_EOL,FILE_APPEND);
            $base=['product_id'=>1,'image'=>'pump.jpg','name'=>'Pump Small','description'=>'Pump description','price'=>100,'discount'=>null,'special'=>80,'tax_class_id'=>1,'ean'=>'4006381333932','upc'=>'','jan'=>'','isbn'=>'','mpn'=>'','manufacturer'=>'Maker','category_id'=>0,'quantity'=>$this->config->get('config_store_id')===4?0.25:2,'condition'=>'used'];
            return [$base,array_replace($base,['product_id'=>2,'name'=>'Pump Large','ean'=>'4006381333931','quantity'=>0,'condition'=>'refurbished'])];
        }
        public function getAdditionalImages($ids){return [];}
        public function getGoogleProductCategoryId($id){return '';}
        public function getProductType($id){return '';}
    };
    $feed->index();
}
