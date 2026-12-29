<?php
// ============================================================
//  Formular-Baukasten: Vorlagen, aus denen Berichte entstehen
//
//  Eine Vorlage besteht aus Abschnitten mit Feldern ("aufbau"):
//    { abschnitte: [ { id, titel, hinweis, wer: 'team'|'kunde', intern: bool, felder: [ ... ] } ], fusszeile }
//  wer = 'team':  füllt Franziska oder Timo im Admin aus
//  wer = 'kunde': Nachfrage, die der Kunde im Kundenbereich beantwortet
//  intern = true: sieht nur das Team, kommt nie beim Kunden an (weder API noch PDF)
//
//  Ein Bericht speichert den Aufbau, mit dem er angelegt wurde. Änderungen an
//  der Vorlage gelten deshalb nur für neue Berichte.
// ============================================================

const FELD_ARTEN = ['text', 'langtext', 'auswahl', 'mehrfach', 'haken', 'zahl', 'datum', 'tabelle', 'aufgaben', 'zeichnung', 'foto', 'unterschrift', 'info'];
const SPALTEN_ARTEN = ['text', 'haken', 'zahl', 'datum'];
const ZEICHEN_GRUND = ['pferd-links', 'pferd-rechts', 'leer'];
const AUFGABE_STUFEN = ['gar nicht', 'etwas', 'gut', 'sehr gut'];
const MAX_ZEILEN = 60;

function formular_tabellen(PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS formulare (
    id VARCHAR(40) NOT NULL PRIMARY KEY,
    titel VARCHAR(120) NOT NULL,
    beschreibung VARCHAR(300) NULL,
    aufbau MEDIUMTEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1,
    erstellt VARCHAR(25) NOT NULL,
    geaendert VARCHAR(25) NULL
  )");
  $pdo->exec("CREATE TABLE IF NOT EXISTS berichte (
    id VARCHAR(40) NOT NULL PRIMARY KEY,
    kunde_id VARCHAR(40) NOT NULL,
    formular_id VARCHAR(40) NOT NULL,
    titel VARCHAR(120) NOT NULL,
    pferd VARCHAR(120) NULL,
    datum CHAR(10) NOT NULL,
    nummer INTEGER NOT NULL DEFAULT 1,
    aufbau MEDIUMTEXT NOT NULL,
    werte MEDIUMTEXT NOT NULL,
    antwort MEDIUMTEXT NULL,
    antwort_am VARCHAR(25) NULL,
    antwort_gelesen VARCHAR(25) NULL,
    erstellt VARCHAR(25) NOT NULL,
    geaendert VARCHAR(25) NULL,
    freigegeben VARCHAR(25) NULL,
    geoeffnet VARCHAR(25) NULL
  )");
  $pdo->exec("CREATE TABLE IF NOT EXISTS fotos (
    id VARCHAR(40) NOT NULL PRIMARY KEY,
    kunde_id VARCHAR(40) NOT NULL,
    von VARCHAR(6) NOT NULL DEFAULT 'team',
    titel VARCHAR(150) NULL,
    ablage VARCHAR(60) NOT NULL,
    breite INTEGER NOT NULL,
    hoehe INTEGER NOT NULL,
    groesse INTEGER NOT NULL,
    erstellt VARCHAR(25) NOT NULL,
    freigegeben VARCHAR(25) NULL,
    geoeffnet VARCHAR(25) NULL
  )");
  $pdo->exec("CREATE TABLE IF NOT EXISTS push_abos (
    id CHAR(64) NOT NULL PRIMARY KEY,
    empfaenger VARCHAR(40) NOT NULL,
    endpunkt TEXT NOT NULL,
    p256dh VARCHAR(120) NOT NULL,
    auth VARCHAR(40) NOT NULL,
    erstellt VARCHAR(25) NOT NULL
  )");
  foreach (['idx_berichte_kunde ON berichte (kunde_id)', 'idx_fotos_kunde ON fotos (kunde_id)', 'idx_push_empfaenger ON push_abos (empfaenger)'] as $i) {
    try { $pdo->exec("CREATE INDEX $i"); } catch (Throwable $e) {}
  }
  // Beim ersten Aufruf die zwei Startvorlagen anlegen. Wer sie später löscht, bekommt sie nicht wieder.
  $merker = (defined('ANIMAEQUI_DATEN') ? ANIMAEQUI_DATEN : __DIR__ . '/../data') . '/vorlagen-angelegt.txt';
  if (!is_file($merker)) {
    foreach (standard_vorlagen() as $v) {
      try {
        $pdo->prepare('INSERT INTO formulare (id, titel, beschreibung, aufbau, version, erstellt) VALUES (?, ?, ?, ?, 1, ?)')
          ->execute([$v['id'], $v['titel'], $v['beschreibung'], json_encode($v['aufbau'], JSON_UNESCAPED_UNICODE), gmdate('c')]);
      } catch (Throwable $e) {} // gibt es schon
    }
    @file_put_contents($merker, gmdate('c'));
  }
}

