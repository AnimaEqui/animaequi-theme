<?php
// ============================================================
//  Einmalige Einrichtung des Admin-Zugangs.
//  Funktioniert nur, solange noch kein Admin angelegt ist.
//  Danach diese Datei vom Server löschen.
// ============================================================
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
$datei = (defined('ANIMAEQUI_DATEN') ? ANIMAEQUI_DATEN : __DIR__ . '/data') . '/admin.php';
$meldung = '';
$fertig = is_file($datei);

if (!$fertig && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $benutzer = trim((string)($_POST['benutzer'] ?? ''));
  $pw = (string)($_POST['passwort'] ?? '');
  $pw2 = (string)($_POST['passwort2'] ?? '');
  if ($benutzer === '' || mb_strlen($pw) < 12) $meldung = 'Bitte einen Benutzernamen und ein Passwort mit mindestens 12 Zeichen wählen.';
  elseif ($pw !== $pw2) $meldung = 'Die Passwörter stimmen nicht überein.';
  else {
    $ok = file_put_contents($datei, "<?php exit; ?>\n" . json_encode([
      'benutzer' => $benutzer,
      'hash' => password_hash($pw, PASSWORD_DEFAULT),
      'abo_token' => bin2hex(random_bytes(24)),
    ], JSON_PRETTY_PRINT), LOCK_EX);
    if ($ok) { @chmod($datei, 0600); $fertig = true; $meldung = 'Admin-Zugang angelegt.'; }
    else $meldung = 'Konnte nicht speichern. Hat der Ordner api/data Schreibrechte?';
  }
}
$h = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title>Einrichtung – AnimaEqui</title>
<style>body{font:18px/1.5 system-ui,sans-serif;max-width:480px;margin:40px auto;padding:0 20px;background:#efe6d8;color:#2a2119}
label{display:block;margin-top:16px}input{font:inherit;width:100%;padding:10px;border:1px solid #8a7458;border-radius:8px;box-sizing:border-box}
button{margin-top:20px;font:inherit;font-weight:600;padding:12px 24px;border:0;border-radius:999px;background:#0d0b09;color:#f3ebdf}
.m{padding:12px 16px;border-radius:10px;background:#fbf7f0}</style></head><body>
<h1>Admin-Zugang einrichten</h1>
<?php if ($meldung): ?><p class="m" role="status"><?= $h($meldung) ?></p><?php endif; ?>
<?php if ($fertig): ?>
  <p>Der Zugang ist eingerichtet. <strong>Diese Seite ist jetzt gesperrt.</strong></p>
  <p><a href="/admin/">Zum Admin-Kalender</a></p>
<?php else: ?>
<form method="post">
  <label for="b">Benutzername</label><input id="b" name="benutzer" autocomplete="username" required>
  <label for="p">Passwort (mind. 12 Zeichen)</label><input id="p" name="passwort" type="password" autocomplete="new-password" required>
  <label for="p2">Passwort wiederholen</label><input id="p2" name="passwort2" type="password" autocomplete="new-password" required>
  <button type="submit">Zugang anlegen</button>
</form>
<?php endif; ?>
</body></html>
