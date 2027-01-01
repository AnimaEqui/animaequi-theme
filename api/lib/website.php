<?php
// ============================================================
//  Website-Editor: Entwurf bearbeiten, veröffentlichen, frühere Fassungen
//  (Aufbau der Daten und Zusammensetzen der Seiten: inhalte.php, Aufrufe: js/website-api.js)
// ============================================================

const VERSIONEN_MAX = 60;
const BILD_MAX_KANTE = 1800;

// Nur eine Änderung zur selben Zeit
function website_gesperrt(callable $fn): mixed {
  if (!is_dir(inhalte_ordner())) @mkdir(inhalte_ordner(), 0755, true);
  $s = fopen(inhalte_ordner() . '/.sperre', 'c');
  if (!$s || !flock($s, LOCK_EX)) throw new RuntimeException('Website-Inhalte: Sperre nicht möglich');
  try { return $fn(); } finally { flock($s, LOCK_UN); fclose($s); }
}
function website_entwurf(): array { return inhalte_lesen('entwurf') ?? inhalte_live(); }
function website_ohne_stand(array $I): array { unset($I['stand'], $I['seitenstand']); array_walk_recursive($I, function (&$x, $k) { if ($k === 'basis') $x = ''; }); return $I; }
function website_geaendert(array $I): bool { return website_ohne_stand($I) != website_ohne_stand(inhalte_live()); }

// ---------- Entwurf ändern ----------
function website_zahl(mixed $v, float $min, float $max, bool $ganz = false): int|float|null {
  if (is_string($v)) $v = str_replace(',', '.', trim($v));
  if (!is_numeric($v)) return null;
  $v = round((float)$v, 2);
  if ($v < $min || $v > $max || ($ganz && floor($v) != $v)) return null;
  return floor($v) == $v ? (int)$v : $v;
}
// Geprüfte Angaben oder ['fehler' => …, 'feld' => …]
function website_angaben(array $d, array $E): array {
  $neu = []; $f = fn(string $feld, string $meldung) => ['fehler' => 'angaben', 'feld' => $feld, 'meldung' => $meldung];
  if (isset($d['leistungen'])) {
    if (!is_array($d['leistungen']) || !$d['leistungen'] || count($d['leistungen']) > 30) return $f('leistungen', 'Es muss mindestens eine Leistung geben.');
    $ids = array_filter(array_map(fn($l) => is_array($l) ? (string)($l['id'] ?? '') : '', $d['leistungen']), fn($id) => preg_match('/^[a-z0-9]{2,30}$/', $id));
    $liste = [];
    foreach ($d['leistungen'] as $l) {
      $id = is_array($l) ? (string)($l['id'] ?? '') : '';
      if (!in_array($id, $ids, true) || isset($liste[$id])) return $f('leistungen', 'Eine Leistung ist ungültig.');
      $name = text($l['name'] ?? '', 100); $preis = website_zahl($l['preis'] ?? null, 0, 10000); $dauer = website_zahl($l['dauer'] ?? null, 0, 600, true);
      if ($name === '') return $f("$id.name", 'Bitte gib jeder Leistung einen Namen.');
      if ($preis === null) return $f("$id.preis", "Der Preis von „{$name}“ ist keine gültige Zahl.");
      if ($dauer === null) return $f("$id.dauer", "Die Dauer von „{$name}“ muss zwischen 0 und 600 Minuten liegen.");
      $liste[$id] = ['id' => $id, 'name' => $name, 'beschreibung' => text($l['beschreibung'] ?? '', 250), 'dauer' => $dauer, 'preis' => $preis, 'aktiv' => !empty($l['aktiv']),
        'nurMit' => array_values(array_intersect($ids, array_diff((array)($l['nurMit'] ?? []), [$id])))];
    }
    // Abgeschaltet statt gelöscht: Alte Termine brauchen Name und Dauer weiter
    foreach ($E['leistungenAlle'] as $l) if (!isset($liste[$l['id']])) $liste[$l['id']] = array_merge(array_intersect_key($l, array_flip(['id', 'name', 'beschreibung', 'dauer', 'preis'])), ['aktiv' => false, 'nurMit' => $l['nurMit'] ?? []]);
    if (!array_filter($liste, fn($l) => $l['aktiv'])) return $f('leistungen', 'Mindestens eine Leistung muss sichtbar sein.');
    if (!array_filter($liste, fn($l) => $l['aktiv'] && $l['dauer'] > 0 && !$l['nurMit'])) return $f('leistungen', 'Mindestens eine sichtbare Leistung muss einzeln buchbar sein und eine Dauer haben.');
    $neu['leistungen'] = array_values($liste);
  }
  if (isset($d['fahrtkosten'])) {
    $a = website_zahl($d['fahrtkosten']['freiKm'] ?? null, 0, 500, true); $b = website_zahl($d['fahrtkosten']['euroProKm'] ?? null, 0, 20);
    if ($a === null || $b === null) return $f('fahrtkosten', 'Bitte prüfe die Fahrtkosten.');
    $neu['fahrtkosten'] = array_merge($E['fahrtkosten'], ['freiKm' => $a, 'euroProKm' => $b]);
  }
  if (isset($d['paypalAufschlag'])) { if (($x = website_zahl($d['paypalAufschlag'], 0, 50)) === null) return $f('paypalAufschlag', 'Bitte prüfe den PayPal-Zuschlag.'); $neu['paypalAufschlag'] = $x; }
  if (isset($d['paypalMe'])) {
    $x = preg_replace('#^(https?://)?(www\.)?paypal\.(me|com/paypalme)/#i', '', text($d['paypalMe'], 100));
    if ($x !== '' && !preg_match('/^[A-Za-z0-9]{1,20}$/', $x)) return $f('paypalMe', 'Der PayPal.Me-Name besteht nur aus Buchstaben und Zahlen.');
    $neu['paypalMe'] = $x;
  }
  if (isset($d['arbeitszeiten'])) {
    $az = [];
    foreach ((array)$d['arbeitszeiten'] as $tag => $z) {
      if (!in_array((int)$tag, range(0, 6), true) || !is_array($z)) continue;
      [$von, $bis] = [text($z[0] ?? '', 5), text($z[1] ?? '', 5)];
      if (!ist_zeit($von) || !ist_zeit($bis) || $von >= $bis) return $f('arbeitszeiten', 'Bei den Tourzeiten muss „von“ vor „bis“ liegen.');
      $az[(int)$tag] = [$von, $bis];
    }
    ksort($az); $neu['arbeitszeiten'] = $az;
  }
  if (isset($d['tourzeitenText'])) { if (($x = text($d['tourzeitenText'], 200)) === '') return $f('tourzeitenText', 'Bitte beschreibe deine Tourzeiten in Worten.'); $neu['tourzeitenText'] = $x; }
  if (isset($d['vorlaufTage'])) { if (($x = website_zahl($d['vorlaufTage'], 0, 60, true)) === null) return $f('vorlaufTage', 'Die Vorlaufzeit muss zwischen 0 und 60 Tagen liegen.'); $neu['vorlaufTage'] = $x; }
  if (isset($d['einsatzradiusKm'])) { if (($x = website_zahl($d['einsatzradiusKm'], 1, 500, true)) === null) return $f('einsatzradiusKm', 'Der Umkreis muss zwischen 1 und 500 km liegen.'); $neu['einsatzradiusKm'] = $x; }
  if (isset($d['kontakt'])) {
    $k = []; foreach (['telefon' => 40, 'email' => 150, 'strasse' => 120, 'plz' => 5, 'ort' => 80] as $feld => $max) $k[$feld] = text($d['kontakt'][$feld] ?? '', $max);
    if (!preg_match('#^\+?[\d /().-]{5,}$#', $k['telefon'])) return $f('telefon', 'Bitte gib eine gültige Telefonnummer ein.');
    if (!filter_var($k['email'], FILTER_VALIDATE_EMAIL)) return $f('email', 'Bitte gib eine gültige E-Mail-Adresse ein.');
    if ($k['strasse'] === '' || $k['ort'] === '' || !preg_match('/^\d{5}$/', $k['plz'])) return $f('strasse', 'Die Adresse braucht Straße, fünfstellige PLZ und Ort. Sie ist im Impressum Pflicht.');
    $neu['kontakt'] = $k;
  }
  if (isset($d['orte'])) {
    $o = array_values(array_unique(array_filter(array_map(fn($x) => text($x, 60), (array)$d['orte']))));
    if (!$o) return $f('orte', 'Bitte nenne mindestens einen Ort.');
    $neu['orte'] = array_slice($o, 0, 30);
  }
  return $neu;
}

