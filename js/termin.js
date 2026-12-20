// Oberfläche der Seite "Termin buchen" – nutzt ausschließlich window.TerminAPI
(function () {
  var API = window.TerminAPI;
  var $ = function (id) { return document.getElementById(id); };
  var dialog = $('plz-dialog');
  var C = window.BUCHUNG_CONFIG;
  var E = window.TerminEngine;
  // gewaehlt: IDs aller gewählten Leistungsmodule (frei kombinierbar)
  var state = { plz: '', gewaehlt: [], leistungen: [], auswahl: null, fahrtkosten: null };
  function euro(x) { return x.toFixed(2).replace('.', ',').replace(',00', '') + ' €'; }
  function dauerText(min) {
    var h = Math.floor(min / 60), m = min % 60;
    return 'ca. ' + (h ? h + ' Std.' + (m ? ' ' : '') : '') + (m || !h ? m + ' Min.' : '');
  }
  // Preis und Dauer der aktuellen Auswahl (Summe aller Module, gleiche Regeln wie auf dem Server)
  function wahl() { return E.auswahl(state.gewaehlt); }
  function nameVon(id) { var l = state.leistungen.filter(function (x) { return x.id === id; })[0]; return l ? l.name : id; }
  // Ist ein Modul mit Bedingung (nurMit) gerade wählbar?
  function waehlbar(l) { return !(l.nurMit && l.nurMit.length) || l.nurMit.some(function (id) { return state.gewaehlt.indexOf(id) >= 0; }); }

  var WT = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
  var MON = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
  function datumText(iso) {
    var p = iso.split('-'), d = new Date(+p[0], +p[1] - 1, +p[2]);
    return WT[d.getDay()] + ', ' + d.getDate() + '. ' + MON[d.getMonth()];
  }

  // ----- Popup -----
  function renderChips(fokusId) {
    var box = $('service-chips'); box.innerHTML = '';
    // Module, deren Voraussetzung weggefallen ist, wieder abwählen
    state.gewaehlt = state.gewaehlt.filter(function (id) { var l = state.leistungen.filter(function (x) { return x.id === id; })[0]; return l && waehlbar(l); });
    var hinweise = [];
    state.leistungen.forEach(function (l) {
      var b = document.createElement('button'), an = state.gewaehlt.indexOf(l.id) >= 0, geht = waehlbar(l);
      b.type = 'button'; b.className = 'chip'; b.id = 'chip-' + l.id;
      b.textContent = l.name + (l.preis != null ? ' · ' + euro(l.preis) : '');
      b.setAttribute('aria-pressed', an ? 'true' : 'false');
      if (!geht) {
        b.setAttribute('aria-disabled', 'true');
        hinweise.push(l.name + ': nur zusammen mit ' + l.nurMit.map(nameVon).join(' oder ') + ' buchbar.');
      }
      b.addEventListener('click', function () {
        if (!waehlbar(l)) return;
        var i = state.gewaehlt.indexOf(l.id);
        if (i >= 0) state.gewaehlt.splice(i, 1); else state.gewaehlt.push(l.id);
        renderChips(l.id);
      });
      box.appendChild(b);
    });
    var h = $('extras-box'); h.textContent = hinweise.join(' '); h.hidden = !hinweise.length;
    var w = wahl(), sum = $('auswahl-summe');
    sum.textContent = w.fehler ? 'Bitte wähle mindestens eine Leistung.'
      : (w.leistungen.length > 1 ? w.leistungen.length + ' Leistungen zusammen: ' : '') + euro(w.preis) + ' · Dauer ' + dauerText(w.dauer) + ' (zzgl. Anfahrt)';
    if (fokusId && $('chip-' + fokusId)) $('chip-' + fokusId).focus();
  }

  // ----- Zahlungsart -----
  function zahlungsart() {
    var r = document.querySelector('input[name="zahlungsart"]:checked');
    return r ? (C.zahlungsarten || []).filter(function (z) { return z.id === r.value; })[0] || null : null;
  }
  function renderZahlungsarten() {
    var box = $('zahlung-box'); box.innerHTML = '';
    (C.zahlungsarten || []).forEach(function (z) {
      var lab = document.createElement('label'); lab.className = 'check';
      var rb = document.createElement('input'); rb.type = 'radio'; rb.name = 'zahlungsart'; rb.value = z.id; rb.required = true;
      rb.addEventListener('change', preisbox);
      lab.appendChild(rb);
      lab.appendChild(document.createTextNode(' ' + z.name + (z.aufschlag ? ' (zzgl. ' + euro(z.aufschlag) + ')' : '')));
      box.appendChild(lab);
    });
  }

  // Preisberechnung: alle gewählten Leistungen + Fahrtkosten + Zuschlag der Zahlungsart.
  // Bei einem vorgeschlagenen Termin entfallen die Kilometerkosten (fahrtkosten.entfaelltBeiVorschlag).
  function berechne(sonder) {
    var w = wahl(), fk = state.fahrtkosten, F = C.fahrtkosten || {};
    var r = { zeilen: [], summe: 0, offen: false, ersparnis: 0, dauer: w.dauer || 0 };
    (w.leistungen || []).forEach(function (l) {
      if (l.preis != null) { r.zeilen.push([l.name, euro(l.preis)]); r.summe += l.preis; } else { r.zeilen.push([l.name, 'auf Anfrage']); r.offen = true; }
    });
    if (fk) {
      var label = 'Anfahrt (ca. ' + fk.km + ' km Fahrstrecke, ' + (F.freiKm || 0) + ' km frei)';
      if (!fk.euro) r.zeilen.push([label, 'kostenfrei']);
      else if (!sonder && F.entfaelltBeiVorschlag) { r.zeilen.push([label, 'entfällt']); r.ersparnis = fk.euro; }
      else { r.zeilen.push([label, euro(fk.euro)]); r.summe += fk.euro; }
    }
    var za = zahlungsart();
    if (za && za.aufschlag) { r.zeilen.push(['Zuschlag ' + za.name, euro(za.aufschlag)]); r.summe += za.aufschlag; }
    return r;
  }

  function preisbox() {
    var r = berechne(state.sonder), box = $('price-box');
    box.innerHTML = '';
    var dl = document.createElement('dl');
    r.zeilen.forEach(function (z) {
      var dt = document.createElement('dt'); dt.textContent = z[0];
      var dd = document.createElement('dd'); dd.textContent = z[1];
      if (z[1] === 'entfällt') { dd.className = 'free'; dd.textContent = ''; var s = document.createElement('s'); s.textContent = euro(r.ersparnis); dd.appendChild(s); dd.appendChild(document.createTextNode(' entfällt')); }
      dl.appendChild(dt); dl.appendChild(dd);
    });
    var dt = document.createElement('dt'); dt.className = 'sum'; dt.textContent = 'Gesamt';
    var dd = document.createElement('dd'); dd.className = 'sum'; dd.textContent = euro(r.summe);
    dl.appendChild(dt); dl.appendChild(dd);
    dt = document.createElement('dt'); dt.textContent = 'Voraussichtliche Dauer';
    dd = document.createElement('dd'); dd.textContent = dauerText(r.dauer);
    dl.appendChild(dt); dl.appendChild(dd);
    box.appendChild(dl);
    var p = document.createElement('p'); p.className = 'hint';
    p.textContent = (r.ersparnis ? 'Du sparst ' + euro(r.ersparnis) + ' Fahrtkosten, weil du einen vorgeschlagenen Tourtermin wählst. ' :
      '') +
      (zahlungsart() ? 'Zahlungsart: ' + zahlungsart().name + '.' : 'Die Zahlungsart wählst du unten im Formular.');
    box.appendChild(p);
    box.hidden = false;
  }


  function oeffnen() {
    $('plz').value = state.plz; $('plz-error').hidden = true;
    if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
    $('plz').focus();
  }
  function schliessen() { if (dialog.open) dialog.close(); }

  $('plz-cancel').addEventListener('click', schliessen);
  $('open-plz').addEventListener('click', oeffnen);
  $('change-plz').addEventListener('click', oeffnen);
  $('plz').addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 5); });

  $('plz-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var plz = $('plz').value.trim();
    if (!/^\d{5}$/.test(plz)) { zeigeDialogFehler('Bitte gib eine fünfstellige Postleitzahl ein.'); return; }
    if (wahl().fehler) { zeigeDialogFehler('Bitte wähle mindestens eine Leistung.'); return; }
    API.vorschlaege(plz, state.gewaehlt).then(function (r) {
      if (!r.ok && r.fehler === 'leistungen') { zeigeDialogFehler('Diese Kombination lässt sich so nicht buchen. Bitte prüfe deine Auswahl.'); return; }
      if (!r.ok && (r.fehler === 'netz' || r.fehler === 'server')) { zeigeDialogFehler('Die Terminsuche ist gerade nicht erreichbar. Bitte versuch es später noch einmal.'); return; }
      if (!r.ok && r.fehler === 'plz') { zeigeDialogFehler('Diese Postleitzahl kenne ich leider nicht.'); return; }
      state.plz = plz;
      schliessen();
      zeigeErgebnis(r);
    });
  });
  function zeigeDialogFehler(t) { var el = $('plz-error'); el.textContent = t; el.hidden = false; $('plz').focus(); }

  // ----- Ergebnisse -----
  function zeigeErgebnis(r, behalteAnfrage) {
    state.fahrtkosten = r.fahrtkosten || null;
    $('start-hint').hidden = true;
    $('search-summary').hidden = false;
    if (!behalteAnfrage) $('request').hidden = true;
    var err = $('error'); err.hidden = true;
    var w = wahl();
    $('search-text').innerHTML = '';
    var st = document.createElement('strong'); st.textContent = 'PLZ ' + state.plz;
    $('search-text').appendChild(st);
    $('search-text').appendChild(document.createTextNode(' · ' + w.leistungen.map(function (l) { return l.name; }).join(' + ') + ' · Dauer ' + dauerText(w.dauer) +
      (r.fahrtkosten ? ' · Anfahrt ca. ' + r.fahrtkosten.km + ' km' : '')));
    var hinweis = $('fahrt-hinweis');
    var empf = (r.vorschlaege || []).filter(function (v) { return v.naechsterTerminKm != null && v.naechsterTerminKm <= (C.naheKm || 25); }).length;
    if (empf) {
      hinweis.textContent = empf === 1 ? 'Empfohlen: An einem Termin bin ich ohnehin in deiner Nähe. Das hält die Fahrwege kurz.'
        : 'Empfohlen: An ' + empf + ' Terminen bin ich ohnehin in deiner Nähe. Das hält die Fahrwege kurz.';
      hinweis.hidden = false;
    } else hinweis.hidden = true;

    if (!r.ok && r.fehler === 'radius') {
      $('results').hidden = true;
      err.textContent = 'Deine PLZ liegt etwa ' + r.entfernungKm + ' km entfernt und damit außerhalb meines Einsatzgebiets. Schreib mir gern trotzdem über das Kontaktformular, vielleicht finden wir eine Lösung.';
      err.hidden = false; return;
    }
    var list = $('slot-list'); list.innerHTML = '';
    if (!r.vorschlaege.length) {
      list.innerHTML = '<li class="hint">In den nächsten acht Wochen ist an meinen Tourtagen leider nichts mehr frei.</li>';
      $('results').hidden = false; return;
    }
    r.vorschlaege.forEach(function (v, i) {
      var li = document.createElement('li');
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'slot';
      var nah = v.naechsterTerminKm != null && v.naechsterTerminKm <= (C.naheKm || 25);
      var pr = berechne(false);
      var slotPreis = pr.offen ? 'Preis auf Anfrage' : 'Gesamt ' + euro(pr.summe) + ' inkl. Anfahrt';
      var tag = nah
        ? 'Ich bin an diesem Tag schon in deiner Nähe (ca. ' + Math.max(1, v.naechsterTerminKm) + ' km)'
        : 'Freier Termin';
      b.innerHTML =
        '<span class="slot-date">' + datumText(v.datum) + '</span>' +
        '<span class="slot-time">' + v.beginn + ' – ' + v.ende + ' Uhr</span>' +
        '<span class="slot-tag' + (nah ? ' slot-tag-tour' : '') + '">' + tag + '</span>' +
        '<span class="slot-price">' + slotPreis + '</span>' +
        (nah ? '<span class="slot-best">Empfohlen</span>' : '');
      b.addEventListener('click', function () { waehle(v, b); });
      li.appendChild(b); list.appendChild(li);
    });
    $('results').hidden = false;
    if (!behalteAnfrage) { $('results-title').setAttribute('tabindex', '-1'); $('results-title').focus(); }
  }

  function modus(sonder) {
    state.sonder = sonder;
    if (!$('r-adrplz').value) $('r-adrplz').value = state.plz; // PLZ aus der Terminsuche vorschlagen
    Array.prototype.forEach.call(document.querySelectorAll('.special-only'), function (el) { el.hidden = !sonder; });
    $('request-title').textContent = sonder ? 'Sonderanfrage' : 'Deine Anfrage';
    $('request-submit').textContent = sonder ? 'Sonderanfrage senden' : 'Termin anfragen';
    $('request-note').textContent = '';
  }

  $('open-special').addEventListener('click', function () {
    state.auswahl = null;
    Array.prototype.forEach.call(document.querySelectorAll('.slot'), function (s) { s.setAttribute('aria-pressed', 'false'); });
    modus(true);
    var min = new Date(); min.setDate(min.getDate() + 2);
    $('r-datum').min = min.toISOString().slice(0, 10);
    $('request-slot').textContent = 'Wunschtag außerhalb der regulären Tourtage. Ich melde mich, ob es klappt.';
    preisbox();
    $('request').hidden = false;
    $('request').scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    $('r-datum').focus({ preventScroll: true });
  });

  function waehle(v, btn) {
    modus(false);
    state.auswahl = v;
    Array.prototype.forEach.call(document.querySelectorAll('.slot'), function (s) { s.setAttribute('aria-pressed', 'false'); });
    btn.setAttribute('aria-pressed', 'true');
    $('request-slot').textContent = datumText(v.datum) + ', ' + v.beginn + ' – ' + v.ende + ' Uhr';
    preisbox();
    $('request-note').textContent = '';
    $('request').hidden = false;
    $('request').scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    $('r-name').focus({ preventScroll: true });
  }

  $('request-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var f = e.target, fehlt = [];
    if (state.sonder && !f.datum.value) fehlt.push('Wunschdatum');
    if (!f.name.value.trim()) fehlt.push('Name');
    if (!/\S+@\S+\.\S+/.test(f.email.value)) fehlt.push('E-Mail');
    if (!f.strasse.value.trim()) fehlt.push('Straße und Hausnummer');
    if (!/^\d{5}$/.test(f.adrplz.value.trim())) fehlt.push('PLZ des Stalls');
    if (!f.ort.value.trim()) fehlt.push('Ort');
    if (!zahlungsart()) fehlt.push('Zahlungsart');
    if (fehlt.length) { $('request-note').textContent = 'Bitte ergänze: ' + fehlt.join(', ') + '.'; return; }
    if (f.website && f.website.value) return; // Spam-Falle
    var kunde = { name: f.name.value.trim(), email: f.email.value.trim(), telefon: f.telefon.value.trim(), pferd: f.pferd.value.trim(),
      strasse: f.strasse.value.trim(), plz: f.adrplz.value.trim(), ort: f.ort.value.trim() };
    var p = state.sonder
      ? API.sonderanfrageSenden({ datum: f.datum.value, wunschzeit: f.wunschzeit.value, plz: state.plz, leistungen: wahl().ids, zahlungsart: zahlungsart().id, kunde: kunde, nachricht: f.nachricht.value })
      : API.anfrageSenden({ datum: state.auswahl.datum, beginn: state.auswahl.beginn, ende: state.auswahl.ende, plz: state.plz, leistungen: wahl().ids, zahlungsart: zahlungsart().id, kunde: kunde, nachricht: f.nachricht.value });
    p.then(function (r) {
      if (r && r.ok === false) {
        if (r.fehler === 'vergeben') {
          $('request-note').textContent = 'Dieser Termin wurde gerade vergeben. Ich habe die Vorschläge aktualisiert, bitte wähle einen neuen.';
          API.vorschlaege(state.plz, state.gewaehlt).then(function (x) { zeigeErgebnis(x); });
        } else if (r.fehler === 'zu_viele') {
          $('request-note').textContent = 'Zu viele Anfragen in kurzer Zeit. Bitte versuch es später noch einmal.';
        } else {
          $('request-note').textContent = 'Das hat leider nicht geklappt. Bitte prüfe deine Angaben oder schreib mir eine E-Mail.';
        }
        return;
      }
      f.reset(); f.adrplz.value = state.plz;
      $('request-note').textContent = 'Danke! Deine Anfrage ist eingegangen. Ich melde mich zur Bestätigung. Den Erstanamnesebogen sende ich dir an deine E-Mail-Adresse.' +
        (API.modus === 'lokal' ? ' (Vorschau: gespeichert nur in diesem Browser, es wurde nichts verschickt.)' : '');
      // PayPal gewählt und Zahlungslink eingerichtet: direkt zur Zahlung weiterleiten können
      var pay = $('paypal-box'); pay.innerHTML = ''; pay.hidden = true;
      if (r && r.zahlung && r.zahlung.paypalUrl) {
        var a = document.createElement('a'); a.className = 'btn btn-dark'; a.href = r.zahlung.paypalUrl; a.target = '_blank'; a.rel = 'noopener';
        a.textContent = 'Jetzt ' + euro(r.zahlung.betrag) + ' mit PayPal bezahlen';
        var h = document.createElement('p'); h.className = 'hint';
        h.textContent = 'Du kannst auch erst nach meiner Terminbestätigung bezahlen. Den Zahlungslink findest du dann in der Bestätigung.';
        pay.appendChild(a); pay.appendChild(h); pay.hidden = false;
      } else if (r && r.zahlung && r.zahlung.art === 'paypal') {
        var hp = document.createElement('p'); hp.className = 'hint';
        hp.textContent = 'Den PayPal-Zahlungslink über ' + euro(r.zahlung.betrag) + ' bekommst du mit meiner Terminbestätigung per E-Mail.';
        pay.appendChild(hp); pay.hidden = false;
      }
      preisbox();
      if (!state.sonder) API.vorschlaege(state.plz, state.gewaehlt).then(function (r) { zeigeErgebnis(r, true); });
    });
  });

  // ----- Start: Popup gleich beim Öffnen der Seite -----
  if (API.modus === 'server') {
    $('preview-badge').hidden = true;
    var demoP = document.getElementById('demo-hinweis'); if (demoP) demoP.hidden = true;
  }
  API.leistungen().then(function (l) {
    state.leistungen = l;
    // Vorauswahl über die Adresse, z. B. termin.html?leistung=training oder ?leistungen=training,gesundheit
    var par = new URLSearchParams(location.search);
    var wunsch = (par.get('leistungen') || par.get('leistung') || '').split(',').filter(function (id) { return l.some(function (x) { return x.id === id; }); });
    state.gewaehlt = wunsch.length && !E.auswahl(wunsch).fehler ? wunsch : [l[0].id];
    renderChips();
    renderZahlungsarten();
    modus(false);
    oeffnen();
  });
})();
