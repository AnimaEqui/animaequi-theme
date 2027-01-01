<?php
// ============================================================
//  Bericht als PDF im AnimaEqui-Design
//  Zeigt genau das, was auch der Kunde sieht (bericht_fuer_kunde), dazu seine Antwort.
//  $intern = true (nur Admin) nimmt interne Abschnitte und leere Felder mit auf.
// ============================================================

function bericht_dateiname(array $b): string {
  $s = $b['titel'] . ($b['pferd'] ? ' ' . $b['pferd'] : '') . ' ' . $b['datum'];
  return trim(preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N} _-]/u', ' ', $s))) . '.pdf';
}
function datum_kurz(string $iso): string { return ist_datum($iso) ? (new DateTimeImmutable($iso))->format('d.m.Y') : $iso; }

function bericht_pdf(array $b, array $k, bool $intern = false): string {
  $sicht = $intern ? bericht_admin($b) : bericht_fuer_kunde($b);
  $p = new BerichtPdf($b['titel'] . ($b['pferd'] ? ' ' . $b['pferd'] : ''), $b['kunde_id']);
  $p->kopf($b, $k);
  $werte = (array)$sicht['werte']; $antwort = (array)$sicht['antwort'];
  foreach ($sicht['aufbau']['abschnitte'] as $s) $p->abschnitt($s, $s['wer'] === 'kunde' ? $antwort : $werte, $antwort, $s['wer'] === 'kunde' && $b['antwort_am'] ? $b['antwort_am'] : null);
  return $p->fertig($sicht['aufbau']['fusszeile'] ?? '');
}

class BerichtPdf {
  const RAND = 48; const UNTEN = 775;
  const DUNKEL = '#2a2119'; const BRAUN = '#6b4e35'; const BRONZE = '#a07a5c'; const SAND = '#f3ebdf'; const CREME = '#fbf7f0'; const LINIE = '#ddceb8';
  private Pdf $p; private float $y = 0; private float $b;

  function __construct(string $titel, private string $kundeId) { $this->p = new Pdf($titel); $this->b = PDF_BREITE - 2 * self::RAND; $this->seite(); }

  private function seite(): void { $this->p->neue_seite(); $this->y = 52; }
  private function platz(float $h): void { if ($this->y + $h > self::UNTEN) $this->seite(); }

  // Fließtext mit Seitenumbruch
  private function absatz(string $t, string $schrift = 'sans', float $gr = 10, string $farbe = self::DUNKEL, float $x = 0, ?float $b = null): void {
    foreach ($this->p->umbruch($t, $schrift, $gr, $b ?? $this->b - $x) as $z) {
      $this->platz($gr * 1.4);
      $this->p->text(self::RAND + $x, $this->y + $gr, $z, $schrift, $gr, $farbe, true);
      $this->y += $gr * 1.4;
    }
  }

  function kopf(array $b, array $k): void {
    $p = $this->p;
    $p->rechteck(0, 0, PDF_BREITE, 118, self::CREME);
    $p->bild(__DIR__ . '/../schrift/logo.jpg', self::RAND, 12, 91, 94);
    $x = self::RAND + 112; $zeilen = $p->umbruch($b['titel'], 'lora', 23, PDF_BREITE - self::RAND - $x);
    $gr = count($zeilen) > 1 ? 19 : 23; $zeilen = array_slice($p->umbruch($b['titel'], 'lora', $gr, PDF_BREITE - self::RAND - $x), 0, 2);
    $y = 58 - (count($zeilen) - 1) * $gr * .6;
    foreach ($zeilen as $z) { $p->text($x, $y, $z, 'lora', $gr, self::DUNKEL, true); $y += $gr * 1.25; }
    $p->text($x, $y - 2, sprintf('Einheit %02d', $b['nummer']), 'fett', 11, self::BRONZE);
    $p->rechteck(0, 118, PDF_BREITE, 1.5, self::BRONZE);
    $felder = [['Pferd', (string)$b['pferd']], ['Besitzer/in', $k['name']], ['Datum', datum_kurz($b['datum'])]];
    $w = $this->b / 3; $max = 0;
    foreach ($felder as $i => [$l, $v]) {
      if ($v === '') continue;
      $p->text(self::RAND + $i * $w, 143, $l, 'fett', 8.5, self::BRONZE);
      foreach (array_slice($p->umbruch($v, 'sans', 12, $w - 12), 0, 3) as $n => $z) { $p->text(self::RAND + $i * $w, 159 + $n * 15, $z, 'sans', 12, self::DUNKEL, true); $max = max($max, $n); }
    }
    $this->y = 180 + $max * 15;
  }

