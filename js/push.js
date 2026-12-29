// Benachrichtigungen auf dem Gerät einschalten (Web Push), für Kunden und Admin gleich.
// Push.karte(ziel, 'kunde'|'admin') zeigt den passenden Hinweis samt Knopf.
(function () {
  var API = window.KundenAPI, F = window.Felder;
  function kann() { return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window; }
  function ios() { return /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1); }
  function abo() { return navigator.serviceWorker.ready.then(function (r) { return r.pushManager.getSubscription(); }); }
  function bytes(s) { var b = atob(s.replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(b, function (c) { return c.charCodeAt(0); }); }
  function melden(wer, s) { var j = s.toJSON(); return API.pushAnmelden(wer, { endpunkt: s.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth }); }

  function gleich(puffer, schluessel) { var a = new Uint8Array(puffer || 0); return a.length === schluessel.length && a.every(function (x, i) { return x === schluessel[i]; }); }

  function einschalten(wer) {
    return Notification.requestPermission().then(function (e) {
      if (e !== 'granted') return { ok: false, fehler: 'abgelehnt' };
      return API.pushSchluessel(wer).then(function (r) {
        if (!r.schluessel) return { ok: false, fehler: 'server' };
        var k = bytes(r.schluessel);
        return navigator.serviceWorker.ready.then(function (reg) {
          return reg.pushManager.getSubscription().then(function (alt) {
            // Abo mit einem anderen Schlüssel (z. B. nach einem Serverumzug) erst beenden
            if (alt && alt.options && alt.options.applicationServerKey && !gleich(alt.options.applicationServerKey, k)) return alt.unsubscribe().then(function () { return null; });
            return alt;
          }).then(function (alt) { return alt || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: k }); });
        }).then(function (s) { return melden(wer, s); });
      });
    }).catch(function () { return { ok: false, fehler: 'geraet' }; });
  }
  // Beim Abmelden: dieses Gerät bekommt keine Nachrichten mehr
  function vergessen(wer) {
    if (!kann() || Notification.permission !== 'granted') return Promise.resolve();
    var weg = navigator.serviceWorker.getRegistration().then(function (r) { return r ? r.pushManager.getSubscription() : null; })
      .then(function (s) { return s ? API.pushAbmelden(wer, s.endpoint) : null; }).catch(function () {});
    return Promise.race([weg, new Promise(function (ok) { setTimeout(ok, 3000); })]);
  }

  function karte(ziel, wer) {
    ziel.innerHTML = '';
    var text = F.el('p', null), akt = F.el('div', 'datei-aktionen'); ziel.appendChild(text); ziel.appendChild(akt);
    text.setAttribute('role', 'status');
    var wovon = wer === 'admin' ? 'wenn ein Kunde antwortet oder einen Termin anfragt' : 'wenn etwas Neues für dich bereitliegt';
    if (!kann()) {
      text.textContent = ios() && navigator.standalone !== true
        ? 'Auf dem iPhone und iPad gibt es Benachrichtigungen nur in der App: Tippe in Safari auf das Teilen-Symbol, dann auf „Zum Home-Bildschirm“. Öffne AnimaEqui danach über das neue Symbol und schalte die Benachrichtigungen dort ein. Bis dahin bekommst du E-Mails.'
        : 'Dieser Browser kann keine Benachrichtigungen anzeigen. Du bekommst stattdessen E-Mails.';
      return;
    }
    function aus() {
      text.textContent = 'Auf diesem Gerät eine Nachricht bekommen, ' + wovon + '. Sonst kommt eine E-Mail.';
      akt.innerHTML = '';
      var b = F.btn('Benachrichtigungen einschalten', 'btn-dark', function () {
        b.disabled = true;
        einschalten(wer).then(function (r) {
          if (r.ok) an(); else if (Notification.permission === 'denied') gesperrt();
          else { b.disabled = false; text.textContent = 'Das Einschalten hat nicht geklappt. Bitte versuch es noch einmal. Bis dahin bekommst du E-Mails.'; }
        });
      });
      akt.appendChild(b);
    }
    function an() {
      text.textContent = 'Benachrichtigungen sind auf diesem Gerät eingeschaltet.'; akt.innerHTML = '';
      akt.appendChild(F.btn('Ausschalten', 'btn-link', function () { abo().then(function (s) { return s && API.pushAbmelden(wer, s.endpoint); }).then(aus); }));
    }
    function gesperrt() { text.textContent = 'Benachrichtigungen sind für animaequi.de auf diesem Gerät gesperrt. Du kannst sie in den Einstellungen des Browsers oder der App wieder erlauben. Bis dahin bekommst du E-Mails.'; akt.innerHTML = ''; }
    if (Notification.permission === 'denied') { gesperrt(); return; }
    if (Notification.permission !== 'granted') { aus(); return; }
    aus();
    abo().then(function (s) { if (s) return API.pushStatus(wer, s.endpoint).then(function (r) { if (r.an) an(); }); });
  }
  window.Push = { karte: karte, vergessen: vergessen };
})();
