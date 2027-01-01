<?php
// ============================================================
//  Berichte (Protokolle, To-do-Listen ...), Antworten der Kunden und Fotos
//
//  Bericht: aus einer Vorlage (formulare.php) für einen Kunden angelegt.
//    Entwurf  → nur im Admin sichtbar
//    freigegeben → Kunde sieht ihn, lädt die PDF und beantwortet die Nachfragen
//  Zum Kunden gehen nur ausgefüllte Felder aus Abschnitten, die nicht intern sind.
//  Foto: wird verkleinert und ohne Standort- und Kameradaten gespeichert. Der Kunde sieht es,
//    wenn es einzeln freigegeben ist oder in einem freigegebenen Bericht steckt.
// ============================================================

const FOTO_MAX_KANTE = 2000;
const FOTO_KLEIN_KANTE = 480;

// ---------- Berichte ----------
function bericht_laden(string $id): ?array {
  $st = berichte_db()->prepare('SELECT * FROM berichte WHERE id = ?');
  $st->execute([$id]);
  $b = $st->fetch();
  if (!$b) return null;
  foreach (['aufbau', 'werte', 'antwort'] as $f) $b[$f] = json_decode((string)$b[$f], true) ?: [];
  return $b;
}

function bericht_kopf(array $b): array {
  return ['id' => $b['id'], 'titel' => $b['titel'], 'pferd' => $b['pferd'] ?? '', 'datum' => $b['datum'], 'nummer' => (int)$b['nummer'],
    'erstellt' => $b['erstellt'], 'freigegeben' => $b['freigegeben'], 'geoeffnet' => $b['geoeffnet'], 'antwortAm' => $b['antwort_am']];
}
function hat_nachfrage(array $aufbau): bool {
  foreach ($aufbau['abschnitte'] ?? [] as $s) {
    if ($s['wer'] === 'kunde' && $s['felder']) return true;
    if (!$s['intern']) foreach ($s['felder'] as $f) if ($f['typ'] === 'aufgaben') return true;
  }
  return false;
}
// Vollständig, für den Admin
function bericht_admin(array $b): array {
  return bericht_kopf($b) + ['kundeId' => $b['kunde_id'], 'formularId' => $b['formular_id'], 'aufbau' => $b['aufbau'], 'werte' => (object)$b['werte'],
    'antwort' => (object)$b['antwort'], 'antwortGelesen' => $b['antwort_gelesen']];
}
// Für den Kunden: ohne interne Abschnitte und ohne leere Felder des Teams. Einzige Stelle, die das entscheidet (auch für die PDF).
function bericht_fuer_kunde(array $b): array {
  $abschnitte = []; $werte = [];
  foreach ($b['aufbau']['abschnitte'] as $s) {
    if ($s['intern']) continue;
    if ($s['wer'] === 'team') {
      $felder = [];
      foreach ($s['felder'] as $f) {
        if ($f['typ'] === 'info') { if ($f['label'] !== '') $felder[] = $f; continue; }
        $w = $b['werte'][$f['id']] ?? null;
        if ($f['typ'] === 'foto') $w = fotos_vorhandene((array)$w, $b['kunde_id']);
        if (ist_leer($w)) continue;
        $felder[] = $f; $werte[$f['id']] = $w;
      }
      if (!array_filter($felder, fn($f) => $f['typ'] !== 'info')) continue;
      $s['felder'] = $felder;
    }
    unset($s['intern']);
    $abschnitte[] = $s;
  }
  $antwort = $b['antwort'];
  return bericht_kopf($b) + ['aufbau' => ['abschnitte' => $abschnitte, 'fusszeile' => $b['aufbau']['fusszeile'] ?? ''],
    'werte' => (object)$werte, 'antwort' => (object)$antwort, 'nachfrage' => hat_nachfrage(['abschnitte' => array_map(fn($s) => $s + ['intern' => false], $abschnitte)])];
}