// Wendet eine Änderung aus dem Editor auf den Entwurf an. Gibt den neuen Entwurf oder ['fehler' => …] zurück.
function website_anwenden(array $I, array $d): array {
  // Neue, verschobene und gelöschte Abschnitte
  if (isset($d['abschnittNeu'])) {
    $a = $d['abschnittNeu']; $seite = (string)($a['seite'] ?? '');
    if (!in_array($seite, INHALTE_MIT_ABSCHNITTEN, true) || !isset(INHALTE_ABSCHNITTSARTEN[$a['art'] ?? ''])) return ['fehler' => 'eingabe'];
    if (count($I['abschnitte']) >= 40) return ['fehler' => 'zu_viele_abschnitte'];
    $id = 'a' . bin2hex(random_bytes(5)); $ordnung = inhalte_ordnung($seite, $I);
    $pos = array_search($a['nach'] ?? '', $ordnung, true);
    array_splice($ordnung, $pos === false ? 0 : $pos + 1, 0, [$id]);
    $I['abschnitte'][$id] = ['seite' => $seite, 'art' => $a['art'], 'farbe' => 'hell']; $I['ordnung'][$seite] = $ordnung;
    foreach (inhalte_neuer_abschnitt($id, $a['art']) as $k => $t) $I['texte'][$k] = ['html' => $t];
  }
  if (isset($d['abschnittFarbe'])) {
    $id = (string)($d['abschnittFarbe']['id'] ?? ''); $farbe = $d['abschnittFarbe']['farbe'] ?? '';
    if (!isset($I['abschnitte'][$id], INHALTE_FARBEN[$farbe])) return ['fehler' => 'eingabe'];
    $I['abschnitte'][$id]['farbe'] = $farbe;
  }
  if (isset($d['abschnittWeg'])) {
    $id = (string)$d['abschnittWeg'];
    if (!isset($I['abschnitte'][$id])) return ['fehler' => 'eingabe'];
    unset($I['abschnitte'][$id], $I['bilder']["$id.bild"]);
    foreach (array_keys($I['texte']) as $k) if (str_starts_with($k, "$id.")) unset($I['texte'][$k]);
    $I['versteckt'] = array_values(array_diff($I['versteckt'], [$id]));
    foreach ($I['ordnung'] as $s => $o) $I['ordnung'][$s] = array_values(array_diff($o, [$id]));
  }
  if (isset($d['schieben'])) {
    $seite = (string)($d['schieben']['seite'] ?? ''); $k = $d['schieben']['key'] ?? '';
    if (!in_array($seite, INHALTE_MIT_ABSCHNITTEN, true)) return ['fehler' => 'eingabe'];
    $o = inhalte_ordnung($seite, $I); $p = array_search($k, $o, true); $z = $p === false ? -1 : $p + (($d['schieben']['hoch'] ?? false) ? -1 : 1);
    if ($p === false) return ['fehler' => 'eingabe'];
    if (isset($o[$z])) { [$o[$p], $o[$z]] = [$o[$z], $o[$p]]; $I['ordnung'][$seite] = $o; }
    if (($I['ordnung'][$seite] ?? null) === array_keys(inhalte_vorgaben($seite)['bereiche'])) unset($I['ordnung'][$seite]);
  }
  foreach ((array)($d['versteckt'] ?? []) as $k => $aus) {
    if (!isset($I['abschnitte'][$k]) && !isset(inhalte_vorgaben(strtok((string)$k, '.'))['bereiche'][$k])) return ['fehler' => 'eingabe'];
    $I['versteckt'] = array_values(array_diff($I['versteckt'], [$k]));
    if ($aus) $I['versteckt'][] = $k;
  }
  // Texte; null = Ausgangstext der Vorlage
  foreach ((array)($d['texte'] ?? []) as $k => $html) {
    $k = (string)$k; $id = strtok($k, '.');
    if (isset($I['abschnitte'][$id])) {
      if (!isset($I['texte'][$k])) return ['fehler' => 'eingabe'];
      if (is_string($html)) $I['texte'][$k] = ['html' => inhalte_saeubern($html, inhalte_abschnitt_art($k))];
      continue;
    }
    $v = inhalte_vorgaben($id)['texte'][$k] ?? null;
    if (!$v) return ['fehler' => 'eingabe'];
    if (!is_string($html)) { unset($I['texte'][$k]); continue; }
    $html = inhalte_saeubern($html, $v['art']);
    if ($html === inhalte_saeubern($v['html'], $v['art'])) unset($I['texte'][$k]);
    else $I['texte'][$k] = ['html' => $html, 'basis' => inhalte_basis($v['html'])];
  }
  foreach ((array)($d['faq'] ?? []) as $seite => $liste) {
    if ($liste !== null && !is_array($liste)) return ['fehler' => 'eingabe'];
    $v = inhalte_vorgaben((string)$seite)['faq'] ?? null;
    if ($v === null) return ['fehler' => 'eingabe'];
    if (!is_array($liste)) { unset($I['faq'][$seite]); continue; }
    $neu = [];
    foreach (array_slice($liste, 0, 60) as $f) {
      $frage = inhalte_klartext(inhalte_saeubern((string)($f['frage'] ?? ''), 'zeile')); $antwort = inhalte_saeubern((string)($f['antwort'] ?? ''), 'absatz');
      if ($frage !== '' || $antwort !== '') $neu[] = ['frage' => mb_substr($frage, 0, 300), 'antwort' => $antwort];
    }
    $sauber = array_map(fn($f) => ['frage' => $f['frage'], 'antwort' => inhalte_saeubern($f['antwort'], 'absatz')], $v);
    if ($neu == $sauber) unset($I['faq'][$seite]); else $I['faq'][$seite] = ['liste' => $neu, 'basis' => inhalte_basis($v)];
  }
  foreach ((array)($d['bilder'] ?? []) as $k => $b) {
    if (!isset($I['bilder'][$k])) return ['fehler' => 'eingabe'];
    if (!is_array($b)) unset($I['bilder'][$k]); else $I['bilder'][$k]['alt'] = text($b['alt'] ?? '', 200);
  }
  foreach ((array)($d['seo'] ?? []) as $seite => $s) {
    if (!in_array($seite, INHALTE_SEO_SEITEN, true)) return ['fehler' => 'eingabe'];
    $v = inhalte_vorgaben($seite); $neu = [];
    foreach (['titel' => 120, 'beschreibung' => 320] as $f => $max) {
      $x = preg_replace('/\s+/u', ' ', text($s[$f] ?? '', $max));
      if ($x !== '' && $x !== $v[$f]) $neu[$f] = $x;
    }
    if ($neu) $I['seo'][$seite] = $neu + ['basis' => inhalte_basis([$v['titel'], $v['beschreibung']])]; else unset($I['seo'][$seite]);
  }
  // Ein Update hat den Ausgangstext geändert, der eigene Text soll trotzdem bleiben
  foreach ((array)($d['behalten'] ?? []) as $k) {
    $k = (string)$k; $v = inhalte_vorgaben(strtok($k, '.'));
    if (isset($I['texte'][$k]['basis'], $v['texte'][$k])) $I['texte'][$k]['basis'] = inhalte_basis($v['texte'][$k]['html']);
    if (isset($I['faq'][$k])) $I['faq'][$k]['basis'] = inhalte_basis($v['faq'] ?? []);
  }
  if (isset($d['hinweis'])) {
    $bis = text($d['hinweis']['bis'] ?? '', 10);
    if ($bis !== '' && !ist_datum($bis)) return ['fehler' => 'angaben', 'feld' => 'bis', 'meldung' => 'Das Datum ist ungültig.'];
    $h = ['aktiv' => !empty($d['hinweis']['aktiv']), 'text' => text($d['hinweis']['text'] ?? '', 300), 'bis' => $bis];
    if ($h['aktiv'] && $h['text'] === '') return ['fehler' => 'angaben', 'feld' => 'hinweis', 'meldung' => 'Bitte schreib zuerst einen Text für den Hinweis.'];
    $I['hinweis'] = $h['aktiv'] || $h['text'] !== '' ? $h : [];
  }
  if (isset($d['angaben'])) {
    $n = website_angaben((array)$d['angaben'], inhalte_einstellungen($I));
    if (isset($n['fehler'])) return $n;
    $S = website_angaben_ausgabe(INHALTE_LEER);
    foreach ($n as $k => $v) if ($v == $S[$k]) unset($I['angaben'][$k]); else $I['angaben'][$k] = $v;
  }
  return $I;
}
// Alle Angaben in der Form, in der der Editor sie schickt
function website_angaben_ausgabe(array $I): array {
  $E = inhalte_einstellungen($I);
  $felder = array_flip(['id', 'name', 'beschreibung', 'dauer', 'preis', 'aktiv', 'nurMit']);
  return [
    'leistungen' => array_map(fn($l) => array_intersect_key($l + ['aktiv' => true, 'nurMit' => []], $felder), $E['leistungenAlle']),
    'fahrtkosten' => $E['fahrtkosten'], 'paypalAufschlag' => array_column($E['zahlungsarten'], 'aufschlag', 'id')['paypal'] ?? 0, 'paypalMe' => $E['paypalMe'],
    'arbeitszeiten' => $E['arbeitszeiten'], 'tourzeitenText' => $E['tourzeitenText'], 'vorlaufTage' => $E['vorlaufTage'], 'einsatzradiusKm' => $E['einsatzradiusKm'],
    'kontakt' => $E['kontakt'], 'orte' => $E['orte'],
  ];
}

