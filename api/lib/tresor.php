<?php
// Kundendateien und Fotos verschlüsselt ablegen (AES-256-GCM). Selbst wenn der Webserver eine Datei
// an der .htaccess vorbei ausliefert, ist sie ohne den Schlüssel wertlos.
// Der Schlüssel liegt als PHP-Datei im Datenordner: beim direkten Aufruf kommt nichts heraus.

const TRESOR_KENNUNG = "AETRESOR1\n";

function tresor_schluessel(): ?string {
  static $s = null;
  if ($s) return $s;
  if (!function_exists('openssl_encrypt')) return null;
  $f = dirname(admin_datei()) . '/schluessel.php';
  // Gibt es schon verschlüsselte Dateien, nie still einen neuen Schlüssel anlegen: erst die Sicherung zurückspielen
  if (!is_file($f) && is_file(tresor_fertig())) { error_log('AnimaEqui: schluessel.php fehlt'); return null; }
  $h = @fopen($f, 'c+');
  if (!$h) return null;
  flock($h, LOCK_EX);
  $inhalt = (string)stream_get_contents($h);
  if ($inhalt === '') {
    $inhalt = "<?php exit; ?>\n" . bin2hex(random_bytes(32));
    if (fwrite($h, $inhalt) !== strlen($inhalt) || !fflush($h)) { ftruncate($h, 0); fclose($h); return null; }
    @chmod($f, 0600);
  }
  fclose($h);
  $roh = trim(substr($inhalt, (int)strpos($inhalt, "\n") + 1));
  return strlen($roh) === 64 && ctype_xdigit($roh) ? $s = hex2bin($roh) : null;
}
function tresor_fertig(): string { return dateien_ordner() . '/verschluesselt.txt'; }

// $name geht in die Prüfsumme ein: vertauschte oder veränderte Dateien fallen beim Lesen auf
function tresor_packen(string $klar, string $name): ?string {
  $k = tresor_schluessel();
  if (!$k) return null;
  $iv = random_bytes(12);
  $c = openssl_encrypt($klar, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $siegel, $name, 16);
  return $c === false ? null : TRESOR_KENNUNG . $iv . $siegel . $c;
}
function tresor_auspacken(string $roh, string $name): ?string {
  $n = strlen(TRESOR_KENNUNG);
  if (!str_starts_with($roh, TRESOR_KENNUNG)) return $roh; // noch nicht umgestellt
  $k = tresor_schluessel();
  if (!$k || strlen($roh) < $n + 28) return null;
  $klar = openssl_decrypt(substr($roh, $n + 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($roh, $n, 12), substr($roh, $n + 12, 16), $name);
  return $klar === false ? null : $klar;
}

function tresor_speicher(): void {
  if (preg_match('/^(\d+)M$/i', trim((string)ini_get('memory_limit')), $m) && (int)$m[1] < 256) @ini_set('memory_limit', '256M');
}

// Erst vollständig daneben schreiben, dann tauschen: nie eine halbe Datei
function tresor_schreiben(string $ablage, string $klar): bool {
  tresor_speicher();
  $p = tresor_packen($klar, $ablage);
  if ($p === null) return false;
  $ziel = dateien_ordner() . '/' . $ablage; $neu = $ziel . '.neu';
  if (@file_put_contents($neu, $p, LOCK_EX) !== strlen($p)) { @unlink($neu); return false; }
  @chmod($neu, 0600);
  if (!@rename($neu, $ziel)) { @unlink($neu); return false; }
  return true;
}
function tresor_lesen(string $ablage): ?string {
  $pfad = dateien_ordner() . '/' . $ablage;
  if (!is_file($pfad)) return null;
  tresor_speicher();
  return tresor_auspacken((string)file_get_contents($pfad), $ablage);
}

// Vor Version 1.22 gespeicherte Dateien nach und nach umstellen, höchstens 2 Sekunden je Aufruf
function tresor_umstellen(): void {
  if (is_file(tresor_fertig()) || !tresor_schluessel()) return;
  $sperre = @fopen(dirname(admin_datei()) . '/umstellen.php', 'c');
  if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return;
  $ende = microtime(true) + 2; $offen = false;
  foreach (glob(dateien_ordner() . '/*.{bin,klein}', GLOB_BRACE) ?: [] as $pfad) {
    if ((string)file_get_contents($pfad, false, null, 0, strlen(TRESOR_KENNUNG)) === TRESOR_KENNUNG) continue;
    if (microtime(true) > $ende) { $offen = true; break; }
    $name = basename($pfad); $klar = (string)file_get_contents($pfad);
    $p = tresor_packen($klar, $name);
    // Nur tauschen, wenn sich die neue Fassung nachweislich wieder öffnen lässt
    if ($p === null || tresor_auspacken($p, $name) !== $klar || !is_file($pfad) || !tresor_schreiben($name, $klar)) $offen = true;
  }
  if (!$offen) @file_put_contents(tresor_fertig(), jetzt_iso() . "\n");
  fclose($sperre);
}
