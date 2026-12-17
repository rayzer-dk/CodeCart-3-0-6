<?php
require __DIR__.'/../upload/system/library/codecart/src/UniShopRelationBridge.php';
use CodeCart\Core\UniShopRelationBridge;
function expectBridge($ok,$label){if(!$ok){throw new RuntimeException($label);}echo "PASS: ".$label.PHP_EOL;}
$carousel=<<<'HTML'
<div class="heading">Пов'язані новини</div>
<div class="uni-module news-module news_from_this_category">
 <div class="uni-module__wrapper"><div class="news-thumb uni-item"><a href="/news">Old</a></div></div>
</div>
<script>
 $('.news_from_this_category').uniModules({type:'carousel',items:{0:{items:1}}});
</script>
HTML;
$head='<div>Keep description</div>';
$tail='<div class="content-bottom">Keep bottom</div><footer>Keep footer</footer>';
$html=$head.$carousel.$tail;
$replacement='<section>Relevant recommendations</section>';
expectBridge(UniShopRelationBridge::replaceLegacyNewsBlock($html,$replacement)===$head.$replacement.$tail,'replace exact carousel only');
expectBridge(UniShopRelationBridge::replaceLegacyNewsBlock($html,'')===$head.$tail,'empty relevant set removes legacy carousel');
expectBridge(UniShopRelationBridge::replaceLegacyNewsBlock($head.$tail,$replacement)===$head.$tail,'unrecognized template unchanged');
expectBridge(UniShopRelationBridge::replaceLegacyNewsBlock($html.$carousel,$replacement)===$html.$carousel,'ambiguous signature unchanged');
$broken=str_replace("$('.news_from_this_category').uniModules","$('.different').uniModules",$html);
expectBridge(UniShopRelationBridge::replaceLegacyNewsBlock($broken,$replacement)===$broken,'unexpected script unchanged');
$cross=str_replace("</div>\n<script>","</div><div class=\"content-bottom\">Other section</div>\n<script>",$html);
expectBridge(UniShopRelationBridge::replaceLegacyNewsBlock($cross,$replacement)===$cross,'do not cross content section');
$xml=simplexml_load_file(__DIR__.'/../bonus-source/unishop2_compatibility/install.xml');
expectBridge($xml!==false&&(string)$xml->version==='1.0.10','compatibility XML version');
echo "UniShop2 bridge tests passed\n";
