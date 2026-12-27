(function () {
    'use strict';
    if (!window.isSecureContext || window.top !== window || window.__CodeCartWebMCPForms ||
        !(document.modelContext || window.toolManager)) return;
    window.__CodeCartWebMCPForms = true;

    const locale = (document.documentElement.lang || '').toLowerCase().split('-')[0];
    const translations = {
        uk: ['Відкрити результати пошуку товарів за назвою або моделлю.', 'Уточнити пошук за ключовим словом, категорією та описом.', 'Застосувати доступні фільтри поточної категорії.', 'Назва товару або модель.', 'Категорія пошуку.', 'Включити підкатегорії.', 'Шукати також в описах товарів.'],
        ru: ['Открыть результаты поиска товаров по названию или модели.', 'Уточнить поиск по ключевому слову, категории и описанию.', 'Применить доступные фильтры текущей категории.', 'Название товара или модель.', 'Категория поиска.', 'Включить подкатегории.', 'Искать также в описаниях товаров.'],
        da: ['Åbn søgeresultater for produkter efter navn eller model.', 'Afgræns produktsøgningen efter søgeord, kategori og beskrivelse.', 'Anvend tilgængelige filtre i den aktuelle kategori.', 'Produktnavn eller model.', 'Kategori at søge i.', 'Medtag underkategorier.', 'Søg også i produktbeskrivelser.'],
        en: ['Open the public product search results page for a product name or model.', 'Refine the public catalog search by keyword, category and description.', 'Filter the current public product category using its available filter values.', 'Product name or model.', 'Category to search within.', 'Include subcategories.', 'Also search product descriptions.']
    };
    const t = translations[locale] || translations.en;
    const definitions = [
        {
            selector: 'header [data-codecart-webmcp="quick-search"]',
            name: 'codecart_open_search_results',
            description: t[0],
            fields: { search: t[3] },
            button: 'button[type="button"]'
        },
        {
            selector: '#product-search [data-codecart-webmcp="advanced-search"]',
            name: 'codecart_refine_search_results',
            description: t[1],
            fields: { search: t[3], category_id: t[4], sub_category: t[5], description: t[6] },
            button: '#button-search'
        },
        {
            selector: '.ccp-filter-module [data-codecart-webmcp="category-filter"]',
            name: 'codecart_filter_category',
            description: t[2],
            filter: true
        }
    ];

    function destination(root, definition) {
        const module = root.closest('.ccp-filter-module');
        const raw = definition.filter ? module?.dataset.filterAction : root.dataset.webmcpAction;
        if (!raw) return null;
        try {
            const address = new URL(raw, location.href);
            return address.origin === location.origin && /^https?:$/.test(address.protocol) ? address : null;
        } catch (error) { return null; }
    }

    function updateData(data, address, definition) {
        for (const [name, value] of address.searchParams) {
            if (!data.has(name)) data.append(name, value);
        }
        if (definition.filter) {
            const selected = data.getAll('filter[]').filter(value => typeof value === 'string' && /^[1-9]\d*$/.test(value));
            data.delete('filter[]');
            data.delete('filter');
            if (selected.length) data.set('filter', [...new Set(selected)].join(','));
        } else {
            if (!data.get('search')) data.delete('search');
            if (data.get('category_id') === '0') data.delete('category_id');
            for (const key of ['sub_category', 'description']) if (data.has(key)) data.set(key, 'true');
        }
    }

    function convert(root, definition) {
        if (root.tagName !== 'DIV' || root.closest('form') || root.querySelector('form') ||
            document.querySelector('form[toolname="' + definition.name + '"]')) return;
        const fields = Array.from(root.querySelectorAll('input, select, textarea'));
        // Never expose unexpected controls, even if a third-party extension injects them.
        if (!fields.length || fields.some(field => field.hasAttribute('form')) || fields.some(field => definition.filter ?
            field.tagName !== 'INPUT' || field.type !== 'checkbox' || field.name !== 'filter[]' || !/^[1-9]\d*$/.test(field.value) :
            field.type !== 'button' && (!Object.hasOwn(definition.fields, field.name) || !['text', 'search', 'checkbox', 'select-one'].includes(field.type)))) return;
        const button = definition.button ? root.querySelector(definition.button) : null;
        if (!definition.filter && !button) return;
        const address = destination(root, definition);
        if (!address) return;
        const form = document.createElement('form');
        for (const attr of root.attributes) form.setAttribute(attr.name, attr.value);
        form.setAttribute('method', 'get');
        form.setAttribute('accept-charset', 'UTF-8');
        form.setAttribute('action', address.origin + address.pathname);
        form.setAttribute('toolname', definition.name);
        form.setAttribute('tooldescription', definition.description);
        form.setAttribute('toolautosubmit', '');
        for (const field of fields) {
            if (field.type === 'button') continue;
            if (!definition.filter && definition.fields[field.name]) {
                field.setAttribute('toolparamdescription', definition.fields[field.name]);
            }
        }
        form.addEventListener('formdata', event => updateData(event.formData, address, definition));
        form.addEventListener('submit', event => {
            // Agent submissions use native GET navigation so the browser can track the result.
            if (event.agentInvoked === true) return;
            if (button && !button.disabled) {
                event.preventDefault();
                button.click();
            }
        });
        form.addEventListener('keydown', event => {
            // The established search handlers already process Enter; avoid implicit duplicate submits.
            if (button && event.key === 'Enter' && event.target instanceof HTMLInputElement && ['text', 'search'].includes(event.target.type)) event.preventDefault();
        });
        while (root.firstChild) form.appendChild(root.firstChild);
        root.replaceWith(form);
    }

    function enhance() {
        for (const definition of definitions) {
            for (const root of document.querySelectorAll(definition.selector)) convert(root, definition);
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhance, { once: true });
    else enhance();
    if (window.jQuery) window.jQuery(document).on('codecart:content-updated', enhance);
})();
(function () {
    'use strict';

    // Enabled by the core only for the public storefront. Do not restructure the
    // vendor theme at all in browsers without a WebMCP implementation.
    if (!window.isSecureContext || window.top !== window ||
        (!document.modelContext && !window.toolManager) || window.__CodeCartUniWebMCPForms) return;
    window.__CodeCartUniWebMCPForms = true;
    let filterActionValue = '', searchActionValue = '';
    try {
        if (document.currentScript?.src) {
            const params = new URL(document.currentScript.src).searchParams;
            filterActionValue = params.get('uniFilter') || '';
            searchActionValue = params.get('uniSearch') || '';
        }
    } catch {}

    const lang = (document.documentElement.lang || '').toLowerCase().split('-')[0];
    const translations = {
        en: ['Open search results in the public product catalog.', 'Product name or search phrase.', 'Product category.', 'Include subcategories.', 'Search the product description.', 'Open products matching selected options in the current catalog category.', 'Product filter option.'],
        uk: ['Пошук товарів у відкритому каталозі.', 'Назва товару або пошуковий запит.', 'Категорія товару.', 'Включити підкатегорії.', 'Шукати в описі товару.', 'Відкрити товари поточної категорії за вибраними фільтрами.', 'Параметр фільтрації товарів.'],
        ru: ['Открыть результаты поиска в открытом каталоге товаров.', 'Название товара или поисковый запрос.', 'Категория товара.', 'Включить подкатегории.', 'Искать в описании товара.', 'Открыть товары текущей категории по выбранным фильтрам.', 'Параметр фильтрации товаров.'],
        da: ['Åbn søgeresultater i det offentlige produktkatalog.', 'Produktnavn eller søgeord.', 'Produktkategori.', 'Medtag underkategorier.', 'Søg i produktbeskrivelsen.', 'Åbn produkter i den aktuelle kategori med de valgte filtre.', 'Filterindstilling for produkter.']
    };
    const t = translations[lang] || translations.en;
    const slots = [
        { selector: 'header #search > .header-search > .header-search__form', name: 'codecart_uni_header_search', kind: 'header', button: '.header-search__btn' },
        { selector: '#fly-menu .fly-menu__search > .header-search > .header-search__form', name: 'codecart_uni_header_search', kind: 'header', button: '.header-search__btn' },
        { selector: '#fly-menu .fly-menu__search-m > .header-search > .header-search__form', name: 'codecart_uni_header_search', kind: 'header', button: '.header-search__btn' },
        { selector: '#product-search #content .search-page__search-block', name: 'codecart_uni_product_search', kind: 'search', button: '#button-search' },
        { selector: '.filter-default > .uni-wrapper', name: 'codecart_uni_catalog_filter', kind: 'filter', button: '#button-filter' }
    ];
    const owned = new WeakMap();
    const recentClicks = new WeakMap();
    const nativeSubmitting = new WeakSet();
    const fields = {
        header: { search: ['INPUT', 'text', 1], filter_category_id: ['INPUT', 'hidden', 2] },
        search: { search: ['INPUT', 'text', 1], category_id: ['SELECT', 'select-one', 2], sub_category: ['INPUT', 'checkbox', 3], description: ['INPUT', 'checkbox', 4] },
        filter: { 'filter[]': ['INPUT', 'checkbox', 6] }
    };

    function setAttribute(element, attr, value) {
        if (element.getAttribute(attr) !== value) element.setAttribute(attr, value);
    }

    function inspect(container, slot) {
        const existing = container.tagName === 'FORM';
        // A future theme or extension's native form is not ours to transform.
        if (existing ? container.getAttribute('data-codecart-uni-webmcp') !== '1' : container.tagName !== 'DIV') return null;
        if (container.parentElement?.closest('form') || container.querySelector('form')) return null;
        const controls = Array.from(container.querySelectorAll('input,select,textarea,button'));
        const inputs = controls.filter(el => el.tagName !== 'BUTTON');
        if (!inputs.length || controls.some(el => el.hasAttribute('form'))) return null;
        const names = new Set();
        for (const control of controls) {
            if (control.tagName === 'BUTTON') {
                if (control.name || !['button', 'submit'].includes(control.type)) return null;
                continue;
            }
            const spec = Object.hasOwn(fields[slot.kind], control.name) && fields[slot.kind][control.name];
            if (!spec || control.tagName !== spec[0] || control.type !== spec[1]) return null;
            if (slot.kind !== 'filter' && names.has(control.name)) return null;
            names.add(control.name);
        }
        if (slot.kind !== 'filter' && !names.has('search')) return null;
        if (slot.kind === 'search' && (!names.has('category_id') || !container.querySelector('[name="search-page-search"]'))) return null;
        if (slot.kind === 'filter') {
            if (inputs.some(el => !/^[1-9]\d*$/.test(el.value)) || new Set(inputs.map(el => el.value)).size !== inputs.length) return null;
            // UniShop's legacy filter button collects all checked inputs by
            // prefix. Do not claim control of a competing filter extension.
            if (document.querySelectorAll('input[type="checkbox"][name^="filter"]').length !== inputs.length) return null;
        }
        const submitters = container.querySelectorAll(slot.button);
        if (submitters.length !== 1 || submitters[0].tagName !== 'BUTTON') return null;
        if (controls.some(el => el.tagName === 'BUTTON' && el.type === 'submit' && el !== submitters[0])) return null;
        return { inputs, button: submitters[0] };
    }

    function publicAction(raw, route, seo) {
        if (typeof raw !== 'string' || !raw) return null;
        let url;
        try { url = new URL(raw.replace(/&amp;/g, '&'), window.location.href); } catch { return null; }
        if (url.origin !== window.location.origin || url.username || url.password || url.hash) return null;
        const allowed = route === 'product/category'
            ? ['route', 'path', 'sort', 'order', 'limit', 'language', 'lang', 'currency']
            : ['route', 'language', 'lang', 'currency'];
        const keys = Array.from(url.searchParams.keys());
        if (keys.some(key => !allowed.includes(key)) || new Set(keys).size !== keys.length) return null;
        const routes = url.searchParams.getAll('route');
        if (routes.length && (routes.length !== 1 || routes[0] !== route)) return null;
        if (!routes.length && !seo) return null;
        if (!routes.length && route === 'product/search') {
            // Exactly the theme's SEO search URL, including its language directory.
            if (url.search || url.pathname === '/') return null;
            url.pathname = url.pathname.replace(/\/+$/, '') + '/';
        }
        if (!routes.length && route === 'product/category' && url.pathname === '/') return null;
        const path = url.searchParams.get('path');
        if (routes.length && route === 'product/category' && (!path || !/^\d+(?:_\d+)*$/.test(path))) return null;
        return url;
    }

    function actionFor(slot) {
        if (slot.kind === 'filter') return publicAction(filterActionValue, 'product/category', true);
        const config = typeof uniJsVars === 'object' && uniJsVars && uniJsVars.search;
        const expected = publicAction(searchActionValue, 'product/search', true);
        if (!expected) return null;
        if (!config) return expected; // Theme initializes its variables later on some pages.
        const actual = publicAction(config.url, 'product/search', config.seo_url === true);
        return actual && actual.href === expected.href ? expected : null;
    }

    function formData(entry, data) {
        const search = String(data.get('search') || '').replace(/["']/g, ' ');
        const category = String(data.get(entry.kind === 'header' ? 'filter_category_id' : 'category_id') || '');
        const selected = data.getAll('filter[]');
        const sub = data.has('sub_category');
        const description = data.has('description');
        for (const key of Array.from(data.keys())) data.delete(key);
        entry.action.searchParams.forEach((value, key) => data.append(key, value));
        if (entry.kind === 'filter') {
            const allowed = new Set(entry.inputs.map(input => input.value));
            data.set('filter', Array.from(new Set(selected.filter(value => allowed.has(value)))).join(','));
            return;
        }
        data.set('search', search);
        const allowed = entry.kind === 'header'
            ? Array.from(entry.form.querySelectorAll('.header-search__category-li[data-id]'), el => el.getAttribute('data-id'))
            : Array.from(entry.form.querySelectorAll('select[name="category_id"] option:not([disabled])'), el => el.value);
        if (/^[1-9]\d*$/.test(category) && allowed.includes(category)) {
            data.set('category_id', category);
            if (entry.kind === 'header' || sub) data.set('sub_category', 'true');
        }
        if (entry.kind === 'search' && description) data.set('description', 'true');
    }

    function restore(form, slot) {
        if (form.getAttribute('data-codecart-uni-webmcp') !== '1') return;
        owned.delete(form);
        nativeSubmitting.delete(form);
        // Fly menus copy the header markup including our attributes. A second
        // visible or hidden copy must never register another identical tool, and
        // must never cause a default form submit when its original button clicks.
        for (const attr of ['toolname', 'tooldescription', 'toolautosubmit', 'data-codecart-uni-webmcp', 'method', 'action', 'accept-charset']) form.removeAttribute(attr);
        form.querySelectorAll('[toolparamdescription]').forEach(control => control.removeAttribute('toolparamdescription'));
        const button = form.querySelector(slot.button);
        if (button && button.tagName === 'BUTTON') button.type = 'button';
        if (form.tagName === 'FORM') {
            const container = document.createElement('div');
            for (const attr of form.attributes) container.setAttribute(attr.name, attr.value);
            while (form.firstChild) container.appendChild(form.firstChild);
            form.replaceWith(container);
        }
    }

    function install(container, slot) {
        const result = inspect(container, slot);
        if (!result) { restore(container, slot); return; }
        let form = container;
        if (container.tagName !== 'FORM') {
            // Exact tested wrappers, never generic DIVs. Transfer rather than
            // clone controls so direct listeners, selection, and values survive.
            form = document.createElement('form');
            for (const attr of container.attributes) form.setAttribute(attr.name, attr.value);
            while (container.firstChild) form.appendChild(container.firstChild);
            container.replaceWith(form);
        }
        setAttribute(form, 'data-codecart-uni-webmcp', '1');
        setAttribute(form, 'method', 'get');
        setAttribute(form, 'accept-charset', 'UTF-8');
        setAttribute(form, 'toolname', slot.name);
        setAttribute(form, 'tooldescription', t[slot.kind === 'filter' ? 5 : 0]);
        const action = actionFor(slot);
        if (action) {
            setAttribute(form, 'action', action.href);
            setAttribute(form, 'toolautosubmit', '');
        } else {
            form.removeAttribute('action');
            form.removeAttribute('toolautosubmit');
        }
        for (const input of result.inputs) {
            const spec = fields[slot.kind][input.name];
            const label = slot.kind === 'filter' ? input.closest('label')?.textContent.trim() : '';
            setAttribute(input, 'toolparamdescription', label ? `${t[spec[2]]} ${label}` : t[spec[2]]);
        }
        setAttribute(result.button, 'type', 'submit');
        owned.set(form, { button: result.button, kind: slot.kind, form, inputs: result.inputs, action });
    }

    function visible(container) {
        return container && container.getClientRects().length > 0 && getComputedStyle(container).visibility !== 'hidden';
    }

    function scan() {
        const header = slots.slice(0, 3).map(slot => ({ slot, matches: Array.from(document.querySelectorAll(slot.selector)) }));
        // Prefer the ordinary visible header; select just one mobile/fly
        // alternative only when the ordinary header is hidden or absent.
        const chosen = header.find(x => x.matches.length === 1 && visible(x.matches[0])) ||
            header.slice(1).reverse().find(x => x.matches.length === 1);
        for (const group of header) {
            if (group !== chosen) group.matches.forEach(form => restore(form, group.slot));
        }
        if (chosen) install(chosen.matches[0], chosen.slot);
        for (const slot of slots.slice(3)) {
            const matches = document.querySelectorAll(slot.selector);
            if (matches.length !== 1) {
                matches.forEach(form => restore(form, slot));
                continue;
            }
            install(matches[0], slot);
        }
    }

    function init() {
        if (!slots.some(slot => document.querySelector(slot.selector))) return;
        document.addEventListener('click', event => {
            const button = event.target instanceof Element && event.target.closest('button[type="submit"]');
            const form = button && button.form;
            const entry = form && owned.get(form);
            if (!entry || entry.button !== button) return;
            // Keep the theme's existing click handling. Suppress only duplicate
            // forwarding when the browser subsequently emits a submit event.
            const marker = {};
            recentClicks.set(form, marker);
            setTimeout(() => { if (recentClicks.get(form) === marker) recentClicks.delete(form); }, 0);
        }, true);
        document.addEventListener('submit', event => {
            const form = event.target;
            const entry = owned.get(form);
            if (!entry) return;
            if (entry.action && event.agentInvoked === true) {
                const input = form.querySelector('input[name="search"]');
                if (entry.kind !== 'filter' && (!input || !input.value.replace(/["']/g, ' ').trim())) {
                    event.preventDefault();
                    if (typeof event.respondWith === 'function') event.respondWith(Promise.resolve({ error: t[1] }));
                    return;
                }
                nativeSubmitting.add(form);
                return;
            }
            event.preventDefault();
            if (!recentClicks.has(form) && entry.button.isConnected) entry.button.click();
        }, true);
        document.addEventListener('formdata', event => {
            const entry = owned.get(event.target);
            if (entry?.action && nativeSubmitting.has(event.target)) {
                nativeSubmitting.delete(event.target);
                formData(entry, event.formData);
            }
        }, true);
        document.addEventListener('keydown', event => {
            const input = event.target;
            const entry = input instanceof HTMLInputElement && owned.get(input.form);
            if (entry && entry.kind !== 'filter' && input.name === 'search' &&
                event.key === 'Enter' && !event.isComposing) {
                // UniShop already handles Enter with its original click. Do not
                // let the new semantic form also submit implicitly.
                event.preventDefault();
            }
        }, true);
        scan();
        // The UniShop fly-menu copies header HTML into a new body child on
        // resize. Strip copied annotations or adapt one mobile alternative.
        new MutationObserver(records => {
            if (records.some(record => Array.from(record.addedNodes).some(node => node.nodeType === 1 && node.id === 'fly-menu'))) scan();
        }).observe(document.body, { childList: true });
        let pendingResize = false;
        window.addEventListener('resize', () => {
            if (pendingResize) return;
            pendingResize = true;
            requestAnimationFrame(() => { pendingResize = false; scan(); });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
