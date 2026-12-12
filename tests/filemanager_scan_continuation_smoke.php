<?php
// Exercise the real read-only continuation endpoints, with synthetic DB rows.
// A database fixture intentionally exposes >512 columns and references after
// a large source-file boundary. Destructive checks are never relaxed.
$root = sys_get_temp_dir() . '/ccp-scan7-' . bin2hex(random_bytes(6));
foreach (['image/catalog/a', 'image/catalog/z/deep', 'catalog/view', 'catalog/controller', 'catalog/model', 'catalog/language', 'admin/view'] as $dir) mkdir($root . '/' . $dir, 0700, true);
define('DIR_IMAGE', $root . '/image/');
define('DIR_CATALOG', $root . '/catalog/');
define('DIR_APPLICATION', $root . '/admin/');
define('DB_PREFIX', 'oc_');
class Controller { public $db,$user,$request,$response,$language,$load,$log; }
if (!function_exists('utf8_strtolower')) { function utf8_strtolower($value) { return function_exists('mb_strtolower') ? mb_strtolower($value,'UTF-8') : strtolower($value); } }
require dirname(__DIR__) . '/upload/admin/controller/common/filemanager.php';
function scan7Check($condition,$message) { if (!$condition) throw new RuntimeException($message); echo "PASS $message\n"; }
class Scan7DB {
    public array $used = [], $values = [];
    function escape($s) { return addslashes($s); }
    function query($sql) {
        if (str_contains($sql,'information_schema.COLUMNS')) {
            if (str_contains($sql,'t.ENGINE')) return (object)['rows'=>[['TABLE_NAME'=>'oc_product','ENGINE'=>'InnoDB']]];
            $rows=[]; foreach ($this->values as $table=>$fields) foreach ($fields as $column=>$value) $rows[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$column];
            return (object)['rows'=>$rows];
        }
        if (str_starts_with($sql,'SELECT DISTINCT image')) {
            $rows=[];foreach ($this->used as $path) if(str_contains($sql,"'".$this->escape($path)."'")) $rows[]=['image'=>$path];
            return (object)['rows'=>$rows];
        }
        if (str_starts_with($sql,'SELECT COALESCE')) {
            if (!preg_match('/ FROM `([^`]+)`$/',$sql,$table)) throw new RuntimeException('Invalid fixture SQL');
            preg_match_all('/COALESCE\(SUM\(CASE WHEN (.*?) THEN 1 ELSE 0 END\),0\) AS ([ra]\d+)/s',$sql,$expressions,PREG_SET_ORDER);
            $row=[];foreach($expressions as $expression){
                $row[$expression[2]]=0;
                preg_match_all("/LOCATE\\('((?:\\\\.|[^'])*)', LOWER\\(`([^`]+)`\\)\\) > 0/",$expression[1],$terms,PREG_SET_ORDER);
                foreach($terms as $term){$value=$this->values[$table[1]][$term[2]]??'';if(str_contains(utf8_strtolower($value),stripslashes($term[1]))){$row[$expression[2]]=1;break;}}
            }
            return (object)['row'=>$row];
        }
        throw new RuntimeException('Unexpected fixture SQL: '.$sql);
    }
}
try {
    $db = new Scan7DB();
    // Put the few unmatched files in the first batch, all other paths are direct references.
    $names=['catalog/a/00-free.jpg','catalog/a/01-shared.jpg','catalog/a/02-late-db.jpg','catalog/a/03-late-source.jpg','catalog/a/04-admin-logo.webp','catalog/a/05-copy.jpg','catalog/z/deep/renamed-copy.png','catalog/a/06-encoded space.jpg'];
    foreach($names as $path) file_put_contents(DIR_IMAGE.$path,'fixture '.$path);
    file_put_contents(DIR_IMAGE.$names[5],'identical bytes');file_put_contents(DIR_IMAGE.$names[6],'identical bytes');
    for($i=0;$i<3607;$i++){
        $folder=$i%2?'a':'z/deep';$path=sprintf('catalog/%s/used-%04d.jpg',$folder,$i);
        file_put_contents(DIR_IMAGE.$path,'unique image '.$i);$db->used[]=$path;
    }
    for($i=0;$i<540;$i++)$db->values[sprintf('oc_extra_%04d',$i)]=['photo'=>''];
    $db->values['oc_extra_0539']['photo']='https://example.test/image/'.$names[2];
    $db->values['oc_product_description']=['description'=>'<img src="image/catalog/another/01-shared.jpg"><img src="image/catalog/a/06-encoded%20space.jpg">'];
    // More than the old 64 MiB ceiling, and a reference spanning a 1 MiB block boundary.
    $f=fopen(DIR_CATALOG.'view/large.js','wb'); ftruncate($f,70*1024*1024);fseek($f,65*1024*1024-7);fwrite($f,'image/'.$names[3]);fclose($f);
    file_put_contents(DIR_APPLICATION.'view/logo.twig','<img src="/image/'.$names[4].'">');
    $c = new ControllerCommonFileManager();$c->db=$db;
    $c->user=new class{public bool $allow=true;function hasPermission($a,$b){return $this->allow;}};
    $c->load=new class{function language($r){}};$c->language=new class{function get($key){return $key;}};
    $c->request=(object)['server'=>['REQUEST_METHOD'=>'POST'],'post'=>[]];
    $c->response=new class{public array $json=[];function addHeader($v){}function setOutput($v){$this->json=json_decode($v,true,512,JSON_THROW_ON_ERROR);}};
    $c->log=new class{function write($m){fwrite(STDERR,$m."\n");}};
    $call=function($method,$post)use($c){$c->request->post=$post;$c->{$method}();return $c->response->json;};
    $inv=$call('scanInventory',['directory'=>'']);
    scan7Check($inv['scan_revision']===7&&$inv['total']===3615&&$inv['recursive']&&!$inv['partial'],'Root inventory scans 3,615 images; protocol revision 7');
    scan7Check(isset($call('duplicates',['directory'=>''])['error']),'Obsolete duplicate route cannot report a misleading successful result');
    scan7Check(isset($call('unusedImages',['directory'=>''])['error']),'Obsolete root unused route cannot silently return 50 files');
    $all=array_column($inv['entries'],'path');$confirmed=[];$unknown=[];$calls=0;$sourcePages=0;$dbPages=0;$processed=0;
    foreach(array_chunk($all,50) as $paths){
        $remaining=$paths;$cursor=null;$ambiguous=[];$issues=[];
        do {
            $post=['directory'=>'','path'=>$remaining];if($cursor)$post['cursor']=$cursor;
            $result=$call('referenceScanPage',$post);$calls++;
            if(isset($result['error']))throw new RuntimeException('Unexpected scan error: '.$result['error']);
            if($result['phase']==='sources')$sourcePages++;if($result['phase']==='database')$dbPages++;
            $remaining=array_values(array_diff($remaining,$result['matched']));$ambiguous=array_merge($ambiguous,$result['ambiguous']);$issues=array_merge($issues,$result['issues']);$cursor=$result['next'];
            if($calls>1000)throw new RuntimeException('Cursor did not progress');
        }while($remaining&&$cursor);
        foreach($remaining as $path){if($issues||in_array($path,$ambiguous,true))$unknown[]=$path;else $confirmed[]=$path;}
        $processed+=count($paths);
    }
    $expected=[$names[0],$names[5],$names[6]];sort($expected);sort($confirmed);
    scan7Check($processed===3615&&$confirmed===$expected&&$unknown===[$names[1]],'No false unused result for late DB/source/admin/encoded reference; ambiguous basename separated');
    scan7Check($dbPages>=23&&$sourcePages>=9,'Continuation crosses >512 database columns and >64 MiB of source code');
    $a=$call('duplicateHashes',['directory'=>'','path'=>[$names[5]]]);$b=$call('duplicateHashes',['directory'=>'','path'=>[$names[6]]]);
    scan7Check($a['hashes'][0]['hash']===$b['hashes'][0]['hash'],'Exact cross-folder duplicate hashes match');
    $bad=$call('referenceScanPage',['directory'=>'a','path'=>[$names[6]]]);scan7Check(isset($bad['error']),'Nested folder scope blocks sibling paths');
    $first=$call('referenceScanPage',['directory'=>'','path'=>[$names[0]],'cursor'=>['phase'=>'sources','offset'=>0,'position'=>0,'signature'=>'']]);
    file_put_contents(DIR_CATALOG.'view/changed.php','changed');
    scan7Check(isset($call('referenceScanPage',['directory'=>'','path'=>[$names[0]],'cursor'=>$first['next']])['error']),'Changed source inventory cannot silently complete old cursor');
    $c->user->allow=false;scan7Check(isset($call('referenceScanPage',['directory'=>'','path'=>[$names[0]]])['error']),'Reference continuation requires permission');
    scan7Check(is_file(DIR_IMAGE.$names[0])&&is_file(DIR_IMAGE.$names[5])&&is_file(DIR_IMAGE.$names[6]),'No scan removes or moves files');
    echo "SCAN pages: $calls; database: $dbPages; sources: $sourcePages\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e){if($e->isLink()||!$e->isDir())unlink($e->getPathname());else rmdir($e->getPathname());}rmdir($root);
}
