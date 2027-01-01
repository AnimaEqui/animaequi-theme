<?php
// Admin-Zugang: Benutzername und Passwort-Hash in admin.php (Datenordner), Sitzung per Cookie.
// Zugang vergessen: Einmal-Link per E-Mail an die Adresse aus config.php oder über WordPress
// (Einstellungen → AnimaEqui-Zugang, siehe functions.php). Termine, Kunden und Kalender-Abo bleiben unverändert.

const ADMIN_MIN_PASSWORT = 12;
const ADMIN_LINK_MINUTEN = 60;
const ADMIN_MAX_FEHLVERSUCHE = 30; // in 15 Minuten, von allen Rechnern zusammen. „Zugang vergessen“ geht trotzdem.
const ADMIN_MAIL_PAUSE = 300; // Sekunden zwischen zwei Mails, egal von wem angefordert

// Gespeichert als PHP-Datei, die beim direkten Aufruf sofort abbricht (doppelter Schutz neben .htaccess)
function admin_datei(): string { return (defined('ANIMAEQUI_DATEN') ? ANIMAEQUI_DATEN : __DIR__ . '/../data') . '/admin.php'; }
function admin_daten(): ?array {
  $f = admin_datei();
  if (!is_file($f)) return null;
  $inhalt = file_get_contents($f);
  return json_decode(substr($inhalt, strpos($inhalt, "\n") + 1), true);
}
function admin_speichern(array $d): void {
  file_put_contents(admin_datei(), "<?php exit; ?>\n" . json_encode($d, JSON_PRETTY_PRINT), LOCK_EX);
  @chmod(admin_datei(), 0600);
}

function sitzung_starten(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  session_name('animaequi_admin');
  session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
  ]);
  session_start();
}

function ist_admin(): bool {
  sitzung_starten();
  if (empty($_SESSION['admin'])) return false;
  // Nach 12 Stunden Inaktivität abmelden
  if (time() - ($_SESSION['zuletzt'] ?? 0) > 12 * 3600) { $_SESSION = []; return false; }
  // Wurde der Zugang neu festgelegt, gelten ältere Anmeldungen auf anderen Geräten nicht mehr
  if (($_SESSION['stand'] ?? '') !== (admin_daten()['stand'] ?? '')) { $_SESSION = []; return false; }
  $_SESSION['zuletzt'] = time();
  return true;
}

function nur_admin(): void { if (!ist_admin()) antwort(['ok' => false, 'fehler' => 'nicht_angemeldet'], 401); }

function anmelden(string $benutzer, string $passwort): array {
  $konto = konto_kennung('admin');
  if (ereignis_zaehlen('login_fehler', 900) >= 5 || ereignis_zaehlen('login_fehler', 900, $konto) >= ADMIN_MAX_FEHLVERSUCHE) return ['ok' => false, 'fehler' => 'gesperrt'];
  $a = admin_daten();
  if (!$a || !hash_equals($a['benutzer'], $benutzer) || !password_verify($passwort, $a['hash'])) {
    ereignis_merken('login_fehler'); ereignis_merken('login_fehler', $konto);
    usleep(400000);
    return ['ok' => false, 'fehler' => 'falsch'];
  }
  if (password_needs_rehash($a['hash'], PASSWORD_DEFAULT)) { $a['hash'] = password_hash($passwort, PASSWORD_DEFAULT); admin_speichern($a); }
  admin_sitzung_beginnen($a);
  return ['ok' => true];
}

function admin_sitzung_beginnen(array $a): void {
  sitzung_starten();
  session_regenerate_id(true);
  $_SESSION['admin'] = true; $_SESSION['zuletzt'] = time(); $_SESSION['stand'] = $a['stand'] ?? '';
}

// ---------- Zugang vergessen ----------
// Neuer Einmal-Link; ein älterer Link gilt danach nicht mehr. Gespeichert wird nur der Hash.
function admin_link_erzeugen(): ?string {
  $a = admin_daten();
  if (!$a) return null;
  $token = bin2hex(random_bytes(32));
  $a['link_hash'] = hash('sha256', $token);
  $a['link_bis'] = time() + ADMIN_LINK_MINUTEN * 60;
  admin_speichern($a);
  return $token;
}

