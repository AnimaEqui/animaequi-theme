<?php
// E-Mails und Kalender-Abo (iCalendar)

// Versand über WordPress (wp_mail, nutzt ein eingerichtetes SMTP-Plugin mit), sonst über PHP mail().
// $anhaenge: Liste von ['pfad' => ..., 'name' => ...]. Gibt zurück, ob die Mail angenommen wurde.
function mail_senden(string $an, string $betreff, string $text, array $anhaenge = []): bool {
  $k = konfig();
  if (!$an || !$k['absender']) return false;
  $anhaenge = array_values(array_filter($anhaenge, fn($a) => is_file($a['pfad'] ?? '')));
  if (function_exists('wp_mail')) {
    // wp_mail kennt nur Dateipfade; für einen sprechenden Dateinamen eine Kopie im Temp-Ordner anlegen
    $dateien = []; $temp = [];
    foreach ($anhaenge as $a) {
      $ziel = sys_get_temp_dir() . '/animaequi-' . bin2hex(random_bytes(4));
      if (@mkdir($ziel) && @copy($a['pfad'], $ziel . '/' . $a['name'])) { $dateien[] = $ziel . '/' . $a['name']; $temp[] = $ziel; }
      else $dateien[] = $a['pfad'];
    }
    $ok = wp_mail($an, $betreff, $text, ["From: AnimaEqui <{$k['absender']}>", 'Content-Type: text/plain; charset=UTF-8'], $dateien);
    foreach ($temp as $t) { array_map('unlink', glob($t . '/*') ?: []); @rmdir($t); }
    return (bool)$ok;
  }
  $kopf = "From: AnimaEqui <{$k['absender']}>\r\nMIME-Version: 1.0";
  if (!$anhaenge) {
    $kopf .= "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    $body = $text;
  } else {
    $grenze = 'ae-' . bin2hex(random_bytes(12));
    $kopf .= "\r\nContent-Type: multipart/mixed; boundary=\"$grenze\"";
    $body = "--$grenze\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$text\r\n";
    foreach ($anhaenge as $a) {
      $name = '=?UTF-8?B?' . base64_encode($a['name']) . '?=';
      $body .= "--$grenze\r\nContent-Type: " . ($a['typ'] ?? 'application/pdf') . "; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n"
        . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n" . chunk_split(base64_encode((string)file_get_contents($a['pfad']))) ;
    }
    $body .= "--$grenze--\r\n";
  }
  return @mail($an, '=?UTF-8?B?' . base64_encode($betreff) . '?=', $body, $kopf);
}

