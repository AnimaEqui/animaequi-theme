// ============================================================
//  Formularfelder anzeigen und ausfüllen (Admin und Kundenbereich)
//  Aufbau und Werte kommen aus der Schnittstelle, siehe api/lib/formulare.php.
//
//  Felder.formular({ aufbau, werte, antwort, wer: 'team'|'kunde', ... }) → DOM-Element
//    Änderungen landen direkt in den übergebenen Objekten "werte" bzw. "antwort".
//    fotoUrl(id, klein), fotoHochladen(datei) → Promise<{ok, foto}>, vorhandeneFotos() → Promise<[foto]>,
//    vorschlaege() → Promise<[{text, info, eigene}]>, geaendert()
// ============================================================
(function () {
  var BILDER = (document.currentScript ? document.currentScript.src : 'js/felder.js').replace(/js\/felder\.js.*$/, 'assets/img/formulare/');
  var STUFEN = ['gar nicht', 'etwas', 'gut', 'sehr gut'];
  var NS = 'http://www.w3.org/2000/svg';
  var FARBEN = { dunkel: '#2a2119', rot: '#b3261e', blau: '#1f4e8c' };
  var zaehler = 0;

  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text != null) x.textContent = text; return x; }
  function btn(text, cls, fn, label) { var b = el('button', 'btn btn-sm ' + (cls || 'btn-outline-dark'), text); b.type = 'button'; if (label) b.setAttribute('aria-label', label); b.addEventListener('click', fn); return b; }
  function svg(tag, attr) { var x = document.createElementNS(NS, tag); Object.keys(attr || {}).forEach(function (k) { x.setAttribute(k, attr[k]); }); return x; }
  function neueId() { return 'f' + Math.random().toString(36).slice(2, 12); }
  function leer(w) { return w == null || w === '' || w === false || (Array.isArray(w) && !w.length); }
  function datumDe(iso) { var m = /^(\d{4})-(\d\d)-(\d\d)/.exec(iso || ''); return m ? m[3] + '.' + m[2] + '.' + m[1] : (iso || ''); }
  function heute() { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  function waechst(t) { function f() { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; } t.addEventListener('input', f); setTimeout(f, 0); }

  // ---------- Einfache Eingaben ----------
  // Gibt ein beschriftetes Feld zurück; setzen(wert) wird bei jeder Eingabe aufgerufen
  function eingabe(typ, label, wert, setzen) {
    var id = 'feld-' + (++zaehler), box, i;
    if (typ === 'haken') {
      box = el('label', 'check feld-haken'); i = el('input'); i.type = 'checkbox'; i.checked = !!wert;
      i.addEventListener('change', function () { setzen(i.checked); });
      box.appendChild(i); box.appendChild(document.createTextNode(' ' + label));
      return box;
    }
    box = el('div', 'field');
    var l = el('label', null, label || 'Eintrag'); l.htmlFor = id;
    if (typ === 'langtext') { i = el('textarea'); i.rows = 2; waechst(i); }
    else { i = el('input'); i.type = typ === 'datum' ? 'date' : 'text'; if (typ === 'zahl') i.inputMode = 'decimal'; }
    i.id = id; i.value = wert || '';
    i.addEventListener(typ === 'datum' ? 'change' : 'input', function () { setzen(i.value); });
    box.appendChild(l); box.appendChild(i);
    return box;
  }
  function gruppe(label) { var f = el('fieldset', 'feld-gruppe'); if (label) f.appendChild(el('legend', null, label)); return f; }

  function auswahl(optionen, mehrfach, wert, setzen, label) {
    var box = gruppe(label), chips = el('div', 'chips'); box.appendChild(chips);
    var gewaehlt = mehrfach ? (wert || []).slice() : (wert ? [wert] : []);
    optionen.forEach(function (o) {
      var b = el('button', 'chip', o); b.type = 'button'; b.setAttribute('aria-pressed', gewaehlt.indexOf(o) !== -1 ? 'true' : 'false');
      b.addEventListener('click', function () {
        var an = gewaehlt.indexOf(o) !== -1;
        if (mehrfach) { if (an) gewaehlt.splice(gewaehlt.indexOf(o), 1); else gewaehlt.push(o); }
        else gewaehlt = an ? [] : [o];
        Array.prototype.forEach.call(chips.children, function (c) { c.setAttribute('aria-pressed', gewaehlt.indexOf(c.textContent) !== -1 ? 'true' : 'false'); });
        setzen(mehrfach ? gewaehlt.slice() : (gewaehlt[0] || ''));
      });
      chips.appendChild(b);
    });
    return box;
  }

  // ---------- Tabelle ----------
  function tabelle(f, zeilen, setzen) {
    zeilen = (zeilen || []).map(function (z) { return Array.isArray(z) ? {} : z; }); // leere Zeilen kommen als [] an
    var box = gruppe(f.label), liste = el('div', 'tab-zeilen'); box.appendChild(liste);
    while (zeilen.length < (f.zeilen || 1)) zeilen.push({});
    function melden() { setzen(zeilen); }
    function zeigen() {
      liste.innerHTML = '';
      zeilen.forEach(function (z, n) {
        var karte = el('fieldset', 'tab-zeile'); var kopf = el('legend', null, f.zeilenname + ' ' + (n + 1)); karte.appendChild(kopf);
        f.spalten.forEach(function (c) {
          var e = eingabe(c.typ === 'text' ? 'langtext' : c.typ, c.label, z[c.id], function (w) { z[c.id] = w; melden(); });
          if (c.typ === 'text') { e.classList.add('breit'); e.querySelector('textarea').rows = 1; }
          karte.appendChild(e);
        });
        if (zeilen.length > 1) {
          var weg = btn('Entfernen', 'btn-link', function () {
            if (Object.keys(z).some(function (k) { return !leer(z[k]); }) && weg.dataset.sicher !== '1') { weg.dataset.sicher = '1'; weg.textContent = 'Wirklich entfernen?'; return; }
            zeilen.splice(n, 1); melden(); zeigen();
          }, f.zeilenname + ' ' + (n + 1) + ' entfernen');
          karte.appendChild(weg);
        }
        liste.appendChild(karte);
      });
    }
    zeigen();
    box.appendChild(btn(f.zeilenname + ' hinzufügen', null, function () {
      zeilen.push({}); zeigen();
      var i = liste.lastChild.querySelector('input,textarea'); if (i) i.focus();
    }));
    return box;
  }
  function tabelleLesen(f, zeilen) {
    var liste = el('div', 'tab-zeilen');
    (zeilen || []).forEach(function (z, n) {
      if (!f.spalten.some(function (c) { return !leer(z[c.id]); })) return;
      var karte = el('div', 'tab-zeile lesen'); karte.appendChild(el('p', 'tab-nr', f.zeilenname + ' ' + (n + 1)));
      var dl = el('dl');
      var haken = f.spalten.filter(function (c) { return c.typ === 'haken' && z[c.id]; }).map(function (c) { return c.label; });
      f.spalten.forEach(function (c) {
        if (c.typ === 'haken' || leer(z[c.id])) return;
        dl.appendChild(el('dt', null, c.label)); dl.appendChild(el('dd', null, c.typ === 'datum' ? datumDe(z[c.id]) : z[c.id]));
      });
      if (haken.length) { dl.appendChild(el('dt', null, 'Angewendet')); dl.appendChild(el('dd', null, haken.join(', '))); }
      karte.appendChild(dl); liste.appendChild(karte);
    });
    return liste;
  }

  // ---------- Aufgaben (To-do-Liste) ----------
  function aufgabenAusfuellen(f, liste, setzen, o) {
    liste = liste || [];
    var box = gruppe(f.label), ul = el('div', 'tab-zeilen'); box.appendChild(ul);
    function melden() { setzen(liste.filter(function (a) { return (a.text || '').trim(); })); }
    function zeigen() {
      ul.innerHTML = '';
      liste.forEach(function (a, n) {
        var karte = el('fieldset', 'tab-zeile'); karte.appendChild(el('legend', null, 'Aufgabe ' + (n + 1)));
        var t = eingabe('langtext', 'Was ist zu tun?', a.text, function (w) { a.text = w; melden(); }); t.classList.add('breit'); karte.appendChild(t);
        var i = eingabe('langtext', 'Wie oft, wie lange, worauf achten?', a.info, function (w) { a.info = w; melden(); }); i.classList.add('breit'); karte.appendChild(i);
        var akt = el('div', 'datei-aktionen breit');
        if (n) akt.appendChild(btn('↑', null, function () { liste.splice(n - 1, 0, liste.splice(n, 1)[0]); melden(); zeigen(); }, 'Aufgabe ' + (n + 1) + ' nach oben'));
        if (n < liste.length - 1) akt.appendChild(btn('↓', null, function () { liste.splice(n + 1, 0, liste.splice(n, 1)[0]); melden(); zeigen(); }, 'Aufgabe ' + (n + 1) + ' nach unten'));
        akt.appendChild(btn('Entfernen', 'btn-link', function () { liste.splice(n, 1); melden(); zeigen(); }, 'Aufgabe ' + (n + 1) + ' entfernen'));
        karte.appendChild(akt); ul.appendChild(karte);
      });
    }
    function dazu(t, info) { liste.push({ id: neueId(), text: t, info: info || '' }); melden(); zeigen(); }
    var akt = el('div', 'datei-aktionen');
    akt.appendChild(btn('Eigene Aufgabe', null, function () { dazu('', ''); ul.lastChild.querySelector('textarea').focus(); }));
    box.appendChild(akt);
    if (o.vorschlaege) o.vorschlaege().then(function (v) {
      if (!v.length) { box.appendChild(el('p', 'hint', 'Vorschläge erscheinen hier, sobald du die ersten Aufgaben vergeben hast.')); return; }
      var vb = el('div', 'vorschlaege'); vb.appendChild(el('p', 'hint', 'Vorschläge aus früheren Listen, zum Übernehmen antippen:'));
      var chips = el('div', 'chips'); vb.appendChild(chips);
      v.slice(0, 40).forEach(function (x) {
        var b = el('button', 'chip', '+ ' + x.text); b.type = 'button';
        b.addEventListener('click', function () { dazu(x.text, x.info); b.remove(); });
        chips.appendChild(b);
      });
      box.appendChild(vb);
    });
    if (!liste.length) liste.push({ id: neueId(), text: '', info: '' });
    zeigen();
    return box;
  }
  // rueck: Rückmeldung je Aufgabe. bearbeiten = Kunde füllt aus, sonst nur anzeigen
  function aufgabenRueckmeldung(f, liste, rueck, bearbeiten, setzen) {
    var box = gruppe(f.label), ul = el('ul', 'aufgaben'); box.appendChild(ul);
    (liste || []).forEach(function (a) {
      var r = rueck[a.id] || {}, li = el('li', 'aufgabe');
      if (bearbeiten) {
        rueck[a.id] = r;
        var h = eingabe('haken', a.text, r.erledigt, function (w) { r.erledigt = w; setzen(rueck); }); h.classList.add('aufgabe-titel'); li.appendChild(h);
        if (a.info) li.appendChild(el('p', 'feld-text', a.info));
        li.appendChild(auswahl(STUFEN, false, r.stufe, function (w) { r.stufe = w; setzen(rueck); }, 'Wie gut hat es geklappt?'));
        li.appendChild(eingabe('langtext', 'Möchtest du etwas dazu sagen?', r.text, function (w) { r.text = w; setzen(rueck); }));
      } else {
        li.appendChild(el('p', 'aufgabe-titel', (r.erledigt ? '✓ ' : '') + a.text));
        if (a.info) li.appendChild(el('p', 'feld-text', a.info));
        var t = [r.erledigt ? 'erledigt' : '', r.stufe ? 'geklappt: ' + r.stufe : '', r.text || ''].filter(Boolean).join(' · ');
        if (t) li.appendChild(el('p', 'aufgabe-rueck', 'Rückmeldung: ' + t));
      }
      ul.appendChild(li);
    });
    return box;
  }

  // ---------- Zeichnung und Unterschrift ----------
  function zeichnung(f, wert, setzen) {
    var unterschrift = f.typ === 'unterschrift', lesen = !setzen;
    var B = unterschrift ? 900 : f.grund === 'leer' ? 900 : 1047, H = unterschrift ? 300 : f.grund === 'leer' ? 600 : 756;
    var w = { striche: ((wert && wert.striche) || []).slice(), marken: ((wert && wert.marken) || []).slice() };
    var folge = []; // Reihenfolge für „Rückgängig“
    var modus = unterschrift ? 'stift' : 'punkt', nummer = '1', farbe = unterschrift ? 'dunkel' : 'rot';
    var box = gruppe(f.label), s = svg('svg', { viewBox: '0 0 ' + B + ' ' + H, 'class': 'zeichnung' + (unterschrift ? ' unterschrift' : ''), role: 'img', 'aria-label': f.label || 'Zeichnung' });
    if (!unterschrift && f.grund && f.grund !== 'leer') s.appendChild(svg('image', { href: BILDER + f.grund + '.jpg', width: B, height: H }));
    var ebene = svg('g'); s.appendChild(ebene);
    function pfad(st) { return st.punkte.map(function (p, i) { return (i ? 'L' : 'M') + (p[0] * B).toFixed(1) + ' ' + (p[1] * H).toFixed(1); }).join('') + (st.punkte.length === 1 ? 'l.1 0' : ''); }
    function strich(st) { return svg('path', { d: pfad(st), fill: 'none', stroke: FARBEN[st.farbe] || FARBEN.dunkel, 'stroke-width': unterschrift ? 5 : 7, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }); }
    function malen() {
      ebene.textContent = '';
      w.striche.forEach(function (st) { ebene.appendChild(strich(st)); });
      w.marken.forEach(function (m) {
        var g = svg('g', { transform: 'translate(' + m.x * B + ' ' + m.y * H + ')' });
        g.appendChild(svg('circle', { r: 30, fill: '#8a2f14', stroke: '#fff', 'stroke-width': 5 }));
        var t = svg('text', { 'text-anchor': 'middle', y: 12, fill: '#fff', 'font-size': 36, 'font-weight': 600 }); t.textContent = m.text; g.appendChild(t);
        ebene.appendChild(g);
      });
    }
    function melden() { setzen(w.striche.length || w.marken.length ? w : null); }
    function ort(e) { var r = s.getBoundingClientRect(); return [Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)), Math.max(0, Math.min(1, (e.clientY - r.top) / r.height))].map(function (x) { return Math.round(x * 1e4) / 1e4; }); }
    malen(); box.appendChild(s);
    if (lesen) return box;

    s.classList.add('aktiv');
    var laufend = null, linie = null;
    s.addEventListener('pointerdown', function (e) {
      if (modus !== 'stift' || laufend || (e.pointerType === 'mouse' && e.button)) return;
      e.preventDefault(); s.setPointerCapture(e.pointerId);
      laufend = { id: e.pointerId, farbe: farbe, punkte: [ort(e)] }; linie = strich(laufend); ebene.appendChild(linie);
    });
    s.addEventListener('pointermove', function (e) {
      if (!laufend || e.pointerId !== laufend.id || laufend.punkte.length >= 800) return;
      var p = ort(e), l = laufend.punkte[laufend.punkte.length - 1];
      if (Math.abs(p[0] - l[0]) + Math.abs(p[1] - l[1]) < .003) return;
      laufend.punkte.push(p); linie.setAttribute('d', pfad(laufend));
    });
    function ende(e) {
      if (!laufend || e.pointerId !== laufend.id) return;
      w.striche.push({ farbe: laufend.farbe, punkte: laufend.punkte }); folge.push('striche'); laufend = null; malen(); melden();
    }
    s.addEventListener('pointerup', ende); s.addEventListener('pointercancel', ende);
    s.addEventListener('click', function (e) {
      if (modus !== 'punkt') return;
      var p = ort(e); w.marken.push({ x: p[0], y: p[1], text: nummer }); folge.push('marken'); malen(); melden();
    });

    var leiste = el('div', 'zeichen-leiste');
    if (!unterschrift) {
      var sel = el('select'); sel.setAttribute('aria-label', 'Nummer oder Stift');
      for (var n = 1; n <= 12; n++) { var op = el('option', null, 'Punkt ' + n + ' setzen'); op.value = n; sel.appendChild(op); }
      [['rot', 'Rot zeichnen'], ['blau', 'Blau zeichnen'], ['dunkel', 'Schwarz zeichnen']].forEach(function (x) { var op = el('option', null, x[1]); op.value = x[0]; sel.appendChild(op); });
      sel.addEventListener('change', function () { var stift = !!FARBEN[sel.value]; modus = stift ? 'stift' : 'punkt'; if (stift) farbe = sel.value; else nummer = sel.value; s.classList.toggle('stift', stift); });
      leiste.appendChild(sel);
    } else s.classList.add('stift');
    leiste.appendChild(btn('Rückgängig', null, function () {
      var art = folge.pop() || (w.marken.length ? 'marken' : 'striche'); w[art].pop(); malen(); melden();
    }));
    var alles = btn('Leeren', 'btn-link', function () { w.striche = []; w.marken = []; folge = []; malen(); melden(); }); leiste.appendChild(alles);
    box.appendChild(leiste);
    return box;
  }

  // ---------- Fotos ----------
  // Vor dem Hochladen auf dem Gerät verkleinern (spart mobiles Datenvolumen, wandelt HEIC auf dem iPhone in JPEG um)
  function verkleinern(datei) {
    if (!window.createImageBitmap) return Promise.resolve(datei);
    return createImageBitmap(datei, { imageOrientation: 'from-image' }).then(function (b) {
      var f = Math.min(1, 2000 / Math.max(b.width, b.height)), c = document.createElement('canvas');
      c.width = Math.round(b.width * f); c.height = Math.round(b.height * f);
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(b, 0, 0, c.width, c.height);
      return new Promise(function (ok) { c.toBlob(function (bl) { ok(bl ? new File([bl], 'foto.jpg', { type: 'image/jpeg' }) : datei); }, 'image/jpeg', .85); });
    }).catch(function () { return datei; });
  }
  // Zwei Knöpfe: Kamera und Galerie. hochladen(datei) → Promise<{ok}>, fertig() nach dem letzten Bild
  function fotoKnoepfe(hochladen, fertig) {
    var box = el('div', 'foto-knoepfe'), note = el('p', 'hint'); note.setAttribute('role', 'status');
    function wahl(text, kamera) {
      var l = el('label', 'btn btn-sm ' + (kamera ? 'btn-dark' : 'btn-outline-dark') + ' datei-knopf', text), i = el('input'); i.type = 'file'; i.accept = 'image/*';
      if (kamera) i.setAttribute('capture', 'environment'); else i.multiple = true;
      i.addEventListener('change', function () {
        var dateien = Array.prototype.slice.call(i.files), fehler = 0; i.value = '';
        if (!dateien.length) return;
        dateien.reduce(function (p, d, n) {
          return p.then(function () { note.textContent = 'Foto ' + (n + 1) + ' von ' + dateien.length + ' wird hochgeladen …'; return verkleinern(d).then(hochladen).then(function (r) { if (!r.ok) fehler = r.fehler || 'server'; }); });
        }, Promise.resolve()).then(function () {
          note.textContent = !fehler ? '' : fehler === 'bildart' ? 'Dieses Bildformat geht nicht. Bitte JPG, PNG oder WebP nehmen.' : fehler === 'zu_gross' ? 'Das Bild ist zu groß.' : fehler === 'netz' ? 'Keine Verbindung. Bitte versuch es noch einmal.' : 'Das Hochladen hat nicht geklappt.';
          if (fertig) fertig();
        });
      });
      l.appendChild(i); return l;
    }
    var akt = el('div', 'datei-aktionen'); akt.appendChild(wahl('Foto aufnehmen', true)); akt.appendChild(wahl('Aus Galerie wählen', false)); box.appendChild(akt); box.appendChild(note);
    return box;
  }
  function fotoBild(id, o, titel) {
    var a = el('a', 'foto-bild'); a.href = o.fotoUrl(id, false); a.target = '_blank'; a.rel = 'noopener';
    var i = el('img'); i.loading = 'lazy'; i.src = o.fotoUrl(id, true); i.alt = titel || 'Foto';
    a.appendChild(i); return a;
  }
  function fotos(f, ids, setzen, o) {
    ids = (ids || []).slice();
    var box = gruppe(f.label), grid = el('div', 'foto-grid'); box.appendChild(grid);
    function zeigen() {
      grid.innerHTML = '';
      ids.forEach(function (id) {
        var k = el('div', 'foto'); k.appendChild(fotoBild(id, o));
        if (setzen) k.appendChild(btn('Entfernen', 'btn-link', function () { ids.splice(ids.indexOf(id), 1); setzen(ids.slice()); zeigen(); }, 'Foto aus dem Formular entfernen'));
        grid.appendChild(k);
      });
    }
    zeigen();
    if (!setzen) return box;
    box.appendChild(fotoKnoepfe(function (d) { return o.fotoHochladen(d).then(function (r) { if (r.ok) { ids.push(r.foto.id); setzen(ids.slice()); zeigen(); } return r; }); }));
    if (o.vorhandeneFotos) {
      var wahl = el('div', 'foto-grid'); wahl.hidden = true;
      box.appendChild(btn('Schon hochgeladene wählen', 'btn-link', function () {
        wahl.hidden = !wahl.hidden; if (wahl.hidden) return;
        o.vorhandeneFotos().then(function (alle) {
          wahl.innerHTML = ''; alle = alle.filter(function (x) { return ids.indexOf(x.id) === -1; });
          if (!alle.length) wahl.appendChild(el('p', 'hint', 'Keine weiteren Fotos vorhanden.'));
          alle.forEach(function (x) {
            var b = el('button', 'foto-bild'); b.type = 'button'; var i = el('img'); i.src = o.fotoUrl(x.id, true); i.alt = x.titel || 'Foto hinzufügen'; b.appendChild(i);
            b.addEventListener('click', function () { ids.push(x.id); setzen(ids.slice()); zeigen(); b.remove(); }); wahl.appendChild(b);
          });
        });
      }));
      box.appendChild(wahl);
    }
    return box;
  }

  // ---------- Ganzes Formular ----------
  function lesen(f, w, o) {
    if (f.typ === 'info') return el('p', 'feld-text', f.label);
    if (f.typ === 'zeichnung' || f.typ === 'unterschrift') return zeichnung(f, w, null);
    if (f.typ === 'foto') return fotos(f, w, null, o);
    var box = el('div', 'feld-lesen'); if (f.label && f.typ !== 'haken') box.appendChild(el('p', 'feld-label', f.label));
    if (f.typ === 'tabelle') box.appendChild(tabelleLesen(f, w));
    else box.appendChild(el('p', 'feld-text', f.typ === 'haken' ? '✓ ' + f.label : f.typ === 'datum' ? datumDe(w) : Array.isArray(w) ? w.join(', ') : w));
    return box;
  }
  function ausfuellen(f, w, setzen, o) {
    switch (f.typ) {
      case 'info': return el('p', 'feld-text', f.label);
      case 'auswahl': case 'mehrfach': return auswahl(f.optionen || [], f.typ === 'mehrfach', w, setzen, f.label);
      case 'tabelle': return tabelle(f, w, setzen);
      case 'aufgaben': return aufgabenAusfuellen(f, w, setzen, o);
      case 'zeichnung': case 'unterschrift': return zeichnung(f, w, setzen);
      case 'foto': return fotos(f, w, setzen, o);
      default: return eingabe(f.typ, f.label, w, setzen);
    }
  }

  function formular(o) {
    var box = el('div', 'formular'); o.geaendert = o.geaendert || function () {};
    o.aufbau.abschnitte.forEach(function (s) {
      var dran = s.wer === o.wer, daten = s.wer === 'kunde' ? o.antwort : o.werte;
      var sek = el('section', 'formular-abschnitt' + (s.intern ? ' intern' : '') + (s.wer === 'kunde' ? ' nachfrage' : ''));
      var h = el('h3', null, s.titel); if (s.intern) h.appendChild(el('span', 'badge', 'Nur intern')); if (s.wer === 'kunde' && o.wer === 'team') h.appendChild(el('span', 'badge badge-wait', 'Füllt der Kunde aus'));
      sek.appendChild(h);
      if (s.hinweis) sek.appendChild(el('p', 'hint', s.hinweis));
      var gezeigt = 0;
      s.felder.forEach(function (f) {
        function setzen(w) { if (leer(w)) delete daten[f.id]; else daten[f.id] = w; o.geaendert(); }
        if (f.typ === 'aufgaben' && o.wer === 'kunde') {
          sek.appendChild(aufgabenRueckmeldung(f, o.werte[f.id], o.antwort[f.id] || {}, true, function (r) { o.antwort[f.id] = r; o.geaendert(); })); gezeigt++; return;
        }
        if (dran) {
          sek.appendChild(ausfuellen(f, daten[f.id], setzen, o)); gezeigt++;
          if (f.typ === 'aufgaben' && o.antwort && o.antwort[f.id]) sek.appendChild(aufgabenRueckmeldung({ label: 'Rückmeldung des Kunden' }, (o.werte[f.id] || []).filter(function (a) { return o.antwort[f.id][a.id]; }), o.antwort[f.id], false));
          return;
        }
        if (f.typ !== 'info' && leer(daten[f.id])) return;
        sek.appendChild(lesen(f, daten[f.id], o)); gezeigt++;
      });
      if (!gezeigt) sek.appendChild(el('p', 'hint', 'Noch keine Antwort.'));
      box.appendChild(sek);
    });
    return box;
  }

  // ---------- Dateien öffnen, laden, drucken ----------
  // In der iPhone-App vom Home-Bildschirm gibt es keine Browser-Tabs mit Anmeldung. Dort läuft alles über das
  // Teilen-Menü (Sichern, Drucken, Weitergeben). Sonst öffnet sich die Datei in einem neuen Tab.
  function iosApp() { return navigator.standalone === true; }
  function dateiKnopf(text, cls, url, name, laden, label) {
    if (!iosApp()) {
      var a = el('a', 'btn btn-sm ' + cls, text); a.href = url; if (label) a.setAttribute('aria-label', label);
      if (laden) a.setAttribute('download', name); else { a.target = '_blank'; a.rel = 'noopener'; }
      return a;
    }
    var bereit = null;
    var b = btn(text, cls, function () {
      function teilen() { return navigator.share({ files: [bereit] }).then(function () { b.textContent = text; }, function (e) { b.textContent = e && e.name === 'NotAllowedError' ? 'Jetzt öffnen' : text; }); }
      if (bereit) { teilen(); return; }
      b.disabled = true; b.textContent = 'Wird geladen …';
      fetch(url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw r; return r.blob(); }).then(function (bl) {
        bereit = new File([bl], name, { type: bl.type }); b.disabled = false; teilen();
      }).catch(function () { b.disabled = false; b.textContent = 'Nochmal versuchen'; });
    }, label);
    return b;
  }
  function pdfKnoepfe(url, name) {
    var box = el('div', 'datei-aktionen'), ansehen = url + (url.indexOf('?') === -1 ? '?' : '&') + 'anzeigen=1';
    if (iosApp()) { box.appendChild(dateiKnopf('PDF sichern oder drucken', 'btn-dark', ansehen, name)); return box; }
    box.appendChild(dateiKnopf('PDF herunterladen', 'btn-dark', url, name, true));
    if (window.matchMedia && matchMedia('(pointer:fine)').matches) {
      box.appendChild(btn('Drucken', null, function () {
        var alt = document.getElementById('druck-rahmen'); if (alt) alt.remove();
        var r = el('iframe', 'sr-only'); r.id = 'druck-rahmen'; r.title = 'Druckansicht'; r.src = ansehen;
        r.addEventListener('load', function () { try { r.contentWindow.focus(); r.contentWindow.print(); } catch (e) { window.open(ansehen, '_blank'); } });
        document.body.appendChild(r);
      }));
    } else box.appendChild(dateiKnopf('PDF öffnen und drucken', 'btn-outline-dark', ansehen, name));
    return box;
  }

  window.Felder = { el: el, btn: btn, neueId: neueId, leer: leer, datum: datumDe, heute: heute, eingabe: eingabe, formular: formular, fotoKnoepfe: fotoKnoepfe, fotoBild: fotoBild, dateiKnopf: dateiKnopf, pdfKnoepfe: pdfKnoepfe };
})();