  function abschnitt(array $s, array $werte, array $antwort, ?string $antwortAm): void {
    $felder = array_values(array_filter($s['felder'], fn($f) => $f['typ'] === 'info' ? $s['wer'] === 'team' : !ist_leer($werte[$f['id']] ?? null)));
    if (!array_filter($felder, fn($f) => $f['typ'] !== 'info')) return;
    $this->platz(90);
    $p = $this->p; $this->y += 6;
    $p->text(self::RAND, $this->y + 16, $s['titel'] . (!empty($s['intern']) ? ' (nur intern)' : ''), 'lora', 16, self::DUNKEL);
    $this->y += 24;
    $p->rechteck(self::RAND, $this->y, 36, 1.2, self::BRONZE); $this->y += 6;
    $hinweis = $s['hinweis'];
    if ($s['wer'] === 'kunde' && $antwortAm) $hinweis = trim($hinweis . "\nBeantwortet am " . datum_kurz(substr($antwortAm, 0, 10)));
    if ($hinweis !== '') { $this->absatz($hinweis, 'sans', 9.5, self::BRAUN); }
    $this->y += 6;
    for ($i = 0; $i < count($felder); $i++) {
      $f = $felder[$i];
      // Zwei Zeichnungen hintereinander nebeneinander setzen
      if ($f['typ'] === 'zeichnung' && ($felder[$i + 1]['typ'] ?? '') === 'zeichnung') {
        $b = ($this->b - 16) / 2; $h = max($this->bildhoehe($f, $b), $this->bildhoehe($felder[$i + 1], $b)); $this->platz($h + 24);
        $this->zeichnung($f, $werte[$f['id']], self::RAND, $b); $i++;
        $this->zeichnung($felder[$i], $werte[$felder[$i]['id']], self::RAND + $b + 16, $b);
        $this->y += $h + 26; continue;
      }
      $this->feld($f, $werte[$f['id']] ?? null, $antwort[$f['id']] ?? []);
    }
    $this->y += 6;
  }

  private function feld(array $f, mixed $w, mixed $rueck): void {
    $p = $this->p;
    if ($f['typ'] === 'info') { $this->absatz($f['label'], 'sans', 10, self::BRAUN); $this->y += 8; return; }
    if ($f['typ'] === 'zeichnung') { $h = $this->bildhoehe($f, $this->b * .7); $this->platz($h + 24); $this->zeichnung($f, $w, self::RAND, $this->b * .7); $this->y += $h + 26; return; }
    if ($f['typ'] === 'haken') { $this->platz(18); $this->haekchen(self::RAND, $this->y + 1, true); $this->absatz($f['label'], 'sans', 10.5, self::DUNKEL, 18); $this->y += 6; return; }
    if ($f['label'] !== '') { $this->platz(34); $this->absatz($f['label'], 'fett', 9.5, self::BRONZE); $this->y += 1; }
    switch ($f['typ']) {
      case 'datum': $this->absatz(datum_kurz($w), 'sans', 11); break;
      case 'mehrfach': $this->absatz(implode(', ', $w), 'sans', 11); break;
      case 'tabelle': $this->tabelle($f, $w); break;
      case 'aufgaben': $this->aufgaben($w, (array)$rueck); break;
      case 'foto': $this->fotos($w); break;
      case 'unterschrift':
        $this->platz(80); $b = 220; $h = 73;
        $this->striche($w['striche'], self::RAND, $this->y, $b, $h, 1.3);
        $this->y += $h; $p->rechteck(self::RAND, $this->y, $b, .7, self::BRAUN); $this->y += 4; break;
      default: $this->absatz((string)$w, 'sans', 11);
    }
    $this->y += 8;
  }

  private function haekchen(float $x, float $y, bool $an): void {
    $this->p->rechteck($x, $y, 10, 10, '#ffffff', self::BRAUN, .8);
    if ($an) $this->p->linienzug([[$x + 2.2, $y + 5.2], [$x + 4.3, $y + 7.6], [$x + 8, $y + 2.4]], self::DUNKEL, 1.5);
  }

