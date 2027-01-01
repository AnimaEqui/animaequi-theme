<?php
// ============================================================
//  Inhalte der Website (Website-Editor)
//
//  Die HTML-Dateien im Theme sind die Vorlage. Was im Editor geändert wird, liegt außerhalb
//  des Themes in wp-content/animaequi-daten/website/ und überlebt jedes Theme-Update:
//    live.json       veröffentlichter Stand
//    entwurf.json    Entwurf, nur im Editor sichtbar
//    versionen/      jede Veröffentlichung mit Change-Log
//  Gespeichert werden nur Abweichungen von der Vorlage.
//
//  Kennzeichen in den Vorlagen (werden beim Ausliefern entfernt):
//    data-e="seite.name"        bearbeitbarer Text, data-art="absatz|liste|block" (ohne = eine Zeile)
//    data-w="preis.training"    Wert aus den Angaben (Preise, Zeiten, Kontakt), überall gleich
//    data-bereich, data-name    Abschnitt, der sich verschieben und ausblenden lässt
//    data-bild, data-alt        Platz für ein Foto
//    data-faq, data-preise      Fragenliste, Preisliste
//
//  Diese Datei kennt weder WordPress noch die API und wird von beiden benutzt.
// ============================================================

const INHALTE_SEITEN = [
  'index' => 'Startseite',
  'biotensegrales-training' => 'Biotensegrales Training',
  'termin' => 'Termin buchen',
  'impressum' => 'Impressum',
  'datenschutz' => 'Datenschutz',
  'aufbau' => 'Seite im Aufbau',
];
const INHALTE_SEO_SEITEN = ['index', 'biotensegrales-training', 'termin'];
const INHALTE_MIT_ABSCHNITTEN = ['index', 'biotensegrales-training'];
const INHALTE_LEER = ['stand' => 0, 'texte' => [], 'faq' => [], 'bilder' => [], 'versteckt' => [], 'ordnung' => [], 'abschnitte' => [],
  'hinweis' => [], 'angaben' => [], 'seo' => [], 'seitenstand' => []];

