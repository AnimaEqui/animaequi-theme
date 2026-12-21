<?php
// E-Mails und Kalender-Abo (iCalendar)

function mail_senden(string $an, string $betreff, string $text, string $antwortAn = ''): bool {
  $k = konfig();
  if (!$an || !$k['absender']) return false;
  $kopf = "From: AnimaEqui <{$k['absender']}>\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
  // "Antworten" im Mailprogramm geht direkt an die Absenderin des Kontaktformulars (Adresse ist vorher geprüft)
  if ($antwortAn !== '' && filter_var($antwortAn, FILTER_VALIDATE_EMAIL) && !preg_match('/[\r\n]/', $antwortAn)) $kopf .= "\r\nReply-To: $antwortAn";
  return @mail($an, '=?UTF-8?B?' . base64_encode($betreff) . '?=', $text, $kopf);
}

// Nachricht aus dem Kontaktformular an AnimaEqui weiterleiten
function kontakt_melden(array $n): bool {
  $k = konfig();
  $text = "Neue Nachricht über das Kontaktformular\n\n"
    . "Name: {$n['name']}\nE-Mail: {$n['email']}\n" . ($n['telefon'] !== '' ? "Telefon: {$n['telefon']}\n" : '')
    . "\nNachricht:\n{$n['nachricht']}\n\n"
    . "Einfach auf diese E-Mail antworten, die Antwort geht an {$n['email']}.\n";
  $name = preg_replace('/[\r\n]+/', ' ', mb_substr($n['name'], 0, 60));
  return mail_senden($k['benachrichtigung_an'], "Kontaktanfrage von $name", $text, $n['email']);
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

function kunde_informieren(array $e, string $status, array $E): void {
  $k = konfig();
  if (!$k['kunden_mails'] || empty($e['kunde']['email'])) return;
  $l = ['name' => eintrag_titel($e, $E)];
  $wann = datum_de($e['datum']) . ($e['start'] ? ", {$e['start']} Uhr" : '');
  if ($status === 'bestaetigt') {
    $betreff = 'Dein Termin ist bestätigt';
    $text = "Hallo {$e['kunde']['name']},\n\nich freue mich: Dein Termin ({$l['name']}) am $wann ist bestätigt.\n\n"
      . "Den Erstanamnesebogen sende ich dir an diese E-Mail-Adresse.\n\n"
      . (($zl = eintrag_zahlung($e, $E)) && $zl['paypalUrl'] ? "Bezahlen mit PayPal (" . number_format($zl['betrag'], 2, ',', '.') . " €): {$zl['paypalUrl']}\n\n" : '')
      . "Bis bald\nFranziska Koch\nAnimaEqui\n";
  } else {
    $betreff = 'Deine Terminanfrage';
    $text = "Hallo {$e['kunde']['name']},\n\nleider klappt der Termin am $wann nicht. Schau gern nach einem anderen Termin: {$k['website_url']}/termin/\n\nViele Grüße\nFranziska Koch\nAnimaEqui\n";
  }
  mail_senden($e['kunde']['email'], $betreff, $text);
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
