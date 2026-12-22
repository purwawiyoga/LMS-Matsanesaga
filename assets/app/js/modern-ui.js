/* ==========================================================================
   GarudaCBT Modern UI Shared Runtime
   Theme toggle, Lucide icon hydration, live schedule highlighter, quick filters
   ========================================================================== */
(function (window, document) {
  'use strict';

  var THEME_KEY = 'garudacbt.theme';

  var theme = {
    get: function () {
      try {
        var saved = window.localStorage.getItem(THEME_KEY);
        if (saved === 'dark' || saved === 'light') {
          return saved;
        }
      } catch (e) {}
      return 'light';
    },

    apply: function (mode) {
      var target = mode === 'dark' ? 'dark' : 'light';
      document.documentElement.setAttribute('data-theme', target);
      try {
        window.localStorage.setItem(THEME_KEY, target);
      } catch (e) {}

      var toggles = document.querySelectorAll('.js-theme-toggle');
      for (var i = 0; i < toggles.length; i++) {
        toggles[i].setAttribute('aria-pressed', target === 'dark' ? 'true' : 'false');
        toggles[i].setAttribute(
          'title',
          target === 'dark' ? 'Ganti ke Mode Terang' : 'Ganti ke Mode Gelap'
        );
      }
      return target;
    },

    toggle: function () {
      return this.apply(this.get() === 'dark' ? 'light' : 'dark');
    },

    bindToggles: function () {
      var self = this;
      document.addEventListener('click', function (ev) {
        var btn = ev.target && ev.target.closest ? ev.target.closest('.js-theme-toggle') : null;
        if (!btn) return;
        ev.preventDefault();
        self.toggle();
      });
    }
  };

  function refreshIcons() {
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      try {
        window.lucide.createIcons();
      } catch (e) {}
    }
  }

  function parseMinutes(hhmm) {
    if (!hhmm) return null;
    var m = hhmm.match(/(\d{1,2})[:.](\d{2})/);
    if (!m) return null;
    return parseInt(m[1], 10) * 60 + parseInt(m[2], 10);
  }

  function highlightActiveSchedule(root) {
    var scope = root || document;
    var now = new Date();
    var nowMin = now.getHours() * 60 + now.getMinutes();

    var nodes = scope.querySelectorAll('.jam, [data-time-range]');
    for (var i = 0; i < nodes.length; i++) {
      var el = nodes[i];
      var text = el.getAttribute('data-time-range') || el.textContent || '';
      var match = text.match(/(\d{1,2}[:.]\d{2})\s*(?:-|–|—|s\/d)\s*(\d{1,2}[:.]\d{2})/i);
      if (!match) continue;

      var start = parseMinutes(match[1]);
      var end = parseMinutes(match[2]);
      if (start === null || end === null) continue;

      var isLive = nowMin >= start && nowMin < end;
      el.classList.toggle('is-live-slot', isLive);

      var existingBadge = el.querySelector('.ui-badge-live');
      if (isLive && !existingBadge) {
        var badge = document.createElement('span');
        badge.className = 'ui-badge-live';
        badge.textContent = 'Live';
        var target = el.querySelector('.js-live-slot-target') || el.querySelector('td:last-child') || el;
        target.appendChild(badge);
      } else if (!isLive && existingBadge) {
        existingBadge.parentNode.removeChild(existingBadge);
      }
    }
  }

  function initCardFilter(options) {
    if (!options) return;
    var searchEl = typeof options.searchInput === 'string'
      ? document.querySelector(options.searchInput)
      : options.searchInput;
    var chips = document.querySelectorAll(options.chipSelector || '.js-filter-chip');
    var items = document.querySelectorAll(options.itemSelector || '.js-filter-item');
    var emptyEl = typeof options.emptySelector === 'string'
      ? document.querySelector(options.emptySelector)
      : options.emptySelector;

    if (!items.length) return;

    var activeFilter = 'all';

    function runFilter() {
      var q = searchEl ? (searchEl.value || '').trim().toLowerCase() : '';
      var visibleCount = 0;

      for (var i = 0; i < items.length; i++) {
        var item = items[i];
        var status = (item.getAttribute('data-status') || '').toLowerCase();
        var haystack = (item.getAttribute('data-search') || item.textContent || '').toLowerCase();

        var matchChip =
          activeFilter === 'all' ||
          status.indexOf(activeFilter) !== -1;
        var matchQuery = !q || haystack.indexOf(q) !== -1;

        var show = matchChip && matchQuery;
        item.style.display = show ? '' : 'none';
        if (show) visibleCount++;
      }

      if (emptyEl) {
        emptyEl.classList.toggle('d-none', visibleCount > 0);
      }
    }

    if (searchEl) {
      searchEl.addEventListener('input', runFilter);
    }

    for (var j = 0; j < chips.length; j++) {
      (function (chip) {
        chip.addEventListener('click', function () {
          activeFilter = (chip.getAttribute('data-filter') || 'all').toLowerCase();
          for (var k = 0; k < chips.length; k++) {
            chips[k].classList.toggle('is-active', chips[k] === chip);
          }
          runFilter();
        });
      })(chips[j]);
    }

    runFilter();
  }

  function initMobileScheduleDayFilter() {
    var table = document.getElementById('jadwal-pelajaran');
    var bar = document.getElementById('jadwal-day-filter');
    if (!table || !bar) return;

    // Highlight today's column (JS getDay(): 1=Mon..6=Sat, 0=Sun)
    var dayNum = new Date().getDay();
    var todayIdx = dayNum >= 1 && dayNum <= 6 ? dayNum : 0; // col index 1..6 (0 is JAM)

    if (todayIdx > 0) {
      var headTh = table.querySelector('thead tr th:nth-child(' + (todayIdx + 1) + ')');
      if (headTh) headTh.classList.add('is-today-col');
      var bodyRows = table.querySelectorAll('tbody tr:not(.bg-gradient-fuchsia)');
      for (var r = 0; r < bodyRows.length; r++) {
        var td = bodyRows[r].querySelector('td:nth-child(' + (todayIdx + 1) + ')');
        if (td) td.classList.add('is-today-col');
      }
    }

    var buttons = bar.querySelectorAll('[data-day-col]');
    function applyDay(colVal) {
      var isAll = colVal === 'all';
      var rows = table.querySelectorAll('tr');
      for (var i = 0; i < rows.length; i++) {
        var cells = rows[i].children;
        // Skip break rows with colspan="6"
        if (cells.length === 2 && cells[1].getAttribute('colspan') === '6') {
          cells[1].setAttribute('colspan', isAll ? '6' : '1');
          continue;
        }
        if (cells.length === 2 && cells[1].getAttribute('colspan') === '1' && isAll) {
          cells[1].setAttribute('colspan', '6');
          continue;
        }
        for (var c = 1; c < cells.length; c++) {
          var show = isAll || String(c) === String(colVal);
          cells[c].style.display = show ? '' : 'none';
        }
      }
      for (var b = 0; b < buttons.length; b++) {
        buttons[b].classList.toggle('is-active', buttons[b].getAttribute('data-day-col') === String(colVal));
      }
    }

    for (var j = 0; j < buttons.length; j++) {
      (function (btn) {
        btn.addEventListener('click', function () {
          applyDay(btn.getAttribute('data-day-col'));
        });
      })(buttons[j]);
    }

    // Default to today's column on mobile viewports for effortless reading
    if (window.innerWidth < 768 && todayIdx > 0) {
      applyDay(String(todayIdx));
    } else {
      applyDay('all');
    }
  }

  function initCommandPalette() {
    var modalEl = document.getElementById('uiCommandModal');
    if (!modalEl) return;
    var inputEl = document.getElementById('uiCmdInput');
    var listEl = document.getElementById('uiCmdList');
    var items = [];
    var activeIdx = 0;

    function collectMenuItems() {
      items = [];
      var links = document.querySelectorAll('#tree-menus a.nav-link');
      for (var i = 0; i < links.length; i++) {
        var a = links[i];
        var href = a.getAttribute('href') || '';
        if (!href || href === '#') continue;
        var labelEl = a.querySelector('p');
        var label = labelEl ? labelEl.textContent.trim() : a.textContent.trim();
        if (!label) continue;
        var iconEl = a.querySelector('.nav-icon');
        var iconClass = iconEl ? iconEl.className.replace('nav-icon', '').trim() : 'fas fa-arrow-right';
        var parentTree = a.closest('.has-treeview');
        var groupLabel = '';
        if (parentTree) {
          var parentLink = parentTree.querySelector(':scope > a p');
          if (parentLink) groupLabel = parentLink.textContent.trim();
        }
        items.push({ label: label, href: href, icon: iconClass, group: groupLabel });
      }
    }

    function render(query) {
      var q = (query || '').trim().toLowerCase();
      var filtered = items.filter(function (it) {
        return !q || it.label.toLowerCase().indexOf(q) !== -1 || it.group.toLowerCase().indexOf(q) !== -1;
      });
      activeIdx = 0;
      if (!filtered.length) {
        listEl.innerHTML = '<div class="ui-cmd-empty">Menu tidak ditemukan untuk &ldquo;' + q.replace(/</g, '&lt;') + '&rdquo;</div>';
        return;
      }
      var html = '';
      for (var i = 0; i < filtered.length; i++) {
        var it = filtered[i];
        html += '<a href="' + it.href + '" class="ui-cmd-item' + (i === 0 ? ' is-selected' : '') + '">' +
          '<span class="ui-cmd-item-left"><span class="ui-cmd-item-icon"><i class="' + it.icon + '"></i></span><span>' + it.label + '</span></span>' +
          (it.group ? '<span class="ui-cmd-item-group">' + it.group + '</span>' : '') +
          '</a>';
      }
      listEl.innerHTML = html;
    }

    function openPalette() {
      if (!items.length) collectMenuItems();
      render('');
      if (inputEl) inputEl.value = '';
      if (window.jQuery && window.jQuery.fn.modal) {
        window.jQuery(modalEl).modal('show');
      }
    }

    if (window.jQuery) {
      window.jQuery(modalEl).on('shown.bs.modal', function () {
        if (inputEl) inputEl.focus();
      });
    }

    document.addEventListener('click', function (ev) {
      var btn = ev.target && ev.target.closest ? ev.target.closest('.js-cmd-open') : null;
      if (btn) {
        ev.preventDefault();
        openPalette();
      }
    });

    document.addEventListener('keydown', function (ev) {
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
        ev.preventDefault();
        openPalette();
      }
    });

    if (inputEl) {
      inputEl.addEventListener('input', function () {
        render(inputEl.value);
      });
      inputEl.addEventListener('keydown', function (ev) {
        var rows = listEl.querySelectorAll('.ui-cmd-item');
        if (!rows.length) return;
        if (ev.key === 'ArrowDown') {
          ev.preventDefault();
          activeIdx = (activeIdx + 1) % rows.length;
        } else if (ev.key === 'ArrowUp') {
          ev.preventDefault();
          activeIdx = (activeIdx - 1 + rows.length) % rows.length;
        } else if (ev.key === 'Enter') {
          ev.preventDefault();
          if (rows[activeIdx]) rows[activeIdx].click();
          return;
        } else {
          return;
        }
        for (var i = 0; i < rows.length; i++) {
          rows[i].classList.toggle('is-selected', i === activeIdx);
        }
        if (rows[activeIdx] && rows[activeIdx].scrollIntoView) {
          rows[activeIdx].scrollIntoView({ block: 'nearest' });
        }
      });
    }
  }

  function initCopyToken() {
    document.addEventListener('click', function (ev) {
      var btn = ev.target && ev.target.closest ? ev.target.closest('.js-copy-token') : null;
      if (!btn) return;
      ev.preventDefault();
      var targetEl = document.getElementById('token-view');
      var text = targetEl ? (targetEl.textContent || '').trim() : '';
      if (!text || text.indexOf('-') !== -1) return;

      function markCopied() {
        var orig = btn.innerHTML;
        btn.classList.add('is-copied');
        btn.innerHTML = '<i class="fas fa-check"></i><span>Tersalin!</span>';
        setTimeout(function () {
          btn.classList.remove('is-copied');
          btn.innerHTML = orig;
        }, 1600);
      }

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(markCopied).catch(function () {});
      } else {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); markCopied(); } catch (e) {}
        document.body.removeChild(ta);
      }
    });
  }

  function initClassScheduleSwitcher() {
    var selectEl = document.querySelector('.js-class-select');
    var pills = document.querySelectorAll('.js-grade-pill');
    var panes = document.querySelectorAll('.js-schedule-pane');
    if (!selectEl || !panes.length) return;

    var allOptions = [];
    for (var i = 0; i < selectEl.options.length; i++) {
      allOptions.push({
        value: selectEl.options[i].value,
        text: selectEl.options[i].text,
        grade: selectEl.options[i].getAttribute('data-grade') || ''
      });
    }

    function showPane(tabId) {
      for (var p = 0; p < panes.length; p++) {
        panes[p].classList.toggle('active', panes[p].id === tabId);
      }
      if (panes.length) {
        highlightActiveSchedule(document);
      }
    }

    selectEl.addEventListener('change', function () {
      showPane(selectEl.value);
    });

    for (var j = 0; j < pills.length; j++) {
      (function (pill) {
        pill.addEventListener('click', function () {
          var g = pill.getAttribute('data-grade') || 'all';
          for (var k = 0; k < pills.length; k++) {
            pills[k].classList.toggle('is-active', pills[k] === pill);
          }
          selectEl.innerHTML = '';
          for (var o = 0; o < allOptions.length; o++) {
            var opt = allOptions[o];
            if (g === 'all' || opt.grade === g) {
              var el = document.createElement('option');
              el.value = opt.value;
              el.textContent = opt.text;
              el.setAttribute('data-grade', opt.grade);
              selectEl.appendChild(el);
            }
          }
          if (selectEl.options.length) {
            selectEl.selectedIndex = 0;
            showPane(selectEl.value);
          }
        });
      })(pills[j]);
    }
  }

  // Expose public API
  window.GarudaUI = {
    theme: theme,
    refreshIcons: refreshIcons,
    highlightActiveSchedule: highlightActiveSchedule,
    initCardFilter: initCardFilter,
    initMobileScheduleDayFilter: initMobileScheduleDayFilter,
    initCommandPalette: initCommandPalette,
    initCopyToken: initCopyToken,
    initClassScheduleSwitcher: initClassScheduleSwitcher
  };

  // Immediate theme sync
  theme.apply(theme.get());
  theme.bindToggles();

  function onReady() {
    theme.apply(theme.get());
    refreshIcons();
    highlightActiveSchedule(document);
    initMobileScheduleDayFilter();
    initCommandPalette();
    initCopyToken();
    initClassScheduleSwitcher();
    // Refresh live schedule highlight every 60s
    setInterval(function () {
      highlightActiveSchedule(document);
    }, 60000);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onReady);
  } else {
    onReady();
  }
})(window, document);
