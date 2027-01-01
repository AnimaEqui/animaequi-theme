// ============================================================
//  Terminvorschläge: Entfernung + Arbeitszeiten + Kalender
//  Reine Rechenlogik ohne Oberfläche – läuft später 1:1 auf dem Server.
// ============================================================
(function () {
  var C = window.BUCHUNG_CONFIG;

  // ---------- PLZ-Daten ----------
  var PLZ = {};
  window.PLZ_DATA.split(';').forEach(function (s) {
    var c = s.slice(5).split(',');
    PLZ[s.slice(0, 5)] = [parseFloat(c[0]), parseFloat(c[1])];
  });
  function koordinaten(plz) { return PLZ[plz] || null; }

  function distKm(a, b) {
    var R = 6371, r = Math.PI / 180, dLat = (b[0] - a[0]) * r, dLng = (b[1] - a[1]) * r;
    var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    return 2 * R * Math.asin(Math.sqrt(h));
  }
  function strasseKm(a, b) { return distKm(a, b) * C.umwegFaktor; }
  function fahrMin(a, b) { return Math.ceil(strasseKm(a, b) / C.kmh * 60 / 5) * 5; }
  // Wegezeit zwischen zwei Stationen: Fahrzeit + Puffer, immer auf die nächste halbe Stunde aufgerundet
  function wegeMin(a, b) { var r = C.wegeRundungMin || 30; return Math.ceil((fahrMin(a, b) + C.pufferMin) / r) * r; }

  // ---------- Zeit- und Datumshilfen ----------
  function hm(str) { var p = str.split(':'); return +p[0] * 60 + +p[1]; }
  function fmt(min) { var h = Math.floor(min / 60), m = min % 60; return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m; }
  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function vonIso(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

  function ostern(j) {
    var a = j % 19, b = Math.floor(j / 100), c = j % 100, d = Math.floor(b / 4), e = b % 4,
      f = Math.floor((b + 8) / 25), g = Math.floor((b - f + 1) / 3), h = (19 * a + b - d - g + 15) % 30,
      i = Math.floor(c / 4), k = c % 4, l = (32 + 2 * e + 2 * i - h - k) % 7, m = Math.floor((a + 11 * h + 22 * l) / 451),
      x = h + l - 7 * m + 114;
    return new Date(j, Math.floor(x / 31) - 1, (x % 31) + 1);
  }
  function istFeiertag(d) {
    var md = (d.getMonth() + 1) + '-' + d.getDate();
    if (['1-1', '5-1', '10-3', '12-25', '12-26'].indexOf(md) >= 0) return true;
    if ((C.freieTage || []).indexOf(md) >= 0) return true;
    var o = ostern(d.getFullYear());
    return [-2, 1, 39, 50].some(function (off) { var x = new Date(o); x.setDate(x.getDate() + off); return iso(x) === iso(d); });
  }
  // Reguläre Arbeitszeit eines Tages oder null
  function arbeitszeit(d) {
    var az = C.arbeitszeiten[d.getDay()];
    if (!az || istFeiertag(d)) return null;
    return { beginn: hm(az[0]), ende: hm(az[1]) };
  }

  // Welche Einträge belegen Zeit? Gebuchte, bestätigte und offene Anfragen sowie Blocker.
  function belegt(e) {
    if (e.status === 'abgelehnt' || e.status === 'storniert') return false;
    if (e.typ === 'sonderanfrage' && e.status !== 'bestaetigt') return false;
    return true;
  }

  // ---------- Fahrtkosten ----------
  // Gefahrene Strecke ab Startort (geschätzt: Luftlinie × Umwegfaktor, einfache Strecke); die ersten freiKm sind kostenfrei
  function fahrtkosten(plz) {
    var ziel = koordinaten(plz), home = koordinaten(C.heimatPlz), f = C.fahrtkosten || { freiKm: 0, euroProKm: 0 };
    if (!ziel) return null;
    var km = Math.round(strasseKm(home, ziel));
    var euro = Math.max(0, km - f.freiKm) * f.euroProKm;
    return { km: km, euro: Math.round(euro * 100) / 100 };
  }

  // ---------- Kombination von Leistungsmodulen ----------
  // Gleiche Logik wie auswahl_berechnen() in api/lib/engine.php: Preis und Dauer sind die Summe der Module.
  function leistungFinden(id) { return C.leistungen.filter(function (l) { return l.id === id; })[0] || null; }
  function auswahl(ids) {
    if (typeof ids === 'string') ids = ids.split(',');
    ids = (ids || []).filter(function (x, i, a) { return x && a.indexOf(x) === i; });
    if (!ids.length) return { fehler: 'leer' };
    for (var i = 0; i < ids.length; i++) if (!leistungFinden(ids[i])) return { fehler: 'unbekannt', id: ids[i] };
    var liste = C.leistungen.filter(function (l) { return ids.indexOf(l.id) >= 0; });
    for (i = 0; i < liste.length; i++) {
      var nm = liste[i].nurMit || [];
      if (nm.length && !nm.some(function (x) { return ids.indexOf(x) >= 0; })) return { fehler: 'nur_mit', id: liste[i].id, nurMit: nm };
    }
    return {
      leistungen: liste, ids: liste.map(function (l) { return l.id; }),
      dauer: liste.reduce(function (s, l) { return s + (l.dauer || 0); }, 0),
      preis: liste.reduce(function (s, l) { return s + (l.preis || 0); }, 0)
    };
  }
  // Module eines gespeicherten Eintrags: Hauptleistung + weitere Module (Feld "extras")
  function eintragModule(e) {
    var out = [];
    [e.leistung].concat(e.extras || []).forEach(function (id) { var l = (C.leistungenAlle || C.leistungen).filter(function (x) { return x.id === id; })[0]; if (l && out.indexOf(l) < 0) out.push(l); });
    return out;
  }
  function eintragDauer(e) { return eintragModule(e).reduce(function (s, l) { return s + (l.dauer || 0); }, 0) || 60; }
  function eintragTitel(e) { return eintragModule(e).map(function (l) { return l.name; }).join(' + ') || 'Termin'; }

  // ---------- Vorschläge berechnen ----------
  // eintraege: [{ datum:'YYYY-MM-DD', start:'HH:MM', ende:'HH:MM', ganzerTag, plz, typ, status }]
  // ---------- Navigation zum Kunden ----------
  // Gleiche Logik wie navigation_fuer() und naechster_termin() in api/lib/engine.php
  function navigation(e) {
    var adr = e && e.kunde && e.kunde.adresse ? String(e.kunde.adresse).trim() : '';
    if (!adr) return null;
    var q = encodeURIComponent(adr);
    return { adresse: adr, apple: 'https://maps.apple.com/?daddr=' + q + '&dirflg=d', geo: 'geo:0,0?q=' + q,
      google: 'https://www.google.com/maps/dir/?api=1&destination=' + q + '&travelmode=driving' };
  }
  function naechsterTermin(eintraege, jetzt) {
    var tag = iso(jetzt), zeit = fmt(jetzt.getHours() * 60 + jetzt.getMinutes());
    return eintraege.filter(function (e) {
      return e.typ !== 'blocker' && e.status === 'bestaetigt' && e.start && e.kunde && (e.datum > tag || (e.datum === tag && (e.ende || e.start) > zeit));
    }).sort(function (a, b) { return a.datum < b.datum ? -1 : a.datum > b.datum ? 1 : a.start < b.start ? -1 : 1; })[0] || null;
  }

  // ids: gewählte Module (Liste oder einzelne ID). Die Termindauer ist die Summe aller Module.
  function vorschlaege(kundenPlz, ids, eintraege, heute) {
    var wahl = auswahl(ids && ids.length ? ids : [C.leistungen[0].id]);
    if (wahl.fehler) return { fehler: 'leistungen', grund: wahl.fehler };
    var ziel = koordinaten(kundenPlz), home = koordinaten(C.heimatPlz);
    if (!ziel) return { fehler: 'plz' };
    var entfernung = distKm(home, ziel);
    if (entfernung > C.einsatzradiusKm) return { fehler: 'radius', km: Math.round(entfernung) };

    var dauer = wahl.dauer, kandidaten = [];

    for (var i = C.vorlaufTage; i < C.vorlaufTage + C.suchzeitraumTage; i++) {
      var d = new Date(heute); d.setDate(d.getDate() + i);
      var az = arbeitszeit(d);
      if (!az) continue;
      var key = iso(d);
      var tag = eintraege.filter(function (e) { return e.datum === key && belegt(e); });
      if (tag.some(function (e) { return e.ganzerTag; })) continue;

      // Stationen: Start zu Hause, belegte Zeiten (Blocker ohne Ort), Ende zu Hause
      var stops = [{ ende: az.beginn, pos: home, home: true }];
      tag.map(function (e) {
        return { start: hm(e.start), ende: hm(e.ende), pos: e.plz ? koordinaten(e.plz) : null };
      }).sort(function (a, b) { return a.start - b.start; }).forEach(function (s) { stops.push(s); });
      stops.push({ start: az.ende + 60, pos: home, home: true }); // Rückfahrt darf nach Feierabend enden

      // Position vor/nach einem Blocker = letzter/nächster bekannter Ort
      for (var s = 1; s < stops.length - 1; s++) if (!stops[s].pos) stops[s].posVor = stops[s - 1].pos || stops[s - 1].posVor;
      for (s = stops.length - 2; s > 0; s--) if (!stops[s].pos) stops[s].posNach = stops[s + 1].pos || stops[s + 1].posNach;

      var bester = null;
      for (s = 0; s < stops.length - 1; s++) {
        var vor = stops[s], nach = stops[s + 1];
        var vorPos = vor.pos || vor.posVor || home, nachPos = nach.pos || nach.posNach || home;
        // Vor jedem Termin: Fahrzeit + Puffer, auf halbe Stunde aufgerundet. Die Heimfahrt am Ende braucht keinen Puffer.
        var frueh = (vor.home ? az.beginn : vor.ende) + wegeMin(vorPos, ziel);
        frueh = Math.ceil(frueh / 15) * 15;
        var spaet = nach.start - (nach.home ? fahrMin(ziel, nachPos) : wegeMin(ziel, nachPos)) - dauer;
        spaet = Math.min(Math.floor(spaet / 15) * 15, az.ende - dauer);
        if (frueh > spaet) continue;
        var umweg = strasseKm(vorPos, ziel) + strasseKm(ziel, nachPos) - strasseKm(vorPos, nachPos);
        if (!bester || umweg < bester.umweg) {
          var naechster = null;
          [vor, nach].forEach(function (st) {
            if (!st.home && st.pos) { var km = distKm(st.pos, ziel); if (naechster == null || km < naechster) naechster = km; }
          });
          bester = { datum: key, start: fmt(frueh), ende: fmt(frueh + dauer), umweg: umweg, naechsterKm: naechster };
        }
      }
      if (bester) kandidaten.push(bester);
    }
    kandidaten.sort(function (a, b) { return (a.umweg - b.umweg) || (a.datum < b.datum ? -1 : 1); });
    return { auswahl: wahl, entfernung: Math.round(entfernung), fahrtkosten: fahrtkosten(kundenPlz), liste: kandidaten.slice(0, C.anzahlVorschlaege) };
  }

  // ---------- Demo-Daten ----------
  function rng(seed) { return function () { seed = (seed * 1664525 + 1013904223) % 4294967296; return seed / 4294967296; }; }
  var VORNAMEN = ['Anna', 'Lena', 'Sophie', 'Marie', 'Julia', 'Katrin', 'Sandra', 'Paula', 'Jonas', 'Laura'];
  var PFERDE = ['Luna', 'Fiete', 'Smilla', 'Balou', 'Merlin', 'Cara', 'Sammy', 'Jule', 'Ronja', 'Picasso'];

  function demoEintraege(heute) {
    var r = rng(7), home = koordinaten(C.heimatPlz), out = [], n = 0;
    var naheplz = Object.keys(PLZ).filter(function (p) { var d = distKm(home, PLZ[p]); return d > 8 && d < C.einsatzradiusKm * 0.85; });
    for (var i = 0; i < C.suchzeitraumTage + C.vorlaufTage; i++) {
      var d = new Date(heute); d.setDate(d.getDate() + i);
      var az = arbeitszeit(d);
      if (!az) continue;
      if (r() < 0.12) { out.push({ id: 'demo' + (n++), typ: 'blocker', datum: iso(d), ganzerTag: true, start: fmt(az.beginn), ende: fmt(az.ende), notiz: 'Privat', status: 'bestaetigt' }); continue; }
      var anzahl = Math.floor(r() * (az.ende - az.beginn > 360 ? 4 : 3));
      if (!anzahl) continue;
      var zentrum = PLZ[naheplz[Math.floor(r() * naheplz.length)]];
      var nachbarn = naheplz.filter(function (p) { return distKm(zentrum, PLZ[p]) < 15; });
      var t = az.beginn + 30 + Math.floor(r() * 3) * 30;
      for (var k = 0; k < anzahl; k++) {
        var buchbar = C.leistungen.filter(function (x) { return x.dauer > 0; });
        var l = buchbar[Math.floor(r() * buchbar.length)];
        if (t + l.dauer > az.ende) break;
        out.push({
          id: 'demo' + (n++), typ: 'buchung', status: r() < 0.25 ? 'offen' : 'bestaetigt',
          datum: iso(d), start: fmt(t), ende: fmt(t + l.dauer), plz: nachbarn[Math.floor(r() * nachbarn.length)], leistung: l.id,
          kunde: { name: VORNAMEN[Math.floor(r() * 10)] + ' (Beispiel)', pferd: PFERDE[Math.floor(r() * 10)], adresse: 'Beispielweg 1, ' + nachbarn[0] + ' Beispielort' }
        });
        t += l.dauer + 60 + Math.floor(r() * 3) * 30;
      }
    }
    return out;
  }

  window.TerminEngine = {
    navigation: navigation, naechsterTermin: naechsterTermin,
    auswahl: auswahl, eintragModule: eintragModule, eintragDauer: eintragDauer, eintragTitel: eintragTitel,
    koordinaten: koordinaten, distKm: distKm, vorschlaege: vorschlaege, fahrtkosten: fahrtkosten, demoEintraege: demoEintraege,
    arbeitszeit: arbeitszeit, istFeiertag: istFeiertag, hm: hm, fmt: fmt, iso: iso, vonIso: vonIso, config: C
  };
})();
