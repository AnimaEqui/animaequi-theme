<?php
// ============================================================
//  AnimaEqui als WordPress-Theme
//  Liefert die fertigen HTML-Seiten aus und leitet /api/... an die
//  Termin-Schnittstelle weiter (dieselbe Schnittstelle nutzt später die App).
//
//  /                 Startseite (index.html)
//  /biotensegrales-training/   Erklärseite zum Training
//  /termin/          Terminbuchung
//  /admin/           Admin-Kalender mit Kunden und Unterlagen
//  /editor/          Website-Editor: Texte, Fotos, Preise und Zeiten ohne Code ändern
//  /kunde/           Kundenbereich (Anmelden, Unterlagen abrufen)
//  /impressum/, /datenschutz/
//  /api/<pfad>       Termin-API, z. B. /api/vorschlaege?plz=89343&leistung=training
//  /api/einrichten   Admin-Zugang einmalig anlegen
// ============================================================

if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/api/lib/inhalte.php';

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
  'biotensegrales-training' => 'biotensegrales-training.html',
  'admin'       => 'admin.html',
  'editor'      => 'editor.html',
  'kunde'       => 'kunde.html',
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

// Inhalte aus dem Website-Editor einsetzen und relative Pfade auf WordPress-Adressen umschreiben
function animaequi_html(string $datei, ?array $inhalte = null, bool $bearbeiten = false): string {
  $t = get_template_directory_uri();
  $seite = basename($datei, '.html');
  $html = isset(INHALTE_SEITEN[$seite]) ? inhalte_seite($seite, $inhalte ?? inhalte_live(), $bearbeiten) : file_get_contents(get_template_directory() . '/' . $datei);
  // Platzhalter in Meta-Angaben und strukturierten Daten (SEO)
  $html = str_replace(['{{HOME}}', '{{THEME}}'], [untrailingslashit(home_url()), $t], $html);
  // Versionsnummer anhängen, damit Browser nach einem Update die neuen Dateien laden
  $v = rawurlencode((string) wp_get_theme()->get('Version'));
  $html = preg_replace('#(href|src)="((?:css|js)/[^"?]+\.(?:css|js))"#', '$1="$2?ver=' . $v . '"', $html);
  $html = preg_replace('#(href|src)="(css|js|assets)/#', '$1="' . $t . '/$2/', $html);
  $html = str_replace('href="manifest.webmanifest"', 'href="' . esc_url(home_url('/manifest.webmanifest')) . '"', $html);
  $html = str_replace('href="kunde.webmanifest"', 'href="' . esc_url(home_url('/kunde.webmanifest')) . '"', $html);
  $html = str_replace('href="admin.webmanifest"', 'href="' . esc_url(home_url('/admin.webmanifest')) . '"', $html);
  $html = str_replace('href="editor.webmanifest"', 'href="' . esc_url(home_url('/editor.webmanifest')) . '"', $html);
  $html = preg_replace_callback('#href="(index|termin|biotensegrales-training|admin|editor|kunde|impressum|datenschutz)\.html([?\#][^"]*)?"#', function ($m) {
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

// ---------------------------------------------------------------------------
// Einstellungen → AnimaEqui-Zugang: Admin-Zugang neu festlegen, ohne E-Mail.
// Nur für WordPress-Administratoren. Erzeugt denselben Einmal-Link wie
// „Zugang vergessen“ (api/lib/auth.php) und leitet direkt dorthin weiter.
// ---------------------------------------------------------------------------
add_action('admin_menu', function () {
  add_options_page('AnimaEqui-Zugang', 'AnimaEqui-Zugang', 'manage_options', 'animaequi-zugang', function () {
    echo '<div class="wrap"><h1>AnimaEqui-Zugang</h1>';
    echo '<p>Hier legst du Benutzername und Passwort für den <a href="' . esc_url(home_url('/admin/')) . '">AnimaEqui-Admin</a> neu fest. Termine, Kunden und Unterlagen bleiben erhalten.</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="animaequi_zugang">';
    wp_nonce_field('animaequi_zugang');
    submit_button('Zugang neu festlegen');
    echo '</form></div>';
  });
});
add_action('admin_post_animaequi_zugang', function () {
  if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.', '', ['response' => 403]);
  check_admin_referer('animaequi_zugang');
  animaequi_datenordner();
  require_once get_template_directory() . '/api/lib/auth.php';
  $token = admin_link_erzeugen();
  // Noch gar kein Zugang angelegt: zur Ersteinrichtung
  wp_safe_redirect($token === null ? home_url('/api/einrichten') : home_url('/admin/?zugang=' . $token));
  exit;
});

// ---------------------------------------------------------------------------
// Dateien im Hauptverzeichnis: sw.js, manifest.webmanifest, kunde.webmanifest, admin.webmanifest, editor.webmanifest, llms.txt
// Der Server bei Strato beantwortet Adressen mit Dateiendung, die es nicht als
// Datei gibt, immer mit Status 404, auch wenn WordPress den Inhalt liefert.
// Browser registrieren dann keinen Service Worker (keine App-Installation) und
// KI-Crawler halten llms.txt für fehlend. Deshalb legt das Theme diese Dateien
// nach jedem Update und jeder Veröffentlichung im Editor als echte Dateien ins WordPress-Hauptverzeichnis.
// ---------------------------------------------------------------------------
function animaequi_root_inhalte(): array {
  static $inhalte = null;
  if ($inhalte !== null) return $inhalte;
  $t = get_template_directory_uri();
  $inhalte = [];
  $seite = function (string $url): string {
    $name = basename($url, '.html');
    return animaequi_seite_url(($name === '' || $name === '.') ? 'index' : $name);
  };
  foreach (['manifest.webmanifest', 'kunde.webmanifest', 'admin.webmanifest', 'editor.webmanifest'] as $datei) {
    $m = json_decode((string) @file_get_contents(get_template_directory() . '/' . $datei), true);
    if (!is_array($m)) continue;
    foreach (['id', 'start_url', 'scope'] as $k) if (isset($m[$k])) $m[$k] = $seite($m[$k]);
    foreach ($m['icons'] ?? [] as $n => $i) $m['icons'][$n]['src'] = $t . '/' . $i['src'];
    foreach ($m['shortcuts'] ?? [] as $n => $s) {
      $m['shortcuts'][$n]['url'] = $seite($s['url']);
      foreach ($s['icons'] ?? [] as $j => $i) $m['shortcuts'][$n]['icons'][$j]['src'] = $t . '/' . $i['src'];
    }
    $inhalte[$datei] = ['application/manifest+json; charset=utf-8', json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)];
  }
  $dateien = [home_url('/'), home_url('/biotensegrales-training/'), home_url('/termin/'), home_url('/admin/'), home_url('/kunde/'), home_url('/impressum/'), home_url('/datenschutz/')];
  foreach (['css/style.css', 'js/main.js', 'js/plz-daten.js', 'js/buchung-config.js', 'js/termin-engine.js', 'js/termin-api.js',
    'js/termin.js', 'js/admin.js', 'js/kunden-api.js', 'js/felder.js', 'js/push.js', 'js/kunde-berichte.js', 'js/kunde.js', 'js/admin-kunden.js', 'js/admin-berichte.js', 'assets/img/formulare/pferd-links.jpg', 'assets/img/formulare/pferd-rechts.jpg', 'assets/img/logo.png', 'assets/img/icon-192.png', 'assets/img/apple-touch-icon-180.png', 'assets/fonts/lora-normal-500.woff2',
    'assets/fonts/lora-italic-500.woff2', 'assets/fonts/sourcesans3-normal-400.woff2'] as $d) $dateien[] = $t . '/' . $d;
  $js = (string) @file_get_contents(get_template_directory() . '/sw.js');
  $js = preg_replace('#var DATEIEN = \[.*?\];#s', 'var DATEIEN = ' . wp_json_encode($dateien, JSON_UNESCAPED_SLASHES) . ';', $js);
  $inhalte['sw.js'] = ['application/javascript; charset=utf-8', $js];
  $inhalte['llms.txt'] = ['text/plain; charset=utf-8', str_replace('{{HOME}}', untrailingslashit(home_url()), inhalte_llms(inhalte_live()))];
  return $inhalte;
}

// Nach jedem Theme-Update (neue Version oder geänderte Dateien) und jeder Veröffentlichung im Editor einmal neu schreiben.
function animaequi_root_dateien(): void {
  $quellen = [(string) @md5_file(inhalte_ordner() . '/live.json')];
  foreach (['manifest.webmanifest', 'kunde.webmanifest', 'admin.webmanifest', 'editor.webmanifest', 'sw.js', 'llms.txt'] as $d) $quellen[] = @filemtime(get_template_directory() . '/' . $d);
  $stand = md5(wp_get_theme()->get('Version') . '|' . home_url() . '|' . implode(',', $quellen));
  if (get_option('animaequi_root_stand') === $stand) return;
  $ok = true;
  foreach (animaequi_root_inhalte() as $datei => [, $inhalt]) {
    if (@file_put_contents(ABSPATH . $datei, $inhalt) === false) $ok = false;
  }
  if ($ok) update_option('animaequi_root_stand', $stand, true);
}
add_action('init', 'animaequi_root_dateien');

// Eine einzige Adresse: http und www dauerhaft auf https://animaequi.de umleiten.
// Nur GET/HEAD, damit keine abgeschickten Daten verloren gehen.
function animaequi_einheitliche_adresse(): void {
  if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) return;
  $ziel = (array) parse_url(home_url('/'));
  $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
  $www = $host === 'www.' . ($ziel['host'] ?? '');
  $ohne_ssl = ($ziel['scheme'] ?? '') === 'https' && !is_ssl();
  if (!$www && !$ohne_ssl) return;
  wp_safe_redirect($ziel['scheme'] . '://' . $ziel['host'] . ($_SERVER['REQUEST_URI'] ?? '/'), 301);
  exit;
}
add_action('template_redirect', 'animaequi_einheitliche_adresse', -1);

// Schutz im Browser: nur eigene Skripte, kein Einbetten in fremde Seiten, immer verschlüsselt.
// Kommt ein fremder Dienst dazu (z. B. Google Analytics), muss er hier erlaubt werden, nie im Kundenbereich oder Admin.
function animaequi_schutz_kopfzeilen(string $pfad): void {
  if (is_ssl()) header('Strict-Transport-Security: max-age=31536000');
  header('X-Content-Type-Options: nosniff');
  header('X-Frame-Options: SAMEORIGIN');
  header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
  if ($pfad === 'api' || str_starts_with($pfad, 'api/')) { header("Content-Security-Policy: frame-ancestors 'self'"); header('Referrer-Policy: no-referrer'); return; }
  $oeffentlich = in_array($pfad, ['', 'termin', 'biotensegrales-training', 'impressum', 'datenschutz'], true);
  header('Referrer-Policy: ' . ($oeffentlich ? 'strict-origin-when-cross-origin' : 'no-referrer'));
  header("Content-Security-Policy: default-src 'self'; script-src 'self'; connect-src 'self'; img-src 'self' data: blob:; "
    . "style-src 'self' 'unsafe-inline'; frame-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}

// WordPress-Anmeldung: nach 10 Fehlversuchen 15 Minuten Pause je Rechner, keine Hinweise auf gültige Benutzernamen,
// keine Code-Bearbeitung im Browser und keine Anwendungspasswörter.
function animaequi_wp_sperre(): string { return 'animaequi_wp_' . md5((string) ($_SERVER['REMOTE_ADDR'] ?? '')); }
add_action('wp_login_failed', function () { if ((int) get_transient(animaequi_wp_sperre()) < 10) set_transient(animaequi_wp_sperre(), (int) get_transient(animaequi_wp_sperre()) + 1, 15 * MINUTE_IN_SECONDS); });
add_filter('authenticate', function ($nutzer) {
  return (int) get_transient(animaequi_wp_sperre()) >= 10 ? new WP_Error('animaequi_gesperrt', 'Zu viele Versuche. Bitte in 15 Minuten erneut probieren.') : $nutzer;
}, 99);
add_filter('login_errors', function () { return 'Die Anmeldung hat nicht geklappt. Bitte prüfe deine Angaben. Nach 10 Fehlversuchen ist die Anmeldung 15 Minuten gesperrt.'; });
add_filter('wp_is_application_passwords_available', '__return_false');
if (!defined('DISALLOW_FILE_EDIT')) define('DISALLOW_FILE_EDIT', true);

// WordPress-Benutzernamen nicht öffentlich über die REST-Schnittstelle ausgeben
add_filter('rest_endpoints', function ($wege) {
  if (is_user_logged_in()) return $wege;
  foreach (array_keys($wege) as $weg) if (str_starts_with($weg, '/wp/v2/users')) unset($wege[$weg]);
  return $wege;
});

function animaequi_ausliefern(): void {
  $pfad = animaequi_pfad();
  animaequi_schutz_kopfzeilen($pfad);

  // Termin-API
  if ($pfad === 'api' || str_starts_with($pfad, 'api/') || $pfad === '') animaequi_datenordner();
  if ($pfad === 'api' || str_starts_with($pfad, 'api/')) {
    // Zugangsdaten und Kundendaten nur verschlüsselt annehmen
    if (!is_ssl() && str_starts_with(home_url('/'), 'https://') && !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
      status_header(403); header('Content-Type: application/json; charset=utf-8'); echo '{"ok":false,"fehler":"nur_https"}'; exit;
    }
    $_GET = wp_unslash($_GET); $_POST = wp_unslash($_POST);
    $rest = substr($pfad, 4);
    if ($rest === 'einrichten') { require get_template_directory() . '/api/einrichten.php'; exit; }
    $_SERVER['PATH_INFO'] = '/' . $rest;
    require get_template_directory() . '/api/index.php';
    exit;
  }

  // App-Dateien im Hauptverzeichnis (damit die Installation als App die ganze Seite umfasst)
  // manifest.webmanifest: Website für Kundinnen und Kunden; kunde.webmanifest: startet direkt im persönlichen Zugang; admin.webmanifest: Kalender für Franziska als eigene App; editor.webmanifest: Website-Editor als eigenes Programm
  // Normalerweise liegen sie als echte Dateien im Hauptverzeichnis (siehe animaequi_root_dateien), das hier ist der Ersatzweg.
  if (in_array($pfad, ['manifest.webmanifest', 'kunde.webmanifest', 'admin.webmanifest', 'editor.webmanifest', 'sw.js', 'llms.txt'], true) && isset(($root = animaequi_root_inhalte())[$pfad])) {
    status_header(200);
    header('Content-Type: ' . $root[$pfad][0]);
    if ($pfad === 'sw.js') header('Service-Worker-Allowed: /');
    echo $root[$pfad][1];
    exit;
  }

  // Suchmaschinen und KI-Assistenten: robots.txt, sitemap.xml, llms.txt
  if ($pfad === 'robots.txt') {
    status_header(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /admin/\nDisallow: /editor/\nDisallow: /kunde/\nDisallow: /wp-admin/\n\n";
    // KI-Suchdienste ausdrücklich zulassen (GEO)
    foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'bingbot'] as $bot) {
      echo "User-agent: $bot\nAllow: /\nDisallow: /api/\nDisallow: /admin/\nDisallow: /editor/\nDisallow: /kunde/\nDisallow: /wp-admin/\n\n";
    }
    echo 'Sitemap: ' . home_url('/sitemap.xml') . "\n";
    exit;
  }
  if ($pfad === 'sitemap.xml') {
    status_header(200);
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (['' => 'index.html', 'biotensegrales-training' => 'biotensegrales-training.html', 'termin' => 'termin.html'] as $seite => $datei) {
      $url = $seite === '' ? home_url('/') : home_url('/' . $seite . '/');
      $datum = max(gmdate('Y-m-d', (int) filemtime(get_template_directory() . '/' . $datei)), inhalte_live()['seitenstand'][basename($datei, '.html')] ?? '');
      echo '  <url><loc>' . esc_url($url) . '</loc><lastmod>' . $datum . '</lastmod></url>' . "\n";
    }
    echo '</urlset>' . "\n";
    exit;
  }
  // Seiten
  if (array_key_exists($pfad, ANIMAEQUI_SEITEN)) {
    // Der Editor hat seine eigene Anmeldung. Kundenbereich bleibt erreichbar, damit Einladungslinks auch während der Aufbau-Phase funktionieren
    // Ein gültiger Link „Zugang vergessen“ öffnet den Admin auch auf einem Gerät ohne Vorschau-Passwort
    if ($pfad === 'admin' && isset($_GET['zugang'])) {
      require_once get_template_directory() . '/api/lib/auth.php';
      $zugangslink = is_string($_GET['zugang']) && admin_link_gueltig($_GET['zugang']);
    }
    if (empty($zugangslink) && !in_array($pfad, ['impressum', 'datenschutz', 'kunde', 'editor'], true) && !animaequi_vorschau_erlaubt()) animaequi_vorschau_sperre();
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
