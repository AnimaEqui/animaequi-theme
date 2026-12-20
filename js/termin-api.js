// ============================================================
//  Schnittstelle zwischen Oberfläche und Buchungsdaten
//
//  Website, Admin-Kalender UND spätere App sprechen nur mit diesen
//  Funktionen. Im Prototyp liegen die Daten im Browser (localStorage).
//  Im echten Betrieb ersetzt ein Server diese Datei 1:1:
//
//  Öffentlich
//    GET    /api/index.php/leistungen
//    GET    /api/index.php/vorschlaege?plz=12345&leistung=training
//    POST   /api/index.php/anfragen                 Terminanfrage zu einem Vorschlag
//    POST   /api/index.php/sonderanfragen           Wunschtermin außerhalb der Arbeitszeiten
//  Admin (mit Login)
//    POST   /api/index.php/admin/login
//    GET    /api/index.php/admin/eintraege?von=…&bis=…
//    POST   /api/index.php/admin/blocker
//    PATCH  /api/index.php/admin/eintraege/:id      bestätigen, ablehnen, Uhrzeit setzen
//    DELETE /api/index.php/admin/eintraege/:id
//    GET    /api/index.php/kalender.ics?token=…     Abo für Apple/Google/Outlook-Kalender
// ============================================================
(function () {
  var E = window.TerminEngine, C = E.config;
  var KEY = 'animaequi-daten-v4';
  var heute = new Date(); heute.setHours(0, 0, 0, 0);

  var speicherFehlt = null; // Ersatz im Arbeitsspeicher, falls der Browser localStorage sperrt
  function laden() {
    if (speicherFehlt) return speicherFehlt;
    var raw = null;
    try { raw = JSON.parse(localStorage.getItem(KEY)); } catch (e) {}
    if (!raw) { raw = { eintraege: C.demo ? E.demoEintraege(heute) : [] }; speichern(raw); }
    return raw;
  }
  function speichern(d) { try { localStorage.setItem(KEY, JSON.stringify(d)); } catch (e) { speicherFehlt = d; } }
  function neueId() { return 'e' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); }
  function ok(x) { return Promise.resolve(x); }
  function kopie(x) { return JSON.parse(JSON.stringify(x)); }

  function istAdmin() { try { return sessionStorage.getItem('animaequi-admin') === '1' || !!window.__adminDemo; } catch (e) { return !!window.__adminDemo; } }
  function nurAdmin() { if (!istAdmin()) throw new Error('Nicht angemeldet'); }

  var Lokal = {
    bereit: function () { return ok(true); },
    // ---------- Öffentlich ----------
    leistungen: function () {
      return ok(C.leistungen.map(function (l) { return { id: l.id, name: l.name, info: l.info || '', dauerMin: l.dauer, preis: l.preis }; }));
    },

    vorschlaege: function (plz, leistungId) {
      var r = E.vorschlaege(plz, leistungId, laden().eintraege, heute);
      if (r.fehler) return ok({ ok: false, fehler: r.fehler, entfernungKm: r.km || null });
      return ok({
        ok: true, plz: plz, entfernungKm: r.entfernung, fahrtkosten: r.fahrtkosten,
        leistung: { id: r.leistung.id, name: r.leistung.name, dauerMin: r.leistung.dauer },
        vorschlaege: r.liste.map(function (k) {
          return { datum: k.datum, beginn: k.start, ende: k.ende, umwegKm: Math.round(k.umweg),
            naechsterTerminKm: k.naechsterKm == null ? null : Math.round(k.naechsterKm) };
        })
      });
    },

    anfrageSenden: function (a) {
      var d = laden();
      var e = { id: neueId(), typ: 'buchung', status: 'offen', datum: a.datum, start: a.beginn, ende: a.ende,
        plz: a.plz, leistung: a.leistung, extras: a.extras || [], kunde: a.kunde, nachricht: a.nachricht || '', erstellt: new Date().toISOString() };
      d.eintraege.push(e); speichern(d);
      return ok({ ok: true, id: e.id });
    },

    sonderanfrageSenden: function (a) {
      var d = laden();
      var e = { id: neueId(), typ: 'sonderanfrage', status: 'offen', datum: a.datum, wunschzeit: a.wunschzeit,
        plz: a.plz, leistung: a.leistung, extras: a.extras || [], kunde: a.kunde, nachricht: a.nachricht || '', erstellt: new Date().toISOString() };
      d.eintraege.push(e); speichern(d);
      return ok({ ok: true, id: e.id });
    },

    // ---------- Admin ----------
    login: function (benutzer, passwort) {
      var gut = passwort === C.demoPasswort;
      if (gut) { try { sessionStorage.setItem('animaequi-admin', '1'); } catch (e) { window.__adminDemo = true; } }
      return ok({ ok: gut });
    },
    status: function () { return ok({ angemeldet: istAdmin() }); },
    aboUrl: function () { return ok(null); },
    logout: function () { try { sessionStorage.removeItem('animaequi-admin'); } catch (e) {} window.__adminDemo = false; return ok({ ok: true }); },

    eintraege: function (von, bis) {
      nurAdmin();
      return ok(kopie(laden().eintraege.filter(function (e) { return (!von || e.datum >= von) && (!bis || e.datum <= bis); })));
    },

    blockerAnlegen: function (b) {
      nurAdmin();
      var d = laden();
      var e = { id: neueId(), typ: 'blocker', status: 'bestaetigt', datum: b.datum, ganzerTag: !!b.ganzerTag,
        start: b.ganzerTag ? '00:00' : b.start, ende: b.ganzerTag ? '23:59' : b.ende, notiz: b.notiz || 'Blocker' };
      d.eintraege.push(e); speichern(d);
      return ok({ ok: true, id: e.id });
    },

    eintragAendern: function (id, aenderung) {
      nurAdmin();
      var d = laden(), e = d.eintraege.filter(function (x) { return x.id === id; })[0];
      if (!e) return ok({ ok: false });
      Object.keys(aenderung).forEach(function (k) { e[k] = aenderung[k]; });
      speichern(d);
      return ok({ ok: true });
    },

    eintragLoeschen: function (id) {
      nurAdmin();
      var d = laden();
      d.eintraege = d.eintraege.filter(function (x) { return x.id !== id; });
      speichern(d);
      return ok({ ok: true });
    },

    // Kalenderdatei (iCalendar) mit allen belegten Zeiten – zum Import in Apple/Google/Outlook
    icsExport: function () {
      nurAdmin();
      var namen = {}; C.leistungen.forEach(function (l) { namen[l.id] = l.name; });
      function dt(datum, zeit) { return datum.replace(/-/g, '') + 'T' + zeit.replace(':', '') + '00'; }
      function esc(s) { return String(s || '').replace(/[\\,;]/g, function (c) { return '\\' + c; }).replace(/\n/g, '\\n'); }
      var z = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//AnimaEqui//Termine//DE', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:AnimaEqui Termine', 'X-WR-TIMEZONE:Europe/Berlin'];
      var stamp = new Date().toISOString().replace(/[-:]/g, '').slice(0, 15) + 'Z';
      laden().eintraege.forEach(function (e) {
        if (e.status === 'abgelehnt' || !e.start) return;
        var titel = e.typ === 'blocker' ? (e.notiz || 'Blocker') :
          (e.status === 'offen' ? '[Anfrage] ' : '') + (namen[e.leistung] || 'Termin') + (e.kunde ? ' – ' + e.kunde.name : '');
        z.push('BEGIN:VEVENT', 'UID:' + e.id + '@animaequi', 'DTSTAMP:' + stamp);
        if (e.ganzerTag) {
          var n = E.vonIso(e.datum); n.setDate(n.getDate() + 1);
          z.push('DTSTART;VALUE=DATE:' + e.datum.replace(/-/g, ''), 'DTEND;VALUE=DATE:' + E.iso(n).replace(/-/g, ''));
        } else {
          z.push('DTSTART;TZID=Europe/Berlin:' + dt(e.datum, e.start), 'DTEND;TZID=Europe/Berlin:' + dt(e.datum, e.ende));
        }
        z.push('SUMMARY:' + esc(titel));
        if (e.plz) z.push('LOCATION:' + esc((e.kunde && e.kunde.adresse) || 'PLZ ' + e.plz));
        if (e.kunde) z.push('DESCRIPTION:' + esc([e.kunde.pferd ? 'Pferd: ' + e.kunde.pferd : '', e.kunde.telefon ? 'Tel: ' + e.kunde.telefon : '', e.kunde.email || '', e.nachricht || ''].filter(Boolean).join('\n')));
        z.push('END:VEVENT');
      });
      z.push('END:VCALENDAR');
      return ok(z.join('\r\n'));
    },

    demoZuruecksetzen: function () { try { localStorage.removeItem(KEY); } catch (e) {} speicherFehlt = null; laden(); return ok({ ok: true }); }
  };

  // ============================================================
  //  Server-Modus: dieselben Funktionen, aber über die PHP-API
  // ============================================================
  var BASIS = C.apiBasis || 'api/index.php';
  function rufe(methode, pfad, daten) {
    var opt = { method: methode, credentials: 'same-origin', headers: { 'X-AnimaEqui': '1' } };
    if (daten) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(daten); }
    return fetch(BASIS + '/' + pfad, opt).then(function (r) {
      return r.json().catch(function () { return { ok: false, fehler: 'server' }; }).then(function (j) { j.httpStatus = r.status; return j; });
    }, function () { return { ok: false, fehler: 'netz' }; });
  }
  function q(o) { return Object.keys(o).filter(function (k) { return o[k]; }).map(function (k) { return k + '=' + encodeURIComponent(o[k]); }).join('&'); }
  var geladen = null;

  var Server = {
    // Einstellungen (Arbeitszeiten, Leistungen …) kommen vom Server, damit Website und App gleich rechnen
    bereit: function () {
      return geladen || (geladen = rufe('GET', 'einstellungen').then(function (r) {
        if (r.ok) Object.keys(r.einstellungen).forEach(function (k) { C[k] = r.einstellungen[k]; });
        return r.ok;
      }));
    },
    leistungen: function () { return Server.bereit().then(function () { return rufe('GET', 'leistungen'); }).then(function (r) { return r.leistungen || []; }); },
    vorschlaege: function (plz, leistung) { return rufe('GET', 'vorschlaege?' + q({ plz: plz, leistung: leistung })); },
    anfrageSenden: function (a) { return rufe('POST', 'anfragen', a); },
    sonderanfrageSenden: function (a) { return rufe('POST', 'sonderanfragen', a); },

    login: function (benutzer, passwort) { return rufe('POST', 'admin/login', { benutzer: benutzer, passwort: passwort }); },
    logout: function () { return rufe('POST', 'admin/logout', {}); },
    status: function () { return Server.bereit().then(function () { return rufe('GET', 'admin/status'); }); },
    eintraege: function (von, bis) { return rufe('GET', 'admin/eintraege?' + q({ von: von, bis: bis })).then(function (r) { return r.eintraege || []; }); },
    blockerAnlegen: function (b) { return rufe('POST', 'admin/blocker', b); },
    eintragAendern: function (id, aenderung) { return rufe('PATCH', 'admin/eintraege/' + encodeURIComponent(id), aenderung); },
    eintragLoeschen: function (id) { return rufe('DELETE', 'admin/eintraege/' + encodeURIComponent(id)); },
    aboUrl: function () { return rufe('GET', 'admin/abo').then(function (r) { return r.url || null; }); },
    icsExport: function () { return Promise.resolve(null); },
    demoZuruecksetzen: function () { return Promise.resolve({ ok: false }); }
  };

  window.TerminAPI = C.apiModus === 'server' ? Server : Lokal;
  window.TerminAPI.modus = C.apiModus === 'server' ? 'server' : 'lokal';
})();
