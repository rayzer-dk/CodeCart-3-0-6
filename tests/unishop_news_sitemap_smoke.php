<?php
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
date_default_timezone_set('UTC');
require dirname(__DIR__).'/upload/system/library/codecart/src/SeoPolicy.php';
class ConfigMock {
    public $data;
    public function __construct($a){$this->data=$a;}
    public function set($k,$v){$this->data[$k]=$v;}
    public function get($k){return $this->data[$k]??null;}
}
class RegistryMock {
    public $data;
    public function __construct($a){$this->data=$a;}
    public function get($k){return $this->data[$k]??null;}
}
class Controller {
    protected $registry;
    public function __construct($r){$this->registry=$r;}
    public function __get($key){return $this->registry->get($key);}
}
class Loader { public function model($name){} }
class ResponseMock {
    public $status=200,$output='',$headers=[];
    public function addHeader($v){$this->headers[]=$v;}
    public function setStatusCode($v){$this->status=$v;}
    public function setOutput($v){$this->output=$v;}
}
class LanguageMock {
    public $rows;
    public function __construct($rows){$this->rows=$rows;}
    public function getLanguages(){return $this->rows;}
}
class NewsMock {
    private $config,$fixture;
    public $reads=0;
    public $throwLanguage=null;
    public function __construct($config,$fixture){$this->config=$config;$this->fixture=$fixture;}
    public function getCategories($parent){
        $l=$this->config->get('config_language_id');
        return array_values(array_filter($this->fixture['categories'][$l]??[],static function($x)use($parent){return (int)$x['parent_id']===(int)$parent;}));
    }
    public function getNews($data){
        $this->reads++;
        $l=$this->config->get('config_language_id');
        if ((int)$l===$this->throwLanguage) { throw new RuntimeException('fixture database failure'); }
        return $this->fixture['news'][$l]??[];
    }
}
class UrlMock {
    private $config,$fixture,$mode,$session;
    public function __construct($config,$fixture,$mode,$session){$this->config=$config;$this->fixture=$fixture;$this->mode=$mode;$this->session=$session;}
    public function link($route,$args,$secure){
        parse_str($args,$fields);
        $l=$this->config->get('config_language_id');
        $kw=$this->fixture['keywords'][$l]??[];
        // Verify that legacy rewrite adapters reading session language see the same requested locale.
        if ($this->config->get('config_language')!==($this->session->data['language']??null)) { throw new RuntimeException('locale not scoped'); }
        $prefix=$this->mode==='external'?'en':$this->config->get('codecart_language_prefix_current');
        $base=$this->config->get('config_ssl');
        if ($route==='information/uni_news_story') {
            $id=(int)$fields['news_id'];
            $path=$kw['news_id='.$id]??null;
        } else {
            $parts=explode('_',$fields['news_path']);$id=(int)end($parts);
            $byid=[];foreach ($this->fixture['categories'][$l]??[] as $c) {$byid[(int)$c['category_id']]=$c;}
            $stack=[];$visited=[];
            while ($id && isset($byid[$id]) && !isset($visited[$id])) {
                $visited[$id]=true;
                if (!isset($kw['news_category_id='.$id])) { $stack=[];break; }
                array_unshift($stack,$kw['news_category_id='.$id]);$id=(int)$byid[$id]['parent_id'];
            }
            $path=$stack?implode('/',$stack):null;
        }
        if ($path===null) { return $base.'index.php?route='.$route.'&amp;'.$args; }
        return $base.($prefix!==''?$prefix.'/':'').$path.'/';
    }
}

