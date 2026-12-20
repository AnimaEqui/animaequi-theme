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
  // Platzhalter in Meta-Angaben und strukturierten Daten (SEO)
  $html = str_replace(['{{HOME}}', '{{THEME}}'], [untrailingslashit(home_url()), $t], $html);
  // Versionsnummer anhängen, damit Browser nach einem Update die neuen Dateien laden
  $v = rawurlencode((string) wp_get_theme()->get('Version'));
  $html = preg_replace('#(href|src)="((?:css|js)/[^"?]+\.(?:css|js))"#', '$1="$2?ver=' . $v . '"', $html);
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

// ---------------------------------------------------------------------------
// Vorschau-Schutz: Solange die Seite im Aufbau ist, sehen Besucher nur
// aufbau.html. Mit dem Vorschau-Passwort (Einstellungen → Lesen) oder als
// angemeldeter WordPress-Nutzer ist die ganze Seite sichtbar.
// Impressum, Datenschutz und die Termin-API bleiben immer erreichbar.
// ---------------------------------------------------------------------------
const ANIMAEQUI_VORSCHAU_COOKIE = 'animaequi_vorschau';

function animaequi_vorschau_aktiv(): bool {
  return (bool) get_option('animaequi_vorschau_aktiv', 1);
}

function animaequi_vorschau_schluessel(): string {
  $hash = (string) get_option('animaequi_vorschau_passwort', '');
  return $hash === '' ? '' : hash_hmac('sha256', $hash, wp_salt('auth'));
}

function animaequi_vorschau_erlaubt(): bool {
  if (!animaequi_vorschau_aktiv() || is_user_logged_in()) return true;
  $soll = animaequi_vorschau_schluessel();
  $ist = isset($_COOKIE[ANIMAEQUI_VORSCHAU_COOKIE]) ? (string) $_COOKIE[ANIMAEQUI_VORSCHAU_COOKIE] : '';
  return $soll !== '' && $ist !== '' && hash_equals($soll, $ist);
}

// Zeigt die Aufbau-Seite (und verarbeitet das Passwortfeld). Beendet die Anfrage.
function animaequi_vorschau_sperre(): void {
  $fehler = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['animaequi_vorschau_pw'])) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $sperr_key = 'animaequi_vs_' . md5($ip);
    $versuche = (int) get_transient($sperr_key);
    $hash = (string) get_option('animaequi_vorschau_passwort', '');
    $pw = (string) wp_unslash($_POST['animaequi_vorschau_pw']);
    if ($versuche >= 10) {
      $fehler = 'Zu viele Versuche. Bitte in 15 Minuten erneut probieren.';
    } elseif ($hash !== '' && $pw !== '' && wp_check_password($pw, $hash)) {
      delete_transient($sperr_key);
      setcookie(ANIMAEQUI_VORSCHAU_COOKIE, animaequi_vorschau_schluessel(), [
        'expires' => time() + 30 * DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(),
        'httponly' => true, 'samesite' => 'Lax',
      ]);
      wp_safe_redirect(home_url(add_query_arg([], $_SERVER['REQUEST_URI'] ?? '/')), 303);
      exit;
    } else {
      set_transient($sperr_key, $versuche + 1, 15 * MINUTE_IN_SECONDS);
      $fehler = 'Das Passwort stimmt nicht.';
    }
  }
  nocache_headers();
  header('X-Robots-Tag: noindex');
  status_header(200);
  header('Content-Type: text/html; charset=utf-8');
  $html = animaequi_html('aufbau.html');
  $meldung = $fehler === '' ? '' : '<p class="aufbau-fehler" role="alert">' . esc_html($fehler) . '</p>';
  echo str_replace('<!--FEHLER-->', $meldung, $html);
  exit;
}

