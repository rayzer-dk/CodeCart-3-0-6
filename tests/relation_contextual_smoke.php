<?php
require __DIR__.'/../upload/system/library/codecart/src/ContextualLinking.php';
use CodeCart\Core\ContextualLinking;
function assertContext($ok,$msg){if(!$ok){throw new RuntimeException($msg);}echo 'PASS: '.$msg.PHP_EOL;}
$links=array(
 array('name'=>'Електрична маслобійка','href'=>'https://example.test/a?x=1&y=2'),
 array('name'=>'Електричний сепаратор','href'=>'https://example.test/b'),
 array('name'=>'Вакуумний насос','href'=>'https://example.test/c'),
 array('name'=>'Доільне відро','href'=>'https://example.test/d')
);
$hosts=array('example.test');
$html='<h2>Електрична маслобійка</h2><p>Електрична маслобійка працює.</p><p>Електрична маслобійка.</p><p>Електричний сепаратор</p><p>Вакуумний насос</p><p>Доільне відро</p>';
$r=ContextualLinking::insert($html,$links,$hosts,3);
assertContext(substr_count($r,'<a href=')===3,'Maximum three contextual links');
assertContext(strpos($r,'<h2>Електрична маслобійка</h2>')!==false,'Heading left intact');
assertContext(substr_count($r,'href="https://example.test/a?x=1&amp;y=2"')===1,'Escape href and link destination only once');
assertContext(str_replace(array('<a href="https://example.test/a?x=1&amp;y=2">','<a href="https://example.test/b">','<a href="https://example.test/c">','</a>'),'',$r)===$html,'Original text and HTML unchanged');
$existing='<p><a href="https://example.test/a?x=1&amp;y=2">Existing</a> Електрична маслобійка</p>';
assertContext(ContextualLinking::insert($existing,$links,$hosts)===$existing,'Existing links preserved');
$nested='<p><a href="https://example.test/other">Електрична маслобійка</a></p>';
assertContext(ContextualLinking::insert($nested,$links,$hosts)===$nested,'No nested anchors');
$attribute='<div title="<p>Електрична маслобійка</p>">Text</div>';
assertContext(ContextualLinking::insert($attribute,$links,$hosts)===$attribute,'No links inside attributes');
$malformed='<p>Електрична маслобійка<div>broken';
assertContext(ContextualLinking::insert($malformed,$links,$hosts)===$malformed,'Malformed HTML unchanged');
$raw='<script>var x="<p>Електрична маслобійка</p>";</script>';
assertContext(ContextualLinking::insert($raw,$links,$hosts)===$raw,'Raw-text script unchanged');
$bad=array(array('name'=>'Електрична маслобійка','href'=>'https://other.test/x'),array('name'=>'Електрична маслобійка','href'=>'javascript:alert(1)'));
assertContext(ContextualLinking::insert('<p>Електрична маслобійка</p>',$bad,$hosts)==='<p>Електрична маслобійка</p>','External and unsafe URLs rejected');
assertContext(ContextualLinking::insert('<p>Переделектрична маслобійка</p>',$links,$hosts)==='<p>Переделектрична маслобійка</p>','Whole phrase boundary');
