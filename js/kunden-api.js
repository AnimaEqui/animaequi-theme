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
//    GET    /api/kunde/dateien               freigegebene Dateien
//    GET    /api/kunde/dateien/:id[?anzeigen=1]   Datei abrufen
//  Admin (mit Login)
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
    dateien: function () { return rufe('GET', 'kunde/dateien'); },
    dateiUrl: function (dateiId, anzeigen) { return BASIS + '/kunde/dateien/' + id(dateiId) + (anzeigen ? '?anzeigen=1' : ''); },

    // Admin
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
