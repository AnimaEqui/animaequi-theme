// Kundenbereich: Berichte und To-do-Listen lesen, beantworten, als PDF laden, dazu freigegebene Fotos
(function () {
  var API = window.KundenAPI, F = window.Felder, el = F.el;
  var $ = function (id) { return document.getElementById(id); };
  var ENTWURF = 'animaequi-antwort-'; // noch nicht gesendete Antworten, nur auf diesem Gerät

  function meta(b) { return [b.pferd, F.datum(b.datum)].filter(Boolean).join(' · '); }
  function stand(b) {
    if (!b.geoeffnet) return ['Neu', 'badge-wait'];
    if (!b.nachfrage) return null;
    return b.antwortAm ? ['Beantwortet', 'badge-ok'] : ['Deine Antwort fehlt', 'badge-wait'];
  }

  function laden() {
    API.berichte().then(function (r) {
      var ul = $('berichte'); ul.innerHTML = '';
      $('berichte-panel').hidden = !r.ok || !r.berichte.length;
      if (!r.ok) return;
      r.berichte.forEach(function (b) {
        var li = el('li', 'datei'), info = el('div', 'datei-info');
        info.appendChild(el('span', 'datei-titel', b.titel)); info.appendChild(el('span', 'datei-meta', meta(b)));
        li.appendChild(info);
        var akt = el('div', 'datei-aktionen'), s = stand(b);
        if (s) akt.appendChild(el('span', 'badge ' + s[1], s[0]));
        akt.appendChild(F.btn(b.nachfrage && !b.antwortAm ? 'Ansehen und antworten' : 'Ansehen', 'btn-dark', function () { oeffnen(b.id); }, b.titel + ' vom ' + F.datum(b.datum) + ' ansehen'));
        li.appendChild(akt); ul.appendChild(li);
      });
    });
    API.fotos().then(function (r) {
      var box = $('fotos'); box.innerHTML = '';
      $('fotos-panel').hidden = !r.ok || !r.fotos.length;
      if (!r.ok) return;
      r.fotos.forEach(function (f) {
        var k = el('div', 'foto'), titel = f.titel || 'Foto vom ' + F.datum(f.erstellt);
        k.appendChild(F.fotoBild(f.id, { fotoUrl: API.fotoUrl }, titel)); k.appendChild(el('span', 'datei-meta', titel));
        k.appendChild(F.dateiKnopf('Speichern', 'btn-outline-dark', API.fotoUrl(f.id) + '?laden=1', titel + '.jpg', true, titel + ' speichern'));
        box.appendChild(k);
      });
    });
  }

  function lesen(id) { try { return JSON.parse(localStorage.getItem(ENTWURF + id)); } catch (e) { return null; } }
  function merken(id, w) { try { if (w) localStorage.setItem(ENTWURF + id, JSON.stringify(w)); else localStorage.removeItem(ENTWURF + id); } catch (e) {} }
  // Beim Abmelden nichts auf dem Gerät zurücklassen
  function vergessen() { try { Object.keys(localStorage).forEach(function (k) { if (k.indexOf(ENTWURF) === 0) localStorage.removeItem(k); }); } catch (e) {} }

  function zurueck() { window.KundenBereich.zeige('bereich-view'); laden(); window.scrollTo({ top: 0, behavior: 'instant' }); }

  function oeffnen(id) {
    API.bericht(id).then(function (r) {
      if (!r.ok) { if (r.fehler === 'nicht_angemeldet') window.KundenBereich.zeige('login-view'); return; }
      zeigen(r.bericht);
    });
  }
  function zeigen(b, meldung) {
    var box = $('bericht'); box.innerHTML = '';
    box.appendChild(F.btn('‹ Zurück zur Übersicht', 'btn-link', zurueck));
    var h = el('h1', 'kunde-gruss', b.titel); box.appendChild(h);
    box.appendChild(el('p', 'hint', [meta(b), 'Einheit ' + b.nummer].filter(Boolean).join(' · ')));
    box.appendChild(F.pdfKnoepfe(API.berichtPdf(b.id), b.titel + (b.pferd ? ' ' + b.pferd : '') + ' ' + b.datum + '.pdf'));
    var entwurf = b.nachfrage ? lesen(b.id) : null;
    var antwort = JSON.parse(JSON.stringify(entwurf || b.antwort || {})); if (Array.isArray(antwort)) antwort = {};
    var note = el('p', 'hint'); note.setAttribute('role', 'status');
    box.appendChild(F.formular({
      aufbau: b.aufbau, werte: b.werte, antwort: antwort, wer: 'kunde', fotoUrl: API.fotoUrl,
      fotoHochladen: function (d) { return API.fotoHochladen(b.id, d); },
      geaendert: function () { merken(b.id, antwort); note.textContent = 'Noch nicht gesendet.'; }
    }));
    if (b.nachfrage) {
      var leiste = el('div', 'sende-leiste');
      var senden = F.btn(b.antwortAm ? 'Ergänzte Antwort senden' : 'Antwort an Franziska senden', 'btn-dark', function () {
        senden.disabled = true; note.textContent = 'Wird gesendet …';
        API.antworten(b.id, antwort).then(function (r) {
          senden.disabled = false;
          if (r.ok) { merken(b.id, null); zeigen(r.bericht, 'Danke, deine Antwort ist angekommen. Sie steht jetzt auch in der PDF. Du kannst sie jederzeit ergänzen.'); return; }
          note.textContent = r.fehler === 'leer' ? 'Bitte trag zuerst etwas ein.' : r.fehler === 'netz' ? 'Keine Verbindung. Deine Antwort bleibt auf diesem Gerät gespeichert, bitte sende sie später noch einmal.'
            : r.fehler === 'nicht_angemeldet' ? 'Du bist nicht mehr angemeldet. Bitte lade die Seite neu und melde dich an, deine Antwort bleibt auf diesem Gerät gespeichert.' : 'Das Senden hat nicht geklappt. Bitte versuch es noch einmal.';
        });
      });
      note.textContent = meldung || (entwurf ? 'Du hast hier schon etwas eingetragen, das noch nicht gesendet ist.' : b.antwortAm ? 'Zuletzt gesendet am ' + F.datum(b.antwortAm) + '.' : '');
      if (meldung) note.className = 'erfolg';
      leiste.appendChild(senden); leiste.appendChild(note); box.appendChild(leiste);
    }
    window.KundenBereich.zeige('bericht-view');
    if (meldung) note.scrollIntoView({ block: 'center' }); else { window.scrollTo({ top: 0, behavior: 'instant' }); h.tabIndex = -1; h.focus(); }
  }

  // Antippen einer Benachrichtigung, während der Kundenbereich schon offen ist
  if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', function (e) {
    if (!e.data || !e.data.oeffnen || $('bereich-view').hidden && $('bericht-view').hidden) return;
    var id = new URL(e.data.oeffnen, location.href).searchParams.get('bericht');
    if (id) oeffnen(id); else zurueck();
  });

  window.KundenBerichte = { laden: laden, oeffnen: oeffnen, vergessen: vergessen };
})();