// ---------- Change-Log ----------
function website_kurz(string $html, int $n = 60): string { $t = inhalte_klartext($html); return mb_strlen($t) > $n ? rtrim(mb_substr($t, 0, $n - 1)) . '…' : $t; }
// Unterschiede in Alltagssprache: [['seite' => 'index'|null, 'text' => '…'], …]
function website_aenderungen(array $alt, array $neu): array {
  $aus = []; $dazu = function (?string $seite, string $text) use (&$aus) { $aus[] = ['seite' => $seite, 'text' => ($seite ? INHALTE_SEITEN[$seite] . ': ' : '') . $text]; };
  $bereich = fn(string $k, array $I) => inhalte_vorgaben(strtok($k, '.'))['bereiche'][$k] ?? website_kurz($I['texte']["$k.titel"]['html'] ?? '', 40);
  // Eingesetzte Werte (Preise, Zeiten) stehen schon oben im Change-Log: beim Vergleich zählt nur der Text drumherum
  $ohne = fn(string $h) => preg_replace('#(<span data-w="[^"]+">).*?</span>#su', '$1</span>', $h);
  $wNeu = inhalte_werte($neu, inhalte_einstellungen($neu));
  $A = website_angaben_ausgabe($alt); $B = website_angaben_ausgabe($neu);
  $lAlt = array_column($A['leistungen'], null, 'id');
  foreach ($B['leistungen'] as $l) {
    $v = $lAlt[$l['id']] ?? null;
    if (!$v || (!$v['aktiv'] && $l['aktiv'])) { if ($l['aktiv']) $dazu(null, "Leistung „{$l['name']}“ neu im Angebot, " . inhalte_euro($l['preis'])); continue; }
    if ($v['aktiv'] && !$l['aktiv']) { $dazu(null, "Leistung „{$l['name']}“ nicht mehr im Angebot"); continue; }
    if (!$l['aktiv']) continue;
    if ($v['name'] !== $l['name']) $dazu(null, "Leistung umbenannt: „{$l['name']}“ (vorher „{$v['name']}“)");
    if ($v['preis'] != $l['preis']) $dazu(null, "Preis {$l['name']}: " . inhalte_euro($l['preis']) . ' (vorher ' . inhalte_euro($v['preis']) . ')');
    if ($v['dauer'] !== $l['dauer']) $dazu(null, "Dauer {$l['name']}: {$l['dauer']} Minuten (vorher {$v['dauer']})");
    if ($v['beschreibung'] !== $l['beschreibung']) $dazu(null, "Beschreibung {$l['name']}: „{$l['beschreibung']}“");
    if ($v['nurMit'] != $l['nurMit']) $dazu(null, "Buchbarkeit {$l['name']} geändert");
  }
  if (array_column($A['leistungen'], 'id') !== array_slice(array_column($B['leistungen'], 'id'), 0, count($A['leistungen']))) $dazu(null, 'Reihenfolge der Leistungen geändert');
  if ($A['fahrtkosten'] != $B['fahrtkosten']) $dazu(null, "Fahrtkosten: {$B['fahrtkosten']['freiKm']} km frei, danach " . number_format($B['fahrtkosten']['euroProKm'], 2, ',', '.') . ' € pro km');
  if ($A['paypalAufschlag'] != $B['paypalAufschlag']) $dazu(null, 'PayPal-Zuschlag: ' . number_format($B['paypalAufschlag'], 2, ',', '.') . ' €');
  if ($A['paypalMe'] !== $B['paypalMe']) $dazu(null, $B['paypalMe'] === '' ? 'PayPal-Zahlungslink entfernt' : "PayPal-Zahlungslink: paypal.me/{$B['paypalMe']}");
  if ($A['arbeitszeiten'] != $B['arbeitszeiten'] || $A['tourzeitenText'] !== $B['tourzeitenText']) $dazu(null, "Tourzeiten: {$B['tourzeitenText']}");
  if ($A['vorlaufTage'] !== $B['vorlaufTage']) $dazu(null, "Buchbar ab {$B['vorlaufTage']} Tagen im Voraus");
  if ($A['einsatzradiusKm'] !== $B['einsatzradiusKm']) $dazu(null, "Umkreis für Buchungen: {$B['einsatzradiusKm']} km");
  if ($A['kontakt'] != $B['kontakt']) $dazu(null, 'Kontaktdaten: ' . implode(', ', array_diff_assoc($B['kontakt'], $A['kontakt'])));
  if ($A['orte'] != $B['orte']) $dazu(null, 'Einsatzgebiet: ' . implode(', ', $B['orte']));
  if (inhalte_hinweis($alt) !== inhalte_hinweis($neu)) $dazu(null, ($h = inhalte_hinweis($neu)) === '' ? 'Hinweis-Leiste ausgeschaltet' : 'Hinweis-Leiste: „' . website_kurz($h) . '“');
  foreach (array_diff_key($neu['abschnitte'], $alt['abschnitte']) as $id => $a) $dazu($a['seite'], 'Neuer Abschnitt „' . $bereich($id, $neu) . '“');
  foreach (array_diff_key($alt['abschnitte'], $neu['abschnitte']) as $id => $a) $dazu($a['seite'], 'Abschnitt „' . $bereich($id, $alt) . '“ gelöscht');
  foreach (array_intersect_key($neu['abschnitte'], $alt['abschnitte']) as $id => $a) if ($a != $alt['abschnitte'][$id]) $dazu($a['seite'], 'Farbe des Abschnitts „' . $bereich($id, $neu) . '“ geändert');
  $seiteVon = fn(string $k, array $I) => $I['abschnitte'][strtok($k, '.')]['seite'] ?? strtok($k, '.');
  foreach (array_diff($neu['versteckt'], $alt['versteckt']) as $k) $dazu($seiteVon($k, $neu), 'Abschnitt „' . $bereich($k, $neu) . '“ ausgeblendet');
  foreach (array_diff($alt['versteckt'], $neu['versteckt']) as $k) if (isset($neu['abschnitte'][$k]) || !isset($alt['abschnitte'][$k])) $dazu($seiteVon($k, $neu), 'Abschnitt „' . $bereich($k, $neu) . '“ wieder sichtbar');
  foreach (INHALTE_MIT_ABSCHNITTEN as $s) {
    $a = inhalte_ordnung($s, $alt); $b = inhalte_ordnung($s, $neu);
    if (array_values(array_intersect($a, $b)) !== array_values(array_intersect($b, $a))) $dazu($s, 'Reihenfolge der Abschnitte geändert');
  }
  foreach (array_unique([...array_keys($alt['texte']), ...array_keys($neu['texte'])]) as $k) {
    $id = strtok($k, '.');
    if (isset($neu['abschnitte'][$id]) !== isset($alt['abschnitte'][$id]) || (!isset(INHALTE_SEITEN[$id]) && !isset($neu['abschnitte'][$id]))) continue;
    $x = inhalte_text($k, $alt); $y = inhalte_text($k, $neu);
    if ($ohne($x) === $ohne($y)) continue;
    $kx = website_kurz(inhalte_werte_einsetzen($x, $wNeu)); $ky = website_kurz(inhalte_werte_einsetzen($y, $wNeu));
    $dazu($seiteVon($k, $neu), $y === '' ? "Text „{$kx}“ entfernt" : ($kx === $ky ? "Text „{$ky}“ überarbeitet" : ($x === '' ? "Text „{$ky}“ ergänzt" : "„{$ky}“ (vorher „{$kx}“)")));
  }
  foreach (INHALTE_MIT_ABSCHNITTEN as $s) {
    $a = array_column(inhalte_faq($s, $alt), 'antwort', 'frage'); $b = array_column(inhalte_faq($s, $neu), 'antwort', 'frage'); $n = count($aus);
    foreach (array_diff_key($b, $a) as $f => $_) $dazu($s, "Frage „{$f}“ neu");
    foreach (array_diff_key($a, $b) as $f => $_) $dazu($s, "Frage „{$f}“ entfernt");
    foreach (array_intersect_key($b, $a) as $f => $t) if ($ohne($t) !== $ohne($a[$f])) $dazu($s, "Antwort auf „{$f}“ geändert");
    if ($n === count($aus) && array_keys($a) !== array_keys($b)) $dazu($s, 'Reihenfolge der Fragen geändert');
  }
  foreach (array_unique([...array_keys($alt['bilder']), ...array_keys($neu['bilder'])]) as $k) {
    $a = $alt['bilder'][$k] ?? null; $b = $neu['bilder'][$k] ?? null; $s = $seiteVon($k, $b ? $neu : $alt);
    if ($a == $b || (!$b && !isset(INHALTE_SEITEN[strtok($k, '.')]) && !isset($neu['abschnitte'][strtok($k, '.')]))) continue;
    $dazu($s, !$b ? 'Foto entfernt' : (!$a ? 'Neues Foto' : ($a['datei'] !== $b['datei'] ? 'Foto ausgetauscht' : 'Bildbeschreibung geändert')) . ($b['alt'] !== '' ? " „{$b['alt']}“" : ''));
  }
  foreach (INHALTE_SEO_SEITEN as $s) foreach (['titel' => 'Google-Titel', 'beschreibung' => 'Google-Beschreibung'] as $f => $name) {
    $v = inhalte_vorgaben($s)[$f]; $y = $neu['seo'][$s][$f] ?? $v;
    if (($alt['seo'][$s][$f] ?? $v) !== $y) $dazu($s, "$name: „{$y}“");
  }
  return $aus;
}

