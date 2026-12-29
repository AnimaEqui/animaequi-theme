<?php
// ============================================================
//  Push-Nachrichten an installierte Web-App und Browser (Web Push)
//  Verschlüsselt nach RFC 8291 (aes128gcm), Absendernachweis nach RFC 8292 (VAPID).
//  Empfänger: 'admin' (Franziska und Timo) oder die Kunden-ID.
//  Der Inhalt bleibt bewusst allgemein, weil er auf dem Sperrbildschirm steht.
//  Kommt keine Push-Nachricht an, geht eine E-Mail raus (siehe *_benachrichtigen).
// ============================================================

// Nur die Dienste der Browserhersteller. Verhindert, dass der Server beliebige Adressen aufruft.
const PUSH_DIENSTE = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];
const PUSH_DIENSTE_ENDE = ['.push.apple.com', '.notify.windows.com', '.push.services.mozilla.com'];

function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64u_lesen(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/'), false); }

function push_moeglich(): bool { return function_exists('openssl_pkey_derive') && function_exists('curl_multi_init') && in_array('aes-128-gcm', openssl_get_cipher_methods(), true); }

// Neues EC-Schlüsselpaar. Manche Server haben keine openssl.cnf, dann mit eigener Minimaldatei.
function push_neues_paar(?string &$pem = null): OpenSSLAsymmetricKey|false {
  $opt = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
  $k = @openssl_pkey_new($opt);
  if ($k && @openssl_pkey_export($k, $pem)) return $k;
  $cnf = tempnam(sys_get_temp_dir(), 'ae');
  if ($cnf === false) return false;
  file_put_contents($cnf, "[req]\ndefault_bits = 2048\ndistinguished_name = dn\n[dn]\n");
  $k = @openssl_pkey_new($opt + ['config' => $cnf]);
  $ok = $k && @openssl_pkey_export($k, $pem, null, ['config' => $cnf]);
  @unlink($cnf);
  return $ok ? $k : false;
}

// Schlüsselpaar des Absenders, einmalig erzeugt und im Datenordner abgelegt
function push_schluessel(): ?array {
  static $s = null;
  if ($s) return $s;
  if (!push_moeglich()) return null;
  $f = dirname(admin_datei()) . '/push.php';
  if (is_file($f)) {
    $inhalt = (string)file_get_contents($f);
    $s = json_decode(substr($inhalt, (int)strpos($inhalt, "\n") + 1), true);
    if (!empty($s['privat'])) return $s;
  }
  $k = push_neues_paar($pem);
  if (!$k) return null;
  $s = ['privat' => $pem, 'oeffentlich' => b64u(push_punkt($k))];
  if (file_put_contents($f, "<?php exit; ?>\n" . json_encode($s), LOCK_EX) === false) { $s = null; return null; }
  @chmod($f, 0600);
  return $s;
}
function push_punkt(OpenSSLAsymmetricKey $k): string {
  $d = openssl_pkey_get_details($k)['ec'];
  return "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
}
// Roher Kurvenpunkt (65 Byte) als öffentlicher Schlüssel für OpenSSL
function push_schluessel_aus_punkt(string $punkt): OpenSSLAsymmetricKey|false {
  $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $punkt;
  return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
}

function push_verschluesseln(string $inhalt, string $p256dh, string $auth): ?string {
  $ziel = b64u_lesen($p256dh); $geheim = b64u_lesen($auth);
  if (strlen($ziel) !== 65 || $ziel[0] !== "\x04" || strlen($geheim) !== 16) return null;
  $pub = push_schluessel_aus_punkt($ziel);
  $eigen = push_neues_paar();
  if (!$pub || !$eigen) return null;
  $gemeinsam = openssl_pkey_derive($pub, $eigen, 32);
  if ($gemeinsam === false) return null;
  $punkt = push_punkt($eigen); $salz = random_bytes(16);
  $ikm = hash_hkdf('sha256', $gemeinsam, 32, "WebPush: info\0" . $ziel . $punkt, $geheim);
  $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salz);
  $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salz);
  $c = openssl_encrypt($inhalt . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
  return $c === false ? null : $salz . pack('N', 4096) . chr(65) . $punkt . $c . $tag;
}

