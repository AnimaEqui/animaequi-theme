# AnimaEqui – WordPress-Theme

Website von AnimaEqui (Franziska Koch) mit Terminbuchung, als WordPress-Theme für animaequi.de.

- Seiten: `/`, `/biotensegrales-training/`, `/termin/`, `/admin/`, `/kunde/`, `/impressum/`, `/datenschutz/` (HTML-Dateien im Theme, Routing in `functions.php`)
- Termin-API für Website und App: `/api/<pfad>` (Code in `api/`, siehe Kommentar in `js/termin-api.js`)
- Leistungsmodule stehen in `api/einstellungen.php` und sind frei kombinierbar: `leistungen=training,analyse` (GET) bzw. `"leistungen": [...]` (POST). `/api/auswahl` liefert Preis und Dauer einer Kombination; die Summe rechnet immer der Server (`auswahl_berechnen` in `api/lib/engine.php`).
- E-Mails an Kunden (`kunden_mails` in `api/config.php`): Eingangsbestätigung nach jeder Anfrage, Bestätigung bzw. Absage aus dem Admin-Kalender. Bei der ersten Bestätigung je E-Mail-Adresse hängt der Erstanamnesebogen (PDF) an. Den Bogen lädt Franziska im Admin-Kalender hoch (`/api/admin/anamnesebogen`, liegt in `wp-content/animaequi-daten/erstanamnesebogen.pdf`); ersatzweise wird `assets/dokumente/erstanamnesebogen.pdf` im Theme genommen. Versand über `wp_mail` (ein SMTP-Plugin wird automatisch mitgenutzt).
- Daten (Termine, Admin-Zugang) liegen außerhalb des Themes in `wp-content/animaequi-daten/`
- Updates: Version in `style.css` erhöhen und pushen; WordPress holt sie über das Plugin Git Updater.

## Kundenbereich und Unterlagen

- Bei der Buchung wählt der Kunde „Unterlagen über Kundenzugang“ oder „per E-Mail“ (`unterlagen`: `zugang`/`email`). Die Anfrage legt den Kunden an bzw. verknüpft ihn über die E-Mail-Adresse (`kunde.kundeId` im Eintrag).
- Bestätigt Franziska den Termin, bekommt ein Kunde mit `zugang` ohne Passwort einen Einladungslink (14 Tage gültig) und legt damit sein Passwort fest.
- Admin (`/admin/`, Bereich „Kunden und Unterlagen“): Kunden anlegen, bearbeiten, einladen, löschen (mit allen Dateien); Dateien hochladen (PDF, Bilder, Office, Text, bis 20 MB).
- Zustellung beim Hochladen (`neue_datei_zustellen` in `api/lib/kunden.php`): `email` = Datei als Anhang (bis 10 MB), `zugang` = Hinweis-Mail. Hier kommt später die Push-Benachrichtigung der App dazu.
- Dateien liegen in `wp-content/animaequi-daten/kundendateien/` (gesperrt) und werden nur über `/api/kunde/dateien/:id` bzw. `/api/admin/dateien/:id` ausgeliefert.
- Anmeldung: Website per httpOnly-Cookie, App mit dem `schluessel` aus dem Login als `Authorization: Bearer …`. Alle Aufrufe stehen in `js/kunden-api.js`.

## SEO und GEO (Regel)

Bei **jeder inhaltlichen Änderung** (Texte, Preise, Leistungen, Kontaktdaten, Einsatzgebiet, Tourtage) sofort mitziehen:

- `index.html`: `<title>`, Meta-Description, strukturierte Daten (JSON-LD im `<head>`: LocalBusiness, Angebote/Preise, FAQPage) und der sichtbare Abschnitt „Häufige Fragen“. Sichtbarer Text und JSON-LD müssen übereinstimmen.
- `termin.html`: Title und Description.
- `llms.txt`: Kurzfassung für KI-Assistenten (Leistungen, Preise, Kontakt, Stand-Datum).
- `robots.txt` und `sitemap.xml` erzeugt `functions.php`; neue Seiten dort in die Sitemap aufnehmen.

## Web-App (installierbar)

- Kunden-App: `manifest.webmanifest` (Start `/`, Verknüpfungen Termin buchen und Biotensegrales Training)
- Kalender-App für Franziska: `admin.webmanifest` (Start und Bereich `/admin/`), wird von `admin.html` eingebunden
- `sw.js`: erst Netz, ohne Verbindung aus dem Speicher; `/api/` wird nie zwischengespeichert; ohne Verbindung und ohne gespeicherte Seite erscheint eine Hinweisseite. Bei Dateiänderungen `CACHE` hochzählen.
- „Als App installieren“ (`js/main.js`): Knopf im Seitenfuß und an Stellen mit `data-app-install`. Android/Chrome/Edge zeigen den Installationsdialog, iPhone/iPad eine kurze Anleitung.
- Icons: `icon-192/512.png` (normal), `icon-maskable-192/512.png` (mit Rand für runde Android-Icons), `apple-touch-icon-180.png` (iPhone)
- Die spätere App für App Store und Google Play (Capacitor) nutzt dieselbe Oberfläche und dieselbe `/api/`.
