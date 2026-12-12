<?php
// Exercise the real read-only continuation endpoints, with synthetic DB rows.
// A database fixture intentionally exposes >512 columns and references after
// a large source-file boundary. Destructive checks are never relaxed.
$root = sys_get_temp_dir() . '/ccp-scan7-' . bin2hex(random_bytes(6));
foreach (['image/catalog/a', 'image/catalog/z/deep', 'catalog/view', 'catalog/controller', 'catalog/model', 'catalog/language', 'admin/view', 'storage'] as $dir) mkdir($root . '/' . $dir, 0700, true);
define('DIR_IMAGE', $root . '/image/');
define('DIR_CATALOG', $root . '/catalog/');
define('DIR_APPLICATION', $root . '/admin/');
define('DB_PREFIX', 'oc_');
define('DIR_STORAGE',$root.'/storage/');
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
    scan7Check(!method_exists($c,'visualSignatures'),'Perceptual search endpoint removed');
    $inv=$call('scanInventory',['directory'=>'']);
    scan7Check($inv['scan_revision']===11&&$inv['total']===3615&&$inv['recursive']&&!$inv['partial'],'Root inventory scans 3,615 images; protocol revision 11');
    scan7Check(isset($call('duplicates',['directory'=>''])['error']),'Obsolete duplicate route cannot report a misleading successful result');
    scan7Check(isset($call('unusedImages',['directory'=>''])['error']),'Obsolete root unused route cannot silently return 50 files');
    $all=array_column($inv['entries'],'path');$confirmed=[];$unknown=[];$calls=0;$sourcePages=0;$dbPages=0;$processed=0;
    foreach(array_chunk($all,100) as $paths){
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
    scan7Check($dbPages>=23&&$sourcePages>=5,'Continuation crosses >512 database columns and >64 MiB of source code');
    $a=$call('duplicateHashes',['directory'=>'','path'=>[$names[5]]]);$b=$call('duplicateHashes',['directory'=>'','path'=>[$names[6]]]);
    scan7Check($a['hashes'][0]['hash']===$b['hashes'][0]['hash'],'Exact cross-folder duplicate hashes match');
    $bad=$call('referenceScanPage',['directory'=>'a','path'=>[$names[6]]]);scan7Check(isset($bad['error']),'Nested folder scope blocks sibling paths');
    $first=$call('referenceScanPage',['directory'=>'','path'=>[$names[0]],'cursor'=>['phase'=>'sources','offset'=>0,'position'=>0,'signature'=>'']]);
    // A reference appears in a previously scanned file, and a new file changes sort order.
    file_put_contents(DIR_APPLICATION.'view/logo.twig','<img src="/image/'.$names[0].'">');
    file_put_contents(DIR_CATALOG.'view/changed.php','changed');
    $restart=$call('referenceScanPage',['directory'=>'','path'=>[$names[0]],'cursor'=>$first['next']]);
    scan7Check(($restart['source_restart']??false)===true&&$restart['next']['offset']===0&&$restart['next']['position']===0,'Changed source plan restarts at zero rather than skipping earlier files');
    $continued=$call('referenceScanPage',['directory'=>'','path'=>[$names[0]],'cursor'=>$restart['next']]);
    scan7Check(in_array($names[0],$continued['matched'],true)&&$continued['next']===null,'Restart detects newly added reference in previously scanned source');
    file_put_contents(DIR_APPLICATION.'view/logo.twig','<img src="/image/'.$names[4].'">');
    unlink(DIR_CATALOG.'view/changed.php');
    $removed=$call('referenceScanPage',['directory'=>'','path'=>[$names[0]],'cursor'=>$restart['next']]);
    scan7Check(($removed['source_restart']??false)===true&&$removed['next']['offset']===0,'Removed source also restarts without falsely completing');
    scan7Check(is_file(DIR_IMAGE.$names[0])&&is_file(DIR_IMAGE.$names[5])&&is_file(DIR_IMAGE.$names[6]),'No scan removes or moves files');
    $before=hash_file('sha256',DIR_IMAGE.$names[0]);
    $moved=$call('trash',['action'=>'put_batch','path'=>[$names[0],$names[5],$names[1],$names[2],$names[3],$names[4],$db->used[0],'catalog/../escape.jpg']]);
    $byPath=array_column($moved['results']??[],'status','path');
    scan7Check(($byPath[$names[0]]??'')==='moved'&&($byPath[$names[5]]??'')==='moved','Multiple independently rechecked unused files moved to trash');
    scan7Check($byPath[$names[1]]==='ambiguous'&&$byPath[$names[2]]==='used'&&$byPath[$names[3]]==='used'&&$byPath[$names[4]]==='used'&&$byPath[$db->used[0]]==='used'&&$byPath['catalog/../escape.jpg']==='invalid','Known, ambiguous and invalid paths remain blocked');
    scan7Check(!is_file(DIR_IMAGE.$names[0])&&!is_file(DIR_IMAGE.$names[5])&&is_file(DIR_IMAGE.$names[6])&&is_file(DIR_IMAGE.$names[1]),'Only authorized originals moved; remaining duplicate preserved');
    $items=$call('trash',['action'=>'list'])['items'];$ids=array_column($items,'id','path');
    scan7Check(count($items)===2,'Both moved files listed in recoverable trash');
    file_put_contents(DIR_IMAGE.$names[0],'conflict');
    scan7Check(isset($call('trash',['action'=>'restore','id'=>$ids[$names[0]]])['error'])&&file_get_contents(DIR_IMAGE.$names[0])==='conflict','Restore refuses to overwrite a replacement');
    unlink(DIR_IMAGE.$names[0]);
    scan7Check(isset($call('trash',['action'=>'restore','id'=>$ids[$names[0]]])['success'])&&hash_file('sha256',DIR_IMAGE.$names[0])===$before,'Restore preserves original path, name and bytes');
    if(@symlink(DIR_CATALOG.'view',DIR_CATALOG.'view/alias')) {
        $blocked=$call('trash',['action'=>'put_batch','path'=>[$names[0]]]);
        scan7Check(($blocked['results'][0]['status']??'')==='incomplete'&&is_file(DIR_IMAGE.$names[0]),'Incomplete audit never moves a file');
        unlink(DIR_CATALOG.'view/alias');
    }
    // Preview only actual raster content, never arbitrary or archived active files.
    $savedResponse=$c->response;
    $c->response=new class {public array $headers=[];public string $body='';function addHeader($v){$this->headers[]=$v;}function setOutput($v){$this->body=$v;}};
    $preview=function(array $get)use($c){$c->request->get=$get;$c->request->server['REQUEST_METHOD']='GET';$c->response->headers=[];$c->response->body='';$c->scanThumbnail();return $c->response;};
    $r=$preview(['path'=>'catalog/../escape.jpg']);scan7Check($r->body===''&&in_array('HTTP/1.1 404 Not Found',$r->headers,true),'Preview refuses traversal');
    if(function_exists('imagecreatetruecolor')&&function_exists('imagejpeg')){
        $raster=DIR_IMAGE.'catalog/a/preview.png';$im=imagecreatetruecolor(120,80);imagepng($im,$raster);
        $r=$preview(['path'=>'catalog/a/preview.png']);$info=getimagesizefromstring($r->body);
        scan7Check($info&&$info[0]===64&&$info[1]===43&&$info['mime']==='image/jpeg','Live preview is bounded raster thumbnail');
        $trashRoot=DIR_STORAGE.'codecart/image_trash';
        $id=(new ReflectionMethod($c,'trashPut'))->invoke($c,$trashRoot,realpath(DIR_IMAGE.'catalog'),'catalog/a/preview.png');
        $r=$preview(['id'=>$id]);scan7Check(str_starts_with($r->body,chr(255).chr(216)),'Archived preview generated without public storage URL');
        $c->user->allow=false;$r=$preview(['id'=>$id]);scan7Check($r->body==='','Archived preview requires permission');$c->user->allow=true;
    }
    $c->response=$savedResponse;$c->request->server['REQUEST_METHOD']='POST';
    $c->user->allow=false;scan7Check(isset($call('referenceScanPage',['directory'=>'','path'=>[$names[0]]])['error']),'Reference continuation requires permission');
    scan7Check(isset($call('trash',['action'=>'put_batch','path'=>[$names[0]]])['error'])&&is_file(DIR_IMAGE.$names[0]),'Bulk move requires modify permission');
    echo "SCAN pages: $calls; database: $dbPages; sources: $sourcePages\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e){if($e->isLink()||!$e->isDir())unlink($e->getPathname());else rmdir($e->getPathname());}rmdir($root);
}
