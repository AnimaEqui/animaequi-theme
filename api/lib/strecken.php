<?php
// Tatsächliche Fahrstrecken und Fahrzeiten über einen Routendienst (openrouteservice, Straßennetz von OpenStreetMap).
// Gerechnet wird zwischen den Mittelpunkten der Postleitzahlgebiete. Jede Strecke wird nur einmal abgefragt und
// dann in der Datenbank gemerkt. Ohne Schlüssel oder wenn der Dienst nicht antwortet, gilt die Schätzung
// (Luftlinie × Umwegfaktor), damit die Terminsuche immer funktioniert.

function routing_aktiv(): bool { return (string)(konfig()['routing_schluessel'] ?? '') !== ''; }

// Alle gemerkten Strecken: ['89343|89312' => [km, minuten], ...]
function &strecken_speicher(): array {
  static $s = null;
  if ($s === null) {
    $s = [];
    try { foreach (db()->query('SELECT von, nach, km, minuten FROM strecken') as $z) $s[$z['von'] . '|' . $z['nach']] = [(float)$z['km'], (float)$z['minuten']]; }
    catch (Throwable $t) { error_log('AnimaEqui Strecken: ' . $t->getMessage()); }
  }
  return $s;
}

// Gemerkte Strecke von PLZ a nach PLZ b oder null (dann rechnet die Engine mit der Schätzung)
function strecke_gespeichert(string $a, string $b): ?array {
  if (!routing_aktiv()) return null;
  if ($a === $b) return [0.0, 0.0];
  return strecken_speicher()[$a . '|' . $b] ?? null;
}

// Fehlende Strecken zwischen den genannten Postleitzahlen in einer einzigen Abfrage holen und merken.
function strecken_vorladen(array $plzs, array $E): void {
  static $gescheitert = false;
  if (!routing_aktiv() || $gescheitert) return;
  $plzs = array_slice(array_values(array_unique(array_filter($plzs, fn($p) => is_string($p) && plz_koordinaten($p)))), 0, 50);
  $s = &strecken_speicher();
  $fehlt = false;
  foreach ($plzs as $a) foreach ($plzs as $b) if ($a !== $b && !isset($s[$a . '|' . $b])) { $fehlt = true; break 2; }
  if (!$fehlt) return;

  $orte = array_map(function ($p) { $k = plz_koordinaten($p); return [$k[1], $k[0]]; }, $plzs); // [Länge, Breite]
  $r = routing_abfrage(['locations' => $orte, 'metrics' => ['distance', 'duration'], 'units' => 'km']);
  if (!$r || !isset($r['distances'], $r['durations'])) { $gescheitert = true; return; }
  $st = db()->prepare('REPLACE INTO strecken (von, nach, km, minuten, erstellt) VALUES (?, ?, ?, ?, ?)');
  foreach ($plzs as $i => $a) foreach ($plzs as $j => $b) {
    $km = $r['distances'][$i][$j] ?? null; $sek = $r['durations'][$i][$j] ?? null;
    if ($a === $b || $km === null || $sek === null) continue; // null = keine Route gefunden
    $s[$a . '|' . $b] = [(float)$km, $sek / 60];
    $st->execute([$a, $b, round((float)$km, 2), round($sek / 60, 1), gmdate('c')]);
  }
}

function routing_abfrage(array $daten): ?array {
  $k = konfig();
  $url = $k['routing_url'] ?? 'https://api.openrouteservice.org/v2/matrix/driving-car';
  $kopf = ['Authorization: ' . $k['routing_schluessel'], 'Content-Type: application/json; charset=utf-8', 'Accept: application/json'];
  $body = json_encode($daten);
  if (function_exists('curl_init')) {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $kopf,
      CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6]);
    $antwort = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
  } else {
    $antwort = @file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $kopf),
      'content' => $body, 'timeout' => 6, 'ignore_errors' => true]]));
    $code = isset($http_response_header[0]) && preg_match('/ (\d{3}) /', $http_response_header[0], $m) ? (int)$m[1] : 0;
  }
  if ($antwort === false || $code !== 200) { error_log('AnimaEqui Routendienst: keine Antwort (HTTP ' . $code . ')'); return null; }
  $j = json_decode((string)$antwort, true);
  return is_array($j) ? $j : null;
}
