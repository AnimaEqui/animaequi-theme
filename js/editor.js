// Website-Editor: auf der Seite klicken und tippen, Rest über die Leiste. Nutzt ausschließlich window.WebsiteAPI.
(function () {
  var API = window.WebsiteAPI;
  var $ = function (id) { return document.getElementById(id); };
  var blatt = $('blatt'), dialog = $('dialog');
  var Z = null;              // Zustand des Entwurfs vom Server
  var seite = 'index', vorschau = false;
  var offen = {}, uhr = null; // noch nicht gespeicherte Texte
  var kette = Promise.resolve(), laeuft = 0, blockiert = false;
  var feld = null, auswahl = null; // gerade bearbeiteter Text und Markierung darin
  var ladeNr = 0;
  var TAGE = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];

  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text != null) x.textContent = text; return x; }
  function btn(text, cls, fn) { var b = el('button', cls || 'btn btn-outline-dark btn-sm', text); b.type = 'button'; b.addEventListener('click', fn); return b; }
  function zahl(x) { return String(x).replace('.', ','); }
  function zeitDe(iso) { return new Date(iso).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Berlin' }).replace(',', ','); }
  function fehlerText(r) {
    return r.meldung || ({
      netz: 'Keine Verbindung. Deine Änderung ist noch nicht gespeichert.',
      nicht_angemeldet: 'Du wurdest abgemeldet.',
      konflikt: 'Die Website wurde inzwischen auf einem anderen Gerät bearbeitet.',
      zu_gross: 'Das Foto ist zu groß (höchstens 20 MB).',
      bildart: 'Dieses Format geht nicht. Nimm bitte ein JPG, PNG oder WebP.',
      zu_viele_abschnitte: 'Mehr als 40 eigene Abschnitte gehen nicht.',
      nichts_geaendert: 'Es gibt nichts zu veröffentlichen.'
    })[r.fehler] || 'Das hat leider nicht geklappt. Bitte versuch es noch einmal.';
  }
  function melde(text, fehler) { var s = $('status'); s.textContent = text; s.classList.toggle('fehler', !!fehler); }
  function standText() { return !Z.geaendert ? 'Alles veröffentlicht' : 'Entwurf gespeichert, noch nicht live'; }

  // ---------- Anmeldung ----------
  function start() {
    API.status().then(function (s) {
      if (!s.ok) { zeigeLogin(fehlerText(s)); return; }
      if (!s.angemeldet) { zeigeLogin(); return; }
      $('anmeldung').hidden = true; $('programm').hidden = false; blockiert = false;
      API.laden().then(function (r) {
        if (!r.ok) { zeigeLogin(fehlerText(r)); return; }
        uebernehmen(r);
        var sel = $('seite');
        if (!sel.options.length) r.seiten.forEach(function (x) { var o = el('option', null, x.name); o.value = x.id; sel.appendChild(o); });
        sel.value = seite;
        if (hatOffene()) speichern(); // nach erneuter Anmeldung: nichts Getipptes verlieren
        else seiteLaden();
        var gesehen = false; try { gesehen = localStorage.getItem('animaequi-editor-hilfe') === '1'; } catch (e) {}
        if (!gesehen) hilfe();
      });
    });
  }
  function zeigeLogin(text) {
    $('programm').hidden = true; $('anmeldung').hidden = false;
    $('login-error').textContent = text || ''; $('login-error').hidden = !text; $('user').focus();
  }
  $('login-form').addEventListener('submit', function (e) {
    e.preventDefault();
    API.login($('user').value.trim(), $('pw').value).then(function (r) {
      $('pw').value = '';
      if (r.ok) { $('login-error').hidden = true; start(); return; }
      zeigeLogin(r.fehler === 'gesperrt' ? 'Zu viele Fehlversuche. Bitte 15 Minuten warten.' : r.fehler === 'netz' ? 'Keine Verbindung zum Server.' : 'Benutzername oder Passwort stimmt nicht.');
    });
  });

  // ---------- Speichern ----------
  function uebernehmen(r) {
    Z = r;
    melde(standText());
    $('rueck').disabled = !r.rueckgaengig; $('live').disabled = !r.geaendert;
    var w = $('wert'); while (w.options.length > 1) w.remove(1);
    var namen = { 'fahrt.frei': 'Freie Kilometer', 'fahrt.km': 'Preis pro Kilometer', 'paypal.aufschlag': 'PayPal-Zuschlag', tourzeiten: 'Tourzeiten', telefon: 'Telefon', email: 'E-Mail', strasse: 'Straße', ort: 'PLZ und Ort' };
    r.angaben.leistungen.forEach(function (l) { if (l.aktiv) { namen['preis.' + l.id] = 'Preis ' + l.name; if (l.dauer) namen['dauer.' + l.id] = 'Dauer ' + l.name + ' in Minuten'; } });
    Object.keys(namen).forEach(function (k) { if (r.werte[k]) { var o = el('option', null, namen[k] + ': ' + r.werte[k]); o.value = k; w.appendChild(o); } });
    zeigeVeraltet();
  }
  function hatOffene() { return !!(offen.texte || offen.faq); }
  // Alle Aufrufe laufen nacheinander, jeder baut auf dem Stand des vorigen auf
  function rufe(fn) {
    laeuft++; melde('Speichert …');
    var p = kette.then(function () { return fn(Z.stand); }).then(function (r) {
      laeuft--;
      if (r.ok) { if (r.stand !== undefined) uebernehmen(r); return r; }
      melde(fehlerText(r), true);
      if (r.fehler === 'nicht_angemeldet') zeigeLogin('Bitte melde dich neu an. Deine letzte Änderung wird danach gespeichert.');
      if (r.fehler === 'konflikt') konflikt();
      return r;
    });
    kette = p.catch(function () {});
    return p;
  }
  function aendern(daten) { return texteSpeichern().then(function () { return rufe(function (s) { return API.aendern(s, daten); }); }); }
  function texteSpeichern() {
    clearTimeout(uhr);
    if (!hatOffene()) return kette.then(function () {});
    var d = offen; offen = {};
    return rufe(function (s) { return API.aendern(s, d); }).then(function (r) {
      if (r.ok || r.fehler === 'konflikt') return r;
      // Nicht gespeichert: behalten. Was inzwischen neu getippt wurde, geht vor.
      offen = { texte: Object.assign({}, d.texte, offen.texte), faq: Object.assign({}, d.faq, offen.faq) };
      if (!Object.keys(offen.texte).length) delete offen.texte;
      if (!Object.keys(offen.faq).length) delete offen.faq;
      if (r.fehler === 'netz') uhr = setTimeout(speichern, 5000);
      return r;
    });
  }
  function speichern() { return texteSpeichern(); }
  function merke(art, key, wert) {
    (offen[art] = offen[art] || {})[key] = wert;
    melde('Schreibt …'); clearTimeout(uhr); uhr = setTimeout(speichern, 900);
  }
  function konflikt() {
    if (blockiert) return; blockiert = true; offen = {};
    zeigeDialog('Auf einem anderen Gerät geändert', [el('p', null, 'Die Website wurde inzwischen in einem anderen Fenster oder auf einem anderen Gerät bearbeitet. Ich lade den neuesten Entwurf. Deine letzte Eingabe hier wurde nicht übernommen.')],
      [btn('Neuesten Entwurf laden', 'btn btn-dark', function () { dialog.close(); panelZu(); start(); })], true);
  }
  window.addEventListener('beforeunload', function (e) { if (hatOffene() || laeuft) { speichern(); e.preventDefault(); e.returnValue = ''; } });
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden' && hatOffene()) speichern(); });

  // ---------- Seite anzeigen ----------
  function seiteLaden(ziel) {
    var nr = ++ladeNr, alt = blatt.contentWindow, y = ziel === 'oben' || !alt ? 0 : alt.scrollY;
    feld = null; auswahl = null; $('format').hidden = true;
    return speichern().then(function () { return API.seite(seite, vorschau); }).then(function (r) {
      if (nr !== ladeNr) return;
      if (!r.ok) { melde(fehlerText(r), true); if (r.fehler === 'nicht_angemeldet') zeigeLogin(fehlerText(r)); return; }
      blatt.onload = function () {
        if (nr !== ladeNr) return;
        var doc = blatt.contentDocument;
        doc.documentElement.style.scrollBehavior = 'auto';
        if (vorschau) vorschauEinrichten(doc); else einrichten(doc);
        var n = ziel && ziel !== 'oben' ? doc.querySelector('[data-bereich="' + ziel + '"]') : null;
        if (n) n.scrollIntoView(); else blatt.contentWindow.scrollTo(0, y);
      };
      blatt.srcdoc = r.html;
    });
  }
  function seiteWechseln(s) { seite = s; $('seite').value = s; seiteLaden('oben'); }
  function seiteAusLink(a) {
    var m = new URL(a.getAttribute('href'), location.origin);
    if (m.origin !== location.origin) return null;
    var s = m.pathname.replace(/^\/|\/$/g, '') || 'index';
    return Z.seiten.some(function (x) { return x.id === s; }) ? s : null;
  }
  function vorschauEinrichten(doc) {
    var t = doc.querySelector('.nav-toggle');
    if (t) t.addEventListener('click', function () { doc.getElementById('hauptmenue').classList.toggle('open'); });
    doc.addEventListener('click', function (e) {
      var a = e.target.closest('a'); if (!a) return;
      e.preventDefault();
      var h = a.getAttribute('href') || '', anker = h.split('#')[1], s = h[0] === '#' ? seite : seiteAusLink(a);
      if (s && s !== seite) seiteWechseln(s);
      else if (s && anker && doc.getElementById(anker)) doc.getElementById(anker).scrollIntoView();
    });
    doc.addEventListener('submit', function (e) { e.preventDefault(); });
  }

  // ---------- Bearbeiten ----------
  function html(n) {
    var k = n.cloneNode(true);
    k.querySelectorAll('.ed-wert').forEach(function (w) { var s = w.ownerDocument.createElement('span'); s.setAttribute('data-w', w.getAttribute('data-w')); s.textContent = w.textContent; w.replaceWith(s); });
    return k.innerHTML;
  }
  function leer(n) { n.classList.toggle('ed-leer', n.textContent.trim() === ''); }
  function artVon(n) { return n.classList.contains('ed-f') ? 'zeile' : n.classList.contains('ed-a') ? 'absatz' : n.getAttribute('data-art') || 'zeile'; }
  function faqLesen(doc) {
    return [].map.call(doc.querySelectorAll('.ed-frage'), function (f) { return { frage: f.querySelector('.ed-f').textContent, antwort: html(f.querySelector('.ed-a')) }; });
  }
  function geaendert(n) {
    leer(n);
    if (n.hasAttribute('data-e')) merke('texte', n.getAttribute('data-e'), html(n));
    else merke('faq', seite, faqLesen(n.ownerDocument));
  }
  function editierbar(n) {
    n.setAttribute('contenteditable', 'true'); n.setAttribute('role', 'textbox'); n.spellcheck = true; leer(n);
    n.addEventListener('input', function () { geaendert(n); });
    n.addEventListener('blur', function () { if (hatOffene()) speichern(); });
    n.addEventListener('focus', function () { feld = n; formatZeigen(); });
    n.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' || e.isComposing) return;
      var art = artVon(n);
      if (art === 'zeile') { e.preventDefault(); n.blur(); }
      else if (art === 'absatz') { e.preventDefault(); n.ownerDocument.execCommand('insertLineBreak'); }
    });
    n.addEventListener('paste', function (e) {
      e.preventDefault();
      var t = (e.clipboardData || { getData: function () { return ''; } }).getData('text/plain');
      if (artVon(n) === 'zeile') t = t.replace(/\s+/g, ' ');
      n.ownerDocument.execCommand('insertText', false, t);
    });
    n.addEventListener('drop', function (e) { e.preventDefault(); });
  }
  function einrichten(doc) {
    var css = doc.createElement('link'); css.rel = 'stylesheet'; css.href = document.querySelector('link[href*="css/editor.css"]').href; doc.head.appendChild(css);
    doc.body.classList.add('ed-doc');
    try { doc.execCommand('styleWithCSS', false, false); doc.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}
    doc.querySelectorAll('[data-e]').forEach(editierbar);
    doc.querySelectorAll('.ed-f,.ed-a').forEach(editierbar);
    doc.querySelectorAll('[data-bereich]').forEach(function (b) { bereichLeiste(doc, b); });
    doc.querySelectorAll('[data-bild]').forEach(function (b) { fotoLeiste(doc, b); });
    doc.querySelectorAll('[data-faq]').forEach(function (f) { faqLeiste(doc, f); });
    doc.addEventListener('click', function (e) {
      var w = e.target.closest('.ed-wert');
      if (w) { e.preventDefault(); wertOeffnen(w.getAttribute('data-w')); return; }
      if (e.target.closest('[data-preise]')) { e.preventDefault(); panel('preise'); return; }
      var a = e.target.closest('a,button[type=submit]');
      if (!a || e.target.closest('.ed-leiste,.ed-fotoleiste,.ed-frage div')) return;
      e.preventDefault();
      if (!e.target.closest('[data-e],.ed-a')) melde('Kopf- und Fußzeile sind fest. Andere Seiten wählst du oben links.');
    }, true);
    doc.addEventListener('submit', function (e) { e.preventDefault(); });
    doc.addEventListener('selectionchange', function () {
      var s = doc.getSelection();
      if (feld && s.rangeCount && feld.contains(s.anchorNode)) auswahl = s.getRangeAt(0).cloneRange();
    });
    doc.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); speichern(); } });
  }
  function mini(doc, text, fn, cls) { var b = doc.createElement('button'); b.type = 'button'; b.textContent = text; if (cls) b.className = cls; b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); fn(b); }); return b; }

  // ---------- Abschnitte ----------
  function bereichLeiste(doc, b) {
    var key = b.getAttribute('data-bereich'), aus = b.hasAttribute('data-aus'), eigen = Z.abschnitte[key];
    var l = doc.createElement('div'); l.className = 'ed-leiste'; l.contentEditable = 'false';
    var name = doc.createElement('span'); name.textContent = b.getAttribute('data-name') + (aus ? ' (ausgeblendet)' : ''); l.appendChild(name);
    function tun(d, ziel) { aendern(d).then(function (r) { if (r.ok) seiteLaden(ziel); }); }
    l.appendChild(mini(doc, 'Nach oben', function () { tun({ schieben: { seite: seite, key: key, hoch: true } }, key); }));
    l.appendChild(mini(doc, 'Nach unten', function () { tun({ schieben: { seite: seite, key: key, hoch: false } }, key); }));
    if (eigen && seite === 'index') l.appendChild(mini(doc, 'Farbe', function () {
      var f = ['hell', 'sand', 'dunkel']; tun({ abschnittFarbe: { id: key, farbe: f[(f.indexOf(eigen.farbe) + 1) % 3] } });
    }));
    l.appendChild(mini(doc, aus ? 'Einblenden' : 'Ausblenden', function () { var d = {}; d[key] = !aus; tun({ versteckt: d }); }));
    if (eigen) l.appendChild(mini(doc, 'Löschen', function () { tun({ abschnittWeg: key }); }));
    l.appendChild(mini(doc, '+ Abschnitt darunter', function () { abschnittNeu(key); }));
    b.insertBefore(l, b.firstChild);
    function messen() { b.style.setProperty('--leiste', l.offsetHeight + 'px'); }
    messen(); if (window.ResizeObserver) new ResizeObserver(messen).observe(l);
  }
  function abschnittNeu(nach) {
    var box = el('div', 'ed-wahl');
    [['text', 'Text', 'Überschrift und Text'], ['bild', 'Foto mit Text', 'Foto neben oder über dem Text'], ['knopf', 'Text mit Knopf', 'Mit Knopf zur Terminbuchung']].forEach(function (a) {
      var b = btn('', ' ', function () {
        dialog.close();
        var vorher = Object.keys(Z.abschnitte);
        aendern({ abschnittNeu: { seite: seite, nach: nach, art: a[0] } }).then(function (r) {
          if (r.ok) seiteLaden(Object.keys(r.abschnitte).filter(function (k) { return vorher.indexOf(k) < 0; })[0]);
        });
      });
      b.appendChild(el('strong', null, a[1])); b.appendChild(el('span', null, a[2])); box.appendChild(b);
    });
    zeigeDialog('Neuer Abschnitt', [box], [btn('Abbrechen', 'btn btn-outline-dark', function () { dialog.close(); })]);
  }

  // ---------- Häufige Fragen ----------
  function faqLeiste(doc, liste) {
    function speichere() { merke('faq', seite, faqLesen(doc)); speichern(); }
    function zeile(f) {
      var d = doc.createElement('div'); d.contentEditable = 'false';
      d.appendChild(mini(doc, 'Nach oben', function () { var v = f.previousElementSibling; if (v && v.classList.contains('ed-frage')) { f.parentNode.insertBefore(f, v); speichere(); } }, 'ed-mini'));
      d.appendChild(mini(doc, 'Nach unten', function () { var n = f.nextElementSibling; if (n && n.classList.contains('ed-frage')) { f.parentNode.insertBefore(n, f); speichere(); } }, 'ed-mini'));
      d.appendChild(mini(doc, 'Frage löschen', function () { f.remove(); speichere(); }, 'ed-mini'));
      f.appendChild(d);
    }
    liste.querySelectorAll('.ed-frage').forEach(zeile);
    var neu = mini(doc, '+ Frage hinzufügen', function () {
      var f = doc.createElement('div'); f.className = 'ed-frage';
      var h = doc.createElement('h3'); h.className = 'ed-f'; h.textContent = 'Neue Frage?';
      var p = doc.createElement('p'); p.className = 'ed-a'; p.textContent = 'Deine Antwort.';
      f.appendChild(h); f.appendChild(p); liste.insertBefore(f, neu); editierbar(h); editierbar(p); zeile(f); speichere();
      h.focus(); doc.getSelection().selectAllChildren(h);
    }, 'ed-mini');
    neu.style.marginTop = '18px';
    liste.appendChild(neu);
  }

  // ---------- Fotos ----------
  var bildPlatz = null;
  function fotoLeiste(doc, b) {
    var platz = b.getAttribute('data-bild'), da = Z.bilder[platz];
    var l = doc.createElement('div'); l.className = 'ed-fotoleiste'; l.contentEditable = 'false';
    l.appendChild(mini(doc, da ? 'Foto tauschen' : 'Foto einsetzen', function () { bildPlatz = { key: platz, alt: da ? da.alt : b.getAttribute('data-alt') }; $('bildwahl').value = ''; $('bildwahl').click(); }, 'ed-foto'));
    if (da) {
      l.appendChild(mini(doc, 'Beschreibung', function () { bildText(platz, da.alt); }, 'ed-foto'));
      l.appendChild(mini(doc, 'Entfernen', function () { var d = {}; d[platz] = null; aendern({ bilder: d }).then(function (r) { if (r.ok) seiteLaden(); }); }, 'ed-foto'));
    }
    b.appendChild(l);
  }
  $('bildwahl').addEventListener('change', function () {
    var f = this.files[0], p = bildPlatz; if (!f || !p) return;
    melde('Foto wird hochgeladen …');
    verkleinern(f).then(function (datei) {
      return speichern().then(function () { return rufe(function (s) { return API.bild(s, p.key, datei, p.alt || ''); }); });
    }).then(function (r) { if (r.ok) { seiteLaden(); bildText(p.key, p.alt || ''); } });
  });
  // Große Handyfotos schon hier verkleinern, das spart Wartezeit unterwegs. Klappt das nicht, geht das Original raus.
  function verkleinern(f) {
    if (f.size < 1500000 || !window.createImageBitmap) return Promise.resolve(f);
    return createImageBitmap(f, { imageOrientation: 'from-image' }).then(function (b) {
      var k = Math.min(1, 2400 / Math.max(b.width, b.height)), c = document.createElement('canvas');
      c.width = Math.round(b.width * k); c.height = Math.round(b.height * k);
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(b, 0, 0, c.width, c.height);
      return new Promise(function (ok) { c.toBlob(function (n) { ok(n || f); }, 'image/jpeg', 0.9); });
    }).catch(function () { return f; });
  }
  function bildText(platz, alt) {
    var i = eingabe('Was ist auf dem Foto zu sehen?', alt, { hinweis: 'Ein kurzer Satz für Google und für Menschen, die das Bild nicht sehen können. Zum Beispiel: Franziska Koch bei der Bodenarbeit mit einem Haflinger.' });
    zeigeDialog('Bildbeschreibung', [i.feld], [btn('Speichern', 'btn btn-dark', function () {
      var d = {}; d[platz] = { alt: i.input.value.trim() }; dialog.close();
      aendern({ bilder: d }).then(function (r) { if (r.ok) seiteLaden(); });
    })]);
    i.input.focus();
  }

  // ---------- Text gestalten ----------
  function formatZeigen() {
    var art = artVon(feld); $('format').hidden = false;
    $('format').querySelectorAll('[data-nur]').forEach(function (b) { b.hidden = b.getAttribute('data-nur').split(' ').indexOf(art) < 0; });
    $('original').hidden = !feld.hasAttribute('data-e') || !!Z.abschnitte[feld.getAttribute('data-e').split('.')[0]];
    $('wert').hidden = feld.classList.contains('ed-f');
    $('format').querySelector('[data-tu=bold]').hidden = $('format').querySelector('[data-tu=italic]').hidden = feld.classList.contains('ed-f');
  }
  function zurueckInsFeld() {
    var doc = feld.ownerDocument; feld.focus();
    if (auswahl && feld.contains(auswahl.startContainer)) { var s = doc.getSelection(); s.removeAllRanges(); s.addRange(auswahl); }
    return doc;
  }
  $('format').addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
  $('format').addEventListener('click', function (e) {
    var b = e.target.closest('[data-tu]'); if (!b || !feld) return;
    var tu = b.getAttribute('data-tu');
    if (tu === 'original') {
      var d = {}; d[feld.getAttribute('data-e')] = null; clearTimeout(uhr); if (offen.texte) delete offen.texte[feld.getAttribute('data-e')];
      if (offen.texte && !Object.keys(offen.texte).length) delete offen.texte;
      aendern({ texte: d }).then(function (r) { if (r.ok) seiteLaden(); }); return;
    }
    if (tu === 'link') { linkDialog(); return; }
    var doc = zurueckInsFeld();
    if (tu === 'h3' || tu === 'p') doc.execCommand('formatBlock', false, '<' + tu + '>'); else doc.execCommand(tu);
    geaendert(feld);
  });
  $('wert').addEventListener('change', function () {
    var k = this.value; this.value = ''; if (!k || !feld) return;
    var doc = zurueckInsFeld(), s = doc.getSelection(), r = s.rangeCount ? s.getRangeAt(0) : null;
    if (!r || !feld.contains(r.startContainer)) { r = doc.createRange(); r.selectNodeContents(feld); r.collapse(false); }
    var w = doc.createElement('span'); w.className = 'ed-wert'; w.setAttribute('data-w', k); w.contentEditable = 'false'; w.textContent = Z.werte[k];
    r.deleteContents();
    var davor = r.cloneRange(); davor.setStart(feld, 0);
    if (/\S$/.test(davor.toString()) && !/[(„]$/.test(davor.toString())) { var leer = doc.createTextNode(' '); r.insertNode(leer); r.setStartAfter(leer); r.collapse(true); }
    r.insertNode(w); r.setStartAfter(w); r.collapse(true); s.removeAllRanges(); s.addRange(r);
    geaendert(feld);
  });
  function linkDialog() {
    var f = feld, r = auswahl, n = r && (r.startContainer.nodeType === 1 ? r.startContainer : r.startContainer.parentNode), alt = n && n.closest('a');
    if (alt && !f.contains(alt) || alt === f) alt = null;
    if (!alt && (!r || r.collapsed)) { melde('Markiere zuerst die Wörter, die zum Link werden sollen.'); return; }
    var wahl = el('select'); wahl.id = 'link-ziel';
    [['/termin/', 'Seite: Termin buchen'], ['/biotensegrales-training/', 'Seite: Biotensegrales Training'], ['/', 'Startseite'], ['/#preise', 'Startseite: Preise'], ['/#fragen', 'Startseite: Häufige Fragen'], ['/#kontakt', 'Startseite: Kontakt'], ['/kunde/', 'Seite: Persönlicher Zugang'], ['web', 'Andere Internetadresse'], ['mail', 'E-Mail-Adresse'], ['tel', 'Telefonnummer']]
      .forEach(function (o) { var x = el('option', null, o[1]); x.value = o[0]; wahl.appendChild(x); });
    var w = el('div', 'field'), lab = el('label', null, 'Wohin soll der Link führen?'); lab.htmlFor = wahl.id; w.appendChild(lab); w.appendChild(wahl);
    var i = eingabe('Adresse', ''); i.feld.hidden = true;
    wahl.addEventListener('change', function () { i.feld.hidden = ['web', 'mail', 'tel'].indexOf(wahl.value) < 0; if (!i.feld.hidden) i.input.focus(); });
    var knoepfe = [btn('Link setzen', 'btn btn-dark', function () {
      var v = i.input.value.trim(), h = wahl.value;
      if (h === 'web') h = /^https?:\/\//i.test(v) ? v : 'https://' + v;
      if (h === 'mail') h = 'mailto:' + v;
      if (h === 'tel') h = 'tel:' + v.replace(/[^\d+]/g, '');
      if (!i.feld.hidden && (!v || (wahl.value === 'mail' && !/^\S+@\S+\.\S+$/.test(v)) || (wahl.value === 'web' && !/^https?:\/\/[^\s/]+\.[^\s]+$/i.test(h)))) { i.fehler('Bitte prüfe die Adresse.'); return; }
      dialog.close(); feld = f; auswahl = r;
      if (alt) alt.setAttribute('href', h); else zurueckInsFeld().execCommand('createLink', false, h);
      geaendert(f);
    })];
    if (alt) knoepfe.push(btn('Link entfernen', 'btn btn-outline-dark', function () { dialog.close(); while (alt.firstChild) alt.parentNode.insertBefore(alt.firstChild, alt); alt.remove(); geaendert(f); }));
    knoepfe.push(btn('Abbrechen', 'btn btn-outline-dark', function () { dialog.close(); }));
    zeigeDialog(alt ? 'Link ändern' : 'Link setzen', [w, i.feld], knoepfe);
  }

  // ---------- Dialoge ----------
  function zeigeDialog(titel, inhalt, knoepfe, fest) {
    dialog.innerHTML = '';
    var b = el('div', 'ed-inhalt'), h = el('h2', null, titel); h.id = 'dialog-titel'; b.appendChild(h);
    inhalt.forEach(function (x) { b.appendChild(x); });
    var k = el('div', 'dialog-actions'); knoepfe.forEach(function (x) { k.appendChild(x); }); b.appendChild(k);
    dialog.appendChild(b); dialog.oncancel = fest ? function (e) { e.preventDefault(); } : null;
    if (!dialog.open) dialog.showModal();
  }
  function liste(zeilen) { var u = el('ul'); zeilen.forEach(function (z) { u.appendChild(el('li', null, z)); }); return u; }
  var nr = 0;
  function eingabe(name, wert, o) {
    o = o || {}; var f = el('div', 'field'), id = 'ed-f' + (++nr), l = el('label', null, name), i = el(o.mehrzeilig ? 'textarea' : 'input');
    l.htmlFor = id; i.id = id; if (!o.mehrzeilig) i.type = o.typ || 'text'; else i.rows = o.mehrzeilig;
    if (o.modus) i.inputMode = o.modus;
    i.value = wert == null ? '' : wert; f.appendChild(l); f.appendChild(i);
    if (o.hinweis) { var h = el('p', 'hint', o.hinweis); h.id = id + 'h'; i.setAttribute('aria-describedby', h.id); f.appendChild(h); }
    return { feld: f, input: i, fehler: function (t) { var e = f.querySelector('.error') || f.appendChild(el('p', 'error')); e.setAttribute('role', 'alert'); e.textContent = t; i.focus(); } };
  }
  function haken(name, an) { var l = el('label', 'check'), i = el('input'); i.type = 'checkbox'; i.checked = !!an; l.appendChild(i); l.appendChild(document.createTextNode(' ' + name)); return { feld: l, input: i }; }

  // ---------- Seitenleiste ----------
  var offenesPanel = null;
  var PANELS = {
    preise: ['Preise und Leistungen', panelPreise], zeiten: ['Zeiten und Buchung', panelZeiten], kontakt: ['Kontakt und Gebiet', panelKontakt],
    hinweis: ['Hinweis-Leiste', panelHinweis], google: ['Google und KI-Suche', panelGoogle], verlauf: ['Verlauf', panelVerlauf]
  };
  function wertOeffnen(k) { panel(/^(preis|dauer|fahrt|paypal)/.test(k) ? 'preise' : k === 'tourzeiten' ? 'zeiten' : /^(telefon|email|strasse|ort)/.test(k) ? 'kontakt' : 'verlauf'); }
  function panel(name) {
    offenesPanel = name; $('panel').hidden = false; $('panel-titel').textContent = PANELS[name][0];
    document.querySelectorAll('[data-panel]').forEach(function (b) { b.setAttribute('aria-expanded', b.getAttribute('data-panel') === name ? 'true' : 'false'); });
    $('panel-inhalt').innerHTML = ''; PANELS[name][1]($('panel-inhalt')); $('panel').scrollTop = 0; $('panel-titel').focus();
  }
  function panelZu() { offenesPanel = null; $('panel').hidden = true; document.querySelectorAll('[data-panel]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); }); }
  document.querySelectorAll('[data-panel]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); b.addEventListener('click', function () { var n = b.getAttribute('data-panel'); if (offenesPanel === n) panelZu(); else panel(n); }); });
  $('panel-zu').addEventListener('click', panelZu);
  // Felder speichern sich beim Verlassen selbst. Fehler stehen oben im Panel, der Entwurf bleibt dann wie er war.
  function sichern(box, daten, danach) {
    return aendern(daten).then(function (r) {
      var e = box.querySelector('.ed-fehler'); if (e) e.remove();
      if (!r.ok) { e = el('p', 'error ed-fehler', fehlerText(r)); e.setAttribute('role', 'alert'); box.insertBefore(e, box.firstChild); $('panel').scrollTop = 0; return; }
      seiteLaden(); if (danach) danach();
    });
  }

  function panelPreise(box) {
    box.appendChild(el('p', null, 'Änderungen gelten überall: Preisliste, Terminbuchung, Texte mit Preisen, Google und KI-Suche. Schon gebuchte Termine behalten ihren Preis.'));
    var L = JSON.parse(JSON.stringify(Z.angaben.leistungen)), karten = el('div'); box.appendChild(karten);
    function speichere(neu) { sichern(box, { angaben: { leistungen: L } }, neu ? function () { panel('preise'); } : null); }
    L.forEach(function (l, n) {
      var k = el('div', 'ed-karte' + (l.aktiv ? '' : ' aus'));
      var name = eingabe('Name', l.name), b = eingabe('Beschreibung', l.beschreibung), r = el('div', 'ed-reihe');
      var p = eingabe('Preis in Euro', zahl(l.preis), { modus: 'decimal' }), d = eingabe('Dauer in Minuten', l.dauer, { modus: 'numeric' });
      r.appendChild(p.feld); r.appendChild(d.feld);
      k.appendChild(name.feld); k.appendChild(b.feld); k.appendChild(r);
      [[name, 'name'], [b, 'beschreibung'], [p, 'preis'], [d, 'dauer']].forEach(function (x) { x[0].input.addEventListener('change', function () { l[x[1]] = x[0].input.value; speichere(); }); });
      var andere = L.filter(function (x) { return x !== l && x.aktiv && !x.nurMit.length; });
      if (andere.length) {
        var nur = haken('Nur zusammen mit einer anderen Leistung buchbar', l.nurMit.length);
        nur.input.addEventListener('change', function () { l.nurMit = this.checked ? andere.map(function (x) { return x.id; }) : []; speichere(true); });
        k.appendChild(nur.feld);
        if (l.nurMit.length) andere.forEach(function (x) {
          var h = haken('mit ' + x.name, l.nurMit.indexOf(x.id) >= 0); h.feld.style.marginLeft = '28px';
          h.input.addEventListener('change', function () { l.nurMit = l.nurMit.filter(function (i) { return i !== x.id; }); if (this.checked) l.nurMit.push(x.id); speichere(true); });
          k.appendChild(h.feld);
        });
      }
      var z = el('div', 'ed-zeile');
      if (n) z.appendChild(btn('Nach oben', null, function () { L.splice(n - 1, 0, L.splice(n, 1)[0]); speichere(true); }));
      z.appendChild(btn(l.aktiv ? 'Nicht mehr anbieten' : 'Wieder anbieten', null, function () { l.aktiv = !l.aktiv; speichere(true); }));
      k.appendChild(z); karten.appendChild(k);
    });
    box.appendChild(btn('+ Leistung hinzufügen', 'btn btn-dark btn-sm', function () {
      L.push({ id: 'l' + Date.now().toString(36), name: 'Neue Leistung', beschreibung: '', dauer: 45, preis: 0, aktiv: true, nurMit: [] });
      sichern(box, { angaben: { leistungen: L } }, function () { panel('preise'); var k = $('panel-inhalt').querySelectorAll('.ed-karte'); k = k[k.length - 1]; k.scrollIntoView(); k.querySelector('input').select(); });
    }));
    box.appendChild(el('h3', null, 'Fahrtkosten und Zahlung'));
    var A = Z.angaben, r = el('div', 'ed-reihe'), a = eingabe('Kilometer kostenfrei', A.fahrtkosten.freiKm, { modus: 'numeric' }), b = eingabe('Danach Euro pro km', zahl(A.fahrtkosten.euroProKm), { modus: 'decimal' });
    r.appendChild(a.feld); r.appendChild(b.feld); box.appendChild(r);
    [a, b].forEach(function (x) { x.input.addEventListener('change', function () { sichern(box, { angaben: { fahrtkosten: { freiKm: a.input.value, euroProKm: b.input.value } } }); }); });
    var pp = eingabe('PayPal-Zuschlag in Euro', zahl(A.paypalAufschlag), { modus: 'decimal' }), me = eingabe('PayPal.Me-Name', A.paypalMe, { hinweis: 'Damit bekommen Kunden nach der Buchung einen Knopf zum Bezahlen. Leer lassen, wenn es ihn nicht geben soll.' });
    box.appendChild(pp.feld); box.appendChild(me.feld);
    pp.input.addEventListener('change', function () { sichern(box, { angaben: { paypalAufschlag: pp.input.value } }); });
    me.input.addEventListener('change', function () { sichern(box, { angaben: { paypalMe: me.input.value } }); });
  }

  function uhrzeit(t) { var x = t.split(':'); return +x[0] + (x[1] === '00' ? '' : ':' + x[1]); }
  function tourText(az) {
    var t = [1, 2, 3, 4, 5, 6, 0].filter(function (d) { return az[d]; }).map(function (d) { return TAGE[d].toLowerCase() + 's von ' + uhrzeit(az[d][0]) + ' bis ' + uhrzeit(az[d][1]) + ' Uhr'; });
    return t.length > 1 ? t.slice(0, -1).join(', ') + ' und ' + t[t.length - 1] : t[0] || 'nach Vereinbarung';
  }
  function panelZeiten(box) {
    box.appendChild(el('p', null, 'An diesen Tagen schlägt die Terminbuchung Termine vor. Urlaub und einzelne freie Tage trägst du im Admin-Kalender als Blocker ein.'));
    var az = JSON.parse(JSON.stringify(Z.angaben.arbeitszeiten)), zeilen = el('div'); box.appendChild(zeilen);
    var text = eingabe('So steht es auf der Website', Z.angaben.tourzeitenText, { mehrzeilig: 2, hinweis: 'Wird bei neuen Zeiten automatisch angepasst. Du kannst den Satzteil danach umformulieren, zum Beispiel „freitags ab 14 Uhr“.' });
    function speichere() { text.input.value = tourText(az); sichern(box, { angaben: { arbeitszeiten: az, tourzeitenText: text.input.value } }); }
    [1, 2, 3, 4, 5, 6, 0].forEach(function (d) {
      var z = el('div', 'ed-tag'), h = haken(TAGE[d], !!az[d]), von = el('input'), bis = el('input');
      von.type = bis.type = 'time'; von.value = az[d] ? az[d][0] : '09:00'; bis.value = az[d] ? az[d][1] : '18:00';
      von.setAttribute('aria-label', TAGE[d] + ' von'); bis.setAttribute('aria-label', TAGE[d] + ' bis');
      von.hidden = bis.hidden = !az[d];
      function lies() { if (h.input.checked) az[d] = [von.value, bis.value]; else delete az[d]; von.hidden = bis.hidden = !h.input.checked; speichere(); }
      [h.input, von, bis].forEach(function (i) { i.addEventListener('change', lies); });
      z.appendChild(h.feld); z.appendChild(von); z.appendChild(bis); zeilen.appendChild(z);
    });
    box.appendChild(text.feld);
    text.input.addEventListener('change', function () { sichern(box, { angaben: { tourzeitenText: text.input.value } }); });
    box.appendChild(el('h3', null, 'Terminbuchung'));
    var v = eingabe('Buchbar frühestens in … Tagen', Z.angaben.vorlaufTage, { modus: 'numeric' }), u = eingabe('Umkreis in Kilometern (Luftlinie)', Z.angaben.einsatzradiusKm, { modus: 'numeric' });
    box.appendChild(v.feld); box.appendChild(u.feld);
    v.input.addEventListener('change', function () { sichern(box, { angaben: { vorlaufTage: v.input.value } }); });
    u.input.addEventListener('change', function () { sichern(box, { angaben: { einsatzradiusKm: u.input.value } }); });
  }

  function panelKontakt(box) {
    box.appendChild(el('p', null, 'Gilt auf allen Seiten, auch im Impressum und in der Datenschutzerklärung. Terminanfragen gehen weiter an das bisherige Postfach.'));
    var F = {}; [['telefon', 'Telefon', 'tel'], ['email', 'E-Mail', 'email'], ['strasse', 'Straße und Hausnummer'], ['plz', 'PLZ'], ['ort', 'Ort']].forEach(function (x) {
      F[x[0]] = eingabe(x[1], Z.angaben.kontakt[x[0]], { typ: x[2] }); box.appendChild(F[x[0]].feld);
      F[x[0]].input.addEventListener('change', function () { var k = {}; Object.keys(F).forEach(function (n) { k[n] = F[n].input.value; }); sichern(box, { angaben: { kontakt: k } }); });
    });
    var o = eingabe('Einsatzgebiet, ein Ort pro Zeile', Z.angaben.orte.join('\n'), { mehrzeilig: 7, hinweis: 'Diese Orte lesen Google und KI-Suchen. Orte in den Texten auf der Seite änderst du direkt dort.' });
    box.appendChild(o.feld);
    o.input.addEventListener('change', function () { sichern(box, { angaben: { orte: o.input.value.split(/\n|,/) } }); });
  }

  function panelHinweis(box) {
    box.appendChild(el('p', null, 'Eine auffällige Zeile ganz oben auf der Website, zum Beispiel für Urlaub oder neue Termine.'));
    var h = Z.hinweis, an = haken('Hinweis anzeigen', h.aktiv), t = eingabe('Text', h.text, { mehrzeilig: 3 }), b = eingabe('Letzter Tag (freiwillig)', h.bis, { typ: 'date', hinweis: 'Danach verschwindet der Hinweis von allein.' });
    [an, t, b].forEach(function (x) { box.appendChild(x.feld); x.input.addEventListener('change', function () {
      if (x === t && !h.text && t.input.value.trim()) an.input.checked = true;
      sichern(box, { hinweis: { aktiv: an.input.checked, text: t.input.value, bis: b.input.value } }, function () { h = Z.hinweis; });
    }); });
  }

  function panelGoogle(box) {
    box.appendChild(el('p', null, 'Preise, Fragen, Kontakt und Zeiten gehen automatisch an Google und KI-Suchen. Hier legst du fest, wie die Seiten in der Google-Suche heißen.'));
    Z.seiten.filter(function (s) { return Z.seo[s.id]; }).forEach(function (s) {
      box.appendChild(el('h3', null, s.name));
      var g = el('div', 'ed-google'), ga = el('div', 'a', 'animaequi.de' + (s.id === 'index' ? '' : ' › ' + s.id)), gt = el('div', 't'), gb = el('div', 'b'); g.appendChild(ga); g.appendChild(gt); g.appendChild(gb); box.appendChild(g);
      var t = eingabe('Titel', Z.seo[s.id].titel), b = eingabe('Beschreibung', Z.seo[s.id].beschreibung, { mehrzeilig: 4 }), zt = el('p', 'ed-zahl'), zb = el('p', 'ed-zahl');
      t.feld.appendChild(zt); b.feld.appendChild(zb); box.appendChild(t.feld); box.appendChild(b.feld);
      function zaehle(p, n, von, bis) { var ok = n >= von && n <= bis; p.textContent = n + ' Zeichen, ' + (ok ? 'gut' : n < von ? 'etwas kurz (gut: ' + von + ' bis ' + bis + ')' : 'zu lang, Google kürzt (gut: ' + von + ' bis ' + bis + ')'); p.className = 'ed-zahl ' + (ok ? 'ok' : 'schlecht'); }
      function zeige() { gt.textContent = t.input.value; gb.textContent = b.input.value.length > 160 ? b.input.value.slice(0, 157) + ' …' : b.input.value; zaehle(zt, t.input.value.length, 25, 65); zaehle(zb, b.input.value.length, 70, 160); }
      [t, b].forEach(function (x) { x.input.addEventListener('input', zeige); x.input.addEventListener('change', function () { var d = {}; d[s.id] = { titel: t.input.value, beschreibung: b.input.value }; sichern(box, { seo: d }, function () { t.input.value = Z.seo[s.id].titel; b.input.value = Z.seo[s.id].beschreibung; zeige(); }); }); });
      zeige();
    });
  }

  function logText(v) { return 'Change-Log animaequi.de, ' + zeitDe(v.zeit) + ' Uhr\n' + v.aenderungen.map(function (a) { return '- ' + a; }).join('\n'); }
  function kopieren(text, b) {
    (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { b.textContent = 'Kopiert'; }, function () { b.textContent = 'Bitte von Hand markieren'; });
  }
  function panelVerlauf(box) {
    var e = el('div', 'ed-karte'); e.appendChild(el('strong', null, Z.geaendert ? 'Entwurf, noch nicht live' : 'Kein offener Entwurf'));
    if (Z.geaendert) {
      e.appendChild(liste(Z.aenderungen));
      e.appendChild(btn('Entwurf verwerfen', null, function () {
        zeigeDialog('Entwurf verwerfen?', [el('p', null, 'Die Seite im Editor sieht danach wieder aus wie die veröffentlichte Website. Mit „Rückgängig“ holst du den Entwurf zurück.')], [
          btn('Verwerfen', 'btn btn-dark', function () { dialog.close(); speichern().then(function () { return rufe(API.verwerfen); }).then(function (r) { if (r.ok) { seiteLaden(); panel('verlauf'); } }); }),
          btn('Abbrechen', 'btn btn-outline-dark', function () { dialog.close(); })]);
      }));
    }
    box.appendChild(e); box.appendChild(el('h3', null, 'Veröffentlicht'));
    var l = el('div'); l.appendChild(el('p', 'hint', 'Lädt …')); box.appendChild(l);
    API.versionen().then(function (r) {
      l.innerHTML = '';
      if (!r.ok || !r.versionen.length) { l.appendChild(el('p', 'hint', r.ok ? 'Noch nichts mit dem Editor veröffentlicht.' : fehlerText(r))); return; }
      r.versionen.forEach(function (v) {
        var k = el('div', 'ed-karte'); k.appendChild(el('strong', null, zeitDe(v.zeit) + ' Uhr')); k.appendChild(liste(v.aenderungen));
        var z = el('div', 'ed-zeile');
        z.appendChild(btn('In den Entwurf holen', null, function () { speichern().then(function () { return rufe(function (s) { return API.wiederherstellen(s, v.id); }); }).then(function (x) { if (x.ok) { seiteLaden('oben'); panel('verlauf'); } }); }));
        if (v.id !== '0') z.appendChild(btn('Change-Log kopieren', null, function () { kopieren(logText(v), this); }));
        k.appendChild(z); l.appendChild(k);
      });
    });
  }

  function zeigeVeraltet() {
    var b = $('veraltet'), v = Z.veraltet; b.hidden = !v.length; b.innerHTML = ''; if (!v.length) return;
    var x = v[0], name = Z.seiten.filter(function (s) { return s.id === x.seite; })[0].name;
    b.appendChild(el('p', null, name + ': Ein Update hat einen Ausgangstext erneuert, den du geändert hattest („' + x.text + '“). Welcher soll gelten?'));
    b.appendChild(btn('Meinen behalten', null, function () { aendern({ behalten: [x.key] }); }));
    b.appendChild(btn('Neuen übernehmen', null, function () { var d = {}; d[x.art] = {}; d[x.art][x.key] = null; aendern(d).then(function (r) { if (r.ok) seiteLaden(); }); }));
  }

  // ---------- Kopfzeile ----------
  $('seite').addEventListener('change', function () { seiteWechseln(this.value); });
  [['breit', false], ['handy', true]].forEach(function (x) { $(x[0]).addEventListener('click', function () {
    $('buehne').classList.toggle('schmal', x[1]); $('breit').setAttribute('aria-pressed', String(!x[1])); $('handy').setAttribute('aria-pressed', String(x[1]));
  }); });
  $('vorschau').addEventListener('click', function () { vorschau = !vorschau; this.setAttribute('aria-pressed', String(vorschau)); this.textContent = vorschau ? 'Bearbeiten' : 'Vorschau'; seiteLaden(); });
  $('rueck').addEventListener('click', function () {
    speichern().then(function () { return rufe(API.rueckgaengig); }).then(function (r) { if (r.ok) { seiteLaden(); if (offenesPanel) panel(offenesPanel); } });
  });
  $('live').addEventListener('click', function () {
    speichern().then(function (v) {
      if (hatOffene()) return; // Speichern hat nicht geklappt, Meldung steht schon da
      var inhalt = [el('p', null, 'Das ändert sich auf animaequi.de:'), liste(Z.aenderungen)];
      if (Z.warnungen.length) { var w = el('div', 'ed-warnung'); w.appendChild(el('strong', null, 'Bitte kurz prüfen')); w.appendChild(liste(Z.warnungen)); inhalt.push(w); }
      if (Z.aufbau) inhalt.push(el('p', 'hint', 'Die Website ist noch im Aufbau. Ohne Vorschau-Passwort sehen Besucher weiter nur die Aufbau-Seite. Preise und Zeiten gelten sofort in der Terminbuchung.'));
      var ja = btn('Jetzt veröffentlichen', 'btn btn-dark', function () {
        ja.disabled = true;
        rufe(API.veroeffentlichen).then(function (r) {
          if (!r.ok) { if (r.fehler !== 'konflikt') { ja.disabled = false; var e = dialog.querySelector('.error') || inhalt[0].parentNode.insertBefore(el('p', 'error'), inhalt[0]); e.textContent = fehlerText(r); } return; }
          API.laden().then(function (z) { if (z.ok) uebernehmen(z); if (offenesPanel) panel(offenesPanel); });
          var t = el('textarea'); t.readOnly = true; t.value = logText(r); t.setAttribute('aria-label', 'Change-Log');
          zeigeDialog('Deine Änderungen sind live', [t], [btn('Change-Log kopieren', 'btn btn-dark', function () { kopieren(t.value, this); }), btn('Fertig', 'btn btn-outline-dark', function () { dialog.close(); })]);
        });
      });
      zeigeDialog('Veröffentlichen?', inhalt, [ja, btn('Noch nicht', 'btn btn-outline-dark', function () { dialog.close(); })]);
    });
  });

  function hilfe() {
    zeigeDialog('So funktioniert der Editor', [liste([
      'Klicke auf einen gestrichelt umrandeten Text und schreib los. Gespeichert wird automatisch.',
      'Hinterlegte Wörter wie Preise, Zeiten und Telefon änderst du einmal in der Leiste oben. Sie ändern sich dann überall.',
      'An jedem Abschnitt findest du Knöpfe zum Verschieben, Ausblenden und für einen neuen Abschnitt darunter.',
      'Live geht alles erst mit „Veröffentlichen“. Unter „Verlauf“ kommst du jederzeit zu einer früheren Fassung zurück.'
    ])], [btn('Los geht’s', 'btn btn-dark', function () { dialog.close(); })]);
    try { localStorage.setItem('animaequi-editor-hilfe', '1'); } catch (e) {}
  }
  $('hilfe').addEventListener('click', hilfe);

  // Auf Handy und Tablet den Editor über der Bildschirmtastatur halten
  if (window.visualViewport) window.visualViewport.addEventListener('resize', function () { document.body.style.height = window.visualViewport.height + 'px'; window.scrollTo(0, 0); });

  start();
})();
