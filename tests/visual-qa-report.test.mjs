import test from 'node:test';
import assert from 'node:assert/strict';
import {mkdtemp,mkdir,writeFile,readFile,rm} from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import {createRequire} from 'node:module';
import {assess,comparePng,makeReport,checkInstallerCoverage} from '../tools/visual-qa-report.mjs';
const {PNG}=createRequire(import.meta.url)('pngjs');
const state=(metrics={})=>({status:'captured',metrics:{overflow:0,brokenImages:0,accessibilityChecked:true,accessibility:[],...metrics}});
const png=(r,g,b)=>{const p=new PNG({width:8,height:8});for(let i=0;i<p.data.length;i+=4)p.data.set([r,g,b,255],i);return PNG.sync.write(p);};
test('new overflow and broken images fail; existing defects remain visible for review',()=>{
  assert.equal(assess(state(),state({overflow:32,brokenImages:1})).failures.length,2);
  assert.equal(assess(state({overflow:32}),state({overflow:32})).failures.length,0);
  assert.equal(assess(state({overflow:32}),state({overflow:32})).reviews.length,1);
});
test('missing or failed screenshot evidence fails',()=>{assert.equal(assess(state(),null).failures.length,1);assert.equal(assess(null,state()).failures.length,1);});
test('new serious axe targets fail but pre-existing target appears for review',()=>{
  const issue={id:'button-name',impact:'serious',nodes:['#a']};
  assert.equal(assess(state(),state({accessibility:[issue]})).failures.length,1);
  assert.equal(assess(state({accessibility:[issue]}),state({accessibility:[issue]})).failures.length,0);
});
test('image comparison returns zero for identical image and full diff for solid color change',()=>{
  const a=png(0,0,0),b=png(255,255,255);
  assert.equal(comparePng(a,a).percentage,0);assert.equal(comparePng(a,b).percentage,100);
});
test('HTML report preserves image evidence and does not block design-only change',async()=>{
  const root=await mkdtemp(path.join(os.tmpdir(),'cc-visual-'));
  try {for(const [folder,p] of [['reference',png(0,0,0)],['candidate',png(255,255,255)]]){
    await mkdir(path.join(root,folder,'desktop'),{recursive:true});await writeFile(path.join(root,folder,'desktop/home.png'),p);
    await writeFile(path.join(root,folder,'manifest.json'),JSON.stringify({version:1,source:folder,profiles:['desktop'],errors:[],pages:[{...state(),profile:'desktop',name:'home',file:'desktop/home.png'}]}));
  }
  assert.equal(await makeReport(root),0);assert.match(await readFile(path.join(root,'index.html'),'utf8'),/100\.00% changed pixels/);
  }finally{await rm(root,{recursive:true,force:true});}
});

test('captured screenshot cannot silently skip required metrics or change axe coverage',()=>{
  assert.equal(assess(state(),{status:'captured'}).failures.length,1);
  assert.equal(assess(state(),state({accessibilityChecked:false})).failures.length,1);
});

test('installer coverage requires every step even when both manifests omit one',()=>{
  const names=['license','requirements','requirements-bottom','configuration','account-fields','invalid-port','complete'];
  const m={phase:'shop',profiles:['chromium-320','chromium-1366'],pages:[]};
  for (const profile of m.profiles) for (const name of names) m.pages.push({profile,name:'installer-'+name});
  m.pages.push({profile:'chromium-1366',name:'installer-db-connection-error'}, ...['uk','ru'].map(lang=>({profile:'chromium-320',name:'installer-requirements-'+lang})));
  assert.deepEqual(checkInstallerCoverage(m),[]);
  m.pages=m.pages.filter(p=>p.name!=='installer-complete');
  assert.equal(checkInstallerCoverage(m).length,2);
  m.phase='installer';
  assert.equal(checkInstallerCoverage(m).length,3);
});

test('required geometry fails the candidate even when the baseline has the same defect',()=>{
  const geometry=[{id:'manager-header',pass:false,detail:{gap:1}}];
  const a={...state({viewport:360,geometry}),name:'admin-product-image-manager'};
  assert.equal(assess(a,a).failures.length,1);
  assert.match(assess(a,a).failures[0],/Geometry: manager-header/);
  const fixed={...a,metrics:{...a.metrics,geometry:[{id:'manager-header',pass:true}]}};
  assert.equal(assess(a,fixed).failures.length,0);
  assert.equal(assess(a,{...a,metrics:{...a.metrics,geometry:[]}}).failures.length,1);
});

test('repaired audited surfaces cannot silently retain serious accessibility findings',()=>{
  const issue={id:'color-contrast',impact:'serious',nodes:['.cc-state.ok']};
  const old=state({accessibility:[issue]});
  for (const name of ['installer-requirements','admin-language-en','admin-orders','admin-product-edit']) {
    const geometry=name==='admin-language-en'?[{id:'search-reduced-motion',pass:true},{id:'palette-dashboard',pass:true}]:[];
    const reference={...old,name,metrics:{...old.metrics,geometry}};
    const fixed={...state({geometry}),name};
    assert.match(assess(reference,reference).failures[0],/Retained serious accessibility finding/);
    assert.deepEqual(assess(reference,fixed).failures,[]);
  }
  assert.equal(assess({...old,name:'store-home'},{...old,name:'store-home'}).failures.length,0);
});

test('dashboard must preserve a readable static search hint in reduced-motion captures',()=>{
  const metrics={viewport:1366,geometry:[{id:'search-reduced-motion',pass:false}]};
  const page={...state(metrics),name:'admin-dashboard'};
  assert.match(assess(page,page).failures[0],/Geometry: search-reduced-motion/);
  const fixed={...page,metrics:{...page.metrics,geometry:[{id:'search-reduced-motion',pass:true},{id:'palette-dashboard',pass:true}]}};
  assert.deepEqual(assess(page,fixed).failures,[]);
});


test('palette contracts reject saturated or unreadable candidate surfaces even when both builds match',()=>{
  const page={...state({viewport:1366,geometry:[{id:'search-reduced-motion',pass:true},{id:'palette-dashboard',pass:false}]}),name:'admin-dark-dashboard'};
  assert.match(assess(page,page).failures[0],/Geometry: palette-dashboard/);
  const list={...state({viewport:1366,geometry:[{id:'palette-row-actions',pass:false}]}),name:'admin-products'};
  assert.match(assess(list,list).failures[0],/Geometry: palette-row-actions/);
});
