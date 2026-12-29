// Admin-Kalender – nutzt ausschließlich window.TerminAPI (wie die spätere App)
(function () {
  var API = window.TerminAPI, E = window.TerminEngine, C = E.config;
  var $ = function (id) { return document.getElementById(id); };
  var WT = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
  var WTL = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
  var MON = ['Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sep.', 'Okt.', 'Nov.', 'Dez.'];
  var LEIST = {}; C.leistungen.forEach(function (l) { LEIST[l.id] = l; });
  var montag = wochenStart(new Date());

  function wochenStart(d) { var x = new Date(d); x.setHours(0, 0, 0, 0); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x; }
  function datumKurz(iso) { var d = E.vonIso(iso); return WT[d.getDay()] + ', ' + d.getDate() + '. ' + MON[d.getMonth()]; }
  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text != null) x.textContent = text; return x; }
  function btn(text, cls, fn, label) { var b = el('button', 'btn btn-sm ' + (cls || 'btn-outline-dark'), text); b.type = 'button'; if (label) b.setAttribute('aria-label', label); b.addEventListener('click', fn); return b; }

  // ---------- Login ----------
  var server = API.modus === 'server';
  if (server) { $('demo-badge').hidden = true; $('abo-lokal').hidden = true; $('abo-server').hidden = false; }
  else { $('user').closest('.field').hidden = true; $('vergessen-slot').hidden = true; }

  function zeige() {
    API.status().then(function (s) {
      var drin = !!s.angemeldet;
      $('vergessen-view').hidden = $('zugang-view').hidden = true;
      $('login-view').hidden = drin; $('admin-view').hidden = !drin; $('logout').hidden = !drin; $('editor-view').hidden = true;
      if (drin) { alles(); if (server) API.aboUrl().then(function (u) { $('abo-url').value = u || ''; }); }
      else (server ? $('user') : $('pw')).focus();
    });
  }
  $('login-form').addEventListener('submit', function (e) {
    e.preventDefault();
    API.login($('user').value.trim(), $('pw').value).then(function (r) {
      var err = $('login-error');
      err.textContent = r.ok ? '' : r.fehler === 'gesperrt' ? 'Zu viele Fehlversuche. Bitte 15 Minuten warten.' : r.fehler === 'netz' ? 'Server nicht erreichbar.' : 'Benutzername oder Passwort stimmt nicht.';
      err.hidden = !!r.ok; $('pw').value = ''; zeige();
    });
  });

  // ---------- Zugang vergessen ----------
  var zugangToken = null;
  function loginAnsicht(id) {
    ['login-view', 'vergessen-view', 'zugang-view', 'admin-view', 'editor-view'].forEach(function (v) { $(v).hidden = v !== id; });
    $('logout').hidden = true;
  }
  function zugangFehler(f) {
    return f === 'gesperrt' ? 'Zu viele Versuche. Bitte 15 Minuten warten.'
      : f === 'zu_viele' ? 'Es wurde gerade schon eine E-Mail angefordert. Bitte schau ins Postfach und in den Spam-Ordner oder versuch es später noch einmal.'
      : f === 'mail' ? 'Die E-Mail konnte nicht verschickt werden. Bitte nutze den Weg über WordPress.'
      : f === 'netz' ? 'Server nicht erreichbar.'
      : f === 'link_ungueltig' ? 'Dieser Link ist abgelaufen oder wurde schon benutzt. Fordere einfach einen neuen an.'
      : f === 'benutzer_fehlt' ? 'Bitte gib einen Benutzernamen ein.'
      : f === 'passwort_kurz' ? 'Das Passwort braucht mindestens 12 Zeichen.'
      : 'Das hat leider nicht geklappt.';
  }
  function zugangLink(token) {
    zugangToken = token;
    API.zugangPruefen(token).then(function (r) {
      if (!r.ok) { loginAnsicht('vergessen-view'); $('vergessen-note').textContent = zugangFehler(r.fehler); return; }
      $('z-user').value = r.benutzer; loginAnsicht('zugang-view'); $('z-pw').focus();
    });
  }
  $('vergessen-start').addEventListener('click', function () { $('vergessen-note').textContent = ''; loginAnsicht('vergessen-view'); $('vergessen-senden').focus(); });
  $('vergessen-zurueck').addEventListener('click', function () { loginAnsicht('login-view'); $('user').focus(); });
  $('vergessen-senden').addEventListener('click', function () {
    var b = this; b.disabled = true;
    API.zugangVergessen().then(function (r) {
      b.disabled = false;
      $('vergessen-note').textContent = r.ok ? 'Die E-Mail an ' + r.an + ' ist unterwegs. Der Link gilt ' + r.gueltigMinuten + ' Minuten. Schau auch im Spam-Ordner nach.' : zugangFehler(r.fehler);
    });
  });
  $('zugang-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var err = $('zugang-error'), pw = $('z-pw').value, benutzer = $('z-user').value.trim();
    function fehler(t) { err.textContent = t; err.hidden = false; }
    if (!benutzer) { fehler(zugangFehler('benutzer_fehlt')); return; }
    if (pw.length < 12) { fehler(zugangFehler('passwort_kurz')); return; }
    if (pw !== $('z-pw2').value) { fehler('Die beiden Passwörter stimmen nicht überein.'); return; }
    API.zugangSetzen(zugangToken, benutzer, pw).then(function (r) {
      if (!r.ok) { fehler(zugangFehler(r.fehler)); return; }
      zugangToken = null; $('z-pw').value = $('z-pw2').value = ''; err.hidden = true;
      zeige();
    });
  });

  $('logout').addEventListener('click', function () { (server && window.Push ? window.Push.vergessen('admin') : Promise.resolve()).then(API.logout).then(zeige); });
  $('abo-copy').addEventListener('click', function () {
    var u = $('abo-url').value;
    (navigator.clipboard ? navigator.clipboard.writeText(u) : Promise.reject()).then(function () { $('abo-note').textContent = 'Adresse kopiert.'; },
      function () { $('abo-url').select(); $('abo-note').textContent = 'Bitte die markierte Adresse kopieren.'; });
  });

  function alles() { anfragen(); woche(); naechster(); }

  // ---------- Navigation ----------
  // Absprung in die Standard-Karten-App: Apple Karten auf iPhone/iPad/Mac, Karten-App auf Android, sonst Google Maps.
  function naviUrl(n) {
    var ua = navigator.userAgent || '';
    if (/iPhone|iPad|iPod|Macintosh/.test(ua)) return n.apple;
    if (/Android/.test(ua)) return n.geo;
    return n.google;
  }
  function naviLink(n, text, cls) {
    var a = el('a', cls, text); a.href = naviUrl(n); a.target = '_blank'; a.rel = 'noopener';
    return a;
  }
  function naechster() {
    API.naechsterTermin().then(function (t) {
      var link = $('nav-link'), adr = $('nav-adresse');
      if (!t) { $('nav-info').textContent = 'Kein bestätigter Termin in Sicht.'; link.hidden = true; adr.hidden = true; return; }
      $('nav-info').textContent = (t.datum === E.iso(new Date()) ? 'Heute' : datumKurz(t.datum)) + ', ' + t.start + '–' + t.ende + ' Uhr · ' +
        (t.kunde ? t.kunde.name : '') + (t.kunde && t.kunde.pferd ? ' mit ' + t.kunde.pferd : '') + ' · ' + (t.titel || E.eintragTitel(t));
      if (t.navigation) {
        adr.textContent = t.navigation.adresse + (t.kunde && t.kunde.telefon ? ' · Tel. ' + t.kunde.telefon : ''); adr.hidden = false;
        link.href = naviUrl(t.navigation); link.hidden = false;
      } else {
        adr.textContent = 'Für diesen Termin ist keine Adresse hinterlegt (PLZ ' + (t.plz || '?') + ').'; adr.hidden = false; link.hidden = true;
      }
    });
  }

  // ---------- Offene Anfragen ----------
  function anfragen() {
    API.eintraege().then(function (liste) {
      var offen = liste.filter(function (e) { return e.status === 'offen' && (e.typ === 'buchung' || e.typ === 'sonderanfrage'); })
        .sort(function (a, b) { return a.datum < b.datum ? -1 : 1; });
      var ul = $('req-list'); ul.innerHTML = '';
      $('req-count').textContent = offen.length ? '(' + offen.length + ')' : '';
      if (!offen.length) { ul.appendChild(el('li', 'hint', 'Keine offenen Anfragen.')); return; }
      offen.forEach(function (e) {
        var li = el('li', 'req' + (e.typ === 'sonderanfrage' ? ' req-special' : ''));
        var kopf = el('div', 'req-head');
        kopf.appendChild(el('strong', null, datumKurz(e.datum) + (e.start ? ', ' + e.start + '–' + e.ende + ' Uhr' : ' · Wunsch: ' + (e.wunschzeit || 'egal'))));
        if (e.typ === 'sonderanfrage') kopf.appendChild(el('span', 'tag-special', 'Sonderanfrage'));
        li.appendChild(kopf);
        li.appendChild(el('p', null, E.eintragTitel(e) + ' (ca. ' + E.eintragDauer(e) + ' Min.) · ' + (e.kunde ? e.kunde.name : '') + (e.kunde && e.kunde.pferd ? ' mit ' + e.kunde.pferd : '')));
        if (e.plz && E.fahrtkosten) {
          var fk = E.fahrtkosten(e.plz);
          if (fk) {
            var entfaellt = e.typ === 'buchung' && C.fahrtkosten && C.fahrtkosten.entfaelltBeiVorschlag; // derzeit aus (Regelwerk)
            li.appendChild(el('p', 'req-info', fk.km + ' km · Fahrtkosten ' + (!fk.euro ? 'kostenfrei' : entfaellt ? 'entfallen (Vorschlagstermin)' : fk.euro.toFixed(2).replace('.', ',') + ' €')));
          }
        }
        if (e.zahlung && e.zahlung.name) li.appendChild(el('p', 'req-info', 'Zahlungsart: ' + e.zahlung.name + ' · Gesamt ' + e.zahlung.betrag.toFixed(2).replace('.', ',') + ' €'));
        var info = [e.kunde && e.kunde.adresse ? e.kunde.adresse : 'PLZ ' + e.plz, e.kunde && e.kunde.telefon, e.kunde && e.kunde.email].filter(Boolean).join(' · ');
        li.appendChild(el('p', 'req-info', info));
        if (e.kunde && e.kunde.unterlagen) li.appendChild(el('p', 'req-info', 'Unterlagen: ' + (e.kunde.unterlagen === 'zugang' ? 'über Kundenzugang (Einladung geht mit der Bestätigung raus)' : 'per E-Mail')));
        if (e.nachricht) li.appendChild(el('p', 'req-msg', '„' + e.nachricht + '“'));
        var akt = el('div', 'req-actions');
        if (e.typ === 'sonderanfrage') {
          var lab = el('label', 'inline-time', 'Beginn ');
          var t = el('input'); t.type = 'time'; t.step = 900; t.value = e.wunschzeit === 'Nachmittag' ? '14:00' : e.wunschzeit === 'Abend' ? '17:00' : '10:00';
          lab.appendChild(t); akt.appendChild(lab);
          akt.appendChild(btn('Bestätigen', 'btn-dark', function () {
            var dauer = E.eintragDauer(e); // Summe aller gebuchten Module
            API.eintragAendern(e.id, { status: 'bestaetigt', start: t.value, ende: E.fmt(E.hm(t.value) + dauer) }).then(alles);
          }));
        } else {
          akt.appendChild(btn('Bestätigen', 'btn-dark', function () { API.eintragAendern(e.id, { status: 'bestaetigt' }).then(alles); }));
        }
        akt.appendChild(btn('Ablehnen', null, function () { API.eintragAendern(e.id, { status: 'abgelehnt' }).then(alles); }));
        li.appendChild(akt);
        ul.appendChild(li);
      });
    });
  }

  // ---------- Wochenkalender ----------
  function woche() {
    var tage = [];
    for (var i = 0; i < 7; i++) { var d = new Date(montag); d.setDate(d.getDate() + i); tage.push(d); }
    var von = E.iso(tage[0]), bis = E.iso(tage[6]);
    $('week-label').textContent = tage[0].getDate() + '. ' + MON[tage[0].getMonth()] + ' – ' + tage[6].getDate() + '. ' + MON[tage[6].getMonth()] + ' ' + tage[6].getFullYear();
    API.eintraege(von, bis).then(function (liste) {
      var box = $('week'); box.innerHTML = '';
      var heute = E.iso(new Date());
      tage.forEach(function (d) {
        var key = E.iso(d), az = E.arbeitszeit(d);
        var col = el('div', 'day' + (az ? ' day-work' : '') + (key === heute ? ' day-today' : ''));
        var head = el('div', 'day-head');
        head.appendChild(el('strong', null, WTL[d.getDay()] + ', ' + d.getDate() + '. ' + MON[d.getMonth()]));
        head.appendChild(el('span', 'day-sub', E.istFeiertag(d) ? 'Feiertag / frei' : az ? 'Tourtag ' + E.fmt(az.beginn) + '–' + E.fmt(az.ende) : 'nur Sonderanfrage'));
        col.appendChild(head);
        var evs = liste.filter(function (e) { return e.datum === key && e.status !== 'abgelehnt' && e.status !== 'storniert'; })
          .sort(function (a, b) { return (a.ganzerTag ? -1 : 0) - (b.ganzerTag ? -1 : 0) || ((a.start || '99') < (b.start || '99') ? -1 : 1); });
        var ul = el('ul', 'events');
        evs.forEach(function (e) {
          var cls = e.typ === 'blocker' ? 'ev-block' : e.status === 'offen' ? 'ev-open' : 'ev-ok';
          var li = el('li', 'ev ' + cls);
          var zeit = e.ganzerTag ? 'Ganzer Tag' : e.start ? e.start + '–' + e.ende : 'Zeit offen';
          li.appendChild(el('span', 'ev-time', zeit));
          var titel = e.typ === 'blocker' ? (e.notiz || 'Blocker') : E.eintragTitel(e) + (e.kunde ? ' · ' + e.kunde.name : '');
          li.appendChild(el('span', 'ev-title', titel));
          if (e.plz && e.typ !== 'blocker') li.appendChild(el('span', 'ev-place', e.navigation ? e.navigation.adresse : 'PLZ ' + e.plz));
          if (e.navigation && e.typ !== 'blocker') li.appendChild(naviLink(e.navigation, 'Navigation starten', 'btn-link ev-navi'));
          if (e.typ === 'blocker') li.appendChild(btn('Entfernen', 'btn-link', function () { API.eintragLoeschen(e.id).then(alles); }, 'Blocker ' + titel + ' am ' + datumKurz(key) + ' entfernen'));
          else if (e.status === 'bestaetigt') li.appendChild(btn('Absagen', 'btn-link', function () { API.eintragAendern(e.id, { status: 'storniert' }).then(alles); }, 'Termin ' + titel + ' am ' + datumKurz(key) + ' absagen'));
          ul.appendChild(li);
        });
        if (!evs.length) ul.appendChild(el('li', 'ev-empty', az ? 'Noch frei' : '–'));
        col.appendChild(ul);
        if (!evs.some(function (e) { return e.ganzerTag; })) {
          col.appendChild(btn('Tag blocken', 'btn-link', function () { API.blockerAnlegen({ datum: key, ganzerTag: true, notiz: 'Geblockt' }).then(alles); }, WTL[d.getDay()] + ' ' + d.getDate() + '. ' + MON[d.getMonth()] + ' blocken'));
        }
        box.appendChild(col);
      });
    });
  }
  $('prev-week').addEventListener('click', function () { montag.setDate(montag.getDate() - 7); woche(); });
  $('next-week').addEventListener('click', function () { montag.setDate(montag.getDate() + 7); woche(); });
  $('this-week').addEventListener('click', function () { montag = wochenStart(new Date()); woche(); });

  // ---------- Blocker ----------
  $('b-ganz').addEventListener('change', function () { $('b-von').disabled = $('b-bis').disabled = this.checked; });
  $('b-datum').value = E.iso(new Date());
  $('block-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var datum = $('b-datum').value, ganz = $('b-ganz').checked, von = $('b-von').value, bis = $('b-bis').value;
    if (!datum) { $('block-note').textContent = 'Bitte ein Datum wählen.'; return; }
    if (!ganz && (!von || !bis || von >= bis)) { $('block-note').textContent = 'Bitte eine gültige Uhrzeit wählen (Von vor Bis).'; return; }
    API.blockerAnlegen({ datum: datum, ganzerTag: ganz, start: von, ende: bis, notiz: $('b-notiz').value.trim() }).then(function () {
      $('block-note').textContent = 'Blocker gespeichert: ' + datumKurz(datum) + (ganz ? ', ganzer Tag' : ', ' + von + '–' + bis + ' Uhr') + '. Diese Zeit wird nicht mehr vorgeschlagen.';
      $('b-notiz').value = '';
      montag = wochenStart(E.vonIso(datum)); alles();
    });
  });

  // ---------- Export / Demo ----------
  $('ics').addEventListener('click', function () {
    API.icsExport().then(function (txt) {
      var a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([txt], { type: 'text/calendar' }));
      a.download = 'animaequi-termine.ics'; document.body.appendChild(a); a.click(); a.remove();
    });
  });
  $('reset').addEventListener('click', function () { API.demoZuruecksetzen().then(alles); });

  // Als installierte App bleibt die Seite oft lange offen: beim Zurückholen in den Vordergrund neu laden
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && !$('admin-view').hidden) alles();
  });

  // Link „Zugang vergessen“: aus der Adresszeile entfernen, damit er nicht im Verlauf auftaucht
  var link = new URLSearchParams(location.search).get('zugang');
  if (link) { history.replaceState(null, '', location.pathname); zugangLink(link); }
  else zeige();
})();
