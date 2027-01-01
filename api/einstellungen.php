<?php
// ============================================================
//  Einstellungen der Terminbuchung (gelten für Website und App).
//  Das sind die Ausgangswerte. Was Timo und Franziska im Website-Editor (/editor/) ändern,
//  liegt außerhalb des Themes und hat Vorrang, siehe api/lib/inhalte.php.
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
  // 'beschreibung' = Zeile unter dem Namen in der Preisliste, 'seo' = Text für Suchmaschinen und KI.
  // 'nurMit' = nur zusammen mit mindestens einem der genannten Module buchbar.
  // Dauer mit * = PLATZHALTER, bitte prüfen.
  'leistungen' => [
    ['id' => 'training', 'name' => 'Trainingseinheit', 'info' => 'Bodenarbeit · Körperarbeit', 'dauer' => 45, 'preis' => 50,
      'beschreibung' => 'Bodenarbeit · Körperarbeit · 45 Minuten', 'seo' => 'Körperarbeit mit Fokus auf die Entwicklung der Rumpftragekompetenz des Pferdes, mit Bodenarbeit, 45 Minuten.'],
    ['id' => 'gesundheit', 'name' => 'Akupressur & Heilströmen', 'info' => '45–60 Minuten', 'dauer' => 60, 'preis' => 30,
      'beschreibung' => '45–60 Minuten', 'seo' => 'Ganzheitliche Begleitung für das Pferd, 45 bis 60 Minuten.'],
    ['id' => 'analyse', 'name' => 'Ist-Stand-Analyse', 'info' => 'Körperanalyse', 'dauer' => 30 /* * */, 'preis' => 20,
      'beschreibung' => 'Körperanalyse', 'seo' => 'Körperanalyse des Pferdes.'],
    ['id' => 'trainingsplan', 'name' => 'Individueller Trainingsplan für 3 Monate', 'info' => 'Erstellung im Anschluss', 'dauer' => 0 /* * */, 'preis' => 30, 'nurMit' => ['training', 'analyse'],
      'beschreibung' => 'Nicht einzeln buchbar, nur zusammen mit einer Trainingseinheit oder einer Ist-Stand-Analyse vor Ort.', 'seo' => 'Nur zusammen mit einer Trainingseinheit oder Ist-Stand-Analyse buchbar.'],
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

  // Angaben, die auf der Website, in den strukturierten Daten und in llms.txt an mehreren Stellen stehen
  'preisstand' => '2026-12-20',
  'tourzeitenText' => 'freitags ab 14 Uhr und samstags bis 16 Uhr',
  'kontakt' => ['telefon' => '08285 9289083', 'email' => 'kontakt@animaequi.de', 'strasse' => 'Kemnater Str. 61', 'plz' => '89349', 'ort' => 'Burtenbach'],
  'orte' => ['Jettingen-Scheppach', 'Burtenbach', 'Günzburg', 'Burgau', 'Leipheim', 'Landkreis Günzburg'],
];
