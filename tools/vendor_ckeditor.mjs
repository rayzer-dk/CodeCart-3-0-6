/** Stage the reviewed CKEditor GPL distribution, pinned by SHA-256. Build-time only. */
import {createHash} from 'node:crypto';
import {mkdir,readFile,writeFile,rename,unlink,mkdtemp,rm} from 'node:fs/promises';
import {join,resolve} from 'node:path';
import {tmpdir} from 'node:os';
import {execFileSync} from 'node:child_process';
const version='49.2.1';
const dir=resolve('upload/admin/view/javascript/editor/ckeditor5/v'+version);
const source='https://cdn.ckeditor.com/ckeditor5/'+version+'/';
const hashes={
 'ckeditor5.umd.js':'f298a88c44192ad53b3c513f8a8fabc43e5373f005e4c0722fbd1b9fea369689',
 'ckeditor5.css':'aca445eaf17264cb8b587434d99367197715c8cf3d203a9d979f5262013b4d46',
 'translations/ru.umd.js':'c41969f838ae20556d27ba73264bf51e5b96cf86a0eab41e6d81849f0b5c5a49',
 'translations/uk.umd.js':'cf7ac872c56f6beee9ce6c52dee9a35088864ed942aa798b523ba331c5f5f141',
 'translations/da.umd.js':'570891008bc9566d7922e1ce87b847039ae6d1d1a9edce15b2b17056cc414d3f',
 'translations/de.umd.js':'4776b8bfc108fcbf44d4ee6d35c2c35a9dcd1e0296033e3a0189afc7eb0fbc67',
 'translations/pl.umd.js':'8a264491dae3857bd54d7b7b7212f017bb34001472e2e2ccf4986930e812599d',
 'COPYING.GPL':'de124e5a899ae4074ebf5c0f790494178ab66d310606b86203d67a6f3ef45168',
 'LICENSE.md':'f2e8b78facd384d6acb226c3704f27424140f66cdf0e027ab32d837889233108'
};
const digest=bytes=>createHash('sha256').update(bytes).digest('hex');
await mkdir(join(dir,'translations'),{recursive:true});
let temp=null,npmArchive=null;
async function npmFile(name){
 if(!npmArchive){
   temp=await mkdtemp(join(tmpdir(),'codecart-ckeditor-'));
   const packed=JSON.parse(execFileSync('npm',['pack','ckeditor5@'+version,'--ignore-scripts','--json','--pack-destination',temp],{encoding:'utf8',timeout:120000}));
   if(packed.length!==1||packed[0].version!==version)throw new Error('Unexpected CKEditor npm package');
   npmArchive=join(temp,packed[0].filename);
 }
 for(const prefix of ['package/','package/dist/browser/','package/dist/']){
   try{
     const bytes=execFileSync('tar',['-xOf',npmArchive,prefix+name],{maxBuffer:10*1024*1024,stdio:['ignore','pipe','ignore']});
     if(digest(bytes)===hashes[name])return bytes;
   }catch{/* try next documented distribution location */}
 }
 return null;
}
try{
 for(const [name,hash] of Object.entries(hashes)){
   const out=join(dir,name);
   let bytes=null;
   try{const local=await readFile(out);if(digest(local)===hash)bytes=local;}catch{/* missing */}
   if(!bytes){
     try{
       const response=await fetch(source+name,{signal:AbortSignal.timeout(30000)});
       if(response.ok){const candidate=Buffer.from(await response.arrayBuffer());if(digest(candidate)===hash)bytes=candidate;}
     }catch{/* fall back to pinned npm distribution */}
   }
   if(!bytes)bytes=await npmFile(name);
   if(!bytes||digest(bytes)!==hash)throw new Error('CKEditor reviewed SHA-256 mismatch: '+name);
   const tmp=out+'.'+process.pid+'.tmp';
   try{await writeFile(tmp,bytes);await rename(tmp,out);}finally{await unlink(tmp).catch(()=>{});}
 }
 const manifest={version,source,sourceRepository:'https://github.com/ckeditor/ckeditor5/tree/v'+version,license:'GPL-2.0-or-later',files:hashes};
 await writeFile(join(dir,'SHA256.json'),JSON.stringify(manifest,null,2)+'\n');
 await writeFile(join(dir,'SOURCE.txt'),'CKEditor 5 '+version+' GPL distribution.\nCorresponding upstream source: https://github.com/ckeditor/ckeditor5/tree/v'+version+'\nBuild and license information: https://ckeditor.com/docs/ckeditor5/latest/getting-started/installation/self-hosted/quick-start.html\nSee COPYING.GPL and LICENSE.md.\n');
 console.log('Verified CKEditor '+version+': '+Object.keys(hashes).length+' pinned files');
}finally{if(temp)await rm(temp,{recursive:true,force:true});}
