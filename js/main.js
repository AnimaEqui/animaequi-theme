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

// Kontaktformular: sendet über die gemeinsame API (POST /api/kontakt), die auch die App nutzt
(function () {
  var form = document.getElementById('contact-form');
  if (!form) return;
  var note = document.getElementById('contact-note');
  var btn = form.querySelector('button[type="submit"]');
  var FEHLER = {
    eingabe: 'Bitte gib deinen Namen, eine gültige E-Mail-Adresse und dein Anliegen an.',
    zu_viele: 'Es wurden gerade sehr viele Nachrichten gesendet. Bitte versuch es später noch einmal oder schreib an kontakt@animaequi.de.',
    versand: 'Die Nachricht konnte gerade nicht gesendet werden. Bitte schreib an kontakt@animaequi.de oder ruf an: 08285 9289083.'
  };
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = form.elements;
    var daten = { name: f.name.value.trim(), email: f.email.value.trim(), telefon: f.telefon.value.trim(),
      nachricht: f.nachricht.value.trim(), website: f.website.value };
    if (!daten.name || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(daten.email) || daten.nachricht.length < 5) {
      note.textContent = FEHLER.eingabe;
      return;
    }
    btn.disabled = true;
    note.textContent = 'Wird gesendet …';
    fetch('/api/kontakt', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-AnimaEqui': '1' },
      body: JSON.stringify(daten)
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, fehler: 'versand' }; });
    }).then(function (r) {
      if (r.ok) {
        form.reset();
        note.textContent = 'Danke für deine Nachricht! Ich melde mich so bald wie möglich bei dir.';
      } else {
        note.textContent = FEHLER[r.fehler] || FEHLER.versand;
      }
    }).catch(function () {
      note.textContent = FEHLER.versand;
    }).then(function () { btn.disabled = false; });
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
