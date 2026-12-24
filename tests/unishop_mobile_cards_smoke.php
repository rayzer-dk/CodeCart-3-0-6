<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$xml=simplexml_load_file($root.'/bonus-source/unishop2_compatibility/install.xml');
function mobileCardCheck($ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
mobileCardCheck($xml!==false&&(string)$xml->version==='1.2.0','Compatibility version');
$prefix='catalog/view/theme/unishop2/template/';
$moduleFiles=['extension/module/blog_latest.twig','extension/module/blog_featured.twig','extension/module/featured_article.twig'];
$relatedFiles=['blog/article.twig','information/uni_news_story.twig','extension/module/uni_news_related.twig'];
$entries=[];
foreach($xml->file as $file) {
    $paths=explode('|',(string)$file['path']);
    foreach($paths as $p) {
        if (!str_starts_with($p,$prefix)) continue;
        foreach($file->operation as $op) {
            $search=(string)$op->search;
            if (str_starts_with($search,'items: {0:{items:1},700:')||str_starts_with($search,'responsive: {0:{items:1},580:')||str_starts_with($search,"type:'{{ type_view is defined")||str_starts_with($search,'width="{{ img_width }}"')) {
                mobileCardCheck((string)$op['error']==='skip'&&(string)$op->add['position']==='replace','Optional non-destructive replacement');
                $entries[substr($p,strlen($prefix))][]=$op;
            }
        }
    }
}
foreach($moduleFiles as $f) mobileCardCheck(count($entries[$f]??[])===3,'Module has all three guarded adaptations: '.$f);
foreach($relatedFiles as $f) mobileCardCheck(count($entries[$f]??[])===1,'Related content mobile count: '.$f);
mobileCardCheck(count($entries['extension/module/carousel.twig']??[])===1,'Carousel mobile count');
mobileCardCheck(count($entries)===7,'Only intended content/carousel templates changed');
// The clean native controllers already expose an explicit mobile option.
foreach(['blog_latest','blog_featured','featured_article','featured_product','featured','latest','special','bestseller','popular','recently_viewed','category_wall','manufacturer_wall'] as $name) {
    $source=file_get_contents($root.'/upload/catalog/controller/extension/module/'.$name.'.php');
    mobileCardCheck(str_contains($source,"['columns_mobile']")&&preg_match('/columns_mobile[^;]*[?:]\s*2/',$source),'Native mobile setting/default: '.$name);
}
$vendor=$root.'/upload/system/storage/vendor/autoload.php';
if(is_file($vendor)) require_once $vendor;
else {
    $testRoot=getenv('CODECART_TWIG_TEST_ROOT');
    if($testRoot) {
        require_once $testRoot.'/deprecation/function.php';
        spl_autoload_register(static function($name) use($testRoot){
            if (str_starts_with($name,'Twig\\')) {
                $path=$testRoot.'/twig/src/'.str_replace('\\','/',substr($name,5)).'.php';
                if(is_file($path)) require $path;
            }
        });
    }
}
mobileCardCheck(class_exists(Twig\Environment::class),'Install locked Twig to verify rendered settings');
$twig=new Twig\Environment(new Twig\Loader\ArrayLoader(),['cache'=>false]);
foreach($moduleFiles as $f) {
    $ops=$entries[$f];
    $template=implode("\n",array_map(static fn($op)=>(string)$op->search,$ops));
    foreach($ops as $op) {
        $search=(string)$op->search;$add=(string)$op->add;
        $template=str_replace($search,$add,$template,$count);
        mobileCardCheck($count===1&&!str_contains($template,$search),'Matches once; idempotent replacement');
    }
    $compiled=$twig->createTemplate($template);
    $default=$compiled->render([]);
    mobileCardCheck(str_contains($default,'0:{items:2}')&&str_contains($default,"type:'carousel'")&&str_contains($default,'width="200"'),'Legacy defaults');
    $native=$compiled->render(['columns_mobile'=>1,'display_mode'=>'grid','image_width'=>320,'image_height'=>240]);
    mobileCardCheck(str_contains($native,'0:{items:1}')&&str_contains($native,"type:'grid'")&&str_contains($native,'width="320" height="240"'),'Preserves explicit native settings');
    $two=$compiled->render(['columns_mobile'=>2,'type_view'=>'grid','img_width'=>180,'img_height'=>150]);
    mobileCardCheck(str_contains($two,'0:{items:2}')&&str_contains($two,"type:'grid'")&&str_contains($two,'width="180" height="150"'),'Preserves legacy grid and dimensions');
    mobileCardCheck(str_contains($two,'700:{items:3},1050:{items:4},1400:{items:5}'),'Desktop unchanged');
}
foreach($relatedFiles as $f) mobileCardCheck(str_contains((string)$entries[$f][0]->add,'0:{items:2}'),'Two related cards');
$carousel=$twig->createTemplate((string)$entries['extension/module/carousel.twig'][0]->add);
foreach([1,2,3] as $n) mobileCardCheck(str_contains($carousel->render(['columns_mobile'=>$n]),'0:{items:'.$n.'}'),'Carousel explicit column count');
mobileCardCheck(str_contains($carousel->render([]),'0:{items:2}'),'Carousel legacy default two');
echo "PASS: article and related cards, native mobile settings, exact Twig rendering, desktop and legacy defaults.\n";

// The checkout-only spacer is literal HTML, independent of custom styles.
// The normal storefront Twig adapter uses autoescape=false.
$checkoutOps=$xml->xpath('/modification/file[@path="catalog/view/theme/unishop2/template/checkout/uni_checkout.twig"]/operation');
mobileCardCheck(count($checkoutOps)===1,'One scoped checkout breadcrumb operation');
$op=$checkoutOps[0];
mobileCardCheck((string)$op['error']==='skip'&&(string)$op->add['position']==='replace','Optional exact checkout operation');
$checkoutTwig=new Twig\Environment(new Twig\Loader\ArrayLoader(),['cache'=>false,'autoescape'=>false]);
$compiled=$checkoutTwig->createTemplate((string)$op->add);
$icon='<i class="fa fa-home" aria-hidden="true"></i>';
foreach([$icon.'Головна',$icon.'<span class="sr-only">Головна</span>',$icon,'Головна'] as $label) {
    $data=['key'=>0,'breadcrumb'=>['href'=>'/','text'=>$label]];
    $actual=$compiled->render($data);
    $expected=$label===$icon||$label==='Головна'?$label:str_replace('</i>','</i>&nbsp;',$label);
    mobileCardCheck($actual==='<li><a href="/">'.$expected.'</a></li>','First checkout crumb, with and without icon/text');
    $data['key']=1;
    mobileCardCheck($compiled->render($data)==='<li><a href="/">'.$label.'</a></li>','Subsequent checkout crumb unchanged');
}
echo "PASS: checkout home icon and label spacing; icon-only and subsequent breadcrumbs unchanged.\n";

// Category Wall v2 uses native checkbox geometry, not the height of text fields.
$wallOps=$xml->xpath('/modification/file[@path="admin/view/template/extension/module/uni_category_wall_v2.twig"]/operation');
mobileCardCheck(count($wallOps)===1,'One scoped Category Wall checkbox repair');
$wallOp=$wallOps[0];
$wallInput='<input type="checkbox" name="cache" value="1" class="form-control" /><input type="checkbox" name="view_type" value="1" class="form-control" /><input type="text" name="cache" class="form-control" /><input type="checkbox" name="other" class="form-control" />';
$wallOutput=preg_replace((string)$wallOp->search,(string)$wallOp->add,$wallInput,-1,$wallCount);
mobileCardCheck($wallCount===2&&substr_count($wallOutput,'class="form-control"')===2,'Only the two known checkbox classes removed');
mobileCardCheck(preg_replace((string)$wallOp->search,(string)$wallOp->add,$wallOutput,-1,$wallCount)===$wallOutput&&$wallCount===0,'Repeated application does not modify additional controls');
