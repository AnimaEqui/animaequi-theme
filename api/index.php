<?php
// ============================================================
//  AnimaEqui Termin-API (für Website und App)
//  Aufruf: /api/index.php/<pfad>   z. B. /api/index.php/vorschlaege?plz=89343&leistungen=training,gesundheit
//
//  Leistungsmodule sind frei kombinierbar. Überall, wo eine Auswahl übergeben wird, gilt:
//    leistungen = Liste der Modul-IDs (GET: mit Komma getrennt, POST: JSON-Array)
//  Ältere Aufrufe mit leistung=<id> (+ extras) funktionieren weiter.
//  Antworten enthalten "auswahl": { leistungen: [...], dauerMin, preis } – Summe über alle gewählten Module.
// ============================================================
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function konfig(): array {
  static $k = null;
  if ($k === null) {
    $f = __DIR__ . '/config.php';
    if (!is_file($f)) antwort(['ok' => false, 'fehler' => 'config_fehlt'], 500);
    $k = require $f;
  }
  return $k;
}
function einstellungen(): array { static $e = null; return $e ??= require __DIR__ . '/einstellungen.php'; }
function antwort(array $daten, int $code = 200): never {
  http_response_code($code);
  echo json_encode($daten, JSON_UNESCAPED_UNICODE);
  exit;
}
function eingabe(): array {
  $d = json_decode(file_get_contents('php://input') ?: '{}', true);
  return is_array($d) ? $d : [];
}
function text(mixed $v, int $max): string { return mb_substr(trim((string)($v ?? '')), 0, $max); }
function ist_datum(string $s): bool { $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s); return $d && $d->format('Y-m-d') === $s; }
function ist_zeit(string $s): bool { return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s); }
function heute(): DateTimeImmutable { return new DateTimeImmutable('today'); }
// Gewählte Modul-IDs aus einer Anfrage lesen (neu: leistungen, alt: leistung + extras)
function auswahl_ids(array $d): array {
  $roh = $d['leistungen'] ?? null;
  if (is_string($roh)) $roh = explode(',', $roh);
  if (!is_array($roh) || !$roh) $roh = array_merge([$d['leistung'] ?? ''], (array)($d['extras'] ?? []));
  return array_slice(array_map(fn($x) => is_string($x) ? text($x, 30) : '', $roh), 0, 20);
}
function auswahl_ausgabe(array $a): array {
  return ['leistungen' => array_map('leistung_ausgabe', $a['leistungen']), 'dauerMin' => $a['dauer'], 'preis' => $a['preis']];
}
function leistung_ausgabe(array $l): array {
  return ['id' => $l['id'], 'name' => $l['name'], 'info' => $l['info'] ?? '', 'dauerMin' => $l['dauer'], 'preis' => $l['preis'] ?? null, 'nurMit' => $l['nurMit'] ?? []];
}

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/engine.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/mitteilungen.php';
require __DIR__ . '/lib/kunden.php';

$methode = $_SERVER['REQUEST_METHOD'];
$pfad = trim($_SERVER['PATH_INFO'] ?? ($_GET['r'] ?? ''), '/');
$E = einstellungen();

// Schutz gegen Anfragen von fremden Websites: schreibende Aufrufe brauchen diesen Kopf.
// (Browser senden eigene Köpfe nicht ohne Erlaubnis an andere Seiten; die App setzt ihn einfach mit.)
if ($methode !== 'GET' && ($_SERVER['HTTP_X_ANIMAEQUI'] ?? '') !== '1') antwort(['ok' => false, 'fehler' => 'ungueltig'], 400);

