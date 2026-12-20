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
    5: ['14:00', '18:00'],   // Freitag ab 14 Uhr
    6: ['09:00', '16:00']    // Samstag bis 16 Uhr
  },

  // Zusätzliche freie Tage (Monat-Tag); bundesweite Feiertage sind automatisch frei
  freieTage: ['12-24', '12-31'],

  // Termine frühestens so viele Tage im Voraus, und wie weit in die Zukunft gesucht wird
  vorlaufTage: 2,
  suchzeitraumTage: 56,

  // Fahrzeit-Schätzung: Luftlinie × Umwegfaktor bei Durchschnittsgeschwindigkeit
  umwegFaktor: 1.3,
  kmh: 60,

  // Puffer in Minuten, der zu jeder Fahrzeit dazukommt
  pufferMin: 15,
  // Fahrzeit + Puffer wird immer auf volle halbe Stunden aufgerundet
  wegeRundungMin: 30,

  // Wie viele Vorschläge angezeigt werden
  anzahlVorschlaege: 6,

  // Leistungsmodule (Stand 20.12.2026). Alle Module lassen sich frei kombinieren und gemeinsam buchen;
  // Preis und Dauer einer Buchung sind die Summe der gewählten Module.
  // nurMit = nur zusammen mit mindestens einem der genannten Module buchbar.
  // Dauer mit * = PLATZHALTER, bitte prüfen.
  leistungen: [
    { id: 'training', name: 'Trainingseinheit', info: 'Bodenarbeit · Körperarbeit', dauer: 45, preis: 50 },
    { id: 'gesundheit', name: 'Akupressur & Heilströmen', info: '45–60 Minuten', dauer: 60, preis: 30 },
    { id: 'analyse', name: 'Ist-Stand-Analyse', info: 'Körperanalyse', dauer: 30 /* * */, preis: 20 },
    { id: 'trainingsplan', name: 'Individueller Trainingsplan für 3 Monate', info: 'Erstellung im Anschluss', dauer: 0 /* * */, preis: 30, nurMit: ['training', 'analyse'] }
  ],

  // Früher: Zusatzleistungen. Der Trainingsplan ist jetzt ein normales Modul.
  extras: [],

  // Fahrtkosten nach gefahrener Strecke (einfache Strecke, geschätzt): bis freiKm kostenfrei, danach pro km
  // Gilt immer, auch bei empfohlenen Terminen (Regelwerk 19.12.2026, Punkt 3 und 4)
  fahrtkosten: { freiKm: 20, euroProKm: 0.5, entfaelltBeiVorschlag: false },

  // Ab dieser Entfernung (km Luftlinie) zu einem gebuchten Termin gilt ein Tag als "in der Nähe" und wird empfohlen
  naheKm: 25,

  // Zahlungsarten: werden bei der Buchung ausgewählt. aufschlag = Zuschlag in Euro für diese Zahlungsart.
  zahlungsarten: [
    { id: 'bar', name: 'Barzahlung vor Ort' },
    { id: 'ueberweisung', name: 'Überweisung' },
    { id: 'paypal', name: 'PayPal', aufschlag: 1.6 }
  ],
  // PayPal.Me-Name für den direkten Zahlungslink (paypal.me/<Name>/<Betrag>EUR). Leer = kein Zahlungslink.
  paypalMe: '',
  // Wann der PayPal-Link an Kunden geht: 'bestaetigung' = nur in der Bestätigungs-Mail, 'anfrage' = zusätzlich sofort nach der Anfrage.
  paypalZeitpunkt: 'bestaetigung',

  // Admin-Zugang im Prototyp – NUR DEMO, kein echter Schutz.
  // Im echten Betrieb prüft der Server Benutzername und Passwort.
  demoPasswort: 'demo',

  // Nur Vorschau: legt beim ersten Aufruf zufällige Beispieltermine an
  demo: true
};
