<?php
// ============================================================
//  AnimaEqui als WordPress-Theme
//  Liefert die fertigen HTML-Seiten aus und leitet /api/... an die
//  Termin-Schnittstelle weiter (dieselbe Schnittstelle nutzt später die App).
//
//  /                 Startseite (index.html)
//  /termin/          Terminbuchung
//  /admin/           Admin-Kalender
//  /impressum/, /datenschutz/
//  /api/<pfad>       Termin-API, z. B. /api/vorschlaege?plz=89343&leistung=training
//  /api/einrichten   Admin-Zugang einmalig anlegen
// ============================================================

if (!defined('ABSPATH')) exit;

// Termine und Admin-Zugang liegen außerhalb des Themes, damit Theme-Updates sie nicht löschen.
define('ANIMAEQUI_DATEN', WP_CONTENT_DIR . '/animaequi-daten');

function animaequi_datenordner(): void {
  $d = ANIMAEQUI_DATEN;
  if (!is_dir($d)) @mkdir($d, 0755, true);
  if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n");
  if (!is_file($d . '/index.php')) @file_put_contents($d . '/index.php', "<?php // leer\n");
  // Einmalig: Daten aus dem alten Ort im Theme übernehmen
  // (auch aus dem ersten, per ZIP hochgeladenen Theme-Ordner „animaequi“)
  foreach (['admin.php', 'termine.sqlite'] as $f) {
    foreach ([get_template_directory(), WP_CONTENT_DIR . '/themes/animaequi'] as $ordner) {
      $alt = $ordner . '/api/data/' . $f;
      if (is_file($alt) && !is_file($d . '/' . $f)) @copy($alt, $d . '/' . $f);
    }
  }
}

const ANIMAEQUI_SEITEN = [
  ''            => 'index.html',
  'termin'      => 'termin.html',
  'admin'       => 'admin.html',
  'impressum'   => 'impressum.html',
  'datenschutz' => 'datenschutz.html',
];

function animaequi_pfad(): string {
  $basis = trim((string)parse_url(home_url('/'), PHP_URL_PATH), '/');
  $pfad = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
  if ($basis !== '' && str_starts_with($pfad, $basis)) $pfad = trim(substr($pfad, strlen($basis)), '/');
  return $pfad;
}

function animaequi_seite_url(string $name): string {
  return $name === 'index' ? home_url('/') : home_url('/' . $name . '/');
}

// Relative Pfade der HTML-Dateien auf WordPress-Adressen umschreiben
function animaequi_html(string $datei): string {
  $t = get_template_directory_uri();
  $html = file_get_contents(get_template_directory() . '/' . $datei);
  $html = preg_replace('#(href|src)="(css|js|assets)/#', '$1="' . $t . '/$2/', $html);
  $html = str_replace('href="manifest.webmanifest"', 'href="' . esc_url(home_url('/manifest.webmanifest')) . '"', $html);
  $html = preg_replace_callback('#href="(index|termin|admin|impressum|datenschutz)\.html([?\#][^"]*)?"#', function ($m) {
    $url = animaequi_seite_url($m[1]);
    $rest = $m[2] ?? '';
    if ($m[1] === 'index' && str_starts_with($rest, '#')) return 'href="' . esc_url(home_url('/')) . $rest . '"';
    return 'href="' . esc_url($url) . $rest . '"';
  }, $html);
  return $html;
}

function animaequi_ausliefern(): void {
  $pfad = animaequi_pfad();

  // Termin-API
  if ($pfad === 'api' || str_starts_with($pfad, 'api/') || $pfad === '') animaequi_datenordner();
  if ($pfad === 'api' || str_starts_with($pfad, 'api/')) {
    $_GET = wp_unslash($_GET); $_POST = wp_unslash($_POST);
    $rest = substr($pfad, 4);
    if ($rest === 'einrichten') { require get_template_directory() . '/api/einrichten.php'; exit; }
    $_SERVER['PATH_INFO'] = '/' . $rest;
    require get_template_directory() . '/api/index.php';
    exit;
  }

  // App-Dateien im Hauptverzeichnis (damit die Installation als App die ganze Seite umfasst)
  if ($pfad === 'manifest.webmanifest') {
    $m = json_decode(file_get_contents(get_template_directory() . '/manifest.webmanifest'), true);
    $t = get_template_directory_uri();
    $m['start_url'] = home_url('/'); $m['scope'] = home_url('/');
    foreach ($m['icons'] as &$i) $i['src'] = $t . '/' . $i['src'];
    foreach ($m['shortcuts'] as &$s) {
      $s['url'] = animaequi_seite_url(basename($s['url'], '.html'));
      foreach ($s['icons'] as &$i) $i['src'] = $t . '/' . $i['src'];
    }
    header('Content-Type: application/manifest+json; charset=utf-8');
    echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
  }
  if ($pfad === 'sw.js') {
    $t = get_template_directory_uri();
    $dateien = [home_url('/'), home_url('/termin/'), home_url('/impressum/'), home_url('/datenschutz/')];
    foreach (['css/style.css', 'js/main.js', 'js/plz-daten.js', 'js/buchung-config.js', 'js/termin-engine.js', 'js/termin-api.js',
      'js/termin.js', 'assets/img/logo.png', 'assets/img/icon-192.png', 'assets/fonts/lora-normal-500.woff2',
      'assets/fonts/lora-italic-500.woff2', 'assets/fonts/sourcesans3-normal-400.woff2'] as $d) $dateien[] = $t . '/' . $d;
    $js = file_get_contents(get_template_directory() . '/sw.js');
    $js = preg_replace('#var DATEIEN = \[.*?\];#s', 'var DATEIEN = ' . wp_json_encode($dateien, JSON_UNESCAPED_SLASHES) . ';', $js);
    // API-Antworten nie zwischenspeichern
    $js = str_replace("if (e.request.method !== 'GET') return;", "if (e.request.method !== 'GET' || e.request.url.indexOf('/api/') !== -1) return;", $js);
    header('Content-Type: application/javascript; charset=utf-8');
    header('Service-Worker-Allowed: /');
    echo $js;
    exit;
  }

  // Seiten
  if (array_key_exists($pfad, ANIMAEQUI_SEITEN)) {
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');
    echo animaequi_html(ANIMAEQUI_SEITEN[$pfad]);
    exit;
  }
}
// Priorität 0: vor WordPress' eigenen Weiterleitungen (z. B. /admin -> /wp-admin)
add_action('template_redirect', 'animaequi_ausliefern', 0);
