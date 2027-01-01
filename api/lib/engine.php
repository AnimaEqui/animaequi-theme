<?php
// Terminvorschläge – gleiche Logik wie js/termin-engine.js

function plz_koordinaten(string $plz): ?array {
  static $plzs = null;
  if ($plzs === null) {
    $plzs = [];
    $f = fopen(__DIR__ . '/../data/plz.csv', 'r'); fgetcsv($f);
    while (($z = fgetcsv($f)) !== false) $plzs[$z[0]] = [(float)$z[1], (float)$z[2]];
    fclose($f);
  }
  return $plzs[$plz] ?? null;
}

function dist_km(array $a, array $b): float {
  $r = M_PI / 180; $dLat = ($b[0] - $a[0]) * $r; $dLng = ($b[1] - $a[1]) * $r;
  $h = sin($dLat / 2) ** 2 + cos($a[0] * $r) * cos($b[0] * $r) * sin($dLng / 2) ** 2;
  return 2 * 6371 * asin(sqrt($h));
}
function strasse_km(array $a, array $b, array $E): float { return dist_km($a, $b) * $E['umwegFaktor']; }
function fahr_min(array $a, array $b, array $E): int { return (int)(ceil(strasse_km($a, $b, $E) / $E['kmh'] * 60 / 5) * 5); }
// Wegezeit zwischen zwei Stationen: Fahrzeit + Puffer, immer auf die nächste halbe Stunde aufgerundet
function wege_min(array $a, array $b, array $E): int { $r = $E['wegeRundungMin'] ?? 30; return (int)(ceil((fahr_min($a, $b, $E) + $E['pufferMin']) / $r) * $r); }
function hm(string $s): int { [$h, $m] = explode(':', $s); return (int)$h * 60 + (int)$m; }
function fmt_min(int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); }

function ist_feiertag(DateTimeImmutable $d, array $E): bool {
  $md = $d->format('n-j');
  if (in_array($md, ['1-1', '5-1', '10-3', '12-25', '12-26'], true)) return true;
  if (in_array($md, $E['freieTage'] ?? [], true)) return true;
  $ostern = (new DateTimeImmutable($d->format('Y') . '-03-21'))->modify('+' . easter_days_safe((int)$d->format('Y')) . ' days');
  foreach ([-2, 1, 39, 50] as $off) if ($ostern->modify(($off >= 0 ? '+' : '') . $off . ' days')->format('Y-m-d') === $d->format('Y-m-d')) return true;
  return false;
}
// Tage nach dem 21. März bis Ostersonntag (ohne calendar-Erweiterung)
function easter_days_safe(int $j): int {
  $a = $j % 19; $b = intdiv($j, 100); $c = $j % 100; $d = intdiv($b, 4); $e = $b % 4;
  $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
  $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
  $x = $h + $l - 7 * $m + 114; $monat = intdiv($x, 31); $tag = ($x % 31) + 1;
  $ostern = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $j, $monat, $tag));
  return (int)(new DateTimeImmutable($j . '-03-21'))->diff($ostern)->days;
}

function arbeitszeit(DateTimeImmutable $d, array $E): ?array {
  $az = $E['arbeitszeiten'][(int)$d->format('w')] ?? null;
  if (!$az || ist_feiertag($d, $E)) return null;
  return ['beginn' => hm($az[0]), 'ende' => hm($az[1])];
}

function belegt(array $e): bool {
  if (in_array($e['status'], ['abgelehnt', 'storniert'], true)) return false;
  if ($e['typ'] === 'sonderanfrage' && $e['status'] !== 'bestaetigt') return false;
  return !empty($e['start']);
}

function leistung_finden(string $id, array $E): ?array {
  foreach ($E['leistungen'] as $l) if ($l['id'] === $id) return $l;
  return null;
}

