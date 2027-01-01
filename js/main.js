// AnimaEqui – kleine Skripte ohne externe Abhängigkeiten

// Mobiles Menü
(function () {
  var toggle = document.querySelector('.nav-toggle');
  var nav = document.getElementById('hauptmenue');
  if (!toggle || !nav) return;
  toggle.addEventListener('click', function () {
    var open = nav.classList.toggle('open');
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  nav.addEventListener('click', function (e) {
    if (e.target.closest('a')) { nav.classList.remove('open'); toggle.setAttribute('aria-expanded', 'false'); }
  });
})();

// Kontaktformular (noch ohne Versand)
(function () {
  var form = document.getElementById('contact-form');
  if (!form) return;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    document.getElementById('contact-note').textContent =
      'Das Formular ist noch nicht angeschlossen. Bitte schreib vorerst per E-Mail.';
  });
})();

// Als App installierbar (funktioniert nur über http/https, nicht beim Öffnen per Doppelklick)
if ('serviceWorker' in navigator && location.protocol.indexOf('http') === 0) {
  navigator.serviceWorker.register('/sw.js').catch(function () {});
}

// „Als App installieren“: Knopf im Seitenfuß und an Stellen mit data-app-install.
// Android/Chrome/Edge: echter Installationsdialog. iPhone/iPad: kurze Anleitung (Teilen › Zum Home-Bildschirm).
(function () {
  var html = document.documentElement;
  var alsApp = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
  if (alsApp) { html.classList.add('als-app'); return; }
  var ua = navigator.userAgent || '';
  var ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  var android = /Android/.test(ua);
  var admin = document.body.classList.contains('admin');
  var text = document.body.getAttribute('data-app-text') || (admin ? 'Kalender als App installieren' : 'Als App installieren');
  var aufforderung = null;
  var knoepfe = [];

  function knopf(cls) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = cls;
    b.textContent = text;
    b.addEventListener('click', installieren);
    knoepfe.push(b);
    return b;
  }
  document.querySelectorAll('.site-footer').forEach(function (f) {
    var span = document.createElement('span');
    span.className = 'app-install-fuss';
    span.appendChild(document.createTextNode(' · '));
    span.appendChild(knopf('link-btn'));
    f.appendChild(span);
  });
  document.querySelectorAll('[data-app-install]').forEach(function (p) {
    p.appendChild(knopf('btn btn-outline-dark btn-sm'));
  });
  function zeigen(an) {
    knoepfe.forEach(function (b) {
      var ziel = b.closest('[data-app-install]') || b.closest('.app-install-fuss') || b;
      ziel.hidden = !an;
    });
  }
  zeigen(ios || android);

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    aufforderung = e;
    zeigen(true);
  });
  window.addEventListener('appinstalled', function () { aufforderung = null; zeigen(false); });

  function installieren() {
    if (aufforderung) {
      aufforderung.prompt();
      aufforderung.userChoice.then(function (r) { if (r.outcome === 'accepted') zeigen(false); aufforderung = null; });
      return;
    }
    anleitung();
  }
  function anleitung() {
    var alt = document.querySelector('.app-hinweis');
    if (alt) alt.remove();
    var box = document.createElement('div');
    box.className = 'cookie-hinweis app-hinweis';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-label', 'So installierst du die App');
    var p = document.createElement('p');
    p.textContent = ios
      ? 'Tippe in Safari unten auf das Teilen-Symbol (Quadrat mit Pfeil nach oben) und dann auf „Zum Home-Bildschirm“. ' +
        (admin ? 'Der Kalender liegt dann als eigene App auf deinem Home-Bildschirm.' : 'AnimaEqui liegt dann als App auf deinem Home-Bildschirm.')
      : 'Öffne das Menü deines Browsers (drei Punkte) und wähle „App installieren“ oder „Zum Startbildschirm hinzufügen“.';
    var ok = document.createElement('button');
    ok.type = 'button';
    ok.className = 'btn btn-fill btn-sm';
    ok.textContent = 'Alles klar';
    ok.addEventListener('click', function () { box.remove(); });
    box.appendChild(p);
    box.appendChild(ok);
    document.body.appendChild(box);
    ok.focus();
  }
})();

// Cookie-Hinweis: Die Seite nutzt nur technisch notwendige Speicherungen,
// daher ein reiner Hinweis ohne Einwilligungsabfrage.
(function () {
  var KEY = 'animaequi-cookie-hinweis';
  try { if (localStorage.getItem(KEY) === '1') return; } catch (e) {}
  var box = document.createElement('div');
  box.className = 'cookie-hinweis';
  box.setAttribute('role', 'region');
  box.setAttribute('aria-label', 'Hinweis zu Cookies');
  var text = document.createElement('p');
  text.appendChild(document.createTextNode('Diese Website verwendet nur technisch notwendige Cookies und keine Tracking- oder Werbedienste. Mehr dazu in der '));
  var link = document.createElement('a');
  link.href = '/datenschutz/';
  link.textContent = 'Datenschutzerklärung';
  text.appendChild(link);
  text.appendChild(document.createTextNode('.'));
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'btn btn-fill btn-sm';
  btn.textContent = 'Verstanden';
  btn.addEventListener('click', function () {
    try { localStorage.setItem(KEY, '1'); } catch (e) {}
    box.remove();
  });
  box.appendChild(text);
  box.appendChild(btn);
  document.body.appendChild(box);
})();
