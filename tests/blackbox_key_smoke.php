<?php
class Controller { public function __construct(private array $values) {} public function __get($key) { return $this->values[$key]; } }
require __DIR__ . '/../upload/admin/controller/setting/setting.php';
$n=0;
foreach (['valid','GET','wrong-token','array-token','no-access','no-modify','logged-out','no-token'] as $case) {
 $response=new class {public $status=200,$output='',$headers=[];function addHeader($v){$this->headers[]=$v;}function setStatusCode($v){$this->status=$v;}function setOutput($v){$this->output=$v;}};
 $user=new class($case) {function __construct(private $c){}function isLogged(){return $this->c!=='logged-out';}function hasPermission($t,$r){return !($this->c==='no-'.$t);}};
 $config=new class {function get($key){return 'synthetic-key-1234';}};
 $request=(object)['server'=>['REQUEST_METHOD'=>$case==='GET'?'GET':'POST'],'get'=>['user_token'=>$case==='wrong-token'?'wrong':($case==='array-token'?['token']:($case==='no-token'?'':'token'))]];
 $ctrl=new ControllerSettingSetting(['request'=>$request,'session'=>(object)['data'=>['user_token'=>'token']],'user'=>$user,'config'=>$config,'response'=>$response]);$ctrl->blackboxKey();
 $data=json_decode($response->output,true,512,JSON_THROW_ON_ERROR);
 if($case==='valid'){if($response->status!==200||$data['key']!=='synthetic-key-1234')throw new RuntimeException($case);}else{if($response->status!==403||isset($data['key']))throw new RuntimeException($case);}
 if(!in_array('Cache-Control: no-store, private, max-age=0',$response->headers,true))throw new RuntimeException('cache');$n++;
}
echo "PASS $n credential authorization cases\n";
