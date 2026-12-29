// Kundenbereich – nutzt ausschließlich window.KundenAPI (wie die spätere App)
(function () {
  var API = window.KundenAPI;
  var $ = function (id) { return document.getElementById(id); };
  var VIEWS = ['login-view', 'vergessen-view', 'neu-view', 'passwort-view', 'bereich-view', 'bericht-view'];
  var ART = { pdf: 'PDF', jpg: 'Bild', jpeg: 'Bild', png: 'Bild', webp: 'Bild', heic: 'Bild', doc: 'Word', docx: 'Word', odt: 'Text', xls: 'Excel', xlsx: 'Excel', ods: 'Tabelle', txt: 'Text' };
  var token = null, ziel = null;

  function zeige(id) {
    VIEWS.forEach(function (v) { $(v).hidden = v !== id; });
    $('logout').hidden = id !== 'bereich-view' && id !== 'bericht-view';
    var h = $(id).querySelector('h1'); if (h) { h.tabIndex = -1; }
  }
  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text != null) x.textContent = text; return x; }
  function groesse(b) { return b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function datum(iso) { var d = new Date(iso); return d.toLocaleDateString('de-DE', { day: 'numeric', month: 'long', year: 'numeric' }); }
  function fehlerText(f) {
    return f === 'gesperrt' ? 'Zu viele Versuche. Bitte warte 15 Minuten.'
      : f === 'netz' ? 'Keine Verbindung zum Server. Bitte versuch es gleich noch einmal.'
      : f === 'passwort_kurz' ? 'Das Passwort braucht mindestens 10 Zeichen.'
      : f === 'link_ungueltig' ? 'Dieser Link ist abgelaufen oder wurde schon benutzt. Fordere unten einfach einen neuen an.'
      : 'Das hat leider nicht geklappt.';
  }

  // ---------- Start ----------
  function start() {
    var p = new URLSearchParams(location.search);
    token = p.get('einladung') || p.get('passwort');
    if (token) {
      // Link aus der Adresszeile entfernen, damit er nicht im Verlauf oder beim Teilen auftaucht
      history.replaceState(null, '', location.pathname);
      API.linkPruefen(token).then(function (r) {
        if (!r.ok) { zeige('vergessen-view'); $('vergessen-note').textContent = fehlerText(r.fehler === 'gesperrt' ? 'gesperrt' : 'link_ungueltig'); return; }
        $('passwort-title').textContent = r.art === 'einladung' ? 'Willkommen, ' + r.name : 'Neues Passwort';
        $('passwort-info').textContent = r.art === 'einladung'
          ? 'Lege ein Passwort für deinen Kundenzugang fest. Du meldest dich danach mit ' + r.email + ' an.'
          : 'Lege ein neues Passwort für ' + r.email + ' fest.';
        $('p-email').value = r.email;
        zeige('passwort-view'); $('p-pw').focus();
      });
      return;
    }
    ziel = p.get('bericht'); // aus einer Benachrichtigung oder E-Mail
    if (location.search) history.replaceState(null, '', location.pathname);
    API.status().then(function (s) {
      if (s.angemeldet) bereich(s.kunde); else { zeige('login-view'); $('email').focus(); }
    });
  }

  // ---------- Anmelden ----------
  $('login-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var err = $('login-error');
    API.login($('email').value.trim(), $('pw').value).then(function (r) {
      $('pw').value = '';
      if (r.ok) { err.hidden = true; bereich(r.kunde); return; }
      err.textContent = r.fehler === 'falsch' ? 'E-Mail-Adresse oder Passwort stimmt nicht.' : fehlerText(r.fehler);
      err.hidden = false;
    });
  });
  $('logout').addEventListener('click', function () { window.KundenBerichte.vergessen(); window.Push.vergessen('kunde').then(API.logout).then(function () { zeige('login-view'); $('email').focus(); }); });

  // ---------- Passwort vergessen ----------
  $('vergessen-start').addEventListener('click', function () { $('v-email').value = $('email').value; zeige('vergessen-view'); $('v-email').focus(); });
  $('vergessen-zurueck').addEventListener('click', function () { zeige('login-view'); $('email').focus(); });
  $('vergessen-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var mail = $('v-email').value.trim();
    if (!/\S+@\S+\.\S+/.test(mail)) { $('vergessen-note').textContent = 'Bitte gib eine gültige E-Mail-Adresse ein.'; return; }
    API.passwortVergessen(mail).then(function (r) {
      $('vergessen-note').textContent = r.ok ? 'Wenn die Adresse bei mir hinterlegt ist, ist der Link jetzt unterwegs. Schau auch im Spam-Ordner nach.' : fehlerText(r.fehler);
    });
  });

  // ---------- Selbst registrieren ----------
  $('neu-start').addEventListener('click', function () { $('n-email').value = $('email').value; zeige('neu-view'); $('n-name').focus(); });
  $('neu-zurueck').addEventListener('click', function () { zeige('login-view'); $('email').focus(); });
  $('neu-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var note = $('neu-note'), name = $('n-name').value.trim(), mail = $('n-email').value.trim();
    if (name.length < 2) { note.textContent = 'Bitte gib deinen Namen ein.'; $('n-name').focus(); return; }
    if (!/\S+@\S+\.\S+/.test(mail)) { note.textContent = 'Bitte gib eine gültige E-Mail-Adresse ein.'; $('n-email').focus(); return; }
    $('neu-senden').disabled = true;
    API.registrieren({ name: name, email: mail, pferd: $('n-pferd').value.trim() }).then(function (r) {
      $('neu-senden').disabled = false;
      note.textContent = r.ok ? 'Der Link ist unterwegs an ' + mail + '. Schau auch im Spam-Ordner nach.'
        : r.fehler === 'zu_viele' ? 'Zu viele Versuche. Bitte warte eine Stunde.'
        : r.fehler === 'eingabe' ? 'Bitte prüfe Name und E-Mail-Adresse.' : fehlerText(r.fehler);
    });
  });

  // ---------- Passwort festlegen ----------
  $('passwort-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var err = $('passwort-error'), pw = $('p-pw').value;
    if (pw.length < 10) { err.textContent = fehlerText('passwort_kurz'); err.hidden = false; return; }
    if (pw !== $('p-pw2').value) { err.textContent = 'Die beiden Passwörter stimmen nicht überein.'; err.hidden = false; return; }
    API.passwortSetzen(token, pw).then(function (r) {
      if (!r.ok) { err.textContent = fehlerText(r.fehler); err.hidden = false; return; }
      token = null; $('p-pw').value = $('p-pw2').value = ''; err.hidden = true;
      bereich(r.kunde);
    });
  });

  // ---------- Unterlagen ----------
  function bereich(k) {
    $('bereich-title').textContent = 'Hallo ' + (k && k.name ? k.name.split(' ')[0] : '');
    zeige('bereich-view');
    window.KundenBerichte.laden();
    window.Push.karte($('push-karte'), 'kunde');
    if (ziel) { window.KundenBerichte.oeffnen(ziel); ziel = null; }
    var ul = $('dateien'); ul.innerHTML = ''; ul.appendChild(el('li', 'hint', 'Unterlagen werden geladen …'));
    API.dateien().then(function (r) {
      ul.innerHTML = '';
      if (!r.ok) { if (r.fehler === 'nicht_angemeldet') { zeige('login-view'); return; } ul.appendChild(el('li', 'hint', fehlerText(r.fehler))); return; }
      if (!r.dateien.length) { ul.appendChild(el('li', 'hint', 'Noch keine Unterlagen. Sobald ich etwas für dich bereitstelle, bekommst du Bescheid.')); return; }
      r.dateien.forEach(function (d) {
        var li = el('li', 'datei');
        var info = el('div', 'datei-info');
        info.appendChild(el('span', 'datei-titel', d.titel));
        info.appendChild(el('span', 'datei-meta', (ART[d.art] || d.art.toUpperCase()) + ' · ' + groesse(d.groesse) + ' · ' + datum(d.erstellt) + (d.geoeffnet ? '' : ' · neu')));
        li.appendChild(info);
        var akt = el('div', 'datei-aktionen');
        if (d.anzeigbar) {
          akt.appendChild(window.Felder.dateiKnopf('Ansehen', 'btn-outline-dark', API.dateiUrl(d.id, true), d.dateiname, false, d.titel + ' ansehen'));
        }
        if (!d.anzeigbar || navigator.standalone !== true) akt.appendChild(window.Felder.dateiKnopf('Herunterladen', 'btn-dark', API.dateiUrl(d.id, false), d.dateiname, true, d.titel + ' herunterladen'));
        li.appendChild(akt);
        ul.appendChild(li);
      });
    });
  }

  // Als App oft lange offen: beim Zurückholen in den Vordergrund neu laden
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && !$('bereich-view').hidden) API.status().then(function (s) { if (s.angemeldet) bereich(s.kunde); else zeige('login-view'); });
  });

  window.KundenBereich = { zeige: zeige };
  start();
})();
