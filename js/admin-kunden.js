// Admin: Kunden und Unterlagen – nutzt ausschließlich window.KundenAPI (wie die spätere App)
(function () {
  var API = window.KundenAPI;
  var $ = function (id) { return document.getElementById(id); };
  var panel = $('kunden-panel');
  if (!panel) return;
  // Im Vorschau-Modus ohne Server gibt es keinen Kundenbereich
  if (!window.TerminAPI || window.TerminAPI.modus !== 'server') { panel.hidden = true; return; }

  var MAX_MB = 20;
  var kunden = [], offen = null;

  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text != null) x.textContent = text; return x; }
  function btn(text, cls, fn, label) { var b = el('button', 'btn btn-sm ' + (cls || 'btn-outline-dark'), text); b.type = 'button'; if (label) b.setAttribute('aria-label', label); b.addEventListener('click', fn); return b; }
  function groesse(b) { return b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function datum(iso) { return iso ? new Date(iso).toLocaleDateString('de-DE', { day: 'numeric', month: 'short', year: 'numeric' }) : ''; }
  function fehlerText(f) {
    return f === 'email_vergeben' ? 'Diese E-Mail-Adresse gehört schon zu einem anderen Kunden.'
      : f === 'eingabe' ? 'Bitte Name und eine gültige E-Mail-Adresse angeben.'
      : f === 'zu_gross' ? 'Die Datei ist zu groß (höchstens ' + MAX_MB + ' MB).'
      : f === 'dateiart' ? 'Diese Dateiart geht nicht. Erlaubt sind PDF, Bilder (JPG, PNG, WebP, HEIC), Word, Excel, OpenOffice und Text.'
      : f === 'netz' ? 'Keine Verbindung zum Server.'
      : f === 'nicht_angemeldet' ? 'Bitte neu anmelden.'
      : 'Das hat leider nicht geklappt.';
  }
  function infoText(k) { return k.email + ' · ' + (k.dateien === 1 ? '1 Unterlage' : k.dateien + ' Unterlagen'); }
  function status(k) {
    if (k.zustellung === 'email') return ['Unterlagen per E-Mail', ''];
    if (k.zugangAktiv) return ['Zugang aktiv', 'badge-ok'];
    if (k.einladungOffen) return ['Einladung offen', 'badge-wait'];
    return ['Noch nicht eingeladen', 'badge-wait'];
  }

  // ---------- Liste ----------
  function laden() {
    API.kunden().then(function (r) {
      if (!r.ok) return;
      kunden = r.kunden;
      $('kunden-count').textContent = kunden.length ? '(' + kunden.length + ')' : '';
      liste();
    });
  }
  function liste() {
    var ul = $('kunden-liste'), such = $('k-suche').value.trim().toLowerCase();
    ul.innerHTML = '';
    var treffer = kunden.filter(function (k) { return !such || [k.name, k.email, k.pferd].join(' ').toLowerCase().indexOf(such) !== -1; });
    if (!treffer.length) { ul.appendChild(el('li', 'hint', kunden.length ? 'Kein Kunde gefunden.' : 'Noch keine Kunden. Sie entstehen automatisch mit der ersten Terminanfrage.')); return; }
    treffer.forEach(function (k) { ul.appendChild(zeile(k)); });
  }
  $('k-suche').addEventListener('input', liste);

  function zeile(k) {
    var li = el('li', 'kunde-zeile'); li.id = 'kunde-' + k.id;
    var kopf = el('div', 'kunde-kopf');
    var links = el('div');
    var name = el('p', 'kunde-name', k.name + (k.pferd ? ' mit ' + k.pferd : ''));
    links.appendChild(name);
    links.appendChild(el('p', 'req-info kunde-info', infoText(k)));
    kopf.appendChild(links);
    var rechts = el('div', 'datei-aktionen');
    var st = status(k); rechts.appendChild(el('span', 'badge ' + st[1], st[0]));
    var auf = btn(offen === k.id ? 'Schließen' : 'Öffnen', offen === k.id ? null : 'btn-dark', function () { offen = offen === k.id ? null : k.id; liste(); }, (offen === k.id ? 'Schließen: ' : 'Öffnen: ') + k.name);
    auf.setAttribute('aria-expanded', offen === k.id ? 'true' : 'false');
    rechts.appendChild(auf);
    kopf.appendChild(rechts);
    li.appendChild(kopf);
    if (offen === k.id) li.appendChild(detail(k));
    return li;
  }

  // ---------- Kunde im Detail ----------
  function detail(k) {
    var box = el('div', 'kunde-detail');

    // Berichte, To-do-Listen und Fotos
    if (window.AdminBerichte) box.appendChild(window.AdminBerichte.fuerKunde(k));

    // Hochladen
    box.appendChild(el('h3', 'detail-titel', 'Andere Unterlagen'));
    var form = el('form', 'upload-form'); form.noValidate = true;
    var fId = 'upload-' + k.id;
    var f1 = el('div', 'field'); var l1 = el('label', null, 'Datei'); l1.htmlFor = fId;
    var datei = el('input'); datei.type = 'file'; datei.id = fId; datei.accept = '.pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx,.odt,.ods,.txt';
    f1.appendChild(l1); f1.appendChild(datei);
    var f2 = el('div', 'field'); var l2 = el('label', null, 'Titel (für den Kunden)'); l2.htmlFor = fId + '-titel';
    var titel = el('input'); titel.type = 'text'; titel.id = fId + '-titel'; titel.placeholder = 'z. B. Trainingsplan Januar';
    f2.appendChild(l2); f2.appendChild(titel);
    var senden = el('button', 'btn btn-dark', k.zustellung === 'email' ? 'Hochladen und per E-Mail senden' : 'Hochladen und freigeben'); senden.type = 'submit';
    var note = el('p', 'hint'); note.setAttribute('role', 'status');
    note.textContent = k.zustellung === 'email'
      ? k.name + ' bekommt die Datei als E-Mail-Anhang (bis 10 MB, größere als Link zum Kundenbereich).'
      : k.name + ' bekommt ' + (k.zugangAktiv ? 'eine Benachrichtigung oder E-Mail mit dem Hinweis auf die neue Unterlage.' : 'eine E-Mail mit dem Hinweis auf die neue Unterlage und einem Link, um das Passwort festzulegen.');
    form.appendChild(f1); form.appendChild(f2); form.appendChild(senden); form.appendChild(note);
    datei.addEventListener('change', function () {
      if (datei.files[0] && !titel.value) titel.value = datei.files[0].name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ');
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var f = datei.files[0];
      if (!f) { note.textContent = 'Bitte eine Datei auswählen.'; return; }
      if (f.size > MAX_MB * 1048576) { note.textContent = fehlerText('zu_gross'); return; }
      senden.disabled = true; note.textContent = 'Wird hochgeladen …';
      API.dateiHochladen(k.id, f, titel.value.trim()).then(function (r) {
        senden.disabled = false;
        if (!r.ok) { note.textContent = fehlerText(r.fehler); return; }
        datei.value = ''; titel.value = '';
        note.textContent = '„' + r.datei.titel + '“ ' + (r.zugestellt === 'email' ? 'ist per E-Mail an ' + k.email + ' unterwegs.' : 'ist freigegeben, ' + k.name + ' wurde ' + (r.zugestellt === 'push' ? 'per Benachrichtigung' : 'per E-Mail') + ' informiert.');
        dateienLaden(k, dl);
      });
    });
    box.appendChild(form);

    // Dateien
    var dl = el('ul', 'datei-liste');
    box.appendChild(dl);
    dateienLaden(k, dl);

    // Einstellungen
    var ein = el('form', 'upload-form'); ein.noValidate = true;
    function feld(label, typ, wert, id) {
      var f = el('div', 'field'); var l = el('label', null, label); l.htmlFor = id;
      var i = el('input'); i.type = typ; i.id = id; i.value = wert || ''; f.appendChild(l); f.appendChild(i); ein.appendChild(f); return i;
    }
    var iName = feld('Name', 'text', k.name, 'kn-' + k.id), iMail = feld('E-Mail', 'email', k.email, 'km-' + k.id), iPferd = feld('Pferd', 'text', k.pferd, 'kp-' + k.id);
    var fz = el('div', 'field'); var lz = el('label', null, 'Unterlagen'); lz.htmlFor = 'kz-' + k.id;
    var sel = el('select'); sel.id = 'kz-' + k.id;
    [['zugang', 'Über Kundenzugang'], ['email', 'Per E-Mail']].forEach(function (o) { var op = el('option', null, o[1]); op.value = o[0]; op.selected = k.zustellung === o[0]; sel.appendChild(op); });
    fz.appendChild(lz); fz.appendChild(sel); ein.appendChild(fz);
    var spe = el('button', 'btn btn-outline-dark', 'Änderungen speichern'); spe.type = 'submit'; ein.appendChild(spe);
    var einNote = el('p', 'hint'); einNote.setAttribute('role', 'status'); ein.appendChild(einNote);
    ein.addEventListener('submit', function (e) {
      e.preventDefault();
      API.kundeAendern(k.id, { name: iName.value.trim(), email: iMail.value.trim(), pferd: iPferd.value.trim(), notiz: k.notiz || '', zustellung: sel.value }).then(function (r) {
        if (!r.ok) { einNote.textContent = fehlerText(r.fehler); return; }
        Object.assign(k, r.kunde); liste();
      });
    });
    box.appendChild(ein);

    // Zugang und Löschen
    var akt = el('div', 'datei-aktionen');
    var linkBox = el('div', 'link-feld'); linkBox.hidden = true;
    var linkIn = el('input'); linkIn.type = 'text'; linkIn.readOnly = true; linkIn.setAttribute('aria-label', 'Einladungslink');
    var kop = btn('Link kopieren', null, function () {
      (navigator.clipboard ? navigator.clipboard.writeText(linkIn.value) : Promise.reject()).then(function () { kop.textContent = 'Kopiert'; }, function () { linkIn.select(); });
    });
    linkBox.appendChild(linkIn); linkBox.appendChild(kop);
    akt.appendChild(btn(k.zugangAktiv ? 'Link für neues Passwort senden' : 'Einladung senden', null, function () {
      API.einladen(k.id).then(function (r) {
        if (!r.ok) { einNote.textContent = fehlerText(r.fehler); return; }
        linkIn.value = r.einladungslink; linkBox.hidden = false;
        einNote.textContent = 'E-Mail an ' + k.email + ' ist unterwegs. Den Link kannst du auch selbst weitergeben, z. B. per Messenger (14 Tage gültig).';
        k.einladungOffen = !k.zugangAktiv;
      });
    }));
    var loesch = btn('Kunde löschen', 'btn-warn', function () {
      if (loesch.dataset.sicher !== '1') {
        loesch.dataset.sicher = '1'; loesch.textContent = 'Wirklich löschen? Alle Unterlagen, Berichte und Fotos werden mit gelöscht';
        return;
      }
      API.kundeLoeschen(k.id).then(function () { offen = null; laden(); });
    }, 'Kunde ' + k.name + ' mit allen Unterlagen löschen');
    akt.appendChild(loesch);
    box.appendChild(akt);
    box.appendChild(linkBox);
    return box;
  }

  function dateienLaden(k, ul) {
    API.kundenDateien(k.id).then(function (r) {
      ul.innerHTML = '';
      if (!r.ok) { ul.appendChild(el('li', 'hint', fehlerText(r.fehler))); return; }
      k.dateien = r.dateien.length;
      var z = $('kunde-' + k.id), info = z && z.querySelector('.kunde-info'); if (info) info.textContent = infoText(k);
      if (!r.dateien.length) { ul.appendChild(el('li', 'hint', 'Noch keine Unterlagen für ' + k.name + '.')); return; }
      r.dateien.forEach(function (d) {
        var li = el('li', 'datei');
        var info = el('div', 'datei-info');
        info.appendChild(el('span', 'datei-titel', d.titel));
        info.appendChild(el('span', 'datei-meta', d.dateiname + ' · ' + groesse(d.groesse) + ' · ' + datum(d.erstellt) +
          (k.zustellung === 'email' ? '' : d.geoeffnet ? ' · geöffnet am ' + datum(d.geoeffnet) : ' · noch nicht geöffnet')));
        li.appendChild(info);
        var akt = el('div', 'datei-aktionen');
        var a = el('a', 'btn btn-outline-dark btn-sm', 'Ansehen'); a.href = API.adminDateiUrl(d.id, d.anzeigbar); a.target = '_blank'; a.rel = 'noopener';
        a.setAttribute('aria-label', d.titel + ' ansehen'); akt.appendChild(a);
        var del = btn('Entfernen', 'btn-link', function () {
          if (del.dataset.sicher !== '1') { del.dataset.sicher = '1'; del.textContent = 'Wirklich entfernen?'; return; }
          API.dateiLoeschen(d.id).then(function () { dateienLaden(k, ul); laden(); });
        }, d.titel + ' entfernen');
        akt.appendChild(del);
        li.appendChild(akt);
        ul.appendChild(li);
      });
    });
  }

  // ---------- Kunden anlegen ----------
  $('kunde-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var note = $('kunde-note');
    API.kundeAnlegen({ name: $('k-name').value.trim(), email: $('k-email').value.trim(), pferd: $('k-pferd').value.trim(),
      zustellung: $('k-zustellung').value, einladen: $('k-einladen').checked && $('k-zustellung').value === 'zugang' }).then(function (r) {
      if (!r.ok) { note.textContent = fehlerText(r.fehler); return; }
      note.textContent = r.kunde.name + ' ist angelegt' + (r.einladungslink ? ', die Einladung ist per E-Mail unterwegs.' : '.');
      $('k-name').value = $('k-email').value = $('k-pferd').value = '';
      offen = r.kunde.id; laden();
    });
  });

  // Laden, sobald der Admin-Bereich sichtbar wird (nach der Anmeldung)
  var view = $('admin-view');
  new MutationObserver(function () { if (!view.hidden) laden(); }).observe(view, { attributes: true, attributeFilter: ['hidden'] });
  // Ist ein Kunde geöffnet, nicht neu aufbauen: Beim Zurückkommen aus der Kamera ginge sonst das Foto verloren.
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible' && !view.hidden && offen === null) laden(); });
  window.AdminKunden = { oeffnen: function (id) { offen = id; $('k-suche').value = ''; laden(); } };
  if (!view.hidden) laden();
})();
