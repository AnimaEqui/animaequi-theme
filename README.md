# AnimaEqui – WordPress-Theme

Website von AnimaEqui (Franziska Koch) mit Terminbuchung, als WordPress-Theme für animaequi.de.

- Seiten: `/`, `/termin/`, `/admin/`, `/impressum/`, `/datenschutz/` (HTML-Dateien im Theme, Routing in `functions.php`)
- Termin-API für Website und App: `/api/<pfad>` (Code in `api/`, siehe Kommentar in `js/termin-api.js`)
- Daten (Termine, Admin-Zugang) liegen außerhalb des Themes in `wp-content/animaequi-daten/`
- Updates: Version in `style.css` erhöhen und pushen; WordPress holt sie über das Plugin Git Updater.
