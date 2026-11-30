/* Masala House – shared script for all pages (language, header/footer, menu, hours, gallery, SEO). */
(function () {
  'use strict';
  var CFG = window.SITE_CONFIG || {}, MENU = window.MENU_DATA || { categories: [] };
  var LANGS = window.LANGS, I18N = window.I18N, PAGE = document.body.dataset.page || 'home';
  var NAME = CFG.name || 'Masala House';
  var lang = 'en';

  function detect() {
    var saved = null; try { saved = localStorage.getItem('lang'); } catch (e) {}
    var codes = LANGS.map(function (l) { return l[0]; });
    if (saved && codes.indexOf(saved) > -1) return saved;
    var n = (navigator.language || 'en').slice(0, 2).toLowerCase();
    return codes.indexOf(n) > -1 ? n : 'en';
  }
  function t(k) { return (I18N[lang] && I18N[lang][k]) || I18N.en[k] || ''; }
  function pick(o) { return o ? (o[lang] || o.en || o.ja || '') : ''; }
  function pickList(o) { return o ? ((o[lang] && o[lang].length ? o[lang] : o.en) || []) : []; }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function link(href, cls, text, ext) { var a = el('a', cls, text); a.href = href; if (ext) { a.target = '_blank'; a.rel = 'noopener'; } return a; }
  function safeUrl(u) { return /^https?:\/\//i.test(u || '') ? u : ''; }

  /* ---------- header & footer ---------- */
  var PAGES = [['home', 'index.html'], ['menu', 'menu.html'], ['about', 'about.html'], ['access', 'access.html'], ['recruit', 'recruit.html']];
  function buildHeader() {
    var host = document.getElementById('site-header'); if (!host) return;
    host.textContent = ''; host.className = 'site-header';
    var bar = el('div', 'wrap bar');
    var logo = link('index.html', 'logo'); logo.appendChild(document.createTextNode('Masala ')); logo.appendChild(el('span', '', 'House'));
    var nav = el('nav', 'nav'); nav.id = 'nav'; nav.setAttribute('aria-label', 'Main');
    PAGES.forEach(function (p) { var a = link(p[1], '', t('nav_' + p[0])); if (p[0] === PAGE) a.setAttribute('aria-current', 'page'); nav.appendChild(a); });
    var sel = el('select', 'lang'); sel.setAttribute('aria-label', t('lang'));
    LANGS.forEach(function (l) { var o = el('option', '', l[1]); o.value = l[0]; if (l[0] === lang) o.selected = true; sel.appendChild(o); });
    sel.addEventListener('change', function () { try { localStorage.setItem('lang', sel.value); } catch (e) {} setLang(sel.value); });
    var res = link('contact.html', 'btn btn-primary', t('nav_contact'));
    var tog = el('button', 'menu-toggle', '☰'); tog.type = 'button'; tog.setAttribute('aria-label', 'Menu');
    tog.addEventListener('click', function () { nav.classList.toggle('open'); });
    bar.append(logo, nav, sel, res, tog); host.appendChild(bar);
  }
  function buildFooter() {
    var host = document.getElementById('site-footer'); if (!host) return;
    host.textContent = ''; host.className = 'site-footer';
    var w = el('div', 'wrap'), g = el('div', 'foot');
    var a = el('div'); a.appendChild(el('h3', '', NAME)); a.appendChild(el('p', '', t('footTag'))); a.appendChild(el('p', '', CFG.address || ''));
    var b = el('div'); b.appendChild(el('h3', '', t('follow')));
    [['instagram', 'Instagram'], ['line', 'LINE'], ['facebook', 'Facebook']].forEach(function (s) {
      var u = safeUrl(CFG[s[0]]); if (u) { var p = el('p'); p.appendChild(link(u, '', s[1], true)); b.appendChild(p); }
    });
    var c = el('div'); c.appendChild(el('h3', '', t('phone')));
    if (CFG.phone) { var p1 = el('p'); p1.appendChild(link('tel:' + CFG.phone.replace(/[^\d+]/g, ''), '', CFG.phone)); c.appendChild(p1); }
    if (CFG.email) { var p2 = el('p'); p2.appendChild(link('mailto:' + CFG.email, '', CFG.email)); c.appendChild(p2); }
    g.append(a, b, c); w.appendChild(g);
    var fv = el('video', 'foot-video');
    fv.src = 'assets/footer.mp4';
    fv.muted = true; fv.loop = true; fv.autoplay = true; fv.playsInline = true;
    fv.setAttribute('aria-hidden', 'true');
    host.appendChild(fv);
    w.appendChild(el('div', 'copy', '© ' + new Date().getFullYear() + ' ' + NAME + '. ' + t('rights')));
    host.appendChild(w);
  }

  /* ---------- menu ---------- */
  function dishCard(it) {
    var c = el('article', 'card');
    if (it.image) { var im = el('img'); im.src = it.image; im.alt = pick(it.name); im.loading = 'lazy'; c.appendChild(im); }
    var b = el('div', 'body'), top = el('div', 'dish-top');
    top.append(el('h3', '', pick(it.name)), el('span', 'price', Number(it.price).toLocaleString('en-US')));
    b.appendChild(top);
    var d = pick(it.desc); if (d) b.appendChild(el('p', 'desc', d));
    if (it.tags && it.tags.length) {
      var tg = el('div', 'tags');
      it.tags.forEach(function (x) { tg.appendChild(el('span', 'tag' + (x === 'spicy' ? ' spicy' : ''), x === 'veg' ? '🌱 ' + t('vegTag') : '🌶 ' + t('spicyTag'))); });
      b.appendChild(tg);
    }
    c.appendChild(b); return c;
  }
  function courseCard(it) {
    var c = el('article', 'card course' + (it.featured ? ' featured' : '')); if (it.featured) c.dataset.badge = t('recommended').toUpperCase();
    var b = el('div', 'body'), top = el('div', 'dish-top');
    top.append(el('h3', '', pick(it.name)), el('span', 'price', Number(it.price).toLocaleString('en-US')));
    b.appendChild(top);
    var n = pick(it.note); if (n) b.appendChild(el('p', 'note', n));
    var ul = el('ul'); pickList(it.includes).forEach(function (x) { ul.appendChild(el('li', '', x)); }); b.appendChild(ul);
    c.appendChild(b); return c;
  }
  var filter = 'all';
  function renderMenu() {
    var host = document.getElementById('menu-list'), nav = document.getElementById('cat-nav'); if (!host) return;
    host.textContent = ''; nav.textContent = '';
    MENU.categories.forEach(function (cat) {
      var items = cat.items.filter(function (it) { return cat.type === 'course' || filter === 'all' || (it.tags || []).indexOf(filter) > -1; });
      if (!items.length) return;
      nav.appendChild(link('#' + cat.id, 'chip', pick(cat.name)));
      var sec = el('section', 'cat-block'); sec.id = cat.id; sec.appendChild(el('h2', '', pick(cat.name)));
      var g = el('div', 'grid'); items.forEach(function (it) { g.appendChild(cat.type === 'course' ? courseCard(it) : dishCard(it)); });
      sec.appendChild(g); host.appendChild(sec);
    });
    var f = document.getElementById('filters'); f.textContent = '';
    [['all', 'fAll'], ['veg', 'fVeg'], ['spicy', 'fSpicy']].forEach(function (x) {
      var b = el('button', 'chip' + (filter === x[0] ? ' on' : ''), (x[0] === 'veg' ? '🌱 ' : x[0] === 'spicy' ? '🌶 ' : '') + t(x[1])); b.type = 'button';
      b.addEventListener('click', function () { filter = x[0]; renderMenu(); }); f.appendChild(b);
    });
  }
  function renderSignature() {
    var host = document.getElementById('signature-list'); if (!host) return; host.textContent = '';
    var picks = [];
    MENU.categories.forEach(function (c) { if (c.type !== 'course' && c.items[0] && picks.length < 6) picks.push(c.items[0]); });
    picks.forEach(function (it) { host.appendChild(dishCard(it)); });
  }

  /* ---------- hours, map, gallery, contact ---------- */
  function renderHours() {
    var H = CFG.hours; document.querySelectorAll('[data-hours]').forEach(function (host) {
      host.textContent = ''; if (!H || !H.days) return;
      var ul = el('ul', 'hours');
      H.days.forEach(function (d, i) {
        var li = el('li', d.open ? '' : 'closed'); li.append(el('span', '', t('days')[i]), el('span', '', d.open ? d.from + t('dash') + d.to : t('closed'))); ul.appendChild(li);
      });
      host.appendChild(ul);
      var n = pick(H.notice); if (n) host.appendChild(el('p', 'hours-notice', n));
    });
  }
  function renderMap() {
    var host = document.getElementById('map'); if (!host || !CFG.address) return; host.textContent = '';
    var q = encodeURIComponent(CFG.address), f = el('iframe', 'map');
    f.src = safeUrl(CFG.mapEmbed) || 'https://www.google.com/maps?q=' + q + '&output=embed'; f.loading = 'lazy'; f.title = 'Google Maps'; f.referrerPolicy = 'no-referrer-when-downgrade';
    host.appendChild(f);
    var o = document.getElementById('open-map'); if (o) o.href = safeUrl(CFG.mapLink) || 'https://www.google.com/maps/search/?api=1&query=' + q;
  }
  function renderGallery() {
    var host = document.getElementById('gallery'); if (!host) return; host.textContent = '';
    var list = (CFG.gallery || []).filter(function (g) { return g && g.src; });
    if (list.length) list.forEach(function (g) { var i = el('img'); i.src = g.src; i.alt = pick(g.alt) || NAME; i.loading = 'lazy'; host.appendChild(i); });
    else for (var k = 0; k < 6; k++) host.appendChild(el('div', 'ph', t('galleryEmpty')));
  }
  function renderContact() {
    var host = document.getElementById('contact-actions'); if (!host) return; host.textContent = '';
    var r = safeUrl(CFG.reservation);
    if (r) host.appendChild(link(r, 'btn btn-primary', t('resBtn'), true));
    if (CFG.phone) host.appendChild(link('tel:' + CFG.phone.replace(/[^\d+]/g, ''), r ? 'btn btn-outline' : 'btn btn-primary', t('callUs') + ' · ' + CFG.phone));
    if (CFG.email) host.appendChild(link('mailto:' + CFG.email, 'btn btn-outline', t('emailUs')));
    [['line', 'LINE'], ['instagram', 'Instagram']].forEach(function (s) { var u = safeUrl(CFG[s[0]]); if (u) host.appendChild(link(u, 'btn btn-outline', s[1], true)); });
    var soon = document.getElementById('res-soon'); if (soon) soon.hidden = !!r;
  }

  /* ---------- SEO + analytics ---------- */
  function seo() {
    var ld = { '@context': 'https://schema.org', '@type': 'Restaurant', name: NAME, servesCuisine: ['Indian', 'Nepali'], telephone: CFG.phone || undefined, email: CFG.email || undefined, address: CFG.address || undefined, url: CFG.siteUrl || undefined };
    var s = document.createElement('script'); s.type = 'application/ld+json'; s.textContent = JSON.stringify(ld); document.head.appendChild(s);
    if (CFG.analyticsId && /^G-[A-Z0-9]+$/.test(CFG.analyticsId)) {
      var g = document.createElement('script'); g.async = true; g.src = 'https://www.googletagmanager.com/gtag/js?id=' + CFG.analyticsId; document.head.appendChild(g);
      window.dataLayer = window.dataLayer || []; window.gtag = function () { window.dataLayer.push(arguments); };
      window.gtag('js', new Date()); window.gtag('config', CFG.analyticsId);
    }
  }

  function setLang(l) {
    lang = l; document.documentElement.lang = l;
    document.querySelectorAll('[data-i18n]').forEach(function (n) { n.textContent = t(n.dataset.i18n); });
    buildHeader(); buildFooter(); renderMenu(); renderSignature(); renderHours(); renderGallery(); renderContact();
  }
  function initHero() {
    var h = document.querySelector('.hero.has-img-cfg'); if (!h) return;
    var ok = function (u) { return /^https:\/\//i.test(u) || /^assets\/[\w./-]+$/.test(u); };
    var img = CFG.heroImage || '', vid = CFG.heroVideo || '';
    var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    var saver = navigator.connection && navigator.connection.saveData;
    if (ok(img)) { h.style.backgroundImage = 'url(' + JSON.stringify(img) + ')'; h.classList.add('has-img'); }
    if (ok(vid) && !still && !saver) {
      var v = document.createElement('video');
      v.className = 'hero-video'; v.muted = true; v.defaultMuted = true; v.loop = true; v.autoplay = true; v.playsInline = true;
      v.setAttribute('playsinline', ''); v.setAttribute('aria-hidden', 'true'); if (ok(img)) v.poster = img; v.src = vid;
      h.insertBefore(v, h.firstChild); h.classList.add('has-img');
      var p = v.play(); if (p && p.catch) p.catch(function () {});
    }
  }
  document.addEventListener('DOMContentLoaded', function () {
    initHero();
    var ad = document.getElementById('address-text'); if (ad) ad.textContent = CFG.address || '';
    renderMap(); seo(); setLang(detect());
  });
})();
