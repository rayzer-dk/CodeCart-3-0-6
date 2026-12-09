/* Consistent one-line admin list names with the original full text on hover.
 * Only name/title columns are enhanced; numeric cells, actions and form inputs are untouched.
 */
(function () {
  'use strict';
  var titleHeader = /(?:^|\s)(?:назва|название|найменування|наименование|name|title|заголовок|модель|model)(?:\s|$)/i;
  function textOf(element) {
    return (element.textContent || '').replace(/\s+/g, ' ').trim();
  }
  function mark(element, title) {
    if (!title || element.classList.contains('ccp-table-ellipsis')) return;
    element.classList.add('ccp-table-ellipsis');
    if (!element.hasAttribute('title')) element.setAttribute('title', title);
  }
  function enhanceCell(cell) {
    if (cell.classList.contains('ccp-table-ellipsis-cell')) return;
    if (cell.querySelector('input,select,textarea,[contenteditable="true"]')) return;
    var special = cell.querySelector('.ccp-blog-name-text, .ccp-table-title');
    var anchor = special || Array.prototype.find.call(cell.querySelectorAll('a'), function (a) {
      return !a.closest('.btn,.cc-quality,.cc-quality-count,.ccp-row-actions') &&
        !a.querySelector('button,input,select') && textOf(a).length > 0;
    });
    var label = anchor;
    if (!label) {
      Array.prototype.some.call(cell.childNodes, function (node) {
        if (node.nodeType !== 3 || !node.textContent.trim()) return false;
        // Preserve spacing around inline labels (e.g. "Store (Default)").
        // Trimming the whole text node used to remove the separator before badges.
        var original = node.textContent;
        var trimmed = original.trim();
        var start = original.indexOf(trimmed);
        var span = document.createElement('span');
        span.textContent = trimmed;
        var fragment = document.createDocumentFragment();
        if (start > 0) fragment.appendChild(document.createTextNode(original.slice(0, start)));
        fragment.appendChild(span);
        var end = start + trimmed.length;
        if (end < original.length) fragment.appendChild(document.createTextNode(original.slice(end)));
        node.parentNode.replaceChild(fragment, node);
        label = span;
        return true;
      });
    }
    if (!label) return;
    var title = textOf(label);
    if (!title) return;
    cell.classList.add('ccp-table-ellipsis-cell');
    mark(label, title);
  }
  // Match the exact localized Actions column, never infer it from position
  // or apply fixed dimensions to third-party buttons.
  function centerActionHeader(table) {
    if (!table.tHead || table.tHead.rows.length !== 1) return;
    var heads = table.tHead.rows[0].cells;
    if (Array.prototype.some.call(heads, function(cell) { return cell.colSpan !== 1 || cell.rowSpan !== 1; })) return;
    Array.prototype.forEach.call(heads, function(head, index) {
      var localized = (document.documentElement.getAttribute('data-ccp-table-actions') || '').trim().toLowerCase();
      var label = textOf(head).toLowerCase();
      if (!(localized && label === localized) && !/^actions?$/.test(label)) return;
      var rows = Array.prototype.reduce.call(table.tBodies, function(all, body) {
        return all.concat(Array.from(body.rows));
      }, []);
      var ordinary = rows.filter(function(row) {
        return row.cells.length === heads.length && Array.prototype.every.call(row.cells, function(cell) { return cell.colSpan === 1 && cell.rowSpan === 1; });
      });
      // For populated lists, confirm the header actually leads to actions.
      if (ordinary.length && !ordinary.some(function(row) {
        return row.cells[index].querySelector('a.btn,button.btn,.ccp-row-actions');
      })) return;
      head.classList.add('ccp-table-action-header');
    });
  }
  function scan() {
    Array.prototype.forEach.call(document.querySelectorAll('#content table.table'), function (table) {
      centerActionHeader(table);
      // Tree names already have native ellipsis/expand controls. Late wrapping
      // of those cells causes visible table-width shifts.
      if (table.classList.contains('cc-category-list-drag') || table.closest('#ccp-product-list, #ccp-blog-list, #form-store, #form-news-list')) { return; }
      var heads = table.querySelectorAll('thead > tr:first-child > th, thead > tr:first-child > td');
      if (!heads.length) return;
      var indexes = [];
      Array.prototype.forEach.call(heads, function (head, i) {
        if (titleHeader.test(textOf(head))) indexes.push(i);
      });
      if (!indexes.length) return;
      Array.prototype.forEach.call(table.querySelectorAll('tbody > tr'), function (row) {
        if (row.cells.length !== heads.length || Array.prototype.some.call(row.cells, function(cell) { return cell.colSpan !== 1 || cell.rowSpan !== 1; })) return;
        Array.prototype.forEach.call(indexes, function (index) {
          if (row.cells && row.cells[index]) enhanceCell(row.cells[index]);
        });
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan);
  else scan();
  if (window.jQuery) window.jQuery(document).ajaxComplete(function () { scan(); });
}());
