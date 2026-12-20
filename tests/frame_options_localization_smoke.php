<?php
$root = dirname(__DIR__) . '/upload/';
require $root . 'system/storage/vendor/autoload.php';
$source=file_get_contents($root.'admin/view/template/tool/codecart_core.twig');
if(!preg_match('~<select id="input-security-frame-options"[^>]*>.*?</select>~s',$source,$match)){throw new RuntimeException('Frame protection select missing');}
$twig=new Twig\Environment(new Twig\Loader\ArrayLoader(['select'=>$match[0]]),['autoescape'=>false]);
foreach(['en-gb','ru-ru','uk-ua'] as $locale){
  $_=[];
  require $root.'admin/language/'.$locale.'/tool/codecart_core.php';
  foreach(['SAMEORIGIN','DENY'] as $selected){
    $html=$twig->render('select',array_merge($_,['codecart_security_frame_options'=>$selected]));
    foreach(['SAMEORIGIN'=>'sameorigin','DENY'=>'deny'] as $value=>$suffix){
      $label=$_['text_frame_'.$suffix]??'';
      if($label===''||$label===$value||!str_contains($html,'>'.$label.'</option>')){throw new RuntimeException('Missing localized label: '.$locale.' '.$value);}
      if(!preg_match('~<option value="'.$value.'"\\s*'.($selected===$value?'selected':'(?=>)').'[^>]*>~',$html)){throw new RuntimeException('Protocol value or selected state changed: '.$locale.' '.$value);}
    }
  }
}
echo "PASS: localized iframe options for all three languages; original HTTP values and selected state preserved.\n";
