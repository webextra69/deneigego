<?php
// Déneige Go — Export CSV (Excel) de la preuve de passage.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/reports.php';
require_admin();

[$from, $to] = report_range();
$passages = report_passages($from, $to);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="preuve_passage_' . $from . '_au_' . $to . '.csv"');

$out = fopen('php://output', 'w');
fprintf($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
fputcsv($out, ['Date et heure', 'Client', 'Adresse', 'Secteur', 'Camion']);
foreach ($passages as $p) {
    fputcsv($out, [
        date('Y-m-d H:i', strtotime($p['sent_at'])),
        $p['name'], $p['address'], $p['sector'] ?: '', $p['driver'],
    ]);
}
fclose($out);