// Dinge, die vor dem Veröffentlichen auffallen sollten. Sie verhindern nichts.
function website_warnungen(array $I): array {
  $w = [];
  foreach (INHALTE_SEO_SEITEN as $s) {
    $n = mb_strlen($I['seo'][$s]['titel'] ?? ''); if ($n && ($n < 25 || $n > 65)) $w[] = INHALTE_SEITEN[$s] . ": Der Google-Titel hat $n Zeichen, gut sind 25 bis 65.";
    $n = mb_strlen($I['seo'][$s]['beschreibung'] ?? ''); if ($n && ($n < 70 || $n > 160)) $w[] = INHALTE_SEITEN[$s] . ": Die Google-Beschreibung hat $n Zeichen, gut sind 70 bis 160.";
  }
  foreach ($I['bilder'] as $b) if ($b['alt'] === '') $w[] = 'Ein Foto hat noch keine Bildbeschreibung. Google und Menschen mit Sehbehinderung brauchen sie.';
  foreach ($I['abschnitte'] as $id => $a) {
    if (in_array($id, $I['versteckt'], true)) continue;
    foreach (inhalte_neuer_abschnitt($id, $a['art']) as $k => $t) if (!str_ends_with($k, '.knopf') && ($I['texte'][$k]['html'] ?? '') === $t) { $w[] = INHALTE_SEITEN[$a['seite']] . ': In einem neuen Abschnitt steht noch der Beispieltext.'; break; }
    if ($a['art'] === 'bild' && !isset($I['bilder']["$id.bild"])) $w[] = INHALTE_SEITEN[$a['seite']] . ': In einem neuen Abschnitt fehlt das Foto.';
  }
  foreach ($I['faq'] as $s => $f) foreach ($f['liste'] as $x) if ($x['frage'] === '' || $x['antwort'] === '') $w[] = INHALTE_SEITEN[$s] . ': Bei einer Frage fehlt die ' . ($x['frage'] === '' ? 'Frage' : 'Antwort') . '.';
  foreach (INHALTE_SEITEN as $s => $name) if (isset($I['texte']["$s.titel"]) && $I['texte']["$s.titel"]['html'] === '') $w[] = "$name: Die Hauptüberschrift ist leer.";
  if (($I['texte']['index.hero.titel']['html'] ?? 'x') === '') $w[] = 'Startseite: Die Hauptüberschrift ist leer.';
  foreach (['impressum', 'datenschutz'] as $s) if (($I['texte']["$s.text"]['html'] ?? 'x') === '') $w[] = INHALTE_SEITEN[$s] . ': Die Seite ist leer. Sie ist gesetzlich vorgeschrieben.';
  return array_values(array_unique($w));
}
// Geänderte Stellen, deren Ausgangstext ein Theme-Update inzwischen erneuert hat
function website_veraltet(array $I): array {
  $aus = [];
  foreach ($I['texte'] as $k => $t) {
    $v = inhalte_vorgaben(strtok($k, '.'))['texte'][$k] ?? null;
    if ($v && isset($t['basis']) && $t['basis'] !== inhalte_basis($v['html'])) $aus[] = ['art' => 'texte', 'key' => $k, 'seite' => strtok($k, '.'), 'text' => website_kurz($v['html'])];
  }
  foreach ($I['faq'] as $s => $f) if ($f['basis'] !== inhalte_basis(inhalte_vorgaben($s)['faq'] ?? [])) $aus[] = ['art' => 'faq', 'key' => $s, 'seite' => $s, 'text' => 'Häufige Fragen'];
  return $aus;
}

