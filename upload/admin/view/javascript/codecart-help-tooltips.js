/* Use the native field tooltip; fold only non-interactive explanatory text. */
(function () {
  'use strict';
  var helpSelector = '.help-block, .form-text';
  var protectedSelector = '.alert, .invalid-feedback, .has-error, .text-danger, .text-warning, .text-success, [role="alert"], [role="status"]';
  function normalize(text) { return (text || '').trim().replace(/\s+/g, ' '); }
  function enhanceGroup(group) {
    var label = group.querySelector('label.control-label, label[for], .control-label');
    // Legacy checkbox/radio and simple fields often use plain labels. Only
    // infer the target when the group has exactly one label and one control.
    if (!label) {
      var labels = Array.from(group.querySelectorAll('label')).filter(function (item) { return item.closest('.form-group') === group; });
      var controls = Array.from(group.querySelectorAll('input:not([type="hidden"]), select, textarea')).filter(function (item) { return item.closest('.form-group') === group; });
      if (labels.length === 1 && controls.length === 1) { label = labels[0]; }
    }
    if (!label || label.closest('.form-group') !== group) { return; }
    var native = label.querySelector('[data-toggle="tooltip"], [data-bs-toggle="tooltip"]');
    if (!native && label.matches('[data-toggle="tooltip"], [data-bs-toggle="tooltip"]')) { native = label; }
    var existing = label.querySelector('.ccp-admin-help-icon');
    if (!existing && label.nextElementSibling && label.nextElementSibling.classList.contains('ccp-admin-help-icon')) { existing = label.nextElementSibling; }
    var descriptions = [];
    var blocks = group.querySelectorAll(helpSelector);
    for (var i = 0; i < blocks.length; i++) {
      var help = blocks[i];
      if (help.closest('.form-group') !== group || help.closest('label') ||
          help.hasAttribute('data-ccp-help-folded') || help.closest(protectedSelector) ||
          help.querySelector('a, button, input, select, textarea, code, pre, ul, ol, table, strong, b, .text-danger, .text-warning, .text-success, .fa-exclamation-triangle, .fa-triangle-exclamation')) { continue; }
      var text = normalize(help.textContent);
      if (text) { descriptions.push({node: help, text: text}); }
    }
    if (!descriptions.length) { return; }
    var trigger = native || existing;
    if (!trigger) {
      trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'ccp-admin-help-icon';
      trigger.setAttribute('data-toggle', 'tooltip');
      var icon = document.createElement('i');
      icon.className = 'fa-solid fa-circle-question';
      icon.setAttribute('aria-hidden', 'true');
      trigger.appendChild(icon);
      if (label.querySelector('input, select, textarea')) { label.insertAdjacentElement('afterend', trigger); }
      else { label.appendChild(trigger); }
    }
    var original = trigger.getAttribute('data-original-title') || trigger.getAttribute('title') || '';
    var combined = original;
    var normalized = normalize(original);
    descriptions.forEach(function (item) {
      if (normalized.indexOf(item.text) === -1) {
        combined += (combined ? ' — ' : '') + item.text;
        normalized = normalize(combined);
      }
    });
    if (trigger.tagName === 'SPAN' && !trigger.hasAttribute('tabindex')) { trigger.tabIndex = 0; }
    if (combined !== original || !original) {
      var $ = window.jQuery;
      if ($ && $.fn.tooltip) {
        var $trigger = $(trigger);
        if ($trigger.data('bs.tooltip')) { $trigger.tooltip('destroy'); }
        trigger.setAttribute('title', combined);
        trigger.setAttribute('data-original-title', combined);
        trigger.setAttribute('data-html', 'false');
        $trigger.tooltip({container: 'body', placement: 'top', trigger: 'hover focus', html: false});
      } else {
        trigger.setAttribute('title', combined);
      }
    }
    if (trigger.classList.contains('ccp-admin-help-icon')) { trigger.setAttribute('aria-label', combined); }
    descriptions.forEach(function (item) {
      item.node.setAttribute('data-ccp-help-folded', '1');
      item.node.hidden = true;
    });
  }
  function repairFallbackImage() {
    var thumb = document.querySelector('#tab-image #thumb-custom-no-image, #tab-image #thumb-catalog-fallback-image');
    if (!thumb) { return; }
    var reference = document.querySelector('#tab-image #thumb-logo img[data-placeholder], #tab-image #thumb-icon img[data-placeholder]');
    var img = thumb.querySelector('img');
    var placeholder = (img && img.getAttribute('data-placeholder')) || (reference && reference.getAttribute('data-placeholder'));
    if (!placeholder) { return; }
    if (!img) {
      img = document.createElement('img');
      img.alt = '';
      thumb.appendChild(img);
    }
    img.setAttribute('data-placeholder', placeholder);
    if (!img.getAttribute('src') || (img.complete && img.naturalWidth === 0)) {
      if (img.getAttribute('src') !== placeholder) { img.setAttribute('src', placeholder); }
    }
  }
  function enhance(root) {
    if (root.matches && root.matches('.form-group')) { enhanceGroup(root); }
    var groups = root.querySelectorAll ? root.querySelectorAll('.form-group') : [];
    for (var i = 0; i < groups.length; i++) { enhanceGroup(groups[i]); }
    repairFallbackImage();
  }
  function init() {
    enhance(document);
    document.addEventListener('error', function (event) {
      if (event.target.matches && event.target.matches('#tab-image #thumb-custom-no-image img, #tab-image #thumb-catalog-fallback-image img')) {
        repairFallbackImage();
      }
    }, true);
    if (window.MutationObserver) {
      var observer = new MutationObserver(function (mutations) {
        var groups = new Set();
        mutations.forEach(function (mutation) {
          mutation.addedNodes.forEach(function (node) {
            if (node.nodeType !== 1) { return; }
            if (node.matches('.form-group')) { groups.add(node); }
            if (node.matches(helpSelector + ', .control-label') && node.closest('.form-group')) { groups.add(node.closest('.form-group')); }
            node.querySelectorAll('.form-group').forEach(function (group) { groups.add(group); });
            node.querySelectorAll(helpSelector).forEach(function (help) {
              var group = help.closest('.form-group');
              if (group) { groups.add(group); }
            });
          });
        });
        if (groups.size) { groups.forEach(enhanceGroup); repairFallbackImage(); }
      });
      observer.observe(document.body, {childList: true, subtree: true});
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, {once: true});
  } else { init(); }
})();
