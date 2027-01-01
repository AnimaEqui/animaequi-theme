<?php
// ============================================================
//  Kundenbereich: Kundenzugänge und geteilte Dateien
//
//  - Bei der Terminbuchung wählt der Kunde, wie er Unterlagen (z. B. Trainings-
//    oder Fütterungspläne) bekommt: "zugang" (Kundenbereich) oder "email" (als Anhang).
//    Die Buchung legt den Kunden an bzw. verknüpft ihn über die E-Mail-Adresse.
//    Bestätigt Franziska den Termin, bekommt ein Kunde mit "zugang" seinen
//    Einladungslink (14 Tage gültig) und wählt damit sein eigenes Passwort.
//  - Franziska kann Kunden auch selbst im Admin anlegen.
//  - Kunden können sich selbst registrieren. Bis sie den Link aus der E-Mail geöffnet und
//    ein Passwort festgelegt haben, bleibt der Eintrag "unbestaetigt": im Admin nicht sichtbar
//    und nach Ablauf des Links gelöscht.
//  - Anmeldung mit E-Mail und Passwort. Die Sitzung ist ein zufälliger Schlüssel,
//    der nur als Hash in der Datenbank steht. Website: httpOnly-Cookie,
//    App: derselbe Schlüssel als "Authorization: Bearer …".
//  - Dateien liegen im Datenordner (außerhalb des Themes, von außen gesperrt)
//    und werden nur über die API an den berechtigten Kunden ausgeliefert.
// ============================================================

const KUNDE_COOKIE = 'animaequi_kunde';
const KUNDE_SITZUNG_TAGE = 30;
const KUNDE_EINLADUNG_TAGE = 14;
const KUNDE_RESET_MINUTEN = 120;
const KUNDE_MIN_PASSWORT = 10;
const KUNDE_MAX_FEHLVERSUCHE = 20; // pro Konto in 15 Minuten, von allen Rechnern zusammen. „Passwort vergessen“ geht trotzdem.
const DATEI_MAX_MB = 20;
const MAIL_ANHANG_MAX_MB = 10; // größere Dateien gehen per E-Mail als Link zum Kundenbereich
const ZUSTELLUNGEN = ['zugang', 'email'];
// Erlaubte Dateiarten: Endung => Inhaltstyp, mit dem die Datei ausgeliefert wird
const DATEI_TYPEN = [
  'pdf' => 'application/pdf',
  'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic',
  'doc' => 'application/msword',
  'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'xls' => 'application/vnd.ms-excel',
  'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  'odt' => 'application/vnd.oasis.opendocument.text',
  'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
  'txt' => 'text/plain; charset=utf-8',
];
// Diese Arten darf der Browser direkt anzeigen (alle anderen werden heruntergeladen)
const DATEI_ANZEIGEN = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

