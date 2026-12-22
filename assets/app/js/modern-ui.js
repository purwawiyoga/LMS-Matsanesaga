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

  function initMiniCalendar() {
    var containers = document.querySelectorAll('[data-mini-calendar]');
    if (!containers.length) return;

    var months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    var weekdays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

    for (var idx = 0; idx < containers.length; idx++) {
      (function (el) {
        var now = new Date();
        var viewYear = now.getFullYear();
        var viewMonth = now.getMonth();

        function render() {
          var firstDay = new Date(viewYear, viewMonth, 1);
          var startOffset = (firstDay.getDay() + 6) % 7; // Monday = 0
          var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
          var prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

          var html = '<div class="ed-cal-head">' +
            '<div class="ed-cal-month">' + months[viewMonth] + ' ' + viewYear + '</div>' +
            '<div class="ed-cal-nav">' +
              '<button type="button" class="ed-cal-btn js-cal-prev" aria-label="Bulan sebelumnya"><i class="fas fa-chevron-left"></i></button>' +
              '<button type="button" class="ed-cal-btn js-cal-next" aria-label="Bulan berikutnya"><i class="fas fa-chevron-right"></i></button>' +
            '</div>' +
          '</div>' +
          '<div class="ed-cal-weekdays">';

          for (var w = 0; w < 7; w++) {
            html += '<span>' + weekdays[w] + '</span>';
          }
          html += '</div><div class="ed-cal-days">';

          for (var p = startOffset - 1; p >= 0; p--) {
            html += '<span class="ed-cal-day is-other">' + (prevMonthDays - p) + '</span>';
          }

          for (var d = 1; d <= daysInMonth; d++) {
            var isToday = (viewYear === now.getFullYear() && viewMonth === now.getMonth() && d === now.getDate());
            var dow = (startOffset + d - 1) % 7;
            var isWeekend = (dow === 6);
            var cls = 'ed-cal-day' + (isToday ? ' is-today' : '') + (isWeekend && !isToday ? ' is-weekend' : '');
            html += '<span class="' + cls + '">' + d + '</span>';
          }

          var totalCells = startOffset + daysInMonth;
          var trailing = totalCells % 7 === 0 ? 0 : (7 - (totalCells % 7));
          for (var t = 1; t <= trailing; t++) {
            html += '<span class="ed-cal-day is-other">' + t + '</span>';
          }

          html += '</div>';
          el.innerHTML = html;

          var prevBtn = el.querySelector('.js-cal-prev');
          var nextBtn = el.querySelector('.js-cal-next');
          if (prevBtn) {
            prevBtn.addEventListener('click', function () {
              viewMonth--;
              if (viewMonth < 0) { viewMonth = 11; viewYear--; }
              render();
            });
          }
          if (nextBtn) {
            nextBtn.addEventListener('click', function () {
              viewMonth++;
              if (viewMonth > 11) { viewMonth = 0; viewYear++; }
              render();
            });
          }
        }

        render();
      })(containers[idx]);
    }
  }

  var activeChart = null;
  function initDashboardChart() {
    var canvas = document.getElementById('edOverviewChart');
    if (!canvas || typeof window.Chart === 'undefined') return;

    var labels = [];
    var values = [];
    try {
      labels = JSON.parse(canvas.getAttribute('data-chart-labels') || '[]');
      values = JSON.parse(canvas.getAttribute('data-chart-values') || '[]');
    } catch (e) {
      return;
    }
    if (!labels.length) return;

    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    var gridColor = isDark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(15, 23, 42, 0.06)';
    var tickColor = isDark ? '#94a3b8' : '#64748b';
    var palette = ['#2563eb', '#3b82f6', '#0284c7', '#10b981', '#7c3aed', '#f97316', '#f59e0b', '#0ea5e9'];
    var colors = values.map(function (_, i) { return palette[i % palette.length]; });

    if (activeChart && typeof activeChart.destroy === 'function') {
      activeChart.destroy();
    }

    var ctx = canvas.getContext('2d');
    // Chart.js v2.9.3 compatible options
    activeChart = new window.Chart(ctx, {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [{
          label: 'Jumlah Data',
          data: values,
          backgroundColor: colors,
          hoverBackgroundColor: '#ea580c',
          borderWidth: 0,
          barPercentage: 0.62,
          categoryPercentage: 0.72
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        legend: { display: false },
        tooltips: {
          backgroundColor: isDark ? '#1e293b' : '#0f172a',
          titleFontFamily: "'Plus Jakarta Sans', sans-serif",
          bodyFontFamily: "'JetBrains Mono', monospace",
          cornerRadius: 10,
          xPadding: 12,
          yPadding: 10,
          displayColors: true
        },
        scales: {
          xAxes: [{
            gridLines: { display: false, drawBorder: false },
            ticks: {
              fontColor: tickColor,
              fontFamily: "'Plus Jakarta Sans', sans-serif",
              fontSize: 11,
              fontStyle: '600'
            }
          }],
          yAxes: [{
            gridLines: {
              color: gridColor,
              zeroLineColor: gridColor,
              borderDash: [4, 4],
              drawBorder: false
            },
            ticks: {
              beginAtZero: true,
              fontColor: tickColor,
              fontFamily: "'JetBrains Mono', monospace",
              fontSize: 11,
              maxTicksLimit: 5,
              precision: 0
            }
          }]
        }
      }
    });
  }

  // Re-theme Chart.js when theme toggles
  var origApply = theme.apply;
  theme.apply = function (mode) {
    var result = origApply.call(theme, mode);
    if (document.getElementById('edOverviewChart')) {
      setTimeout(initDashboardChart, 20);
    }
    return result;
  };

  function initSubpagePolish() {
    var wrapper = document.querySelector('.content-wrapper');
    if (!wrapper) return;

    // 1. Auto-inject breadcrumb eyebrow into Mini Deep Royal Banner on sub-pages
    if (!document.body.classList.contains('siswa-modern-shell') && !wrapper.querySelector('.ed-bento-shell')) {
      var header = wrapper.querySelector(':scope > section.content-header');
      var h1 = header ? header.querySelector('h1') : null;
      if (h1 && !header.querySelector('.ui-subpage-crumb')) {
        var activeLink = document.querySelector('#tree-menus a.nav-link.active');
        var groupLabel = '';
        var activeLabel = '';
        if (activeLink) {
          var pEl = activeLink.querySelector('p');
          activeLabel = pEl ? pEl.textContent.trim() : activeLink.textContent.trim();
          var parentTree = activeLink.closest('.has-treeview');
          if (parentTree) {
            var parentP = parentTree.querySelector(':scope > a p');
            if (parentP) groupLabel = parentP.textContent.trim();
          }
        }
        var crumb = document.createElement('div');
        crumb.className = 'ui-subpage-crumb';
        var html = '<span class="ui-crumb-dot"></span>';
        if (groupLabel && groupLabel !== activeLabel) {
          html += '<span>' + groupLabel.replace(/[<>]/g, '') + '</span><i class="fas fa-chevron-right"></i>';
        }
        if (activeLabel) {
          html += '<span>' + activeLabel.replace(/[<>]/g, '') + '</span>';
        } else {
          html += '<span>Portal Akademik</span>';
        }
        crumb.innerHTML = html;
        if (h1.parentNode) {
          h1.parentNode.insertBefore(crumb, h1);
        }
      }
    }

    // 2. Auto-wrap wide tables in smooth horizontal scroll guard (skip print/editor/guru-grid)
    var tables = wrapper.querySelectorAll('section.content .card-body table.table');
    for (var i = 0; i < tables.length; i++) {
      var tbl = tables[i];
      if (tbl.id === 'list-guru') continue;
      if (tbl.closest('.table-responsive, #for-siswa, [id*="print"], page, .note-editor, .modal')) continue;
      var scroller = document.createElement('div');
      scroller.className = 'table-responsive ui-table-scroll';
      tbl.parentNode.insertBefore(scroller, tbl);
      scroller.appendChild(tbl);
    }

    // 3. Global safe avatar fallback across sub-pages
    var imgs = wrapper.querySelectorAll('img.avatar, img.img-thumbnail, img.img-circle, img.ui-guru-avatar');
    for (var k = 0; k < imgs.length; k++) {
      (function (img) {
        if (img.getAttribute('data-fallback-bound')) return;
        img.setAttribute('data-fallback-bound', '1');
        img.addEventListener('error', function () {
          if (img.getAttribute('data-fallback-done')) return;
          img.setAttribute('data-fallback-done', '1');
          var base = (typeof window.base_url === 'string' ? window.base_url : '/');
          img.src = base + 'assets/img/user.jpg';
        });
      })(imgs[k]);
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
    initClassScheduleSwitcher: initClassScheduleSwitcher,
    initMiniCalendar: initMiniCalendar,
    initDashboardChart: initDashboardChart,
    initSubpagePolish: initSubpagePolish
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
    initMiniCalendar();
    initDashboardChart();
    initSubpagePolish();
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