// ---------- Erstanamnesebogen ----------
// Hochgeladen im Admin-Kalender (liegt bei den Termindaten, übersteht Theme-Updates).
// Ersatzweise eine Datei im Theme unter assets/dokumente/erstanamnesebogen.pdf.
function anamnesebogen_ordner(): string { return defined('ANIMAEQUI_DATEN') ? ANIMAEQUI_DATEN : __DIR__ . '/../data'; }
function anamnesebogen_pfad(): ?string {
  foreach ([anamnesebogen_ordner() . '/erstanamnesebogen.pdf', __DIR__ . '/../../assets/dokumente/erstanamnesebogen.pdf'] as $f) if (is_file($f)) return $f;
  return null;
}
function anamnesebogen_info(): array {
  $f = anamnesebogen_pfad();
  if (!$f) return ['vorhanden' => false];
  $meta = json_decode((string)@file_get_contents(anamnesebogen_ordner() . '/erstanamnesebogen.json'), true) ?: [];
  return ['vorhanden' => true, 'name' => $meta['name'] ?? 'Erstanamnesebogen.pdf', 'groesse' => filesize($f),
    'hochgeladen' => $meta['hochgeladen'] ?? gmdate('c', (int)filemtime($f)), 'quelle' => str_starts_with($f, anamnesebogen_ordner()) ? 'admin' : 'theme'];
}
function anamnesebogen_anhang(): ?array {
  $f = anamnesebogen_pfad();
  return $f ? ['pfad' => $f, 'name' => 'AnimaEqui-Erstanamnesebogen.pdf', 'typ' => 'application/pdf'] : null;
}
// Hat diese E-Mail-Adresse den Bogen schon einmal bekommen (bei einem anderen Termin)?
function anamnesebogen_schon_gesendet(string $email, string $ausser_id): bool {
  $st = db()->prepare('SELECT kunde FROM eintraege WHERE bogen_gesendet IS NOT NULL AND id <> ?'); $st->execute([$ausser_id]);
  foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $k) {
    $k = json_decode((string)$k, true);
    if (strcasecmp(trim($k['email'] ?? ''), trim($email)) === 0) return true;
  }
  return false;
}
function anamnesebogen_vermerken(string $id): void {
  db()->prepare('UPDATE eintraege SET bogen_gesendet = ? WHERE id = ?')->execute([gmdate('c'), $id]);
}
function bogen_bitte(): string {
  return "Im Anhang findest du meinen Erstanamnesebogen. Bitte füll ihn vor dem Termin aus und schick ihn mir als Antwort auf diese E-Mail zurück"
    . " (ein Foto oder Scan genügt) oder gib ihn mir beim Termin. So kann ich mich gut auf dich und dein Pferd vorbereiten.\n\n";
}
// Bogen einzeln (erneut) senden, z. B. per Knopf im Admin-Kalender
function anamnesebogen_senden(array $e): array {
  $anh = anamnesebogen_anhang();
  if (!$anh) return ['gesendet' => false, 'grund' => 'kein_bogen'];
  if (empty($e['kunde']['email'])) return ['gesendet' => false, 'grund' => 'keine_email'];
  $text = "Hallo {$e['kunde']['name']},\n\n" . bogen_bitte() . "Bis bald\nFranziska Koch\nAnimaEqui\n";
  $ok = mail_senden($e['kunde']['email'], 'Dein Erstanamnesebogen', $text, [$anh]);
  if ($ok) anamnesebogen_vermerken($e['id']);
  return ['gesendet' => $ok, 'anhang' => $ok, 'grund' => $ok ? null : 'mail_fehler'];
}

// E-Mail mit einer Datei im Anhang (Unterlagen für Kunden mit Zustellung "email")
function mail_mit_anhang(string $an, string $betreff, string $text, string $pfad, string $dateiname, string $typ): void {
  $k = konfig();
  if (!$an || !$k['absender'] || !is_file($pfad)) return;
  $grenze = 'ae' . bin2hex(random_bytes(12));
  $name = '=?UTF-8?B?' . base64_encode($dateiname) . '?=';
  $kopf = "From: AnimaEqui <{$k['absender']}>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$grenze\"";
  $body = "--$grenze\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$text\r\n"
    . "--$grenze\r\nContent-Type: " . strtok($typ, ';') . "; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n"
    . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n" . chunk_split(base64_encode((string)file_get_contents($pfad))) . "--$grenze--\r\n";
  @mail($an, '=?UTF-8?B?' . base64_encode($betreff) . '?=', $body, $kopf);
}

function datum_de(string $iso): string {
  $wt = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
  $d = new DateTimeImmutable($iso);
  return $wt[(int)$d->format('w')] . ', ' . $d->format('d.m.Y');
}

function neue_anfrage_melden(array $e, array $E): void {
  $k = konfig();
  $zeit = $e['start'] ? "{$e['start']}–{$e['ende']} Uhr" : 'Wunsch: ' . ($e['wunschzeit'] ?? 'egal');
  $kd = $e['kunde'];
  $text = ($e['typ'] === 'sonderanfrage' ? "Neue SONDERANFRAGE\n\n" : "Neue Terminanfrage\n\n")
    . datum_de($e['datum']) . ", $zeit\n" . eintrag_titel($e, $E) . "\n"
    . 'Dauer ca. ' . eintrag_dauer($e, $E) . ' Min., Leistungen ' . number_format(eintrag_preis($e, $E), 2, ',', '.') . " €\n"
    . (($fk = fahrtkosten_berechnen($e['plz'], $E)) ? "Entfernung {$fk['km']} km, Fahrtkosten: "
      . (!$fk['euro'] ? 'kostenfrei' : (($e['typ'] === 'buchung' && !empty($E['fahrtkosten']['entfaelltBeiVorschlag'])) ? 'entfallen (Vorschlagstermin)' : number_format($fk['euro'], 2, ',', '.') . ' €')) . "\n" : '') . "\n"
    . (($zl = eintrag_zahlung($e, $E)) && $zl['name'] ? "Zahlungsart: {$zl['name']}" . ($zl['aufschlag'] ? ' (zzgl. ' . number_format($zl['aufschlag'], 2, ',', '.') . ' €)' : '')
      . ', Gesamt ' . number_format($zl['betrag'], 2, ',', '.') . " €\n\n" : '')
    . "Name: {$kd['name']}\nPferd: " . ($kd['pferd'] ?? '') . "\nTelefon: " . ($kd['telefon'] ?? '') . "\nE-Mail: {$kd['email']}\n"
    . "Adresse: {$kd['adresse']}\n\n" . ($e['nachricht'] ? "Nachricht:\n{$e['nachricht']}\n\n" : '')
    . "Bestätigen im Admin-Kalender: {$k['website_url']}/admin/\n";
  mail_senden($k['benachrichtigung_an'], 'Neue Terminanfrage – ' . datum_de($e['datum']), $text);
}