// Exercise the actual replacement from the shipped OCMOD, without requiring the proprietary theme.
$xml=simplexml_load_file(dirname(__DIR__).'/bonus-source/unishop2_compatibility/install.xml');
$operation=$xml->xpath('/modification/file[@path="catalog/controller/extension/feed/uni_news_sitemap.php"]/operation')[0];
$replacement=preg_replace('~placeholder~',trim((string)$operation->add),'placeholder',1);
if ($replacement===null) throw new RuntimeException('Invalid replacement');
$temp=tempnam(sys_get_temp_dir(),'cc_uni_news_');
if ($temp===false) throw new RuntimeException('Cannot create runtime fixture');
try {
    $source='<?php class ControllerExtensionFeedUniNewsSitemap extends Controller {'.$replacement.'}';
    token_get_all($source,TOKEN_PARSE);
    file_put_contents($temp,$source);
    require $temp;
} finally {
    unlink($temp);
}
$tests=0;
function ck($bool,$label){global $tests;$tests++;if (!$bool)throw new RuntimeException($label);}
function runFeed($f,$query,$mode='native',$sessionValue='ru-ru',$override=[],$fail=null){
    $languages=$f['languages'];
    $d=['config_language'=>'uk-ua','config_language_id'=>1,'config_url'=>'https://example.test/shop/','config_ssl'=>'https://example.test/shop/','config_seo_url'=>1,'codecart_language_prefix_enabled'=>1,'codecart_language_prefix_current'=>'ru','langdir_status'=>0,'uni_news'=>['sitemap'=>1]];
    if ($mode==='external') {$d['langdir_status']=1;$d['langdir_dir']=[1=>'ru',3=>'ua',4=>'en'];$d['langdir_off']=1;$d['codecart_language_prefix_enabled']=0;}
    if (isset($f['base'])) {$d['config_url']=$d['config_ssl']=$f['base'];}
    $d=array_replace($d,$override);
    $c=new ConfigMock($d);
    $session=(object)['data'=>($sessionValue===null?[]:['language'=>$sessionValue,'keep'=>'untouched'])];
    $sessionBefore=$session->data;
    $news=new NewsMock($c,$f);$news->throwLanguage=$fail;
    $response=new ResponseMock;
    $registry=new RegistryMock(['config'=>$c,'session'=>$session,'request'=>(object)['get'=>$query,'cookie'=>['language'=>'en-gb']],'load'=>new Loader,'response'=>$response,'model_localisation_language'=>new LanguageMock($languages),'model_extension_module_uni_news'=>$news,'url'=>new UrlMock($c,$f,$mode,$session)]);
    $feed=new ControllerExtensionFeedUniNewsSitemap($registry);
    if ($fail!==null) {
        try {$feed->index(); throw new LogicException('Expected failure');}
        catch (RuntimeException $e) {ck($e->getMessage()==='fixture database failure','real exception propagated');}
    } else {$feed->index();}
    ck($c->data===$d,'all configuration restored');
    ck($session->data===$sessionBefore,'session restored exactly');
    return [$response,$news->reads];
}
function extractMap($response){
    ck($response->status===200,'response status');
    $doc=new DOMDocument;ck($doc->loadXML($response->output,LIBXML_NONET),'well formed XML');
    $xp=new DOMXPath($doc);$xp->registerNamespace('s','http://www.sitemaps.org/schemas/sitemap/0.9');$xp->registerNamespace('x','http://www.w3.org/1999/xhtml');
    $loc=[];$alts=[];
    foreach ($xp->query('/s:urlset/s:url') as $node){
        $href=$xp->query('s:loc',$node)->item(0)->textContent;
        ck(!isset($loc[$href]),'distinct loc '.$href);$loc[$href]=true;
        $alts[$href]=[];
        foreach ($xp->query('x:link',$node) as $alt) {$alts[$href][$alt->getAttribute('hreflang')]=$alt->getAttribute('href');}
    }
    return [array_keys($loc),$alts];
}
function sameSet($a,$b){sort($a);sort($b);return $a===$b;}

$fixture=[
 'languages'=>[
  ['language_id'=>1,'code'=>'uk-ua','status'=>1,'url_prefix'=>''],
  ['language_id'=>3,'code'=>'ru-ru','status'=>1,'url_prefix'=>'ru'],
  ['language_id'=>4,'code'=>'en-gb','status'=>0,'url_prefix'=>'en'],
 ],
 'categories'=>[
  1=>[['category_id'=>1,'parent_id'=>0,'name'=>'Category UA']],
  3=>[['category_id'=>1,'parent_id'=>0,'name'=>'Category RU']],
 ],
 'news'=>[
  1=>[['news_id'=>10,'name'=>'News UA','date_added'=>'2026-01-01'],
      ['news_id'=>11,'name'=>'News without RU','date_added'=>'2026-01-01']],
  3=>[['news_id'=>10,'name'=>'News RU','date_added'=>'2026-01-01'],
      ['news_id'=>10,'name'=>'News RU duplicate','date_added'=>'2026-01-01']],
 ],
 'keywords'=>[
  1=>['news_category_id=1'=>'category-ua','news_id=10'=>'news-ua','news_id=11'=>'only-ua'],
  3=>['news_category_id=1'=>'category-ru','news_id=10'=>'news-ru'],
 ],
];
[$res,$reads]=runFeed($fixture,[], 'native','ru-ru');
[$loc,$alts]=extractMap($res);
$base='https://example.test/shop/';
ck($reads===2,'one news read per enabled locale');
ck(sameSet($loc,[$base.'category-ua/',$base.'news-ua/',$base.'only-ua/']),'default locale isolated from session');
ck(($alts[$base.'news-ua/']['ru-RU']??null)===$base.'ru/news-ru/','actual translated URL');
ck(($alts[$base.'news-ua/']['x-default']??null)===$base.'news-ua/','default alternate');
ck(!isset($alts[$base.'only-ua/']['ru-RU']),'missing localized story excluded from alternates');
[$res,$reads]=runFeed($fixture,['lang'=>'ru-ru']);
[$loc,$alts]=extractMap($res);
ck(sameSet($loc,[$base.'ru/category-ru/',$base.'ru/news-ru/']),'localized map deduplicates news');
foreach (['en-gb',[], 'de-de'] as $invalid) {
 [$res,$reads]=runFeed($fixture,['lang'=>$invalid]);ck($res->status===404 && $reads===0,'invalid locale rejected without listing');
}
$colliding=$fixture;
$colliding['languages'][1]['url_prefix']='';
[$res]=runFeed($colliding,['lang'=>'ru-ru']);
ck($res->status===404,'ambiguous prefixes rejected');
runFeed($fixture,['lang'=>'ru-ru'],'native','uk-ua',[],3);
echo "PASS $tests multilingual UniShop2 sitemap assertions, using shipped replacement and synthetic fixtures.\n";
