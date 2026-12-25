const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(path.join(__dirname,'../upload/admin/view/template/marketplace/installer.twig'),'utf8');
const fragment=fs.readFileSync(path.join(__dirname,'../upload/admin/view/template/marketplace/installer_history.twig'),'utf8');
assert.ok(source.startsWith('{{ header }}{{ column_left }}\n<div id="content">\n<style>'),'native sidebar sibling preserved');
assert.match(fragment,/table-bordered cc-history-table/);assert.match(fragment,/<colgroup>/);assert.match(source,/table-layout:fixed/);
assert.match(source,/id="history-search-submit"[^>]*|type="submit" form="installer-history-search-form"/);
assert.match(source,/id="installer-history-search-form" method="get"/);
assert.match(source,/history-search-clear\[hidden\]/);
const start=source.indexOf('var historyRequest = null;'),end=source.indexOf("$('#button-upload').on('click'",start);
const script=source.slice(start,end).replace('{{ history_page }}','1').replace("{{ history_sort|escape('js') }}",'date_added').replace("{{ history_order|escape('js') }}",'DESC').replace(/\{\{[^}]+\}\}/g,'fixture');
const nodes=new Map(),pending=new Map(),requests=[],navigations=[],replacements=[];let timer=0;
function $(sel){if(!nodes.has(sel))nodes.set(sel,{value:'',checked:false,attributes:{},handlers:{},on(e,d,f){this.handlers[e]=f||d;return this;},attr(k,v){if(arguments.length===1)return this.attributes[k];this.attributes[k]=v;return this;},text(v){this.textValue=v;return this;},html(v){this.htmlValue=v;return this;},val(v){if(arguments.length){this.value=v;return this;}return this.value;},prop(k,v){if(arguments.length===2){this[k]=v;return this;}return this[k];},focus(){this.focused=true;return this;},removeClass(){return this;},addClass(){return this;}});return nodes.get(sel);}
class XHR{constructor(){requests.push(this);this.status=200;}open(method,url){this.url=url;}send(){}abort(){this.aborted=true;this.onabort();}succeed(v){this.responseText=JSON.stringify(v);this.onload();}}
class Parser{parseFromString(s){let v=JSON.parse(s);return{querySelector(sel){return sel==='[data-history-page]'&&v.marker?{getAttribute(k){return v[k];}}:(sel==='#history'&&v.full||sel==='[data-history-fragment]'&&v.partial)?{innerHTML:v.content}:null;}};}}
const context=vm.createContext({$,XMLHttpRequest:XHR,DOMParser:Parser,URL,window:{location:{href:'https://fixture.local/admin/index.php?route=marketplace/installer',assign(url){navigations.push(url);}},history:{replaceState(a,b,url){replacements.push(url);}}},setTimeout(fn){pending.set(++timer,fn);return timer;},clearTimeout(i){pending.delete(i);}});
vm.runInContext(script,context);
const filter=$('#history-filename'),archive=$('#history-include-archived'),clear=$('#history-search-clear');
function flush(){let a=[...pending.values()];pending.clear();a.forEach(fn=>fn());}
function data(){return Object.fromEntries(new URL(requests.at(-1).url).searchParams);}
function result(page='1',full=false,sort='date_added',order='DESC'){return{marker:true,[full?'full':'partial']:true,content:'result-only','data-history-page':page,'data-history-sort':sort,'data-history-order':order,'data-history-archived-count':'2'};}
assert.equal(requests.length,0);
filter.val('T');filter.handlers['input search']();assert.equal(clear.hidden,false);
filter.val('tran');filter.handlers['input search']();assert.equal(requests.length,0);flush();
assert.equal(data().route,'marketplace/installer');assert.equal(data().history_fragment,'1');assert.equal(data().filter_filename,'tran');
filter.val('Translate');filter.handlers['input search']();assert.equal(requests[0].aborted,true);flush();
requests[0].succeed(result());assert.equal($('#history').htmlValue,undefined);
requests[1].succeed(result());assert.equal($('#history-archived-count').textValue,'2');assert.equal(archive.disabled,false);assert.equal($('#history').htmlValue,'result-only');assert.equal($('#history').attributes['aria-busy'],'false');
archive.checked=true;archive.handlers.change();assert.equal(data().include_archived,'1');requests.at(-1).succeed(result('1',true));assert.equal($('#history').htmlValue,'result-only');
const click=$('#history').handlers.click;
let prevented=false;
const ev={preventDefault(){prevented=true;}};
click.call({getAttribute(x){return x==='data-history-sort-key'?'filename':'ASC';}},ev);
assert.ok(prevented);assert.equal(data().sort,'filename');assert.equal(data().order,'ASC');assert.equal(data().filter_filename,'Translate');
requests.at(-1).succeed(result('1',false,'filename','ASC'));
assert.equal(new URL(replacements.at(-1)).searchParams.get('sort'),'filename');
click.call({href:'https://fixture.local/index.php?page=2',getAttribute(){return null;}},ev);assert.equal(data().page,'2');
requests.at(-1).succeed(result('2',false,'filename','ASC'));
clear.handlers.click();assert.equal(data().filter_filename,'');assert.equal(clear.hidden,true);
const before=requests.length;requests.at(-1).ontimeout();assert.equal(navigations.length,0);assert.equal(requests.length,before,'timeout must not double the server load');
filter.val('a&b_日本');filter.handlers['input search']();flush();assert.equal(requests.length,before);
let submitted=false;$('#installer-history-search-form').handlers.submit({preventDefault(){submitted=true;}});assert.equal(submitted,false,'native GET fallback');
clear.handlers.click();const fallback=new URL(navigations.at(-1));assert.equal(fallback.searchParams.get('route'),'marketplace/installer');assert.equal(fallback.searchParams.get('history_fragment'),null);
console.log('PASS compact layout, native fallback, single dynamic request, sorting/pagination fragment, stale cancellation, archive count, no duplicate request on timeout');
