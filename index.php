<?php
// Alles, was functions.php nicht kennt: Startseite mit Status 404 zeigen.
if (!defined('ABSPATH')) exit;
if (!animaequi_vorschau_erlaubt()) animaequi_vorschau_sperre();
status_header(404);
header('Content-Type: text/html; charset=utf-8');
echo animaequi_html('index.html');