// ---------- Veröffentlichen ----------
function website_versionen(): array {
  $aus = [];
  foreach (array_reverse(glob(inhalte_ordner() . '/versionen/*.json') ?: []) as $f) {
    $d = json_decode((string)file_get_contents($f), true);
    if (is_array($d)) $aus[] = ['id' => basename($f, '.json'), 'zeit' => $d['zeit'], 'aenderungen' => $d['aenderungen']];
  }
  return $aus;
}
function website_veroeffentlichen(array $I): array {
  $alt = inhalte_live(); $neu = $I; $aend = website_aenderungen($alt, $neu);
  $jetzt = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')); $heute = $jetzt->format('Y-m-d');
  foreach (array_unique(array_filter(array_column($aend, 'seite'))) as $s) $neu['seitenstand'][$s] = $heute;
  $a = website_angaben_ausgabe($alt); $b = website_angaben_ausgabe($neu);
  if ($a != $b) $neu['seitenstand']['index'] = $heute;
  foreach (['leistungen', 'fahrtkosten', 'paypalAufschlag'] as $k) if ($a[$k] != $b[$k]) $neu['angaben']['preisstand'] = $heute;
  // Schon gebuchte Termine behalten den Preis, der bei der Buchung galt
  buchungspreise_festhalten(inhalte_einstellungen($alt));
  $erste = !inhalte_lesen('live');
  if ($erste) inhalte_schreiben('versionen/0', ['zeit' => $jetzt->format('c'), 'aenderungen' => ['Ausgangsfassung vor der ersten Änderung im Editor'], 'inhalt' => $alt]);
  $texte = array_column($aend, 'text');
  $id = $jetzt->format('Ymd-His') . '-' . bin2hex(random_bytes(2));
  inhalte_schreiben("versionen/$id", ['zeit' => $jetzt->format('c'), 'aenderungen' => $texte, 'inhalt' => $neu]);
  inhalte_schreiben('live', $neu);
  @unlink(inhalte_ordner() . '/entwurf.json'); @unlink(inhalte_ordner() . '/rueckgaengig.json');
  $alle = array_slice(array_reverse(glob(inhalte_ordner() . '/versionen/2*.json') ?: []), VERSIONEN_MAX);
  array_map('unlink', $alle);
  return ['zeit' => $jetzt->format('c'), 'aenderungen' => $texte];
}

