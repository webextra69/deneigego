<?php
// Déneige Go — Modèle CSV à télécharger.
require __DIR__ . '/../lib/core.php';
require_admin();
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="modele_clients_deneigego.csv"');
$out = fopen('php://output', 'w');
fprintf($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
fputcsv($out, ['Nom', 'Courriel', 'Adresse', 'Secteur']);
fputcsv($out, ['Jean Tremblay', 'jean@exemple.com', '12 rue Bellevue, Windsor, QC', 'Bellevue']);
fputcsv($out, ['Marie Côté', 'marie@exemple.com', '45 rue des Pins, Windsor, QC', 'Des Pins']);
fclose($out);
