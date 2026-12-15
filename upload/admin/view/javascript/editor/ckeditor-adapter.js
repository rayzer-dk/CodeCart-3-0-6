/* CodeCart native optional CKEditor 5 adapter. GPL-3.0-or-later. */
(function(window, document, $) {
    'use strict';
    if (!$ || window.CodeCartCKEditor) return;
    var base = 'view/javascript/editor/ckeditor5/v49.2.1/';
    var runtime = null;
    var instances = new WeakMap();
    var pending = new WeakSet();
    var locale = (document.documentElement.lang || 'en').toLowerCase().split('-')[0];
    if (['ru','uk','da','de','pl'].indexOf(locale) === -1) locale = 'en';
    function resource(tag, url) {
        return new Promise(function(resolve, reject) {
            var node = document.createElement(tag);
            var timer = window.setTimeout(function(){ node.remove(); reject(new Error('Editor resource timeout')); }, 15000);
            node.onload = function(){ window.clearTimeout(timer); resolve(); };
            node.onerror = function(){ window.clearTimeout(timer); node.remove(); reject(new Error('Editor resource unavailable')); };
            if (tag === 'script') { node.charset = 'UTF-8'; node.src = url; node.async = false; }
            else { node.rel = 'stylesheet'; node.href = url; }
            document.head.appendChild(node);
        });
    }
    function load() {
        if (!runtime) runtime = Promise.all([
            resource('link', base + 'ckeditor5.css'),
            resource('link', 'view/javascript/editor/ckeditor-theme.css?v=1'),
            resource('script', base + 'ckeditor5.umd.js')
        ]).then(function(){
            if (!window.CKEDITOR || !window.CKEDITOR.ClassicEditor || window.CKEDITOR_VERSION !== '49.2.1') throw new Error('CKEditor runtime/version mismatch');
            return locale === 'en' ? null : resource('script', base + 'translations/' + locale + '.umd.js').catch(function(){ locale = 'en'; });
        }).then(function(){ return window.CKEDITOR; });
        return runtime;
    }
    function imagePicker(editor) {
        var eventName = 'codecart:editor-image-selected';
        var ns = '.codecartCKImage';
        $('#modal-image').remove();
        $(document).off(eventName + ns);
        var token = new URLSearchParams(window.location.search).get('user_token') || '';
        var url = 'index.php?route=common/filemanager&user_token=' + encodeURIComponent(token) + '&select_event=' + encodeURIComponent(eventName);
        if (typeof window.codecartFileManagerDirectoryParam === 'function') url += window.codecartFileManagerDirectoryParam();
        $.get(url, function(html){
            var $modal = $('<div id="modal-image" class="modal" tabindex="-1"></div>').append(html).appendTo('body');
            $(document).one(eventName + ns, function(e, images){
                var item = images && images[0], src = item && (item.source || item.href);
                if (!src) return;
                try {
                    var parsed = new URL(src, document.baseURI);
                    if (['http:','https:'].indexOf(parsed.protocol) === -1 || parsed.username || parsed.password) return;
                    editor.execute('insertImage', {source: parsed.href});
                    editor.editing.view.focus();
                } catch (error) { console.warn('Image insertion failed', error); }
            });
            $modal.one('hidden.bs.modal', function(){ $(document).off(eventName + ns); $modal.remove(); });
            if (document.querySelector('.ck-fullscreen')) {
                $modal.css('z-index',10050).one('shown.bs.modal',function(){ $('.modal-backdrop').last().css('z-index',10040); });
            }
            $modal.modal('show');
        }).fail(function(xhr,status,error){ if(window.CodeCartAdmin && window.CodeCartAdmin.ajaxError) window.CodeCartAdmin.ajaxError(xhr,error); });
    }
    function config(CK) {
        var plugins = ['Essentials','Paragraph','Heading','Bold','Italic','Underline','Strikethrough','Subscript','Superscript','RemoveFormat','FontFamily','FontSize','FontColor','FontBackgroundColor','Alignment','Link','AutoLink','List','ListProperties','BlockQuote','Indent','IndentBlock','Image','ImageCaption','ImageStyle','ImageToolbar','ImageResize','ImageTextAlternative','LinkImage','Table','TableToolbar','TableProperties','TableCellProperties','TableColumnResize','TableCaption','HorizontalLine','SpecialCharacters','SpecialCharactersEssentials','SourceEditing','GeneralHtmlSupport','FindAndReplace','Fullscreen','PasteFromOffice','CodeBlock','Style','Bookmark'].map(function(name){ return CK[name]; }).filter(Boolean);
        class FileManager extends CK.Plugin {
            init() {
                var editor = this.editor;
                editor.ui.componentFactory.add('codecartImage', function(loc){
                    var view = new CK.ButtonView(loc);
                    var label = ({ru:'Менеджер изображений',uk:'Менеджер зображень',da:'Billedhåndtering',de:'Bildverwaltung',pl:'Menedżer obrazów'})[locale] || 'Image manager';
                    view.set({label:label,icon:CK.IconImageAssetManager || CK.IconImage || CK.IconImageUpload,withText:!(CK.IconImageAssetManager || CK.IconImage || CK.IconImageUpload),tooltip:true});
                    view.on('execute',function(){ imagePicker(editor); });
                    return view;
                });
            }
        }
        plugins.push(FileManager);
        return {
            licenseKey:'GPL',language:locale,plugins:plugins,
            toolbar:{items:['sourceEditing','|','undo','redo','|','heading','style','|','bold','italic','underline','strikethrough','subscript','superscript','removeFormat','|','fontFamily','fontSize','fontColor','fontBackgroundColor','|','codecartImage','alignment','bulletedList','numberedList','outdent','indent','|','link','insertTable','blockQuote','codeBlock','horizontalLine','specialCharacters','bookmark','findAndReplace','fullscreen'],shouldNotGroupWhenFull:false},
            heading:{options:[{model:'paragraph',title:'Paragraph',class:'ck-heading_paragraph'}].concat([1,2,3,4,5,6].map(function(n){return {model:'heading'+n,view:'h'+n,title:'Heading '+n,class:'ck-heading_heading'+n};}))},
            image:{resizeUnit:'%',resizeOptions:[{name:'resizeImage:original',value:null,label:'Original'},{name:'resizeImage:25',value:'25',label:'25%'},{name:'resizeImage:50',value:'50',label:'50%'},{name:'resizeImage:75',value:'75',label:'75%'}],toolbar:['imageTextAlternative','toggleImageCaption','|','imageStyle:inline','imageStyle:block','imageStyle:side','|','resizeImage','|','linkImage']},
            table:{contentToolbar:['tableColumn','tableRow','mergeTableCells','tableProperties','tableCellProperties','toggleTableCaption']},
            list:{properties:{styles:true,startIndex:true,reversed:true}},
            style:{definitions:[{name:'Lead',element:'p',classes:['lead']},{name:'Muted',element:'p',classes:['text-muted']},{name:'Info',element:'p',classes:['text-info']},{name:'Alert',element:'div',classes:['alert','alert-info']},{name:'Button',element:'a',classes:['btn','btn-primary']},{name:'Table',element:'table',classes:['table']},{name:'Striped table',element:'table',classes:['table','table-striped']}]},
            htmlSupport:{allow:[{name:/^(div|span|p|section|article|h[1-6]|a|i|b|strong|em|u|s|small|ul|ol|li|table|thead|tbody|tfoot|tr|th|td|img|figure|figcaption|blockquote|pre|code|hr|br|dl|dt|dd)$/,classes:true,styles:true,attributes:['id','title','lang','dir','role','aria-label','width','height','colspan','rowspan','target','rel','data-list-item-id']}],disallow:[{name:/./,attributes:[/^on/i,'srcdoc','formaction']},{name:/^(script|iframe|object|embed|form|input|button|svg|math|style)$/}]}
        };
    }
    function sync(element,state,force) {
        // Do not rewrite untouched descriptions just because CKEditor normalizes their model.
        var value = state.editor.getData();
        if (force || state.dirty || value !== state.normalized) {
            state.dirty = true;
            element.value = value;
        } else element.value = state.original;
        return element.value;
    }
    function shim() {
        if ($.fn.summernote && !$.fn.summernote.codecartCKShim) return;
        var fn = function(command,value) {
            if (command !== 'code') return this;
            var first = this.get(0);
            if (typeof value === 'undefined') {
                var current = first && instances.get(first);
                return current ? sync(first,current,false) : first ? first.value : '';
            }
            return this.each(function(){
                var current = instances.get(this);
                if (current) { current.editor.setData(String(value)); sync(this,current,true); }
                else this.value = String(value);
            });
        };
        fn.codecartCKShim = true;
        $.fn.summernote = fn;
    }
    function create(element,CK) {
        if (pending.has(element) || instances.has(element) || $(element).data('summernote') || element.tagName !== 'TEXTAREA' || (window.CodeCartEditorLoader && !window.CodeCartEditorLoader.eligible(element))) return Promise.resolve();
        pending.add(element);
        var original = element.value;
        return CK.ClassicEditor.create(element,config(CK)).then(function(editor){
            pending.delete(element);
            var state = {editor:editor,original:original,normalized:editor.getData(),dirty:false};
            instances.set(element,state);
            // ClassicEditor attaches its own form submit/submit() handler. It
            // calls this method dynamically, so preserve the original there too.
            var updateSource = editor.updateSourceElement.bind(editor);
            editor.updateSourceElement = function(value) {
                if (typeof value !== 'undefined') return updateSource(value);
                return sync(element,state,false);
            };
            element.value = original;
            element.setAttribute('data-ccp-ckeditor-ready','1');
            editor.model.document.on('change:data',function(){sync(element,state,false); $(element).trigger('summernote.change',[element.value]);});
            editor.on('destroy',function(){ instances.delete(element); element.removeAttribute('data-ccp-ckeditor-ready'); });
        }).catch(function(error){
            pending.delete(element);
            element.value = original;
            element.hidden = false;
            element.style.display = '';
            element.setAttribute('data-ccp-ckeditor-error','1');
            console.warn('CKEditor field could not initialize; original textarea retained.',error && (error.stack || error.message) || error);
        });
    }
    function init(root) {
        var nodes = Array.from((root || document).querySelectorAll('textarea[data-toggle="summernote"]')).filter(function(el){return !instances.has(el) && !pending.has(el) && !el.hasAttribute('data-ccp-ckeditor-error') && (!window.CodeCartEditorLoader || window.CodeCartEditorLoader.eligible(el));});
        if (!nodes.length) return Promise.resolve();
        // An explicitly loaded third-party Summernote stack takes precedence over replacement.
        if ($.fn.summernote && !$.fn.summernote.codecartCKShim) return Promise.reject(new Error('Existing Summernote plugin'));
        return load().then(function(CK){shim(); return nodes.reduce(function(chain,el){return chain.then(function(){return window.CodeCartEditorLoader ? window.CodeCartEditorLoader.enqueue(function(){return create(el,CK);}) : create(el,CK);});},Promise.resolve());});
    }
    document.addEventListener('submit',function(e){
        Array.from(e.target.elements || []).forEach(function(el){var state=instances.get(el);if(state)sync(el,state,false);});
    },true);
    window.CodeCartCKEditor = {init:init};
})(window,document,window.jQuery);
