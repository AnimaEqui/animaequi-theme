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
