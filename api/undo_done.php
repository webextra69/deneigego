<?php
// Déneige Go — Le chauffeur remet une cour à « pas faite » (marquée par erreur).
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

$res = annuler_fait($tourId, $driverId, $clientId);
if ($res === 'introuvable') json_out(['ok' => false, 'error' => 'introuvable'], 404);
json_out(['ok' => true, 'deja_envoye' => $res === 'deja_envoye', 'faites' => cours_faites($tourId)]);
