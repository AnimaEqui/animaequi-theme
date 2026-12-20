<?php
// Admin-Zugang: Passwort-Hash in data/admin.json, Sitzung per Cookie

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
  $_SESSION['zuletzt'] = time();
  return true;
}

function nur_admin(): void { if (!ist_admin()) antwort(['ok' => false, 'fehler' => 'nicht_angemeldet'], 401); }

function anmelden(string $benutzer, string $passwort): array {
  if (ereignis_zaehlen('login_fehler', 900) >= 5) return ['ok' => false, 'fehler' => 'gesperrt'];
  $a = admin_daten();
  if (!$a || !hash_equals($a['benutzer'], $benutzer) || !password_verify($passwort, $a['hash'])) {
    ereignis_merken('login_fehler');
    usleep(400000);
    return ['ok' => false, 'fehler' => 'falsch'];
  }
  if (password_needs_rehash($a['hash'], PASSWORD_DEFAULT)) { $a['hash'] = password_hash($passwort, PASSWORD_DEFAULT); admin_speichern($a); }
  sitzung_starten();
  session_regenerate_id(true);
  $_SESSION['admin'] = true; $_SESSION['zuletzt'] = time();
  return ['ok' => true];
}

function abmelden(): void { sitzung_starten(); $_SESSION = []; session_destroy(); }
