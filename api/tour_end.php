<?php
// Déneige Go — Termine une tournée.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/alerts.php';

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$token = $in['t'] ?? '';
$tourId = (int) ($in['tour_id'] ?? 0);

$st = db()->prepare("SELECT id FROM drivers WHERE token = ?");
$st->execute([$token]);
$driver = $st->fetch();
if (!$driver) json_out(['ok' => false, 'error' => 'invalid_token'], 403);

db()->prepare("UPDATE tours SET status='ended', ended_at=NOW()
               WHERE id=? AND driver_id=?")
    ->execute([$tourId, $driver['id']]);

// Les cours faites dont le courriel attendait le départ du camion : on l'envoie maintenant
envoyer_confirmations($tourId);

json_out(['ok' => true]);
