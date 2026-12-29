// ============================================================
//  Schnittstelle Kundenbereich (Website, Admin und spätere App)
//
//  Kunde
//    POST   /api/kunde/login                 { email, passwort } → { schluessel, kunde }
//    POST   /api/kunde/logout
//    GET    /api/kunde/status                → { angemeldet, kunde }
//    GET    /api/kunde/link?token=…          Einladungs- oder Passwort-Link prüfen
//    POST   /api/kunde/passwort              { token, passwort } → meldet an
//    POST   /api/kunde/passwort-vergessen    { email }
//    POST   /api/kunde/registrieren          { name, email, pferd } → Bestätigungslink per E-Mail
//    GET    /api/kunde/dateien               freigegebene Dateien
//    GET    /api/kunde/dateien/:id[?anzeigen=1]   Datei abrufen
//    GET    /api/kunde/berichte              freigegebene Berichte und To-do-Listen
//    GET    /api/kunde/berichte/:id          Aufbau, Werte und bisherige Antwort
//    GET    /api/kunde/berichte/:id/pdf[?anzeigen=1]
//    POST   /api/kunde/berichte/:id/antwort  { werte } → informiert Franziska und Timo
//    GET    /api/kunde/fotos                 einzeln freigegebene Fotos
//    GET    /api/kunde/fotos/:id[?klein=1|?laden=1]
//    POST   /api/kunde/fotos                 multipart: foto, bericht (Foto zu einer Nachfrage)
//  Push (kunde oder admin)
//    GET    /api/kunde/push                  → { schluessel } (öffentlicher VAPID-Schlüssel)
//    POST   /api/kunde/push                  { endpunkt, p256dh, auth }
//    POST   /api/kunde/push/status           { endpunkt } → { an }
//    POST   /api/kunde/push/abmelden         { endpunkt }
//    POST   /api/kunde/push/test             { endpunkt } → { ok, grund } Testnachricht an dieses Gerät
//  Admin (mit Login)
//    GET    /api/admin/formulare             Vorlagen aus dem Baukasten
//    POST   /api/admin/formulare             { titel, beschreibung, aufbau }
//    PATCH  /api/admin/formulare/:id  ·  DELETE /api/admin/formulare/:id
//    GET    /api/admin/antworten             neue, noch nicht gelesene Antworten
//    GET    /api/admin/kunden/:id/berichte  ·  POST { formular, pferd, datum }
//    GET    /api/admin/kunden/:id/aufgaben   Vorschläge für To-do-Listen
//    GET    /api/admin/berichte/:id          (markiert eine neue Antwort als gelesen)
//    PATCH  /api/admin/berichte/:id          { pferd, datum, nummer, werte }  ·  DELETE
//    POST   /api/admin/berichte/:id/freigeben  ·  /zurueckziehen
//    GET    /api/admin/berichte/:id/pdf[?intern=1]
//    GET    /api/admin/kunden/:id/fotos  ·  POST multipart: foto, titel
//    POST   /api/admin/kunden/:id/fotos/freigeben  { ids }
//    GET    /api/admin/fotos/:id[?klein=1]  ·  PATCH { titel, freigegeben: false }  ·  DELETE
//    GET    /api/admin/kunden
//    POST   /api/admin/kunden                { name, email, pferd, notiz, einladen }
//    PATCH  /api/admin/kunden/:id
//    DELETE /api/admin/kunden/:id            Kunde mit allen Dateien löschen
//    POST   /api/admin/kunden/:id/einladen   Einladung erneut senden → { einladungslink }
//    GET    /api/admin/kunden/:id/dateien
//    POST   /api/admin/kunden/:id/dateien    multipart: datei, titel, benachrichtigen
//    GET    /api/admin/dateien/:id[?anzeigen=1]
//    DELETE /api/admin/dateien/:id
//
//  Die Website meldet sich per Cookie an. Die App schickt den "schluessel" aus
//  dem Login als Kopfzeile "Authorization: Bearer …" mit (siehe KundenAPI.schluessel).
// ============================================================
(function () {
  var BASIS = ((window.BUCHUNG_CONFIG && window.BUCHUNG_CONFIG.apiBasis) || '/api').replace(/\/$/, '');
  var schluessel = null; // nur in der App gesetzt; die Website nutzt das httpOnly-Cookie

  function rufe(methode, pfad, daten) {
    var opt = { method: methode, credentials: 'same-origin', headers: { 'X-AnimaEqui': '1' } };
    if (schluessel) opt.headers.Authorization = 'Bearer ' + schluessel;
    if (daten instanceof FormData) opt.body = daten;
    else if (daten) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(daten); }
    return fetch(BASIS + '/' + pfad, opt).then(function (r) {
      return r.json().catch(function () { return { ok: false, fehler: r.status === 413 ? 'zu_gross' : 'server' }; })
        .then(function (j) { j.httpStatus = r.status; return j; });
    }, function () { return { ok: false, fehler: 'netz' }; });
  }
  function id(x) { return encodeURIComponent(x); }

  window.KundenAPI = {
    basis: BASIS,
    schluessel: function (s) { schluessel = s || null; },

    // Kunde
    login: function (email, passwort) { return rufe('POST', 'kunde/login', { email: email, passwort: passwort }); },
    logout: function () { return rufe('POST', 'kunde/logout', {}); },
    status: function () { return rufe('GET', 'kunde/status'); },
    linkPruefen: function (token) { return rufe('GET', 'kunde/link?token=' + id(token)); },
    passwortSetzen: function (token, passwort) { return rufe('POST', 'kunde/passwort', { token: token, passwort: passwort }); },
    passwortVergessen: function (email) { return rufe('POST', 'kunde/passwort-vergessen', { email: email }); },
    registrieren: function (d) { return rufe('POST', 'kunde/registrieren', d); },
    dateien: function () { return rufe('GET', 'kunde/dateien'); },
    dateiUrl: function (dateiId, anzeigen) { return BASIS + '/kunde/dateien/' + id(dateiId) + (anzeigen ? '?anzeigen=1' : ''); },

    berichte: function () { return rufe('GET', 'kunde/berichte'); },
    bericht: function (i) { return rufe('GET', 'kunde/berichte/' + id(i)); },
    antworten: function (i, werte) { return rufe('POST', 'kunde/berichte/' + id(i) + '/antwort', { werte: werte }); },
    berichtPdf: function (i) { return BASIS + '/kunde/berichte/' + id(i) + '/pdf'; },
    fotos: function () { return rufe('GET', 'kunde/fotos'); },
    fotoUrl: function (i, klein) { return BASIS + '/kunde/fotos/' + id(i) + (klein ? '?klein=1' : ''); },
    fotoHochladen: function (berichtId, datei) { var f = new FormData(); f.append('foto', datei); f.append('bericht', berichtId); return rufe('POST', 'kunde/fotos', f); },

    // Push ("wer" ist kunde oder admin)
    pushSchluessel: function (wer) { return rufe('GET', wer + '/push'); },
    pushAnmelden: function (wer, abo) { return rufe('POST', wer + '/push', abo); },
    pushStatus: function (wer, endpunkt) { return rufe('POST', wer + '/push/status', { endpunkt: endpunkt }); },
    pushTest: function (wer, endpunkt) { return rufe('POST', wer + '/push/test', { endpunkt: endpunkt }); },
    pushAbmelden: function (wer, endpunkt) { return rufe('POST', wer + '/push/abmelden', { endpunkt: endpunkt }); },

    // Admin: Formulare, Berichte, Fotos
    formulare: function () { return rufe('GET', 'admin/formulare'); },
    formularSpeichern: function (i, f) { return i ? rufe('PATCH', 'admin/formulare/' + id(i), f) : rufe('POST', 'admin/formulare', f); },
    formularLoeschen: function (i) { return rufe('DELETE', 'admin/formulare/' + id(i)); },
    neueAntworten: function () { return rufe('GET', 'admin/antworten'); },
    adminBerichte: function (kundeId) { return rufe('GET', 'admin/kunden/' + id(kundeId) + '/berichte'); },
    berichtAnlegen: function (kundeId, d) { return rufe('POST', 'admin/kunden/' + id(kundeId) + '/berichte', d); },
    aufgabenVorschlaege: function (kundeId) { return rufe('GET', 'admin/kunden/' + id(kundeId) + '/aufgaben'); },
    adminBericht: function (i) { return rufe('GET', 'admin/berichte/' + id(i)); },
    berichtAendern: function (i, d) { return rufe('PATCH', 'admin/berichte/' + id(i), d); },
    berichtFreigeben: function (i) { return rufe('POST', 'admin/berichte/' + id(i) + '/freigeben', {}); },
    berichtZurueckziehen: function (i) { return rufe('POST', 'admin/berichte/' + id(i) + '/zurueckziehen', {}); },
    berichtLoeschen: function (i) { return rufe('DELETE', 'admin/berichte/' + id(i)); },
    adminPdf: function (i, intern) { return BASIS + '/admin/berichte/' + id(i) + '/pdf' + (intern ? '?intern=1' : ''); },
    adminFotos: function (kundeId) { return rufe('GET', 'admin/kunden/' + id(kundeId) + '/fotos'); },
    adminFotoUrl: function (i, klein) { return BASIS + '/admin/fotos/' + id(i) + (klein ? '?klein=1' : ''); },
    adminFotoHochladen: function (kundeId, datei) { var f = new FormData(); f.append('foto', datei); return rufe('POST', 'admin/kunden/' + id(kundeId) + '/fotos', f); },
    fotosFreigeben: function (kundeId, ids) { return rufe('POST', 'admin/kunden/' + id(kundeId) + '/fotos/freigeben', { ids: ids }); },
    fotoAendern: function (i, d) { return rufe('PATCH', 'admin/fotos/' + id(i), d); },
    fotoLoeschen: function (i) { return rufe('DELETE', 'admin/fotos/' + id(i)); },

    // Admin: Kunden und Unterlagen
    kunden: function () { return rufe('GET', 'admin/kunden'); },
    kundeAnlegen: function (k) { return rufe('POST', 'admin/kunden', k); },
    kundeAendern: function (kundeId, k) { return rufe('PATCH', 'admin/kunden/' + id(kundeId), k); },
    kundeLoeschen: function (kundeId) { return rufe('DELETE', 'admin/kunden/' + id(kundeId)); },
    einladen: function (kundeId) { return rufe('POST', 'admin/kunden/' + id(kundeId) + '/einladen', {}); },
    kundenDateien: function (kundeId) { return rufe('GET', 'admin/kunden/' + id(kundeId) + '/dateien'); },
    dateiHochladen: function (kundeId, datei, titel, benachrichtigen) {
      var f = new FormData();
      f.append('datei', datei); f.append('titel', titel || ''); if (benachrichtigen) f.append('benachrichtigen', '1');
      return rufe('POST', 'admin/kunden/' + id(kundeId) + '/dateien', f);
    },
    adminDateiUrl: function (dateiId, anzeigen) { return BASIS + '/admin/dateien/' + id(dateiId) + (anzeigen ? '?anzeigen=1' : ''); },
    dateiLoeschen: function (dateiId) { return rufe('DELETE', 'admin/dateien/' + id(dateiId)); }
  };
})();
