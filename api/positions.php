<?php
// Déneige Go — Positions en direct.
//   ?c=CLIENT_TOKEN  -> mode public (page de suivi du client)
//   sinon            -> mode admin (session requise)
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/geo.php';
fermer_runs_oubliees();

$FRESH = 600; // secondes : un camion « en direct » a bougé dans les 10 dernières min

/** Dernière position de chaque tournée active récente. */
function live_trucks(int $fresh): array {
    $sql = "SELECT p.driver_id, p.tour_id, p.lat, p.lng, p.recorded_at,
                   d.name, d.color
            FROM positions p
            JOIN (
              SELECT tour_id, MAX(id) AS mid FROM positions GROUP BY tour_id
            ) last ON last.mid = p.id
            JOIN tours d2 ON d2.id = p.tour_id AND d2.status = 'active'
            JOIN drivers d ON d.id = p.driver_id
            WHERE p.recorded_at >= (NOW() - INTERVAL ? SECOND)";
    $st = db()->prepare($sql);
    $st->execute([$fresh]);
    return $st->fetchAll();
}

$clientToken = $_GET['c'] ?? '';

if ($clientToken !== '') {
    // ---- Mode public : suivi d'un client ----
    $st = db()->prepare("SELECT * FROM clients WHERE token = ? AND active = 1");
    $st->execute([$clientToken]);
    $client = $st->fetch();
    if (!$client) json_out(['ok' => false, 'error' => 'not_found'], 404);

    // Le client ne voit QUE son camion, jamais la flotte au complet :
    //   1) le camion à qui son secteur est confié (Admin > Camions) ;
    //   2) sinon, le camion qui l'a averti pendant la run en cours ;
    //   3) sinon, le camion en route le plus proche de chez lui.
    $live = live_trucks($FRESH);
    $sonCamion = camion_du_secteur($client['sector'] ?? null);
    if ($sonCamion === null) {
        $st = db()->prepare("SELECT n.driver_id FROM notifications n
                             JOIN tours t ON t.id = n.tour_id AND t.status = 'active'
                             WHERE n.client_id = ? ORDER BY n.id DESC LIMIT 1");
        $st->execute([$client['id']]);
        $v = $st->fetchColumn();
        if ($v) $sonCamion = (int) $v;
    }

    $choisi = null; $bestDist = null;
    foreach ($live as $t) {
        if ($sonCamion !== null) {
            if ((int) $t['driver_id'] === $sonCamion) { $choisi = $t; break; }
            continue;
        }
        if ($client['lat'] === null) { $choisi = $choisi ?? $t; continue; }
        $d = haversine_km((float)$t['lat'], (float)$t['lng'], (float)$client['lat'], (float)$client['lng']);
        if ($bestDist === null || $d < $bestDist) { $bestDist = $d; $choisi = $t; }
    }

    $trucks = [];
    $bestEta = null;
    if ($choisi) {
        $eta = null; $dist = null;
        if ($client['lat'] !== null) {
            $dist = haversine_km((float)$choisi['lat'], (float)$choisi['lng'],
                                 (float)$client['lat'], (float)$client['lng']);
            $eta = (int) max(1, round(eta_minutes($dist)));
            $bestEta = $eta;
        }
        $trucks[] = [
            'name' => 'Votre déneigeur', 'color' => $choisi['color'],
            'lat' => (float)$choisi['lat'], 'lng' => (float)$choisi['lng'],
            'eta_min' => $eta, 'dist_km' => $dist !== null ? round($dist, 2) : null,
        ];
    }

    // Statut du client (notifs de la tournée active la plus récente)
    $status = 'waiting';
    $st = db()->prepare(
        "SELECT type FROM notifications n
         JOIN tours t ON t.id = n.tour_id AND t.status = 'active'
         WHERE n.client_id = ?"
    );
    $st->execute([$client['id']]);
    foreach ($st as $r) {
        if ($r['type'] === 'done') { $status = 'served'; break; }
        if ($r['type'] === 'approach') $status = 'notified';
    }

    json_out([
        'ok' => true,
        'client' => [
            'name' => $client['name'],
            'lat' => $client['lat'] !== null ? (float)$client['lat'] : null,
            'lng' => $client['lng'] !== null ? (float)$client['lng'] : null,
            'sector' => $client['sector'],
        ],
        'trucks' => $trucks,
        'best_eta' => $bestEta,
        'status' => $status,
    ]);
}

// ---- Mode admin ----
require_admin();
$trucks = [];
foreach (live_trucks($FRESH) as $t) {
    $trucks[] = [
        'name' => $t['name'], 'color' => $t['color'],
        'lat' => (float)$t['lat'], 'lng' => (float)$t['lng'],
        'at' => $t['recorded_at'],
    ];
}
json_out(['ok' => true, 'trucks' => $trucks]);
