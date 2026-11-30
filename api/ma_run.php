<?php
// Déneige Go — Les cours de la run d'un camion, pour la carte du chauffeur.
//   Ses secteurs + les secteurs confiés à aucun camion. Les secteurs d'un autre camion sont exclus.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/alerts.php';

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$token  = $in['t'] ?? ($_GET['t'] ?? '');
$tourId = (int) ($in['tour_id'] ?? ($_GET['tour_id'] ?? 0));

$st = db()->prepare("SELECT id FROM drivers WHERE token = ? AND active = 1");
$st->execute([$token]);
$driver = $st->fetch();
if (!$driver) json_out(['ok' => false, 'error' => 'invalid_token'], 403);
$driverId = (int) $driver['id'];

// La run doit appartenir à ce camion (sinon on affiche tout « à faire »)
if ($tourId) {
    $st = db()->prepare("SELECT id FROM tours WHERE id=? AND driver_id=? AND status='active'");
    $st->execute([$tourId, $driverId]);
    if (!$st->fetch()) $tourId = 0;
}

// Cours déjà faites pendant les runs en cours (tous camions confondus)
$done = notifs_runs_en_cours($tourId);

$clients = db()->query("SELECT id, name, address, lat, lng, sector FROM clients
                        WHERE active = 1 AND lat IS NOT NULL AND lng IS NOT NULL
                        ORDER BY address")->fetchAll();

$cours = [];
$aFaire = 0; $faites = 0;
foreach ($clients as $c) {
    $camion = camion_du_secteur($c['sector'] ?? null);
    if ($camion !== null && $camion !== $driverId) continue;
    $fait = !empty($done[(int) $c['id']]['done']);
    $fait ? $faites++ : $aFaire++;
    $cours[] = [
        'id'      => (int) $c['id'],
        'name'    => $c['name'],
        'address' => $c['address'],
        'sector'  => $c['sector'],
        'lat'     => (float) $c['lat'],
        'lng'     => (float) $c['lng'],
        'fait'    => $fait,
    ];
}

json_out([
    'ok'      => true,
    'cours'   => $cours,
    'a_faire' => $aFaire,
    'faites'  => $faites,
    'garage'  => garage_camion($driverId),
]);