// Eingangsbestätigung direkt nach der Anfrage (Kunde)
function anfrage_bestaetigen(array $e, array $E): bool {
  $k = konfig();
  if (empty($k['kunden_mails']) || empty($e['kunde']['email'])) return false;
  $wann = datum_de($e['datum']) . ($e['start'] ? ", {$e['start']}–{$e['ende']} Uhr" : ' (Wunschzeit: ' . ($e['wunschzeit'] ?? 'egal') . ')');
  $zl = eintrag_zahlung($e, $E);
  $text = "Hallo {$e['kunde']['name']},\n\ndanke für deine Anfrage! Sie ist bei mir angekommen:\n\n"
    . "$wann\n" . eintrag_titel($e, $E) . ' (ca. ' . eintrag_dauer($e, $E) . " Min.)\n"
    . "Adresse: {$e['kunde']['adresse']}\n"
    . (!empty($e['kunde']['pferd']) ? "Pferd: {$e['kunde']['pferd']}\n" : '')
    . ($zl && $zl['name'] ? "Zahlungsart: {$zl['name']}, Gesamt " . number_format($zl['betrag'], 2, ',', '.') . " €\n" : '')
    . "\nDas ist noch keine Terminzusage. Ich prüfe den Termin und melde mich mit einer Bestätigung bei dir."
    . " Mit der Bestätigung bekommst du auch meinen Erstanamnesebogen.\n\n"
    . "Wenn sich etwas ändert, antworte einfach auf diese E-Mail.\n\nViele Grüße\nFranziska Koch\nAnimaEqui\n";
  return mail_senden($e['kunde']['email'], 'Deine Terminanfrage ist eingegangen', $text);
}

