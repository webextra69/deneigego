<?php
// Déneige Go — Reçoit une position GPS du camion et déclenche les alertes.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/alerts.php';
fermer_runs_oubliees();

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$token  = $in['t'] ?? '';
$tourId = (int) ($in['tour_id'] ?? 0);
$lat    = isset($in['lat']) ? (float) $in['lat'] : null;
$lng    = isset($in['lng']) ? (float) $in['lng'] : null;
$acc    = isset($in['acc']) ? (float) $in['acc'] : null;

if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
    json_out(['ok' => false, 'error' => 'bad_coords'], 400);
}

$st = db()->prepare("SELECT id FROM drivers WHERE token = ? AND active = 1");
$st->execute([$token]);
$driver = $st->fetch();
if (!$driver) json_out(['ok' => false, 'error' => 'invalid_token'], 403);
$driverId = (int) $driver['id'];

// La tournée doit être active et appartenir à ce camion
$st = db()->prepare("SELECT id FROM tours WHERE id=? AND driver_id=? AND status='active'");
$st->execute([$tourId, $driverId]);
if (!$st->fetch()) json_out(['ok' => false, 'error' => 'tour_inactive'], 409);

// Simulateur : il roule en accéléré et envoie sa propre horloge.
// Accepté seulement d'une administratrice connectée (jamais d'un cellulaire de chauffeur).
$heure = null;
if (isset($in['sim_ts']) && isset($_COOKIE[session_name()])) {
    start_session();
    $ts = (int) floor(((float) $in['sim_ts']) / 1000);
    if (!empty($_SESSION['admin_id']) && $ts > time() - 3600 && $ts < time() + 12 * 3600) {
        $heure = $ts;
    }
    session_write_close();
}

// Enregistrer la position
if ($heure !== null) {
    db()->prepare("INSERT INTO positions (driver_id, tour_id, lat, lng, accuracy, recorded_at)
                   VALUES (?, ?, ?, ?, ?, FROM_UNIXTIME(?))")
        ->execute([$driverId, $tourId, $lat, $lng, $acc, $heure]);
} else {
    db()->prepare("INSERT INTO positions (driver_id, tour_id, lat, lng, accuracy)
                   VALUES (?, ?, ?, ?, ?)")
        ->execute([$driverId, $tourId, $lat, $lng, $acc]);
}

// Évaluer les clients et envoyer les courriels nécessaires
$proches = [];
$sent = run_alerts($tourId, $driverId, $lat, $lng, $proches);

json_out(['ok' => true, 'sent' => $sent, 'proches' => $proches, 'faites' => cours_faites($tourId)]);
