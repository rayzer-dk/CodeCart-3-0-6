<?php
$root=dirname(__DIR__);
$xml=simplexml_load_file($root.'/bonus-source/unishop2_compatibility/install.xml');
$ops=$xml->xpath('//file[@path="system/engine/loader.php"]/operation');
if (count($ops)!==1 || (string)$xml->version!=='1.0.10') { throw new RuntimeException('Unexpected accessibility adapter'); }
$payload=(string)$ops[0]->add;
$anchor=(string)$ops[0]->search;
if (substr_count(file_get_contents($root.'/upload/system/engine/loader.php'),$anchor)!==1) { throw new RuntimeException('Missing OCMOD anchor'); }
class UniA11yConfig {
    public $theme='unishop2';
    public function get($key) {return ['config_theme'=>$this->theme,'template_directory'=>$this->theme.'/template/','config_language'=>'en-gb'][$key]??null;}
}
class UniA11yRegistry {
    public $config,$language='da-dk';
    public function __construct(){ $this->config=new UniA11yConfig(); }
    public function get($key){return $key==='config'?$this->config:(object)['data'=>['language'=>$this->language]];}
}
$fixture=tempnam(sys_get_temp_dir(),'uni-a11y-');
try {
    file_put_contents($fixture,'<?php class UniA11yFixture { public $registry; public function run($output) {'.$payload.'return $output;}}');
    require $fixture;
} finally { unlink($fixture); }
$f=new UniA11yFixture();$f->registry=new UniA11yRegistry();
$qty='<input type="tel" name="quantity" class="qty-switch__input form-control">';
$home='<a href="/"><i class="fa fa-home"></i></a>';
$protected='<script>var x = '.json_encode($qty.$home,JSON_UNESCAPED_SLASHES).';</script><!--'.$qty.'--><textarea>'.$qty.'</textarea><input type="hidden" class="qty-switch__input"><input aria-label="Custom" class="qty-switch__input"><a aria-label="Existing" href="/"><i class="fa fa-home"></i></a>';
$html=$qty.$home.$protected;
$expected='<input aria-label="Antal" type="tel" name="quantity" class="qty-switch__input form-control"><a aria-label="Forside" href="/"><i class="fa fa-home"></i></a>'.$protected;
$out=$f->run($html);
if ($out!==$expected || $f->run($out)!==$out) { throw new RuntimeException('Rendered names or idempotence failed'); }
$f->registry->language='uk-ua';
if (strpos($f->run($qty),'aria-label="Кількість"')===false) { throw new RuntimeException('Wrong locale'); }
$f->registry->config->theme='default';
if ($f->run($html)!==$html) { throw new RuntimeException('Non-UniShop theme changed'); }
echo "PASS: rendered quantity, home link, locale, protected markup, idempotence, theme scope\n";
