<?php
// Server-Einstellungen für animaequi.de (WordPress-Paket bei Strato).
// Daten liegen in einer SQLite-Datei in api/data (per .htaccess gesperrt).
// Diese Datei NICHT öffentlich teilen.
return [
  'db' => [
    'treiber'  => 'sqlite',
    'host'     => '',
    'name'     => '',
    'benutzer' => '',
    'passwort' => '',
    'sqlite_datei' => (defined('ANIMAEQUI_DATEN') ? ANIMAEQUI_DATEN : __DIR__ . '/data') . '/termine.sqlite',
  ],
  'benachrichtigung_an' => 'kontakt@animaequi.de',
  'absender' => 'kontakt@animaequi.de',
  'kunden_mails' => false,
  'website_url' => 'https://animaequi.de',
  // Schlüssel für den Routendienst openrouteservice (tatsächliche Fahrstrecken).
  // Wird in WordPress unter Einstellungen → Lesen eingetragen, NICHT hier (dieses Repository ist öffentlich).
  // Leer = Strecken werden geschätzt (Luftlinie × Umwegfaktor).
  'routing_schluessel' => defined('ANIMAEQUI_ROUTING_SCHLUESSEL') ? ANIMAEQUI_ROUTING_SCHLUESSEL : (getenv('ANIMAEQUI_ROUTING_SCHLUESSEL') ?: ''),
];
