<?php
// ============================================================
//  Kleiner PDF-Erzeuger ohne fremde Bibliothek
//  Maße in Punkt (1 mm = 2,8346 pt), Nullpunkt oben links.
//  Schriften liegen in api/schrift/ (gleiche Schriften wie auf der Website).
// ============================================================

const PDF_BREITE = 595.28;
const PDF_HOEHE = 841.89;

class Pdf {
  public int $seite = -1;
  private array $seiten = [];
  private array $bilder = []; // Pfad => [Nr, Breite, Höhe]
  private array $masse;

  function __construct(private string $titel) { $this->masse = require __DIR__ . '/../schrift/masse.php'; }

  function neue_seite(): void { $this->seiten[] = ''; $this->seite = count($this->seiten) - 1; }
  function anzahl(): int { return count($this->seiten); }

  // UTF-8 in den Zeichensatz der Schriften. Buchstaben, die es dort nicht gibt, werden vereinfacht.
  static function kodieren(string $s): string {
    static $ersatz = null;
    $ersatz ??= ['Š' => 'S', 'š' => 's', 'Ž' => 'Z', 'ž' => 'z', 'Ÿ' => 'Y', 'Č' => 'C', 'č' => 'c', 'Ć' => 'C', 'ć' => 'c', 'Ł' => 'L', 'ł' => 'l',
      'ą' => 'a', 'ę' => 'e', 'ń' => 'n', 'ś' => 's', 'Ś' => 'S', 'ź' => 'z', 'ż' => 'z', 'Ż' => 'Z', 'ő' => 'ö', 'ű' => 'ü', 'ğ' => 'g', 'ş' => 's', 'Ş' => 'S', 'ı' => 'i', 'İ' => 'I',
      'ě' => 'e', 'ř' => 'r', 'Ř' => 'R', 'ů' => 'u', 'ť' => 't', 'ď' => 'd', 'ň' => 'n', 'ă' => 'a', 'ț' => 't', 'ș' => 's', 'đ' => 'd', 'Đ' => 'D',
      '→' => '->', '←' => '<-', '≥' => '>=', '≤' => '<=', '‑' => '-', '−' => '-', '†' => '+', '‰' => ' Promille', "\u{202F}" => ' ', "\u{00A0}" => ' ', "\u{00AD}" => '', "\t" => '  '];
    $alt = mb_substitute_character();
    mb_substitute_character('none');
    $r = mb_convert_encoding(strtr($s, $ersatz), 'Windows-1252', 'UTF-8');
    mb_substitute_character($alt);
    return preg_replace('/[\x00-\x09\x0b-\x1f\x7f]/', '', (string)$r);
  }

  function breite(string $s, string $schrift, float $gr): float { return $this->breite_roh(self::kodieren($s), $schrift, $gr); }
  private function breite_roh(string $r, string $schrift, float $gr): float {
    $b = $this->masse[$schrift]['breiten']; $w = 0;
    for ($i = 0, $n = strlen($r); $i < $n; $i++) $w += $b[ord($r[$i]) - 32] ?? 0;
    return $w * $gr / 1000;
  }

  // Text auf eine Breite umbrechen. Gibt bereits kodierte Zeilen zurück.
  function umbruch(string $s, string $schrift, float $gr, float $max): array {
    $zeilen = [];
    foreach (explode("\n", self::kodieren(str_replace(["\r\n", "\r"], "\n", $s))) as $absatz) {
      $zeile = '';
      foreach (explode(' ', $absatz) as $wort) {
        // Zu lange Wörter hart teilen (aber mindestens ein Zeichen pro Zeile)
        while (strlen($wort) > 1 && $this->breite_roh($wort, $schrift, $gr) > $max) {
          if ($zeile !== '') { $zeilen[] = $zeile; $zeile = ''; }
          $n = strlen($wort) - 1;
          while ($n > 1 && $this->breite_roh(substr($wort, 0, $n), $schrift, $gr) > $max) $n--;
          $zeilen[] = substr($wort, 0, $n); $wort = substr($wort, $n);
        }
        $neu = $zeile === '' ? $wort : $zeile . ' ' . $wort;
        if ($zeile !== '' && $this->breite_roh($neu, $schrift, $gr) > $max) { $zeilen[] = $zeile; $zeile = $wort; }
        else $zeile = $neu;
      }
      $zeilen[] = $zeile;
    }
    return $zeilen;
  }

