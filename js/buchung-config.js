// ============================================================
//  Einstellungen für die Terminbuchung
//  Werte mit PLATZHALTER bitte mit echten Angaben ersetzen.
// ============================================================
window.BUCHUNG_CONFIG = {
  // 'lokal' = Vorschau im Browser mit Beispieldaten
  // 'server' = echte Daten über die PHP-Schnittstelle in /api (nach Einrichtung bei Strato)
  apiModus: 'server',
  apiBasis: '/api',

  // Im Server-Modus kommen die folgenden Werte aus api/einstellungen.php.

  // Startpunkt der Touren: Jettingen-Scheppach
  heimatPlz: '89343',

  // Maximale Entfernung vom Startpunkt in km (Luftlinie)
  einsatzradiusKm: 80,

  // Reguläre Arbeitszeiten je Wochentag (0 = Sonntag … 5 = Freitag, 6 = Samstag).
  // Alle anderen Tage nur auf Sonderanfrage.
  arbeitszeiten: {
    5: ['13:00', '18:00'],   // Freitag Nachmittag – Uhrzeiten PLATZHALTER
    6: ['09:00', '17:00']    // Samstag – Uhrzeiten PLATZHALTER
  },

  // Zusätzliche freie Tage (Monat-Tag); bundesweite Feiertage sind automatisch frei
  freieTage: ['12-24', '12-31'],

  // Termine frühestens so viele Tage im Voraus, und wie weit in die Zukunft gesucht wird
  vorlaufTage: 2,
  suchzeitraumTage: 56,

  // Fahrzeit-Schätzung: Luftlinie × Umwegfaktor bei Durchschnittsgeschwindigkeit
  umwegFaktor: 1.3,
  kmh: 60,

  // Puffer nach jedem Termin in Minuten
  pufferMin: 15,

  // Wie viele Vorschläge angezeigt werden
  anzahlVorschlaege: 6,

  // Buchbare Leistungen (Preisliste Stand 07.12.2026). Dauer mit * = PLATZHALTER, bitte prüfen.
  leistungen: [
    { id: 'training', name: 'Trainingseinheit', info: 'Bodenarbeit · Körperarbeit', dauer: 45, preis: 50 },
    { id: 'gesundheit', name: 'Akupressur & Heilströmen', info: '45–60 Minuten', dauer: 60, preis: 30 },
    { id: 'analyse', name: 'Ist-Stand-Analyse', info: 'Körperanalyse', dauer: 30 /* * */, preis: 20 }
  ],

  // Zusatzleistungen, die nur mit bestimmten Leistungen buchbar sind
  extras: [
    { id: 'trainingsplan', name: 'Individueller Trainingsplan für 3 Monate', preis: 30, nurMit: ['training', 'analyse'] }
  ],

  // Fahrtkosten nach gefahrener Strecke (einfache Strecke, geschätzt): bis freiKm kostenfrei, danach pro km
  // Gilt immer, auch bei empfohlenen Terminen (Regelwerk 19.12.2026, Punkt 3 und 4)
  fahrtkosten: { freiKm: 20, euroProKm: 0.5, entfaelltBeiVorschlag: false },

  // Ab dieser Entfernung (km Luftlinie) zu einem gebuchten Termin gilt ein Tag als "in der Nähe" und wird empfohlen
  naheKm: 25,

  zahlungsarten: ['Barzahlung vor Ort', 'Überweisung', 'PayPal (zzgl. 1,60 €)'],

  // Admin-Zugang im Prototyp – NUR DEMO, kein echter Schutz.
  // Im echten Betrieb prüft der Server Benutzername und Passwort.
  demoPasswort: 'demo',

  // Nur Vorschau: legt beim ersten Aufruf zufällige Beispieltermine an
  demo: true
};