function push_ausweis(string $endpunkt, array $s): string {
  $u = parse_url($endpunkt);
  $teil = b64u('{"typ":"JWT","alg":"ES256"}') . '.' . b64u(json_encode(['aud' => $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : ''),
    'exp' => time() + 12 * 3600, 'sub' => rtrim(konfig()['website_url'], '/')], JSON_UNESCAPED_SLASHES));
  openssl_sign($teil, $der, $s['privat'], OPENSSL_ALGO_SHA256);
  // DER-Signatur in die feste Form r|s (je 32 Byte) bringen
  $lr = ord($der[3]); $r = substr($der, 4, $lr); $q = substr($der, 6 + $lr);
  $fest = fn($x) => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
  return 'vapid t=' . $teil . '.' . b64u($fest($r) . $fest($q)) . ', k=' . $s['oeffentlich'];
}

// ---------- Geräte an- und abmelden ----------
function push_dienst_erlaubt(string $url): bool {
  $u = parse_url($url);
  if (!$u || ($u['scheme'] ?? '') !== 'https' || isset($u['port']) || isset($u['user'])) return false;
  $h = strtolower($u['host'] ?? '');
  if (in_array($h, PUSH_DIENSTE, true)) return true;
  foreach (PUSH_DIENSTE_ENDE as $e) if (str_ends_with($h, $e)) return true;
  return false;
}
function push_abo_id(string $empfaenger, string $endpunkt): string { return hash('sha256', $empfaenger . '|' . $endpunkt); }

