<?php
require __DIR__ . '/../upload/system/library/codecart/src/RelationArticleCards.php';
use CodeCart\Core\RelationArticleCards as R;
function check($ok,$label){if(!$ok){fwrite(STDERR,"FAIL ".$label."\n");exit(1);}echo "OK ".$label."\n";}
check(R::context(array('route'=>'product/category','path'=>'88_90'))===array('category',90),'category route');
check(R::context(array('route'=>'information/uni_news_story','news_id'=>7,'article_id'=>7))===array('uni_news',7),'distinct news id');
check(R::context(array('route'=>'blog/article','article_id'=>7))===array('article',7),'native blog route');
check(R::context(array('route'=>'common/home'))===array('',0),'no arbitrary home fallback');
check(R::score(R::tokens('How to choose equipment'),R::tokens('Best professional equipment guide'))===0,'generic English');
check(R::score(R::tokens('гідравлічна система трактора'),R::tokens('машинка для стрижки овець'))===0,'unrelated Ukrainian');
check(R::score(R::tokens('Електропастух'),R::tokens('Як вибрати електропастух для корів'))>0,'specific one-token category');
check(R::score(R::tokens('Вакуумний насос'),R::tokens('Ремонт вакуумного насоса'))>0,'two-token topic');
check(R::score(R::tokens('Насос для доїльного апарата'),R::tokens('Насос для води'))===0,'single broad overlap');