function berichte_db(): PDO {
  static $fertig = false;
  $pdo = kunden_db();
  if (!$fertig) { formular_tabellen($pdo); $fertig = true; }
  return $pdo;
}

function standard_vorlagen(): array {
  $spalte = fn($id, $label, $typ = 'text') => ['id' => $id, 'label' => $label, 'typ' => $typ];
  $hinweis = 'Ergänzt die tierärztliche Versorgung, ersetzt sie nicht.';
  return [
    ['id' => 'v-akupressur', 'titel' => 'Akupressur & Gittertape', 'beschreibung' => 'Verlaufsprotokoll, ein Eintrag pro Einheit',
      'aufbau' => ['fusszeile' => $hinweis, 'abschnitte' => [
        ['id' => 'punkte', 'titel' => 'Dokumentation der Punkte', 'hinweis' => 'L = links · R = rechts', 'wer' => 'team', 'intern' => false, 'felder' => [
          ['id' => 'tabelle', 'typ' => 'tabelle', 'label' => '', 'zeilenname' => 'Punkt', 'zeilen' => 1, 'spalten' => [
            $spalte('punkt', 'Punkt / Kürzel'), $spalte('al', 'Akupressur L', 'haken'), $spalte('ar', 'Akupressur R', 'haken'), $spalte('gl', 'Gittertape L', 'haken'), $spalte('gr', 'Gittertape R', 'haken'),
            $spalte('ziel', 'Ziel / Funktion der Anwendung'), $spalte('rl', 'Reaktion links'), $spalte('rr', 'Reaktion rechts')]]]],
        ['id' => 'tape', 'titel' => 'Gittertape-Platzierung', 'hinweis' => 'Die Nummern zeigen, an welchem Punkt das Tape klebt.', 'wer' => 'team', 'intern' => false, 'felder' => [
          ['id' => 'links', 'typ' => 'zeichnung', 'label' => 'Linke Körperseite', 'grund' => 'pferd-links'],
          ['id' => 'rechts', 'typ' => 'zeichnung', 'label' => 'Rechte Körperseite', 'grund' => 'pferd-rechts']]],
        ['id' => 'fotos', 'titel' => 'Fotos', 'hinweis' => '', 'wer' => 'team', 'intern' => false, 'felder' => [['id' => 'fotos', 'typ' => 'foto', 'label' => 'Fotos der Einheit']]],
        ['id' => 'rueck', 'titel' => 'Deine Rückmeldung', 'hinweis' => 'Wie hat sich dein Pferd in den Tagen danach verhalten?', 'wer' => 'kunde', 'intern' => false, 'felder' => [
          ['id' => 'tage', 'typ' => 'tabelle', 'label' => '', 'zeilenname' => 'Tag', 'zeilen' => 1, 'spalten' => [
            $spalte('datum', 'Datum', 'datum'), $spalte('text', 'Beobachtungen (Verhalten, Bewegung, Wohlbefinden, Haut am Tape)')]]]],
      ]]],
    ['id' => 'v-todo', 'titel' => 'To-do-Liste nach der Trainingseinheit', 'beschreibung' => 'Aufgaben für zu Hause mit Rückmeldung des Kunden',
      'aufbau' => ['fusszeile' => 'Bei Schmerzen oder Lahmheit bitte nicht üben und tierärztlichen Rat holen.', 'abschnitte' => [
        ['id' => 'todo', 'titel' => 'Deine Aufgaben bis zum nächsten Termin', 'hinweis' => 'Hak ab, was du gemacht hast, und wähle, wie gut es geklappt hat.', 'wer' => 'team', 'intern' => false, 'felder' => [
          ['id' => 'aufgaben', 'typ' => 'aufgaben', 'label' => 'Aufgaben'],
          ['id' => 'tipps', 'typ' => 'langtext', 'label' => 'Darauf kommt es an']]],
        ['id' => 'rueck', 'titel' => 'Deine Rückmeldung', 'hinweis' => '', 'wer' => 'kunde', 'intern' => false, 'felder' => [
          ['id' => 'gesamt', 'typ' => 'langtext', 'label' => 'Wie lief es insgesamt? Hast du Fragen?']]],
      ]]],
  ];
}

