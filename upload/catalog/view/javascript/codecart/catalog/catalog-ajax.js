(function(window, document, $) {
    'use strict';

    if (!$ || !window.DOMParser || !window.history || !window.history.pushState) {
        return;
    }

    var request = null;
    var navigating = false;

    function isCatalogPage() {
        return !!document.querySelector('#product-category, #product-search, #product-special, #product-manufacturer');
    }

    function webUrl(value, base) {
        try {
            var url = new URL(value, base ? new URL(base, window.location.href) : window.location.href);
            return (url.protocol === 'http:' || url.protocol === 'https:') && !url.username && !url.password ? url : null;
        } catch (e) { return null; }
    }

    function normalNavigate(url) {
        var safe = webUrl(url);
        if (safe) { window.location.href = safe.href; }
    }

    function sameOrigin(url) {
        var parsed = webUrl(url);
        return !!parsed && parsed.origin === window.location.origin;
    }

    // Only the exact native handlers emitted by catalog templates may survive
    // an AJAX swap. Numeric arguments cannot introduce arbitrary JavaScript.
    function nativeHandler(node, name, value) {
        if (node.namespaceURI !== 'http://www.w3.org/1999/xhtml') return false;
        if (node.localName === 'button' && name === 'onclick') {
            // Legacy native article buttons contain only a Twig JS-escaped URL.
            // Decode for validation, without evaluating the handler.
            if (node.classList.contains('ccp-article-open')) {
                var article = value.match(/^location\.href = \('((?:[a-zA-Z0-9,._]|\\u[0-9a-fA-F]{4})+)'\);$/);
                if (article) return !!webUrl(article[1].replace(/\\u([0-9a-fA-F]{4})/g, function(_, hex) {
                    return String.fromCharCode(parseInt(hex, 16));
                }));
            }
            return /^(?:cart\.add\('[0-9]+'(?:,\s*'[0-9]+(?:\.[0-9]+)?')?\)|(?:wishlist|compare)\.add\('[0-9]+'\));$/.test(value);
        }
        return node.localName === 'select' && name === 'onchange' &&
            /^(input-sort|input-limit)$/.test(node.id) &&
            value === 'if (window.CodeCartCatalogAjax) { window.CodeCartCatalogAjax.navigate(this.value); } else { location = this.value; }' &&
            Array.prototype.every.call(node.options, function(option) {
                return sameOrigin(option.value);
            });
    }

    function safeAttributeUrl(node, name, value, base) {
        if (value === '') { return true; }
        if (webUrl(value, base)) { return true; }
        try {
            var protocol = new URL(value, new URL(base || window.location.href, window.location.href)).protocol;
            if (node.localName === 'a' && name === 'href' && (protocol === 'mailto:' || protocol === 'tel:')) return true;
        } catch (ignore) {}
        return node.localName === 'img' && name === 'src' &&
            /^data:image\/(?:png|gif|jpe?g|webp|avif);base64,[a-z0-9+/=\s]+$/i.test(value);
    }

    function safeFragment(root, base) {
        var nodes = [root].concat(Array.from(root.querySelectorAll('*')));
        return nodes.every(function(node) {
            var tag = node.localName.toLowerCase();
            // Active embedded documents and nested templates are not part of
            // the supported catalog fragment contract.
            if (/^(iframe|frame|frameset|object|embed|applet|base|meta|link|template|foreignobject|animate|animatemotion|animatetransform|set|discard)$/.test(tag)) return false;
            return Array.prototype.every.call(node.attributes, function(attr) {
                var name = attr.name.toLowerCase(), value = attr.value;
                if (name.indexOf('on') === 0) return nativeHandler(node, name, value);
                if (name === 'srcdoc' || name === 'is') return false;
                if (/^(href|src|xlink:href|action|formaction|poster|data|background)$/.test(name)) {
                    return safeAttributeUrl(node, name, value, base);
                }
                // srcset is a separate URL-list grammar. Reject active schemes
                // without disallowing ordinary responsive image candidates.
                if (name === 'srcset' && /(?:javascript:|vbscript:|data:text\/html)/i.test(value.replace(/[\x00-\x20]/g,''))) return false;
                return true;
            });
        });
    }

    function syncSingle(parsed, selector, attribute, base) {
        var incoming = parsed.querySelector(selector);
        var current = document.querySelector(selector);
        var value = incoming && incoming.getAttribute(attribute || 'content');
        if (attribute && incoming && (!value || !webUrl(value, base))) incoming = null;
        if (!incoming) {
            if (current && current.parentNode) current.parentNode.removeChild(current);
            return;
        }
        // Rebuild metadata rather than cloning potentially active attributes.
        if (!current) {
            current = document.createElement(attribute ? 'link' : 'meta');
            if (attribute) current.rel = 'canonical';
            else current.name = incoming.getAttribute('name');
            document.head.appendChild(current);
        }
        current.setAttribute(attribute || 'content', attribute ? webUrl(value, base).href : (value || ''));
    }

    function syncAlternates(parsed, base) {
        Array.prototype.forEach.call(document.querySelectorAll('link[rel="alternate"][hreflang]'), function(node) {
            if (node.parentNode) node.parentNode.removeChild(node);
        });
        Array.prototype.forEach.call(parsed.querySelectorAll('link[rel="alternate"][hreflang]'), function(node) {
            var href = webUrl(node.getAttribute('href') || '', base);
            if (!href || !node.getAttribute('href')) return;
            var link = document.createElement('link');
            link.rel = 'alternate';
            link.hreflang = node.getAttribute('hreflang');
            link.href = href.href;
            document.head.appendChild(link);
        });
    }

    function safeReplace(html, url, pushState) {
        var parsed = new DOMParser().parseFromString(html, 'text/html');
        var incoming = parsed.querySelector('#content');
        var current = document.querySelector('#content');

        if (!incoming || !current) {
            return false;
        }

        // Never retry rejected active markup as a full document automatically.
        if (!safeFragment(incoming, url)) { return null; }

        // CodeCart PRO module assets are intentionally loaded on demand. If AJAX
        // navigation reaches a layout that needs an engine which was not part of
        // the current page, do a normal navigation so the new document can load
        // its CSS/JS in the regular OpenCart asset pipeline.
        if (incoming.querySelector('.ccp-native-module--carousel, .ccp-native-product-module--carousel, .ccp-sidebar-module, .ccp-filter-module') && !window.CodeCartNativeModules) {
            return false;
        }
        if (incoming.querySelector('[data-ccp-slider]') && !window.CodeCartSlider) {
            return false;
        }

        // Third-party modules often inject inline scripts into catalog output.
        // Instead of attempting to re-run unknown code, fall back to a normal page load.
        if (incoming.querySelector('script')) { return false; }

        current.className = incoming.className;
        var fragment = document.createDocumentFragment();
        Array.prototype.forEach.call(incoming.childNodes, function(node) { fragment.appendChild(document.importNode(node, true)); });
        current.replaceChildren(fragment);

        if (parsed.title) {
            document.title = parsed.title;
        }

        syncSingle(parsed, 'link[rel="canonical"]', 'href', url);
        syncSingle(parsed, 'meta[name="robots"]');
        syncSingle(parsed, 'meta[name="description"]');
        syncAlternates(parsed, url);

        if (pushState !== false) {
            window.history.pushState({codecartCatalogAjax: true}, '', url);
        }

        if (window.CodeCartApplyProductDisplay) {
            window.CodeCartApplyProductDisplay(true);
        }

        $('[data-toggle="tooltip"]').tooltip({container: 'body'});
        $(document).trigger('codecart:content-updated', [current]);
        $(document).trigger('codecart:catalogUpdated', [url]);

        var target = $('#content');
        if (target.length) {
            $('html, body').stop(true).animate({scrollTop: Math.max(0, target.offset().top - 12)}, 180);
        }

        return true;
    }

    function navigate(url, options) {
        options = options || {};

        if (!isCatalogPage() || !url || !sameOrigin(url) || navigating) {
            if (url && !navigating) { normalNavigate(url); }
            return;
        }

        navigating = true;
        $('body').addClass('ccp-catalog-loading');
        $('#content').attr('aria-busy', 'true');

        if (request && request.readyState !== 4) {
            request.abort();
        }

        request = $.ajax({
            url: url,
            type: 'get',
            dataType: 'html',
            cache: false,
            headers: {'X-CodeCart-Catalog-Ajax': '1'},
            timeout: 15000,
            success: function(html) {
                var result = safeReplace(html, url, options.pushState);
                if (result === null) {
                    if (window.CodeCartUI) window.CodeCartUI.error(null);
                    return;
                }
                if (!result) normalNavigate(url);
            },
            error: function(xhr, status) {
                if (status !== 'abort') {
                    normalNavigate(url);
                }
            },
            complete: function() {
                navigating = false;
                $('body').removeClass('ccp-catalog-loading');
                $('#content').removeAttr('aria-busy');
            }
        });
    }

    $(document).on('click', '#content .pagination a', function(event) {
        if (!isCatalogPage() || event.which !== 1 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        var href = this.href;
        if (!href || !sameOrigin(href)) {
            return;
        }

        event.preventDefault();
        navigate(href);
    });

    window.addEventListener('popstate', function() {
        // Full reload on Back/Forward keeps third-party filters and side columns exact.
        window.location.reload();
    });

    window.CodeCartCatalogAjax = {
        navigate: navigate
    };
})(window, document, window.jQuery);