// ---------- Ablage ----------
function inhalte_ordner(): string { return (defined('ANIMAEQUI_DATEN') ? ANIMAEQUI_DATEN : __DIR__ . '/../data') . '/website'; }
function inhalte_theme(): string { return dirname(__DIR__, 2); }
function inhalte_bilder_ordner(): string { return defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/uploads/animaequi' : inhalte_theme() . '/uploads/animaequi'; }
function inhalte_bild_url(string $datei): string { return (function_exists('content_url') ? content_url('/uploads/animaequi/') : '/wp-content/uploads/animaequi/') . $datei; }

function inhalte_lesen(string $was): ?array {
  $d = json_decode((string)@file_get_contents(inhalte_ordner() . "/$was.json"), true);
  return is_array($d) ? array_merge(INHALTE_LEER, $d) : null;
}
function inhalte_schreiben(string $was, array $d): void {
  $f = inhalte_ordner() . "/$was.json";
  if (!is_dir(dirname($f))) @mkdir(dirname($f), 0755, true);
  // Erst daneben schreiben, dann umbenennen: So liest niemand eine halb geschriebene Datei
  $neu = $f . '.' . bin2hex(random_bytes(4)) . '.neu';
  $text = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
  if (@file_put_contents($neu, $text) !== strlen($text) || !@rename($neu, $f)) { @unlink($neu); throw new RuntimeException("Inhalte nicht gespeichert: $was"); }
}
function inhalte_live(): array { static $d = null; return $d ??= inhalte_lesen('live') ?? INHALTE_LEER; }

// ---------- Angaben (Preise, Zeiten, Kontakt) ----------
function inhalte_standard(): array { static $e = null; return $e ??= require __DIR__ . '/../einstellungen.php'; }

// Einstellungen der Buchung mit den Angaben aus dem Editor. 'leistungen' = aktuell buchbar,
// 'leistungenAlle' = auch abgeschaltete, damit alte Termine ihren Namen behalten.
function inhalte_einstellungen(?array $I = null): array {
  $I ??= inhalte_live();
  $S = inhalte_standard(); $E = $S;
  foreach ($I['angaben'] as $k => $v) $E[$k] = $v;
  if (isset($I['angaben']['kontakt'])) $E['kontakt'] = $I['angaben']['kontakt'] + $S['kontakt'];
  if (isset($I['angaben']['leistungen'])) {
    $alt = array_column($S['leistungen'], null, 'id');
    $E['leistungen'] = array_map(function ($l) use ($alt) {
      $a = $alt[$l['id']] ?? null;
      $gleich = $a && $a['beschreibung'] === $l['beschreibung'] && $a['dauer'] === $l['dauer'];
      return $l + ['info' => $gleich ? $a['info'] : $l['beschreibung'], 'seo' => $gleich && $a['name'] === $l['name'] ? $a['seo'] : $l['beschreibung']];
    }, $I['angaben']['leistungen']);
  }
  if (isset($I['angaben']['paypalAufschlag'])) foreach ($E['zahlungsarten'] as &$z) if ($z['id'] === 'paypal') $z['aufschlag'] = $I['angaben']['paypalAufschlag'];
  unset($z, $E['paypalAufschlag']);
  $E['leistungenAlle'] = $E['leistungen'];
  $E['leistungen'] = array_values(array_filter($E['leistungen'], fn($l) => ($l['aktiv'] ?? true) !== false));
  return $E;
}

function inhalte_euro(float $x): string { return (floor($x) == $x ? number_format($x, 0, ',', '.') : number_format($x, 2, ',', '.')) . ' €'; }
function inhalte_esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'); }
function inhalte_telefon(string $t): string { $n = preg_replace('/[^\d+]/', '', $t); return str_starts_with($n, '00') ? '+' . substr($n, 2) : (str_starts_with($n, '0') ? '+49' . substr($n, 1) : $n); }
function inhalte_zeit(string $iso): string { return '<time datetime="' . inhalte_esc($iso) . '">' . implode('.', array_reverse(explode('-', $iso))) . '</time>'; }
function inhalte_orte(array $orte): string { $l = array_pop($orte); return $orte ? implode(', ', $orte) . " und $l" : (string)$l; }

// Alle Werte für data-w als HTML
function inhalte_werte(array $I, array $E): array {
  $k = array_map('inhalte_esc', $E['kontakt']);
  $pp = array_column($E['zahlungsarten'], 'aufschlag', 'id')['paypal'] ?? 0;
  $w = [
    'fahrt.frei' => (string)$E['fahrtkosten']['freiKm'], 'fahrt.km' => number_format($E['fahrtkosten']['euroProKm'], 2, ',', '.') . ' €',
    'paypal.aufschlag' => number_format($pp, 2, ',', '.') . ' €', 'tourzeiten' => inhalte_esc($E['tourzeitenText']),
    'telefon' => '<a href="tel:' . inhalte_esc(inhalte_telefon($E['kontakt']['telefon'])) . '">' . $k['telefon'] . '</a>',
    'email' => '<a href="mailto:' . $k['email'] . '">' . $k['email'] . '</a>',
    'strasse' => $k['strasse'], 'ort' => $k['plz'] . ' ' . $k['ort'], 'orte' => inhalte_esc(inhalte_orte($E['orte'])),
    'preisstand' => inhalte_zeit($E['preisstand']),
  ];
  foreach ($E['leistungenAlle'] as $l) { $w['preis.' . $l['id']] = inhalte_euro($l['preis']); $w['dauer.' . $l['id']] = (string)$l['dauer']; }
  foreach ($I['seitenstand'] as $s => $d) $w["stand.$s"] = inhalte_zeit($d);
  return $w;
}
function inhalte_werte_einsetzen(string $html, array $w, bool $bearbeiten = false): string {
  return preg_replace_callback('#<span data-w="([a-z0-9._-]+)">(.*?)</span>#su', function ($m) use ($w, $bearbeiten) {
    $v = $w[$m[1]] ?? $m[2];
    return $bearbeiten ? '<span data-w="' . $m[1] . '" class="ed-wert" contenteditable="false">' . $v . '</span>' : $v;
  }, $html);
}
function inhalte_klartext(string $html): string {
  $html = preg_replace('#<br\s*/?>|</(p|li|h2|h3)>#i', ' ', $html);
  return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

// ---------- Vorlagen lesen ----------
// Element mit einem Kennzeichen suchen. Zählt gleichnamige Tags mit, damit das richtige Ende gefunden wird.
function inhalte_element(string $html, string $attr, int $ab = 0): ?array {
  if (!preg_match('#<([a-z][a-z0-9]*)\b[^>]*?\s' . $attr . '="([^"]*)"[^>]*>#', $html, $m, PREG_OFFSET_CAPTURE, $ab)) return null;
  $tag = $m[1][0]; $start = $m[0][1]; $innen = $start + strlen($m[0][0]); $tiefe = 1; $pos = $innen;
  while (preg_match('#<(/?)' . $tag . '\b[^>]*>#', $html, $t, PREG_OFFSET_CAPTURE, $pos)) {
    $pos = $t[0][1] + strlen($t[0][0]);
    $tiefe += $t[1][0] === '/' ? -1 : 1;
    if ($tiefe === 0) return ['tag' => $tag, 'wert' => $m[2][0], 'auf' => $m[0][0], 'start' => $start, 'ende' => $pos, 'inhalt' => substr($html, $innen, $t[0][1] - $innen), 'zu' => $t[0][0]];
  }
  return null;
}
// Jedes Element mit dem Kennzeichen durch das Ergebnis von $fn ersetzen
function inhalte_ersetzen(string $html, string $attr, callable $fn): string {
  $ab = 0;
  while ($e = inhalte_element($html, $attr, $ab)) {
    $neu = $fn($e);
    $html = substr($html, 0, $e['start']) . $neu . substr($html, $e['ende']);
    $ab = $e['start'] + strlen($neu);
  }
  return $html;
}
function inhalte_attribut(string $auf, string $name): string { return preg_match('#\s' . $name . '="([^"]*)"#', $auf, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : ''; }

function inhalte_vorlage(string $seite): string {
  static $c = [];
  if (!isset(INHALTE_SEITEN[$seite])) return '';
  return $c[$seite] ??= (string)file_get_contents(inhalte_theme() . "/$seite.html");
}
// Was die Vorlage einer Seite vorgibt: Texte, Fragen, Abschnitte, Bilder, Titel und Beschreibung
function inhalte_vorgaben(string $seite): array {
  static $c = [];
  if (isset($c[$seite])) return $c[$seite];
  $html = inhalte_vorlage($seite); $v = ['texte' => [], 'faq' => null, 'bereiche' => [], 'bilder' => []];
  inhalte_ersetzen($html, 'data-e', function ($e) use (&$v) {
    $v['texte'][$e['wert']] = ['html' => $e['inhalt'], 'art' => inhalte_attribut($e['auf'], 'data-art') ?: 'zeile'];
    return '';
  });
  if ($f = inhalte_element($html, 'data-faq')) {
    preg_match_all('#<summary><h3>(.*?)</h3></summary><p>(.*?)</p>\s*</details>#s', $f['inhalt'], $m, PREG_SET_ORDER);
    $v['faq'] = array_map(fn($x) => ['frage' => inhalte_klartext($x[1]), 'antwort' => $x[2]], $m);
  }
  $ab = 0;
  while ($b = inhalte_element($html, 'data-bereich', $ab)) { $v['bereiche'][$b['wert']] = inhalte_attribut($b['auf'], 'data-name'); $ab = $b['ende']; }
  $ab = 0;
  while ($b = inhalte_element($html, 'data-bild', $ab)) { $v['bilder'][$b['wert']] = inhalte_attribut($b['auf'], 'data-alt'); $ab = $b['ende']; }
  $v['titel'] = preg_match('#<title>(.*?)</title>#s', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
  $v['beschreibung'] = preg_match('#<meta name="description" content="([^"]*)"#', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
  return $c[$seite] = $v;
}
// Fingerabdruck der Vorlage: zeigt später, ob ein Update den Ausgangstext geändert hat
function inhalte_basis(string|array $x): string { return substr(md5(is_array($x) ? json_encode($x) : trim($x)), 0, 12); }

function inhalte_text(string $key, array $I): string {
  return $I['texte'][$key]['html'] ?? inhalte_vorgaben(strtok($key, '.'))['texte'][$key]['html'] ?? '';
}
function inhalte_faq(string $seite, array $I): array { return $I['faq'][$seite]['liste'] ?? inhalte_vorgaben($seite)['faq'] ?? []; }

// Reihenfolge der Abschnitte: gespeicherte Ordnung; neue Abschnitte aus einem Update kommen hinter ihren Vorgänger
function inhalte_ordnung(string $seite, array $I): array {
  $vorlage = array_keys(inhalte_vorgaben($seite)['bereiche']);
  $eigene = array_keys(array_filter($I['abschnitte'], fn($a) => $a['seite'] === $seite));
  $liste = array_values(array_unique(array_intersect($I['ordnung'][$seite] ?? $vorlage, [...$vorlage, ...$eigene])));
  foreach ($vorlage as $n => $k) {
    if (in_array($k, $liste, true)) continue;
    $nach = $n ? array_search($vorlage[$n - 1], $liste, true) : false;
    array_splice($liste, $nach === false ? 0 : $nach + 1, 0, [$k]);
  }
  foreach ($eigene as $k) if (!in_array($k, $liste, true)) $liste[] = $k;
  return $liste;
}

// ---------- Eigene Abschnitte ----------
const INHALTE_ABSCHNITTSARTEN = ['text' => 'Text', 'bild' => 'Bild mit Text', 'knopf' => 'Text mit Terminknopf'];
const INHALTE_FARBEN = ['hell' => 'Hell', 'sand' => 'Sand', 'dunkel' => 'Dunkel'];
// Ausgangstexte eines neuen Abschnitts. Sie stehen schon im Entwurf, damit nie ein Platzhalter unbemerkt fehlt.
function inhalte_neuer_abschnitt(string $id, string $art): array {
  $t = ["$id.titel" => 'Neue Überschrift', "$id.text" => '<p>Hier steht dein Text. Klicke hinein und schreib los.</p>'];
  if ($art === 'knopf') $t["$id.knopf"] = 'Termin buchen';
  return $t;
}
function inhalte_abschnitt_art(string $key): string { return str_ends_with($key, '.text') ? 'block' : 'zeile'; }
function inhalte_abschnitt_html(string $id, array $a): string {
  $artikel = $a['seite'] !== 'index';
  $bild = $a['art'] === 'bild' ? "<div class=\"eigener-bild\" data-bild=\"$id.bild\" data-alt=\"\"></div>" : '';
  $knopf = $a['art'] === 'knopf' ? '<div class="actions"><a class="btn ' . ($a['farbe'] === 'dunkel' ? 'btn-fill' : 'btn-dark') . "\" href=\"termin.html\" data-e=\"$id.knopf\"></a></div>" : '';
  $innen = "$bild<div class=\"eigener-text\"><h2 data-e=\"$id.titel\"></h2><div data-e=\"$id.text\" data-art=\"block\"></div>$knopf</div>";
  return $artikel ? "<section class=\"eigener-artikel\" id=\"$id\" data-bereich=\"$id\" data-name=\"Eigener Abschnitt\">$innen</section>"
    : "<section class=\"eigener eigener-{$a['farbe']}\" id=\"$id\" data-bereich=\"$id\" data-name=\"Eigener Abschnitt\"><div class=\"wrap\">$innen</div></section>";
}

// ---------- Seite zusammensetzen ----------
// Liefert die Seite noch mit den relativen Pfaden der Vorlage; functions.php schreibt sie danach auf WordPress-Adressen um.
function inhalte_seite(string $seite, array $I, bool $bearbeiten = false): string {
  $E = inhalte_einstellungen($I); $w = inhalte_werte($I, $E);
  $html = inhalte_vorlage($seite);

  // Abschnitte ordnen, ausblenden, eigene einfügen
  $weg = [];
  if (in_array($seite, INHALTE_MIT_ABSCHNITTEN, true)) {
    $teile = []; $von = $bis = null; $ab = 0;
    while ($b = inhalte_element($html, 'data-bereich', $ab)) {
      $teile[$b['wert']] = substr($html, $b['start'], $b['ende'] - $b['start']);
      $von ??= $b['start']; $bis = $ab = $b['ende'];
    }
    foreach ($I['abschnitte'] as $id => $a) if ($a['seite'] === $seite) $teile[$id] = inhalte_abschnitt_html($id, $a);
    $neu = [];
    foreach (inhalte_ordnung($seite, $I) as $k) {
      if (!in_array($k, $I['versteckt'], true)) { $neu[] = $teile[$k]; continue; }
      if ($bearbeiten) { $neu[] = preg_replace('/ data-bereich=/', ' data-aus="1" data-bereich=', $teile[$k], 1); continue; }
      if (preg_match_all('#\sid="([^"]+)"#', $teile[$k], $m)) array_push($weg, ...$m[1]);
    }
    if ($von !== null) $html = substr($html, 0, $von) . implode("\n\n  ", $neu) . substr($html, $bis);
  }

  // Texte
  $html = inhalte_ersetzen($html, 'data-e', function ($e) use ($I, $bearbeiten) {
    $inhalt = $I['texte'][$e['wert']]['html'] ?? $e['inhalt'];
    if ($inhalt === '' && !$bearbeiten) return ''; // geleerter Text: Element ganz weglassen
    return $e['auf'] . $inhalt . $e['zu'];
  });

  // Häufige Fragen
  $html = inhalte_ersetzen($html, 'data-faq', function ($e) use ($seite, $I, $bearbeiten) {
    if (!$bearbeiten && !isset($I['faq'][$seite])) return $e['auf'] . $e['inhalt'] . $e['zu'];
    $z = '';
    foreach (inhalte_faq($seite, $I) as $f) $z .= $bearbeiten
      ? '<div class="ed-frage"><h3 class="ed-f">' . inhalte_esc($f['frage']) . '</h3><p class="ed-a">' . $f['antwort'] . '</p></div>'
      : '        <details><summary><h3>' . inhalte_esc($f['frage']) . '</h3></summary><p>' . $f['antwort'] . "</p></details>\n";
    return $e['auf'] . "\n$z" . $e['zu'];
  });

  // Preisliste
  $html = inhalte_ersetzen($html, 'data-preise', function ($e) use ($E) {
    $z = '';
    foreach ($E['leistungen'] as $l) $z .= '        <li><div><h3>' . inhalte_esc($l['name']) . '</h3>' . ($l['beschreibung'] !== '' ? '<p>' . inhalte_esc($l['beschreibung']) . '</p>' : '')
      . '</div><span class="price">' . inhalte_euro($l['preis']) . "</span></li>\n";
    return $e['auf'] . "\n$z      " . $e['zu'];
  });

  // Bilder
  $html = inhalte_ersetzen($html, 'data-bild', function ($e) use ($I, $bearbeiten) {
    $b = $I['bilder'][$e['wert']] ?? null;
    if ($b) return $e['auf'] . '<img src="' . inhalte_esc(inhalte_bild_url($b['datei'])) . '" width="' . (int)$b['breite'] . '" height="' . (int)$b['hoehe'] . '" alt="' . inhalte_esc($b['alt']) . '" loading="lazy">' . $e['zu'];
    return $e['inhalt'] !== '' || $bearbeiten ? $e['auf'] . $e['inhalt'] . $e['zu'] : '';
  });

  $html = inhalte_werte_einsetzen($html, $w, $bearbeiten);

  // Verweise auf ausgeblendete Abschnitte der Startseite, auf allen Seiten
  foreach (array_unique([...$weg, ...inhalte_versteckte_anker($I)]) as $id) {
    $ziel = '(?:index\.html)?\#' . preg_quote($id, '#');
    if (!in_array($id, $weg, true)) $ziel = 'index\.html\#' . preg_quote($id, '#');
    $html = preg_replace('#[ \t]*<li><a\b[^>]*href="' . $ziel . '"[^>]*>.*?</a></li>\n?#s', '', $html);
    $html = preg_replace('#<a\b(?=[^>]*class="[^"]*\b(?:btn|card-link)\b)[^>]*href="' . $ziel . '"[^>]*>.*?</a>#s', '', $html);
    $html = preg_replace('#<a\b[^>]*href="' . $ziel . '"[^>]*>(.*?)</a>#s', '$1', $html);
  }

  // Hinweis-Leiste
  if ($h = inhalte_hinweis($I)) {
    if (!in_array($seite, ['impressum', 'datenschutz', 'aufbau'], true)) $html = preg_replace('#</header>#', '</header>' . "\n" . '<div class="hinweis-leiste" role="note"><p>' . str_replace(['\\', '$'], ['\\\\', '\$'], nl2br(inhalte_esc($h))) . '</p></div>', $html, 1);
  }

  $html = inhalte_seo($html, $seite, $I, $E, $w);
  if (!$bearbeiten) $html = preg_replace('#\sdata-(?:e|art|bereich|name|bild|alt|faq|preise)="[^"]*"#', '', $html);
  return $html;
}
function inhalte_versteckte_anker(array $I): array {
  $ids = []; $html = inhalte_vorlage('index');
  foreach ($I['versteckt'] as $k) {
    $ab = 0;
    while ($b = inhalte_element($html, 'data-bereich', $ab)) {
      if ($b['wert'] === $k && preg_match_all('#\sid="([^"]+)"#', substr($html, $b['start'], $b['ende'] - $b['start']), $m)) array_push($ids, ...$m[1]);
      $ab = $b['ende'];
    }
  }
  return $ids;
}
function inhalte_hinweis(array $I): string {
  $h = $I['hinweis'];
  if (empty($h['aktiv']) || ($h['text'] ?? '') === '') return '';
  return ($h['bis'] ?? '') !== '' && $h['bis'] < (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d') ? '' : $h['text'];
}

// ---------- SEO und GEO ----------
// Titel, Beschreibung und strukturierte Daten folgen immer dem sichtbaren Inhalt.
function inhalte_seo(string $html, string $seite, array $I, array $E, array $w): string {
  $v = inhalte_vorgaben($seite); $s = $I['seo'][$seite] ?? [];
  $ersetze = fn(string $muster, string $wert) => preg_replace_callback($muster, fn($m) => $m[1] . inhalte_esc($wert) . $m[2], $html);
  if (isset($s['titel'])) { $html = $ersetze('#(<title>).*?(</title>)#s', $s['titel']); $html = $ersetze('#(<meta property="og:title" content=")[^"]*(")#', $s['titel']); }
  if (isset($s['beschreibung'])) { $html = $ersetze('#(<meta name="description" content=")[^"]*(")#', $s['beschreibung']); $html = $ersetze('#(<meta property="og:description" content=")[^"]*(")#', $s['beschreibung']); }
  if (!in_array($seite, INHALTE_SEO_SEITEN, true)) return $html;

  return preg_replace_callback('#(<script type="application/ld\+json">)(.*?)(</script>)#s', function ($m) use ($html, $seite, $I, $E, $w, $s) {
    $d = json_decode($m[2], true);
    if (!is_array($d)) return $m[0];
    $knoten = isset($d['@graph']) ? $d['@graph'] : [$d];
    $text = fn(string $k) => inhalte_klartext(inhalte_werte_einsetzen(inhalte_text($k, $I), $w));
    foreach ($knoten as $n => &$k) {
      $typ = $k['@type'] ?? '';
      if ($typ === 'LocalBusiness') {
        $o = $E['kontakt'];
        $k['telephone'] = inhalte_telefon($o['telefon']); $k['email'] = $o['email'];
        $k['address'] = array_merge($k['address'], ['streetAddress' => $o['strasse'], 'postalCode' => $o['plz'], 'addressLocality' => $o['ort']]);
        $k['areaServed'] = array_map(fn($x) => ['@type' => str_starts_with($x, 'Landkreis') ? 'AdministrativeArea' : 'City', 'name' => $x], $E['orte']);
        $preise = array_column($E['leistungen'], 'preis');
        if ($preise) $k['priceRange'] = min($preise) === max($preise) ? inhalte_euro(min($preise)) : str_replace(' €', '', inhalte_euro(min($preise))) . '–' . inhalte_euro(max($preise));
        $tage = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']; $k['openingHoursSpecification'] = [];
        foreach ($E['arbeitszeiten'] as $t => $z) $k['openingHoursSpecification'][] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $tage[$t], 'opens' => $z[0], 'closes' => $z[1]];
        $k['hasOfferCatalog']['itemListElement'] = array_map(fn($l) => ['@type' => 'Offer', 'price' => (string)$l['preis'], 'priceCurrency' => 'EUR',
          'itemOffered' => array_filter(['@type' => 'Service', 'name' => $l['name'], 'description' => $l['seo']])], $E['leistungen']);
        $k['founder']['hasCredential'] = array_map(fn($q) => ['@type' => 'EducationalOccupationalCredential', 'name' => $q], inhalte_qualifikationen($I));
        if (isset($I['bilder']['index.foto'])) $k['founder']['image'] = '{{HOME}}' . preg_replace('#^https?://[^/]+#', '', inhalte_bild_url($I['bilder']['index.foto']['datei']));
        if (isset($s['beschreibung'])) $k['description'] = $s['beschreibung'];
      }
      if ($typ === 'FAQPage') {
        if (!str_contains($html, 'data-faq=') || !($liste = inhalte_faq($seite, $I))) { unset($knoten[$n]); continue; }
        $k['mainEntity'] = array_map(fn($f) => ['@type' => 'Question', 'name' => $f['frage'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => inhalte_antwort_text($f['antwort'], $w)]], $liste);
      }
      if ($typ === 'Article') {
        $k['headline'] = $text("$seite.titel");
        if (isset($s['beschreibung'])) $k['description'] = $s['beschreibung'];
      }
      if ($typ === 'WebPage' && isset($s['titel'])) $k['name'] = $s['titel'];
      if (isset($k['dateModified'], $I['seitenstand'][$seite])) $k['dateModified'] = $I['seitenstand'][$seite];
    }
    unset($k);
    if (isset($d['@graph'])) $d['@graph'] = array_values($knoten); else $d = $knoten[0];
    return $m[1] . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . $m[3];
  }, $html);
}
// Antwort als reiner Text. Ein „Mehr dazu“-Link am Ende gehört nicht in die Antwort.
function inhalte_antwort_text(string $html, array $w): string {
  return inhalte_klartext(preg_replace('#(?<=[.!?])\s*<a\b[^>]*>[^<]*</a>\s*$#', '', inhalte_werte_einsetzen($html, $w)));
}
function inhalte_qualifikationen(array $I): array {
  preg_match_all('#<li>(.*?)</li>#s', inhalte_text('index.quali.liste', $I), $m);
  return array_values(array_filter(array_map('inhalte_klartext', $m[1])));
}

// Kurzfassung für KI-Assistenten (llms.txt)
function inhalte_llms(array $I): string {
  $E = inhalte_einstellungen($I); $w = array_map('inhalte_klartext', inhalte_werte($I, $E));
  $t = (string)file_get_contents(inhalte_theme() . '/llms.txt');
  $t = preg_replace_callback('#\{\{w\.([a-z0-9._-]+)\}\}#', fn($m) => $w[$m[1]] ?? '', $t);
  $namen = array_column($E['leistungenAlle'], 'name', 'id');
  $leistungen = implode("\n", array_map(fn($l) => "- {$l['name']}: " . inhalte_euro($l['preis']) . ($l['seo'] !== '' ? ' (' . rtrim($l['seo'], '.') . ')' : ''), $E['leistungen']));
  $faq = '';
  foreach (INHALTE_MIT_ABSCHNITTEN as $s) if (!in_array("$s.fragen", $I['versteckt'], true)) foreach (inhalte_faq($s, $I) as $f) $faq .= "- {$f['frage']} " . inhalte_antwort_text($f['antwort'], inhalte_werte($I, $E)) . "\n";
  $eigene = '';
  foreach ($I['abschnitte'] as $id => $a) {
    if (in_array($id, $I['versteckt'], true)) continue;
    $eigene .= '- ' . inhalte_klartext(inhalte_text_eigen("$id.titel", $I)) . ': ' . inhalte_klartext(inhalte_werte_einsetzen(inhalte_text_eigen("$id.text", $I), inhalte_werte($I, $E))) . "\n";
  }
  $h = inhalte_hinweis($I);
  $bis = ($I['hinweis']['bis'] ?? '') !== '' ? ' (gilt bis ' . inhalte_klartext(inhalte_zeit($I['hinweis']['bis'])) . ')' : '';
  return strtr($t, [
    '{{LEISTUNGEN}}' => $leistungen,
    '{{QUALIFIKATIONEN}}' => implode("\n", array_map(fn($q) => "- $q", inhalte_qualifikationen($I))),
    '{{FAQ}}' => $faq !== '' ? "## Häufige Fragen\n\n$faq\n" : '',
    '{{ABSCHNITTE}}' => ($h !== '' ? "## Aktueller Hinweis\n\n- " . inhalte_klartext(nl2br($h)) . "$bis\n\n" : '') . ($eigene !== '' ? "## Weitere Informationen\n\n$eigene\n" : ''),
  ]);
}
function inhalte_text_eigen(string $key, array $I): string { return $I['texte'][$key]['html'] ?? ''; }

// ---------- Eingaben säubern ----------
// Lässt nur einfache Auszeichnung durch. Alles andere aus Word, Google Docs usw. fällt weg.
function inhalte_saeubern(string $html, string $art): string {
  if (!class_exists('DOMDocument')) throw new RuntimeException('PHP-Erweiterung dom fehlt');
  $html = str_replace("\u{00A0}", ' ', mb_substr(mb_scrub($html, 'UTF-8'), 0, 60000));
  $dom = new DOMDocument(); $vorher = libxml_use_internal_errors(true);
  $dom->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>', LIBXML_NONET);
  libxml_clear_errors(); libxml_use_internal_errors($vorher);
  $body = $dom->getElementsByTagName('body')->item(0);
  if (!$body) return '';
  $aus = match ($art) {
    'block' => inhalte_block($body),
    'liste' => inhalte_listenpunkte($body),
    default => inhalte_inline($body, $art !== 'zeile'),
  };
  $aus = trim(preg_replace(['#[ \t\r\n]+#', '#(?:\s*<br>\s*)+(?=</(?:p|li|h2|h3)>|$)#'], [' ', ''], $aus));
  return inhalte_klartext($aus) === '' ? '' : $aus;
}
const INHALTE_BLOCK = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'section', 'article', 'table', 'tbody', 'tr', 'td', 'blockquote', 'pre'];
function inhalte_inline(DOMNode $n, bool $links): string {
  $aus = '';
  foreach ($n->childNodes as $k) {
    if ($k instanceof DOMText) { $aus .= htmlspecialchars($k->data, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'); continue; }
    if (!$k instanceof DOMElement) continue;
    $t = strtolower($k->tagName);
    if (in_array($t, ['script', 'style', 'title', 'head', 'template', 'svg', 'iframe', 'object'], true)) continue;
    if ($t === 'br') { $aus .= '<br>'; continue; }
    if ($t === 'span' && preg_match('/^[a-z0-9._-]+$/', $w = $k->getAttribute('data-w'))) { $aus .= '<span data-w="' . $w . '">' . htmlspecialchars($k->textContent, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>'; continue; }
    $i = inhalte_inline($k, $links);
    if (trim($i) === '') { $aus .= $i; continue; }
    if (in_array($t, ['b', 'strong'], true)) $aus .= "<strong>$i</strong>";
    elseif (in_array($t, ['i', 'em'], true)) $aus .= "<em>$i</em>";
    elseif ($t === 'a' && $links && ($h = inhalte_link($k->getAttribute('href'))) !== '') $aus .= '<a href="' . inhalte_esc($h) . '"' . (preg_match('#^https?:#', $h) ? ' rel="noopener"' : '') . ">$i</a>";
    elseif (in_array($t, INHALTE_BLOCK, true)) $aus .= ($aus !== '' && !str_ends_with($aus, '<br>') ? '<br>' : '') . $i . '<br>'; // neue Zeile aus dem Browser
    else $aus .= $i;
  }
  return $aus;
}
function inhalte_listenpunkte(DOMNode $n): string {
  $aus = '';
  foreach ($n->childNodes as $k) {
    if ($k instanceof DOMElement && in_array(strtolower($k->tagName), ['ul', 'ol'], true)) { $aus .= inhalte_listenpunkte($k); continue; }
    if ($k instanceof DOMText) $i = htmlspecialchars($k->data, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    elseif ($k instanceof DOMElement) { $r = $k->ownerDocument->createElement('div'); foreach (iterator_to_array($k->childNodes) as $c) $r->appendChild($c->cloneNode(true)); $i = inhalte_inline($r, true); }
    else continue;
    $i = preg_replace('#(?:\s*<br>\s*)+$#', '', trim($i));
    if (inhalte_klartext($i) !== '') $aus .= "<li>$i</li>";
  }
  return $aus;
}
function inhalte_block(DOMNode $n): string {
  $aus = ''; $lauf = $n->ownerDocument->createElement('div');
  $fertig = function () use (&$aus, &$lauf) {
    $i = preg_replace('#^(?:\s*<br>)+|(?:<br>\s*)+$#', '', trim(inhalte_inline($lauf, true)));
    if (inhalte_klartext($i) !== '') $aus .= "<p>$i</p>";
    $lauf = $lauf->ownerDocument->createElement('div');
  };
  foreach (iterator_to_array($n->childNodes) as $k) {
    $t = $k instanceof DOMElement ? strtolower($k->tagName) : '';
    if (!in_array($t, INHALTE_BLOCK, true)) { $lauf->appendChild($k->cloneNode(true)); continue; }
    $fertig();
    if ($t === 'ul' || $t === 'ol') { if (($l = inhalte_listenpunkte($k)) !== '') $aus .= "<$t>$l</$t>"; continue; }
    if (preg_match('/^h[1-6]$/', $t)) { if (inhalte_klartext($i = trim(inhalte_inline($k, true))) !== '') $aus .= ($t === 'h1' || $t === 'h2') ? "<h2>$i</h2>" : "<h3>$i</h3>"; continue; }
    $mitBlock = false;
    foreach ($k->childNodes as $c) if ($c instanceof DOMElement && in_array(strtolower($c->tagName), INHALTE_BLOCK, true)) $mitBlock = true;
    if ($mitBlock) { $aus .= inhalte_block($k); continue; }
    $i = preg_replace('#(?:\s*<br>\s*)+$#', '', trim(inhalte_inline($k, true)));
    if (inhalte_klartext($i) !== '') $aus .= "<p>$i</p>";
  }
  $fertig();
  return $aus;
}
// Erlaubte Linkziele. Eigene Seiten werden wie in den Vorlagen gespeichert (termin.html), damit sie bei einem Umzug gültig bleiben.
function inhalte_link(string $h): string {
  $h = trim($h);
  $home = function_exists('home_url') ? untrailingslashit(home_url()) : '';
  if ($home !== '' && ($h === $home || str_starts_with($h, "$home/"))) $h = '/' . ltrim(substr($h, strlen($home)), '/');
  if (preg_match('#^/(?:([a-z-]+)/?)?((?:\?[^\#\s"<>]*)?(?:\#[\w-]*)?)$#', $h, $m)) {
    $s = ($m[1] ?? '') ?: 'index';
    return in_array($s, [...array_keys(INHALTE_SEITEN), 'kunde'], true) && $s !== 'aufbau' ? "$s.html{$m[2]}" : '';
  }
  if (preg_match('#^\#[\w-]+$#', $h) || preg_match('#^(index|biotensegrales-training|termin|impressum|datenschutz|kunde)\.html([?\#][^\s"<>]*)?$#', $h)) return $h;
  if (preg_match('#^tel:\+?[\d /().-]{4,}$#', $h)) return preg_replace('#[ /().-]#', '', $h);
  if (preg_match('#^mailto:([^?\s]+)#', $h, $m) && filter_var($m[1], FILTER_VALIDATE_EMAIL)) return "mailto:$m[1]";
  return preg_match('#^https?://#i', $h) && filter_var($h, FILTER_VALIDATE_URL) ? $h : '';
}
