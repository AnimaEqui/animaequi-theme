// ============================================================
//  Schnittstelle Website-Inhalte (Website-Editor und spätere App)
//
//  Öffentlich
//    GET    /api/website[?seite=index]       veröffentlichte Texte, Fragen, Fotos, Preise, Zeiten, Kontakt
//  Admin (mit Login)
//    GET    /api/admin/website               Entwurf: stand, angaben, seo, hinweis, aenderungen, warnungen …
//    GET    /api/admin/website/seite?seite=index[&ansicht=vorschau]   → { html }
//    PATCH  /api/admin/website               { stand, … } ändert den Entwurf, Antwort wie GET. Mögliche Felder:
//             texte { schlüssel: html | null (= Ausgangstext) }, faq { seite: [{ frage, antwort }] | null },
//             bilder { platz: { alt } | null }, versteckt { abschnitt: true|false }, schieben { seite, key, hoch },
//             abschnittNeu { seite, nach, art }, abschnittFarbe { id, farbe }, abschnittWeg: id,
//             angaben { leistungen, fahrtkosten, arbeitszeiten, kontakt, orte, … }, seo { seite: { titel, beschreibung } },
//             hinweis { aktiv, text, bis }, behalten [schlüssel]
//    POST   /api/admin/website/bilder        multipart: bild, platz, alt, stand
//    POST   /api/admin/website/rueckgaengig  { stand }
//    POST   /api/admin/website/verwerfen     { stand }
//    POST   /api/admin/website/veroeffentlichen { stand } → { zeit, aenderungen }
//    GET    /api/admin/website/versionen     frühere Fassungen mit Change-Log
//    POST   /api/admin/website/wiederherstellen { stand, id } holt eine Fassung in den Entwurf
//
//  "stand" ist die Nummer des Entwurfs, auf dem die Änderung aufbaut. Passt sie nicht mehr
//  (anderes Gerät hat gespeichert), kommt 409 mit fehler "konflikt" und nichts wird geändert.
// ============================================================
(function () {
  function rufe(methode, pfad, daten) {
    var opt = { method: methode, credentials: 'same-origin', headers: { 'X-AnimaEqui': '1' } };
    if (daten instanceof FormData) opt.body = daten;
    else if (daten) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(daten); }
    return fetch('/api/' + pfad, opt).then(function (r) {
      return r.json().catch(function () { return { ok: false, fehler: 'server' }; });
    }, function () { return { ok: false, fehler: 'netz' }; });
  }
  var W = 'admin/website';
  window.WebsiteAPI = {
    status: function () { return rufe('GET', 'admin/status'); },
    login: function (benutzer, passwort) { return rufe('POST', 'admin/login', { benutzer: benutzer, passwort: passwort }); },
    laden: function () { return rufe('GET', W); },
    seite: function (seite, vorschau) { return rufe('GET', W + '/seite?seite=' + encodeURIComponent(seite) + (vorschau ? '&ansicht=vorschau' : '')); },
    aendern: function (stand, daten) { return rufe('PATCH', W, Object.assign({}, daten, { stand: stand })); },
    bild: function (stand, platz, datei, alt) {
      var f = new FormData(); f.append('platz', platz); f.append('alt', alt); f.append('stand', stand); f.append('bild', datei, 'foto.jpg');
      return rufe('POST', W + '/bilder', f);
    },
    rueckgaengig: function (stand) { return rufe('POST', W + '/rueckgaengig', { stand: stand }); },
    verwerfen: function (stand) { return rufe('POST', W + '/verwerfen', { stand: stand }); },
    veroeffentlichen: function (stand) { return rufe('POST', W + '/veroeffentlichen', { stand: stand }); },
    versionen: function () { return rufe('GET', W + '/versionen'); },
    wiederherstellen: function (stand, id) { return rufe('POST', W + '/wiederherstellen', { stand: stand, id: id }); }
  };
})();
