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
];
