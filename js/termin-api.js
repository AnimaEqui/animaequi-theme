// ============================================================
//  Schnittstelle zwischen Oberfläche und Buchungsdaten
//
//  Website, Admin-Kalender UND spätere App sprechen nur mit diesen
//  Funktionen. Im Prototyp liegen die Daten im Browser (localStorage).
//  Im echten Betrieb ersetzt ein Server diese Datei 1:1:
//
//  Öffentlich
//    GET    /api/index.php/leistungen                Leistungsmodule (frei kombinierbar)
//    GET    /api/index.php/auswahl?leistungen=training,analyse        Preis und Dauer einer Kombination
//    GET    /api/index.php/vorschlaege?plz=12345&leistungen=training,analyse
//    POST   /api/index.php/anfragen                 Terminanfrage zu einem Vorschlag
//    POST   /api/index.php/sonderanfragen           Wunschtermin außerhalb der Arbeitszeiten
//  Admin (mit Login)
//    POST   /api/index.php/admin/login
//    GET    /api/index.php/admin/eintraege?von=…&bis=…   je Eintrag mit "navigation" (Ziel für die Karten-App)
//    GET    /api/index.php/admin/naechster          nächster bestätigter Kundentermin mit Navigationsziel
//    POST   /api/index.php/admin/blocker
//    PATCH  /api/index.php/admin/eintraege/:id      bestätigen, ablehnen, Uhrzeit setzen
//    DELETE /api/index.php/admin/eintraege/:id
//    POST   /api/index.php/admin/eintraege/:id/anamnesebogen   Erstanamnesebogen (erneut) an den Kunden senden
//    GET    /api/index.php/admin/anamnesebogen      Ist ein Bogen hinterlegt? (Name, Größe, Datum)
//    POST   /api/index.php/admin/anamnesebogen?name=…   PDF hochladen (Body = PDF-Datei, Content-Type application/pdf)
//    GET    /api/index.php/admin/anamnesebogen/datei     hinterlegtes PDF ansehen
//    DELETE /api/index.php/admin/anamnesebogen
//  E-Mails an Kunden (Server): Eingangsbestätigung nach jeder Anfrage, Bestätigung mit
//  Erstanamnesebogen im Anhang (erster Termin je E-Mail-Adresse), Absage. PATCH antwortet mit "mail".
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
  // Gesamtbetrag wie zahlung_berechnen() in api/lib/engine.php
  function zahlung(w, plz, artId) {
    var za = (C.zahlungsarten || []).filter(function (z) { return z.id === artId; })[0] || null;
    var fk = (E.fahrtkosten(plz) || { euro: 0 }).euro, auf = za && za.aufschlag || 0;
    var betrag = Math.round((w.preis + fk + auf) * 100) / 100;
    return { art: za && za.id, name: za && za.name, leistungen: w.preis, fahrtkosten: fk, aufschlag: auf, betrag: betrag,
      paypalUrl: za && za.id === 'paypal' && C.paypalMe ? 'https://paypal.me/' + C.paypalMe + '/' + betrag.toFixed(2) + 'EUR' : null };
  }
  // Anfahrtsadresse aus Straße, PLZ und Ort zusammensetzen (wie auf dem Server)
  function adresseBauen(k) { if (k && k.strasse && k.ort) k.adresse = k.strasse + ', ' + (k.plz || '') + ' ' + k.ort; }
  // Gleiche Form wie die Antworten der PHP-API
  function leistungAusgabe(l) { return { id: l.id, name: l.name, info: l.info || '', dauerMin: l.dauer, preis: l.preis, nurMit: l.nurMit || [] }; }
  function auswahlAusgabe(a) { return { leistungen: a.leistungen.map(leistungAusgabe), dauerMin: a.dauer, preis: a.preis }; }

  var Lokal = {
    bereit: function () { return ok(true); },
    // ---------- Öffentlich ----------
    leistungen: function () {
      return ok(C.leistungen.map(leistungAusgabe));
    },

    auswahl: function (ids) {
      var a = E.auswahl(ids);
      return ok(a.fehler ? { ok: false, fehler: 'leistungen', grund: a.fehler } : { ok: true, auswahl: auswahlAusgabe(a) });
    },

    vorschlaege: function (plz, ids) {
      var r = E.vorschlaege(plz, ids, laden().eintraege, heute);
      if (r.fehler) return ok({ ok: false, fehler: r.fehler, entfernungKm: r.km || null });
      return ok({
        ok: true, plz: plz, entfernungKm: r.entfernung, fahrtkosten: r.fahrtkosten,
        auswahl: auswahlAusgabe(r.auswahl), gesamtpreis: r.auswahl.preis + (r.fahrtkosten ? r.fahrtkosten.euro : 0),
        vorschlaege: r.liste.map(function (k) {
          return { datum: k.datum, beginn: k.start, ende: k.ende, umwegKm: Math.round(k.umweg),
            naechsterTerminKm: k.naechsterKm == null ? null : Math.round(k.naechsterKm) };
        })
      });
    },

    anfrageSenden: function (a) {
      adresseBauen(a.kunde);
      var d = laden(), w = E.auswahl(a.leistungen);
      if (w.fehler) return ok({ ok: false, fehler: 'leistungen' });
      var zl = zahlung(w, a.plz, a.zahlungsart);
      if (!zl.art) return ok({ ok: false, fehler: 'zahlungsart' });
      var e = { id: neueId(), typ: 'buchung', status: 'offen', datum: a.datum, start: a.beginn, ende: E.fmt(E.hm(a.beginn) + w.dauer),
        plz: a.plz, leistung: w.ids[0], extras: w.ids.slice(1), zahlungsart: zl.art, zahlung: zl, kunde: a.kunde, nachricht: a.nachricht || '', erstellt: new Date().toISOString() };
      d.eintraege.push(e); speichern(d);
      return ok({ ok: true, id: e.id, zahlung: zl });
    },

    sonderanfrageSenden: function (a) {
      adresseBauen(a.kunde);
      var d = laden(), w = E.auswahl(a.leistungen);
      if (w.fehler) return ok({ ok: false, fehler: 'leistungen' });
      var zl = zahlung(w, a.plz, a.zahlungsart);
      if (!zl.art) return ok({ ok: false, fehler: 'zahlungsart' });
      var e = { id: neueId(), typ: 'sonderanfrage', status: 'offen', datum: a.datum, wunschzeit: a.wunschzeit,
        plz: a.plz, leistung: w.ids[0], extras: w.ids.slice(1), zahlungsart: zl.art, zahlung: zl, kunde: a.kunde, nachricht: a.nachricht || '', erstellt: new Date().toISOString() };
      d.eintraege.push(e); speichern(d);
      return ok({ ok: true, id: e.id, zahlung: zl });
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
      return ok(kopie(laden().eintraege.filter(function (e) { return (!von || e.datum >= von) && (!bis || e.datum <= bis); }))
        .map(function (e) { e.navigation = E.navigation(e); return e; }));
    },

    naechsterTermin: function () {
      nurAdmin();
      var n = E.naechsterTermin(laden().eintraege, new Date());
      if (!n) return ok(null);
      n = kopie(n); n.navigation = E.navigation(n); n.titel = E.eintragTitel(n); n.dauerMin = E.eintragDauer(n);
      return ok(n);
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
      function dt(datum, zeit) { return datum.replace(/-/g, '') + 'T' + zeit.replace(':', '') + '00'; }
      function esc(s) { return String(s || '').replace(/[\\,;]/g, function (c) { return '\\' + c; }).replace(/\n/g, '\\n'); }
      var z = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//AnimaEqui//Termine//DE', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:AnimaEqui Termine', 'X-WR-TIMEZONE:Europe/Berlin'];
      var stamp = new Date().toISOString().replace(/[-:]/g, '').slice(0, 15) + 'Z';
      laden().eintraege.forEach(function (e) {
        if (e.status === 'abgelehnt' || !e.start) return;
        var titel = e.typ === 'blocker' ? (e.notiz || 'Blocker') :
          (e.status === 'offen' ? '[Anfrage] ' : '') + E.eintragTitel(e) + (e.kunde ? ' – ' + e.kunde.name : '');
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

    anamnesebogen: function () { return ok(null); },
    anamnesebogenHochladen: function () { return ok({ ok: false, fehler: 'nur_server' }); },
    anamnesebogenLoeschen: function () { return ok({ ok: false, fehler: 'nur_server' }); },
    anamnesebogenSenden: function () { return ok({ ok: false, fehler: 'nur_server' }); },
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
    auswahl: function (ids) { return rufe('GET', 'auswahl?' + q({ leistungen: (ids || []).join(',') })); },
    vorschlaege: function (plz, ids) { return rufe('GET', 'vorschlaege?' + q({ plz: plz, leistungen: [].concat(ids || []).join(',') })); },
    anfrageSenden: function (a) { return rufe('POST', 'anfragen', a); },
    sonderanfrageSenden: function (a) { return rufe('POST', 'sonderanfragen', a); },

    login: function (benutzer, passwort) { return rufe('POST', 'admin/login', { benutzer: benutzer, passwort: passwort }); },
    logout: function () { return rufe('POST', 'admin/logout', {}); },
    status: function () { return Server.bereit().then(function () { return rufe('GET', 'admin/status'); }); },
    eintraege: function (von, bis) { return rufe('GET', 'admin/eintraege?' + q({ von: von, bis: bis })).then(function (r) { return r.eintraege || []; }); },
    naechsterTermin: function () { return rufe('GET', 'admin/naechster').then(function (r) { return r.termin || null; }); },
    blockerAnlegen: function (b) { return rufe('POST', 'admin/blocker', b); },
    eintragAendern: function (id, aenderung) { return rufe('PATCH', 'admin/eintraege/' + encodeURIComponent(id), aenderung); },
    eintragLoeschen: function (id) { return rufe('DELETE', 'admin/eintraege/' + encodeURIComponent(id)); },
    aboUrl: function () { return rufe('GET', 'admin/abo').then(function (r) { return r.url || null; }); },
    anamnesebogen: function () { return rufe('GET', 'admin/anamnesebogen').then(function (r) { return r.ok ? r.bogen : null; }); },
    anamnesebogenHochladen: function (datei) {
      return fetch(BASIS + '/admin/anamnesebogen?' + q({ name: datei.name }), { method: 'POST', credentials: 'same-origin',
        headers: { 'X-AnimaEqui': '1', 'Content-Type': 'application/pdf' }, body: datei }).then(function (r) {
        return r.json().catch(function () { return { ok: false, fehler: r.status === 413 ? 'zu_gross' : 'server' }; });
      }, function () { return { ok: false, fehler: 'netz' }; });
    },
    anamnesebogenLoeschen: function () { return rufe('DELETE', 'admin/anamnesebogen'); },
    anamnesebogenSenden: function (id) { return rufe('POST', 'admin/eintraege/' + encodeURIComponent(id) + '/anamnesebogen', {}); },
    anamnesebogenUrl: BASIS + '/admin/anamnesebogen/datei',
    icsExport: function () { return Promise.resolve(null); },
    demoZuruecksetzen: function () { return Promise.resolve({ ok: false }); }
  };

  window.TerminAPI = C.apiModus === 'server' ? Server : Lokal;
  window.TerminAPI.modus = C.apiModus === 'server' ? 'server' : 'lokal';
})();