// Einstellungen → Lesen
add_action('admin_init', function () {
  register_setting('reading', 'animaequi_vorschau_aktiv', [
    'type' => 'boolean', 'default' => 1,
    'sanitize_callback' => function ($v) { return empty($v) ? 0 : 1; },
  ]);
  register_setting('reading', 'animaequi_vorschau_passwort', [
    'type' => 'string', 'default' => '',
    'sanitize_callback' => function ($v) {
      $alt = (string) get_option('animaequi_vorschau_passwort', '');
      $v = is_string($v) ? $v : '';
      if ($v === '' || $v === $alt) return $alt; // leer lassen = Passwort behalten
      return wp_hash_password($v);
    },
  ]);
  // Routendienst für tatsächliche Fahrstrecken in der Terminvergabe
  register_setting('reading', 'animaequi_routing_schluessel', [
    'type' => 'string', 'default' => '',
    'sanitize_callback' => function ($v) { return is_string($v) ? preg_replace('/[^A-Za-z0-9_\-=.]/', '', $v) : ''; },
  ]);
  add_settings_section('animaequi_routing', 'AnimaEqui: Fahrstrecken', function () {
    echo '<p>Mit einem kostenlosen Schlüssel von openrouteservice.org rechnet die Terminvergabe mit tatsächlichen Fahrstrecken und Fahrzeiten. Ohne Schlüssel werden Strecken geschätzt.</p>';
  }, 'reading');
  add_settings_field('animaequi_routing_schluessel', 'Schlüssel (API key)', function () {
    printf('<input type="text" name="animaequi_routing_schluessel" value="%s" class="regular-text" autocomplete="off">', esc_attr((string) get_option('animaequi_routing_schluessel', '')));
  }, 'reading', 'animaequi_routing');
  add_settings_section('animaequi_vorschau', 'AnimaEqui: Seite im Aufbau', function () {
    echo '<p>Solange der Schutz aktiv ist, sehen Besucher nur die Aufbau-Seite. Impressum und Datenschutz bleiben erreichbar. Angemeldete WordPress-Nutzer sehen immer die ganze Seite.</p>';
  }, 'reading');
  add_settings_field('animaequi_vorschau_aktiv', 'Vorschau-Schutz', function () {
    printf('<label><input type="checkbox" name="animaequi_vorschau_aktiv" value="1" %s> Seite nur mit Passwort zeigen</label>',
      checked(animaequi_vorschau_aktiv(), true, false));
  }, 'reading', 'animaequi_vorschau');
  add_settings_field('animaequi_vorschau_passwort', 'Vorschau-Passwort', function () {
    $gesetzt = get_option('animaequi_vorschau_passwort', '') !== '';
    echo '<input type="password" name="animaequi_vorschau_passwort" value="" autocomplete="new-password" class="regular-text">';
    echo '<p class="description">' . ($gesetzt
      ? 'Ein Passwort ist gesetzt. Leer lassen, um es zu behalten. Ein neues Passwort meldet alle bisherigen Vorschau-Besucher ab.'
      : 'Noch kein Passwort gesetzt: Bis dahin kommen nur angemeldete WordPress-Nutzer auf die Seite.') . '</p>';
  }, 'reading', 'animaequi_vorschau');
});

function animaequi_ausliefern(): void {
  $pfad = animaequi_pfad();

  // Termin-API
  if ($pfad === 'api' || str_starts_with($pfad, 'api/') || $pfad === '') animaequi_datenordner();
  if ($pfad === 'api' || str_starts_with($pfad, 'api/')) {
    $_GET = wp_unslash($_GET); $_POST = wp_unslash($_POST);
    $rest = substr($pfad, 4);
    if (!defined('ANIMAEQUI_ROUTING_SCHLUESSEL')) define('ANIMAEQUI_ROUTING_SCHLUESSEL', trim((string) get_option('animaequi_routing_schluessel', '')));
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

  // Suchmaschinen und KI-Assistenten: robots.txt, sitemap.xml, llms.txt
  if ($pfad === 'robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /admin/\nDisallow: /wp-admin/\n\n";
    // KI-Suchdienste ausdrücklich zulassen (GEO)
    foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'bingbot'] as $bot) {
      echo "User-agent: $bot\nAllow: /\nDisallow: /api/\nDisallow: /admin/\nDisallow: /wp-admin/\n\n";
    }
    echo 'Sitemap: ' . home_url('/sitemap.xml') . "\n";
    exit;
  }
  if ($pfad === 'sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (['' => 'index.html', 'termin' => 'termin.html'] as $seite => $datei) {
      $url = $seite === '' ? home_url('/') : home_url('/' . $seite . '/');
      $datum = gmdate('Y-m-d', (int) filemtime(get_template_directory() . '/' . $datei));
      echo '  <url><loc>' . esc_url($url) . '</loc><lastmod>' . $datum . '</lastmod></url>' . "\n";
    }
    echo '</urlset>' . "\n";
    exit;
  }
  if ($pfad === 'llms.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo str_replace('{{HOME}}', untrailingslashit(home_url()), file_get_contents(get_template_directory() . '/llms.txt'));
    exit;
  }

  // Seiten
  if (array_key_exists($pfad, ANIMAEQUI_SEITEN)) {
    if (!in_array($pfad, ['impressum', 'datenschutz'], true) && !animaequi_vorschau_erlaubt()) animaequi_vorschau_sperre();
    if (animaequi_vorschau_aktiv()) nocache_headers();
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');
    echo animaequi_html(ANIMAEQUI_SEITEN[$pfad]);
    exit;
  }
}
// Priorität 0: vor WordPress' eigenen Weiterleitungen (z. B. /admin -> /wp-admin)
add_action('template_redirect', 'animaequi_ausliefern', 0);

// WordPress' eigene Sitemap abschalten (enthält nur Beispielseiten), unsere liegt unter /sitemap.xml
add_filter('wp_sitemaps_enabled', '__return_false');