  // Tabelle: leere Zeilen und leere Spalten fallen weg, die Nummer der Zeile bleibt
  private function tabelle(array $f, array $zeilen): void {
    $p = $this->p;
    $spalten = array_values(array_filter($f['spalten'], fn($c) => array_filter($zeilen, fn($z) => !ist_leer($z[$c['id']] ?? null))));
    if (!$spalten) return;
    // Haken, Datum und Zahl bekommen feste Breite, mindestens so viel wie das längste Wort der Überschrift
    $wort = fn($c) => min(80, max(array_map(fn($w) => $p->breite($w, 'fett', 8.5), explode(' ', $c['label']))) + 9);
    $fest = array_map(fn($c) => $c['typ'] === 'text' ? 0 : max(['haken' => 26, 'datum' => 58, 'zahl' => 34][$c['typ']], $wort($c)), $spalten); $nr = 22;
    $rest = $this->b - $nr - array_sum($fest);
    $n = count(array_filter($spalten, fn($c) => $c['typ'] === 'text'));
    $b = array_map(fn($f) => $f ?: $rest / max(1, $n), $fest);
    $kopfz = []; foreach ($spalten as $i => $c) $kopfz[$i] = $p->umbruch($c['label'], 'fett', 8.5, $b[$i] - 8);
    $kh = max(array_map('count', $kopfz)) * 11 + 9;
    $kopf = function () use ($p, $kopfz, $b, $kh, $nr) {
      $p->rechteck(self::RAND, $this->y, $this->b, $kh, self::SAND);
      $x = self::RAND + $nr;
      foreach ($kopfz as $i => $zz) { foreach ($zz as $j => $z) $p->text($x + 4, $this->y + 13 + $j * 11, $z, 'fett', 8.5, self::BRAUN, true); $x += $b[$i]; }
      $this->y += $kh;
    };
    $this->platz($kh + 30); $kopf();
    foreach ($zeilen as $n => $z) {
      $z = (array)$z;
      if (!array_filter($z, fn($w) => !ist_leer($w))) continue;
      $inhalt = []; $max = 1;
      foreach ($spalten as $i => $c) {
        $w = $z[$c['id']] ?? '';
        $inhalt[$i] = $c['typ'] === 'haken' ? !empty($w) : $p->umbruch($c['typ'] === 'datum' ? datum_kurz((string)$w) : (string)$w, 'sans', 9.5, $b[$i] - 8);
        if (is_array($inhalt[$i])) $max = max($max, count($inhalt[$i]));
      }
      // Sehr lange Zeilen über mehrere Seiten verteilen
      for ($ab = 0; $ab < $max;) {
        if ($this->y + 24 > self::UNTEN || ($ab === 0 && $max <= 30 && $this->y + $max * 13 + 9 > self::UNTEN)) { $this->seite(); $kopf(); }
        $passt = max(1, min($max - $ab, (int)floor((self::UNTEN - $this->y - 9) / 13)));
        if ($ab === 0) $p->text(self::RAND + 5, $this->y + 14, (string)($n + 1), 'fett', 9.5, self::BRONZE);
        $x = self::RAND + $nr;
        foreach ($inhalt as $i => $w) {
          if (is_array($w)) foreach (array_slice($w, $ab, $passt) as $j => $t) $p->text($x + 4, $this->y + 14 + $j * 13, $t, 'sans', 9.5, self::DUNKEL, true);
          elseif ($ab === 0) $this->haekchen($x + 4, $this->y + 5, $w);
          $x += $b[$i];
        }
        $this->y += $passt * 13 + 9; $ab += $passt;
      }
      $p->rechteck(self::RAND, $this->y - .5, $this->b, .5, self::LINIE);
    }
  }

  private function aufgaben(array $liste, array $rueck): void {
    foreach ($liste as $a) {
      $r = $rueck[$a['id']] ?? [];
      $this->platz(34); $this->y += 3;
      $this->haekchen(self::RAND, $this->y + 2, !empty($r['erledigt']));
      $this->absatz($a['text'], 'fett', 11, self::DUNKEL, 18);
      if ($a['info'] !== '') $this->absatz($a['info'], 'sans', 10, self::DUNKEL, 18);
      $t = [];
      if (!empty($r['stufe'])) $t[] = 'Geklappt: ' . $r['stufe'];
      if (!empty($r['text'])) $t[] = $r['text'];
      if ($t) $this->absatz('Rückmeldung: ' . implode(' · ', $t), 'sans', 10, self::BRONZE, 18);
      $this->y += 5; $this->p->rechteck(self::RAND, $this->y, $this->b, .5, self::LINIE); $this->y += 3;
    }
  }

