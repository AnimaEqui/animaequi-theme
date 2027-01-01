<?php
// Datenbankzugriff (MySQL bei Strato, SQLite zum lokalen Testen)

function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = konfig()['db'];
  if ($c['treiber'] === 'sqlite') {
    $pdo = new PDO('sqlite:' . $c['sqlite_datei']);
    @chmod($c['sqlite_datei'], 0600); // nur für den Webserver-Benutzer lesbar
  } else {
    $pdo = new PDO('mysql:host=' . $c['host'] . ';dbname=' . $c['name'] . ';charset=utf8mb4', $c['benutzer'], $c['passwort']);
  }
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
  tabellen_anlegen($pdo);
  return $pdo;
}

function tabellen_anlegen(PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS eintraege (
    id VARCHAR(40) NOT NULL PRIMARY KEY,
    typ VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL,
    datum CHAR(10) NOT NULL,
    start CHAR(5) NULL,
    ende CHAR(5) NULL,
    ganzer_tag SMALLINT NOT NULL DEFAULT 0,
    plz CHAR(5) NULL,
    leistung VARCHAR(30) NULL,
    wunschzeit VARCHAR(20) NULL,
    kunde TEXT NULL,
    nachricht TEXT NULL,
    notiz VARCHAR(200) NULL,
    extras TEXT NULL,
    erstellt VARCHAR(25) NOT NULL,
    geaendert VARCHAR(25) NULL
  )");
  $pdo->exec("CREATE TABLE IF NOT EXISTS ereignisse (
    art VARCHAR(20) NOT NULL,
    ip VARCHAR(64) NOT NULL,
    zeit INTEGER NOT NULL
  )");
  try { $pdo->exec("CREATE INDEX idx_eintraege_datum ON eintraege (datum)"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE eintraege ADD COLUMN extras TEXT NULL"); } catch (Throwable $e) {} // ältere Installationen
  try { $pdo->exec("ALTER TABLE eintraege ADD COLUMN zahlungsart VARCHAR(20) NULL"); } catch (Throwable $e) {} // ältere Installationen
  try { $pdo->exec("ALTER TABLE eintraege ADD COLUMN betraege TEXT NULL"); } catch (Throwable $e) {} // Preise zum Zeitpunkt der Buchung
}

function eintrag_aus_zeile(array $z): array {
  return [
    'id' => $z['id'], 'typ' => $z['typ'], 'status' => $z['status'], 'datum' => $z['datum'],
    'start' => $z['start'], 'ende' => $z['ende'], 'ganzerTag' => (bool)$z['ganzer_tag'],
    'plz' => $z['plz'], 'leistung' => $z['leistung'], 'wunschzeit' => $z['wunschzeit'],
    'kunde' => $z['kunde'] ? json_decode($z['kunde'], true) : null,
    'nachricht' => $z['nachricht'], 'notiz' => $z['notiz'], 'erstellt' => $z['erstellt'],
    'extras' => !empty($z['extras']) ? json_decode($z['extras'], true) : [],
    'zahlungsart' => $z['zahlungsart'] ?? null,
    'betraege' => !empty($z['betraege']) ? json_decode($z['betraege'], true) : null,
  ];
}

function eintraege_laden(?string $von = null, ?string $bis = null): array {
  $sql = 'SELECT * FROM eintraege WHERE 1=1'; $p = [];
  if ($von) { $sql .= ' AND datum >= ?'; $p[] = $von; }
  if ($bis) { $sql .= ' AND datum <= ?'; $p[] = $bis; }
  $st = db()->prepare($sql . ' ORDER BY datum, start'); $st->execute($p);
  return array_map('eintrag_aus_zeile', $st->fetchAll());
}

function eintrag_laden(string $id): ?array {
  $st = db()->prepare('SELECT * FROM eintraege WHERE id = ?'); $st->execute([$id]);
  $z = $st->fetch();
  return $z ? eintrag_aus_zeile($z) : null;
}

function eintrag_speichern(array $e): void {
  $st = db()->prepare('INSERT INTO eintraege (id, typ, status, datum, start, ende, ganzer_tag, plz, leistung, wunschzeit, kunde, nachricht, notiz, extras, erstellt, zahlungsart, betraege)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
  $st->execute([$e['id'], $e['typ'], $e['status'], $e['datum'], $e['start'] ?? null, $e['ende'] ?? null,
    !empty($e['ganzerTag']) ? 1 : 0, $e['plz'] ?? null, $e['leistung'] ?? null, $e['wunschzeit'] ?? null,
    isset($e['kunde']) ? json_encode($e['kunde'], JSON_UNESCAPED_UNICODE) : null, $e['nachricht'] ?? null,
    $e['notiz'] ?? null, json_encode(array_values($e['extras'] ?? [])), gmdate('c'), $e['zahlungsart'] ?? null, isset($e['betraege']) ? json_encode($e['betraege']) : null]);
}
// Ältere Buchungen ohne festgehaltene Beträge: vor einer Preisänderung mit den bisherigen Preisen nachtragen
function buchungspreise_festhalten(array $E): void {
  $st = db()->prepare('UPDATE eintraege SET betraege = ? WHERE id = ?');
  foreach (eintraege_laden() as $e) if ($e['typ'] !== 'blocker' && $e['betraege'] === null) $st->execute([json_encode(betraege_berechnen($e, $E)), $e['id']]);
}

function neue_id(): string { return 'e' . bin2hex(random_bytes(8)); }

// Einfache Begrenzung (Login-Versuche, Anfragen pro IP). $wer: statt der IP ein Konto zählen, siehe konto_kennung()
function ereignis_zaehlen(string $art, int $sekunden, ?string $wer = null): int {
  $st = db()->prepare('SELECT COUNT(*) FROM ereignisse WHERE art = ? AND ip = ? AND zeit > ?');
  $st->execute([$art, $wer ?? client_ip(), time() - $sekunden]);
  return (int)$st->fetchColumn();
}
function ereignis_merken(string $art, ?string $wer = null): void {
  db()->prepare('INSERT INTO ereignisse (art, ip, zeit) VALUES (?, ?, ?)')->execute([$art, $wer ?? client_ip(), time()]);
  if (random_int(1, 50) === 1) db()->prepare('DELETE FROM ereignisse WHERE zeit < ?')->execute([time() - 86400]);
}
// Kennung eines Kontos: bremst Angriffe, die das Passwort von vielen Rechnern aus durchprobieren
function konto_kennung(string $konto): string { return hash('sha256', 'konto|' . mb_strtolower(trim($konto))); }
function client_ip(): string { return hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unbekannt'); }
