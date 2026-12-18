(function($) {
    'use strict';

    if (!$ || !$.fn || !$.fn.summernote) {
        return;
    }

    if (window.CodeCartSummernoteInit) return;
    var languageLoads = {};
    var pending = new WeakSet();
    var originalSummernote = $.fn.summernote;

    function loadLanguage(lang) {
        if (!lang || lang === 'en-US' || ($.summernote.lang && $.summernote.lang[lang])) {
            return $.Deferred().resolve().promise();
        }
        if (!languageLoads[lang]) {
            languageLoads[lang] = $.getScript('view/javascript/summernote/lang/summernote-' + encodeURIComponent(lang) + '.min.js?v=2.3.24');
        }
        return languageLoads[lang];
    }

    function isDeferredTab(element) {
        if (window.CodeCartEditorLoader) return !window.CodeCartEditorLoader.eligible(element);
        return !element.isConnected || !element.getClientRects().length || $(element).parents('.tab-pane').filter(function(){return !$(this).hasClass('active');}).length > 0;
    }

    function openImageManager(element) {
        var eventName = 'codecart:editor-image-selected';
        $('#modal-image').remove();
        $(document).off(eventName + '.summernote').one(eventName + '.summernote', function(e, images) {
            var item = images && images.length ? images[0] : null;
            var source = item && (item.source || item.href);
            if (source) {
                $(element).summernote('insertImage', source);
            }
        });
        $.get('index.php?route=common/filemanager&user_token=' + encodeURIComponent(getURLVar('user_token')) + '&select_event=' + encodeURIComponent(eventName) + (typeof codecartFileManagerDirectoryParam === 'function' ? codecartFileManagerDirectoryParam() : ''), function(html) {
            $('body').append('<div id="modal-image" class="modal">' + html + '</div>');
            $('#modal-image').modal('show');
        });
    }

    function showImageSpacing(context) {
        var image = context.invoke('editor.restoreTarget');
        if (!image || image.tagName !== 'IMG') {
            return;
        }

        var ui = $.summernote.ui;
        var labels = window.CodeCartI18n || {};
        var $body = $('<div>');
        var fields = [
            { sides: ['marginLeft', 'marginRight'], label: labels.ui_image_spacing_horizontal || 'Horizontal spacing (px)' },
            { sides: ['marginTop', 'marginBottom'], label: labels.ui_image_spacing_vertical || 'Vertical spacing (px)' }
        ];
        fields.forEach(function(field) {
            var left = image.style[field.sides[0]];
            var right = image.style[field.sides[1]];
            field.initial = left === right && /^\d+px$/.test(left) ? left.slice(0, -2) : '';
            field.input = $('<input type="number" class="form-control" min="0" max="200" step="1">').val(field.initial);
            $('<label class="form-group" style="display:block">').text(field.label).append(field.input).appendTo($body);
        });
        var $apply = $('<button type="button" class="btn btn-primary">').text(labels.ui_save || 'Save');
        var $dialog = ui.dialog({
            title: labels.ui_image_spacing || 'Image spacing',
            body: ''
        }).render().appendTo(document.body);
        $dialog.find('.modal-body').append($body);
        $dialog.find('.modal-content').append($('<div class="modal-footer">').append($apply));

        ui.onDialogShown($dialog, function() { fields[0].input.trigger('focus'); });
        ui.onDialogHidden($dialog, function() { $dialog.remove(); });
        $apply.on('click', function() {
            var invalid = fields.find(function(field) { return !field.input[0].checkValidity(); });
            if (invalid) {
                invalid.input[0].reportValidity();
                return;
            }

            context.invoke('editor.beforeCommand');
            fields.forEach(function(field) {
                var value = field.input.val();
                if (value === field.initial) {
                    return;
                }
                field.sides.forEach(function(side) {
                    image.style[side] = value === '' ? '' : Number(value) + 'px';
                });
            });
            context.invoke('editor.afterCommand');
            ui.hideDialog($dialog);
        });
        ui.showDialog($dialog);
    }

    var codeMirrorThemes = ['default', '3024-day', '3024-night', 'abcdef', 'ambiance', 'ambiance-mobile', 'base16-dark', 'base16-light', 'bespin', 'blackboard', 'cobalt', 'colorforth', 'dracula', 'eclipse', 'elegant', 'erlang-dark', 'hopscotch', 'icecoder', 'isotope', 'lesser-dark', 'liquibyte', 'material', 'mbo', 'mdn-like', 'midnight', 'monokai', 'neat', 'neo', 'night', 'paraiso-dark', 'paraiso-light', 'pastel-on-dark', 'railscasts', 'rubyblue', 'seti', 'solarized', 'the-matrix', 'tomorrow-night-bright', 'tomorrow-night-eighties', 'ttcn', 'twilight', 'vibrant-ink', 'xq-dark', 'xq-light', 'yeti', 'zenburn'];

    function getCodeMirrorTheme() {
        var theme = 'default';
        try {
            var saved = window.localStorage ? window.localStorage.getItem('codecart_codemirror_theme') : '';
            if (saved && codeMirrorThemes.indexOf(saved) !== -1) {
                theme = saved;
            }
        } catch (e) {}
        return theme;
    }

    // Theme CSS must be ready before CodeMirror measures its gutters.
    var themeStyles = Object.create(null);
    function ensureCodeMirrorThemeCss(theme) {
        if (codeMirrorThemes.indexOf(theme) === -1 || theme === 'default') return Promise.resolve();
        var href = 'view/javascript/codemirror/theme/' + encodeURIComponent(theme) + '.css?v=5.65.21';
        if (window.CodeCartEditorLoader && window.CodeCartEditorLoader.loadStyle) {
            return window.CodeCartEditorLoader.loadStyle(href);
        }
        if (themeStyles[theme]) return themeStyles[theme];
        themeStyles[theme] = new Promise(function(resolve,reject){
            var link=document.createElement('link'),timer;
            function finish(error){window.clearTimeout(timer);link.onload=link.onerror=null;if(error){link.remove();reject(error);}else resolve();}
            link.rel='stylesheet';link.href=href;
            link.onload=function(){finish();};link.onerror=function(){finish(new Error('Cannot load CodeMirror theme'));};
            timer=window.setTimeout(function(){finish(new Error('CodeMirror theme timeout'));},15000);
            document.head.appendChild(link);
        }).catch(function(error){delete themeStyles[theme];throw error;});
        return themeStyles[theme];
    }

    function refreshSourceGeometry(cm) {
        var wrapper=cm.getWrapperElement();
        if (!wrapper.isConnected || !wrapper.getClientRects().length || !wrapper.offsetWidth) return;
        // Refresh alone can retain a stale fixed-gutter offset. A fresh array
        // invokes CodeMirror's gutter rebuild even if the theme is unchanged.
        cm.operation(function(){
            cm.setOption('gutters',cm.getOption('gutters').slice());
            cm.refresh();
        });
    }
    function scheduleSourceGeometry(cm) {
        window.requestAnimationFrame(function(){
            refreshSourceGeometry(cm);
            window.requestAnimationFrame(function(){refreshSourceGeometry(cm);});
        });
    }

    function applyCodeMirrorTheme($element, theme) {
        if (codeMirrorThemes.indexOf(theme) === -1) return Promise.resolve();
        var context = $element.data('summernote');
        if (!context || !context.options || !context.options.codemirror) return Promise.resolve();
        var request = (context.ccpThemeRequest || 0) + 1;
        context.ccpThemeRequest=request;
        return ensureCodeMirrorThemeCss(theme).then(function(){return theme;},function(error){
            console.warn('CodeMirror theme unavailable; using Default',error);return 'default';
        }).then(function(loadedTheme){
            if ($element.data('summernote')!==context || context.ccpThemeRequest!==request) return;
            context.options.codemirror.theme=loadedTheme;
            try {window.localStorage.setItem('codecart_codemirror_theme',loadedTheme);} catch(e) {}
            context.layoutInfo.toolbar.find('.ccp-codemirror-theme').val(loadedTheme);
            var cm=context.layoutInfo.codable.data('cmEditor');
            if (context.modules.codeview.isActivated() && cm && cm.getWrapperElement().isConnected) {
                cm.setOption('theme',loadedTheme);
                refreshSourceGeometry(cm);
                scheduleSourceGeometry(cm);
            }
        });
    }

    function attachCodeMirrorThemeSelector($element) {
        var context = $element.data('summernote');
        if (!context || !context.layoutInfo || !context.layoutInfo.toolbar) {
            return;
        }
        var $toolbar = context.layoutInfo.toolbar;
        if ($toolbar.find('.ccp-codemirror-theme-wrap').length) {
            return;
        }

        var current = getCodeMirrorTheme();
        var $wrap = $('<div class="note-btn-group btn-group ccp-codemirror-theme-wrap"></div>');
        var $select = $('<select class="form-control input-sm ccp-codemirror-theme" title="CodeMirror theme" aria-label="CodeMirror theme"></select>');
        $.each(codeMirrorThemes, function(_, theme) {
            var label = theme === 'default' ? 'Default' : theme;
            $('<option></option>').attr('value', theme).text(label).prop('selected', theme === current).appendTo($select);
        });
        $select.on('change', function() {
            applyCodeMirrorTheme($element, String(this.value || 'default'));
        });
        $wrap.append($select).appendTo($toolbar);

        // Source activation loads the selected theme before constructing CodeMirror.
    }

    function ccpAnchorSlug(value) {
        value = String(value || '').trim().toLowerCase();
        try { value = value.normalize('NFKD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {}
        value = value.replace(/[^0-9A-Za-z\u00C0-\u024F\u0400-\u052F\u1E00-\u1EFF]+/g, '-').replace(/^-+|-+$/g, '');
        return value || 'section';
    }

    function ccpUniqueAnchorId($editable, seed) {
        var base = ccpAnchorSlug(seed), candidate = base, index = 2;
        while ($editable.find('[id]').filter(function() { return String(this.id || '') === candidate; }).length) {
            candidate = base + '-' + index++;
        }
        return candidate;
    }

    function initialize(element) {
        var $element = $(element);
        if (isDeferredTab(element) || $element.data('summernote') || element.hasAttribute('data-ccp-ckeditor-ready')) return Promise.resolve();
        var lang = $element.attr('data-lang') || 'en-US';
        return Promise.resolve(loadLanguage(lang)).catch(function(){ /* English fallback */ }).then(function() {
            if (isDeferredTab(element) || $element.data('summernote') || element.hasAttribute('data-ccp-ckeditor-ready')) return;
            // Do not change untouched HTML merely by opening a tab.
            var originalValue = element.value;
            var changed = false;
            $element.on('summernote.change.codecartSource',function(){changed=true;});
            var effectiveLang = ($.summernote.lang && $.summernote.lang[lang]) ? lang : 'en-US';
            var langInfo = $.summernote.lang[effectiveLang] || $.summernote.lang['en-US'];
            if (langInfo && langInfo.video) {
                if (effectiveLang.indexOf('uk') === 0) { langInfo.video.providers = '(YouTube, Vimeo, Facebook Video, Instagram, Dailymotion, Google Drive, MP4/M4V/WebM/Ogg)'; }
                else if (effectiveLang.indexOf('ru') === 0) { langInfo.video.providers = '(YouTube, Vimeo, Facebook Video, Instagram, Dailymotion, Google Drive, MP4/M4V/WebM/Ogg)'; }
                else { langInfo.video.providers = '(YouTube, Vimeo, Facebook Video, Instagram, Dailymotion, Google Drive, MP4/M4V/WebM/Ogg)'; }
            }
            $element.summernote({
                lang: effectiveLang,
                disableDragAndDrop: true,
                tooltip: true, // Bundled renderer uses native titles, not Bootstrap Tooltip instances.
                codecartLazyPalette: true, // Build color swatches on the first opening of the native dropdown.
                codeviewFilter: true,
                codeviewFilterRegex: /<\/*(?:applet|b(?:ase|gsound|link)|embed|frame(?:set)?|ilayer|l(?:ayer|ink)|meta|object|s(?:cript|tyle)|t(?:itle|extarea)|xml)[^>]*?>|(?:\s|\/)+on[a-z0-9_:-]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)|(?:\s|\/)+srcdoc\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)|(?:\s|\/)+(?:href|src|xlink:href|action|formaction)\s*=\s*(?:"\s*(?:javascript|vbscript|data\s*:\s*(?:text\/html|image\/svg\+xml)):[^"]*"|'\s*(?:javascript|vbscript|data\s*:\s*(?:text\/html|image\/svg\+xml)):[^']*'|(?:javascript|vbscript|data\s*:\s*(?:text\/html|image\/svg\+xml)):[^\s>]*)/gi,
                codeviewIframeFilter: true,
                height: 320,
                emptyPara: '',
                codemirror: {
                    mode: 'text/html',
                    htmlMode: true,
                    lineNumbers: true,
                    // Wrapped HTML uses a normal left gutter; avoid stale fixed-gutter compensation.
                    fixedGutter: false,
                    lineWrapping: true,
                    indentUnit: 2,
                    tabSize: 2,
                    theme: getCodeMirrorTheme()
                },
                fontSizes: ['8', '9', '10', '11', '12', '13', '14', '16', '18', '20', '24', '30', '36', '48', '64'],
                toolbar: [
                    ['style', ['style']],
                    ['font', ['bold', 'underline', 'italic', 'clear']],
                    ['script', ['subscript', 'superscript']],
                    ['fontname', ['fontname']], ['fontsize', ['fontsize']], ['height', ['height']], ['color', ['color']],
                    ['para', ['ul', 'ol', 'paragraph']], ['table', ['table']],
                    ['insert', ['link', 'image', 'video', 'hr']],
                    ['codecart', ['ccpAnchor', 'ccpToc', 'ccpSpecialCharacters', 'ccpCodeBlock']],
                    ['history', ['undo', 'redo']],
                    ['view', ['fullscreen', 'codeview', 'help']]
                ],
                popover: {
                    image: [['custom', ['imageAttributes', 'ccpImageSpacing']], ['resize', ['resizeFull', 'ccpResize75', 'resizeHalf', 'resizeQuarter', 'resizeNone']], ['float', ['floatLeft', 'floatRight', 'floatNone']], ['remove', ['removeMedia']]],
                    link: [['link', ['linkDialogShow', 'unlink']]],
                    table: [['add', ['addRowDown', 'addRowUp', 'addColLeft', 'addColRight']], ['delete', ['deleteRow', 'deleteCol', 'deleteTable']]]
                },
                buttons: {
                    ccpResize75: function() {
                        return $.summernote.ui.button({
                            contents: '<span class="note-fontsize-10">75%</span>',
                            tooltip: '75%',
                            click: function() { $element.summernote('editor.resize', '0.75'); }
                        }).render();
                    },
                    ccpImageSpacing: function() {
                        var label = (window.CodeCartI18n || {}).ui_image_spacing || 'Image spacing';
                        return $.summernote.ui.button({
                            contents: '<i class="fa fa-arrows" aria-hidden="true"></i>',
                            tooltip: label,
                            click: function() { showImageSpacing($element.data('summernote')); }
                        }).render().attr('aria-label', label);
                    },
                    ccpSpecialCharacters: function() {
                        var label = (window.CodeCartI18n || {}).ui_special_characters || ({da:'Specialtegn',de:'Sonderzeichen',pl:'Znaki specjalne'})[effectiveLang.split('-')[0]] || 'Special characters';
                        return $.summernote.ui.button({
                            contents:'<span class="ccp-toolbar-symbol" aria-hidden="true">Ω</span>', tooltip:label,
                            click:function(){
                                var context=$element.data('summernote');
                                context.invoke('editor.saveRange');
                                var $dialog=$.summernote.ui.dialog({title:label,body:'',footer:''}).render().appendTo(document.body);
                                var $grid=$('<div role="group" class="ccp-special-grid">').attr('aria-label',label).appendTo($dialog.find('.modal-body'));
                                var chars=Array.from('©®™€£¥₴₽¢§¶°±×÷≠≤≥≈∞√∑πΩαβγδμ–—…«»„“”‘’•·✓✗★☆♥→←↑↓↔¼½¾²³¹');
                                var chosen=null;
                                chars.forEach(function(ch){$('<button type="button" class="btn btn-default">').text(ch).attr('aria-label',ch).on('click',function(){chosen=ch;$.summernote.ui.hideDialog($dialog);}).appendTo($grid);});
                                $.summernote.ui.onDialogHidden($dialog,function(){
                                    $dialog.remove();
                                    if(chosen!==null){context.invoke('editor.restoreRange');context.invoke('editor.insertText',chosen);}
                                });
                                $.summernote.ui.onDialogShown($dialog,function(){$grid.find('button').first().trigger('focus');});
                                $.summernote.ui.showDialog($dialog);
                            }
                        }).render().addClass('ccp-icon-tool').attr('aria-label',label);
                    },
                    ccpCodeBlock: function() {
                        var language=effectiveLang.split('-')[0];
                        var label=(window.CodeCartI18n || {}).ui_insert_code_block || ({da:'Indsæt kodeblok',de:'Codeblock einfügen',pl:'Wstaw blok kodu'})[language] || 'Insert code block';
                        var apply=(window.CodeCartI18n || {}).ui_insert_code || ({da:'Indsæt',de:'Einfügen',pl:'Wstaw'})[language] || 'Insert';
                        return $.summernote.ui.button({
                            contents:'<i class="fa fa-file-code-o" aria-hidden="true"></i>', tooltip:label,
                            click:function(){
                                var context=$element.data('summernote');
                                context.invoke('editor.saveRange');
                                var $dialog=$.summernote.ui.dialog({title:label,body:'',footer:''}).render().appendTo(document.body);
                                var $input=$('<textarea class="form-control ccp-code-block-input" rows="8" spellcheck="false">').attr('aria-label',label).appendTo($dialog.find('.modal-body'));
                                var value=null;
                                $('<button type="button" class="btn btn-primary ccp-code-block-insert">').text(apply).on('click',function(){value=$input.val();$.summernote.ui.hideDialog($dialog);}).appendTo($dialog.find('.modal-body'));
                                $.summernote.ui.onDialogHidden($dialog,function(){
                                    $dialog.remove();
                                    if(value!==null && value!==''){
                                        var pre=document.createElement('pre'),code=document.createElement('code');
                                        code.textContent=value;pre.appendChild(code);
                                        context.invoke('editor.restoreRange');
                                        context.invoke('editor.pasteHTML',pre.outerHTML);
                                    }
                                });
                                $.summernote.ui.onDialogShown($dialog,function(){$input.trigger('focus');});
                                $.summernote.ui.showDialog($dialog);
                            }
                        }).render().attr('aria-label',label);
                    },
                    ccpAnchor: function() {
                        var ui = $.summernote.ui;
                        return ui.button({
                            contents: '<i class="fa fa-anchor"></i>',
                            tooltip: effectiveLang.indexOf('uk') === 0 ? ((window.CodeCartI18n||{}).ui_anchor_insert||'Insert anchor') : (effectiveLang.indexOf('ru') === 0 ? 'Вставить якорь' : 'Insert anchor'),
                            click: function() {
                                var label = window.prompt(effectiveLang.indexOf('uk') === 0 ? ((window.CodeCartI18n||{}).ui_anchor_name||'Anchor name') : (effectiveLang.indexOf('ru') === 0 ? 'Имя якоря' : 'Anchor name'), 'section');
                                if (label === null) return;
                                var context = $element.data('summernote');
                                var $editable = context && context.layoutInfo ? context.layoutInfo.editable : $();
                                var id = ccpUniqueAnchorId($editable, label);
                                $element.summernote('pasteHTML', '<span id="' + id + '" class="ccp-article-anchor"></span>');
                            }
                        }).render();
                    },
                    ccpToc: function() {
                        var ui = $.summernote.ui;
                        return ui.button({
                            contents: '<i class="fa fa-list"></i>',
                            tooltip: effectiveLang.indexOf('uk') === 0 ? ((window.CodeCartI18n||{}).ui_toc_build||'Build contents from H2/H3') : (effectiveLang.indexOf('ru') === 0 ? 'Создать оглавление из H2/H3' : 'Build contents from H2/H3'),
                            click: function() {
                                var context = $element.data('summernote');
                                var $editable = context && context.layoutInfo ? context.layoutInfo.editable : $();
                                if (!$editable.length) return;
                                var items = [];
                                $editable.find('h2,h3').each(function() {
                                    var $h = $(this), text = $.trim($h.text());
                                    if (!text) return;
                                    var id = String($h.attr('id') || '');
                                    if (!id) { id = ccpUniqueAnchorId($editable, text); $h.attr('id', id); }
                                    items.push({id:id,text:text,level:this.tagName.toLowerCase()});
                                });
                                if (!items.length) {
                                    window.alert(effectiveLang.indexOf('uk') === 0 ? ((window.CodeCartI18n||{}).ui_toc_need_headings||'The contents list requires H2 or H3 headings.') : (effectiveLang.indexOf('ru') === 0 ? 'Для оглавления нужны заголовки H2 или H3.' : 'The contents list requires H2 or H3 headings.'));
                                    return;
                                }
                                $editable.find('nav.ccp-article-toc').remove();
                                var title = effectiveLang.indexOf('uk') === 0 ? ((window.CodeCartI18n||{}).ui_toc_title||'Contents') : (effectiveLang.indexOf('ru') === 0 ? 'Оглавление' : 'Contents');
                                var $nav = $('<nav class="ccp-article-toc"></nav>').append($('<strong></strong>').text(title));
                                var $ul = $('<ul></ul>').appendTo($nav);
                                $.each(items, function(_, item) { $('<li></li>').addClass('ccp-toc-' + item.level).append($('<a></a>').attr('href','#' + item.id).text(item.text)).appendTo($ul); });
                                $editable.prepend($nav);
                                var updatedHtml = $editable.html();
                                $element.summernote('code', updatedHtml);
                                $element.trigger('change').trigger('summernote.change', [updatedHtml]);
                            }
                        }).render();
                    },
                    image: function() {
                        var ui = $.summernote.ui;
                        return ui.button({
                            contents: '<i class="note-icon-picture"></i>',
                            tooltip: ($.summernote.lang[effectiveLang] || $.summernote.lang['en-US']).image.image,
                            click: function() { openImageManager(element); }
                        }).render();
                    }
                }
                });
            $element.data('codecart-summernote-ready', true);
            // Summernote initializes its editable from the source; retain the
            // exact textarea value unless the user actually changes content.
            if (!changed && element.tagName === 'TEXTAREA') element.value = originalValue;
            $element.off('summernote.change.codecartSource');
            // The core Buttons module registers its built-in source button
            // after custom button factories. Wrap the actual module instead.
            var context = $element.data('summernote');
            // Summernote replaces the labelled textarea with an editable textbox.
            // Transfer its accessible name without changing the saved HTML.
            if (context && context.layoutInfo) {
                var fieldLabel = element.getAttribute('aria-label') ||
                    Array.from(element.labels || []).map(function(label){return label.textContent.trim();}).filter(Boolean).join(' ') ||
                    element.getAttribute('placeholder') || '';
                var labelledBy = element.getAttribute('aria-labelledby');
                if (labelledBy) context.layoutInfo.editable.attr('aria-labelledby', labelledBy);
                else if (fieldLabel) context.layoutInfo.editable.attr('aria-label', fieldLabel);
                // The non-focusable mouse drag handle is not an ARIA input.
                context.layoutInfo.editor.find('.note-resizebar').removeAttr('aria-label');
            }
            var sourceMode = context && context.modules.codeview;
            $element.on('summernote.codeview.toggled.codecartGeometry',function(){
                var cm=context.layoutInfo.codable.data('cmEditor');
                if(sourceMode.isActivated() && cm) scheduleSourceGeometry(cm);
            });
            if (sourceMode && window.CodeCartEditorLoader) {
                var nativeToggle = sourceMode.toggle.bind(sourceMode);
                var loadingSource = false;
                sourceMode.toggle = function(){
                    if (sourceMode.isActivated()) return nativeToggle();
                    if (loadingSource) return;
                    loadingSource = true;
                    window.CodeCartEditorLoader.loadCodeMirror().catch(function(error){
                        console.warn('CodeMirror unavailable; using plain HTML mode', error);
                        return false;
                    }).then(function(result){
                        if (!element.isConnected || $element.data('summernote') !== context || sourceMode.isActivated()) return;
                        sourceMode.CodeMirrorConstructor = result === false ? null : window.CodeMirror;
                        if (result === false) return nativeToggle();
                        var chosen=context.layoutInfo.toolbar.find('.ccp-codemirror-theme').val() || getCodeMirrorTheme();
                        return applyCodeMirrorTheme($element,String(chosen)).then(function(){
                            if (!element.isConnected || $element.data('summernote') !== context || sourceMode.isActivated()) return;
                            return nativeToggle();
                        });
                    }).finally(function(){loadingSource=false;});
                };
            }
            context.layoutInfo.editor.addClass('ccp-native-summernote');
            attachCodeMirrorThemeSelector($element);
            (function(){
                var context = $element.data('summernote');
                if (!context || !context.layoutInfo) return;
                var scope = context.options.dialogsInBody ? $(document.body) : context.layoutInfo.editor.parent();
                scope.off('shown.bs.modal.codecartLinkRel').on('shown.bs.modal.codecartLinkRel', '.note-modal', function(){
                    var $dialog=$(this);
                    if ($dialog.find('.note-link-url').length && !$dialog.find('.ccp-link-rel').length) {
                        var uk=effectiveLang.indexOf('uk')===0, ru=effectiveLang.indexOf('ru')===0;
                        var label=uk?((window.CodeCartI18n||{}).ui_link_type||'Link type'):(ru?'Тип ссылки':'Link type');
                        var help=uk?((window.CodeCartI18n||{}).ui_link_help||'URL: https://, http://, mailto:, tel:, a relative path or #anchor-name.'):(ru?'URL: https://, http://, mailto:, tel:, относительный путь или #имя-якоря.':'URL: https://, http://, mailto:, tel:, a relative path or #anchor-name.');
                        var html='<div class="form-group note-form-group ccp-link-rel"><label class="note-form-label">'+label+'</label><select class="form-control ccp-link-rel-select"><option value="">Dofollow</option><option value="nofollow">Nofollow</option><option value="sponsored nofollow">Sponsored</option><option value="ugc nofollow">UGC</option></select><small class="help-block">'+help+'</small></div>';
                        $dialog.find('.note-link-url').closest('.form-group').after(html);
                        try {
                            var sel=window.getSelection&&window.getSelection();
                            var n=sel&&sel.anchorNode?sel.anchorNode:null;
                            if(n&&n.nodeType===3)n=n.parentNode;
                            var a=n&&n.closest?n.closest('a'):null;
                            var currentRel=a?String(a.getAttribute('rel')||''):'';
                            var value=currentRel.indexOf('sponsored')!==-1?'sponsored nofollow':(currentRel.indexOf('ugc')!==-1?'ugc nofollow':(currentRel.indexOf('nofollow')!==-1?'nofollow':''));
                            $dialog.find('.ccp-link-rel-select').val(value);
                        } catch(e) {}
                    }

                    if ($dialog.find('.note-link-url').length) {
                        $dialog.find('.ccp-link-anchor').remove();
                        var $editableForAnchors = context.layoutInfo.editable;
                        var anchors = [];
                        $editableForAnchors.find('[id]').each(function(){
                            var id = String(this.id || '').trim();
                            if (!id) return;
                            var labelText = $.trim($(this).text());
                            if (!labelText && /^(H2|H3|H4)$/i.test(this.tagName || '')) labelText = $.trim($(this).text());
                            anchors.push({id:id, text:labelText || id});
                        });
                        if (anchors.length) {
                            var ukAnchor=effectiveLang.indexOf('uk')===0, ruAnchor=effectiveLang.indexOf('ru')===0;
                            var anchorLabel=ukAnchor?((window.CodeCartI18n||{}).ui_anchor_on_page||'Anchor on this page'):(ruAnchor?'Якорь на этой странице':'Anchor on this page');
                            var chooseLabel=ukAnchor?((window.CodeCartI18n||{}).ui_anchor_choose||'— choose anchor —'):(ruAnchor?'— выберите якорь —':'— choose anchor —');
                            var $anchorGroup=$('<div class="form-group note-form-group ccp-link-anchor"><label class="note-form-label"></label><select class="form-control ccp-link-anchor-select"></select><small class="help-block"></small></div>');
                            $anchorGroup.find('label').text(anchorLabel);
                            $anchorGroup.find('select').append($('<option value=""></option>').text(chooseLabel));
                            $.each(anchors,function(_,item){$anchorGroup.find('select').append($('<option></option>').attr('value','#'+item.id).text(item.text+' (#'+item.id+')'));});
                            $anchorGroup.find('small').text(ukAnchor?((window.CodeCartI18n||{}).ui_anchor_help||'The URL is filled automatically. Unicode letters and digits are supported.'):(ruAnchor?'После выбора URL заполнится автоматически. Кириллица, латиница и цифры поддерживаются.':'The URL is filled automatically. Unicode letters and digits are supported.'));
                            $anchorGroup.find('select').on('change',function(){if(this.value){$dialog.find('.note-link-url').val(this.value).trigger('input');}});
                            $dialog.find('.note-link-url').closest('.form-group').after($anchorGroup);
                        }
                    }
                    if ($dialog.find('.note-video-url').length && !$dialog.find('.ccp-video-help').length) {
                        var msg=effectiveLang.indexOf('uk')===0?((window.CodeCartI18n||{}).ui_video_help||'Supported video URLs.'):(effectiveLang.indexOf('ru')===0?'Поддерживаются: YouTube (watch, youtu.be, Shorts, Live), Vimeo, Facebook Video (/videos/ID), Instagram post/reel, Dailymotion, Google Drive /file/d/.../view и прямые MP4/M4V/WebM/Ogg URL.':'Supported: YouTube (watch, youtu.be, Shorts, Live), Vimeo, Facebook Video (/videos/ID), Instagram post/reel, Dailymotion, Google Drive /file/d/.../view and direct MP4/M4V/WebM/Ogg URLs.');
                        $dialog.find('.note-video-url').after('<small class="help-block ccp-video-help">'+msg+'</small>');
                    }
                });
                scope.off('click.codecartLinkRel', '.note-link-btn').on('click.codecartLinkRel', '.note-link-btn', function(){
                    var $dialog=$(this).closest('.note-modal');
                    var rel=String($dialog.find('.ccp-link-rel-select').val()||'');
                    var href=String($dialog.find('.note-link-url').val()||'');
                    window.setTimeout(function(){
                        var $editable=context.layoutInfo.editable;
                        var $links=$editable.find('a');
                        var $target=$links.filter(function(){return String($(this).attr('href')||'')===href;}).last();
                        if (!$target.length) $target=$links.last();
                        if ($target.length) { if(rel){$target.attr('rel',rel);}else{$target.removeAttr('rel');} }
                    },0);
                });
            })();
        });
    }

    // Legacy callers reading or setting an unopened textarea must not create
    // a hidden editor just to obtain or replace its source HTML.
    function compatibleSummernote(command,value) {
        if(command==='code' && this.length){
            if(arguments.length===1){
                var first=this[0];
                if(first.tagName==='TEXTAREA' && first.matches('[data-toggle="summernote"]') && !$(first).data('summernote'))return first.value;
                return originalSummernote.apply(this,arguments);
            }
            if(arguments.length===2){
                return this.each(function(){
                    var $el=$(this);
                    if(this.tagName==='TEXTAREA' && this.matches('[data-toggle="summernote"]') && !$el.data('summernote'))this.value=String(value == null ? '' : value);
                    else originalSummernote.call($el,command,value);
                });
            }
        }
        return originalSummernote.apply(this,arguments);
    }
    Object.assign(compatibleSummernote,originalSummernote);
    $.fn.summernote=compatibleSummernote;
    window.CodeCartSummernoteInit=function(root){
        var jobs=[];
        $(root || document).find('[data-toggle="summernote"]').addBack('[data-toggle="summernote"]').each(function(){
            var el=this;
            if(isDeferredTab(el)||pending.has(el)||$(el).data('summernote')||el.hasAttribute('data-ccp-ckeditor-ready'))return;
            pending.add(el);
            var job=function(){return initialize(el);};
            var promise=window.CodeCartEditorLoader ? window.CodeCartEditorLoader.enqueue(job) : new Promise(function(resolve){window.setTimeout(resolve,16);}).then(job);
            jobs.push(promise.catch(function(error){console.error('Summernote field initialization failed',error);}).finally(function(){pending.delete(el);}));
        });
        return Promise.all(jobs);
    };
    // A standalone legacy include still works, including later opened tabs.
    if(!window.CodeCartEditorLoader){
        $(function(){window.CodeCartSummernoteInit(document);});
        $(document).on('shown.bs.tab.codecartSummernote shown.bs.collapse.codecartSummernote shown.bs.modal.codecartSummernote',function(){window.CodeCartSummernoteInit(document);});
    }
    function flushSource(form){
        $(form).find('[data-toggle="summernote"]').each(function(){
            if($(this).data('summernote') && $(this).summernote('codeview.isActivated'))$(this).summernote('codeview.deactivate');
        });
    }
    // Capture native submit before a third-party FormData handler serializes
    // the form. Keep the jQuery path for legacy synthetic submit events.
    document.addEventListener('submit',function(e){flushSource(e.target);},true);
    $(document).off('submit.codecartSummernote','form').on('submit.codecartSummernote','form',function(){flushSource(this);});
})(window.jQuery);