// ---------- Fotos ----------
function website_bild_hochladen(array $up): array {
  $b = bild_einlesen($up);
  if (is_array($b)) return $b;
  $b = foto_verkleinern($b, BILD_MAX_KANTE);
  $ordner = inhalte_bilder_ordner(); $datei = 'animaequi-' . bin2hex(random_bytes(8)) . '.jpg';
  if (!is_dir($ordner)) @mkdir($ordner, 0755, true);
  imageinterlace($b, true);
  if (!@imagejpeg($b, "$ordner/$datei", 82)) return ['fehler' => 'speichern'];
  return ['datei' => $datei, 'breite' => imagesx($b), 'hoehe' => imagesy($b)];
}

// ---------- Ausgabe ----------
function website_zustand(array $I): array {
  $seiten = [];
  foreach (INHALTE_SEITEN as $s => $name) $seiten[] = ['id' => $s, 'name' => $name, 'abschnitte' => in_array($s, INHALTE_MIT_ABSCHNITTEN, true)];
  $seo = [];
  foreach (INHALTE_SEO_SEITEN as $s) { $v = inhalte_vorgaben($s); $seo[$s] = ['titel' => $I['seo'][$s]['titel'] ?? $v['titel'], 'beschreibung' => $I['seo'][$s]['beschreibung'] ?? $v['beschreibung']]; }
  $a = website_angaben_ausgabe($I); $a['arbeitszeiten'] = (object)$a['arbeitszeiten'];
  return ['ok' => true, 'stand' => $I['stand'], 'geaendert' => website_geaendert($I), 'seiten' => $seiten, 'angaben' => $a, 'seo' => $seo,
    'hinweis' => $I['hinweis'] + ['aktiv' => false, 'text' => '', 'bis' => ''], 'bilder' => (object)$I['bilder'], 'abschnitte' => (object)$I['abschnitte'],
    'werte' => array_map('inhalte_klartext', inhalte_werte($I, inhalte_einstellungen($I))), 'rueckgaengig' => is_file(inhalte_ordner() . '/rueckgaengig.json') && !empty(inhalte_lesen('rueckgaengig')['liste']),
    'aenderungen' => array_column(website_aenderungen(inhalte_live(), $I), 'text'), 'warnungen' => website_warnungen($I), 'veraltet' => website_veraltet($I),
    'aufbau' => function_exists('animaequi_vorschau_aktiv') && animaequi_vorschau_aktiv()];
}
// Veröffentlichte Inhalte als Daten, für die App
function website_oeffentlich(array $I, ?string $nur): array {
  $E = inhalte_einstellungen($I); $w = inhalte_werte($I, $E); $seiten = [];
  foreach (INHALTE_SEITEN as $s => $name) {
    if ($s === 'aufbau' || ($nur !== null && $nur !== $s)) continue;
    $v = inhalte_vorgaben($s); $texte = []; $bilder = [];
    foreach ($v['texte'] as $k => $_) $texte[$k] = trim(inhalte_werte_einsetzen(inhalte_text($k, $I), $w));
    foreach ($v['bilder'] as $k => $_) if (isset($I['bilder'][$k])) $bilder[$k] = website_bild_ausgabe($I['bilder'][$k]);
    $ab = [];
    if (in_array($s, INHALTE_MIT_ABSCHNITTEN, true)) foreach (inhalte_ordnung($s, $I) as $k) {
      if (in_array($k, $I['versteckt'], true)) continue;
      $a = $I['abschnitte'][$k] ?? null;
      $ab[] = !$a ? ['id' => $k, 'eigener' => false] : array_filter(['id' => $k, 'eigener' => true, 'art' => $a['art'], 'farbe' => $a['farbe'], 'titel' => inhalte_text("$k.titel", $I),
        'text' => inhalte_werte_einsetzen(inhalte_text("$k.text", $I), $w), 'knopf' => inhalte_text("$k.knopf", $I), 'bild' => isset($I['bilder']["$k.bild"]) ? website_bild_ausgabe($I['bilder']["$k.bild"]) : null], fn($x) => $x !== null && $x !== '');
    }
    $seiten[$s] = ['name' => $name, 'titel' => $I['seo'][$s]['titel'] ?? $v['titel'], 'beschreibung' => $I['seo'][$s]['beschreibung'] ?? $v['beschreibung'], 'texte' => $texte, 'bilder' => (object)$bilder, 'abschnitte' => $ab,
      'fragen' => array_map(fn($f) => ['frage' => $f['frage'], 'antwort' => inhalte_werte_einsetzen($f['antwort'], $w)], inhalte_faq($s, $I))];
  }
  return ['ok' => true, 'hinweis' => inhalte_hinweis($I) ?: null, 'kontakt' => $E['kontakt'], 'tourzeiten' => $E['tourzeitenText'], 'orte' => $E['orte'], 'preisstand' => $E['preisstand'],
    'leistungen' => array_map('leistung_ausgabe', $E['leistungen']), 'fahrtkosten' => $E['fahrtkosten'], 'seiten' => $seiten];
}
function website_bild_ausgabe(array $b): array { return ['url' => inhalte_bild_url($b['datei']), 'breite' => $b['breite'], 'hoehe' => $b['hoehe'], 'alt' => $b['alt']]; }

