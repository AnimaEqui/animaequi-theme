# AnimaEqui – WordPress-Theme

Website von AnimaEqui (Franziska Koch) mit Terminbuchung, als WordPress-Theme für animaequi.de.

- Seiten: `/`, `/biotensegrales-training/`, `/termin/`, `/admin/`, `/kunde/`, `/impressum/`, `/datenschutz/` (HTML-Dateien im Theme, Routing in `functions.php`)
- Termin-API für Website und App: `/api/<pfad>` (Code in `api/`, siehe Kommentar in `js/termin-api.js`)
- Leistungsmodule stehen in `api/einstellungen.php` und sind frei kombinierbar: `leistungen=training,analyse` (GET) bzw. `"leistungen": [...]` (POST). `/api/auswahl` liefert Preis und Dauer einer Kombination; die Summe rechnet immer der Server (`auswahl_berechnen` in `api/lib/engine.php`).
- Daten (Termine, Admin-Zugang) liegen außerhalb des Themes in `wp-content/animaequi-daten/`
- Updates: Version in `style.css` erhöhen und pushen; WordPress holt sie über das Plugin Git Updater.

## Admin-Zugang zurücksetzen

- „Benutzername oder Passwort vergessen?“ auf `/admin/`: schickt Benutzername und Einmal-Link (60 Minuten) an `benachrichtigung_an` aus `api/config.php`, höchstens alle 5 Minuten.
- Ohne E-Mail: WordPress → Einstellungen → AnimaEqui-Zugang (nur WordPress-Administratoren).
- Beide Wege nutzen `/api/admin/zugang` (`api/lib/auth.php`). Neu gesetzt werden nur Benutzername und Passwort; Termine, Kunden und Kalender-Abo bleiben. Andere Geräte werden abgemeldet.

## Kundenbereich und Unterlagen

- Bei der Buchung wählt der Kunde „Unterlagen über Kundenzugang“ oder „per E-Mail“ (`unterlagen`: `zugang`/`email`). Die Anfrage legt den Kunden an bzw. verknüpft ihn über die E-Mail-Adresse (`kunde.kundeId` im Eintrag).
- Bestätigt Franziska den Termin, bekommt ein Kunde mit `zugang` ohne Passwort einen Einladungslink (14 Tage gültig) und legt damit sein Passwort fest.
- Selbst registrieren: `POST /api/kunde/registrieren`. Bis zur Bestätigung per E-Mail ist der Kunde `unbestaetigt`, im Admin unsichtbar und wird nach Ablauf des Links gelöscht. Die Antwort verrät nie, ob eine E-Mail bekannt ist.
- Admin (`/admin/`, Bereich „Kunden und Unterlagen“): Kunden anlegen, bearbeiten, einladen, löschen (mit allen Dateien); Dateien hochladen (PDF, Bilder, Office, Text, bis 20 MB).
- Zustellung beim Hochladen (`neue_datei_zustellen` in `api/lib/kunden.php`): `email` = Datei als Anhang (bis 10 MB), `zugang` = Hinweis-Mail. Mit eingeschaltetem Push kommt statt der Hinweis-Mail eine Benachrichtigung.
- Dateien liegen in `wp-content/animaequi-daten/kundendateien/` (gesperrt) und werden nur über `/api/kunde/dateien/:id` bzw. `/api/admin/dateien/:id` ausgeliefert. Dateien und Fotos sind verschlüsselt (`api/lib/tresor.php`), weil Strato manche Dateiarten an der `.htaccess` vorbei ausliefert. Der Schlüssel liegt in `wp-content/animaequi-daten/schluessel.php`: **nie löschen und immer mitsichern**, sonst sind alle Unterlagen unlesbar. Ältere Dateien stellt die Schnittstelle beim ersten Aufruf selbst um.
- Anmeldung: Website per httpOnly-Cookie, App mit dem `schluessel` aus dem Login als `Authorization: Bearer …`. Alle Aufrufe stehen in `js/kunden-api.js`.

## Formulare, Berichte und Push

- Vorlagen (`api/lib/formulare.php`): Baukasten im Admin, Bereich „Formulare“. Aufbau als JSON (Abschnitte mit Feldern). Ein Bericht speichert den Aufbau, mit dem er angelegt wurde; Änderungen an der Vorlage gelten nur für neue Berichte. Startvorlagen: Akupressur & Gittertape, To-do-Liste.
- Berichte, Antworten, Fotos (`api/lib/berichte.php`): Entwurf → Freigabe → Antwort des Kunden. `bericht_fuer_kunde()` ist die einzige Stelle, die entscheidet, was der Kunde sieht (API und PDF): keine internen Abschnitte, keine leeren Felder.
- PDF (`api/lib/pdf.php`, `api/lib/berichte_pdf.php`): eigener Erzeuger ohne Bibliothek, Schriften in `api/schrift/`.
- Push (`api/lib/push.php`): Web Push mit VAPID, Schlüssel liegt in `wp-content/animaequi-daten/push.php` (nicht löschen, sonst müssen alle Geräte neu eingeschaltet werden). Kommt kein Push an, geht eine E-Mail raus.
- Anzeige und Ausfüllen der Felder: `js/felder.js`, gemeinsam für Admin (`js/admin-berichte.js`) und Kundenbereich (`js/kunde-berichte.js`).
- Alle Aufrufe stehen in `js/kunden-api.js`.

