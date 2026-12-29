// Admin: Berichte und To-do-Listen ausfüllen, Fotos aufnehmen und freigeben, Formulare umbauen
(function () {
  var API = window.KundenAPI, F = window.Felder, el = F.el, btn = F.btn;
  var $ = function (id) { return document.getElementById(id); };
  if (!window.TerminAPI || window.TerminAPI.modus !== 'server') { $('formulare-panel').hidden = $('push-panel').hidden = true; return; }
  var formulare = [], offen = null; // offen: { schliessen: fn → Promise<bool> }

  function fehlerText(f) {
    return f === 'leer' ? 'Der Bericht ist noch leer. Bitte zuerst etwas eintragen.' : f === 'netz' ? 'Keine Verbindung zum Server.' : f === 'nicht_angemeldet' ? 'Bitte neu anmelden.'
      : f === 'eingabe' ? 'Bitte einen Titel und mindestens ein Feld angeben.' : f === 'zu_gross' ? 'Das Bild ist zu groß.' : 'Das hat leider nicht geklappt.';
  }
  function zugestellt(z, name) { return z === 'push' ? name + ' hat eine Benachrichtigung bekommen.' : z === 'email' ? name + ' bekommt die PDF per E-Mail.' : name + ' wurde per E-Mail informiert.'; }
  function sicher(b, frage) { if (b.dataset.sicher === '1') return true; b.dataset.sicher = '1'; b.textContent = frage; return false; }

  // ---------- Ansicht wechseln ----------
  var gemerkt = 0;
  function editor() { gemerkt = window.scrollY; $('admin-view').hidden = true; $('editor-view').hidden = false; $('editor').innerHTML = ''; window.scrollTo({ top: 0, behavior: 'instant' }); return $('editor'); }
  function schliessen() {
    offen = null; $('editor-view').hidden = true; $('admin-view').hidden = false; neueAntworten();
    setTimeout(function () { window.scrollTo({ top: gemerkt, behavior: 'instant' }); }, 0);
  }

  // ---------- Neue Antworten ----------
  function neueAntworten() {
    API.neueAntworten().then(function (r) {
      var ul = $('antworten-liste'); ul.innerHTML = '';
      $('antworten-panel').hidden = !r.ok || !r.antworten.length;
      if (!r.ok) return;
      $('antworten-count').textContent = '(' + r.antworten.length + ')';
      r.antworten.forEach(function (b) {
        var li = el('li', 'datei'), i = el('div', 'datei-info');
        i.appendChild(el('span', 'datei-titel', b.kunde + (b.pferd ? ' mit ' + b.pferd : '')));
        i.appendChild(el('span', 'datei-meta', b.titel + ' vom ' + F.datum(b.datum) + ' · geantwortet am ' + F.datum(b.antwortAm)));
        li.appendChild(i); li.appendChild(btn('Antwort lesen', 'btn-dark', function () { oeffnen(b.id); }, 'Antwort von ' + b.kunde + ' lesen'));
        ul.appendChild(li);
      });
    });
  }

  // ---------- Block im Kundendetail ----------
  function fuerKunde(k) {
    var box = el('div', 'kunde-berichte');
    box.appendChild(el('h3', 'detail-titel', 'Berichte und To-do-Listen'));
    var neu = el('div', 'neu-bericht'); box.appendChild(neu);
    if (!formulare.length) neu.appendChild(el('p', 'hint', 'Noch kein Formular vorhanden. Lege unten unter „Formulare“ eines an.'));
    formulare.forEach(function (f) {
      var b = btn('+ ' + f.titel, null, function () {
        b.disabled = true;
        API.berichtAnlegen(k.id, { formular: f.id, datum: F.heute() }).then(function (r) { b.disabled = false; if (r.ok) zeigen(r.bericht, k); });
      });
      neu.appendChild(b);
    });
    var ul = el('ul', 'datei-liste'); box.appendChild(ul);
    API.adminBerichte(k.id).then(function (r) {
      if (!r.ok) { ul.appendChild(el('li', 'hint', fehlerText(r.fehler))); return; }
      if (!r.berichte.length) ul.appendChild(el('li', 'hint', 'Noch keine Berichte für ' + k.name + '.'));
      r.berichte.forEach(function (b) {
        var li = el('li', 'datei'), i = el('div', 'datei-info');
        i.appendChild(el('span', 'datei-titel', b.titel));
        i.appendChild(el('span', 'datei-meta', [b.pferd, F.datum(b.datum), 'Einheit ' + b.nummer, b.freigegeben && (b.geoeffnet ? 'gelesen am ' + F.datum(b.geoeffnet) : 'noch nicht gelesen')].filter(Boolean).join(' · ')));
        li.appendChild(i);
        var akt = el('div', 'datei-aktionen');
        akt.appendChild(el('span', 'badge ' + (b.antwortNeu ? 'badge-wait' : b.freigegeben ? 'badge-ok' : ''), b.antwortNeu ? 'Neue Antwort' : b.antwortAm ? 'Beantwortet' : b.freigegeben ? 'Freigegeben' : 'Entwurf'));
        akt.appendChild(btn('Öffnen', 'btn-dark', function () { oeffnen(b.id); }, b.titel + ' vom ' + F.datum(b.datum) + ' öffnen'));
        li.appendChild(akt); ul.appendChild(li);
      });
    });

    // Fotos
    box.appendChild(el('h3', 'detail-titel', 'Fotos'));
    var grid = el('div', 'foto-grid'), note = el('p', 'hint'); note.setAttribute('role', 'status');
    var frei = btn('Fotos freigeben', 'btn-dark', function () {
      var ids = Object.keys(wahl).filter(function (i) { return wahl[i]; });
      frei.disabled = true;
      API.fotosFreigeben(k.id, ids).then(function (r) { note.textContent = r.ok ? 'Freigegeben. ' + zugestellt(r.zugestellt, k.name) : fehlerText(r.fehler); fotosLaden(); });
    });
    var wahl = {};
    function knopf() { var n = Object.keys(wahl).filter(function (i) { return wahl[i]; }).length; frei.hidden = !n; frei.disabled = false; frei.textContent = n === 1 ? '1 Foto freigeben' : n + ' Fotos freigeben'; }
    function fotosLaden() {
      API.adminFotos(k.id).then(function (r) {
        grid.innerHTML = ''; wahl = {}; knopf(); if (!r.ok) return;
        r.fotos.forEach(function (f) {
          var d = el('div', 'foto'); d.appendChild(F.fotoBild(f.id, { fotoUrl: API.adminFotoUrl }, f.titel));
          var t = el('input', 'foto-titel'); t.type = 'text'; t.value = f.titel; t.placeholder = 'Bildtext'; t.setAttribute('aria-label', 'Bildtext'); t.maxLength = 150;
          t.addEventListener('change', function () { API.fotoAendern(f.id, { titel: t.value.trim() }); });
          d.appendChild(t);
          if (f.von === 'kunde') d.appendChild(el('span', 'datei-meta', 'Vom Kunden'));
          else if (f.freigegeben) d.appendChild(btn('Freigabe zurücknehmen', 'btn-link', function () { API.fotoAendern(f.id, { freigegeben: false }).then(fotosLaden); }));
          else {
            var l = el('label', 'check'), c = el('input'); c.type = 'checkbox'; c.addEventListener('change', function () { wahl[f.id] = c.checked; knopf(); });
            l.appendChild(c); l.appendChild(document.createTextNode(' Freigeben')); d.appendChild(l);
          }
          var del = btn('Löschen', 'btn-link', function () { if (sicher(del, 'Wirklich löschen?')) API.fotoLoeschen(f.id).then(fotosLaden); }, 'Foto löschen'); d.appendChild(del);
          grid.appendChild(d);
        });
      });
    }
    box.appendChild(F.fotoKnoepfe(function (d) { return API.adminFotoHochladen(k.id, d); }, fotosLaden));
    box.appendChild(grid); box.appendChild(frei); box.appendChild(note); fotosLaden();
    return box;
  }

  // ---------- Bericht ausfüllen ----------
  function oeffnen(id) { API.adminBericht(id).then(function (r) { if (r.ok) zeigen(r.bericht, r.kunde); else if (window.AdminKunden) window.AdminKunden.oeffnen(null); }); }

  function zeigen(b, k) {
    var box = editor(), werte = Array.isArray(b.werte) ? {} : b.werte, antwort = Array.isArray(b.antwort) ? {} : b.antwort;
    var kopfdaten = { pferd: b.pferd, datum: b.datum, nummer: b.nummer }, dreckig = false, uhr = null, laeuft = Promise.resolve(true);
    var note = el('p', 'hint'); note.setAttribute('role', 'status');

    function speichern() {
      clearTimeout(uhr); uhr = null;
      laeuft = laeuft.then(function () {
        if (!dreckig) return true;
        dreckig = false; note.textContent = 'Wird gespeichert …';
        return API.berichtAendern(b.id, Object.assign({ werte: werte }, kopfdaten)).then(function (r) {
          if (!r.ok) { dreckig = true; note.textContent = 'Nicht gespeichert: ' + fehlerText(r.fehler); return false; }
          if (!dreckig) note.textContent = b.freigegeben ? 'Gespeichert. ' + k.name + ' sieht jetzt den neuen Stand.' : 'Entwurf gespeichert.';
          return true;
        });
      });
      return laeuft;
    }
    // Entwürfe speichern sich selbst; Änderungen an freigegebenen Berichten erst per Knopf
    function geaendert() {
      dreckig = true;
      if (b.freigegeben) { note.textContent = 'Geändert, noch nicht gespeichert.'; return; }
      note.textContent = 'Wird gleich gespeichert …'; clearTimeout(uhr); uhr = setTimeout(speichern, 1200);
    }
    var verwerfen = false;
    function zu() {
      if (b.freigegeben && dreckig && !verwerfen) { verwerfen = true; note.textContent = 'Es gibt nicht gespeicherte Änderungen. Speichern oder zum Verwerfen noch einmal auf „Zurück“ tippen.'; note.scrollIntoView({ block: 'center' }); return; }
      (b.freigegeben ? Promise.resolve(true) : speichern()).then(function (ok) { if (!ok) return; schliessen(); if (window.AdminKunden) window.AdminKunden.oeffnen(k.id); });
    }
    offen = { frei: function () { return !b.freigegeben || !dreckig; }, speichern: function () { return b.freigegeben ? Promise.resolve(true) : speichern(); } };

    box.appendChild(btn('‹ Zurück', 'btn-link', zu));
    var h = el('h1', 'kunde-gruss', b.titel); box.appendChild(h);
    box.appendChild(el('p', 'hint', k.name + ' · ' + (b.freigegeben ? 'freigegeben am ' + F.datum(b.freigegeben) + (b.geoeffnet ? ', gelesen am ' + F.datum(b.geoeffnet) : ', noch nicht gelesen') : 'Entwurf, für den Kunden nicht sichtbar')
      + (b.antwortAm ? ' · Antwort vom ' + F.datum(b.antwortAm) : '')));
    var kopf = el('div', 'form-grid');
    kopf.appendChild(F.eingabe('text', 'Pferd', b.pferd, function (w) { kopfdaten.pferd = w; geaendert(); }));
    kopf.appendChild(F.eingabe('datum', 'Datum der Einheit', b.datum, function (w) { kopfdaten.datum = w; geaendert(); }));
    kopf.appendChild(F.eingabe('zahl', 'Einheit Nr.', String(b.nummer), function (w) { if (+w > 0) { kopfdaten.nummer = +w; geaendert(); } }));
    box.appendChild(kopf);
    box.appendChild(F.formular({
      aufbau: b.aufbau, werte: werte, antwort: antwort, wer: 'team', fotoUrl: API.adminFotoUrl, geaendert: geaendert,
      fotoHochladen: function (d) { return API.adminFotoHochladen(k.id, d); },
      vorhandeneFotos: function () { return API.adminFotos(k.id).then(function (r) { return r.ok ? r.fotos : []; }); },
      vorschlaege: function () { return API.aufgabenVorschlaege(k.id).then(function (r) { return r.ok ? r.vorschlaege : []; }); }
    }));

    var leiste = el('div', 'sende-leiste'), akt = el('div', 'datei-aktionen');
    if (b.freigegeben) {
      akt.appendChild(btn('Änderungen speichern', 'btn-dark', function () { if (dreckig) speichern(); else note.textContent = 'Es gibt nichts zu speichern.'; }));
      akt.appendChild(btn('Kunden erneut informieren', null, freigeben));
    } else akt.appendChild(btn(k.zustellung === 'email' ? 'Freigeben und per E-Mail senden' : 'Für Kunden freigeben', 'btn-dark', freigeben));
    function freigeben() {
      speichern().then(function (ok) {
        if (!ok) return;
        API.berichtFreigeben(b.id).then(function (r) {
          if (!r.ok) { note.textContent = fehlerText(r.fehler); return; }
          zeigen(r.bericht, k).textContent = 'Freigegeben. ' + zugestellt(r.zugestellt, k.name);
        });
      });
    }
    function pdf(text, intern) {
      var p = btn(text, null, function () {
        // Fenster sofort öffnen, sonst blockiert der Browser es nach dem Speichern
        var f = navigator.standalone === true ? null : window.open('', '_blank');
        speichern().then(function (ok) { if (!ok) { if (f) f.close(); return; } if (f) f.location = API.adminPdf(b.id, intern); else { var d = F.dateiKnopf('PDF teilen', 'btn-outline-dark', API.adminPdf(b.id, intern), b.titel + ' ' + b.datum + '.pdf'); p.replaceWith(d); d.click(); } });
      });
      return p;
    }
    akt.appendChild(pdf('PDF ansehen, wie der Kunde sie bekommt', false));
    if (b.aufbau.abschnitte.some(function (s) { return s.intern; })) akt.appendChild(pdf('PDF mit internen Angaben', true));
    if (b.freigegeben) akt.appendChild(btn('Freigabe zurücknehmen', 'btn-link', function () { API.berichtZurueckziehen(b.id).then(function (r) { if (r.ok) zeigen(r.bericht, k).textContent = 'Der Kunde sieht den Bericht nicht mehr.'; }); }));
    var del = btn('Löschen', 'btn-link', function () { if (sicher(del, 'Wirklich löschen? Das geht nicht rückgängig')) { dreckig = false; clearTimeout(uhr); API.berichtLoeschen(b.id).then(function () { schliessen(); if (window.AdminKunden) window.AdminKunden.oeffnen(k.id); }); } });
    akt.appendChild(del);
    leiste.appendChild(akt); leiste.appendChild(note); box.appendChild(leiste);
    h.tabIndex = -1; h.focus({ preventScroll: true });
    if (b.antwortAm && !b.antwortGelesen) { var a = box.querySelector('.nachfrage,.aufgabe-rueck'); if (a) a.scrollIntoView(); }
    return note;
  }

  // ---------- Formular-Baukasten ----------
  var ARTEN = [['text', 'Kurzer Text'], ['langtext', 'Langer Text'], ['auswahl', 'Auswahl (eine Antwort)'], ['mehrfach', 'Auswahl (mehrere Antworten)'], ['haken', 'Haken'], ['zahl', 'Zahl'], ['datum', 'Datum'],
    ['tabelle', 'Tabelle'], ['aufgaben', 'Aufgaben mit Rückmeldung (To-do)'], ['zeichnung', 'Zeichnung'], ['foto', 'Fotos'], ['unterschrift', 'Unterschrift'], ['info', 'Hinweistext']];

  function formulareLaden() {
    return API.formulare().then(function (r) {
      if (!r.ok) return; formulare = r.formulare;
      var ul = $('formulare-liste'); ul.innerHTML = '';
      formulare.forEach(function (f) {
        var li = el('li', 'datei'), i = el('div', 'datei-info');
        i.appendChild(el('span', 'datei-titel', f.titel)); if (f.beschreibung) i.appendChild(el('span', 'datei-meta', f.beschreibung));
        li.appendChild(i); li.appendChild(btn('Umbauen', 'btn-dark', function () { baukasten(f); }, f.titel + ' umbauen')); ul.appendChild(li);
      });
    });
  }
  $('formular-neu').addEventListener('click', function () {
    baukasten({ id: null, titel: '', beschreibung: '', aufbau: { fusszeile: '', abschnitte: [{ id: F.neueId(), titel: '', hinweis: '', wer: 'team', intern: false, felder: [{ id: F.neueId(), typ: 'text', label: '' }] }] } });
  });

  function wahlfeld(label, optionen, wert, setzen) {
    var id = 'wahl-' + F.neueId(), d = el('div', 'field'), l = el('label', null, label), s = el('select'); l.htmlFor = s.id = id;
    optionen.forEach(function (o) { var op = el('option', null, o[1]); op.value = o[0]; op.selected = o[0] === wert; s.appendChild(op); });
    s.addEventListener('change', function () { setzen(s.value); }); d.appendChild(l); d.appendChild(s); return d;
  }
  function verschieben(liste, n, r) { liste.splice(n + r, 0, liste.splice(n, 1)[0]); }
  function ordnen(liste, n, was, neu) {
    var a = el('div', 'datei-aktionen');
    if (n) a.appendChild(btn('↑', null, function () { verschieben(liste, n, -1); neu(); }, was + ' nach oben'));
    if (n < liste.length - 1) a.appendChild(btn('↓', null, function () { verschieben(liste, n, 1); neu(); }, was + ' nach unten'));
    var del = btn('Löschen', 'btn-link', function () { if (sicher(del, 'Wirklich löschen?')) { liste.splice(n, 1); neu(); } }, was + ' löschen'); a.appendChild(del);
    return a;
  }

  function baukasten(vorlage) {
    var f = JSON.parse(JSON.stringify(vorlage)), box = editor(), dreckig = false, verwerfen = false;
    var note = el('p', 'hint'); note.setAttribute('role', 'status');
    function geaendert() { dreckig = true; verwerfen = false; note.textContent = 'Noch nicht gespeichert.'; }
    offen = { frei: function () { return !dreckig; }, speichern: function () { return Promise.resolve(true); } };
    box.appendChild(btn('‹ Zurück', 'btn-link', function () {
      if (dreckig && !verwerfen) { verwerfen = true; note.textContent = 'Es gibt nicht gespeicherte Änderungen. Speichern oder zum Verwerfen noch einmal auf „Zurück“ tippen.'; note.scrollIntoView({ block: 'center' }); return; }
      schliessen();
    }));
    var h = el('h1', 'kunde-gruss', f.id ? 'Formular umbauen' : 'Neues Formular'); box.appendChild(h);
    box.appendChild(el('p', 'hint', 'Änderungen gelten für neue Berichte. Bereits angelegte bleiben, wie sie sind.'));
    var kopf = el('div', 'form-grid');
    kopf.appendChild(F.eingabe('text', 'Name des Formulars', f.titel, function (w) { f.titel = w; geaendert(); }));
    kopf.appendChild(F.eingabe('text', 'Beschreibung (nur für euch)', f.beschreibung, function (w) { f.beschreibung = w; geaendert(); }));
    box.appendChild(kopf);

    var liste = el('div', 'bau-liste'), vorschau = el('div', 'bau-vorschau'); vorschau.hidden = true;
    box.appendChild(liste); box.appendChild(vorschau);
    function neu() { geaendert(); zeichnen(); }

    function feldKarte(felder, x, n) {
      var k = el('div', 'bau-feld'), g = el('div', 'form-grid'); k.appendChild(g);
      g.appendChild(F.eingabe(x.typ === 'info' ? 'langtext' : 'text', x.typ === 'info' ? 'Text' : 'Beschriftung', x.label, function (w) { x.label = w; geaendert(); }));
      g.appendChild(wahlfeld('Art', ARTEN, x.typ, function (w) {
        x.typ = w;
        if (w === 'tabelle' && !x.spalten) { x.spalten = [{ id: F.neueId(), label: 'Eintrag', typ: 'text' }]; x.zeilenname = 'Zeile'; x.zeilen = 1; }
        if (w === 'zeichnung' && !x.grund) x.grund = 'pferd-links';
        if ((w === 'auswahl' || w === 'mehrfach') && !x.optionen) x.optionen = [];
        neu();
      }));
      if (x.typ === 'auswahl' || x.typ === 'mehrfach') { var o = F.eingabe('langtext', 'Antworten, eine pro Zeile', (x.optionen || []).join('\n'), function (w) { x.optionen = w.split('\n').map(function (z) { return z.trim(); }).filter(Boolean); geaendert(); }); o.classList.add('field-wide'); g.appendChild(o); }
      if (x.typ === 'zeichnung') g.appendChild(wahlfeld('Vorlage', [['pferd-links', 'Pferd, linke Körperseite'], ['pferd-rechts', 'Pferd, rechte Körperseite'], ['leer', 'Leere Fläche']], x.grund, function (w) { x.grund = w; geaendert(); }));
      if (x.typ === 'tabelle') {
        g.appendChild(F.eingabe('text', 'Name einer Zeile', x.zeilenname, function (w) { x.zeilenname = w; geaendert(); }));
        var sp = el('fieldset', 'feld-gruppe field-wide'); sp.appendChild(el('legend', null, 'Spalten'));
        x.spalten.forEach(function (c, i) {
          var z = el('div', 'bau-spalte');
          z.appendChild(F.eingabe('text', 'Spalte ' + (i + 1), c.label, function (w) { c.label = w; geaendert(); }));
          z.appendChild(wahlfeld('Art', [['text', 'Text'], ['haken', 'Haken'], ['zahl', 'Zahl'], ['datum', 'Datum']], c.typ, function (w) { c.typ = w; geaendert(); }));
          z.appendChild(ordnen(x.spalten, i, 'Spalte ' + (i + 1), neu)); sp.appendChild(z);
        });
        if (x.spalten.length < 10) sp.appendChild(btn('Spalte hinzufügen', null, function () { x.spalten.push({ id: F.neueId(), label: '', typ: 'text' }); neu(); }));
        g.appendChild(sp);
      }
      k.appendChild(ordnen(felder, n, 'Feld ' + (x.label || n + 1), neu));
      return k;
    }

    function zeichnen() {
      liste.innerHTML = '';
      f.aufbau.abschnitte.forEach(function (s, n) {
        var k = el('section', 'formular-abschnitt bau-abschnitt'); k.appendChild(el('h3', null, 'Abschnitt ' + (n + 1) + (s.titel ? ': ' + s.titel : '')));
        var g = el('div', 'form-grid');
        g.appendChild(F.eingabe('text', 'Überschrift', s.titel, function (w) { s.titel = w; geaendert(); }));
        g.appendChild(wahlfeld('Für wen', [['team', 'Ihr füllt aus, der Kunde sieht es'], ['intern', 'Ihr füllt aus, nur intern'], ['kunde', 'Der Kunde beantwortet es']], s.wer === 'kunde' ? 'kunde' : s.intern ? 'intern' : 'team',
          function (w) { s.wer = w === 'kunde' ? 'kunde' : 'team'; s.intern = w === 'intern'; neu(); }));
        var hi = F.eingabe('langtext', 'Hinweis unter der Überschrift', s.hinweis, function (w) { s.hinweis = w; geaendert(); }); hi.classList.add('field-wide'); g.appendChild(hi);
        k.appendChild(g);
        s.felder.forEach(function (x, i) { k.appendChild(feldKarte(s.felder, x, i)); });
        k.appendChild(btn('Feld hinzufügen', null, function () { s.felder.push({ id: F.neueId(), typ: 'text', label: '' }); neu(); }));
        var u = el('div', 'bau-fuss'); u.appendChild(el('span', 'hint', 'Ganzer Abschnitt:')); u.appendChild(ordnen(f.aufbau.abschnitte, n, 'Abschnitt ' + (n + 1), neu)); k.appendChild(u);
        if (s.wer === 'kunde' && s.felder.some(function (x) { return x.typ === 'aufgaben'; })) k.insertBefore(el('p', 'error', 'Aufgaben gehören in einen Abschnitt, den ihr ausfüllt. Der Kunde kann sie dort abhaken und bewerten.'), g);
        liste.appendChild(k);
      });
      liste.appendChild(btn('Abschnitt hinzufügen', null, function () { f.aufbau.abschnitte.push({ id: F.neueId(), titel: '', hinweis: '', wer: 'team', intern: false, felder: [{ id: F.neueId(), typ: 'text', label: '' }] }); neu(); }));
      liste.appendChild(F.eingabe('text', 'Hinweis am Fuß der PDF', f.aufbau.fusszeile, function (w) { f.aufbau.fusszeile = w; geaendert(); }));
    }
    zeichnen();

    var leiste = el('div', 'sende-leiste'), akt = el('div', 'datei-aktionen');
    function speichern(id, titel) {
      API.formularSpeichern(id, { titel: titel, beschreibung: f.beschreibung, aufbau: f.aufbau }).then(function (r) {
        if (!r.ok) { note.textContent = fehlerText(r.fehler); return; }
        dreckig = false; formulareLaden().then(schliessen);
      });
    }
    akt.appendChild(btn('Formular speichern', 'btn-dark', function () { speichern(f.id, f.titel); }));
    var vb = btn('Vorschau', null, function () {
      vorschau.hidden = !vorschau.hidden; liste.hidden = !vorschau.hidden; vb.textContent = vorschau.hidden ? 'Vorschau' : 'Weiter umbauen';
      if (vorschau.hidden) return;
      vorschau.innerHTML = ''; var keine = function () { return Promise.resolve({ ok: false }); };
      vorschau.appendChild(F.formular({ aufbau: { abschnitte: f.aufbau.abschnitte.map(function (s) { return Object.assign({}, s, { wer: 'team' }); }) }, werte: {}, antwort: {}, wer: 'team', fotoUrl: API.adminFotoUrl, fotoHochladen: keine }));
      window.scrollTo({ top: 0, behavior: 'instant' });
    });
    akt.appendChild(vb);
    if (f.id) {
      akt.appendChild(btn('Als Kopie speichern', null, function () { speichern(null, f.titel === vorlage.titel ? f.titel + ' (Kopie)' : f.titel); }));
      var del = btn('Formular löschen', 'btn-link', function () { if (sicher(del, 'Wirklich löschen? Angelegte Berichte bleiben erhalten')) API.formularLoeschen(f.id).then(function () { formulareLaden().then(schliessen); }); });
      akt.appendChild(del);
    }
    leiste.appendChild(akt); leiste.appendChild(note); box.appendChild(leiste);
    h.tabIndex = -1; h.focus({ preventScroll: true });
  }

  // ---------- Start, sobald der Admin angemeldet ist ----------
  var view = $('admin-view'), ziel = new URLSearchParams(location.search).get('bericht'), gestartet = false;
  if (ziel) history.replaceState(null, '', location.pathname);
  function los() {
    if (view.hidden) return;
    neueAntworten();
    if (gestartet) return; gestartet = true;
    formulareLaden(); window.Push.karte($('push-karte'), 'admin');
    if (ziel) { oeffnen(ziel); ziel = null; }
  }
  new MutationObserver(function () { los(); if (!$('login-view').hidden) gestartet = false; }).observe(view, { attributes: true, attributeFilter: ['hidden'] });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') los();
    else if (offen) offen.speichern(); // App wird verlassen: Entwurf sofort sichern
  });
  window.addEventListener('beforeunload', function (e) { if (offen && !offen.frei()) e.preventDefault(); });
  if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', function (e) {
    if (!e.data || !e.data.oeffnen || (offen && !offen.frei())) return;
    var id = new URL(e.data.oeffnen, location.href).searchParams.get('bericht');
    (offen ? offen.speichern() : Promise.resolve()).then(function () { if (id) oeffnen(id); else if (offen) schliessen(); });
  });
  los();

  window.AdminBerichte = { fuerKunde: fuerKunde };
})();
