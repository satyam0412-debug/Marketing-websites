/* Masala House: reservation form on contact.html.
   Step 1 = front-end only: the form works and shows a thank-you screen, but nothing is sent yet.
   Reads opening hours, phone and address from SITE_CONFIG and all text from I18N (i18n.js). */
(function () {
  'use strict';

  var CFG = window.SITE_CONFIG || {};
  var I18N = window.I18N || { en: {} };

  /* Booking rules. Defaults below; can be overridden later with SITE_CONFIG.booking = { ... }. */
  var B = {
    maxGuests: 8,            // more than this: ask guests to call
    minNoticeHours: 3,       // earliest bookable time = now + this
    bookAheadDays: 60,       // how far ahead the calendar goes
    slotMinutes: 30,         // time chip every 30 minutes
    lastSeatingMinutes: 60,  // last chip = closing time minus this
    closedDates: []          // extra closed days, 'YYYY-MM-DD'
  };
  var custom = CFG.booking || {};
  Object.keys(custom).forEach(function (k) { B[k] = custom[k]; });

  var LOCALES = { en: 'en', ja: 'ja', ne: 'ne', ko: 'ko', vi: 'vi', zh: 'zh-CN' };
  var lang = 'en';

  /* ---------- helpers ---------- */
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function pad(n) { return String(n).padStart(2, '0'); }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function locale() { return LOCALES[lang] || 'en'; }
  function t(key, vars) {
    var s = (I18N[lang] && I18N[lang][key]) || (I18N.en && I18N.en[key]) || '';
    if (vars) Object.keys(vars).forEach(function (k) { s = s.replace('{' + k + '}', vars[k]); });
    return s;
  }

  var now = new Date();
  var today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  var lastDay = new Date(today.getTime() + B.bookAheadDays * 86400000);
  var state = { step: 1, view: new Date(today.getFullYear(), today.getMonth(), 1), date: null, time: null, guests: 2 };
  var marks = {};

  /* ---------- opening hours -> bookable times ---------- */
  function hoursFor(d) {
    var list = CFG.hours && CFG.hours.days;          // Monday first
    var h = list && list[(d.getDay() + 6) % 7];
    return h || { open: true, from: '11:00', to: '22:00' };
  }
  function mins(hhmm) { var p = String(hhmm).split(':'); return (+p[0]) * 60 + (+p[1] || 0); }
  function clock(m) { return pad(Math.floor(m / 60)) + ':' + pad(m % 60); }
  function slotsFor(d) {
    var h = hoursFor(d); if (!h.open) return [];
    var from = mins(h.from), last = mins(h.to) - B.lastSeatingMinutes, out = [];
    for (var m = from; m <= last; m += B.slotMinutes) out.push(m);
    return out;
  }
  function slotOk(d, m) {
    var when = new Date(d.getFullYear(), d.getMonth(), d.getDate(), Math.floor(m / 60), m % 60);
    return when.getTime() - Date.now() >= B.minNoticeHours * 3600000;
  }
  function dayBookable(d) {
    if (d < today || d > lastDay) return false;
    if (B.closedDates.indexOf(iso(d)) > -1) return false;
    return slotsFor(d).some(function (m) { return slotOk(d, m); });
  }

  /* ---------- errors ---------- */
  function show(id, key) { var e = $(id); e.textContent = t(key); e.hidden = false; var f = e.closest('.rv-field'); if (f) f.classList.add('invalid'); }
  function hide(id) { var e = $(id); e.hidden = true; var f = e.closest('.rv-field'); if (f) f.classList.remove('invalid'); }

  /* ---------- static bits that data-i18n does not cover ---------- */
  function renderStatic() {
    var phone = $('#rv-phone'), row = $('#rv-phone-row');
    if (CFG.phone) { phone.textContent = CFG.phone; phone.href = 'tel:' + CFG.phone.replace(/[^\d+]/g, ''); row.hidden = false; }
    else row.hidden = true;
    if (CFG.address) $('#rv-map').href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(CFG.address);
    $('#rv-prev').setAttribute('aria-label', t('rvPrev'));
    $('#rv-next').setAttribute('aria-label', t('rvNext'));
    $('#rv-minus').setAttribute('aria-label', t('rvGuests') + ' −');
    $('#rv-plus').setAttribute('aria-label', t('rvGuests') + ' +');
  }

  /* ---------- calendar ---------- */
  function renderCalendar() {
    var long = new Intl.DateTimeFormat(locale(), { dateStyle: 'full' });
    $('#rv-month').textContent = new Intl.DateTimeFormat(locale(), { year: 'numeric', month: 'long' }).format(state.view);

    var week = $('#rv-week'); week.textContent = '';
    var wf = new Intl.DateTimeFormat(locale(), { weekday: 'narrow' });
    for (var i = 0; i < 7; i++) week.appendChild(el('span', '', wf.format(new Date(2023, 0, 1 + i)))); // 2023-01-01 is a Sunday

    var grid = $('#rv-grid'); grid.textContent = '';
    var y = state.view.getFullYear(), m = state.view.getMonth();
    var blanks = new Date(y, m, 1).getDay(), days = new Date(y, m + 1, 0).getDate();
    for (var b = 0; b < blanks; b++) grid.appendChild(el('span', 'rv-day blank'));
    for (var n = 1; n <= days; n++) {
      var d = new Date(y, m, n), btn = el('button', 'rv-day', String(n));
      btn.type = 'button'; var open = dayBookable(d), mk = marks[iso(d)] || 'O';
      btn.disabled = !open || mk === 'X';   // X day can't be clicked
      if (open) { var tag = el('small', 'rv-mark', mk); tag.dataset.mark = mk; btn.appendChild(tag); }
      if (iso(d) === iso(today)) btn.classList.add('today');
      btn.setAttribute('aria-pressed', state.date && iso(d) === iso(state.date) ? 'true' : 'false');
      btn.setAttribute('aria-label', long.format(d));
      (function (date) {
        btn.addEventListener('click', function () {
          state.date = date; state.time = null; hide('#rv-err-date');
          renderCalendar(); renderTimes();
        });
      })(d);
      grid.appendChild(btn);
    }
    $('#rv-prev').disabled = state.view <= new Date(today.getFullYear(), today.getMonth(), 1);
    $('#rv-next').disabled = new Date(y, m + 1, 1) > lastDay;
  }

  /* ---------- time chips ---------- */
  function groupOf(m) { return m < 900 ? 'rvLunch' : (m < 1020 ? 'rvAfternoon' : 'rvDinner'); } // before 15:00 / before 17:00 / after
  function renderTimes() {
    var box = $('#rv-times'); box.textContent = '';
    if (!state.date) { box.appendChild(el('p', 'rv-hint', t('rvTimeHint'))); return; }
    var groups = { rvLunch: [], rvAfternoon: [], rvDinner: [] }, any = false;
    slotsFor(state.date).forEach(function (m) { groups[groupOf(m)].push(m); });
    ['rvLunch', 'rvAfternoon', 'rvDinner'].forEach(function (g) {
      if (!groups[g].length) return;
      var wrap = el('div'); wrap.appendChild(el('p', 'rv-group-title', t(g)));
      var chips = el('div', 'rv-chips');
      groups[g].forEach(function (m) {
        var ok = slotOk(state.date, m), val = clock(m); if (ok) any = true;
        var lab = el('label', 'rv-chip'), inp = document.createElement('input');
        inp.type = 'radio'; inp.name = 'rv-time'; inp.value = val; inp.disabled = !ok; inp.checked = state.time === val;
        inp.addEventListener('change', function () { state.time = val; hide('#rv-err-time'); });
        lab.appendChild(inp); lab.appendChild(el('span', '', val)); chips.appendChild(lab);
      });
      wrap.appendChild(chips); box.appendChild(wrap);
    });
    if (!any) box.appendChild(el('p', 'rv-hint', t('rvNoTimes')));
  }

  /* ---------- guests ---------- */
  function renderGuests() {
    $('#rv-gout').textContent = state.guests;
    $('#rv-minus').disabled = state.guests <= 1;
    $('#rv-plus').disabled = state.guests >= B.maxGuests;
    var note = $('#rv-gnote');
    if (state.guests >= B.maxGuests) { note.textContent = t('rvGuestsMany', { n: B.maxGuests }); note.hidden = false; }
    else note.hidden = true;
  }

  /* ---------- steps ---------- */
  function validate(step) {
    var ok = true;
    if (step === 1) {
      if (!state.date) { show('#rv-err-date', 'rvErrDate'); ok = false; }
      else if (!state.time) { show('#rv-err-time', 'rvErrTime'); ok = false; }
    }
    if (step === 2) {
      var name = $('#rv-name').value.trim(), tel = $('#rv-tel').value.trim(), mail = $('#rv-email').value.trim();
      if (!name) { show('#rv-err-name', 'rvErrName'); ok = false; } else hide('#rv-err-name');
      if (tel.replace(/\D/g, '').length < 8) { show('#rv-err-phone', 'rvErrPhone'); ok = false; } else hide('#rv-err-phone');
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) { show('#rv-err-email', 'rvErrEmail'); ok = false; } else hide('#rv-err-email');
    }
    return ok;
  }

  function goTo(n, quiet) {
    state.step = n;
    $$('.rv-step').forEach(function (s) { s.hidden = +s.getAttribute('data-step') !== n; });
    $$('#rv-steps li').forEach(function (li) {
      var k = +li.getAttribute('data-step');
      li.classList.toggle('current', k === n);
      li.classList.toggle('done', k < n);
      if (k === n) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
    });
    if (n === 3) buildSlip();
    if (quiet) return;
    var h = $('.rv-step[data-step="' + n + '"] h2'); if (h) h.focus({ preventScroll: true });
    $('.rv-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function buildSlip() {
    $('#rv-s-date').textContent = new Intl.DateTimeFormat(locale(), { dateStyle: 'full' }).format(state.date);
    $('#rv-s-time').textContent = state.time;
    $('#rv-s-guests').textContent = t(state.guests === 1 ? 'rvGuestOne' : 'rvGuestMany', { n: state.guests });
    var dl = $('#rv-s-details'); dl.textContent = '';
    [['rvName', $('#rv-name').value.trim()], ['phone', $('#rv-tel').value.trim()],
     ['rvEmail', $('#rv-email').value.trim()], ['rvNotesShort', $('#rv-notes').value.trim()]].forEach(function (r) {
      if (!r[1]) return;
      var row = el('div'); row.appendChild(el('dt', '', t(r[0]))); row.appendChild(el('dd', '', r[1])); dl.appendChild(row);
    });
  }

  function fillDone() {
    $('#rv-done-text').textContent = t('rvDoneText', { name: $('#rv-name').value.trim() });
    $('#rv-done-ref').textContent = state.ref ? t('rvDoneRef', { id: state.ref }) : '';
  }
  function showDone(id) {
    state.ref = id || ''; loadMarks();
    $('#rv-form').hidden = true; $('#rv-steps').hidden = true;
    fillDone();
    $('#rv-done').hidden = false;
    $('#rv-done h2').focus({ preventScroll: true });
  }

  function renderAll() {
    renderStatic(); renderCalendar(); renderTimes(); renderGuests();
    if (state.step === 3) buildSlip();
    if (!$('#rv-done').hidden) fillDone();
    $$('.rv-error:not([hidden])').forEach(function (e) { /* messages re-appear in the new language on the next check */ e.hidden = true; });
  }

  /* ---------- events ---------- */
  function bind() {
    $('#rv-prev').addEventListener('click', function () { state.view = new Date(state.view.getFullYear(), state.view.getMonth() - 1, 1); renderCalendar(); });
    $('#rv-next').addEventListener('click', function () { state.view = new Date(state.view.getFullYear(), state.view.getMonth() + 1, 1); renderCalendar(); });
    $('#rv-minus').addEventListener('click', function () { if (state.guests > 1) { state.guests--; renderGuests(); } });
    $('#rv-plus').addEventListener('click', function () { if (state.guests < B.maxGuests) { state.guests++; renderGuests(); } });
    $$('[data-next]').forEach(function (b) { b.addEventListener('click', function () { if (validate(state.step)) goTo(state.step + 1); }); });
    $$('[data-back]').forEach(function (b) { b.addEventListener('click', function () { goTo(state.step - 1); }); });

    $('#rv-form').addEventListener('submit', function (e) {
      e.preventDefault();
      if (!$('#rv-consent').checked) { show('#rv-err-consent', 'rvErrConsent'); return; }
      hide('#rv-err-consent');
      hide('#rv-err-send');
      var sendBtn = $('#rv-form [type="submit"]'); sendBtn.disabled = true;

      var payload = {
        date: iso(state.date), time: state.time, guests: state.guests,
        name: $('#rv-name').value.trim(), phone: $('#rv-tel').value.trim(),
        email: $('#rv-email').value.trim(), notes: $('#rv-notes').value.trim(),
        consent: true, lang: lang, website: $('#rv-form [name="website"]').value
      };

      fetch('reserve.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
        .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'server' }; }); })
        .then(function (res) {
          sendBtn.disabled = false;
          if (res && res.ok) { showDone(res.id); return; }
          if (res && res.error === 'unavailable') loadMarks(); 
          show('#rv-err-send', res && res.error === 'unavailable' ? 'rvErrUnavailable' : (res && res.error === 'limit' ? 'rvErrLimit' : 'rvErrSend'));
        })
        .catch(function () { sendBtn.disabled = false; show('#rv-err-send', 'rvErrSend'); });
    });

    $('#rv-again').addEventListener('click', function () {
      $('#rv-form').reset(); state.date = null; state.time = null; state.guests = 2; state.ref = '';
      $('#rv-done').hidden = true; $('#rv-form').hidden = false; $('#rv-steps').hidden = false;
      renderCalendar(); renderTimes(); renderGuests(); goTo(1);
    });
  }

  /* ---------- language: follow the site's language switch (site.js sets <html lang>) ---------- */
  function syncLang() {
    var l = (document.documentElement.lang || 'en').slice(0, 2).toLowerCase();
    lang = I18N[l] ? l : 'en';
    renderAll();
  }
  function loadMarks() {
  fetch('availability.php', { cache: 'no-store' })
    .then(function (r) { return r.json(); })
    .then(function (data) { marks = data || {}; renderCalendar(); })
    .catch(function () { /* no marks: open days just show O */ });
  }

  function init() {
    bind(); syncLang(); goTo(1, true); loadMarks();
    new MutationObserver(syncLang).observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