// ---------- Aufrufe ----------
function website_routen(string $methode, string $pfad): void {
  // Öffentlich, aber erst, wenn die Website selbst öffentlich ist
  if ($methode === 'GET' && $pfad === 'website') {
    if (function_exists('animaequi_vorschau_erlaubt') && !animaequi_vorschau_erlaubt()) antwort(['ok' => false, 'fehler' => 'aufbau'], 403);
    $s = text($_GET['seite'] ?? '', 40);
    if ($s !== '' && (!isset(INHALTE_SEITEN[$s]) || $s === 'aufbau')) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
    antwort(website_oeffentlich(inhalte_live(), $s === '' ? null : $s));
  }
  if (!str_starts_with($pfad, 'admin/website')) return;
  nur_admin();

  // Ein Aufruf ändert den Entwurf nur, wenn er auf dem aktuellen Stand aufbaut (zweites Gerät, zweiter Tab)
  $aendern = function (int $stand, callable $fn): never {
    $r = website_gesperrt(function () use ($stand, $fn) {
      $I = website_entwurf();
      if ($stand !== (int)$I['stand']) return ['fehler' => 'konflikt'];
      $neu = $fn($I);
      if (isset($neu['fehler'])) return $neu;
      $neu['stand'] = $I['stand'] + 1;
      inhalte_schreiben('rueckgaengig', ['liste' => array_slice([...(inhalte_lesen('rueckgaengig')['liste'] ?? []), $I], -40)]);
      inhalte_schreiben('entwurf', $neu);
      return $neu;
    });
    if (isset($r['fehler'])) antwort(['ok' => false] + $r, $r['fehler'] === 'konflikt' ? 409 : 422);
    antwort(website_zustand($r));
  };

  switch ("$methode $pfad") {
    case 'GET admin/website': antwort(website_zustand(website_entwurf()));

    case 'GET admin/website/seite':
      $s = text($_GET['seite'] ?? '', 40);
      if (!isset(INHALTE_SEITEN[$s])) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      $html = animaequi_html("$s.html", website_entwurf(), ($_GET['ansicht'] ?? '') !== 'vorschau');
      // Ohne Skripte: Im Editor soll nichts gebucht, gezählt oder installiert werden
      antwort(['ok' => true, 'html' => preg_replace('#<script\b(?![^>]*ld\+json)[^>]*>.*?</script>\s*#s', '', $html)]);

    case 'PATCH admin/website':
      $d = eingabe();
      $aendern((int)($d['stand'] ?? -1), fn($I) => website_anwenden($I, $d));

    // multipart/form-data: bild, platz, alt, stand
    case 'POST admin/website/bilder':
      $platz = text($_POST['platz'] ?? '', 80); $I = website_entwurf(); $id = strtok($platz, '.');
      if (!isset(inhalte_vorgaben($id)['bilder'][$platz]) && !(($I['abschnitte'][$id]['art'] ?? '') === 'bild' && $platz === "$id.bild")) antwort(['ok' => false, 'fehler' => empty($_POST) ? 'zu_gross' : 'eingabe'], 422);
      if ((int)($_POST['stand'] ?? -1) !== (int)$I['stand']) antwort(['ok' => false, 'fehler' => 'konflikt'], 409);
      $b = empty($_FILES['bild']) ? ['fehler' => 'upload'] : website_bild_hochladen($_FILES['bild']);
      if (isset($b['fehler'])) antwort(['ok' => false, 'fehler' => $b['fehler']], 422);
      $alt = text($_POST['alt'] ?? '', 200);
      $aendern((int)$_POST['stand'], function ($I) use ($platz, $b, $alt) { $I['bilder'][$platz] = $b + ['alt' => $alt]; return $I; });

    case 'POST admin/website/veroeffentlichen':
      $stand = (int)(eingabe()['stand'] ?? -1);
      $r = website_gesperrt(function () use ($stand) {
        $I = website_entwurf();
        if ($stand !== (int)$I['stand']) return ['fehler' => 'konflikt'];
        if (!website_geaendert($I)) return ['fehler' => 'nichts_geaendert'];
        return website_veroeffentlichen($I);
      });
      antwort(isset($r['fehler']) ? ['ok' => false] + $r : ['ok' => true] + $r, isset($r['fehler']) ? 409 : 200);

    case 'POST admin/website/verwerfen':
      // Der Stand zählt weiter, damit ein zweites Gerät den Wechsel bemerkt
      $aendern((int)(eingabe()['stand'] ?? -1), fn($I) => array_merge(inhalte_live(), ['stand' => $I['stand']]));

    // Letzte Änderung am Entwurf zurücknehmen
    case 'POST admin/website/rueckgaengig':
      $stand = (int)(eingabe()['stand'] ?? -1);
      $r = website_gesperrt(function () use ($stand) {
        $I = website_entwurf(); $liste = inhalte_lesen('rueckgaengig')['liste'] ?? [];
        if ($stand !== (int)$I['stand']) return ['fehler' => 'konflikt'];
        if (!$liste) return ['fehler' => 'nichts_geaendert'];
        $neu = array_merge(array_pop($liste), ['stand' => $I['stand'] + 1]);
        inhalte_schreiben('entwurf', $neu); inhalte_schreiben('rueckgaengig', ['liste' => $liste]);
        return $neu;
      });
      antwort(isset($r['fehler']) ? ['ok' => false] + $r : website_zustand($r), isset($r['fehler']) ? 409 : 200);

    case 'GET admin/website/versionen': antwort(['ok' => true, 'versionen' => website_versionen()]);

    // Frühere Fassung in den Entwurf holen. Live geht sie erst mit „Veröffentlichen“.
    case 'POST admin/website/wiederherstellen':
      $d = eingabe(); $id = text($d['id'] ?? '', 40);
      $v = preg_match('/^(0|\d{8}-\d{6}-[0-9a-f]{4})$/', $id) ? inhalte_lesen("versionen/$id") : null;
      if (!isset($v['inhalt'])) antwort(['ok' => false, 'fehler' => 'nicht_gefunden'], 404);
      $aendern((int)($d['stand'] ?? -1), fn($I) => array_merge(INHALTE_LEER, $v['inhalt'], ['stand' => $I['stand'], 'seitenstand' => inhalte_live()['seitenstand']]));
  }
}
