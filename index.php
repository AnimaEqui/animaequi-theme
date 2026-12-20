<?php
// Alles, was functions.php nicht kennt: Startseite mit Status 404 zeigen.
if (!defined('ABSPATH')) exit;
status_header(404);
header('Content-Type: text/html; charset=utf-8');
echo animaequi_html('index.html');