function berichte_von(string $kundeId, bool $nurFrei): array {
  $st = berichte_db()->prepare('SELECT id, titel, pferd, datum, nummer, erstellt, freigegeben, geoeffnet, antwort_am, antwort_gelesen, aufbau FROM berichte WHERE kunde_id = ?'
    . ($nurFrei ? ' AND freigegeben IS NOT NULL' : '') . ' ORDER BY datum DESC, erstellt DESC');
  $st->execute([$kundeId]);
  return array_map(fn($b) => bericht_kopf($b) + ['nachfrage' => hat_nachfrage(json_decode($b['aufbau'], true) ?: [])]
    + ($nurFrei ? [] : ['antwortNeu' => $b['antwort_am'] && !$b['antwort_gelesen']]), $st->fetchAll());
}
// Alle Antworten, die im Admin noch niemand geöffnet hat
function antworten_neu(): array {
  $sql = 'SELECT b.*, k.name AS kunde FROM berichte b JOIN kunden k ON k.id = b.kunde_id WHERE b.antwort_am IS NOT NULL AND b.antwort_gelesen IS NULL ORDER BY b.antwort_am DESC';
  return array_map(fn($b) => bericht_kopf($b) + ['kundeId' => $b['kunde_id'], 'kunde' => $b['kunde']], berichte_db()->query($sql)->fetchAll());
}

