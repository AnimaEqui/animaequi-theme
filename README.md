# AnimaEqui – WordPress-Theme

Website von AnimaEqui (Franziska Koch) mit Terminbuchung, als WordPress-Theme für animaequi.de.

- Seiten: `/`, `/biotensegrales-training/`, `/termin/`, `/admin/`, `/impressum/`, `/datenschutz/` (HTML-Dateien im Theme, Routing in `functions.php`)
- Termin-API für Website und App: `/api/<pfad>` (Code in `api/`, siehe Kommentar in `js/termin-api.js`)
- Leistungsmodule stehen in `api/einstellungen.php` und sind frei kombinierbar: `leistungen=training,analyse` (GET) bzw. `"leistungen": [...]` (POST). `/api/auswahl` liefert Preis und Dauer einer Kombination; die Summe rechnet immer der Server (`auswahl_berechnen` in `api/lib/engine.php`).
- E-Mails an Kunden (`kunden_mails` in `api/config.php`): Eingangsbestätigung nach jeder Anfrage, Bestätigung bzw. Absage aus dem Admin-Kalender. Bei der ersten Bestätigung je E-Mail-Adresse hängt der Erstanamnesebogen (PDF) an. Den Bogen lädt Franziska im Admin-Kalender hoch (`/api/admin/anamnesebogen`, liegt in `wp-content/animaequi-daten/erstanamnesebogen.pdf`); ersatzweise wird `assets/dokumente/erstanamnesebogen.pdf` im Theme genommen. Versand über `wp_mail` (ein SMTP-Plugin wird automatisch mitgenutzt).
- Daten (Termine, Admin-Zugang) liegen außerhalb des Themes in `wp-content/animaequi-daten/`
- Updates: Version in `style.css` erhöhen und pushen; WordPress holt sie über das Plugin Git Updater.

## SEO und GEO (Regel)

Bei **jeder inhaltlichen Änderung** (Texte, Preise, Leistungen, Kontaktdaten, Einsatzgebiet, Tourtage) sofort mitziehen:

- `index.html`: `<title>`, Meta-Description, strukturierte Daten (JSON-LD im `<head>`: LocalBusiness, Angebote/Preise, FAQPage) und der sichtbare Abschnitt „Häufige Fragen“. Sichtbarer Text und JSON-LD müssen übereinstimmen.
- `termin.html`: Title und Description.
- `llms.txt`: Kurzfassung für KI-Assistenten (Leistungen, Preise, Kontakt, Stand-Datum).
- `robots.txt` und `sitemap.xml` erzeugt `functions.php`; neue Seiten dort in die Sitemap aufnehmen.
