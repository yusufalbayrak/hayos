/* HayOS önizleme denetçisi: canlı önizleme çerçevesine gömülür (kaydedilmez,
 * yayınlanmaz). İki iş yapar:
 *  1) Kaydırma konumu: yenilenen belgede önizleme kaldığı yerden devam eder.
 *     Üst çerçeve son konumu saklar, her yeni belgede geri yükler.
 *  2) İncele modu (üst çerçeve açarsa): tıklanan öğeyi postMessage ile bildirir.
 * Sandbox + CSP ile uyumlu: satır içi stil yerine CSSOM kullanır, dış istek
 * yapmaz, çerez/DOM okumaz; üst çerçeveyle yalnızca küçük mesajlarlaşır. */
(function () {
  'use strict';
  var HOVER = 'data-hayos-hover';
  var armed = false;
  var lastSent = -1;
  var ticking = false;
  function targetOf(e) {
    var el = e && e.target;
    return el instanceof Element ? el : null;
  }
  function currentTop() {
    try {
      return window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0;
    } catch (err) { return 0; }
  }
  function sendScroll() {
    ticking = false;
    var top = currentTop();
    if (Math.abs(top - lastSent) < 4) return;
    lastSent = top;
    try { parent.postMessage({ type: 'hayos-scroll', top: top }, '*'); } catch (err) { /* yoksay */ }
  }
  function sendReady() {
    /* path: panel cerceveyi yenilerken (CSS kaydi vb.) kaldigi sayfayi
       korusun diye bunu bilmesi gerekiyor. Ilk yuklemede cerceve
       /admin/api/themes_live_frame.php adresindedir; panel bunu yol
       saymaz, yoksa her yenilemede kullanici sayfa degistirmis gibi
       gorunur. Yol-tabanli jeton adresi (/admin/api/live/<TOKEN>/<yol>)
       ancak kullanici cerceve icinde gezinince gelir. */
    var here = '';
    try { here = location.pathname + location.search; } catch (err) { here = ''; }
    try { parent.postMessage({ type: 'hayos-ready', path: here }, '*'); } catch (err) { /* yoksay */ }
  }
  window.addEventListener('scroll', function () {
    if (!ticking) { ticking = true; requestAnimationFrame(sendScroll); }
  }, { passive: true });
  window.addEventListener('message', function (e) {
    var d = e && e.data;
    if (!d || typeof d !== 'object') return;
    if (d.type === 'hayos-inspect-arm') {
      armed = !!d.on;
      if (!armed) {
        try {
          var marked = document.querySelector('[' + HOVER + ']');
          if (marked) {
            marked.removeAttribute(HOVER);
            marked.style.outline = '';
            marked.style.outlineOffset = '';
            marked.style.cursor = '';
          }
        } catch (err) { /* yoksay */ }
      }
    } else if (d.type === 'hayos-scroll-restore') {
      var top = Math.max(0, d.top | 0);
      lastSent = top;
      try { window.scrollTo(0, top); } catch (err) { /* yoksay */ }
    }
  });
  document.addEventListener('click', function (e) {
    // NOT: tıklama her zaman bildirilir; üst çerçeve İncele kapalıyken
    // yok sayar. Böylece kol yarışı tıklamayı asla düşürmez.
    // preventDefault YALNIZCA kolluyken (kapalıyken bağlantılar çalışır).
    var orig = targetOf(e);
    if (!orig || orig === document.documentElement) return;
    if (armed) {
      e.preventDefault();
      e.stopPropagation();
    }
    // Metin gibi çıplak düğümlere tıklanınca hedef kimliksiz olur; kimlik
    // taşıyan ilk ataya tırman (en fazla 6 düzey). Etiket + metin HER ZAMAN
    // tıklanan öğeden alınır (atanın metin yığını şablonla eşleşmezdi).
    var origTag = '', origText = '';
    try { origTag = String(orig.tagName || '').toLowerCase(); } catch (err) { origTag = ''; }
    try { origText = String(orig.innerText || '').replace(/\s+/g, ' ').slice(0, 120); } catch (err) { origText = ''; }
    var el = orig;
    var depth = 0;
    while (el && el !== document.documentElement && depth < 6) {
      var hasId = !!el.id;
      var clsAttr = '';
      try { clsAttr = el.getAttribute ? (el.getAttribute('class') || '') : ''; } catch (err) { clsAttr = ''; }
      if (hasId || (clsAttr && clsAttr.trim() !== '')) break;
      el = el.parentElement;
      depth++;
    }
    if (!el || el === document.documentElement) el = orig;
    // Iz (trail): ham hedef + cozulmus oge + en fazla 3 ata. Panel, tek
    // duzeyin jenerik bir kancaya (wrap/reveal: sayfada onlarca eslesme)
    // dustugunu gorurse disa dogru ilk bilesen duzeyine gecer; boylece
    // "hero'ya tikladim wrap geldi" durumu biter.
    var trail = [];
    try {
      var tn = orig;
      while (tn && tn !== document.documentElement && trail.length < 5) {
        var tt = '';
        try { tt = String(tn.tagName || '').toLowerCase(); } catch (eT) { tt = ''; }
        if (!/^[a-z][\w-]*$/.test(tt)) break;
        var tid = '';
        try { tid = String(tn.id || ''); } catch (eI) { tid = ''; }
        if (!/^[A-Za-z_-][\w-]*$/.test(tid)) tid = '';
        var tcls = [];
        try {
          var tr = tn.getAttribute ? (tn.getAttribute('class') || '') : '';
          tcls = String(tr).split(/\s+/).filter(function (c) { return /^[A-Za-z_-][\w-]*$/.test(c); }).slice(0, 8);
        } catch (eC) { tcls = []; }
        trail.push({ tag: tt, id: tid, classes: tcls });
        tn = tn.parentElement;
      }
    } catch (eTr) { trail = []; }
    // Sayimlar: izdeki her secici belgede kac ogeyle eslesiyor. Panel
    // bunlarla jenerik duzen kancalarini (cok eslesme) bilesen
    // kurallarindan (az eslesme) ayirt eder.
    var counts = {};
    try {
      var seenSel = {};
      var escSel = function (s) {
        try {
          if (window.CSS && typeof window.CSS.escape === 'function') return window.CSS.escape(s);
        } catch (eE) {}
        return String(s).replace(/[^A-Za-z0-9_-]/g, '\\$&');
      };
      trail.forEach(function (lv) {
        var toks = [];
        if (lv.id) toks.push('#' + escSel(lv.id));
        lv.classes.forEach(function (c) { toks.push('.' + escSel(c)); });
        toks.push(lv.tag);
        toks.forEach(function (sel) {
          if (seenSel[sel]) return;
          seenSel[sel] = 1;
          try { counts[sel] = document.querySelectorAll(sel).length; } catch (eQ) { /* yoksay */ }
        });
      });
    } catch (eCn) { counts = {}; }
    try {
      var classes = [];
      try {
        var raw = el.getAttribute ? (el.getAttribute('class') || '') : '';
        classes = String(raw).split(/\s+/).filter(function (c) { return c !== ''; });
      } catch (err) { classes = []; }
      var text = origText;
      try {
        if (!text && el !== orig) text = String(el.innerText || '').replace(/\s+/g, ' ').slice(0, 120);
      } catch (err) { /* yoksay */ }
      // Incele kolluyken baglanti tiklamasi gezinmez (preventDefault); panel
      // ilk tiklamada bunu aciklar. Bayrak icin tiklanan oge ya da en yakin
      // atadaki baglantiya bakilir (sinifsiz <a> yukari tirmanmisti).
      var isLink = false;
      try {
        var anc = orig && orig.closest ? orig.closest('a[href]') : null;
        isLink = !!anc;
      } catch (err2) { isLink = false; }
      parent.postMessage({
        type: 'hayos-inspect',
        tag: origTag || String(el.tagName || '').toLowerCase(),
        id: String(el.id || ''),
        classes: classes,
        text: text,
        link: isLink,
        trail: trail,
        counts: counts,
      }, '*');
    } catch (err) { /* yoksay */ }
  }, true);
  document.addEventListener('mouseover', function (e) {
    if (!armed) return;
    var el = targetOf(e);
    if (!el || el === document.documentElement || el.hasAttribute(HOVER)) return;
    el.setAttribute(HOVER, '1');
    el.style.outline = '2px solid #f59e0b';
    el.style.outlineOffset = '1px';
    el.style.cursor = 'crosshair';
  }, true);
  document.addEventListener('mouseout', function (e) {
    if (!armed) return;
    var el = targetOf(e);
    if (!el || !el.hasAttribute(HOVER)) return;
    el.removeAttribute(HOVER);
    el.style.outline = '';
    el.style.outlineOffset = '';
    el.style.cursor = '';
  }, true);
  if (document.readyState === 'complete') sendReady();
  else window.addEventListener('load', sendReady);
})();