## Adresse und Zugriffsschutz

- `functions.php` leitet http und www dauerhaft auf `https://animaequi.de` um und blendet die WordPress-Benutzernamen in der REST-Schnittstelle für nicht angemeldete Besucher aus.
- `.htaccess` im Theme sperrt den direkten Aufruf der Rohdateien (`.html`, `.md`, `.txt`, `.webmanifest`).
- Kopfzeilen (`animaequi_schutz_kopfzeilen`): nur eigene Skripte, kein Einbetten in fremde Seiten, immer https. Fremde Dienste müssen dort erlaubt werden.
- Anmeldung: Fehlversuche zählen je Rechner und je Konto (`api/lib/auth.php`, `api/lib/kunden.php`). Schreibende API-Aufrufe gehen nur über https.
- WordPress: nach 10 Fehlversuchen 15 Minuten Sperre, keine Anwendungspasswörter, kein Datei-Editor.

## SEO und GEO (Regel)

Bei **jeder inhaltlichen Änderung** (Texte, Preise, Leistungen, Kontaktdaten, Einsatzgebiet, Tourtage) sofort mitziehen:

- `index.html`: `<title>`, Meta-Description, strukturierte Daten (JSON-LD im `<head>`: LocalBusiness, Angebote/Preise, FAQPage) und der sichtbare Abschnitt „Häufige Fragen“. Sichtbarer Text und JSON-LD müssen übereinstimmen.
- `termin.html`: Title und Description.
- `llms.txt`: Kurzfassung für KI-Assistenten (Leistungen, Preise, Kontakt, Stand-Datum).
- `robots.txt` und `sitemap.xml` erzeugt `functions.php`; neue Seiten dort in die Sitemap aufnehmen.

## Website-Editor (/editor/)

Eigenes Programm zum Bearbeiten der Website ohne Code, Anmeldung mit dem Admin-Zugang, als App installierbar.

- **Ablage:** Gespeichert werden nur Abweichungen von den HTML-Dateien des Themes, in `wp-content/animaequi-daten/website/` (`live.json`, `entwurf.json`, `versionen/`). Fotos liegen in `wp-content/uploads/animaequi/`. Theme-Updates überschreiben davon nichts.
- **Marken in den HTML-Dateien** (erklärt in `api/lib/inhalte.php`): `data-e` Text, `data-w` Wert (Preis, Zeiten, Kontakt), `data-bereich` Abschnitt, `data-bild`, `data-faq`, `data-preise`. Sie werden vor der Ausgabe entfernt. Ein einmal vergebener Schlüssel darf sich nicht ändern, sonst geht der bearbeitete Text verloren.
- **Vor inhaltlichen Änderungen im Code** zuerst unter `/api/website` nachsehen, ob der Text im Editor geändert wurde. Der Editor gewinnt; ist der Ausgangstext neuer, zeigt er einen Hinweis.
- **SEO und GEO** (Titel, Beschreibung, JSON-LD, `llms.txt`, Sitemap) entstehen beim Veröffentlichen automatisch aus denselben Daten.
- **Preise:** Jede Buchung merkt sich ihren Preis (Spalte `betraege`). Neue Preise gelten nur für neue Buchungen.
- **Schnittstelle** für Editor und App: beschrieben in `js/website-api.js`.

## Web-App (installierbar)

- Kunden-App: `manifest.webmanifest` (Start `/`, Verknüpfungen Termin buchen, Persönlicher Zugang und Biotensegrales Training)
- Persönlicher Zugang als App: `kunde.webmanifest` (Start `/kunde/`), wird von `kunde.html` eingebunden
- Kalender-App für Franziska: `admin.webmanifest` (Start und Bereich `/admin/`), wird von `admin.html` eingebunden
- `sw.js`: erst Netz, ohne Verbindung aus dem Speicher; `/api/` wird nie zwischengespeichert; ohne Verbindung und ohne gespeicherte Seite erscheint eine Hinweisseite. Bei Dateiänderungen `CACHE` hochzählen.
- „Als App installieren“ (`js/main.js`): Knopf im Seitenfuß und an Stellen mit `data-app-install`. Android/Chrome/Edge zeigen den Installationsdialog, iPhone/iPad eine kurze Anleitung.
- Icons: `icon-192/512.png` (normal), `icon-maskable-192/512.png` (mit Rand für runde Android-Icons), `apple-touch-icon-180.png` (iPhone)
- Die spätere App für App Store und Google Play (Capacitor) nutzt dieselbe Oberfläche und dieselbe `/api/`.
