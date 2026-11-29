/* CodeCart DateTimePicker 1.9.0 — dependency-free calendar and time controls. */
(function (window, document) {
    'use strict';

    var STATE_KEY = '__codecartNativeDateTimePicker';
    var VERSION = '1.9.0';
    var activePicker = null;

    function getInput(element) {
        if (!element) {
            return null;
        }

        if (element.tagName && element.tagName.toLowerCase() === 'input') {
            return element;
        }

        return element.querySelector('input');
    }

    function detectMode(element, input, options) {
        options = options || {};

        if (options.pickDate === false) {
            return 'time';
        }

        if (options.pickTime === false) {
            return 'date';
        }

        if (element.classList) {
            if (element.classList.contains('time')) {
                return 'time';
            }
            if (element.classList.contains('datetime')) {
                return 'datetime-local';
            }
            if (element.classList.contains('date')) {
                return 'date';
            }
        }

        var format = input.getAttribute('data-date-format') || options.format || '';
        if (/H|h|m|s/.test(format) && /Y|M|D/.test(format)) {
            return 'datetime-local';
        }
        if (/H|h|m|s/.test(format)) {
            return 'time';
        }

        return 'date';
    }

    function normalizeForNative(value, mode) {
        value = String(value || '').trim();
        if (!value || value === '0000-00-00' || value === '0000-00-00 00:00:00') {
            return '';
        }

        if (mode === 'date') {
            var dateMatch = value.match(/^(\d{4}-\d{2}-\d{2})/);
            return dateMatch ? dateMatch[1] : '';
        }

        if (mode === 'time') {
            var timeMatch = value.match(/^(\d{2}:\d{2})(:\d{2})?/);
            return timeMatch ? timeMatch[1] + (timeMatch[2] || '') : '';
        }

        var dateTimeMatch = value.match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(:\d{2})?/);
        return dateTimeMatch ? dateTimeMatch[1] + 'T' + dateTimeMatch[2] + (dateTimeMatch[3] || '') : '';
    }

    function toCanonical(value, mode) {
        value = String(value || '');
        return mode === 'datetime-local' ? value.replace('T', ' ') : value;
    }

    function fromDate(value, mode, withSeconds) {
        if (!(value instanceof Date) || isNaN(value.getTime())) {
            return String(value == null ? '' : value);
        }

        function pad(number) {
            return String(number).padStart(2, '0');
        }

        var date = value.getFullYear() + '-' + pad(value.getMonth() + 1) + '-' + pad(value.getDate());
        var time = pad(value.getHours()) + ':' + pad(value.getMinutes()) + (withSeconds ? ':' + pad(value.getSeconds()) : '');

        if (mode === 'date') {
            return date;
        }
        if (mode === 'time') {
            return time;
        }
        return date + ' ' + time;
    }

    function normalizeLanguage(language) {
        var lang = String(language || document.documentElement.getAttribute('lang') || 'en').toLowerCase().replace('_', '-');
        if (lang === 'ua' || lang.indexOf('uk') === 0) { return 'uk'; }
        if (lang.indexOf('ru') === 0) { return 'ru'; }
        if (lang.indexOf('en') === 0) { return 'en'; }
        return lang.split('-')[0] || 'en';
    }

    function pickerTitle(mode, language) {
        var lang = normalizeLanguage(language);
        var texts = {
            uk: {date: 'Вибрати дату', time: 'Вибрати час', datetime: 'Вибрати дату й час'},
            ru: {date: 'Выбрать дату', time: 'Выбрать время', datetime: 'Выбрать дату и время'},
            en: {date: 'Choose date', time: 'Choose time', datetime: 'Choose date and time'}
        };
        var locale = lang.indexOf('uk') === 0 ? texts.uk : (lang.indexOf('ru') === 0 ? texts.ru : texts.en);
        return mode === 'date' ? locale.date : (mode === 'time' ? locale.time : locale.datetime);
    }

    function pickerHint(mode, language, withSeconds) {
        if (mode !== 'datetime-local') {
            return '';
        }

        var lang = normalizeLanguage(language);
        if (lang === 'uk') {
            return withSeconds ? 'Дата • Час (год:хв:сек)' : 'Дата • Час (год:хв)';
        }
        if (lang === 'ru') {
            return withSeconds ? 'Дата • Время (ч:мин:сек)' : 'Дата • Время (ч:мин)';
        }
        return withSeconds ? 'Date • Time (hh:mm:ss)' : 'Date • Time (hh:mm)';
    }

    function openPicker(input) {
        if (!input || input.disabled) {
            return;
        }

        try {
            if (typeof input.showPicker === 'function') {
                input.showPicker();
                return;
            }
        } catch (error) {
            // Browsers may reject showPicker() when it is not triggered by a user gesture.
        }

        input.focus();
        input.click();
    }

    function init(element, options) {
        if (!element) {
            return null;
        }

        if (element[STATE_KEY]) {
            return element[STATE_KEY].api;
        }

        var source = getInput(element);
        if (!source) {
            return null;
        }

        options = options || {};
        var mode = detectMode(element, source, options);
        var format = source.getAttribute('data-date-format') || (options && options.format) || '';
        var withSeconds = options.useSeconds === true || /ss/.test(format) || /\d{2}:\d{2}:\d{2}$/.test(String(source.value || ''));
        var visible = document.createElement('input');
        var originalType = source.getAttribute('type') || 'text';
        var originalDisplay = source.style.display;

        visible.type = mode;
        visible.className = source.className || 'form-control';
        visible.lang = normalizeLanguage(options && options.language);
        visible.classList.add('codecart-native-datetimepicker');
        visible.value = normalizeForNative(source.value, mode);
        visible.disabled = source.disabled;
        visible.readOnly = source.readOnly;
        visible.required = source.required;
        visible.autocomplete = 'off';

        if (source.getAttribute('placeholder')) {
            visible.setAttribute('placeholder', source.getAttribute('placeholder'));
        }

        if (source.id) {
            var labels = document.getElementsByTagName('label');
            for (var labelIndex = 0; labelIndex < labels.length; labelIndex++) {
                if (labels[labelIndex].htmlFor !== source.id) {
                    continue;
                }
                if (!labels[labelIndex].id) {
                    labels[labelIndex].id = source.id + '-label';
                }
                visible.setAttribute('aria-labelledby', labels[labelIndex].id);
                labels[labelIndex].addEventListener('click', function (event) {
                    event.preventDefault();
                    visible.focus();
                });
                break;
            }
        }
        if (source.getAttribute('min')) {
            visible.setAttribute('min', normalizeForNative(source.getAttribute('min'), mode));
        }
        if (source.getAttribute('max')) {
            visible.setAttribute('max', normalizeForNative(source.getAttribute('max'), mode));
        }
        if ((mode === 'time' || mode === 'datetime-local') && withSeconds) {
            visible.step = '1';
        } else if (mode === 'time' || mode === 'datetime-local') {
            visible.step = String(60 * Math.max(1, Number(options.minuteStepping) || 1));
        }

        source.type = 'hidden';
        source.style.display = 'none';
        source.classList.add('codecart-datetimepicker-source');
        source.parentNode.insertBefore(visible, source.nextSibling);

        var title = pickerTitle(mode, options && options.language);
        visible.setAttribute('title', title);
        visible.setAttribute('aria-label', title);

        var hint = null;
        var hintText = pickerHint(mode, options && options.language, withSeconds);
        if (hintText && element.parentNode) {
            hint = document.createElement('div');
            hint.className = 'codecart-datetime-hint';
            hint.textContent = hintText;
            element.parentNode.insertBefore(hint, element.nextSibling);
        }

        var popup = null;
        var trigger = null;
        function syncToSource(triggerChange) {
            source.value = toCanonical(visible.value, mode);
            if (triggerChange) {
                source.dispatchEvent(new Event('input', {bubbles: true}));
                source.dispatchEvent(new Event('change', {bubbles: true}));
                if (window.jQuery) { window.jQuery(element).trigger(window.jQuery.Event('dp.change', {date: source.value || null})); }
            }
        }

        function syncFromSource() {
            visible.value = normalizeForNative(source.value, mode);
        }

        source.addEventListener('change', syncFromSource);
        visible.addEventListener('input', function () {
            syncToSource(false);
        });
        visible.addEventListener('change', function () {
            syncToSource(true);
        });

        var button = element.querySelector ? element.querySelector('.input-group-btn button, .datepickerbutton, button') : null;
        function onButton(event) {
            event.preventDefault();
            if (popup) { closeCalendar(); } else { openCalendar(); }
        }
        if (button) {
            if (!button.getAttribute('title')) {
                button.setAttribute('title', title);
            }
            if (!button.getAttribute('aria-label')) {
                button.setAttribute('aria-label', title);
            }
            button.setAttribute('aria-haspopup', 'dialog');
            button.setAttribute('aria-expanded', 'false');
            button.addEventListener('click', onButton);
        }

        if (source.form) {
            source.form.addEventListener('reset', function () {
                window.setTimeout(syncFromSource, 0);
            });
        }


        var locale = normalizeLanguage(options.language);
        var labels = ({
            en: ['Previous month','Next month','Today','Clear','Apply','Cancel','Hours','Minutes','Seconds'],
            ru: ['Предыдущий месяц','Следующий месяц','Сегодня','Очистить','Применить','Отмена','Часы','Минуты','Секунды'],
            uk: ['Попередній місяць','Наступний місяць','Сьогодні','Очистити','Застосувати','Скасувати','Години','Хвилини','Секунди']
        })[locale] || ['Previous month','Next month','Today','Clear','Apply','Cancel','Hours','Minutes','Seconds'];
        function closeCalendar(restoreFocus) {
            if (!popup) { return; }
            popup.remove(); popup = null;
            document.removeEventListener('pointerdown', outside, true);
            document.removeEventListener('keydown', escape, true);
            window.removeEventListener('resize', positionCalendar);
            window.removeEventListener('scroll', positionCalendar, true);
            if (button) { button.setAttribute('aria-expanded', 'false'); }
            if (activePicker === closeCalendar) { activePicker = null; }
            if (window.jQuery) { window.jQuery(element).trigger('dp.hide'); }
            if (restoreFocus && trigger && trigger.isConnected) { trigger.focus(); }
        }
        function outside(event) {
            if (popup && !popup.contains(event.target) && !element.contains(event.target)) { closeCalendar(); }
        }
        function escape(event) {
            if (event.key === 'Escape' && popup) { event.preventDefault(); closeCalendar(true); }
        }
        function positionCalendar() {
            if (!popup) { return; }
            var rect = element.getBoundingClientRect(), box = popup.getBoundingClientRect();
            var left = Math.max(8, Math.min(rect.right - box.width, window.innerWidth - box.width - 8));
            var top = rect.bottom + 6;
            if (top + box.height > window.innerHeight - 8 && rect.top - box.height - 6 >= 8) { top = rect.top - box.height - 6; }
            popup.style.left = left + 'px';
            popup.style.top = Math.max(8, Math.min(top, window.innerHeight - box.height - 8)) + 'px';
        }
        function openCalendar() {
            if (visible.disabled || visible.readOnly || popup) { return; }
            if (activePicker) { activePicker(); }
            trigger = button || visible;
            syncFromSource();
            var initial = visible.value;
            var today = new Date();
            var dateValue = mode === 'time' ? '' : initial.slice(0,10);
            var selected = dateValue || fromDate(today, 'date', false);
            var parts = selected.split('-').map(Number);
            var month = new Date(parts[0], parts[1]-1, 1, 12);
            var timeValue = (mode === 'time' ? initial : initial.split('T')[1]) || '00:00';
            var times = timeValue.split(':');
            popup = document.createElement('div');
            popup.className = 'ccp-calendar-popup';
            popup.setAttribute('role', 'dialog');
            popup.setAttribute('aria-label', title);
            document.body.appendChild(popup);
            activePicker = closeCalendar;
            if (button) { button.setAttribute('aria-expanded','true'); }
            function makeButton(label, handler, className) {
                var b = document.createElement('button');
                b.type = 'button'; b.textContent = label; b.className = className || '';
                b.addEventListener('click', handler);
                return b;
            }
            var grid = null, heading = null, errorText = document.createElement('div');
            errorText.className = 'ccp-calendar-error'; errorText.setAttribute('role','status');
            function dateAllowed(value) {
                return (!visible.min || value >= visible.min.slice(0,10)) && (!visible.max || value <= visible.max.slice(0,10));
            }
            function render() {
                if (!grid) { return; }
                heading.textContent = new Intl.DateTimeFormat(locale, {month:'long',year:'numeric'}).format(month);
                grid.replaceChildren();
                var monday = new Date(2024,0,1,12);
                for (var i=0;i<7;i++) {
                    var weekday = document.createElement('span');
                    weekday.textContent = new Intl.DateTimeFormat(locale,{weekday:'short'}).format(new Date(2024,0,1+i,12));
                    weekday.className='ccp-calendar-weekday'; grid.appendChild(weekday);
                }
                var offset = (month.getDay()+6)%7;
                for (var n=0;n<42;n++) {
                    var day=new Date(month.getFullYear(),month.getMonth(),1+n-offset,12);
                    var value=fromDate(day,'date',false);
                    (function(d,v){
                        var cell=makeButton(String(d.getDate()),function(){selected=v;month=new Date(d.getFullYear(),d.getMonth(),1,12);render();},'ccp-calendar-day');
                        cell.dataset.date=v;cell.setAttribute('aria-label',v);
                        cell.setAttribute('aria-pressed',String(v===selected));
                        cell.disabled=!dateAllowed(v);
                        if(d.getMonth()!==month.getMonth())cell.classList.add('is-outside');
                        if(v===fromDate(today,'date',false))cell.classList.add('is-today');
                        grid.appendChild(cell);
                    })(day,value);
                }
            }
            if (mode !== 'time') {
                var nav=document.createElement('div');nav.className='ccp-calendar-nav';
                heading=document.createElement('strong');
                var prev=makeButton('‹',function(){month.setMonth(month.getMonth()-1);render();});
                var next=makeButton('›',function(){month.setMonth(month.getMonth()+1);render();});
                prev.setAttribute('aria-label',labels[0]);next.setAttribute('aria-label',labels[1]);
                nav.append(prev,heading,next);popup.appendChild(nav);
                grid=document.createElement('div');grid.className='ccp-calendar-grid';popup.appendChild(grid);render();
            }
            var fields=[];
            if(mode!=='date'){
                var row=document.createElement('div');row.className='ccp-calendar-time';
                [23,59].concat(withSeconds?[59]:[]).forEach(function(max,index){
                    var label=document.createElement('label');label.textContent=labels[6+index];
                    var field=document.createElement('input');field.type='number';field.min='0';field.max=String(max);
                    field.step=String(index===1?Math.max(1,Number(options.minuteStepping)||1):1);
                    field.value=String(Number(times[index])||0);field.required=true;field.inputMode='numeric';
                    label.appendChild(field);row.appendChild(label);fields.push(field);
                });popup.appendChild(row);
            }
            function apply(clear) {
                if (!clear && fields.some(function(field){return !field.checkValidity();})) { fields.find(function(field){return !field.checkValidity();}).reportValidity();return; }
                var time=fields.map(function(field){return String(Number(field.value)).padStart(2,'0');}).join(':');
                var value=clear?'':mode==='date'?selected:mode==='time'?time:selected+'T'+time;
                var previous=visible.value; visible.value=value;
                if (!clear && (!visible.value || !visible.checkValidity())) { visible.value=previous;errorText.textContent=locale==='ru'?'Недопустимая дата или время':locale==='uk'?'Неприпустима дата або час':'Invalid date or time';return; }
                syncToSource(true);closeCalendar(true);
            }
            var footer=document.createElement('div');footer.className='ccp-calendar-actions';
            if(mode!=='time')footer.appendChild(makeButton(labels[2],function(){selected=fromDate(today,'date',false);month=new Date(today.getFullYear(),today.getMonth(),1,12);render();}));
            footer.append(makeButton(labels[3],function(){apply(true);}),makeButton(labels[5],function(){closeCalendar(true);}),makeButton(labels[4],function(){apply(false);},'ccp-calendar-primary'));
            popup.append(errorText,footer);
            document.addEventListener('pointerdown',outside,true);document.addEventListener('keydown',escape,true);
            window.addEventListener('resize',positionCalendar);window.addEventListener('scroll',positionCalendar,true);
            positionCalendar();
            var first = popup.querySelector('button:not(:disabled),input');if(first)first.focus();
            if(window.jQuery){window.jQuery(element).trigger('dp.show');}
        }

        var api = {
            show: function () {
                openCalendar();
                return api;
            },
            hide: function () {
                closeCalendar();
                visible.blur();
                return api;
            },
            enable: function () {
                source.disabled = false;
                visible.disabled = false;
                return api;
            },
            disable: function () {
                closeCalendar();
                source.disabled = true;
                visible.disabled = true;
                return api;
            },
            getDate: function () {
                return source.value || null;
            },
            setDate: function (value) {
                visible.value = normalizeForNative(fromDate(value, mode, withSeconds), mode);
                syncToSource(true);
                return api;
            },
            date: function (value) {
                if (arguments.length === 0) {
                    return source.value || null;
                }
                return api.setDate(value);
            },
            setMinDate: function (value) {
                var normalized = normalizeForNative(fromDate(value, mode, withSeconds), mode);
                if (normalized) {
                    visible.min = normalized;
                } else {
                    visible.removeAttribute('min');
                }
                return api;
            },
            setMaxDate: function (value) {
                var normalized = normalizeForNative(fromDate(value, mode, withSeconds), mode);
                if (normalized) {
                    visible.max = normalized;
                } else {
                    visible.removeAttribute('max');
                }
                return api;
            },
            destroy: function () {
                closeCalendar();
                source.removeEventListener('change', syncFromSource);
                if (button) { button.removeEventListener('click', onButton); button.removeAttribute('aria-expanded'); }
                source.type = originalType;
                source.style.display = originalDisplay;
                source.classList.remove('codecart-datetimepicker-source');
                if (visible.parentNode) {
                    visible.parentNode.removeChild(visible);
                }
                if (hint && hint.parentNode) {
                    hint.parentNode.removeChild(hint);
                }
                delete element[STATE_KEY];
                if (window.jQuery) {
                    window.jQuery(element).removeData('DateTimePicker');
                }
            },
            input: visible,
            source: source
        };

        if (options.minDate) api.setMinDate(options.minDate);
        if (options.maxDate) api.setMaxDate(options.maxDate);
        element[STATE_KEY] = {
            api: api,
            mode: mode,
            source: source,
            visible: visible,
            hint: hint
        };

        if (window.jQuery) {
            window.jQuery(element).data('DateTimePicker', api);
        }

        return api;
    }


    function initAll(root) {
        if (!root || !root.querySelectorAll) return;
        root.querySelectorAll('.input-group.date, .input-group.time, .input-group.datetime').forEach(function(el){init(el,{});});
    }
    if (window.jQuery && window.jQuery.fn) {
        window.jQuery.fn.datetimepicker = function(option) {
            var args = Array.prototype.slice.call(arguments,1), result=this;
            this.each(function(){
                var api=init(this,typeof option==='object'?option:{});
                if(!api)return;
                if(typeof option==='string' && typeof api[option]==='function'){
                    var value=api[option].apply(api,args);
                    if(value!==api && value!==undefined)result=value;
                } else if(option && typeof option==='object') {
                    if('minDate' in option)api.setMinDate(option.minDate);
                    if('maxDate' in option)api.setMaxDate(option.maxDate);
                }
            });
            return result;
        };
    }
    function ready(){
        initAll(document);
        if(typeof MutationObserver!=='undefined'){
            new MutationObserver(function(records){
                records.forEach(function(record){record.addedNodes.forEach(function(node){
                    if(node.nodeType!==1)return;
                    if(node.matches('.input-group.date, .input-group.time, .input-group.datetime'))init(node,{});
                    initAll(node);
                });});
            }).observe(document.body,{childList:true,subtree:true});
        }
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready);
    else ready();
    window.CodeCartNativeDateTimePicker={version:VERSION,init:init,initAll:initAll};
})(window, document);