function bericht_anlegen(array $k, array $formular, array $d): array {
  $pferd = text(skalar($d['pferd'] ?? $k['pferd'] ?? ''), 120);
  $datum = skalar($d['datum'] ?? ''); if (!ist_datum($datum)) $datum = heute()->format('Y-m-d');
  $st = berichte_db()->prepare('SELECT MAX(nummer) FROM berichte WHERE kunde_id = ? AND formular_id = ? AND pferd = ?');
  $st->execute([$k['id'], $formular['id'], $pferd]);
  $id = 'b' . bin2hex(random_bytes(8));
  berichte_db()->prepare('INSERT INTO berichte (id, kunde_id, formular_id, titel, pferd, datum, nummer, aufbau, werte, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$id, $k['id'], $formular['id'], $formular['titel'], $pferd, $datum, (int)$st->fetchColumn() + 1, $formular['aufbau'], '{}', jetzt_iso()]);
  return bericht_laden($id);
}

function bericht_aendern(array $b, array $d): array {
  $pferd = array_key_exists('pferd', $d) ? text(skalar($d['pferd']), 120) : $b['pferd'];
  $datum = ist_datum(skalar($d['datum'] ?? '')) ? $d['datum'] : $b['datum'];
  $nummer = isset($d['nummer']) ? max(1, min(9999, (int)skalar($d['nummer']))) : (int)$b['nummer'];
  $werte = array_key_exists('werte', $d) ? werte_pruefen($b['aufbau'], 'team', $d['werte'], fn($id) => (bool)foto_von_kunde($id, $b['kunde_id'])) : $b['werte'];
  berichte_db()->prepare('UPDATE berichte SET pferd = ?, datum = ?, nummer = ?, werte = ?, geaendert = ? WHERE id = ?')
    ->execute([$pferd, $datum, $nummer, json_encode((object)$werte, JSON_UNESCAPED_UNICODE), jetzt_iso(), $b['id']]);
  return bericht_laden($b['id']);
}
function bericht_hat_inhalt(array $b): bool {
  foreach (bericht_fuer_kunde($b)['aufbau']['abschnitte'] as $s) if ($s['wer'] === 'team') return true;
  return false;
}

// Freigeben und Kunden informieren. Erneutes Freigeben informiert noch einmal.
function bericht_freigeben(array $k, array $b): string {
  berichte_db()->prepare('UPDATE berichte SET freigegeben = COALESCE(freigegeben, ?) WHERE id = ?')->execute([jetzt_iso(), $b['id']]);
  $b = bericht_laden($b['id']);
  $fuer = $b['pferd'] ? " für {$b['pferd']}" : '';
  $frage = hat_nachfrage($b['aufbau']);
  if (($k['zustellung'] ?? 'zugang') === 'email') {
    $pdf = bericht_pdf($b, $k);
    if (strlen($pdf) <= MAIL_ANHANG_MAX_MB * 1024 * 1024) {
      $online = '';
      if ($frage) {
        $online = "\nDu kannst mir direkt online antworten: " . (!empty($k['passwort_hash']) ? rtrim(konfig()['website_url'], '/') . '/kunde/?bericht=' . $b['id']
          : "Lege dafür über diesen Link dein Passwort fest (gültig " . KUNDE_EINLADUNG_TAGE . " Tage):\n" . einladung_senden_link($k)) . "\n";
      }
      mail_mit_anhang($k['email'], "{$b['titel']}$fuer", "Hallo {$k['name']},\n\nim Anhang findest du: {$b['titel']}$fuer vom " . datum_de($b['datum']) . ".\n$online\nViele Grüße\nFranziska Koch, AnimaEqui\n",
        $pdf, bericht_dateiname($b), 'application/pdf');
      return 'email';
    }
  }
  return kunde_benachrichtigen($k, 'Neu im Kundenbereich: ' . $b['titel'],
    "{$b['titel']}$fuer liegt für dich bereit." . ($frage ? ' Ich freue mich auf deine Rückmeldung.' : ''), '/kunde/?bericht=' . $b['id']);
}

function bericht_beantworten(array $k, array $b, mixed $roh): array {
  $erlaubt = function ($id) use ($k) { $f = foto_von_kunde($id, $k['id']); return $f && $f['von'] === 'kunde'; };
  $antwort = werte_pruefen($b['aufbau'], 'kunde', $roh, $erlaubt);
  if (!$antwort) return ['fehler' => 'leer'];
  berichte_db()->prepare('UPDATE berichte SET antwort = ?, antwort_am = ?, antwort_gelesen = NULL WHERE id = ?')
    ->execute([json_encode((object)$antwort, JSON_UNESCAPED_UNICODE), jetzt_iso(), $b['id']]);
  admin_benachrichtigen('Antwort von ' . $k['name'], $k['name'] . ' hat geantwortet: ' . $b['titel'] . ($b['pferd'] ? " für {$b['pferd']}" : ''), '/admin/?bericht=' . $b['id']);
  return bericht_laden($b['id']);
}

function bericht_loeschen(string $id): void { berichte_db()->prepare('DELETE FROM berichte WHERE id = ?')->execute([$id]); }

// Vorschläge für To-do-Listen: Aufgaben aus früheren Listen, zuerst die dieses Kunden
function aufgaben_vorschlaege(string $kundeId): array {
  $st = berichte_db()->prepare('SELECT kunde_id, aufbau, werte FROM berichte ORDER BY CASE WHEN kunde_id = ? THEN 0 ELSE 1 END, datum DESC LIMIT 300');
  $st->execute([$kundeId]);
  $aus = [];
  foreach ($st->fetchAll() as $b) {
    $werte = json_decode($b['werte'], true) ?: [];
    foreach ((json_decode($b['aufbau'], true) ?: [])['abschnitte'] ?? [] as $s) foreach ($s['felder'] as $f) {
      if ($f['typ'] !== 'aufgaben') continue;
      foreach ($werte[$f['id']] ?? [] as $a) {
        $key = mb_strtolower($a['text']);
        // Hinweise anderer Kunden nicht übernehmen, sie können persönlich sein
        $aus[$key] ??= ['text' => $a['text'], 'info' => $b['kunde_id'] === $kundeId ? $a['info'] : '', 'eigene' => $b['kunde_id'] === $kundeId];
      }
    }
    if (count($aus) >= 80) break;
  }
  return array_values($aus);
}

// ---------- Fotos ----------
function foto_laden(string $id): ?array {
  $st = berichte_db()->prepare('SELECT * FROM fotos WHERE id = ?');
  $st->execute([$id]);
  return $st->fetch() ?: null;
}
function foto_von_kunde(string $id, string $kundeId): ?array { $f = foto_laden($id); return $f && $f['kunde_id'] === $kundeId ? $f : null; }
function fotos_vorhandene(array $ids, string $kundeId): array { return array_values(array_filter($ids, fn($id) => is_string($id) && foto_von_kunde($id, $kundeId))); }

function foto_ausgabe(array $f): array {
  return ['id' => $f['id'], 'titel' => $f['titel'] ?? '', 'breite' => (int)$f['breite'], 'hoehe' => (int)$f['hoehe'], 'groesse' => (int)$f['groesse'],
    'von' => $f['von'], 'erstellt' => $f['erstellt'], 'freigegeben' => $f['freigegeben'], 'geoeffnet' => $f['geoeffnet']];
}
function fotos_von(string $kundeId, bool $nurFrei): array {
  $st = berichte_db()->prepare('SELECT * FROM fotos WHERE kunde_id = ?' . ($nurFrei ? ' AND freigegeben IS NOT NULL' : '') . ' ORDER BY erstellt DESC');
  $st->execute([$kundeId]);
  return array_map('foto_ausgabe', $st->fetchAll());
}
// Darf der Kunde dieses Foto sehen?
function foto_sichtbar(array $f, string $kundeId): bool {
  if ($f['kunde_id'] !== $kundeId) return false;
  if ($f['freigegeben'] || $f['von'] === 'kunde') return true;
  $st = berichte_db()->prepare('SELECT id FROM berichte WHERE kunde_id = ? AND freigegeben IS NOT NULL AND werte LIKE ?');
  $st->execute([$kundeId, '%"' . $f['id'] . '"%']);
  foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $b = bericht_fuer_kunde(bericht_laden($id));
    foreach ($b['aufbau']['abschnitte'] as $s) foreach ($s['felder'] as $feld) {
      if ($feld['typ'] === 'foto' && in_array($f['id'], ((array)$b['werte'])[$feld['id']] ?? [], true)) return true;
    }
  }
  return false;
}