// ---------- Aufbau prüfen ----------
function kennung(mixed $v): string {
  $s = is_string($v) ? $v : '';
  return preg_match('/^[a-z][a-z0-9_-]{0,23}$/i', $s) ? $s : 'f' . bin2hex(random_bytes(5));
}
// Eindeutige Kennung innerhalb einer Liste
function kennung_neu(mixed $v, array &$belegt): string {
  $k = kennung($v);
  if (isset($belegt[$k])) $k = 'f' . bin2hex(random_bytes(5));
  $belegt[$k] = true;
  return $k;
}

function aufbau_pruefen(mixed $a): array {
  $a = is_array($a) ? $a : [];
  $abschnitte = []; $ids = []; $feldIds = [];
  foreach (array_slice(array_filter((array)($a['abschnitte'] ?? []), 'is_array'), 0, 40) as $s) {
    $felder = [];
    $wer = ($s['wer'] ?? '') === 'kunde' ? 'kunde' : 'team';
    foreach (array_slice(array_filter((array)($s['felder'] ?? []), 'is_array'), 0, 60) as $f) {
      $typ = in_array($f['typ'] ?? '', FELD_ARTEN, true) ? $f['typ'] : 'text';
      $neu = ['id' => kennung_neu($f['id'] ?? '', $feldIds), 'typ' => $typ, 'label' => text(skalar($f['label'] ?? ''), $typ === 'info' ? 2000 : 200)];
      if (in_array($typ, ['auswahl', 'mehrfach'], true)) {
        $neu['optionen'] = array_values(array_unique(array_filter(array_map(fn($o) => text(skalar($o), 120), array_slice((array)($f['optionen'] ?? []), 0, 60)), fn($o) => $o !== '')));
      }
      if ($typ === 'tabelle') {
        $spalten = []; $spIds = [];
        foreach (array_slice(array_filter((array)($f['spalten'] ?? []), 'is_array'), 0, 10) as $c) {
          $spalten[] = ['id' => kennung_neu($c['id'] ?? '', $spIds), 'label' => text(skalar($c['label'] ?? ''), 100), 'typ' => in_array($c['typ'] ?? '', SPALTEN_ARTEN, true) ? $c['typ'] : 'text'];
        }
        $neu['spalten'] = $spalten ?: [['id' => 'text', 'label' => 'Eintrag', 'typ' => 'text']];
        $neu['zeilenname'] = text(skalar($f['zeilenname'] ?? ''), 30) ?: 'Zeile';
        $neu['zeilen'] = max(1, min(20, (int)skalar($f['zeilen'] ?? 1)));
      }
      if ($typ === 'zeichnung') $neu['grund'] = in_array($f['grund'] ?? '', ZEICHEN_GRUND, true) ? $f['grund'] : 'leer';
      $felder[] = $neu;
    }
    $abschnitte[] = ['id' => kennung_neu($s['id'] ?? '', $ids), 'titel' => text(skalar($s['titel'] ?? ''), 120), 'hinweis' => text(skalar($s['hinweis'] ?? ''), 500),
      'wer' => $wer, 'intern' => $wer === 'team' && !empty($s['intern']), 'felder' => $felder];
  }
  return ['abschnitte' => $abschnitte, 'fusszeile' => text(skalar($a['fusszeile'] ?? ''), 300)];
}
// Nur einfache Werte weiterreichen (keine Listen, wo Text erwartet wird)
function skalar(mixed $v): string { return is_scalar($v) ? (string)$v : ''; }