  private function dazu(string $s): void { $this->seiten[$this->seite] .= $s . "\n"; }
  private static function z(float $v): string { return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0'; }
  private static function y(float $y): string { return self::z(PDF_HOEHE - $y); }
  private static function farbe(string $hex): string {
    [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
    return self::z($r / 255) . ' ' . self::z($g / 255) . ' ' . self::z($b / 255);
  }

  // $y ist die Grundlinie. $kodiert = true, wenn der Text aus umbruch() kommt.
  function text(float $x, float $y, string $s, string $schrift, float $gr, string $farbe, bool $kodiert = false): void {
    $r = $kodiert ? $s : self::kodieren($s);
    if ($r === '') return;
    $this->dazu('BT /' . $schrift . ' ' . self::z($gr) . ' Tf ' . self::farbe($farbe) . ' rg ' . self::z($x) . ' ' . self::y($y) . ' Td ('
      . strtr($r, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ') Tj ET');
  }
  function rechteck(float $x, float $y, float $b, float $h, ?string $fuell, ?string $rand = null, float $dicke = .6): void {
    $s = 'q ' . self::z($dicke) . ' w ';
    if ($fuell) $s .= self::farbe($fuell) . ' rg ';
    if ($rand) $s .= self::farbe($rand) . ' RG ';
    $this->dazu($s . self::z($x) . ' ' . self::y($y + $h) . ' ' . self::z($b) . ' ' . self::z($h) . ' re ' . ($fuell && $rand ? 'B' : ($fuell ? 'f' : 'S')) . ' Q');
  }
  // Linienzug: $p = [[x, y], ...]
  function linienzug(array $p, string $farbe, float $dicke): void {
    if (!$p) return;
    if (count($p) === 1) $p[] = [$p[0][0] + .1, $p[0][1]];
    $s = 'q 1 J 1 j ' . self::z($dicke) . ' w ' . self::farbe($farbe) . ' RG ';
    foreach ($p as $i => [$x, $y]) $s .= self::z($x) . ' ' . self::y($y) . ($i ? ' l ' : ' m ');
    $this->dazu($s . 'S Q');
  }
  function kreis(float $x, float $y, float $r, string $fuell): void {
    $k = $r * .5523; $p = fn($a, $b) => self::z($a) . ' ' . self::y($b) . ' ';
    $this->dazu('q ' . self::farbe($fuell) . ' rg ' . $p($x + $r, $y) . 'm '
      . $p($x + $r, $y - $k) . $p($x + $k, $y - $r) . $p($x, $y - $r) . 'c '
      . $p($x - $k, $y - $r) . $p($x - $r, $y - $k) . $p($x - $r, $y) . 'c '
      . $p($x - $r, $y + $k) . $p($x - $k, $y + $r) . $p($x, $y + $r) . 'c '
      . $p($x + $k, $y + $r) . $p($x + $r, $y + $k) . $p($x + $r, $y) . 'c f Q');
  }
  // JPEG (RGB oder Graustufen) einsetzen. $laden liefert den Inhalt, wenn $pfad keine lesbare Datei ist (Kundenfotos)
  function bild(string $pfad, float $x, float $y, float $b, float $h, ?callable $laden = null): void {
    if (!isset($this->bilder[$pfad])) {
      $inhalt = (string)($laden ? $laden() : @file_get_contents($pfad));
      $i = $inhalt === '' ? false : @getimagesizefromstring($inhalt);
      if (!$i || $i[2] !== IMAGETYPE_JPEG) return;
      $this->bilder[$pfad] = [count($this->bilder) + 1, $i[0], $i[1], ($i['channels'] ?? 3) === 1 ? '/DeviceGray' : '/DeviceRGB', $inhalt];
    }
    $this->dazu('q ' . self::z($b) . ' 0 0 ' . self::z($h) . ' ' . self::z($x) . ' ' . self::y($y + $h) . ' cm /B' . $this->bilder[$pfad][0] . ' Do Q');
  }

  // Auf jede fertige Seite etwas zeichnen (Fußzeile mit Seitenzahl)
  function je_seite(callable $f): void { for ($i = 0; $i < count($this->seiten); $i++) { $this->seite = $i; $f($i + 1, count($this->seiten)); } }

  function ausgabe(): string {
    $obj = [1 => '<< /Type /Catalog /Pages 2 0 R /Lang (de-DE) /ViewerPreferences << /DisplayDocTitle true >> >>', 2 => ''];
    $neu = function (string $o) use (&$obj): int { $obj[] = $o; return array_key_last($obj); };
    $strom = fn(string $daten, string $kopf = '') => '<< ' . $kopf . ' /Length ' . strlen($daten) . " >>\nstream\n" . $daten . "\nendstream";
    $gepackt = function (string $daten, string $kopf = '') use ($strom): string { return $strom((string)gzcompress($daten, 6), $kopf . ' /Filter /FlateDecode'); };

    $fonts = '';
    foreach ($this->masse as $name => $m) {
      $ttf = (string)file_get_contents(__DIR__ . '/../schrift/' . $name . '.ttf');
      $datei = $neu($gepackt($ttf, '/Length1 ' . strlen($ttf)));
      $besch = $neu('<< /Type /FontDescriptor /FontName /' . $m['ps'] . ' /Flags 32 /FontBBox [' . implode(' ', $m['kasten']) . '] /ItalicAngle 0 /Ascent ' . $m['auf']
        . ' /Descent ' . $m['ab'] . ' /CapHeight ' . $m['versal'] . ' /StemV 80 /FontFile2 ' . $datei . ' 0 R >>');
      $f = $neu('<< /Type /Font /Subtype /TrueType /BaseFont /' . $m['ps'] . ' /Encoding /WinAnsiEncoding /FirstChar 32 /LastChar 255 /Widths ['
        . implode(' ', $m['breiten']) . '] /FontDescriptor ' . $besch . ' 0 R >>');
      $fonts .= "/$name $f 0 R ";
    }
    $xobj = '';
    foreach ($this->bilder as [$nr, $b, $h, $raum, $inhalt]) {
      $o = $neu($strom($inhalt, "/Type /XObject /Subtype /Image /Width $b /Height $h /ColorSpace $raum /BitsPerComponent 8 /Filter /DCTDecode"));
      $xobj .= "/B$nr $o 0 R ";
    }
    $kinder = [];
    foreach ($this->seiten as $inhalt) {
      $c = $neu($gepackt($inhalt));
      $kinder[] = $neu('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . PDF_BREITE . ' ' . PDF_HOEHE . '] /Contents ' . $c . ' 0 R /Resources << /Font << ' . $fonts . '>> /XObject << ' . $xobj . '>> >> >>') . ' 0 R';
    }
    $obj[2] = '<< /Type /Pages /Count ' . count($kinder) . ' /Kids [' . implode(' ', $kinder) . '] >>';
    $info = $neu('<< /Title <FEFF' . bin2hex(mb_convert_encoding($this->titel, 'UTF-16BE', 'UTF-8')) . '> /Author (AnimaEqui) /Producer (AnimaEqui) /CreationDate (D:' . date('YmdHis') . ') >>');

    $aus = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n"; $pos = [];
    foreach ($obj as $n => $o) { $pos[$n] = strlen($aus); $aus .= "$n 0 obj\n$o\nendobj\n"; }
    $xref = strlen($aus);
    $aus .= "xref\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
    foreach ($pos as $p) $aus .= sprintf("%010d 00000 n \n", $p);
    return $aus . 'trailer << /Size ' . (count($obj) + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF\n";
  }
}
