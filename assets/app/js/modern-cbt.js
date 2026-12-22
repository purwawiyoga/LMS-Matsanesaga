/* ==========================================================================
   GarudaCBT Interactive Exam Room Enhancements (Client-Side Safe Layer)
   Progress bar, dynamic timer color, Ragu-ragu flags (sessionStorage),
   bottom-sheet filters, A-/A+ font scaling, option highlight, keyboard nav
   ========================================================================== */
(function (window, document, $) {
  'use strict';

  var FONT_KEY = 'garudacbt.examFontScale';
  var MIN_SCALE = 0.875;
  var MAX_SCALE = 1.375;
  var STEP_SCALE = 0.125;

  var state = {
    jadwalId: '',
    siswaId: '',
    raguKey: '',
    raguSet: {},
    currentNomor: 1,
    totalSoal: 0,
    terjawab: 0,
    activeFilter: 'all',
    fontScale: 1
  };

  function loadRagu() {
    state.raguSet = {};
    if (!state.raguKey) return;
    try {
      var raw = window.sessionStorage.getItem(state.raguKey);
      if (raw) {
        var arr = JSON.parse(raw);
        if (Array.isArray(arr)) {
          for (var i = 0; i < arr.length; i++) {
            state.raguSet[String(arr[i])] = true;
          }
        }
      }
    } catch (e) {}
  }

  function saveRagu() {
    if (!state.raguKey) return;
    try {
      var arr = [];
      for (var k in state.raguSet) {
        if (state.raguSet.hasOwnProperty(k) && state.raguSet[k]) {
          arr.push(Number(k));
        }
      }
      window.sessionStorage.setItem(state.raguKey, JSON.stringify(arr));
    } catch (e) {}
  }

  function applyFontScale(scale) {
    var clamped = Math.max(MIN_SCALE, Math.min(MAX_SCALE, scale));
    clamped = Math.round(clamped * 1000) / 1000;
    state.fontScale = clamped;
    document.documentElement.style.setProperty('--cbt-font-size', clamped + 'rem');
    try {
      window.localStorage.setItem(FONT_KEY, String(clamped));
    } catch (e) {}
  }

  function syncOptionHighlights() {
    var labels = document.querySelectorAll('#konten-jawaban .container-jawaban');
    for (var i = 0; i < labels.length; i++) {
      var input = labels[i].querySelector('input');
      labels[i].classList.toggle('is-selected', !!(input && input.checked));
    }
  }

  function updateRaguButton() {
    var btn = document.getElementById('btn-ragu');
    if (!btn) return;
    var active = !!state.raguSet[String(state.currentNomor)];
    btn.classList.toggle('is-active', active);
    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    var label = btn.querySelector('.js-ragu-label');
    if (label) {
      label.textContent = active ? 'Ditandai' : 'Ragu';
    }
  }

  function countRagu() {
    var count = 0;
    for (var k in state.raguSet) {
      if (state.raguSet.hasOwnProperty(k) && state.raguSet[k]) count++;
    }
    return count;
  }

  function decorateModalBoxes() {
    var modal = document.getElementById('konten-modal');
    if (!modal) return;
    var boxes = modal.querySelectorAll('[id^="box"]');
    var answeredCount = 0;
    var totalCount = boxes.length;
    var raguCount = 0;

    for (var i = 0; i < boxes.length; i++) {
      var box = boxes[i];
      var match = box.id.match(/^box(\d+)$/);
      if (!match) continue;
      var num = match[1];
      var isCurrent = String(state.currentNomor) === num;
      var isRagu = !!state.raguSet[num];
      var btn = box.querySelector('#btn' + num) || box.querySelector('button, a');
      var hasBadge = !!box.querySelector('#badge' + num);
      var isAnswered = hasBadge || (btn && btn.classList.contains('btn-primary'));

      if (isAnswered) answeredCount++;
      if (isRagu) raguCount++;

      box.classList.toggle('cbt-is-current', isCurrent);
      box.classList.toggle('cbt-is-ragu', isRagu);

      var show = true;
      if (state.activeFilter === 'unanswered') {
        show = !isAnswered;
      } else if (state.activeFilter === 'ragu') {
        show = isRagu;
      }
      box.classList.toggle('cbt-filter-hidden', !show);
    }

    var totalForSummary = state.totalSoal > 0 ? state.totalSoal : totalCount;
    var unanswered = Math.max(0, totalForSummary - answeredCount);

    var elAns = document.getElementById('cbt-count-answered');
    var elRagu = document.getElementById('cbt-count-ragu');
    var elUn = document.getElementById('cbt-count-unanswered');
    if (elAns) elAns.textContent = answeredCount;
    if (elRagu) elRagu.textContent = raguCount;
    if (elUn) elUn.textContent = unanswered;

    var emptyNotice = document.getElementById('cbt-modal-empty');
    if (emptyNotice) {
      var visible = modal.querySelectorAll('[id^="box"]:not(.cbt-filter-hidden)').length;
      emptyNotice.classList.toggle('d-none', visible > 0 || totalCount === 0);
    }
  }

  function updateProgressBar() {
    var total = Number(state.totalSoal) || 0;
    var answered = Number(state.terjawab) || 0;
    var pct = total > 0 ? Math.min(100, Math.round((answered / total) * 100)) : 0;

    var fill = document.getElementById('cbt-progress-fill');
    var metaText = document.getElementById('cbt-progress-text');
    var totalLabel = document.getElementById('cbt-total-soal');
    var pctLabel = document.getElementById('cbt-progress-pct');

    if (fill) fill.style.width = pct + '%';
    if (metaText) metaText.textContent = answered + ' dari ' + total + ' soal terjawab';
    if (totalLabel) totalLabel.textContent = total > 0 ? '/ ' + total : '';
    if (pctLabel) pctLabel.textContent = pct + '%';
  }

  function updateTimerState(remainingText) {
    var pill = document.getElementById('cbt-timer-pill');
    if (!pill || !remainingText) return;
    var parts = String(remainingText).split(':');
    if (parts.length !== 3) {
      pill.classList.remove('is-warning', 'is-danger');
      return;
    }
    var h = parseInt(parts[0], 10) || 0;
    var m = parseInt(parts[1], 10) || 0;
    var s = parseInt(parts[2], 10) || 0;
    var totalSec = h * 3600 + m * 60 + s;

    pill.classList.toggle('is-danger', totalSec > 0 && totalSec <= 300);
    pill.classList.toggle('is-warning', totalSec > 300 && totalSec <= 600);
  }

  function syncQuestionState(info) {
    if (info) {
      if (typeof info.nomor !== 'undefined') state.currentNomor = Number(info.nomor) || state.currentNomor;
      if (typeof info.total !== 'undefined') state.totalSoal = Number(info.total) || state.totalSoal;
      if (typeof info.terjawab !== 'undefined') state.terjawab = Number(info.terjawab);
    }
    updateProgressBar();
    updateRaguButton();
    syncOptionHighlights();
    decorateModalBoxes();
  }

  function toggleRagu() {
    var key = String(state.currentNomor);
    if (state.raguSet[key]) {
      delete state.raguSet[key];
    } else {
      state.raguSet[key] = true;
    }
    saveRagu();
    updateRaguButton();
    decorateModalBoxes();
  }

  function applyModalFilter(mode) {
    state.activeFilter = mode || 'all';
    var chips = document.querySelectorAll('.js-cbt-filter');
    for (var i = 0; i < chips.length; i++) {
      chips[i].classList.toggle('is-active', chips[i].getAttribute('data-filter') === state.activeFilter);
    }
    decorateModalBoxes();
  }

  function bindEvents() {
    $(document).on('click', '#btn-ragu', function (e) {
      e.preventDefault();
      toggleRagu();
    });

    $(document).on('click', '#cbt-font-dec', function () {
      applyFontScale(state.fontScale - STEP_SCALE);
    });
    $(document).on('click', '#cbt-font-inc', function () {
      applyFontScale(state.fontScale + STEP_SCALE);
    });
    $(document).on('click', '#cbt-font-reset', function () {
      applyFontScale(1);
    });

    $(document).on('click', '.js-cbt-filter', function () {
      applyModalFilter($(this).data('filter'));
    });

    $(document).on('change click', '#konten-jawaban .container-jawaban input', function () {
      syncOptionHighlights();
    });

    $('#daftarModal').on('show.bs.modal', function () {
      decorateModalBoxes();
    });

    // Desktop keyboard shortcuts (skip when typing inside inputs/Summernote)
    $(document).on('keydown', function (e) {
      var target = e.target;
      if (target) {
        var tag = (target.tagName || '').toUpperCase();
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target.isContentEditable) {
          return;
        }
        if ($(target).closest('.note-editable, .modal.show').length > 0) {
          return;
        }
      }
      if (e.ctrlKey || e.metaKey || e.altKey) return;

      if (e.key === 'ArrowLeft') {
        var prevBtn = document.getElementById('prev');
        if (prevBtn && !prevBtn.disabled && !prevBtn.classList.contains('d-none')) {
          prevBtn.click();
        }
      } else if (e.key === 'ArrowRight') {
        var nextBtn = document.getElementById('next');
        if (nextBtn && !nextBtn.disabled && !nextBtn.classList.contains('d-none')) {
          nextBtn.click();
        }
      } else {
        var mapIdx = { '1': 0, '2': 1, '3': 2, '4': 3, '5': 4, 'a': 0, 'b': 1, 'c': 2, 'd': 3, 'e': 4 };
        var key = (e.key || '').toLowerCase();
        if (mapIdx.hasOwnProperty(key)) {
          var radios = document.querySelectorAll('#konten-jawaban .container-jawaban input[type="radio"]');
          if (radios.length > mapIdx[key]) {
            radios[mapIdx[key]].click();
          }
        }
      }
    });
  }

  function init(config) {
    config = config || {};
    state.jadwalId = config.jadwalId || '';
    state.siswaId = config.siswaId || '';
    state.raguKey = 'cbt_ragu_' + state.jadwalId + '_' + state.siswaId;

    loadRagu();
    try {
      var savedFont = parseFloat(window.localStorage.getItem(FONT_KEY));
      if (!isNaN(savedFont) && savedFont >= MIN_SCALE && savedFont <= MAX_SCALE) {
        applyFontScale(savedFont);
      }
    } catch (e) {}

    bindEvents();
    updateProgressBar();
    updateRaguButton();
  }

  window.GarudaCBTExam = {
    init: init,
    syncQuestionState: syncQuestionState,
    updateTimerState: updateTimerState,
    toggleRagu: toggleRagu,
    applyModalFilter: applyModalFilter,
    decorateModalBoxes: decorateModalBoxes
  };
})(window, document, window.jQuery);
