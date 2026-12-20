# AnimaEqui – WordPress-Theme

Website von AnimaEqui (Franziska Koch) mit Terminbuchung, als WordPress-Theme für animaequi.de.

- Seiten: `/`, `/termin/`, `/admin/`, `/impressum/`, `/datenschutz/` (HTML-Dateien im Theme, Routing in `functions.php`)
- Termin-API für Website und App: `/api/<pfad>` (Code in `api/`, siehe Kommentar in `js/termin-api.js`)
- Daten (Termine, Admin-Zugang) liegen außerhalb des Themes in `wp-content/animaequi-daten/`
- Updates: Version in `style.css` erhöhen und pushen; WordPress holt sie über das Plugin Git Updater.

## SEO und GEO (Regel)

Bei **jeder inhaltlichen Änderung** (Texte, Preise, Leistungen, Kontaktdaten, Einsatzgebiet, Tourtage) sofort mitziehen:

- `index.html`: `<title>`, Meta-Description, strukturierte Daten (JSON-LD im `<head>`: LocalBusiness, Angebote/Preise, FAQPage) und der sichtbare Abschnitt „Häufige Fragen“. Sichtbarer Text und JSON-LD müssen übereinstimmen.
- `termin.html`: Title und Description.
- `llms.txt`: Kurzfassung für KI-Assistenten (Leistungen, Preise, Kontakt, Stand-Datum).
- `robots.txt` und `sitemap.xml` erzeugt `functions.php`; neue Seiten dort in die Sitemap aufnehmen.