// Kombination mehrerer Leistungsmodule prüfen und zusammenrechnen (gleiche Logik wie auswahl() in js/termin-engine.js).
// $ids: gewünschte Modul-IDs. Ergebnis: ['leistungen' => [...], 'ids' => [...], 'dauer' => Minuten, 'preis' => Euro]
// oder ['fehler' => 'leer' | 'unbekannt' | 'nur_mit', ...].
function auswahl_berechnen(array $ids, array $E): array {
  $ids = array_values(array_unique(array_filter(array_map(fn($x) => is_string($x) ? trim($x) : '', $ids), fn($x) => $x !== '')));
  if (!$ids) return ['fehler' => 'leer'];
  foreach ($ids as $id) if (!leistung_finden($id, $E)) return ['fehler' => 'unbekannt', 'id' => $id];
  $liste = array_values(array_filter($E['leistungen'], fn($l) => in_array($l['id'], $ids, true))); // Reihenfolge wie in den Einstellungen
  foreach ($liste as $l) if (!empty($l['nurMit']) && !array_intersect($l['nurMit'], $ids)) return ['fehler' => 'nur_mit', 'id' => $l['id'], 'nurMit' => $l['nurMit']];
  return ['leistungen' => $liste, 'ids' => array_column($liste, 'id'),
    'dauer' => (int)array_sum(array_column($liste, 'dauer')), 'preis' => array_sum(array_map(fn($l) => $l['preis'] ?? 0, $liste))];
}
// Module eines gespeicherten Eintrags: Hauptleistung + weitere Module (Feld "extras"). Auch Leistungen, die nicht mehr angeboten werden.
function eintrag_module(array $e, array $E): array {
  $out = []; $E['leistungen'] = $E['leistungenAlle'] ?? $E['leistungen'];
  foreach (array_merge([$e['leistung'] ?? ''], (array)($e['extras'] ?? [])) as $id) if (is_string($id) && ($l = leistung_finden($id, $E))) $out[$l['id']] = $l;
  return array_values($out);
}
function eintrag_dauer(array $e, array $E): int { $d = (int)array_sum(array_column(eintrag_module($e, $E), 'dauer')); return $d > 0 ? $d : 60; }
// Preise werden bei der Buchung festgehalten (betraege). Spätere Preisänderungen gelten nur für neue Buchungen.
function eintrag_preis(array $e, array $E): float { return (float)($e['betraege']['leistungen'] ?? eintrag_preis_aktuell($e, $E)); }
function eintrag_preis_aktuell(array $e, array $E): float { return (float)array_sum(array_map(fn($l) => $l['preis'] ?? 0, eintrag_module($e, $E))); }
function eintrag_titel(array $e, array $E): string { return implode(' + ', array_column(eintrag_module($e, $E), 'name')) ?: 'Termin'; }

// ---------- Zahlung ----------
function zahlungsart_finden(string $id, array $E): ?array {
  foreach ($E['zahlungsarten'] as $z) if ($z['id'] === $id) return $z;
  return null;
}
// Gesamtbetrag einer Buchung: Leistungen + Fahrtkosten + Zuschlag der Zahlungsart. Bei PayPal mit Zahlungslink, falls eingerichtet.
function zahlung_berechnen(float $leistungen, ?string $plz, ?array $za, array $E, ?array $fest = null): array {
  $fk = $fest['fahrtkosten'] ?? ($plz ? (fahrtkosten_berechnen($plz, $E)['euro'] ?? 0) : 0);
  $auf = (float)($fest['aufschlag'] ?? $za['aufschlag'] ?? 0);
  $gesamt = round($leistungen + $fk + $auf, 2);
  $name = preg_replace('/[^A-Za-z0-9]/', '', (string)($E['paypalMe'] ?? ''));
  return ['art' => $za['id'] ?? null, 'name' => $za['name'] ?? null, 'leistungen' => $leistungen, 'fahrtkosten' => $fk, 'aufschlag' => $auf, 'betrag' => $gesamt,
    'paypalUrl' => (($za['id'] ?? '') === 'paypal' && $name !== '') ? 'https://paypal.me/' . $name . '/' . number_format($gesamt, 2, '.', '') . 'EUR' : null];
}
function eintrag_zahlung(array $e, array $E): array {
  return zahlung_berechnen(eintrag_preis($e, $E), $e['plz'] ?? null, zahlungsart_finden((string)($e['zahlungsart'] ?? ''), $E), $E, $e['betraege'] ?? null);
}
function betraege_berechnen(array $e, array $E): array {
  unset($e['betraege']);
  $z = eintrag_zahlung($e, $E);
  return ['leistungen' => $z['leistungen'], 'fahrtkosten' => $z['fahrtkosten'], 'aufschlag' => $z['aufschlag']];
}

// Navigation zum Kunden: Absprung in die Karten-App mit der Anfahrtsadresse als Ziel (für Admin-Seite und App).
// apple = Apple Karten (iPhone, iPad, Mac), geo = Standard-Karten-App auf Android, google = Google Maps im Browser.
function navigation_fuer(array $e): ?array {
  $adr = trim((string)($e['kunde']['adresse'] ?? ''));
  if ($adr === '') return null;
  $q = rawurlencode($adr);
  return ['adresse' => $adr,
    'apple' => 'https://maps.apple.com/?daddr=' . $q . '&dirflg=d',
    'geo' => 'geo:0,0?q=' . $q,
    'google' => 'https://www.google.com/maps/dir/?api=1&destination=' . $q . '&travelmode=driving'];
}
// Nächster bestätigter Kundentermin: läuft gerade oder beginnt als Nächstes.
function naechster_termin(array $eintraege, DateTimeImmutable $jetzt): ?array {
  $tag = $jetzt->format('Y-m-d'); $zeit = $jetzt->format('H:i');
  $k = array_filter($eintraege, fn($e) => $e['typ'] !== 'blocker' && $e['status'] === 'bestaetigt' && !empty($e['start']) && !empty($e['kunde'])
    && ($e['datum'] > $tag || ($e['datum'] === $tag && ($e['ende'] ?: $e['start']) > $zeit)));
  usort($k, fn($a, $b) => [$a['datum'], $a['start']] <=> [$b['datum'], $b['start']]);
  return $k[0] ?? null;
}

