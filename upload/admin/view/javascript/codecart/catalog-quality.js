(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  ready(function () {
    var tables = document.querySelectorAll('.cc-quality-table[data-quality-url]');
    if (!tables.length || !window.fetch) { return; }

    var enabled = true;

    function setEnabled(value) {
      enabled = value;
      
      Array.prototype.forEach.call(tables, function (table) {
        table.classList.toggle('cc-quality-off', !enabled);
        var button = table.closest('.panel').querySelector('.cc-quality-toggle');
        if (button) {
          button.classList.toggle('active', enabled);
          button.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        }
      });
      if (enabled) {
        Array.prototype.forEach.call(tables, function (table) {
          if (table.ccQualityQueueVisible) { table.ccQualityQueueVisible(); }
        });
      }
    }

    Array.prototype.forEach.call(tables, function (table) {
      var url = table.getAttribute('data-quality-url');
      var countLabel = table.getAttribute('data-quality-count') || '';
      var chips = table.querySelectorAll('[data-quality-id]');
      var pending = [];
      var busy = false;
      var scheduled = null;
      var observer = null;

      function add(chip) {
        if (!enabled || chip.dataset.qualityLoaded === '1' || (chip.dataset.qualityQueued === '1' || chip.dataset.qualityQueued === '2')) { return; }
        if (!/^[1-9][0-9]*$/.test(chip.getAttribute('data-quality-id'))) { return; }
        chip.dataset.qualityQueued = '1';
        pending.push(chip);
        schedule(60);
      }

      function schedule(delay) {
        if (enabled && !document.hidden && !busy && pending.length && scheduled === null) {
          scheduled = window.setTimeout(next, delay);
        }
      }

      function next() {
        scheduled = null;
        if (!enabled || document.hidden || busy || !pending.length) { return; }
        var batch = pending.splice(0, 40);
        batch.forEach(function (chip) { chip.dataset.qualityQueued = '2'; });
        var ids = batch.map(function (chip) { return chip.getAttribute('data-quality-id'); });
        busy = true;
        var join = url.indexOf('?') === -1 ? '?' : '&';
        fetch(url + join + 'ids=' + encodeURIComponent(ids.join(',')), {
          method: 'GET',
          credentials: 'same-origin',
          cache: 'no-store',
          headers: {'Accept': 'application/json'}
        }).then(function (response) {
          if (!response.ok) { throw new Error('quality unavailable'); }
          return response.json();
        }).then(function (body) {
          batch.forEach(function (chip) {
            var info = body.items && body.items[chip.getAttribute('data-quality-id')];
            if (!info || typeof info.percent !== 'number') {
              chip.dataset.qualityLoaded = '1';
              return;
            }
            var percentage = Math.max(0, Math.min(100, Math.round(info.percent)));
            var badge = chip.querySelector('.cc-quality-score');
            if (badge) {
              badge.textContent = String(percentage);
              badge.style.setProperty('--cc-quality-percent', percentage + '%');
              // The track centerline sits at 88% of the radius; round caps
              // follow the exact end of the clockwise arc, not a second gauge.
              var angle = percentage * Math.PI / 50;
              badge.style.setProperty('--cc-quality-end-x', (50 + 44 * Math.sin(angle)).toFixed(3) + '%');
              badge.style.setProperty('--cc-quality-end-y', (50 - 44 * Math.cos(angle)).toFixed(3) + '%');
              badge.className = 'cc-quality-score ' + (
                percentage >= 90 ? 'is-complete' :
                percentage >= 70 ? 'is-good' :
                percentage >= 50 ? 'is-medium' : 'is-low') +
                (percentage > 0 && percentage < 100 ? ' is-partial' : '');
            }
            var missing = Array.isArray(info.missing) ? info.missing : [];
            var message = percentage + '% (' + info.complete + '/' + info.total + ')';
            if (missing.length) { message += '\n' + missing.join('\n'); }
            chip.title = message;
            chip.setAttribute('aria-label', message.replace(/\n/g, '; '));
            if (typeof info.count === 'number') {
              var counter = chip.querySelector('.cc-quality-count');
              if (counter) {
                var countValue = counter.querySelector('.cc-quality-count-number');
                if (countValue) {
                  countValue.textContent = info.count.toLocaleString();
                } else {
                  counter.textContent = info.count.toLocaleString();
                }
                counter.title = countLabel;
                counter.hidden = false;
              }
            }
            chip.dataset.qualityLoaded = '1';
            if (observer) { observer.unobserve(chip); }
          });
        }).catch(function () {
          batch.forEach(function (chip) {
            chip.dataset.qualityLoaded = '1';
            chip.title = '—';
            var badge = chip.querySelector('.cc-quality-score');
            if (badge) { badge.textContent = '—'; }
          });
        }).then(function () {
          busy = false;
          schedule(80);
        });
      }

      function queueVisible() {
        if (!enabled || document.hidden) { return; }
        Array.prototype.forEach.call(chips, function (chip) {
          if (chip.dataset.qualityLoaded === '1') { return; }
          var rect = chip.getBoundingClientRect();
          if (rect.top < window.innerHeight + 200 && rect.bottom > -200) {
            add(chip);
          }
        });
        schedule(60);
      }
      table.ccQualityQueueVisible = queueVisible;
      document.addEventListener('visibilitychange', function () {
        if (document.hidden && scheduled !== null) {
          window.clearTimeout(scheduled);
          scheduled = null;
        } else if (!document.hidden) {
          queueVisible();
        }
      });

      if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(function (entries) {
          entries.forEach(function (entry) {
            if (entry.isIntersecting) { add(entry.target); }
          });
        }, {rootMargin: '150px 0px'});
        Array.prototype.forEach.call(chips, function (chip) { observer.observe(chip); });
      } else {
        // On older browsers only the rows visible in the viewport are fetched.
        var visibilityTimer = null;
        function scheduleVisible() {
          if (document.hidden || visibilityTimer !== null) { return; }
          visibilityTimer = window.setTimeout(function () {
            visibilityTimer = null;
            queueVisible();
          }, 100);
        }
        window.addEventListener('scroll', scheduleVisible, {passive: true});
        window.addEventListener('resize', scheduleVisible);
      }
      var toggle = table.closest('.panel').querySelector('.cc-quality-toggle');
      if (toggle) { toggle.remove(); }
    });

    setEnabled(enabled);
  });
}());
