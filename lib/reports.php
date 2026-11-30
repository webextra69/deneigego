<?php
/**
 * Déneige Go — Requêtes des rapports (preuve de passage).
 * Partagé par rapports.php, rapport_export.php et rapport_print.php.
 */
declare(strict_types=1);

/** Normalise la plage de dates depuis $_GET (défaut : 30 derniers jours). */
function report_range(): array {
    $to   = $_GET['to']   ?? date('Y-m-d');
    $from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
    // validation simple AAAA-MM-JJ
    $ok = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d);
    if (!$ok($from)) $from = date('Y-m-d', strtotime('-30 days'));
    if (!$ok($to))   $to   = date('Y-m-d');
    return [$from, $to];
}

/** Sommaire de la période. */
function report_summary(string $from, string $to): array {
    $pdo = db();
    $q = function(string $sql) use ($pdo, $from, $to) {
        $st = $pdo->prepare($sql); $st->execute([$from, $to]);
        return (int) $st->fetchColumn();
    };
    return [
        'tours'    => $q("SELECT COUNT(*) FROM tours WHERE DATE(started_at) BETWEEN ? AND ?"),
        'notifies' => $q("SELECT COUNT(*) FROM notifications WHERE type='approach' AND DATE(sent_at) BETWEEN ? AND ?"),
        'done'     => $q("SELECT COUNT(*) FROM notifications WHERE type='done' AND DATE(sent_at) BETWEEN ? AND ?"),
    ];
}

/** Liste des tournées de la période. */
function report_tours(string $from, string $to): array {
    $st = db()->prepare(
      "SELECT t.id, t.started_at, t.ended_at, d.name AS driver,
              TIMESTAMPDIFF(MINUTE, t.started_at, t.ended_at) AS duree,
              (SELECT COUNT(*) FROM notifications n WHERE n.tour_id=t.id AND n.type='approach') AS notifies,
              (SELECT COUNT(*) FROM notifications n WHERE n.tour_id=t.id AND n.type='done')     AS done
       FROM tours t JOIN drivers d ON d.id=t.driver_id
       WHERE DATE(t.started_at) BETWEEN ? AND ?
       ORDER BY t.started_at DESC");
    $st->execute([$from, $to]);
    return $st->fetchAll();
}

/** Preuve de passage : chaque adresse déneigée avec l'heure exacte. */
function report_passages(string $from, string $to): array {
    $st = db()->prepare(
      "SELECT n.sent_at, c.name, c.address, c.sector, d.name AS driver
       FROM notifications n
       JOIN clients c ON c.id = n.client_id
       JOIN drivers d ON d.id = n.driver_id
       WHERE n.type='done' AND DATE(n.sent_at) BETWEEN ? AND ?
       ORDER BY n.sent_at DESC");
    $st->execute([$from, $to]);
    return $st->fetchAll();
}