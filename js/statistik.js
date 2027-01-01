// Besuchsstatistik mit Google Analytics, nur nach Einwilligung.
// Vor der Zustimmung wird nichts von Google geladen und nichts an Google gesendet.
// Nicht einbinden in kunde.html und admin.html: dort stehen Einmal-Links und persönliche Daten.
(function () {
  var MESS_ID = ''; // Mess-ID des AnimaEqui-Kontos, Form G-XXXXXXXXXX. Leer = keine Statistik, kein Banner.
  if (!/^G-[A-Z0-9]+$/.test(MESS_ID)) return;

  var KEY = 'animaequi-statistik';
  var GILT_TAGE = 180; // danach wird neu gefragt; so lange leben auch die Cookies
  var geladen = false;
  var box = null;

  function wahl() {
    try {
      var w = JSON.parse(localStorage.getItem(KEY));
      if (w && Date.now() - w.zeit < GILT_TAGE * 864e5) return w.ja === true;
    } catch (e) {}
    return null;
  }
  function gtag() { window.dataLayer.push(arguments); }

  // Adresse ohne Parameter, nur Kampagnen-Angaben (utm_…) bleiben für die Herkunft erhalten
  function adresse() {
    var utm = location.search.slice(1).split('&').filter(function (p) { return /^utm_[a-z]+=/.test(p); }).join('&');
    return location.origin + location.pathname + (utm ? '?' + utm : '');
  }

  function starten() {
    window['ga-disable-' + MESS_ID] = false;
    if (geladen) { gtag('consent', 'update', { analytics_storage: 'granted' }); return; }
    geladen = true;
    window.dataLayer = window.dataLayer || [];
    gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted' });
    gtag('js', new Date());
    gtag('config', MESS_ID, {
      allow_google_signals: false,
      allow_ad_personalization_signals: false,
      cookie_expires: GILT_TAGE * 86400,
      cookie_update: false,
      page_location: adresse(),
      page_referrer: document.referrer.split(/[?#]/)[0] // ohne Parameter: dort könnten Einmal-Links aus dem Kundenbereich stehen
    });
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + MESS_ID;
    document.head.appendChild(s);
  }

  function beenden() {
    window['ga-disable-' + MESS_ID] = true;
    if (geladen) gtag('consent', 'update', { analytics_storage: 'denied' });
    var domain = location.hostname.replace(/^www\./, '');
    document.cookie.split(';').forEach(function (c) {
      var name = c.split('=')[0].trim();
      if (!/^_ga(_|$)/.test(name)) return;
      ['', '; domain=' + domain, '; domain=.' + domain].forEach(function (d) {
        document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + d;
      });
    });
  }

  function entscheiden(ja) {
    try { localStorage.setItem(KEY, JSON.stringify({ ja: ja, zeit: Date.now() })); } catch (e) {}
    if (ja) starten(); else beenden();
    box.remove();
    box = null;
  }

  function knopf(text, ja) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn btn-fill btn-sm';
    b.textContent = text;
    b.addEventListener('click', function () { entscheiden(ja); });
    return b;
  }

  function fragen() {
    if (box) return;
    box = document.createElement('div');
    box.className = 'cookie-hinweis cookie-frage';
    box.setAttribute('role', 'region');
    box.setAttribute('aria-label', 'Einwilligung zur Besuchsstatistik');
    var p = document.createElement('p');
    p.appendChild(document.createTextNode('Dürfen wir mit Google Analytics messen, welche Seiten besucht werden? Dafür setzt Google Cookies und verarbeitet Nutzungsdaten, auch in den USA. Das ist freiwillig. Deine Wahl kannst du jederzeit unten auf der Seite unter „Cookie-Einstellungen“ ändern. Mehr in der '));
    var a = document.createElement('a');
    a.href = '/datenschutz/';
    a.textContent = 'Datenschutzerklärung';
    p.appendChild(a);
    p.appendChild(document.createTextNode('.'));
    var k = document.createElement('div');
    k.className = 'cookie-knoepfe';
    k.appendChild(knopf('Ablehnen', false));
    k.appendChild(knopf('Zustimmen', true));
    box.appendChild(p);
    box.appendChild(k);
    document.body.appendChild(box);
  }

  document.querySelectorAll('.site-footer').forEach(function (f) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'link-btn';
    b.textContent = 'Cookie-Einstellungen';
    b.addEventListener('click', function () { fragen(); if (box) box.querySelector('button').focus(); });
    f.appendChild(document.createTextNode(' · '));
    f.appendChild(b);
  });

  var w = wahl();
  if (w === true) starten();
  else if (w === null) { beenden(); fragen(); }
})();