// Bestätigung oder Absage an den Kunden. Bei der Bestätigung hängt der Erstanamnesebogen an
// (nur beim ersten bestätigten Termin einer E-Mail-Adresse, außer anamnesebogen_nur_neukunden = false).
// Ergebnis geht an den Admin-Kalender zurück, damit Franziska sieht, was verschickt wurde.
function kunde_informieren(array $e, string $status, array $E): array {
  $k = konfig();
  if (empty($k['kunden_mails'])) return ['gesendet' => false, 'grund' => 'kunden_mails_aus'];
  if (empty($e['kunde']['email'])) return ['gesendet' => false, 'grund' => 'keine_email'];
  $l = ['name' => eintrag_titel($e, $E)];
  $wann = datum_de($e['datum']) . ($e['start'] ? ", {$e['start']} Uhr" : '');
  $anhaenge = []; $bogen = null;
  if ($status === 'bestaetigt') {
    $neu = !($k['anamnesebogen_nur_neukunden'] ?? true) || !anamnesebogen_schon_gesendet($e['kunde']['email'], $e['id']);
    if ($neu) { $bogen = anamnesebogen_anhang(); if ($bogen) $anhaenge[] = $bogen; }
    $betreff = 'Dein Termin ist bestätigt';
    $text = "Hallo {$e['kunde']['name']},\n\nich freue mich: Dein Termin ({$l['name']}) am $wann ist bestätigt.\n"
      . (!empty($e['kunde']['adresse']) ? "Ich komme zu: {$e['kunde']['adresse']}\n" : '') . "\n"
      . ($bogen ? bogen_bitte() : ($neu ? "Meinen Erstanamnesebogen schicke ich dir noch in einer eigenen E-Mail.\n\n" : ''))
      . (($zl = eintrag_zahlung($e, $E)) && $zl['paypalUrl'] ? "Bezahlen mit PayPal (" . number_format($zl['betrag'], 2, ',', '.') . " €): {$zl['paypalUrl']}\n\n" : '')
      . "Falls du den Termin nicht wahrnehmen kannst, sag mir bitte möglichst früh Bescheid (Antwort auf diese E-Mail oder 08285 9289083).\n\n"
      . "Bis bald\nFranziska Koch\nAnimaEqui\n";
  } else {
    $neu = false;
    $betreff = 'Deine Terminanfrage';
    $text = "Hallo {$e['kunde']['name']},\n\nleider klappt der Termin am $wann nicht. Schau gern nach einem anderen Termin: {$k['website_url']}/termin/\n\nViele Grüße\nFranziska Koch\nAnimaEqui\n";
  }
  $ok = mail_senden($e['kunde']['email'], $betreff, $text, $anhaenge);
  if ($ok && $bogen) anamnesebogen_vermerken($e['id']);
  return ['gesendet' => $ok, 'anhang' => $ok && (bool)$bogen,
    'grund' => !$ok ? 'mail_fehler' : ($status === 'bestaetigt' && $neu && !$bogen ? 'kein_bogen' : ($status === 'bestaetigt' && !$neu ? 'bestandskunde' : null))];
}

function ics_erzeugen(array $eintraege, array $E): string {
  $esc = fn($s) => str_replace(["\\", ",", ";", "\n"], ["\\\\", "\\,", "\\;", "\\n"], (string)$s);
  $z = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//AnimaEqui//Termine//DE', 'CALSCALE:GREGORIAN',
    'X-WR-CALNAME:AnimaEqui Termine', 'X-WR-TIMEZONE:Europe/Berlin', 'REFRESH-INTERVAL;VALUE=DURATION:PT15M'];
  $stamp = gmdate('Ymd\THis\Z');
  foreach ($eintraege as $e) {
    if (in_array($e['status'], ['abgelehnt', 'storniert'], true) || !$e['start']) continue;
    $titel = $e['typ'] === 'blocker' ? ($e['notiz'] ?: 'Blocker')
      : ($e['status'] === 'offen' ? '[Anfrage] ' : '') . eintrag_titel($e, $E) . ($e['kunde'] ? ' – ' . $e['kunde']['name'] : '');
    $z[] = 'BEGIN:VEVENT'; $z[] = 'UID:' . $e['id'] . '@animaequi'; $z[] = 'DTSTAMP:' . $stamp;
    $tag = str_replace('-', '', $e['datum']);
    if ($e['ganzerTag']) {
      $z[] = 'DTSTART;VALUE=DATE:' . $tag;
      $z[] = 'DTEND;VALUE=DATE:' . (new DateTimeImmutable($e['datum']))->modify('+1 day')->format('Ymd');
    } else {
      $z[] = 'DTSTART;TZID=Europe/Berlin:' . $tag . 'T' . str_replace(':', '', $e['start']) . '00';
      $z[] = 'DTEND;TZID=Europe/Berlin:' . $tag . 'T' . str_replace(':', '', $e['ende']) . '00';
    }
    $z[] = 'SUMMARY:' . $esc($titel);
    if ($e['kunde']) {
      $z[] = 'LOCATION:' . $esc($e['kunde']['adresse'] ?? ('PLZ ' . $e['plz']));
      $z[] = 'DESCRIPTION:' . $esc(implode("\n", array_filter([
        !empty($e['kunde']['pferd']) ? 'Pferd: ' . $e['kunde']['pferd'] : '',
        !empty($e['kunde']['telefon']) ? 'Tel: ' . $e['kunde']['telefon'] : '',
        $e['kunde']['email'] ?? '', $e['nachricht'] ?? ''])));
    }
    $z[] = 'END:VEVENT';
  }
  $z[] = 'END:VCALENDAR';
  return implode("\r\n", $z) . "\r\n";
}
