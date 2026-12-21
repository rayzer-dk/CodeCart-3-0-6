const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../upload/catalog/view/javascript/codecart/web-vitals/collector.js'), 'utf8');
function harness(allowed = true, base = 'https://shop.example/', scope = 'product') {
    const captures = {}, winEvents = {}, docEvents = {}, calls = [];
    const document = {cookie: 'CCPCONSENT=' + encodeURIComponent(JSON.stringify({v:1,a:allowed?1:0})),
        currentScript:{getAttribute:()=>scope}, baseURI:base, visibilityState:'visible',
        addEventListener:(name, fn)=>{docEvents[name]=fn;}};
    const window={webVitals:{onLCP:fn=>{captures.LCP=fn;},onINP:fn=>{captures.INP=fn;},onCLS:fn=>{captures.CLS=fn;}},
        fetch:(url,opts)=>{calls.push({url,opts});return Promise.resolve({ok:true});},
        addEventListener:(name,fn)=>{winEvents[name]=fn;}};
    vm.runInNewContext(source,{window,document,URL,location:{origin:'https://shop.example'}});
    return {captures,winEvents,docEvents,document,calls};
}
for(const h of [harness(false),harness(true,'https://evil.example/'),harness(true,'https://shop.example/','checkout')]){
    assert.equal(Object.keys(h.captures).length,0);
    assert.equal(h.calls.length,0);
}
let h=harness();
h.captures.LCP({name:'LCP',value:1000,entries:[{url:'not sent'}]});
h.captures.LCP({name:'LCP',value:1500,id:'not sent'});
h.captures.CLS({name:'CLS',value:0});
h.captures.INP({name:'INP',value:-1});
h.docEvents.visibilitychange();
assert.equal(h.calls.length,0,'visible document cannot flush');
h.document.visibilityState='hidden';
h.docEvents.visibilitychange();
assert.equal(h.winEvents.pagehide,undefined,'never flush before the hidden library callbacks');
h.docEvents.visibilitychange();
assert.equal(h.calls.length,1);
assert.deepEqual(JSON.parse(h.calls[0].opts.body),{scope:'product',metrics:{LCP:1500,CLS:0}});
assert.equal(h.calls[0].opts.referrerPolicy,'no-referrer');
assert.equal(h.calls[0].opts.mode,'same-origin');
assert.equal(h.calls[0].opts.keepalive,true);
h.document.visibilityState='visible';
h.winEvents.pageshow({persisted:true});
h.captures.INP({name:'INP',value:200});
h.document.visibilityState='hidden';
h.docEvents.visibilitychange();
assert.equal(h.calls.length,2);
assert.deepEqual(JSON.parse(h.calls[1].opts.body),{scope:'product',metrics:{INP:200}});
h=harness();
h.captures.LCP({name:'LCP',value:1500});
h.document.cookie='CCPCONSENT='+encodeURIComponent(JSON.stringify({v:1,a:0}));
h.winEvents['codecart:consent']();
h.document.cookie='CCPCONSENT='+encodeURIComponent(JSON.stringify({v:1,a:1}));
h.document.visibilityState='hidden';
h.docEvents.visibilitychange();
assert.equal(h.calls.length,0,'revocation stops collection for the page');
h=harness();
h.captures.LCP({name:'LCP',value:1500});
h.document.cookie='';
h.document.visibilityState='hidden';
h.docEvents.visibilitychange();
assert.equal(h.calls.length,0,'reset stops send even without consent event');
console.log('PASS: consent, private scope, final metric values, no raw identifiers, single lifecycle delivery, BFCache and revocation');
