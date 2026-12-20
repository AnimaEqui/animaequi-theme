<?php
// ============================================================
//  Einstellungen der Terminbuchung (gelten für Website und App).
//  Werte mit PLATZHALTER bitte mit echten Angaben ersetzen.
// ============================================================
return [
  'heimatPlz' => '89343',             // Jettingen-Scheppach
  'einsatzradiusKm' => 80,

  // Reguläre Tourtage (0 = Sonntag … 5 = Freitag, 6 = Samstag). Andere Tage nur auf Sonderanfrage.
  'arbeitszeiten' => [
    5 => ['14:00', '18:00'],          // Freitag ab 14 Uhr (Ende 18 Uhr angenommen)
    6 => ['09:00', '16:00'],          // Samstag bis 16 Uhr (Beginn 9 Uhr angenommen)
  ],
  'freieTage' => ['12-24', '12-31'],  // zusätzlich zu bundesweiten Feiertagen

  'vorlaufTage' => 2,
  'suchzeitraumTage' => 56,
  'umwegFaktor' => 1.3,
  'kmh' => 60,
  'pufferMin' => 15,                  // Puffer, der zu jeder Fahrzeit dazukommt
  'wegeRundungMin' => 30,             // Fahrzeit + Puffer wird immer auf volle halbe Stunden aufgerundet
  'anzahlVorschlaege' => 6,

  // Leistungsmodule (Stand 20.12.2026). Alle Module lassen sich frei kombinieren und gemeinsam buchen;
  // Preis und Dauer einer Buchung sind die Summe der gewählten Module.
  // 'nurMit' = nur zusammen mit mindestens einem der genannten Module buchbar.
  // Dauer mit * = PLATZHALTER, bitte prüfen.
  'leistungen' => [
    ['id' => 'training', 'name' => 'Trainingseinheit', 'info' => 'Bodenarbeit · Körperarbeit', 'dauer' => 45, 'preis' => 50],
    ['id' => 'gesundheit', 'name' => 'Akupressur & Heilströmen', 'info' => '45–60 Minuten', 'dauer' => 60, 'preis' => 30],
    ['id' => 'analyse', 'name' => 'Ist-Stand-Analyse', 'info' => 'Körperanalyse', 'dauer' => 30 /* * */, 'preis' => 20],
    ['id' => 'trainingsplan', 'name' => 'Individueller Trainingsplan für 3 Monate', 'info' => 'Erstellung im Anschluss', 'dauer' => 0 /* * */, 'preis' => 30, 'nurMit' => ['training', 'analyse']],
  ],
  'extras' => [], // früher: Zusatzleistungen. Der Trainingsplan ist jetzt ein normales Modul.
  // Gefahrene Strecke (einfache Strecke, geschätzt). Gilt immer, auch bei empfohlenen Terminen.
  'fahrtkosten' => ['freiKm' => 20, 'euroProKm' => 0.5, 'entfaelltBeiVorschlag' => false],
  'naheKm' => 25,
  // Zahlungsarten: werden bei der Buchung ausgewählt. 'aufschlag' = Zuschlag in Euro für diese Zahlungsart.
  'zahlungsarten' => [
    ['id' => 'bar', 'name' => 'Barzahlung vor Ort'],
    ['id' => 'ueberweisung', 'name' => 'Überweisung'],
    ['id' => 'paypal', 'name' => 'PayPal', 'aufschlag' => 1.6],
  ],
  // PayPal.Me-Name für den direkten Zahlungslink (paypal.me/<Name>/<Betrag>EUR). Leer = kein Zahlungslink.
  'paypalMe' => '',
  // Wann der PayPal-Link an Kunden geht: 'bestaetigung' = nur in der Bestätigungs-Mail, 'anfrage' = zusätzlich sofort nach der Anfrage.
  'paypalZeitpunkt' => 'bestaetigung',
];
