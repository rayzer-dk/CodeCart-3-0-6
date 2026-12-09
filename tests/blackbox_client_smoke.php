<?php
declare(strict_types=1);
require_once __DIR__ . '/../upload/system/library/codecart/blackbox_client.php';
use CodeCart\Integration\BlackBoxClient as B;
function checkBlackBox(bool $condition, string $message): void { if (!$condition) throw new RuntimeException('FAIL: ' . $message); }
foreach (['0500000000','+380 (50) 000-00-00','00380500000000','380500000000'] as $phone) checkBlackBox(B::normalize($phone)==='0500000000','normalize');
foreach (['','+4512345678','0500000000 ext 1','123','<script>','+0500000000'] as $phone) checkBlackBox(B::normalize($phone)===null,'unsupported');
foreach ([null,false,'',new stdClass()] as $data) checkBlackBox(B::interpret(['success'=>true,'data'=>$data])['state']==='unknown','ambiguous negative');
$r=B::interpret(['success'=>true,'data'=>[],'count_query'=>42]);checkBlackBox($r['state']==='clean'&&$r['count']===0&&$r['quota']===42,'empty list and quota');
$r=B::interpret(['success'=>true,'data'=>[['ttn'=>'00000001'],['ttn'=>'00000001'],['ttn'=>'00000002']]]);checkBlackBox($r['state']==='match'&&$r['count']===2,'distinct waybills');
foreach ([101=>'params',102=>'auth',103=>'missing',104=>'limit',105=>'server'] as $code=>$reason) checkBlackBox(B::interpret(['error'=>['code'=>$code]])['reason']===$reason,'official error');
$requests=[];$mock=new B('mock-key +&',static function(string $url,?array $payload)use(&$requests):array{$requests[]=[$url,$payload];return $payload===null?['success'=>true,'data'=>[]]:['success'=>true];});
checkBlackBox($mock->lookup('+380500000000')['state']==='clean','lookup');parse_str((string)parse_url($requests[0][0],PHP_URL_QUERY),$query);$body=json_decode($query['data'],true,32,JSON_THROW_ON_ERROR);checkBlackBox($body['params']['phonenumber']==='0500000000'&&$body['params']['api_key']==='mock-key +&'&&str_starts_with($requests[0][0],'https://blackbox.net.ua/api?data='),'canonical GET');
checkBlackBox($mock->report(['phonenumber'=>'0500000000','type_track'=>1,'ttn'=>'00000001','last_name'=>'Fixture','cost'=>35.5]),'mock report');checkBlackBox($requests[1][0]==='https://blackbox.net.ua/api_v2'&&$requests[1][1]['method']==='add','POST fields');
try{$mock->report(['phonenumber'=>'invalid']);throw new RuntimeException('malformed report accepted');}catch(InvalidArgumentException $expected){checkBlackBox(count($requests)===2,'invalid report sends nothing');}
checkBlackBox(B::redirectTarget('https://blackbox.net.ua/api?data=fixture','https://evil.example/api',302,false)===null,'unsafe redirect');
echo "PASS: BlackBox documented envelope and mock transport.\n";