function formular_ausgabe(array $f): array {
  return ['id' => $f['id'], 'titel' => $f['titel'], 'beschreibung' => $f['beschreibung'] ?? '', 'version' => (int)$f['version'],
    'aufbau' => json_decode($f['aufbau'], true), 'geaendert' => $f['geaendert'] ?? $f['erstellt']];
}
function formular_laden(string $id): ?array {
  $st = berichte_db()->prepare('SELECT * FROM formulare WHERE id = ?');
  $st->execute([$id]);
  return $st->fetch() ?: null;
}
function formulare_liste(): array {
  return array_map('formular_ausgabe', berichte_db()->query('SELECT * FROM formulare ORDER BY titel')->fetchAll());
}
function formular_speichern(?string $id, array $d): array {
  $titel = text(skalar($d['titel'] ?? ''), 120);
  $aufbau = aufbau_pruefen($d['aufbau'] ?? null);
  if ($titel === '' || !array_filter($aufbau['abschnitte'], fn($s) => (bool)$s['felder'])) return ['fehler' => 'eingabe'];
  $json = json_encode($aufbau, JSON_UNESCAPED_UNICODE); $besch = text(skalar($d['beschreibung'] ?? ''), 300);
  if ($id === null) {
    $id = 'v' . bin2hex(random_bytes(8));
    berichte_db()->prepare('INSERT INTO formulare (id, titel, beschreibung, aufbau, version, erstellt) VALUES (?, ?, ?, ?, 1, ?)')->execute([$id, $titel, $besch, $json, jetzt_iso()]);
  } else {
    berichte_db()->prepare('UPDATE formulare SET titel = ?, beschreibung = ?, aufbau = ?, version = version + 1, geaendert = ? WHERE id = ?')->execute([$titel, $besch, $json, jetzt_iso(), $id]);
  }
  return formular_laden($id);
}

// ---------- Eingetragene Werte prüfen ----------
// Nimmt nur Werte für Felder an, die es im Aufbau gibt, und bringt sie in eine feste Form.
// $fotoErlaubt entscheidet, welche Foto-Kennungen eingetragen werden dürfen.
function werte_pruefen(array $aufbau, string $wer, mixed $roh, callable $fotoErlaubt): array {
  $roh = is_array($roh) ? $roh : []; $aus = [];
  foreach ($aufbau['abschnitte'] as $s) {
    foreach ($s['felder'] as $f) {
      if ($s['wer'] !== $wer) {
        // Rückmeldung zu den Aufgaben: steht im Team-Abschnitt, kommt aber vom Kunden
        if ($wer === 'kunde' && !$s['intern'] && $f['typ'] === 'aufgaben') {
          $r = [];
          foreach (array_slice((array)($roh[$f['id']] ?? []), 0, MAX_ZEILEN, true) as $aid => $z) {
            if (!is_array($z) || !preg_match('/^[a-z][a-z0-9_-]{0,23}$/i', (string)$aid)) continue;
            $z = ['erledigt' => !empty($z['erledigt']), 'stufe' => in_array($z['stufe'] ?? '', AUFGABE_STUFEN, true) ? $z['stufe'] : '', 'text' => text(skalar($z['text'] ?? ''), 1000)];
            if ($z['erledigt'] || $z['stufe'] !== '' || $z['text'] !== '') $r[(string)$aid] = $z;
          }
          if ($r) $aus[$f['id']] = $r;
        }
        continue;
      }
      if (!array_key_exists($f['id'], $roh)) continue;
      $w = feld_pruefen($f, $roh[$f['id']], $fotoErlaubt);
      if (!ist_leer($w)) $aus[$f['id']] = $w;
    }
  }
  return $aus;
}

