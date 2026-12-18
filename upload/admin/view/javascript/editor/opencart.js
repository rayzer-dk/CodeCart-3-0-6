(function(window, document) {
    'use strict';
    if (window.CodeCartEditorLoader) return;
    var scripts = Object.create(null), styles = Object.create(null);
    var VERSION = '3.0.6.1-editor12';
    var selector = '[data-toggle="summernote"]';
    var ckUnavailable = false, scheduled = false, running = false, again = false;
    var tail = Promise.resolve();
    function eligible(el) {
        if (!el || !el.isConnected) return false;
        for (var parent = el; parent && parent.nodeType === 1; parent = parent.parentElement) {
            if (parent.hidden || (parent.classList.contains('tab-pane') && !parent.classList.contains('active'))) return false;
        }
        return !!el.getClientRects().length && window.getComputedStyle(el).visibility !== 'hidden';
    }
    function candidates(root) {
        var list = Array.from((root || document).querySelectorAll(selector));
        if (root && root.matches && root.matches(selector)) list.unshift(root);
        return list.filter(eligible);
    }
    function enqueue(job) {
        var next = tail.then(function(){return new Promise(function(resolve){window.setTimeout(resolve,16);});}).then(job);
        tail = next.catch(function(error){console.warn('CodeCart editor task failed',error);});
        return next;
    }
    function key(url) {
        var resolved = new URL(url, document.baseURI);
        resolved.search = ''; resolved.hash = '';
        return resolved.href;
    }
    function versioned(url) { return url + (url.indexOf('?') < 0 ? '?' : '&') + 'v=' + VERSION; }
    function loadScript(src, test) {
        if (test && test()) return Promise.resolve();
        var id = key(src);
        if (scripts[id]) return scripts[id];
        scripts[id] = new Promise(function(resolve,reject){
            var existing = Array.from(document.scripts).find(function(node){return node.src && key(node.src) === id;});
            var node = existing || document.createElement('script');
            var timeout = window.setTimeout(function(){finish(new Error('Editor script timeout: '+src));},15000);
            function finish(error) {
                window.clearTimeout(timeout);
                node.removeEventListener('load',loaded);node.removeEventListener('error',failed);
                if(error){if(!existing)node.remove();reject(error);}else resolve();
            }
            function loaded(){
                if(test && !test()){finish(new Error('Editor script did not expose its API: '+src));return;}
                node.dataset.ccpLoaded='1';finish();
            }
            function failed(){finish(new Error('Unable to load '+src));}
            if(existing && (existing.dataset.ccpLoaded==='1' || (test && test()))) {finish();return;}
            // Parser-inserted scripts have completed once DOMContentLoaded fires.
            if(existing && document.readyState==='complete' && !test){finish();return;}
            node.addEventListener('load',loaded);node.addEventListener('error',failed);
            if(!existing){node.src=versioned(src);node.async=false;document.head.appendChild(node);}
        }).catch(function(error){delete scripts[id];throw error;});
        return scripts[id];
    }
    function loadStyle(href) {
        var id = key(href);
        if(styles[id])return styles[id];
        styles[id]=new Promise(function(resolve,reject){
            var existing=Array.from(document.querySelectorAll('link[rel="stylesheet"]')).find(function(node){return node.href && key(node.href)===id;});
            var link=existing||document.createElement('link');
            if(existing && existing.sheet){resolve();return;}
            var timer=window.setTimeout(function(){finish(new Error('Editor stylesheet timeout: '+href));},15000);
            function finish(error){window.clearTimeout(timer);link.removeEventListener('load',loaded);link.removeEventListener('error',failed);if(error){if(!existing)link.remove();reject(error);}else resolve();}
            function loaded(){finish();}function failed(){finish(new Error('Unable to load '+href));}
            link.addEventListener('load',loaded);link.addEventListener('error',failed);
            if(!existing){link.rel='stylesheet';link.href=versioned(href);document.head.appendChild(link);}
        }).catch(function(error){delete styles[id];throw error;});
        return styles[id];
    }
    function loadCodeMirror(){
        return Promise.all([loadStyle('view/javascript/codemirror/lib/codemirror.css'),
            loadScript('view/javascript/codemirror/lib/codemirror.js',function(){return !!window.CodeMirror;})])
            .then(function(){return loadScript('view/javascript/codemirror/lib/xml.js',function(){return !!(window.CodeMirror && window.CodeMirror.modes && window.CodeMirror.modes.xml);});});
    }
    function initSummernote(){
        if(!candidates(document).length)return Promise.resolve();
        return Promise.all([loadStyle('view/stylesheet/codecart-editor.css?v=2.3.23'),loadStyle('view/javascript/summernote/summernote.min.css'),loadScript('view/javascript/summernote/summernote.min.js',function(){return !!(window.jQuery && window.jQuery.fn.summernote && !window.jQuery.fn.summernote.codecartCKShim);})])
            .then(function(){return loadScript('view/javascript/summernote/summernote-image-attributes.js?v=2.3.24',function(){return !!(window.jQuery && window.jQuery.summernote && window.jQuery.summernote.plugins && window.jQuery.summernote.plugins.imageAttributes);});})
            .then(function(){return loadScript('view/javascript/summernote/opencart.js?v=2.3.25',function(){return typeof window.CodeCartSummernoteInit==='function';});})
            .then(function(){return window.CodeCartSummernoteInit(document);});
    }
    function initialize(){
        scheduled=false;
        if(running){again=true;return;}
        if(!candidates(document).length)return;
        running=true;
        var useCK=document.documentElement.getAttribute('data-ccp-editor')==='ckeditor5' && !ckUnavailable;
        var job=useCK ? loadScript('view/javascript/editor/ckeditor-adapter.js',function(){return !!window.CodeCartCKEditor;})
            .then(function(){return window.CodeCartCKEditor.init(document);})
            .catch(function(error){ckUnavailable=true;console.warn('CodeCart CKEditor unavailable; using Summernote.',error);return initSummernote();}) : initSummernote();
        job.catch(function(error){console.error('CodeCart editor initialization failed.',error);}).finally(function(){running=false;if(again){again=false;request();}});
    }
    function request(){
        if(scheduled)return;
        scheduled=true;window.setTimeout(initialize,0);
    }
    window.CodeCartEditorLoader={eligible:eligible,candidates:candidates,enqueue:enqueue,loadCodeMirror:loadCodeMirror,loadStyle:loadStyle,request:request};
    function ready(){
        request();
        if(window.jQuery)window.jQuery(document).on('shown.bs.tab.codecartEditors shown.bs.collapse.codecartEditors shown.bs.modal.codecartEditors',request);
        document.addEventListener('focusin',function(e){if(e.target.matches && e.target.matches(selector))request();});
        new MutationObserver(function(mutations){
            for(var i=0;i<mutations.length;i++){
                for(var j=0;j<mutations[i].addedNodes.length;j++){
                    var node=mutations[i].addedNodes[j];
                    if(node.nodeType===1 && ((node.matches && node.matches(selector)) || (node.querySelector && node.querySelector(selector)))){request();return;}
                }
            }
        }).observe(document.documentElement,{childList:true,subtree:true});
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready,{once:true});else ready();
})(window,document);