function admin_link_gueltig(string $token): bool {
  $a = admin_daten();
  return $token !== '' && $a && !empty($a['link_hash']) && (int)($a['link_bis'] ?? 0) > time()
    && hash_equals($a['link_hash'], hash('sha256', $token));
}

// Schickt Benutzername und Link immer an die fest hinterlegte Adresse, nie an eine eingegebene
function admin_zugang_mailen(): array {
  $a = admin_daten();
  if (!$a) return ['ok' => false, 'fehler' => 'nicht_eingerichtet'];
  if (ereignis_zaehlen('admin_vergessen', 3600) >= 5 || time() - (int)($a['mail_zeit'] ?? 0) < ADMIN_MAIL_PAUSE) return ['ok' => false, 'fehler' => 'zu_viele'];
  ereignis_merken('admin_vergessen');
  $token = admin_link_erzeugen();
  $k = konfig();
  $gesendet = mail_senden($k['benachrichtigung_an'], 'Admin-Zugang zurücksetzen',
    "Hallo,\n\nfür den Admin-Bereich von AnimaEqui wurde ein neuer Zugang angefordert.\n\n"
    . "Dein Benutzername: {$a['benutzer']}\n\n"
    . "Neues Passwort festlegen (der Link gilt " . ADMIN_LINK_MINUTEN . " Minuten und nur einmal):\n"
    . rtrim($k['website_url'], '/') . "/admin/?zugang=$token\n\n"
    . "Termine, Kunden und Unterlagen bleiben erhalten.\n\n"
    . "Du hast das nicht angefordert? Dann musst du nichts tun, dein bisheriger Zugang gilt weiter.\n");
  if (!$gesendet) return ['ok' => false, 'fehler' => 'mail'];
  $a = admin_daten(); $a['mail_zeit'] = time(); admin_speichern($a);
  return ['ok' => true, 'an' => $k['benachrichtigung_an'], 'gueltigMinuten' => ADMIN_LINK_MINUTEN];
}

function admin_link_pruefen(string $token): array {
  if (ereignis_zaehlen('admin_token', 900) >= 10) return ['ok' => false, 'fehler' => 'gesperrt'];
  if (!admin_link_gueltig($token)) { ereignis_merken('admin_token'); return ['ok' => false, 'fehler' => 'link_ungueltig']; }
  return ['ok' => true, 'benutzer' => admin_daten()['benutzer'], 'mindestlaenge' => ADMIN_MIN_PASSWORT];
}

// Benutzername und Passwort neu festlegen und gleich anmelden
function admin_zugang_setzen(string $token, string $benutzer, string $passwort): array {
  $r = admin_link_pruefen($token);
  if (!$r['ok']) return $r;
  if ($benutzer === '') return ['ok' => false, 'fehler' => 'benutzer_fehlt'];
  if (mb_strlen($passwort) < ADMIN_MIN_PASSWORT) return ['ok' => false, 'fehler' => 'passwort_kurz'];
  $a = admin_daten();
  $a['benutzer'] = $benutzer;
  $a['hash'] = password_hash($passwort, PASSWORD_DEFAULT);
  $a['stand'] = bin2hex(random_bytes(8));
  unset($a['link_hash'], $a['link_bis'], $a['mail_zeit']);
  admin_speichern($a);
  db()->prepare("DELETE FROM ereignisse WHERE art = 'login_fehler' AND ip IN (?, ?)")->execute([client_ip(), konto_kennung('admin')]);
  mail_senden(konfig()['benachrichtigung_an'], 'Admin-Zugang wurde geändert',
    "Hallo,\n\nBenutzername und Passwort für den Admin-Bereich von AnimaEqui wurden gerade neu festgelegt. Andere Geräte sind abgemeldet.\n\n"
    . "Warst du das nicht? Dann ändere sofort das Passwort dieses E-Mail-Postfachs und lege danach den Admin-Zugang neu fest: " . rtrim(konfig()['website_url'], '/') . "/admin/\n");
  admin_sitzung_beginnen($a);
  return ['ok' => true];
}

function abmelden(): void { sitzung_starten(); $_SESSION = []; session_destroy(); }