  private function fotos(array $ids): void {
    $spalten = count($ids) === 1 ? 1 : 2; $b = $spalten === 1 ? $this->b * .7 : ($this->b - 14) / 2; $maxH = $spalten === 1 ? 330 : 210;
    $fotos = array_values(array_filter(array_map(fn($id) => foto_von_kunde($id, $this->kundeId), $ids)));
    foreach (array_chunk($fotos, $spalten) as $reihe) {
      $h = 0; $masse = [];
      foreach ($reihe as $f) { $s = min($b / $f['breite'], $maxH / $f['hoehe']); $masse[] = [$f['breite'] * $s, $f['hoehe'] * $s]; $h = max($h, $f['hoehe'] * $s); }
      $text = (bool)array_filter($reihe, fn($f) => !empty($f['titel']));
      $this->platz($h + ($text ? 20 : 8));
      foreach ($reihe as $i => $f) {
        $x = self::RAND + $i * ($b + 14);
        $this->p->bild($f['ablage'], $x, $this->y, $masse[$i][0], $masse[$i][1], fn() => tresor_lesen($f['ablage']));
        if (!empty($f['titel'])) $this->p->text($x, $this->y + $h + 12, $this->p->umbruch($f['titel'], 'sans', 9, $b)[0], 'sans', 9, self::BRAUN, true);
      }
      $this->y += $h + ($text ? 20 : 10);
    }
  }

  private function grund(string $g): ?string { $f = __DIR__ . '/../../assets/img/formulare/' . $g . '.jpg'; return $g !== 'leer' && is_file($f) ? $f : null; }
  private function bildhoehe(array $f, float $b): float { return $b * ($f['grund'] === 'leer' ? 2 / 3 : 756 / 1047); }
  private function zeichnung(array $f, array $w, float $x, float $b): void {
    $p = $this->p; $h = $this->bildhoehe($f, $b); $y = $this->y + 14;
    $p->text($x, $this->y + 9, $f['label'], 'fett', 9.5, self::BRONZE);
    if ($g = $this->grund($f['grund'])) $p->bild($g, $x, $y, $b, $h); else $p->rechteck($x, $y, $b, $h, '#ffffff', self::LINIE);
    $this->striche($w['striche'] ?? [], $x, $y, $b, $h, 2);
    foreach ($w['marken'] ?? [] as $m) {
      $mx = $x + $m['x'] * $b; $my = $y + $m['y'] * $h; $r = 8;
      $p->kreis($mx, $my, $r + 1.2, '#ffffff'); $p->kreis($mx, $my, $r, '#8a2f14');
      $p->text($mx - $p->breite($m['text'], 'fett', 10) / 2, $my + 3.4, $m['text'], 'fett', 10, '#ffffff');
    }
  }
  private function striche(array $striche, float $x, float $y, float $b, float $h, float $dicke): void {
    foreach ($striche as $s) $this->p->linienzug(array_map(fn($q) => [$x + $q[0] * $b, $y + $q[1] * $h], $s['punkte']), ['rot' => '#b3261e', 'blau' => '#1f4e8c'][$s['farbe']] ?? self::DUNKEL, $dicke);
  }

  function fertig(string $fuss): string {
    $p = $this->p;
    $p->je_seite(function ($n, $von) use ($p, $fuss) {
      $p->rechteck(self::RAND, 790, $this->b, .6, self::LINIE);
      $y = 803;
      if ($fuss !== '') { $p->text(self::RAND, $y, $p->umbruch($fuss, 'sans', 8.5, $this->b)[0], 'sans', 8.5, self::BRAUN, true); $y += 11; }
      $p->text(self::RAND, $y, 'AnimaEqui · Franziska Koch · Kemnater Str. 61 · 89349 Burtenbach · Telefon 08285 9289083', 'sans', 8.5, self::BRAUN);
      $p->text(self::RAND, $y + 11, 'kontakt@animaequi.de · animaequi.de', 'sans', 8.5, self::BRAUN);
      $s = "Seite $n von $von"; $p->text(PDF_BREITE - self::RAND - $p->breite($s, 'sans', 8.5), $y + 11, $s, 'sans', 8.5, self::BRAUN);
    });
    return $p->ausgabe();
  }
}