// Hochgeladenes Bild prüfen, drehen, verkleinern und als JPEG speichern. Aufnahmeort und Kameradaten fallen dabei weg.
function foto_hochladen(string $kundeId, array $upload, string $titel, string $von): array {
  $bild = bild_einlesen($upload);
  if (is_array($bild)) return $bild;
  $ablage = bin2hex(random_bytes(16)) . '.bin';
  $gross = foto_verkleinern($bild, FOTO_MAX_KANTE); $klein = foto_verkleinern($bild, FOTO_KLEIN_KANTE);
  $gross_jpg = foto_als_jpeg($gross, 82); $klein_jpg = foto_als_jpeg($klein, 78);
  if ($gross_jpg === '' || $klein_jpg === '' || !tresor_schreiben($ablage, $gross_jpg) || !tresor_schreiben($ablage . '.klein', $klein_jpg)) {
    @unlink(dateien_ordner() . '/' . $ablage);
    return ['fehler' => 'speichern'];
  }
  $f = ['id' => 'f' . bin2hex(random_bytes(8)), 'kunde_id' => $kundeId, 'von' => $von, 'titel' => $titel, 'ablage' => $ablage,
    'breite' => imagesx($gross), 'hoehe' => imagesy($gross), 'groesse' => strlen($gross_jpg), 'erstellt' => jetzt_iso()];
  berichte_db()->prepare('INSERT INTO fotos (id, kunde_id, von, titel, ablage, breite, hoehe, groesse, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_values($f));
  return foto_laden($f['id']);
}
// Hochgeladenes Bild prüfen und richtig drehen, auch für Fotos im Website-Editor
function bild_einlesen(array $upload): GdImage|array {
  if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return ['fehler' => in_array($upload['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'zu_gross' : 'upload'];
  }
  if ((int)$upload['size'] > DATEI_MAX_MB * 1024 * 1024) return ['fehler' => 'zu_gross'];
  if (!is_uploaded_file($upload['tmp_name'])) return ['fehler' => 'upload'];
  $i = @getimagesize($upload['tmp_name']);
  if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return ['fehler' => 'bildart'];
  if ($i[0] * $i[1] > 50_000_000) return ['fehler' => 'zu_gross'];
  @ini_set('memory_limit', '512M');
  $bild = match ($i[2]) {
    IMAGETYPE_JPEG => @imagecreatefromjpeg($upload['tmp_name']),
    IMAGETYPE_PNG => @imagecreatefrompng($upload['tmp_name']),
    IMAGETYPE_WEBP => @imagecreatefromwebp($upload['tmp_name']),
  };
  if (!$bild) return ['fehler' => 'bildart'];
  if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
    $lage = (int)((@exif_read_data($upload['tmp_name']) ?: [])['Orientation'] ?? 1);
    $grad = [3 => 180, 6 => -90, 8 => 90][$lage] ?? 0;
    if ($grad) $bild = imagerotate($bild, $grad, 0);
  }
  return $bild;
}
function foto_verkleinern(GdImage $b, int $kante): GdImage {
  $w = imagesx($b); $h = imagesy($b); $f = min(1, $kante / max($w, $h));
  $nw = max(1, (int)round($w * $f)); $nh = max(1, (int)round($h * $f));
  $neu = imagecreatetruecolor($nw, $nh);
  imagefill($neu, 0, 0, imagecolorallocate($neu, 255, 255, 255)); // durchsichtige Bilder bekommen weißen Grund
  imagecopyresampled($neu, $b, 0, 0, 0, 0, $nw, $nh, $w, $h);
  return $neu;
}

function foto_als_jpeg(GdImage $b, int $guete): string { ob_start(); $ok = imagejpeg($b, null, $guete); $d = (string)ob_get_clean(); return $ok ? $d : ''; }

function foto_senden(array $f, bool $klein, bool $laden): never {
  $inhalt = tresor_lesen($f['ablage'] . ($klein ? '.klein' : ''));
  if ($inhalt === null) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
  $name = preg_replace('/[^\p{L}\p{N} _.-]/u', '', $f['titel'] ?: 'Foto ' . substr($f['erstellt'], 0, 10)) . '.jpg';
  bytes_senden($inhalt, 'image/jpeg', $name, !$laden);
}
function bytes_senden(string $daten, string $typ, string $name, bool $anzeigen): never {
  header_remove('Content-Type');
  header('Content-Type: ' . $typ);
  header('Content-Length: ' . strlen($daten));
  header('Content-Disposition: ' . ($anzeigen ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
  header('Cache-Control: private, no-store');
  header('X-Content-Type-Options: nosniff');
  echo $daten;
  exit;
}
function foto_loeschen(array $f): void {
  @unlink(dateien_ordner() . '/' . $f['ablage']); @unlink(dateien_ordner() . '/' . $f['ablage'] . '.klein');
  berichte_db()->prepare('DELETE FROM fotos WHERE id = ?')->execute([$f['id']]);
}
function fotos_freigeben(array $k, array $ids): string {
  $n = 0;
  foreach (array_slice($ids, 0, 60) as $id) {
    $f = is_string($id) ? foto_von_kunde($id, $k['id']) : null;
    if (!$f || $f['freigegeben']) continue;
    berichte_db()->prepare('UPDATE fotos SET freigegeben = ? WHERE id = ?')->execute([jetzt_iso(), $f['id']]); $n++;
  }
  if (!$n) return '';
  return kunde_benachrichtigen($k, $n === 1 ? 'Neues Foto im Kundenbereich' : "$n neue Fotos im Kundenbereich",
    ($n === 1 ? 'Ein neues Foto liegt' : "$n neue Fotos liegen") . ' für dich bereit.', '/kunde/?fotos=1');
}

// Alles zu einem Kunden löschen (wird von kunde_loeschen aufgerufen)
function berichte_kunde_loeschen(string $kundeId): void {
  $db = berichte_db();
  $st = $db->prepare('SELECT * FROM fotos WHERE kunde_id = ?'); $st->execute([$kundeId]);
  foreach ($st->fetchAll() as $f) foto_loeschen($f);
  $db->prepare('DELETE FROM berichte WHERE kunde_id = ?')->execute([$kundeId]);
  $db->prepare('DELETE FROM push_abos WHERE empfaenger = ?')->execute([$kundeId]);
}

// ---------- Aufrufe ----------
// Beantwortet alle Pfade rund um Formulare, Berichte, Fotos und Push. Kehrt nur zurück, wenn keiner passt.
function berichte_routen(string $methode, string $pfad): void {
  $weg = "$methode $pfad"; $m = [];
  $passt = function (string $muster) use ($weg, &$m): bool { return preg_match('#^' . $muster . '$#', $weg, $m) === 1; };
  $fehlt = fn() => antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
  $fehler = fn(string $f) => antwort(['ok' => false, 'fehler' => $f], 422);
  $ID = '([a-z0-9-]{1,40})';

  // --- Push (Kunde und Admin gleich aufgebaut) ---
  if ($passt('(GET|POST) (kunde|admin)/push(/status|/abmelden|/test)?')) {
    if ($m[2] === 'admin') { nur_admin(); $wer = 'admin'; } else $wer = nur_kunde()['id'];
    if ($m[1] === 'GET') { $s = push_schluessel(); antwort(['ok' => true, 'schluessel' => $s['oeffentlich'] ?? null]); }
    $d = eingabe(); $art = $m[3] ?? '';
    if ($art === '/status') antwort(['ok' => true, 'an' => push_ist_an($wer, text(skalar($d['endpunkt'] ?? ''), 1000))]);
    if ($art === '/abmelden') { push_abmelden($wer, text(skalar($d['endpunkt'] ?? ''), 1000)); antwort(['ok' => true]); }
    // Testnachricht nur an dieses Gerät; nennt den genauen Grund, wenn sie nicht rausgeht
    if ($art === '/test') {
      if (ereignis_zaehlen('push_test', 600) >= 10) antwort(['ok' => false, 'fehler' => 'zu_viele'], 429);
      ereignis_merken('push_test'); $grund = null; $e = text(skalar($d['endpunkt'] ?? ''), 1000);
      if ($e === '') $fehler('eingabe');
      $n = push_senden($wer, 'Benachrichtigungen sind eingeschaltet', 'So sieht eine Nachricht von AnimaEqui aus.', $wer === 'admin' ? '/admin/' : '/kunde/', $e, $grund);
      antwort($n ? ['ok' => true] : ['ok' => false, 'fehler' => 'push', 'grund' => $grund]);
    }
    push_anmelden($wer, $d) ? antwort(['ok' => true]) : $fehler('eingabe');
  }

  // --- Kunde ---
  if ($passt('GET kunde/berichte')) antwort(['ok' => true, 'berichte' => berichte_von(nur_kunde()['id'], true)]);
  if ($passt("(GET|POST) kunde/berichte/$ID(/pdf|/antwort)?")) {
    $k = nur_kunde(); $b = bericht_laden($m[2]); $art = $m[3] ?? '';
    if (!$b || $b['kunde_id'] !== $k['id'] || !$b['freigegeben']) $fehlt();
    if ($m[1] === 'POST' && $art === '/antwort') {
      if (ereignis_zaehlen('antwort', 3600) >= 30) antwort(['ok' => false, 'fehler' => 'zu_viele'], 429);
      ereignis_merken('antwort');
      $r = bericht_beantworten($k, $b, eingabe()['werte'] ?? null);
      isset($r['fehler']) ? $fehler($r['fehler']) : antwort(['ok' => true, 'bericht' => bericht_fuer_kunde($r)]);
    }
    if ($m[1] !== 'GET' || $art === '/antwort') return;
    if (!$b['geoeffnet']) berichte_db()->prepare('UPDATE berichte SET geoeffnet = ? WHERE id = ?')->execute([jetzt_iso(), $b['id']]);
    if ($art === '/pdf') bytes_senden(bericht_pdf($b, $k), 'application/pdf', bericht_dateiname($b), !empty($_GET['anzeigen']));
    antwort(['ok' => true, 'bericht' => bericht_fuer_kunde($b)]);
  }
  if ($passt('GET kunde/fotos')) antwort(['ok' => true, 'fotos' => fotos_von(nur_kunde()['id'], true)]);
  // Foto zu einer Nachfrage hochladen (nur, wenn ein freigegebener Bericht danach fragt)
  if ($passt('POST kunde/fotos')) {
    $k = nur_kunde(); $b = bericht_laden(text($_POST['bericht'] ?? '', 40)); $fragt = false;
    if ($b && $b['kunde_id'] === $k['id'] && $b['freigegeben']) foreach ($b['aufbau']['abschnitte'] as $s) foreach ($s['felder'] as $f) if ($s['wer'] === 'kunde' && $f['typ'] === 'foto') $fragt = true;
    if (!$fragt) $fehlt();
    if (ereignis_zaehlen('kundenfoto', 86400) >= 60) antwort(['ok' => false, 'fehler' => 'zu_viele'], 429);
    ereignis_merken('kundenfoto');
    $f = empty($_FILES['foto']) ? ['fehler' => 'upload'] : foto_hochladen($k['id'], $_FILES['foto'], '', 'kunde');
    isset($f['fehler']) ? $fehler($f['fehler']) : antwort(['ok' => true, 'foto' => foto_ausgabe($f)], 201);
  }
  if ($passt("GET kunde/fotos/$ID")) {
    $k = nur_kunde(); $f = foto_laden($m[1]);
    if (!$f || !foto_sichtbar($f, $k['id'])) $fehlt();
    if (!$f['geoeffnet'] && empty($_GET['klein'])) berichte_db()->prepare('UPDATE fotos SET geoeffnet = ? WHERE id = ?')->execute([jetzt_iso(), $f['id']]);
    foto_senden($f, !empty($_GET['klein']), !empty($_GET['laden']));
  }

  // --- Admin: Vorlagen ---
  if ($passt('GET admin/formulare')) { nur_admin(); antwort(['ok' => true, 'formulare' => formulare_liste()]); }
  if ($passt('POST admin/formulare')) {
    nur_admin(); $f = formular_speichern(null, eingabe());
    isset($f['fehler']) ? $fehler($f['fehler']) : antwort(['ok' => true, 'formular' => formular_ausgabe($f)], 201);
  }
  if ($passt("(PATCH|DELETE) admin/formulare/$ID")) {
    nur_admin(); if (!formular_laden($m[2])) $fehlt();
    if ($m[1] === 'DELETE') { berichte_db()->prepare('DELETE FROM formulare WHERE id = ?')->execute([$m[2]]); antwort(['ok' => true]); }
    $f = formular_speichern($m[2], eingabe());
    isset($f['fehler']) ? $fehler($f['fehler']) : antwort(['ok' => true, 'formular' => formular_ausgabe($f)]);
  }

  // --- Admin: Berichte ---
  if ($passt('GET admin/antworten')) { nur_admin(); antwort(['ok' => true, 'antworten' => antworten_neu()]); }
  if ($passt("(GET|POST) admin/kunden/$ID/(berichte|fotos|aufgaben|fotos/freigeben)")) {
    nur_admin(); $k = kunde_laden($m[2]); if (!$k) $fehlt();
    $was = "$m[1] $m[3]";
    if ($was === 'GET berichte') antwort(['ok' => true, 'berichte' => berichte_von($k['id'], false)]);
    if ($was === 'GET aufgaben') antwort(['ok' => true, 'vorschlaege' => aufgaben_vorschlaege($k['id'])]);
    if ($was === 'GET fotos') antwort(['ok' => true, 'fotos' => fotos_von($k['id'], false)]);
    if ($was === 'POST berichte') {
      $d = eingabe(); $f = formular_laden(text(skalar($d['formular'] ?? ''), 40)); if (!$f) $fehlt();
      antwort(['ok' => true, 'bericht' => bericht_admin(bericht_anlegen($k, $f, $d))], 201);
    }
    if ($was === 'POST fotos') {
      $f = empty($_FILES['foto']) ? ['fehler' => (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 ? 'zu_gross' : 'upload'] : foto_hochladen($k['id'], $_FILES['foto'], text($_POST['titel'] ?? '', 150), 'team');
      isset($f['fehler']) ? $fehler($f['fehler']) : antwort(['ok' => true, 'foto' => foto_ausgabe($f)], 201);
    }
    if ($was === 'POST fotos/freigeben') { $z = fotos_freigeben($k, (array)(eingabe()['ids'] ?? [])); antwort(['ok' => true, 'zugestellt' => $z]); }
    return;
  }
  if ($passt("(GET|PATCH|DELETE|POST) admin/berichte/$ID(/pdf|/freigeben|/zurueckziehen)?")) {
    nur_admin(); $b = bericht_laden($m[2]); $k = $b ? kunde_laden($b['kunde_id']) : null; if (!$k) $fehlt();
    $was = $m[1] . ($m[3] ?? '');
    if ($was === 'GET') {
      if ($b['antwort_am'] && !$b['antwort_gelesen']) berichte_db()->prepare('UPDATE berichte SET antwort_gelesen = ? WHERE id = ?')->execute([jetzt_iso(), $b['id']]);
      antwort(['ok' => true, 'bericht' => bericht_admin($b), 'kunde' => kunde_ausgabe($k, true)]);
    }
    if ($was === 'GET/pdf') bytes_senden(bericht_pdf($b, $k, !empty($_GET['intern'])), 'application/pdf', bericht_dateiname($b), true);
    if ($was === 'PATCH') antwort(['ok' => true, 'bericht' => bericht_admin(bericht_aendern($b, eingabe()))]);
    if ($was === 'DELETE') { bericht_loeschen($b['id']); antwort(['ok' => true]); }
    if ($was === 'POST/freigeben') {
      if (!bericht_hat_inhalt($b)) $fehler('leer');
      $z = bericht_freigeben($k, $b); antwort(['ok' => true, 'zugestellt' => $z, 'bericht' => bericht_admin(bericht_laden($b['id']))]);
    }
    if ($was === 'POST/zurueckziehen') {
      berichte_db()->prepare('UPDATE berichte SET freigegeben = NULL, geoeffnet = NULL WHERE id = ?')->execute([$b['id']]);
      antwort(['ok' => true, 'bericht' => bericht_admin(bericht_laden($b['id']))]);
    }
    return;
  }

  // --- Admin: Fotos ---
  if ($passt("(GET|PATCH|DELETE) admin/fotos/$ID")) {
    nur_admin(); $f = foto_laden($m[2]); if (!$f) $fehlt();
    if ($m[1] === 'GET') foto_senden($f, !empty($_GET['klein']), !empty($_GET['laden']));
    if ($m[1] === 'DELETE') { foto_loeschen($f); antwort(['ok' => true]); }
    $d = eingabe();
    if (isset($d['titel'])) berichte_db()->prepare('UPDATE fotos SET titel = ? WHERE id = ?')->execute([text(skalar($d['titel']), 150), $f['id']]);
    if (($d['freigegeben'] ?? null) === false) berichte_db()->prepare('UPDATE fotos SET freigegeben = NULL WHERE id = ?')->execute([$f['id']]);
    antwort(['ok' => true, 'foto' => foto_ausgabe(foto_laden($f['id']))]);
  }
}