try {
  switch (true) {
    // ---------- Öffentlich ----------
    case $methode === 'GET' && $pfad === 'einstellungen':
      antwort(['ok' => true, 'einstellungen' => [
        'arbeitszeiten' => (object)$E['arbeitszeiten'], 'freieTage' => $E['freieTage'],
        'vorlaufTage' => $E['vorlaufTage'], 'suchzeitraumTage' => $E['suchzeitraumTage'],
        'leistungen' => $E['leistungen'], 'extras' => $E['extras'], 'fahrtkosten' => $E['fahrtkosten'],
        'zahlungsarten' => $E['zahlungsarten'], 'paypalDirekt' => ($E['paypalMe'] ?? '') !== '', 'naheKm' => $E['naheKm'] ?? 25,
      ]]);

    case $methode === 'GET' && $pfad === 'leistungen':
      antwort(['ok' => true, 'leistungen' => array_map('leistung_ausgabe', $E['leistungen'])]);

    // Preis und Dauer einer Kombination, z. B. /api/auswahl?leistungen=training,analyse,trainingsplan
    case $methode === 'GET' && $pfad === 'auswahl':
      $a = auswahl_berechnen(auswahl_ids($_GET), $E);
      if (isset($a['fehler'])) antwort(['ok' => false, 'fehler' => 'leistungen', 'grund' => $a['fehler'], 'id' => $a['id'] ?? null, 'nurMit' => $a['nurMit'] ?? null]);
      antwort(['ok' => true, 'auswahl' => auswahl_ausgabe($a)]);

    case $methode === 'GET' && $pfad === 'vorschlaege':
      $plz = text($_GET['plz'] ?? '', 5);
      if (!preg_match('/^\d{5}$/', $plz)) antwort(['ok' => false, 'fehler' => 'plz']);
      $ids = auswahl_ids($_GET);
      $a = auswahl_berechnen(array_filter($ids) ? $ids : [$E['leistungen'][0]['id']], $E);
      if (isset($a['fehler'])) antwort(['ok' => false, 'fehler' => 'leistungen', 'grund' => $a['fehler']]);
      $r = vorschlaege_berechnen($plz, $a, eintraege_laden(heute()->format('Y-m-d')), heute(), $E);
      if (isset($r['fehler'])) antwort(['ok' => false, 'fehler' => $r['fehler'], 'entfernungKm' => $r['km'] ?? null]);
      $fk = $r['fahrtkosten'];
      antwort(['ok' => true, 'plz' => $plz, 'entfernungKm' => $r['entfernung'], 'fahrtkosten' => $fk,
        'auswahl' => auswahl_ausgabe($a), 'gesamtpreis' => round($a['preis'] + ($fk['euro'] ?? 0), 2),
        'leistung' => ['id' => $a['leistungen'][0]['id'], 'name' => implode(' + ', array_column($a['leistungen'], 'name')), 'dauerMin' => $a['dauer']],
        'vorschlaege' => array_map(fn($k) => ['datum' => $k['datum'], 'beginn' => $k['beginn'], 'ende' => $k['ende'],
          'umwegKm' => (int)round($k['umweg']), 'naechsterTerminKm' => $k['naechsterKm'] === null ? null : (int)round($k['naechsterKm'])], $r['liste'])]);

    case $methode === 'POST' && ($pfad === 'anfragen' || $pfad === 'sonderanfragen'):
      $d = eingabe();
      if (!empty($d['website'])) antwort(['ok' => true]); // Spam-Falle: unsichtbares Feld ausgefüllt
      if (ereignis_zaehlen('anfrage', 3600) >= 10) antwort(['ok' => false, 'fehler' => 'zu_viele'], 429);
      $k = $d['kunde'] ?? [];
      $plz = text($d['plz'] ?? '', 5);
      // Anfahrtsadresse (Pflicht): Straße + Hausnummer, PLZ, Ort. Daraus entsteht "adresse" als Ziel für die Navigation.
      $strasse = text($k['strasse'] ?? '', 120); $ort = text($k['ort'] ?? '', 80); $adrPlz = text($k['plz'] ?? $plz, 5);
      $adresse = ($strasse !== '' && $ort !== '' && preg_match('/^\d{5}$/', $adrPlz)) ? "$strasse, $adrPlz $ort" : text($k['adresse'] ?? '', 200);
      $kunde = ['name' => text($k['name'] ?? '', 100), 'email' => text($k['email'] ?? '', 150), 'telefon' => text($k['telefon'] ?? '', 40),
        'pferd' => text($k['pferd'] ?? '', 80), 'adresse' => $adresse, 'strasse' => $strasse, 'plz' => $strasse !== '' ? $adrPlz : '', 'ort' => $ort]; $datum = text($d['datum'] ?? '', 10);
      $a = auswahl_berechnen(auswahl_ids($d), $E); // alle gewählten Module, geprüft und zusammengerechnet
      if ($kunde['name'] === '' || !filter_var($kunde['email'], FILTER_VALIDATE_EMAIL) || $kunde['adresse'] === ''
        || !preg_match('/^\d{5}$/', $plz) || !ist_datum($datum)) antwort(['ok' => false, 'fehler' => 'eingabe'], 422);
      if (isset($a['fehler'])) antwort(['ok' => false, 'fehler' => 'leistungen', 'grund' => $a['fehler']], 422);
      $za = zahlungsart_finden(text($d['zahlungsart'] ?? '', 20), $E); // Pflicht: Zahlungsart wird bei der Buchung gewählt
      if (!$za) antwort(['ok' => false, 'fehler' => 'zahlungsart'], 422);
      if ($datum < heute()->modify('+' . $E['vorlaufTage'] . ' days')->format('Y-m-d')) antwort(['ok' => false, 'fehler' => 'datum'], 422);
      // Gespeichert wird das erste Modul als "leistung", alle weiteren Module in "extras".
      $e = ['id' => neue_id(), 'status' => 'offen', 'datum' => $datum, 'plz' => $plz, 'leistung' => $a['ids'][0], 'extras' => array_slice($a['ids'], 1), 'zahlungsart' => $za['id'],
        'kunde' => $kunde, 'nachricht' => text($d['nachricht'] ?? '', 2000)];
      if ($pfad === 'anfragen') {
        // Ist der gewünschte Termin (noch) frei? Neu berechnen und vergleichen.
        $r = vorschlaege_berechnen($plz, $a, eintraege_laden(heute()->format('Y-m-d')), heute(), $E, 500);
        $frei = !isset($r['fehler']) && (bool)array_filter($r['liste'], fn($k) => $k['datum'] === $datum && $k['beginn'] === ($d['beginn'] ?? ''));
        if (!$frei) antwort(['ok' => false, 'fehler' => 'vergeben'], 409);
        $e += ['typ' => 'buchung', 'start' => $d['beginn'], 'ende' => fmt_min(hm($d['beginn']) + $a['dauer'])];
      } else {
        $e += ['typ' => 'sonderanfrage', 'wunschzeit' => text($d['wunschzeit'] ?? 'Egal', 20)];
      }
      // Unterlagen (Trainings-, Fütterungspläne): über den Kundenbereich oder per E-Mail
      $e['kunde']['unterlagen'] = in_array($d['unterlagen'] ?? '', ZUSTELLUNGEN, true) ? $d['unterlagen'] : 'email';
      $e['kunde']['kundeId'] = kunde_aus_buchung($kunde, $e['kunde']['unterlagen']);
      eintrag_speichern($e);
      ereignis_merken('anfrage');
      neue_anfrage_melden($e, $E);
      anfrage_bestaetigen($e, $E); // Eingangsbestätigung an den Kunden
      antwort(['ok' => true, 'id' => $e['id'], 'auswahl' => auswahl_ausgabe($a), 'zahlung' => eintrag_zahlung($e, $E)], 201);

    case $methode === 'GET' && $pfad === 'kalender.ics':
      $a = admin_daten();
      if (!$a || !hash_equals($a['abo_token'], (string)($_GET['token'] ?? ''))) antwort(['ok' => false], 403);
      header('Content-Type: text/calendar; charset=utf-8');
      header('Content-Disposition: inline; filename="animaequi.ics"');
      echo ics_erzeugen(eintraege_laden(heute()->modify('-60 days')->format('Y-m-d')), $E);
      exit;

    // ---------- Admin ----------
    case $methode === 'POST' && $pfad === 'admin/login':
      $d = eingabe();
      $r = anmelden(text($d['benutzer'] ?? '', 100), (string)($d['passwort'] ?? ''));
      antwort($r, $r['ok'] ? 200 : ($r['fehler'] === 'gesperrt' ? 429 : 401));

    case $methode === 'POST' && $pfad === 'admin/logout':
      abmelden(); antwort(['ok' => true]);

    case $methode === 'GET' && $pfad === 'admin/status':
      antwort(['ok' => true, 'angemeldet' => ist_admin()]);

    case $methode === 'GET' && $pfad === 'admin/eintraege':
      nur_admin();
      $von = text($_GET['von'] ?? '', 10); $bis = text($_GET['bis'] ?? '', 10);
      $liste = eintraege_laden(ist_datum($von) ? $von : null, ist_datum($bis) ? $bis : null);
      foreach ($liste as &$x) { $x['navigation'] = navigation_fuer($x); if ($x['typ'] !== 'blocker') $x['zahlung'] = eintrag_zahlung($x, $E); }
      unset($x);
      antwort(['ok' => true, 'eintraege' => $liste]);

    // Nächster bestätigter Kundentermin mit Navigationsziel (Button "Jetzt zum nächsten Kunden navigieren")
    case $methode === 'GET' && $pfad === 'admin/naechster':
      nur_admin();
      $n = naechster_termin(eintraege_laden(heute()->format('Y-m-d')), new DateTimeImmutable('now'));
      if ($n) $n += ['navigation' => navigation_fuer($n), 'titel' => eintrag_titel($n, $E), 'dauerMin' => eintrag_dauer($n, $E)];
      antwort(['ok' => true, 'termin' => $n]);

    case $methode === 'POST' && $pfad === 'admin/blocker':
      nur_admin();
      $d = eingabe(); $datum = text($d['datum'] ?? '', 10); $ganz = !empty($d['ganzerTag']);
      $start = $ganz ? '00:00' : text($d['start'] ?? '', 5); $ende = $ganz ? '23:59' : text($d['ende'] ?? '', 5);
      if (!ist_datum($datum) || !ist_zeit($start) || !ist_zeit($ende) || $start >= $ende) antwort(['ok' => false, 'fehler' => 'eingabe'], 422);
      $e = ['id' => neue_id(), 'typ' => 'blocker', 'status' => 'bestaetigt', 'datum' => $datum, 'start' => $start, 'ende' => $ende,
        'ganzerTag' => $ganz, 'notiz' => text($d['notiz'] ?? '', 200) ?: 'Blocker'];
      eintrag_speichern($e);
      antwort(['ok' => true, 'id' => $e['id']], 201);

    case $methode === 'PATCH' && preg_match('#^admin/eintraege/([a-z0-9]+)$#', $pfad, $m) === 1:
      nur_admin();
      $e = eintrag_laden($m[1]);
      if (!$e) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      $d = eingabe(); $set = []; $p = [];
      if (isset($d['status'])) {
        if (!in_array($d['status'], ['offen', 'bestaetigt', 'abgelehnt', 'storniert'], true)) antwort(['ok' => false, 'fehler' => 'eingabe'], 422);
        $set[] = 'status = ?'; $p[] = $d['status'];
      }
      if (isset($d['start'])) {
        $start = text($d['start'], 5);
        if (!ist_zeit($start)) antwort(['ok' => false, 'fehler' => 'eingabe'], 422);
        $dauer = eintrag_dauer($e, $E); // Summe aller gebuchten Module
        $set[] = 'start = ?'; $p[] = $start; $set[] = 'ende = ?'; $p[] = fmt_min(hm($start) + $dauer);
      }
      if (!$set) antwort(['ok' => false, 'fehler' => 'eingabe'], 422);
      $set[] = 'geaendert = ?'; $p[] = gmdate('c'); $p[] = $e['id'];
      db()->prepare('UPDATE eintraege SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($p);
      $mail = null;
      if (isset($d['status']) && $d['status'] !== $e['status'] && in_array($d['status'], ['bestaetigt', 'abgelehnt'], true)) {
        $mail = kunde_informieren(eintrag_laden($e['id']), $d['status'], $E);
        if ($d['status'] === 'bestaetigt') einladung_nach_bestaetigung($e);
      }
      antwort(['ok' => true, 'mail' => $mail]);

    // Erstanamnesebogen an den Kunden eines Termins (erneut) senden
    case $methode === 'POST' && preg_match('#^admin/eintraege/([a-z0-9]+)/anamnesebogen$#', $pfad, $m) === 1:
      nur_admin();
      $e = eintrag_laden($m[1]);
      if (!$e || $e['typ'] === 'blocker') antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      $r = anamnesebogen_senden($e);
      antwort(['ok' => $r['gesendet'], 'fehler' => $r['grund'], 'mail' => $r], $r['gesendet'] ? 200 : 422);

    // Erstanamnesebogen verwalten (PDF, das bei der Terminbestätigung automatisch mitgeht)
    case $methode === 'GET' && $pfad === 'admin/anamnesebogen':
      nur_admin();
      antwort(['ok' => true, 'bogen' => anamnesebogen_info()]);

    case $methode === 'GET' && $pfad === 'admin/anamnesebogen/datei':
      nur_admin();
      $f = anamnesebogen_pfad();
      if (!$f) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      header('Content-Type: application/pdf');
      header('Content-Disposition: inline; filename="Erstanamnesebogen.pdf"');
      header('Content-Length: ' . filesize($f));
      readfile($f);
      exit;

    // Hochladen: PDF als Rohdaten im Body (Content-Type: application/pdf), Dateiname optional in ?name=
    case $methode === 'POST' && $pfad === 'admin/anamnesebogen':
      nur_admin();
      if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 10 * 1024 * 1024) antwort(['ok' => false, 'fehler' => 'zu_gross'], 413);
      $pdf = (string)file_get_contents('php://input', false, null, 0, 10 * 1024 * 1024 + 1);
      if (strlen($pdf) > 10 * 1024 * 1024) antwort(['ok' => false, 'fehler' => 'zu_gross'], 413);
      if (!str_starts_with($pdf, '%PDF-')) antwort(['ok' => false, 'fehler' => 'kein_pdf'], 422);
      $ordner = anamnesebogen_ordner();
      if (file_put_contents($ordner . '/erstanamnesebogen.pdf', $pdf, LOCK_EX) === false) antwort(['ok' => false, 'fehler' => 'server'], 500);
      $name = preg_replace('/[^\p{L}\p{N} ._()-]/u', '', text($_GET['name'] ?? '', 120)) ?: 'Erstanamnesebogen.pdf';
      file_put_contents($ordner . '/erstanamnesebogen.json', json_encode(['name' => $name, 'hochgeladen' => gmdate('c')], JSON_UNESCAPED_UNICODE), LOCK_EX);
      antwort(['ok' => true, 'bogen' => anamnesebogen_info()], 201);

    case $methode === 'DELETE' && $pfad === 'admin/anamnesebogen':
      nur_admin();
      @unlink(anamnesebogen_ordner() . '/erstanamnesebogen.pdf'); @unlink(anamnesebogen_ordner() . '/erstanamnesebogen.json');
      antwort(['ok' => true, 'bogen' => anamnesebogen_info()]);

    case $methode === 'DELETE' && preg_match('#^admin/eintraege/([a-z0-9]+)$#', $pfad, $m) === 1:
      nur_admin();
      db()->prepare('DELETE FROM eintraege WHERE id = ?')->execute([$m[1]]);
      antwort(['ok' => true]);

    case $methode === 'GET' && $pfad === 'admin/abo':
      nur_admin();
      $a = admin_daten();
      antwort(['ok' => true, 'url' => rtrim(konfig()['website_url'], '/') . '/api/kalender.ics?token=' . $a['abo_token']]);

    // ---------- Kundenbereich (Kunde) ----------
    // Anmeldung: Website bekommt ein httpOnly-Cookie, die App nutzt "schluessel" als "Authorization: Bearer …".
    case $methode === 'POST' && $pfad === 'kunde/login':
      $d = eingabe();
      $r = kunde_anmelden(text($d['email'] ?? '', 150), (string)($d['passwort'] ?? ''));
      antwort($r, $r['ok'] ? 200 : ($r['fehler'] === 'gesperrt' ? 429 : 401));

    case $methode === 'POST' && $pfad === 'kunde/logout':
      kunde_abmelden(); antwort(['ok' => true]);

    case $methode === 'GET' && $pfad === 'kunde/status':
      $k = angemeldeter_kunde();
      antwort(['ok' => true, 'angemeldet' => (bool)$k, 'kunde' => $k ? kunde_ausgabe($k) : null]);

    // Prüft einen Einladungs- oder Passwort-Link, bevor das Formular gezeigt wird
    case $methode === 'GET' && $pfad === 'kunde/link':
      if (ereignis_zaehlen('kunde_token', 900) >= 10) antwort(['ok' => false, 'fehler' => 'gesperrt'], 429);
      $k = kunde_per_token(text($_GET['token'] ?? '', 100));
      if (!$k) { ereignis_merken('kunde_token'); antwort(['ok' => false, 'fehler' => 'link_ungueltig'], 404); }
      antwort(['ok' => true, 'name' => $k['name'], 'email' => $k['email'], 'art' => $k['token_art'], 'mindestlaenge' => KUNDE_MIN_PASSWORT]);

    case $methode === 'POST' && $pfad === 'kunde/passwort':
      $d = eingabe();
      $r = kunde_passwort_setzen(text($d['token'] ?? '', 100), (string)($d['passwort'] ?? ''));
      antwort($r, $r['ok'] ? 200 : ($r['fehler'] === 'gesperrt' ? 429 : 422));

    // Passwort vergessen: antwortet immer gleich, damit nicht erkennbar ist, ob die E-Mail bekannt ist
    case $methode === 'POST' && $pfad === 'kunde/passwort-vergessen':
      $d = eingabe();
      if (ereignis_zaehlen('kunde_vergessen', 3600) < 5) {
        ereignis_merken('kunde_vergessen');
        $k = kunde_per_email(text($d['email'] ?? '', 150));
        if ($k && !empty($k['passwort_hash'])) passwort_link_senden($k);
        elseif ($k) einladung_senden($k);
      }
      antwort(['ok' => true]);

    case $methode === 'GET' && $pfad === 'kunde/dateien':
      $k = nur_kunde();
      antwort(['ok' => true, 'dateien' => dateien_von($k['id'])]);

    // Datei abrufen: ?anzeigen=1 öffnet PDFs und Bilder im Browser, sonst Download
    case $methode === 'GET' && preg_match('#^kunde/dateien/([a-z0-9]+)$#', $pfad, $m) === 1:
      $k = nur_kunde();
      $d = datei_laden($m[1]);
      if (!$d || $d['kunde_id'] !== $k['id']) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      if (!$d['geoeffnet']) kunden_db()->prepare('UPDATE dateien SET geoeffnet = ? WHERE id = ?')->execute([jetzt_iso(), $d['id']]);
      datei_senden($d, !empty($_GET['anzeigen']));

    // ---------- Kundenbereich (Admin) ----------
    case $methode === 'GET' && $pfad === 'admin/kunden':
      nur_admin();
      antwort(['ok' => true, 'kunden' => kunden_liste()]);

    // Kunde anlegen; mit "einladen": true geht sofort die Einladung per E-Mail raus.
    // Der Link kommt auch in der Antwort zurück, damit Franziska ihn z. B. per Messenger schicken kann.
    case $methode === 'POST' && $pfad === 'admin/kunden':
      nur_admin();
      $d = eingabe();
      $f = kunde_eingabe($d);
      if (isset($f['fehler'])) antwort(['ok' => false, 'fehler' => $f['fehler']], 422);
      $k = kunde_anlegen($f);
      $link = !empty($d['einladen']) ? einladung_senden($k) : null;
      antwort(['ok' => true, 'kunde' => kunde_ausgabe(kunde_laden($k['id']), true), 'einladungslink' => $link], 201);

    case $methode === 'PATCH' && preg_match('#^admin/kunden/([a-z0-9]+)$#', $pfad, $m) === 1:
      nur_admin();
      if (!kunde_laden($m[1])) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      $f = kunde_eingabe(eingabe(), $m[1]);
      if (isset($f['fehler'])) antwort(['ok' => false, 'fehler' => $f['fehler']], 422);
      kunde_aendern($m[1], $f);
      antwort(['ok' => true, 'kunde' => kunde_ausgabe(kunde_laden($m[1]), true)]);

    // Kunde mit allen Dateien endgültig löschen
    case $methode === 'DELETE' && preg_match('#^admin/kunden/([a-z0-9]+)$#', $pfad, $m) === 1:
      nur_admin();
      kunde_loeschen($m[1]);
      antwort(['ok' => true]);

    // Einladung (erneut) senden; funktioniert auch, wenn der Kunde schon ein Passwort hat (dann als neuer Passwort-Link)
    case $methode === 'POST' && preg_match('#^admin/kunden/([a-z0-9]+)/einladen$#', $pfad, $m) === 1:
      nur_admin();
      $k = kunde_laden($m[1]);
      if (!$k) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      antwort(['ok' => true, 'einladungslink' => einladung_senden($k)]);

    case $methode === 'GET' && preg_match('#^admin/kunden/([a-z0-9]+)/dateien$#', $pfad, $m) === 1:
      nur_admin();
      if (!kunde_laden($m[1])) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      antwort(['ok' => true, 'dateien' => dateien_von($m[1])]);

    // Datei hochladen (multipart/form-data): Feld "datei", optional "titel".
    // Der Kunde wird immer benachrichtigt: Zustellung "email" = Datei als Anhang, "zugang" = Hinweis-Mail.
    case $methode === 'POST' && preg_match('#^admin/kunden/([a-z0-9]+)/dateien$#', $pfad, $m) === 1:
      nur_admin();
      $k = kunde_laden($m[1]);
      if (!$k) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      if (empty($_FILES['datei'])) antwort(['ok' => false, 'fehler' => (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 ? 'zu_gross' : 'upload'], 422);
      $d = datei_hochladen($k, $_FILES['datei'], text($_POST['titel'] ?? '', 150));
      if (isset($d['fehler'])) antwort(['ok' => false, 'fehler' => $d['fehler'], 'maxMb' => DATEI_MAX_MB], 422);
      $zugestellt = neue_datei_zustellen($k, $d); // immer: Anhang per E-Mail oder Hinweis-Mail auf den Kundenbereich
      antwort(['ok' => true, 'datei' => datei_ausgabe($d), 'zugestellt' => $zugestellt], 201);

    case $methode === 'GET' && preg_match('#^admin/dateien/([a-z0-9]+)$#', $pfad, $m) === 1:
      nur_admin();
      $d = datei_laden($m[1]);
      if (!$d) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      datei_senden($d, !empty($_GET['anzeigen']));

    case $methode === 'DELETE' && preg_match('#^admin/dateien/([a-z0-9]+)$#', $pfad, $m) === 1:
      nur_admin();
      $d = datei_laden($m[1]);
      if ($d) datei_loeschen($d);
      antwort(['ok' => true]);

    default:
      antwort(['ok' => false, 'fehler' => 'unbekannt'], 404);
  }
} catch (Throwable $t) {
  error_log('AnimaEqui API: ' . $t->getMessage());
  antwort(['ok' => false, 'fehler' => 'server'], 500);
}
