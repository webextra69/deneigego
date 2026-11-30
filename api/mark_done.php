<?php
// Déneige Go — Le chauffeur marque une cour « déneigée » à la main (bouton « Fait »).
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/alerts.php';

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$token    = $in['t'] ?? '';
$tourId   = (int) ($in['tour_id'] ?? 0);
$clientId = (int) ($in['client_id'] ?? 0);

$st = db()->prepare("SELECT id FROM drivers WHERE token = ? AND active = 1");
$st->execute([$token]);
$driver = $st->fetch();
if (!$driver) json_out(['ok' => false, 'error' => 'invalid_token'], 403);
$driverId = (int) $driver['id'];

$st = db()->prepare("SELECT id FROM tours WHERE id=? AND driver_id=? AND status='active'");
$st->execute([$tourId, $driverId]);
if (!$st->fetch()) json_out(['ok' => false, 'error' => 'tour_inactive'], 409);

$st = db()->prepare("SELECT * FROM clients WHERE id = ? AND active = 1");
$st->execute([$clientId]);
$client = $st->fetch();
if (!$client) json_out(['ok' => false, 'error' => 'client_introuvable'], 404);

// Un secteur confié à un autre camion ne peut pas être marqué par celui-ci
$camion = camion_du_secteur($client['sector'] ?? null);
if ($camion !== null && $camion !== $driverId) json_out(['ok' => false, 'error' => 'autre_camion'], 403);

// Déjà fait pendant les runs en cours?
$done = notifs_runs_en_cours($tourId);
if (!empty($done[$clientId]['done'])) json_out(['ok' => true, 'deja' => true, 'faites' => cours_faites($tourId)]);

$ok = marquer_fait($tourId, $driverId, $client);
json_out(['ok' => true, 'deja' => !$ok, 'faites' => cours_faites($tourId)]);