function fahrtkosten_berechnen(string $plz, array $E): ?array {
  $ziel = plz_koordinaten($plz); $home = plz_koordinaten($E['heimatPlz']);
  if (!$ziel) return null;
  $km = (int)round(strasse_km($home, $ziel, $E)); // gefahrene Strecke, geschätzt (einfache Strecke)
  $f = $E['fahrtkosten'] ?? ['freiKm' => 0, 'euroProKm' => 0];
  return ['km' => $km, 'euro' => round(max(0, $km - $f['freiKm']) * $f['euroProKm'], 2)];
}

// $auswahl: Ergebnis von auswahl_berechnen() – die Termindauer ist die Summe aller gewählten Module.
function vorschlaege_berechnen(string $kundenPlz, array $auswahl, array $eintraege, DateTimeImmutable $heute, array $E, ?int $anzahl = null): array {
  $ziel = plz_koordinaten($kundenPlz); $home = plz_koordinaten($E['heimatPlz']);
  if (!$ziel) return ['fehler' => 'plz'];
  $entf = dist_km($home, $ziel);
  if ($entf > $E['einsatzradiusKm']) return ['fehler' => 'radius', 'km' => (int)round($entf)];
  $dauer = $auswahl['dauer']; $kand = [];
  $proTag = [];
  foreach ($eintraege as $e) if (belegt($e)) $proTag[$e['datum']][] = $e;

  for ($i = $E['vorlaufTage']; $i < $E['vorlaufTage'] + $E['suchzeitraumTage']; $i++) {
    $d = $heute->modify("+$i days");
    $az = arbeitszeit($d, $E);
    if (!$az) continue;
    $key = $d->format('Y-m-d');
    $tag = $proTag[$key] ?? [];
    foreach ($tag as $e) if ($e['ganzerTag']) continue 2;

    $stops = [['ende' => $az['beginn'], 'pos' => $home, 'home' => true]];
    $mitte = [];
    foreach ($tag as $e) {
      $pos = $e['plz'] ? plz_koordinaten($e['plz']) : null;
      $mitte[] = ['start' => hm($e['start']), 'ende' => hm($e['ende']), 'pos' => $pos, 'home' => false];
    }
    usort($mitte, fn($a, $b) => $a['start'] <=> $b['start']);
    $stops = array_merge($stops, $mitte);
    $stops[] = ['start' => $az['ende'] + 60, 'pos' => $home, 'home' => true];
    $n = count($stops);
    for ($s = 1; $s < $n - 1; $s++) if (!$stops[$s]['pos']) $stops[$s]['posVor'] = $stops[$s - 1]['pos'] ?? $stops[$s - 1]['posVor'] ?? null;
    for ($s = $n - 2; $s > 0; $s--) if (!$stops[$s]['pos']) $stops[$s]['posNach'] = $stops[$s + 1]['pos'] ?? $stops[$s + 1]['posNach'] ?? null;

    $bester = null;
    for ($s = 0; $s < $n - 1; $s++) {
      $vor = $stops[$s]; $nach = $stops[$s + 1];
      $vorPos = $vor['pos'] ?? $vor['posVor'] ?? $home; $nachPos = $nach['pos'] ?? $nach['posNach'] ?? $home;
      // Vor jedem Termin: Fahrzeit + Puffer, auf halbe Stunde aufgerundet. Die Heimfahrt am Ende braucht keinen Puffer.
      $frueh = ($vor['home'] ? $az['beginn'] : $vor['ende']) + wege_min($vorPos, $ziel, $E);
      $frueh = (int)(ceil($frueh / 15) * 15);
      $spaet = $nach['start'] - ($nach['home'] ? fahr_min($ziel, $nachPos, $E) : wege_min($ziel, $nachPos, $E)) - $dauer;
      $spaet = min((int)(floor($spaet / 15) * 15), $az['ende'] - $dauer);
      if ($frueh > $spaet) continue;
      $umweg = strasse_km($vorPos, $ziel, $E) + strasse_km($ziel, $nachPos, $E) - strasse_km($vorPos, $nachPos, $E);
      if (!$bester || $umweg < $bester['umweg']) {
        $naechster = null;
        foreach ([$vor, $nach] as $st) if (!$st['home'] && $st['pos']) { $km = dist_km($st['pos'], $ziel); if ($naechster === null || $km < $naechster) $naechster = $km; }
        $bester = ['datum' => $key, 'beginn' => fmt_min($frueh), 'ende' => fmt_min($frueh + $dauer), 'umweg' => $umweg, 'naechsterKm' => $naechster];
      }
    }
    if ($bester) $kand[] = $bester;
  }
  usort($kand, fn($a, $b) => ($a['umweg'] <=> $b['umweg']) ?: strcmp($a['datum'], $b['datum']));
  return ['auswahl' => $auswahl, 'entfernung' => (int)round($entf), 'fahrtkosten' => fahrtkosten_berechnen($kundenPlz, $E), 'liste' => array_slice($kand, 0, $anzahl ?? $E['anzahlVorschlaege'])];
}
