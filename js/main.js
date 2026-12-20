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