function feld_pruefen(array $f, mixed $v, callable $fotoErlaubt): mixed {
  switch ($f['typ']) {
    case 'text': return text(skalar($v), 300);
    case 'langtext': return text(skalar($v), 8000);
    case 'zahl': $z = str_replace(',', '.', trim(skalar($v))); return is_numeric($z) ? str_replace('.', ',', mb_substr($z, 0, 20)) : '';
    case 'datum': return ist_datum(skalar($v)) ? skalar($v) : '';
    case 'haken': return !empty($v);
    case 'auswahl': return in_array($v, $f['optionen'], true) ? $v : '';
    case 'mehrfach': return array_values(array_intersect($f['optionen'], array_filter((array)$v, 'is_string')));
    case 'tabelle':
      $zeilen = [];
      foreach (array_slice(array_values((array)$v), 0, MAX_ZEILEN) as $z) {
        $neu = [];
        foreach ($f['spalten'] as $c) {
          $w = feld_pruefen(['typ' => $c['typ'] === 'text' ? 'langtext' : $c['typ']], is_array($z) ? ($z[$c['id']] ?? '') : '', $fotoErlaubt);
          if (!ist_leer($w)) $neu[$c['id']] = $c['typ'] === 'text' ? mb_substr($w, 0, 2000) : $w;
        }
        $zeilen[] = $neu;
      }
      while ($zeilen && !end($zeilen)) array_pop($zeilen); // leere Zeilen am Ende weg, dazwischen bleiben (Nummern!)
      return array_map(fn($z) => (object)$z, $zeilen);
    case 'aufgaben':
      $liste = []; $belegt = [];
      foreach (array_slice(array_values((array)$v), 0, MAX_ZEILEN) as $z) {
        if (!is_array($z)) continue;
        $t = text(skalar($z['text'] ?? ''), 300);
        if ($t === '') continue;
        $liste[] = ['id' => kennung_neu($z['id'] ?? '', $belegt), 'text' => $t, 'info' => text(skalar($z['info'] ?? ''), 1000)];
      }
      return $liste;
    case 'zeichnung': case 'unterschrift':
      $v = is_array($v) ? $v : []; $aus = ['striche' => []];
      $p = fn($x) => round(max(0, min(1, is_numeric($x) ? (float)$x : 0)), 4);
      foreach (array_slice((array)($v['striche'] ?? []), 0, 300) as $s) {
        if (!is_array($s) || !is_array($s['punkte'] ?? null)) continue;
        $pk = [];
        foreach (array_slice($s['punkte'], 0, 800) as $q) if (is_array($q) && isset($q[0], $q[1])) $pk[] = [$p($q[0]), $p($q[1])];
        if ($pk) $aus['striche'][] = ['farbe' => in_array($s['farbe'] ?? '', ['rot', 'blau', 'dunkel'], true) ? $s['farbe'] : 'dunkel', 'punkte' => $pk];
      }
      if ($f['typ'] === 'zeichnung') {
        $aus['marken'] = [];
        foreach (array_slice((array)($v['marken'] ?? []), 0, 100) as $m) {
          if (is_array($m) && isset($m['x'], $m['y'])) $aus['marken'][] = ['x' => $p($m['x']), 'y' => $p($m['y']), 'text' => text(skalar($m['text'] ?? ''), 3)];
        }
        if (!$aus['marken'] && !$aus['striche']) return [];
      } elseif (!$aus['striche']) return [];
      return $aus;
    case 'foto': return array_values(array_unique(array_filter(array_slice((array)$v, 0, 40), fn($x) => is_string($x) && $fotoErlaubt($x))));
  }
  return '';
}

function ist_leer(mixed $w): bool { return $w === '' || $w === null || $w === false || $w === []; }