function push_anmelden(string $empfaenger, array $d): bool {
  $e = text(skalar($d['endpunkt'] ?? ''), 1000); $p = text(skalar($d['p256dh'] ?? ''), 120); $a = text(skalar($d['auth'] ?? ''), 40);
  if (!push_dienst_erlaubt($e) || strlen(b64u_lesen($p)) !== 65 || strlen(b64u_lesen($a)) !== 16) return false;
  $db = berichte_db(); $id = push_abo_id($empfaenger, $e);
  $db->prepare('DELETE FROM push_abos WHERE id = ?')->execute([$id]);
  // Höchstens 10 Geräte pro Empfänger, das älteste fällt weg
  $st = $db->prepare('SELECT id FROM push_abos WHERE empfaenger = ? ORDER BY erstellt DESC'); $st->execute([$empfaenger]);
  foreach (array_slice($st->fetchAll(PDO::FETCH_COLUMN), 9) as $alt) $db->prepare('DELETE FROM push_abos WHERE id = ?')->execute([$alt]);
  $db->prepare('INSERT INTO push_abos (id, empfaenger, endpunkt, p256dh, auth, erstellt) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $empfaenger, $e, $p, $a, jetzt_iso()]);
  return true;
}
function push_abmelden(string $empfaenger, string $endpunkt): void {
  berichte_db()->prepare('DELETE FROM push_abos WHERE id = ?')->execute([push_abo_id($empfaenger, $endpunkt)]);
}
function push_ist_an(string $empfaenger, string $endpunkt): bool {
  $st = berichte_db()->prepare('SELECT COUNT(*) FROM push_abos WHERE id = ?'); $st->execute([push_abo_id($empfaenger, $endpunkt)]);
  return (int)$st->fetchColumn() > 0;
}

// ---------- Senden ----------
// Gibt zurück, auf wie vielen Geräten der Push-Dienst die Nachricht angenommen hat.
// $nur: nur an dieses Gerät (Endpunkt). $fehler: Grund, falls ein Gerät nicht erreicht wurde (für die Testnachricht).
function push_senden(string $empfaenger, string $titel, string $text, string $url, string $nur = '', ?string &$fehler = null): int {
  try {
    $st = berichte_db()->prepare('SELECT * FROM push_abos WHERE empfaenger = ?' . ($nur !== '' ? ' AND id = ?' : ''));
    $st->execute($nur !== '' ? [$empfaenger, push_abo_id($empfaenger, $nur)] : [$empfaenger]);
    $abos = $st->fetchAll();
    if (!$abos) { $fehler = 'nicht_angemeldet_geraet'; return 0; }
    if (!($s = push_schluessel())) { $fehler = 'schluessel'; error_log('AnimaEqui Push: kein Schlüssel'); return 0; }
    $inhalt = json_encode(['titel' => mb_substr($titel, 0, 100), 'text' => mb_substr($text, 0, 200), 'url' => $url], JSON_UNESCAPED_UNICODE);
    $m = curl_multi_init(); $laufend = [];
    foreach ($abos as $a) {
      $koerper = push_verschluesseln($inhalt, $a['p256dh'], $a['auth']);
      if ($koerper === null) { $fehler = 'verschluesselung'; continue; }
      $c = curl_init($a['endpunkt']);
      curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 604800', 'Urgency: high', 'Expect:', 'Authorization: ' . push_ausweis($a['endpunkt'], $s)]]);
      curl_multi_add_handle($m, $c); $laufend[] = [$c, $a['id']];
    }
    do { $r = curl_multi_exec($m, $aktiv); if ($aktiv) curl_multi_select($m, .5); } while ($aktiv && $r === CURLM_OK);
    $ok = 0;
    foreach ($laufend as [$c, $id]) {
      $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
      if ($code >= 200 && $code < 300) { $ok++; continue; }
      $grund = $code ? preg_replace('/[^\w .:-]/', '', substr((string)curl_multi_getcontent($c), 0, 80)) : 'Netz ' . curl_errno($c);
      $fehler = trim(parse_url(curl_getinfo($c, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST) . " $code $grund");
      if ($code === 404 || $code === 410) berichte_db()->prepare('DELETE FROM push_abos WHERE id = ?')->execute([$id]); // Gerät abgemeldet
      else error_log("AnimaEqui Push: $fehler " . curl_error($c));
    }
    curl_multi_close($m);
    return $ok;
  } catch (Throwable $t) { $fehler = 'server'; error_log('AnimaEqui Push: ' . $t->getMessage()); return 0; }
}

// Kunden informieren: Push, sonst E-Mail. Wer noch kein Passwort hat, bekommt per E-Mail den Link dafür mit.
function kunde_benachrichtigen(array $k, string $titel, string $satz, string $pfad): string {
  if (push_senden($k['id'], $titel, $satz, $pfad) > 0) return 'push';
  $zugang = !empty($k['passwort_hash']);
  mail_senden($k['email'], $titel, "Hallo {$k['name']},\n\n$satz\n\n"
    . ($zugang ? 'Hier geht es direkt dorthin: ' . rtrim(konfig()['website_url'], '/') . $pfad . "\n"
      : 'Lege über diesen Link dein Passwort fest, danach siehst du alles im Kundenbereich (Link gültig ' . KUNDE_EINLADUNG_TAGE . " Tage):\n" . einladung_senden_link($k) . "\n")
    . "\nViele Grüße\nFranziska Koch, AnimaEqui\n");
  return 'hinweis';
}
// Franziska und Timo informieren: Push, sonst E-Mail
function admin_benachrichtigen(string $titel, string $satz, string $pfad): string {
  if (push_senden('admin', $titel, $satz, $pfad) > 0) return 'push';
  mail_senden(konfig()['benachrichtigung_an'], $titel, "$satz\n\nIm Admin ansehen: " . rtrim(konfig()['website_url'], '/') . "$pfad\n");
  return 'hinweis';
}