function kunden_tabellen(PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS kunden (
    id VARCHAR(40) NOT NULL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    pferd VARCHAR(120) NULL,
    notiz VARCHAR(500) NULL,
    zustellung VARCHAR(10) NOT NULL DEFAULT 'zugang',
    passwort_hash VARCHAR(255) NULL,
    token_hash CHAR(64) NULL,
    token_art VARCHAR(12) NULL,
    token_bis INTEGER NULL,
    erstellt VARCHAR(25) NOT NULL,
    zuletzt VARCHAR(25) NULL
  )");
  $pdo->exec("CREATE TABLE IF NOT EXISTS kunden_sitzungen (
    schluessel_hash CHAR(64) NOT NULL PRIMARY KEY,
    kunde_id VARCHAR(40) NOT NULL,
    bis INTEGER NOT NULL
  )");
  $pdo->exec("CREATE TABLE IF NOT EXISTS dateien (
    id VARCHAR(40) NOT NULL PRIMARY KEY,
    kunde_id VARCHAR(40) NOT NULL,
    titel VARCHAR(150) NOT NULL,
    dateiname VARCHAR(200) NOT NULL,
    endung VARCHAR(10) NOT NULL,
    groesse INTEGER NOT NULL,
    ablage VARCHAR(80) NOT NULL,
    erstellt VARCHAR(25) NOT NULL,
    geoeffnet VARCHAR(25) NULL
  )");
  try { $pdo->exec("ALTER TABLE kunden ADD COLUMN unbestaetigt INTEGER NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
  try { $pdo->exec("CREATE UNIQUE INDEX idx_kunden_email ON kunden (email)"); } catch (Throwable $e) {}
  try { $pdo->exec("CREATE INDEX idx_dateien_kunde ON dateien (kunde_id)"); } catch (Throwable $e) {}
}

function kunden_db(): PDO {
  static $fertig = false;
  $pdo = db();
  if (!$fertig) { kunden_tabellen($pdo); $fertig = true; }
  return $pdo;
}

function jetzt_iso(): string { return gmdate('c'); }
function email_normal(string $e): string { return mb_strtolower(trim($e)); }
function zufall_schluessel(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }

// ---------- Kunden (Admin) ----------
function kunde_ausgabe(array $k, bool $admin = false): array {
  $a = ['id' => $k['id'], 'name' => $k['name'], 'email' => $k['email'], 'pferd' => $k['pferd'] ?? '', 'zustellung' => $k['zustellung'] ?? 'zugang'];
  if ($admin) {
    $a += ['notiz' => $k['notiz'] ?? '', 'erstellt' => $k['erstellt'], 'zuletztAngemeldet' => $k['zuletzt'],
      'zugangAktiv' => !empty($k['passwort_hash']),
      'einladungOffen' => empty($k['passwort_hash']) && ($k['token_art'] ?? '') === 'einladung' && (int)$k['token_bis'] > time(),
      'dateien' => (int)($k['dateien'] ?? 0)];
  }
  return $a;
}

function kunde_laden(string $id): ?array {
  $st = kunden_db()->prepare('SELECT * FROM kunden WHERE id = ?');
  $st->execute([$id]);
  return $st->fetch() ?: null;
}
function kunde_per_email(string $email): ?array {
  $st = kunden_db()->prepare('SELECT * FROM kunden WHERE email = ?');
  $st->execute([email_normal($email)]);
  return $st->fetch() ?: null;
}

function kunden_liste(): array {
  $sql = 'SELECT k.*, (SELECT COUNT(*) FROM dateien d WHERE d.kunde_id = k.id) AS dateien FROM kunden k WHERE k.unbestaetigt = 0 ORDER BY k.name';
  return array_map(fn($k) => kunde_ausgabe($k, true), kunden_db()->query($sql)->fetchAll());
}

// Prüft Eingaben für Anlegen und Ändern. Gibt Fehlercode oder bereinigte Felder zurück.
function kunde_eingabe(array $d, ?string $id = null): array {
  $f = ['name' => text($d['name'] ?? '', 100), 'email' => email_normal(text($d['email'] ?? '', 150)),
    'pferd' => text($d['pferd'] ?? '', 120), 'notiz' => text($d['notiz'] ?? '', 500),
    'zustellung' => in_array($d['zustellung'] ?? '', ZUSTELLUNGEN, true) ? $d['zustellung'] : 'zugang'];
  if ($f['name'] === '' || !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) return ['fehler' => 'eingabe'];
  $vorhanden = kunde_per_email($f['email']);
  if ($vorhanden && $vorhanden['unbestaetigt']) { kunde_loeschen($vorhanden['id']); $vorhanden = null; }
  if ($vorhanden && $vorhanden['id'] !== $id) return ['fehler' => 'email_vergeben'];
  return $f;
}

function kunde_anlegen(array $f): array {
  $k = $f + ['id' => 'k' . bin2hex(random_bytes(8)), 'erstellt' => jetzt_iso()];
  kunden_db()->prepare('INSERT INTO kunden (id, name, email, pferd, notiz, zustellung, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$k['id'], $k['name'], $k['email'], $k['pferd'], $k['notiz'], $k['zustellung'], $k['erstellt']]);
  return kunde_laden($k['id']);
}

// Bei einer Terminanfrage: Kunden über die E-Mail-Adresse finden oder anlegen und
// die gewählte Zustellung merken (die letzte Wahl gilt). Gibt die Kunden-ID zurück.
function kunde_aus_buchung(array $kunde, string $zustellung): string {
  $zustellung = in_array($zustellung, ZUSTELLUNGEN, true) ? $zustellung : 'email';
  $k = kunde_per_email($kunde['email']);
  if ($k) {
    if ($k['unbestaetigt']) kunden_db()->prepare('UPDATE kunden SET name = ? WHERE id = ?')->execute([$kunde['name'], $k['id']]);
    kunden_db()->prepare('UPDATE kunden SET zustellung = ?, unbestaetigt = 0, pferd = CASE WHEN pferd IS NULL OR pferd = \'\' THEN ? ELSE pferd END WHERE id = ?')
      ->execute([$zustellung, $kunde['pferd'] ?? '', $k['id']]);
    return $k['id'];
  }
  return kunde_anlegen(['name' => $kunde['name'], 'email' => email_normal($kunde['email']), 'pferd' => $kunde['pferd'] ?? '',
    'notiz' => '', 'zustellung' => $zustellung])['id'];
}

// Termin bestätigt: Kunden mit Wahl "zugang", die noch kein Passwort und keine gültige Einladung haben, einladen
function einladung_nach_bestaetigung(array $e): void {
  $id = $e['kunde']['kundeId'] ?? '';
  $k = $id ? kunde_laden($id) : null;
  if (!$k || ($k['zustellung'] ?? '') !== 'zugang' || !empty($k['passwort_hash'])) return;
  if (($k['token_art'] ?? '') === 'einladung' && (int)$k['token_bis'] > time()) return;
  einladung_senden($k);
}

function kunde_aendern(string $id, array $f): void {
  // Neue E-Mail-Adresse: Links an die alte Adresse und offene Anmeldungen gelten nicht mehr
  if ((kunde_laden($id)['email'] ?? '') !== $f['email']) {
    kunden_db()->prepare('UPDATE kunden SET token_hash = NULL, token_art = NULL, token_bis = NULL WHERE id = ?')->execute([$id]);
    kunden_db()->prepare('DELETE FROM kunden_sitzungen WHERE kunde_id = ?')->execute([$id]);
  }
  kunden_db()->prepare('UPDATE kunden SET name = ?, email = ?, pferd = ?, notiz = ?, zustellung = ? WHERE id = ?')
    ->execute([$f['name'], $f['email'], $f['pferd'], $f['notiz'], $f['zustellung'], $id]);
}

// Kunde mit allen Dateien und Sitzungen löschen (Recht auf Löschung)
function kunde_loeschen(string $id): void {
  berichte_kunde_loeschen($id);
  $pdo = kunden_db();
  $st = $pdo->prepare('SELECT ablage FROM dateien WHERE kunde_id = ?');
  $st->execute([$id]);
  foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $ablage) @unlink(dateien_ordner() . '/' . $ablage);
  $pdo->prepare('DELETE FROM dateien WHERE kunde_id = ?')->execute([$id]);
  $pdo->prepare('DELETE FROM kunden_sitzungen WHERE kunde_id = ?')->execute([$id]);
  $pdo->prepare('DELETE FROM kunden WHERE id = ?')->execute([$id]);
}

// Einladungs- oder Passwort-Link erzeugen. Nur der Hash wird gespeichert.
function kunde_token(string $id, string $art): string {
  $t = zufall_schluessel();
  $bis = time() + ($art === 'einladung' ? KUNDE_EINLADUNG_TAGE * 86400 : KUNDE_RESET_MINUTEN * 60);
  kunden_db()->prepare('UPDATE kunden SET token_hash = ?, token_art = ?, token_bis = ? WHERE id = ?')
    ->execute([hash('sha256', $t), $art, $bis, $id]);
  return $t;
}
function kunde_link(string $art, string $token): string {
  return rtrim(konfig()['website_url'], '/') . '/kunde/?' . ($art === 'einladung' ? 'einladung' : 'passwort') . '=' . rawurlencode($token);
}
function kunde_per_token(string $token): ?array {
  if ($token === '' || strlen($token) > 100) return null;
  $st = kunden_db()->prepare('SELECT * FROM kunden WHERE token_hash = ? AND token_bis > ?');
  $st->execute([hash('sha256', $token), time()]);
  return $st->fetch() ?: null;
}

function einladung_senden(array $k): string {
  $link = kunde_link('einladung', kunde_token($k['id'], 'einladung'));
  mail_senden($k['email'], 'Dein Zugang zum AnimaEqui-Kundenbereich',
    "Hallo {$k['name']},\n\n"
    . "Franziska hat dir einen Zugang zum AnimaEqui-Kundenbereich eingerichtet. Dort findest du Unterlagen, die sie für dich und dein Pferd bereitstellt, zum Beispiel Trainings- und Fütterungspläne.\n\n"
    . "Über diesen Link legst du dein Passwort fest (gültig " . KUNDE_EINLADUNG_TAGE . " Tage):\n$link\n\n"
    . "Danach meldest du dich unter " . rtrim(konfig()['website_url'], '/') . "/kunde/ mit deiner E-Mail-Adresse an.\n\n"
    . "Viele Grüße\nFranziska Koch, AnimaEqui\n");
  return $link;
}

// Kunde registriert sich selbst. Die Antwort verrät nie, ob die E-Mail schon bekannt ist:
// neu = Bestätigungslink, vorhanden ohne Passwort = Einladung, vorhanden mit Passwort = Link für ein neues Passwort.
// Gibt einen Fehlercode zurück oder null.
function kunde_registrieren(array $d): ?string {
  $name = text(skalar($d['name'] ?? ''), 60); $pferd = text(skalar($d['pferd'] ?? ''), 60);
  $email = email_normal(text(skalar($d['email'] ?? ''), 150));
  // Der Name steht in der E-Mail: keine Links oder Adressen zulassen
  $link = '#[/@<>]|www\.|https?:|\.[a-z]{2,}\b#iu';
  if (mb_strlen($name) < 2 || preg_match($link, $name) || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'eingabe';
  if (ereignis_zaehlen('kunde_registrieren', 3600) >= 5) return 'zu_viele';
  ereignis_merken('kunde_registrieren');
  foreach (kunden_db()->query('SELECT id FROM kunden WHERE unbestaetigt = 1 AND token_bis < ' . time())->fetchAll(PDO::FETCH_COLUMN) as $id) kunde_loeschen($id);
  $k = kunde_per_email($email);
  // Höchstens alle 10 Minuten eine E-Mail an dieselbe Adresse
  $dauer = ($k['token_art'] ?? '') === 'einladung' ? KUNDE_EINLADUNG_TAGE * 86400 : KUNDE_RESET_MINUTEN * 60;
  if ($k && (int)$k['token_bis'] - $dauer > time() - 600) return null;
  if ($k && !empty($k['passwort_hash'])) { passwort_link_senden($k); return null; }
  if ($k && !$k['unbestaetigt']) { einladung_senden($k); return null; }
  if (!$k) {
    $k = kunde_anlegen(['name' => $name, 'email' => $email, 'pferd' => $pferd, 'notiz' => '', 'zustellung' => 'zugang']);
    kunden_db()->prepare('UPDATE kunden SET unbestaetigt = 1 WHERE id = ?')->execute([$k['id']]);
  }
  mail_senden($k['email'], 'Bitte bestätige deinen Zugang bei AnimaEqui',
    "Hallo {$k['name']},\n\nschön, dass du dir einen persönlichen Zugang bei AnimaEqui anlegst. Über diesen Link bestätigst du deine E-Mail-Adresse und legst dein Passwort fest (gültig " . KUNDE_EINLADUNG_TAGE . " Tage):\n"
    . kunde_link('einladung', kunde_token($k['id'], 'einladung')) . "\n\n"
    . "Wenn du dich nicht registriert hast, ignoriere diese E-Mail einfach. Deine Angaben werden dann automatisch gelöscht.\n\nViele Grüße\nFranziska Koch, AnimaEqui\n");
  return null;
}

function passwort_link_senden(array $k): void {
  $link = kunde_link('passwort', kunde_token($k['id'], 'passwort'));
  mail_senden($k['email'], 'Neues Passwort für den AnimaEqui-Kundenbereich',
    "Hallo {$k['name']},\n\nüber diesen Link legst du ein neues Passwort fest (gültig " . (KUNDE_RESET_MINUTEN / 60) . " Stunden):\n$link\n\n"
    . "Wenn du kein neues Passwort angefordert hast, kannst du diese E-Mail einfach ignorieren.\n\nViele Grüße\nAnimaEqui\n");
}

// Neue Unterlage an den Kunden: je nach Wahl als E-Mail-Anhang oder als Hinweis auf den Kundenbereich.
// Gibt zurück, wie zugestellt wurde: "email" (Anhang), "push" oder "hinweis" (E-Mail mit Link).
function neue_datei_zustellen(array $k, array $d): string {
  $pfad = dateien_ordner() . '/' . $d['ablage'];
  if (($k['zustellung'] ?? 'zugang') === 'email' && $d['groesse'] <= MAIL_ANHANG_MAX_MB * 1024 * 1024) {
    mail_mit_anhang($k['email'], 'Neue Unterlage von AnimaEqui: ' . $d['titel'],
      "Hallo {$k['name']},\n\nim Anhang findest du: {$d['titel']}\n\nViele Grüße\nFranziska Koch, AnimaEqui\n",
      $pfad, $d['dateiname'], DATEI_TYPEN[$d['endung']]);
    return 'email';
  }
  return kunde_benachrichtigen($k, 'Neue Unterlage im Kundenbereich', 'Im Kundenbereich liegt eine neue Unterlage für dich: ' . $d['titel'], '/kunde/');
}

// Neuen Einladungslink erzeugen, ohne eigene E-Mail (für Hinweis-Mails)
function einladung_senden_link(array $k): string { return kunde_link('einladung', kunde_token($k['id'], 'einladung')); }

// ---------- Anmeldung (Kunde) ----------
function kunde_sitzung_anlegen(string $kundeId): string {
  $s = zufall_schluessel(); $bis = time() + KUNDE_SITZUNG_TAGE * 86400;
  $pdo = kunden_db();
  $pdo->prepare('INSERT INTO kunden_sitzungen (schluessel_hash, kunde_id, bis) VALUES (?, ?, ?)')->execute([hash('sha256', $s), $kundeId, $bis]);
  $pdo->prepare('UPDATE kunden SET zuletzt = ? WHERE id = ?')->execute([jetzt_iso(), $kundeId]);
  if (random_int(1, 20) === 1) $pdo->prepare('DELETE FROM kunden_sitzungen WHERE bis < ?')->execute([time()]);
  setcookie(KUNDE_COOKIE, $s, ['expires' => $bis, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')]);
  return $s;
}

function kunde_schluessel(): string {
  $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
  if (preg_match('/^Bearer\s+([A-Za-z0-9_-]{20,100})$/', $h, $m)) return $m[1];
  $c = (string)($_COOKIE[KUNDE_COOKIE] ?? '');
  return preg_match('/^[A-Za-z0-9_-]{20,100}$/', $c) ? $c : '';
}

function angemeldeter_kunde(): ?array {
  static $k = false;
  if ($k !== false) return $k;
  $s = kunde_schluessel();
  if ($s === '') return $k = null;
  $st = kunden_db()->prepare('SELECT k.* FROM kunden_sitzungen s JOIN kunden k ON k.id = s.kunde_id WHERE s.schluessel_hash = ? AND s.bis > ?');
  $st->execute([hash('sha256', $s), time()]);
  return $k = ($st->fetch() ?: null);
}

function nur_kunde(): array {
  $k = angemeldeter_kunde();
  if (!$k) antwort(['ok' => false, 'fehler' => 'nicht_angemeldet'], 401);
  return $k;
}

function kunde_anmelden(string $email, string $passwort): array {
  $konto = konto_kennung($email);
  if (ereignis_zaehlen('kunde_login', 900) >= 8 || ereignis_zaehlen('kunde_login', 900, $konto) >= KUNDE_MAX_FEHLVERSUCHE) return ['ok' => false, 'fehler' => 'gesperrt'];
  $k = kunde_per_email($email);
  // Auch bei unbekannter E-Mail einmal rechnen, damit die Antwortzeit nichts verrät
  if (!empty($k['passwort_hash'])) $ok = password_verify($passwort, $k['passwort_hash']);
  else { password_hash('unbekannt', PASSWORD_DEFAULT); $ok = false; }
  if (!$ok) {
    ereignis_merken('kunde_login'); ereignis_merken('kunde_login', $konto);
    usleep(400000);
    return ['ok' => false, 'fehler' => 'falsch'];
  }
  if (password_needs_rehash($k['passwort_hash'], PASSWORD_DEFAULT)) {
    kunden_db()->prepare('UPDATE kunden SET passwort_hash = ? WHERE id = ?')->execute([password_hash($passwort, PASSWORD_DEFAULT), $k['id']]);
  }
  return ['ok' => true, 'schluessel' => kunde_sitzung_anlegen($k['id']), 'kunde' => kunde_ausgabe($k)];
}

// Passwort über Einladungs- oder Zurücksetzen-Link festlegen. Meldet danach an und beendet alle anderen Sitzungen.
function kunde_passwort_setzen(string $token, string $passwort): array {
  if (ereignis_zaehlen('kunde_token', 900) >= 10) return ['ok' => false, 'fehler' => 'gesperrt'];
  $k = kunde_per_token($token);
  if (!$k) { ereignis_merken('kunde_token'); return ['ok' => false, 'fehler' => 'link_ungueltig']; }
  if (mb_strlen($passwort) < KUNDE_MIN_PASSWORT) return ['ok' => false, 'fehler' => 'passwort_kurz'];
  $pdo = kunden_db();
  $pdo->prepare('UPDATE kunden SET passwort_hash = ?, unbestaetigt = 0, token_hash = NULL, token_art = NULL, token_bis = NULL WHERE id = ?')
    ->execute([password_hash($passwort, PASSWORD_DEFAULT), $k['id']]);
  $pdo->prepare('DELETE FROM kunden_sitzungen WHERE kunde_id = ?')->execute([$k['id']]);
  if ($k['unbestaetigt']) admin_benachrichtigen('Neuer Kundenzugang', $k['name'] . ' hat sich selbst einen Zugang angelegt.', '/admin/');
  return ['ok' => true, 'schluessel' => kunde_sitzung_anlegen($k['id']), 'kunde' => kunde_ausgabe($k)];
}

function kunde_abmelden(): void {
  $s = kunde_schluessel();
  if ($s !== '') kunden_db()->prepare('DELETE FROM kunden_sitzungen WHERE schluessel_hash = ?')->execute([hash('sha256', $s)]);
  setcookie(KUNDE_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
}

// ---------- Dateien ----------
function dateien_ordner(): string {
  $d = (defined('ANIMAEQUI_DATEN') ? ANIMAEQUI_DATEN : __DIR__ . '/../data') . '/kundendateien';
  if (!is_dir($d)) @mkdir($d, 0755, true);
  if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n");
  if (!is_file($d . '/index.php')) @file_put_contents($d . '/index.php', "<?php // leer\n");
  return $d;
}

function datei_ausgabe(array $d): array {
  return ['id' => $d['id'], 'titel' => $d['titel'], 'dateiname' => $d['dateiname'], 'art' => $d['endung'],
    'groesse' => (int)$d['groesse'], 'erstellt' => $d['erstellt'], 'geoeffnet' => $d['geoeffnet'],
    'anzeigbar' => in_array($d['endung'], DATEI_ANZEIGEN, true)];
}

function dateien_von(string $kundeId): array {
  $st = kunden_db()->prepare('SELECT * FROM dateien WHERE kunde_id = ? ORDER BY erstellt DESC');
  $st->execute([$kundeId]);
  return array_map('datei_ausgabe', $st->fetchAll());
}

function datei_laden(string $id): ?array {
  $st = kunden_db()->prepare('SELECT * FROM dateien WHERE id = ?');
  $st->execute([$id]);
  return $st->fetch() ?: null;
}

// Hochgeladene Datei ($_FILES['datei']) prüfen und für einen Kunden ablegen
function datei_hochladen(array $k, array $upload, string $titel): array {
  if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return ['fehler' => in_array($upload['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'zu_gross' : 'upload'];
  }
  if ((int)$upload['size'] > DATEI_MAX_MB * 1024 * 1024) return ['fehler' => 'zu_gross'];
  $name = basename(str_replace('\\', '/', (string)$upload['name']));
  $name = preg_replace('/[\x00-\x1f"\/\\\\<>:|?*]/u', '', $name);
  $endung = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  if (!isset(DATEI_TYPEN[$endung])) return ['fehler' => 'dateiart'];
  if (!is_uploaded_file($upload['tmp_name'])) return ['fehler' => 'upload'];
  // Inhalt grob prüfen: keine HTML-/Skript-Dateien mit falscher Endung
  $kopf = (string)file_get_contents($upload['tmp_name'], false, null, 0, 512);
  if (preg_match('/<\s*(html|script|svg|\?php)/i', $kopf)) return ['fehler' => 'dateiart'];
  $ablage = bin2hex(random_bytes(16)) . '.bin';
  if (!move_uploaded_file($upload['tmp_name'], dateien_ordner() . '/' . $ablage)) return ['fehler' => 'speichern'];
  @chmod(dateien_ordner() . '/' . $ablage, 0600);
  $d = ['id' => 'd' . bin2hex(random_bytes(8)), 'kunde_id' => $k['id'],
    'titel' => $titel !== '' ? $titel : mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 150),
    'dateiname' => mb_substr($name, 0, 200), 'endung' => $endung, 'groesse' => (int)$upload['size'], 'ablage' => $ablage, 'erstellt' => jetzt_iso()];
  kunden_db()->prepare('INSERT INTO dateien (id, kunde_id, titel, dateiname, endung, groesse, ablage, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$d['id'], $d['kunde_id'], $d['titel'], $d['dateiname'], $d['endung'], $d['groesse'], $d['ablage'], $d['erstellt']]);
  return $d + ['geoeffnet' => null];
}

function datei_loeschen(array $d): void {
  @unlink(dateien_ordner() . '/' . $d['ablage']);
  kunden_db()->prepare('DELETE FROM dateien WHERE id = ?')->execute([$d['id']]);
}

// Datei an den Browser oder die App schicken. Beendet die Anfrage.
function datei_senden(array $d, bool $anzeigen): never {
  $pfad = dateien_ordner() . '/' . $d['ablage'];
  if (!is_file($pfad)) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
  $inline = $anzeigen && in_array($d['endung'], DATEI_ANZEIGEN, true);
  $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $d['dateiname']);
  header_remove('Content-Type');
  header('Content-Type: ' . DATEI_TYPEN[$d['endung']]);
  header('Content-Length: ' . filesize($pfad));
  header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($d['dateiname']));
  header('Cache-Control: private, no-store');
  header('X-Content-Type-Options: nosniff');
  readfile($pfad);
  exit;
}
