<?php
/**
 * Déneige Go — Sauvegarde quotidienne de la base de données.
 *
 * Crée un fichier .sql.gz complet (structure + données) HORS du dossier public,
 * dans /home/COMPTE/sauvegardes/NOM-DU-SOUS-DOMAINE/, et garde les 30 derniers jours.
 *
 * À planifier dans DirectAdmin > Tâches Cron, une fois par jour (ex. 3 h du matin) :
 *   /usr/local/bin/php /home/deneige/domains/demo.deneigego.ca/public_html/cron/sauvegarde.php
 *
 * Pour restaurer : phpMyAdmin > la base > Importer > choisir le fichier .sql.gz.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Accès refusé.'); }
require __DIR__ . '/../lib/core.php';

const JOURS_A_GARDER = 30;

$sousDomaine = basename(dirname(__DIR__, 2));                 // ex. demo.deneigego.ca
$dossier = dirname(__DIR__, 4) . '/sauvegardes/' . $sousDomaine;   // /home/deneige/sauvegardes/demo.deneigego.ca
if (!is_dir($dossier) && !mkdir($dossier, 0700, true)) {
    fwrite(STDERR, "Impossible de créer $dossier\n"); exit(1);
}

$fichier = $dossier . '/' . DB_NAME . '-' . date('Y-m-d-His') . '.sql.gz';
$gz = gzopen($fichier, 'wb6');
if (!$gz) { fwrite(STDERR, "Impossible d'écrire $fichier\n"); exit(1); }

$pdo = db();
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
gzwrite($gz, "-- Sauvegarde Déneige Go · base " . DB_NAME . " · " . date('Y-m-d H:i:s') . "\n");
gzwrite($gz, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

$tables = db()->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$total = 0;
foreach ($tables as $table) {
    $create = db()->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    gzwrite($gz, "DROP TABLE IF EXISTS `$table`;\n$create;\n\n");

    $lot = [];
    $res = $pdo->query("SELECT * FROM `$table`");
    while ($ligne = $res->fetch(PDO::FETCH_NUM)) {
        $vals = array_map(fn($v) => $v === null ? 'NULL' : db()->quote((string) $v), $ligne);
        $lot[] = '(' . implode(',', $vals) . ')';
        $total++;
        if (count($lot) >= 200) { gzwrite($gz, "INSERT INTO `$table` VALUES\n" . implode(",\n", $lot) . ";\n"); $lot = []; }
    }
    $res->closeCursor();
    if ($lot) gzwrite($gz, "INSERT INTO `$table` VALUES\n" . implode(",\n", $lot) . ";\n");
    gzwrite($gz, "\n");
}
gzwrite($gz, "SET FOREIGN_KEY_CHECKS = 1;\n");
gzclose($gz);

// Garder seulement les 30 derniers jours
foreach (glob($dossier . '/*.sql.gz') as $vieux) {
    if (filemtime($vieux) < time() - JOURS_A_GARDER * 86400) unlink($vieux);
}

echo "Sauvegarde OK : $fichier (" . count($tables) . " tables, $total lignes, " . round(filesize($fichier) / 1024) . " Ko)\n";
